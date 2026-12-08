<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Notifications\TestPushNotification;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/notifications', [
            'vapidPublicKey' => config('webpush.vapid.public_key'),
            'subscriptionCount' => $request->user()->pushSubscriptions()->count(),
            'channels' => config('smarthome.alerts.channels'),
        ]);
    }

    /**
     * Enregistre l'abonnement Web Push de ce navigateur.
     */
    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:500', 'url:https', $this->allowedPushService()],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
            'keys.auth' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'contentEncoding' => ['nullable', 'in:aesgcm,aes128gcm'],
        ]);

        $subscription = $request->user()->updatePushSubscription(
            $validated['endpoint'],
            $validated['keys']['p256dh'],
            $validated['keys']['auth'],
            $validated['contentEncoding'] ?? 'aes128gcm',
        );
        $subscription->forceFill(['user_agent' => mb_substr((string) $request->userAgent(), 0, 255)])->save();

        $audit->record('push.subscribed', $subscription, ['host' => parse_url($validated['endpoint'], PHP_URL_HOST)]);

        return response()->json(['data' => ['subscribed' => true]], 201);
    }

    public function destroy(Request $request, AuditLogger $audit): JsonResponse
    {
        $validated = $request->validate(['endpoint' => ['required', 'string', 'max:500']]);

        $request->user()->deletePushSubscription($validated['endpoint']);
        $audit->record('push.unsubscribed');

        return response()->json(['data' => ['subscribed' => false]]);
    }

    public function test(Request $request): RedirectResponse
    {
        $request->user()->notify(new TestPushNotification);

        return back()->with('success', 'Notification de test envoyée.');
    }

    /**
     * Seuls les services push des navigateurs sont acceptés, en HTTPS : le serveur
     * ne doit jamais pouvoir être amené à appeler une adresse interne.
     */
    private function allowedPushService(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));
            $port = parse_url((string) $value, PHP_URL_PORT);

            foreach (config('webpush.allowed_hosts') as $allowed) {
                if (($host === $allowed || str_ends_with($host, '.'.$allowed)) && $port === null) {
                    return;
                }
            }

            $fail('Service de notification non reconnu.');
        };
    }
}
