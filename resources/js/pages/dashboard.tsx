import { Head, router } from '@inertiajs/react';
import { Camera, Lightbulb, ShieldCheck, ShieldOff } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';

type SiteSummary = {
    id: number;
    name: string;
    mode: string;
    mode_label: string;
    mode_changed_at: string | null;
    role: string;
    can_change_mode: boolean;
    cameras_count: number;
    devices_count: number;
};

type ModeOption = { value: string; label: string };

const ARMED_MODES = ['away', 'night'];

function formatDate(iso: string | null): string {
    if (!iso) {
        return 'jamais modifié';
    }

    return new Intl.DateTimeFormat('fr-FR', {
        dateStyle: 'short',
        timeStyle: 'short',
        timeZone: 'Africa/Abidjan',
    }).format(new Date(iso));
}

function SiteCard({ site, modes }: { site: SiteSummary; modes: ModeOption[] }) {
    const [processing, setProcessing] = useState(false);
    const armed = ARMED_MODES.includes(site.mode);

    const changeMode = (mode: string) => {
        if (mode === site.mode) {
            return;
        }

        router.put(
            `/api/v1/sites/${site.id}/mode`,
            { mode },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <Card>
            <CardHeader>
                <div className="flex items-start justify-between gap-2">
                    <div>
                        <CardTitle>{site.name}</CardTitle>
                        <CardDescription>
                            Votre rôle : {site.role}
                        </CardDescription>
                    </div>
                    <Badge variant={armed ? 'destructive' : 'secondary'}>
                        {armed ? (
                            <ShieldCheck className="mr-1 size-3" />
                        ) : (
                            <ShieldOff className="mr-1 size-3" />
                        )}
                        {site.mode_label}
                    </Badge>
                </div>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <div className="flex gap-6 text-sm text-muted-foreground">
                    <span className="flex items-center gap-1">
                        <Camera className="size-4" /> {site.cameras_count}{' '}
                        caméra(s)
                    </span>
                    <span className="flex items-center gap-1">
                        <Lightbulb className="size-4" /> {site.devices_count}{' '}
                        appareil(s)
                    </span>
                </div>
                {site.can_change_mode ? (
                    <div className="flex flex-col gap-1">
                        <label
                            className="text-sm font-medium"
                            htmlFor={`mode-${site.id}`}
                        >
                            Mode du site
                        </label>
                        <Select
                            value={site.mode}
                            onValueChange={changeMode}
                            disabled={processing}
                        >
                            <SelectTrigger id={`mode-${site.id}`}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {modes.map((mode) => (
                                    <SelectItem
                                        key={mode.value}
                                        value={mode.value}
                                    >
                                        {mode.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                ) : null}
                <p className="text-xs text-muted-foreground">
                    Dernier changement de mode :{' '}
                    {formatDate(site.mode_changed_at)}
                </p>
            </CardContent>
        </Card>
    );
}

export default function Dashboard({
    sites,
    modes,
}: {
    sites: SiteSummary[];
    modes: ModeOption[];
}) {
    return (
        <>
            <Head title="Tableau de bord" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                {sites.length === 0 ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>Aucun site</CardTitle>
                            <CardDescription>
                                Vous n’êtes membre d’aucun site pour le moment.
                                Un administrateur doit vous y ajouter.
                            </CardDescription>
                        </CardHeader>
                    </Card>
                ) : (
                    <div className="grid auto-rows-min gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {sites.map((site) => (
                            <SiteCard key={site.id} site={site} modes={modes} />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Tableau de bord',
            href: dashboard(),
        },
    ],
};
