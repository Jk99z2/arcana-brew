<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Support\OrderAlerts;
use App\Support\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The bell in the admin's top bar: turns «Pedido nuevo» avisos on or off on this phone for the
 * logged-in staff member. Registered in the panel's authenticated routes (session + CSRF).
 */
class AdminPushController extends Controller
{
    public function subscribe(Request $request): JsonResponse
    {
        if (! WebPush::configured()) {
            return response()->json(['message' => 'Faltan las claves de avisos en el servidor (ver la guía).'], 422);
        }
        $subscription = PushSubscription::fromBrowser((array) $request->input('subscription'), OnlineOrderController::device($request));
        if (! $subscription) {
            return response()->json(['message' => 'El navegador no dio un permiso válido.'], 422);
        }
        $subscription->forceFill(['user_id' => $request->user()->id])->save();

        $sent = OrderAlerts::test($subscription, url('/admin'));

        return response()->json(['ok' => true, 'test' => $sent]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $subscription = PushSubscription::where('endpoint_hash', PushSubscription::hashOf((string) $request->input('endpoint')))
            ->where('user_id', $request->user()->id)
            ->first();
        if ($subscription) {
            // A customer's own orders may still be followed from this phone
            $subscription->orders()->exists()
                ? $subscription->forceFill(['user_id' => null])->save()
                : $subscription->delete();
        }

        return response()->json(['ok' => true]);
    }

    /** Is this phone getting avisos for the logged-in user? (the bell asks on load) */
    public function status(Request $request): JsonResponse
    {
        $on = PushSubscription::where('endpoint_hash', PushSubscription::hashOf((string) $request->input('endpoint')))
            ->where('user_id', $request->user()->id)
            ->exists();

        return response()->json(['on' => $on]);
    }
}
