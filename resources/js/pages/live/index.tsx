import { Head } from '@inertiajs/react';
import { Lock, Play, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { LivePlayer } from '@/components/live-player';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index as liveIndex } from '@/routes/live';

type LiveCamera = {
    id: number;
    name: string;
    site: string;
    live_allowed: boolean;
    blocked_reason: string | null;
    frigate_sync: 'unknown' | 'pending' | 'synced' | 'mismatch';
};

const SYNC_LABELS: Record<LiveCamera['frigate_sync'], string> = {
    unknown: 'Mode non encore envoyé',
    pending: 'Mode en attente de confirmation',
    synced: 'Mode confirmé par Frigate',
    mismatch: 'Écart avec le mode demandé',
};

function CameraCard({ camera }: { camera: LiveCamera }) {
    const [playing, setPlaying] = useState(false);
    const [session, setSession] = useState(0);

    return (
        <Card>
            <CardHeader>
                <div className="flex items-start justify-between gap-2">
                    <div>
                        <CardTitle>{camera.name}</CardTitle>
                        <CardDescription>{camera.site}</CardDescription>
                    </div>
                    <Badge
                        variant={
                            camera.frigate_sync === 'mismatch'
                                ? 'destructive'
                                : 'secondary'
                        }
                    >
                        {SYNC_LABELS[camera.frigate_sync]}
                    </Badge>
                </div>
            </CardHeader>
            <CardContent>
                {!camera.live_allowed ? (
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Lock className="size-4" />
                        {camera.blocked_reason ?? 'Direct non autorisé'}
                    </p>
                ) : playing ? (
                    <LivePlayer
                        key={session}
                        cameraId={camera.id}
                        cameraName={camera.name}
                        onClose={() => setPlaying(false)}
                    />
                ) : (
                    <div className="flex gap-2">
                        <Button
                            onClick={() => {
                                setSession((s) => s + 1);
                                setPlaying(true);
                            }}
                        >
                            {session > 0 ? (
                                <RefreshCw className="size-4" />
                            ) : (
                                <Play className="size-4" />
                            )}
                            {session > 0
                                ? 'Reprendre le direct'
                                : 'Voir en direct'}
                        </Button>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

export default function LiveIndex({ cameras }: { cameras: LiveCamera[] }) {
    return (
        <>
            <Head title="Direct" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {cameras.length === 0 ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>Aucune caméra</CardTitle>
                            <CardDescription>
                                Aucune caméra n’est accessible avec votre
                                profil.
                            </CardDescription>
                        </CardHeader>
                    </Card>
                ) : (
                    <div className="grid auto-rows-min gap-4 lg:grid-cols-2">
                        {cameras.map((camera) => (
                            <CameraCard key={camera.id} camera={camera} />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

LiveIndex.layout = {
    breadcrumbs: [{ title: 'Direct', href: liveIndex() }],
};
