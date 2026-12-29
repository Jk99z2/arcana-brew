<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Promotion;
use App\Models\PushSubscription;
use App\Support\CafeSettings;
use App\Support\Loyalty;
use App\Support\PromoAlerts;
use App\Support\QrImage;
use App\Support\WebPush;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Tarjeta de lealtad, customer side, all at /tarjeta (the address printed on the counter QR):
 * sign up or log in when there's no session, «Mi tarjeta» when there is. Phone + 6-digit NIP
 * on the «customer» guard; the session cookie only lives under /tarjeta (CardSession).
 * Sellos and cupones are given by the staff in the admin, never from here.
 *
 * «Mi tarjeta» is the customer's account (1.21.0): sellos and cupones, their purchases and
 * what they owe, the promotions marked for them, and avisos on their phone (their purchases
 * and free coffees, 1.22.0, and promotions; each can be switched off). Socios
 * (customers with «Puede pedir en línea», Customer::isPartner()) also order from here: the
 * button opens their own link (/pedir/{key}), which keeps working on its own as a shortcut.
 * That link never signs anyone in: seeing the account always takes the phone and the NIP.
 */
class CardController extends Controller
{
    public function show(Request $request, CafeSettings $settings): View|RedirectResponse
    {
        $cafe = $settings->all();
        $customer = $this->customer();

        if (! $customer) {
            return view('tarjeta.entrar', [
                'cafe' => $cafe,
                'tab' => old('form', $request->query('entrar') !== null ? 'entrar' : 'registro'),
            ]);
        }

        $orders = $customer->orders()
            ->with('items')
            ->withCount(['stamps as stamps_count' => fn ($q) => $q->whereNull('voided_at')])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->simplePaginate(10)
            ->withPath(route('card'))
            ->fragment('compras');

        return view('tarjeta.show', [
            'cafe' => $cafe,
            'customer' => $customer,
            'partner' => $customer->isPartner(),
            'progress' => Loyalty::progress($customer),
            'coupons' => $customer->rewards()->available()->orderByRaw('expires_at is null')->orderBy('expires_at')->get(),
            'qr' => QrImage::svg($customer->qr_token),
            'mode' => Loyalty::mode(),
            'orders' => $orders,
            'purchases' => $customer->orders()->sold()->count(),
            'openOrders' => $customer->orders()->open()->whereNotNull('public_token')->orderBy('created_at')->get(),
            'promos' => Promotion::shownTo($customer),
            'pushKey' => WebPush::publicKey(),
            'alertPhones' => $customer->pushSubscriptions()->pluck('endpoint_hash')->all(),
            'alertChoices' => ['purchases' => (bool) $customer->alert_purchases, 'promos' => (bool) $customer->alert_promos],
        ]);
    }

