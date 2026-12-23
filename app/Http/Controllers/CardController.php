<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Support\CafeSettings;
use App\Support\Loyalty;
use App\Support\QrImage;
use Illuminate\Contracts\View\View;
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

        return view('tarjeta.show', [
            'cafe' => $cafe,
            'customer' => $customer,
            'progress' => Loyalty::progress($customer),
            'coupons' => $customer->rewards()->available()->orderByRaw('expires_at is null')->orderBy('expires_at')->get(),
            'qr' => QrImage::svg($customer->qr_token),
            'mode' => Loyalty::mode(),
        ]);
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
