import { Head, Link, router } from '@inertiajs/react';
import {
    CircleAlert,
    CircleCheck,
    LoaderCircle,
    Pencil,
    Plus,
    Power,
    RefreshCw,
    Trash2,
    Video,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatDateTime } from '@/lib/format';
import {
    create as camerasCreate,
    destroy as camerasDestroy,
    edit as camerasEdit,
    index as camerasIndex,
    sync as camerasSync,
    toggle as camerasToggle,
} from '@/routes/cameras';
import type { ManagedCamera } from '@/types/cameras';

type FrigateSync = {
    status: 'applied' | 'pending' | 'error';
    message: string;
    at: string;
} | null;

function SyncBanner({ sync }: { sync: FrigateSync }) {
    if (sync === null) {
        return (
            <CardDescription>
                Aucune synchronisation avec Frigate depuis cette page pour
                l'instant.
            </CardDescription>
        );
    }

    const icon = {
        applied: <CircleCheck className="size-4 shrink-0 text-green-600" />,
        pending: (
            <LoaderCircle className="size-4 shrink-0 animate-spin text-amber-500" />
        ),
        error: <CircleAlert className="size-4 shrink-0 text-destructive" />,
    }[sync.status];

    return (
        <CardDescription className="flex items-start gap-2">
            {icon}
            <span>
                {sync.message}{' '}
                <span className="text-muted-foreground">
                    ({formatDateTime(sync.at, '')})
                </span>
            </span>
        </CardDescription>
    );
}

export default function CamerasIndex({
    cameras,
    frigate_sync,
}: {
    cameras: ManagedCamera[];
    frigate_sync: FrigateSync;
}) {
    const toggle = (camera: ManagedCamera) =>
        router.patch(
            camerasToggle(camera.id).url,
            {},
            { preserveScroll: true },
        );

    const remove = (camera: ManagedCamera) => {
        if (
            window.confirm(
                `Supprimer la caméra « ${camera.name} » ? Elle sera retirée de Frigate.`,
            )
        ) {
            router.delete(camerasDestroy(camera.id).url, {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="Caméras" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <div className="space-y-1">
                                <CardTitle>Caméras</CardTitle>
                                <SyncBanner sync={frigate_sync} />
                            </div>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.post(
                                            camerasSync().url,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <RefreshCw className="size-4" />{' '}
                                    Resynchroniser
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.reload({
                                            only: ['cameras', 'frigate_sync'],
                                        })
                                    }
                                >
                                    Actualiser
                                </Button>
                                <Button size="sm" asChild>
                                    <Link href={camerasCreate()}>
                                        <Plus className="size-4" /> Ajouter une
                                        caméra
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    </CardHeader>
                </Card>

                {cameras.length === 0 ? (
                    <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                        Aucune caméra. Cliquez sur « Ajouter une caméra » pour
                        brancher la webcam du Mac, un téléphone ou une caméra
                        réseau.
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {cameras.map((camera) => (
                            <li
                                key={camera.id}
                                className="flex flex-wrap items-center gap-3 p-4"
                            >
                                <Video
                                    className={
                                        camera.enabled
                                            ? 'size-5 text-foreground'
                                            : 'size-5 text-muted-foreground'
                                    }
                                />
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">
                                            {camera.name}
                                        </span>
                                        {camera.enabled ? (
                                            <Badge variant="secondary">
                                                Active
                                            </Badge>
                                        ) : (
                                            <Badge variant="outline">
                                                Désactivée
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {camera.site.name} ·{' '}
                                        {camera.source_label}
                                        {camera.source_url_masked
                                            ? ` · ${camera.source_url_masked}`
                                            : ''}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Nom technique : {camera.frigate_name}
                                        {camera.events_count > 0
                                            ? ` · ${camera.events_count} événement(s)`
                                            : ''}
                                    </p>
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => toggle(camera)}
                                    >
                                        <Power className="size-4" />
                                        {camera.enabled
                                            ? 'Désactiver'
                                            : 'Activer'}
                                    </Button>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={camerasEdit(camera.id)}>
                                            <Pencil className="size-4" />{' '}
                                            Modifier
                                        </Link>
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => remove(camera)}
                                        aria-label={`Supprimer ${camera.name}`}
                                    >
                                        <Trash2 className="size-4 text-destructive" />
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

CamerasIndex.layout = {
    breadcrumbs: [{ title: 'Caméras', href: camerasIndex() }],
};
