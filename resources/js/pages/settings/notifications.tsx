import { Head, router } from '@inertiajs/react';
import { BellOff, BellRing, Send } from 'lucide-react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    edit as editNotifications,
    test as testNotification,
} from '@/routes/notifications';

type PushState =
    | 'loading'
    | 'unsupported'
    | 'unconfigured'
    | 'denied'
    | 'off'
    | 'on';

function readCookie(name: string): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith(`${name}=`));

    return match ? decodeURIComponent(match.split('=')[1]) : '';
}

function base64UrlToUint8Array(value: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (value.length % 4)) % 4);
    const raw = atob((value + padding).replace(/-/g, '+').replace(/_/g, '/'));
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));

    for (let i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    return bytes;
}

async function sendSubscription(
    method: 'POST' | 'DELETE',
    body: unknown,
): Promise<boolean> {
    const response = await fetch('/settings/notifications/push', {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': readCookie('XSRF-TOKEN'),
        },
        body: JSON.stringify(body),
    });

    return response.ok;
}

export default function Notifications({
    vapidPublicKey,
    subscriptionCount,
    channels,
}: {
    vapidPublicKey: string | null;
    subscriptionCount: number;
    channels: string[];
}) {
    const [state, setState] = useState<PushState>('loading');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        const detect = async () => {
            if (
                !('serviceWorker' in navigator) ||
                !('PushManager' in window) ||
                !('Notification' in window)
            ) {
                setState('unsupported');

                return;
            }

            if (!vapidPublicKey || !channels.includes('webpush')) {
                setState('unconfigured');

                return;
            }

            if (Notification.permission === 'denied') {
                setState('denied');

                return;
            }

            const registration =
                await navigator.serviceWorker.getRegistration('/');
            const subscription =
                await registration?.pushManager.getSubscription();
            setState(subscription ? 'on' : 'off');
        };

        void detect();
    }, [vapidPublicKey, channels]);

    const enable = async () => {
        setBusy(true);
        setError(null);

        try {
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                setState(permission === 'denied' ? 'denied' : 'off');

                return;
            }

            const registration = await navigator.serviceWorker.register(
                '/sw.js',
                { scope: '/' },
            );
            await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: base64UrlToUint8Array(
                    vapidPublicKey as string,
                ),
            });

            if (await sendSubscription('POST', subscription.toJSON())) {
                setState('on');
                router.reload({ only: ['subscriptionCount'] });
            } else {
                await subscription.unsubscribe();
                setError('Le serveur a refusé cet abonnement.');
            }
        } catch {
            setError('Activation impossible sur ce navigateur.');
        } finally {
            setBusy(false);
        }
    };

    const disable = async () => {
        setBusy(true);
        setError(null);

        try {
            const registration =
                await navigator.serviceWorker.getRegistration('/');
            const subscription =
                await registration?.pushManager.getSubscription();

            if (subscription) {
                await sendSubscription('DELETE', {
                    endpoint: subscription.endpoint,
                });
                await subscription.unsubscribe();
            }

            setState('off');
            router.reload({ only: ['subscriptionCount'] });
        } finally {
            setBusy(false);
        }
    };

    return (
        <>
            <Head title="Notifications" />

            <h1 className="sr-only">Notifications</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Notifications sur cet appareil"
                    description="Recevez les alertes d’intrusion même quand l’application est fermée. Les notifications ne contiennent jamais d’image."
                />

                {state === 'unsupported' ? (
                    <Alert>
                        <AlertDescription>
                            Ce navigateur ne prend pas en charge les
                            notifications. Sur iPhone, ajoutez d’abord le site à
                            l’écran d’accueil.
                        </AlertDescription>
                    </Alert>
                ) : null}
                {state === 'unconfigured' ? (
                    <Alert>
                        <AlertDescription>
                            Les notifications push ne sont pas encore
                            configurées sur le serveur (clés VAPID).
                        </AlertDescription>
                    </Alert>
                ) : null}
                {state === 'denied' ? (
                    <Alert variant="destructive">
                        <AlertDescription>
                            Les notifications sont bloquées pour ce site dans
                            les réglages du navigateur.
                        </AlertDescription>
                    </Alert>
                ) : null}
                {error ? (
                    <Alert variant="destructive">
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                ) : null}

                <div className="flex flex-wrap gap-2">
                    {state === 'off' ? (
                        <Button onClick={enable} disabled={busy}>
                            <BellRing className="size-4" /> Activer sur cet
                            appareil
                        </Button>
                    ) : null}
                    {state === 'on' ? (
                        <>
                            <Button
                                variant="outline"
                                onClick={disable}
                                disabled={busy}
                            >
                                <BellOff className="size-4" /> Désactiver sur
                                cet appareil
                            </Button>
                            <Button
                                variant="secondary"
                                onClick={() =>
                                    router.post(
                                        testNotification.url(),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <Send className="size-4" /> Envoyer un test
                            </Button>
                        </>
                    ) : null}
                </div>

                <p className="text-sm text-muted-foreground">
                    Appareils abonnés sur votre compte : {subscriptionCount}
                </p>
            </div>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [
        {
            title: 'Notifications',
            href: editNotifications(),
        },
    ],
};
