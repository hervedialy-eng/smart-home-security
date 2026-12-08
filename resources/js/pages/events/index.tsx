import { Head, Link, router } from '@inertiajs/react';
import { BellRing, ChevronRight, Eye } from 'lucide-react';
import { EventStatusBadge } from '@/components/event-status-badge';
import { Button } from '@/components/ui/button';
import {
    Card,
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
import { formatDateTime, formatDuration } from '@/lib/format';
import { index as eventsIndex, show as eventsShow } from '@/routes/events';
import type { SecurityEvent, StatusOption } from '@/types/events';

type Filters = {
    site_id: number | null;
    type: string | null;
    review_status: string | null;
};

type Paginated<T> = {
    data: T[];
    meta: { next_cursor: string | null; prev_cursor: string | null };
};

const ALL = 'all';

const TYPES: StatusOption[] = [
    { value: 'alert', label: 'Alertes' },
    { value: 'detection', label: 'Détections' },
];

export default function EventsIndex({
    events,
    filters,
    sites,
    statuses,
}: {
    events: Paginated<SecurityEvent>;
    filters: Filters;
    sites: { id: number; name: string }[];
    statuses: StatusOption[];
}) {
    const applyFilter = (key: keyof Filters, value: string) => {
        const next = { ...filters, [key]: value === ALL ? null : value };
        const query = Object.fromEntries(
            Object.entries(next).filter(([, v]) => v !== null && v !== ''),
        );

        router.get(
            eventsIndex.url({ query }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const filterSelect = (
        key: keyof Filters,
        label: string,
        options: StatusOption[],
    ) => (
        <div className="flex min-w-44 flex-col gap-1">
            <label className="text-sm font-medium" htmlFor={`filter-${key}`}>
                {label}
            </label>
            <Select
                value={filters[key] ? String(filters[key]) : ALL}
                onValueChange={(value) => applyFilter(key, value)}
            >
                <SelectTrigger id={`filter-${key}`}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>Tous</SelectItem>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );

    return (
        <>
            <Head title="Événements" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-wrap items-end gap-4">
                    {sites.length > 1
                        ? filterSelect(
                              'site_id',
                              'Site',
                              sites.map((s) => ({
                                  value: String(s.id),
                                  label: s.name,
                              })),
                          )
                        : null}
                    {filterSelect('type', 'Type', TYPES)}
                    {filterSelect('review_status', 'Statut', statuses)}
                </div>

                {events.data.length === 0 ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>Aucun événement</CardTitle>
                            <CardDescription>
                                Aucun événement ne correspond à ces critères.
                            </CardDescription>
                        </CardHeader>
                    </Card>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {events.data.map((event) => (
                            <li key={event.id}>
                                <Link
                                    href={eventsShow(event.id)}
                                    className="flex items-center gap-4 p-4 transition-colors hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none"
                                    prefetch
                                >
                                    <span
                                        className={
                                            event.type === 'alert'
                                                ? 'text-destructive'
                                                : 'text-muted-foreground'
                                        }
                                        aria-label={
                                            event.type === 'alert'
                                                ? 'Alerte'
                                                : 'Détection'
                                        }
                                    >
                                        {event.type === 'alert' ? (
                                            <BellRing className="size-5" />
                                        ) : (
                                            <Eye className="size-5" />
                                        )}
                                    </span>
                                    <div className="flex min-w-0 flex-1 flex-col">
                                        <span className="truncate font-medium">
                                            {event.label_text} —{' '}
                                            {event.camera?.name}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            {formatDateTime(event.started_at)} ·
                                            durée{' '}
                                            {formatDuration(
                                                event.started_at,
                                                event.ended_at,
                                            )}
                                            {event.zones.length > 0
                                                ? ` · ${event.zones.join(', ')}`
                                                : ''}
                                        </span>
                                    </div>
                                    <EventStatusBadge
                                        status={event.review_status}
                                        label={event.review_status_label}
                                    />
                                    <ChevronRight className="size-4 text-muted-foreground" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                <div className="flex justify-between">
                    {events.meta.prev_cursor ? (
                        <Button variant="outline" asChild>
                            <Link
                                href={eventsIndex.url({
                                    mergeQuery: {
                                        cursor: events.meta.prev_cursor,
                                    },
                                })}
                                preserveScroll
                            >
                                Plus récents
                            </Link>
                        </Button>
                    ) : (
                        <span />
                    )}
                    {events.meta.next_cursor ? (
                        <Button variant="outline" asChild>
                            <Link
                                href={eventsIndex.url({
                                    mergeQuery: {
                                        cursor: events.meta.next_cursor,
                                    },
                                })}
                                preserveScroll
                            >
                                Plus anciens
                            </Link>
                        </Button>
                    ) : null}
                </div>
            </div>
        </>
    );
}

EventsIndex.layout = {
    breadcrumbs: [{ title: 'Événements', href: eventsIndex() }],
};
