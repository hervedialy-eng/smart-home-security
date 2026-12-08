import { Head, router } from '@inertiajs/react';
import {
    CircleAlert,
    CircleCheck,
    CircleHelp,
    CircleX,
    RefreshCw,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatDateTime } from '@/lib/format';
import { index as healthIndex } from '@/routes/health';

type Component = {
    key: string;
    name: string;
    status: 'ok' | 'degraded' | 'down' | 'unknown';
    status_label: string;
    detail: string | null;
};

const ICONS = {
    ok: <CircleCheck className="size-5 text-green-600" />,
    degraded: <CircleAlert className="size-5 text-amber-500" />,
    down: <CircleX className="size-5 text-destructive" />,
    unknown: <CircleHelp className="size-5 text-muted-foreground" />,
};

export default function HealthIndex({
    components,
    last_scheduled_check,
}: {
    components: Component[];
    last_scheduled_check: string | null;
}) {
    const problems = components.filter(
        (c) => c.status === 'down' || c.status === 'degraded',
    ).length;

    return (
        <>
            <Head title="Santé de la plateforme" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <div className="flex items-start justify-between gap-2">
                            <div>
                                <CardTitle>
                                    {problems === 0
                                        ? 'Tout est opérationnel'
                                        : `${problems} brique(s) à surveiller`}
                                </CardTitle>
                                <CardDescription>
                                    Vérification automatique chaque minute.
                                    Dernière :{' '}
                                    {formatDateTime(
                                        last_scheduled_check,
                                        'pas encore exécutée',
                                    )}
                                </CardDescription>
                            </div>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    router.reload({ only: ['components'] })
                                }
                            >
                                <RefreshCw className="size-4" /> Actualiser
                            </Button>
                        </div>
                    </CardHeader>
                </Card>

                <ul className="divide-y rounded-xl border">
                    {components.map((component) => (
                        <li
                            key={component.key}
                            className="flex items-center gap-4 p-4"
                        >
                            <span aria-hidden>{ICONS[component.status]}</span>
                            <div className="flex min-w-0 flex-1 flex-col">
                                <span className="font-medium">
                                    {component.name}
                                </span>
                                {component.detail ? (
                                    <span className="text-sm text-muted-foreground">
                                        {component.detail}
                                    </span>
                                ) : null}
                            </div>
                            <span className="text-sm">
                                {component.status_label}
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

HealthIndex.layout = {
    breadcrumbs: [{ title: 'Santé', href: healthIndex() }],
};
