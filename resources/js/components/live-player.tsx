import { Loader2, Square } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';

/**
 * Lecteur direct go2rtc en MSE sur WebSocket, même origine, via nginx.
 * Aucune information de connexion à la caméra n'arrive dans le navigateur.
 */

const CODECS = [
    'avc1.640029',
    'avc1.64002A',
    'avc1.640033',
    'hvc1.1.6.L153.B0',
    'mp4a.40.2',
    'mp4a.40.5',
    'flac',
    'opus',
];

type MediaSourceCtor = typeof MediaSource;

function mediaSourceClass(): MediaSourceCtor | null {
    const w = window as unknown as {
        ManagedMediaSource?: MediaSourceCtor;
        MediaSource?: MediaSourceCtor;
    };

    return w.ManagedMediaSource ?? w.MediaSource ?? null;
}

function readCookie(name: string): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith(`${name}=`));

    return match ? decodeURIComponent(match.split('=')[1]) : '';
}

type Status = 'starting' | 'playing' | 'stopped' | 'error';

export function LivePlayer({
    cameraId,
    cameraName,
    onClose,
}: {
    cameraId: number;
    cameraName: string;
    onClose: () => void;
}) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const [status, setStatus] = useState<Status>('starting');
    const [message, setMessage] = useState<string | null>(null);

    useEffect(() => {
        const MS = mediaSourceClass();
        const video = videoRef.current;
        let socket: WebSocket | null = null;
        let stopTimer: number | undefined;
        let objectUrl: string | null = null;
        let cancelled = false;

        const fail = (text: string) => {
            if (!cancelled) {
                setStatus('error');
                setMessage(text);
            }
        };

        if (!MS || !video) {
            fail('Ce navigateur ne permet pas la lecture en direct.');

            return;
        }

        const start = async () => {
            const response = await fetch(`/api/v1/cameras/${cameraId}/live`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': readCookie('XSRF-TOKEN'),
                },
            });

            if (!response.ok) {
                fail(
                    response.status === 403
                        ? 'Direct non autorisé pour cette caméra.'
                        : 'Impossible de démarrer le direct.',
                );

                return;
            }

            const { data } = (await response.json()) as {
                data: { url: string; max_duration: number };
            };

            if (cancelled) {
                return;
            }

            const scheme = window.location.protocol === 'https:' ? 'wss' : 'ws';
            socket = new WebSocket(
                `${scheme}://${window.location.host}${data.url}`,
            );
            socket.binaryType = 'arraybuffer';

            const mediaSource = new MS();
            objectUrl = URL.createObjectURL(mediaSource);
            video.disableRemotePlayback = true;
            video.src = objectUrl;

            const queue: ArrayBuffer[] = [];
            let buffer: SourceBuffer | null = null;

            const flush = () => {
                if (!buffer || buffer.updating || queue.length === 0) {
                    return;
                }

                try {
                    buffer.appendBuffer(queue.shift() as ArrayBuffer);
                } catch {
                    fail('Flux interrompu.');
                }
            };

            const trim = () => {
                if (
                    !buffer ||
                    buffer.updating ||
                    buffer.buffered.length === 0
                ) {
                    return;
                }

                const end = buffer.buffered.end(buffer.buffered.length - 1);

                // Rester au plus près du direct et garder un tampon court.
                if (end - video.currentTime > 3) {
                    video.currentTime = end - 0.5;
                }

                const startTime = buffer.buffered.start(0);

                if (end - startTime > 20) {
                    buffer.remove(startTime, end - 10);
                }
            };

            socket.onopen = () => {
                const supported = CODECS.filter((codec) =>
                    MS.isTypeSupported(`video/mp4; codecs="${codec}"`),
                ).join(',');
                socket?.send(JSON.stringify({ type: 'mse', value: supported }));
            };

            socket.onmessage = (event: MessageEvent<ArrayBuffer | string>) => {
                if (typeof event.data === 'string') {
                    const msg = JSON.parse(event.data) as {
                        type: string;
                        value: string;
                    };

                    if (
                        msg.type === 'mse' &&
                        mediaSource.readyState === 'open'
                    ) {
                        buffer = mediaSource.addSourceBuffer(msg.value);
                        buffer.mode = 'segments';
                        buffer.addEventListener('updateend', () => {
                            trim();
                            flush();
                        });
                    } else if (msg.type === 'error') {
                        fail('Caméra indisponible.');
                    }

                    return;
                }

                queue.push(event.data);
                flush();

                if (video.paused) {
                    void video.play().then(() => {
                        if (!cancelled) {
                            setStatus('playing');
                        }
                    });
                }
            };

            socket.onerror = () => fail('Connexion au direct impossible.');
            socket.onclose = () => {
                if (!cancelled) {
                    setStatus((current) =>
                        current === 'error' ? current : 'stopped',
                    );
                }
            };

            // Durée bornée : le direct ne reste pas ouvert indéfiniment.
            stopTimer = window.setTimeout(() => {
                socket?.close();
                setMessage('Direct arrêté après la durée maximale.');
            }, data.max_duration * 1000);
        };

        void start().catch(() => fail('Impossible de démarrer le direct.'));

        return () => {
            cancelled = true;
            window.clearTimeout(stopTimer);
            socket?.close();

            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
            }
        };
    }, [cameraId]);

    return (
        <div className="flex flex-col gap-2">
            <div className="relative overflow-hidden rounded-lg border bg-black">
                <video
                    ref={videoRef}
                    muted
                    playsInline
                    className="aspect-video w-full"
                    aria-label={`Direct : ${cameraName}`}
                />
                {status === 'starting' ? (
                    <div className="absolute inset-0 flex items-center justify-center text-white">
                        <Loader2 className="size-6 animate-spin" />
                    </div>
                ) : null}
            </div>
            <div className="flex items-center justify-between gap-2">
                <p
                    className="text-sm text-muted-foreground"
                    role="status"
                    aria-live="polite"
                >
                    {message ??
                        (status === 'playing'
                            ? 'En direct'
                            : status === 'stopped'
                              ? 'Direct arrêté'
                              : 'Connexion…')}
                </p>
                <Button variant="outline" size="sm" onClick={onClose}>
                    <Square className="size-4" /> Arrêter
                </Button>
            </div>
        </div>
    );
}