    /** Avisos on this phone («Mi tarjeta» › Avisos), asked by a tap on the page */
    public function alertsOn(Request $request): JsonResponse
    {
        $customer = $this->customer();
        if (! $customer) {
            return response()->json(['message' => 'Tu sesión terminó. Vuelve a entrar con tu NIP.'], 401);
        }
        if (! $request->isJson() || ! WebPush::configured()) {
            return response()->json(['message' => 'Los avisos no están disponibles.'], 422);
        }
        $subscription = PushSubscription::fromBrowser((array) $request->input('subscription'), OnlineOrderController::device($request));
        if (! $subscription) {
            return response()->json(['message' => 'Tu navegador no nos dio permiso para avisarte.'], 422);
        }
        $known = $customer->pushSubscriptions()->whereKey($subscription->id)->exists();
        if (! $known && $customer->pushSubscriptions()->count() >= PromoAlerts::MAX_PHONES) {
            return response()->json(['message' => 'Ya tienes avisos en '.PromoAlerts::MAX_PHONES.' teléfonos. Quítalos en alguno para activarlos aquí.'], 422);
        }
        if (! $known) {
            $customer->pushSubscriptions()->attach($subscription->id, ['created_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * What this customer's avisos tell them, on every phone: «Mis compras y café gratis»
     * (alert_purchases) and «Promociones» (alert_promos). JSON from «Mi tarjeta» › Avisos.
     */
    public function alertChoices(Request $request): JsonResponse
    {
        $customer = $this->customer();
        if (! $customer) {
            return response()->json(['message' => 'Tu sesión terminó. Vuelve a entrar con tu NIP.'], 401);
        }
        if (! $request->isJson()) {
            return response()->json(['message' => 'No se pudo guardar. Intenta de nuevo.'], 422);
        }
        $choices = [];
        foreach (['purchases' => 'alert_purchases', 'promos' => 'alert_promos'] as $key => $column) {
            if ($request->has($key)) {
                $value = filter_var($request->input($key), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
                if ($value === null) {
                    return response()->json(['message' => 'No se pudo guardar. Intenta de nuevo.'], 422);
                }
                $choices[$column] = $value;
            }
        }
        $customer->forceFill($choices)->save();

        return response()->json(['ok' => true, 'purchases' => $customer->alert_purchases, 'promos' => $customer->alert_promos]);
    }

    public function alertsOff(Request $request): JsonResponse
    {
        $customer = $this->customer();
        if (! $customer) {
            return response()->json(['message' => 'Tu sesión terminó. Vuelve a entrar con tu NIP.'], 401);
        }
        $subscription = PushSubscription::where('endpoint_hash', PushSubscription::hashOf((string) $request->input('endpoint')))->first();
        if ($subscription) {
            $customer->pushSubscriptions()->detach($subscription->id);
        }

        return response()->json(['ok' => true]);
    }

    /** «Mi tarjeta» added to the home screen opens at /tarjeta (iPhone avisos need that) */
    public function manifest(SeoController $seo, CafeSettings $settings): JsonResponse
    {
        return $seo->manifest($settings, route('card', [], false));
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge(['phone' => Customer::normalizePhone((string) $request->input('phone'))]);
        $data = $request->validateWithBag('registro', [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^[0-9]{10}$/'],
            'birth_day' => ['required', 'integer', 'between:1,31'],
            'birth_month' => ['required', 'integer', 'between:1,12'],
            'pin' => ['required', 'digits:6', 'confirmed'],
            'privacy' => ['accepted'],
        ], [
            'phone.regex' => 'Escribe tu celular a 10 dígitos.',
            'pin.digits' => 'El NIP son 6 números.',
            'pin.confirmed' => 'Los dos NIP no coinciden.',
            'privacy.accepted' => 'Para crear tu tarjeta, acepta el Aviso de privacidad.',
        ], [
            'name' => 'nombre', 'phone' => 'celular', 'birth_day' => 'día', 'birth_month' => 'mes', 'pin' => 'NIP',
        ]);

        $bag = fn (array $messages) => ValidationException::withMessages($messages)->errorBag('registro');
        if (! Customer::validBirthday($data['birth_day'], $data['birth_month'])) {
            throw $bag(['birth_day' => 'Esa fecha no existe. Revisa el día y el mes.']);
        }
        if (preg_match('/^(\d)\1{5}$/', $data['pin']) || in_array($data['pin'], ['123456', '654321', '012345'], true)) {
            throw $bag(['pin' => 'Ese NIP es muy fácil de adivinar. Elige otro.']);
        }

        $customer = DB::transaction(function () use ($data, $bag) {
            $customer = Customer::where('phone', $data['phone'])->lockForUpdate()->first();
            if ($customer?->hasCard()) {
                throw $bag(['phone' => 'Ese celular ya tiene tarjeta. Entra con tu NIP.']);
            }

            $linked = $customer !== null;
            $customer ??= new Customer(['phone' => $data['phone']]);
            // A customer the staff already had keeps their name and birthday; birthday is set once
            $customer->name = filled($customer->name) ? $customer->name : trim($data['name']);
            if (! $customer->birth_month) {
                $customer->birth_day = (int) $data['birth_day'];
                $customer->birth_month = (int) $data['birth_month'];
            }
            $customer->pin = $data['pin'];
            $customer->registered_at = now();
            $customer->save();

            if ($linked) {
                Loyalty::log($customer->id, null, 'card_linked', ['details' => 'Se registró con el celular '.$customer->phoneLabel()]);
            }

            return $customer;
        });

        Auth::guard('customer')->login($customer, true);
        $request->session()->regenerate();

        return redirect()->route('card')->with('status', '¡Listo! Ya tienes tu tarjeta.');
    }

    public function login(Request $request): RedirectResponse
    {
        $request->merge(['phone' => Customer::normalizePhone((string) $request->input('phone'))]);
        $data = $request->validateWithBag('entrar', [
            'phone' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'max:20'],
        ], [], ['phone' => 'celular', 'pin' => 'NIP']);

        $customer = Customer::where('phone', $data['phone'])->first();
        if (! $customer?->hasCard() || ! Hash::check($data['pin'], $customer->pin)) {
            throw ValidationException::withMessages(['pin' => 'Celular o NIP incorrectos.'])->errorBag('entrar');
        }

        Auth::guard('customer')->login($customer, true);
        $request->session()->regenerate();

        return redirect()->route('card');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('card', ['entrar' => 1]);
    }

    /** The customer's QR as a PNG to save on the phone (or add to a wallet by hand) */
    public function qr(): Response|RedirectResponse
    {
        $customer = $this->customer();
        if (! $customer) {
            return redirect()->route('card');
        }

        return response(QrImage::png($customer->qr_token), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="tarjeta-arcana.png"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Logged-in customer whose card is still valid (the staff can erase a forgotten NIP) */
    private function customer(): ?Customer
    {
        $customer = Auth::guard('customer')->user();
        if ($customer && ! $customer->hasCard()) {
            Auth::guard('customer')->logout();

            return null;
        }

        return $customer;
    }
}
