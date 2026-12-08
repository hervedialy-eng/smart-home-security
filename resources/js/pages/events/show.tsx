import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Lock } from 'lucide-react';
import type { FormEvent } from 'react';
import { EventStatusBadge } from '@/components/event-status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime, formatDuration } from '@/lib/format';
import { index as eventsIndex, review as reviewRoute } from '@/routes/events';
import type { EventMedia, SecurityEvent, StatusOption } from '@/types/events';

function MediaViewer({ media }: { media: EventMedia }) {
    if (media.expired) {
        return (
            <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                {media.label} : durée de conservation dépassée, fichier effacé.
            </p>
        );
    }

    return (
        <figure className="flex flex-col gap-2">
            {media.kind === 'snapshot' ? (
                <img
                    src={media.url}
                    alt="Capture de l’événement"
                    loading="lazy"
                    className="w-full rounded-lg border bg-muted object-contain"
                />
            ) : (
                <video
                    src={media.url}
                    controls
                    preload="none"
                    playsInline
                    className="w-full rounded-lg border bg-black"
                >
                    Votre navigateur ne peut pas lire ce clip.
                </video>
            )}
            <figcaption className="flex items-center gap-2 text-xs text-muted-foreground">
                {media.label}
                {media.protected ? (
                    <span className="flex items-center gap-1">
                        <Lock className="size-3" /> preuve protégée
                        {media.retained
                            ? ' (conservée par Frigate)'
                            : ' (conservation en cours)'}
                    </span>
                ) : media.retention_until ? (
                    <span>
                        conservé jusqu’au{' '}
                        {formatDateTime(media.retention_until)}
                    </span>
                ) : null}
            </figcaption>
        </figure>
    );
}

function ReviewForm({
    event,
    transitions,
}: {
    event: SecurityEvent;
    transitions: StatusOption[];
}) {
    const form = useForm({ status: '', note: event.review_note ?? '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.submit(reviewRoute(event.id), { preserveScroll: true });
    };

    if (transitions.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Cet incident est clos.
            </p>
        );
    }

    return (
        <form onSubmit={submit} className="flex flex-col gap-4">
            <div className="flex flex-col gap-2">
                <Label htmlFor="review-status">Nouveau statut</Label>
                <Select
                    value={form.data.status}
                    onValueChange={(value) => form.setData('status', value)}
                >
                    <SelectTrigger id="review-status">
                        <SelectValue placeholder="Choisir…" />
                    </SelectTrigger>
                    <SelectContent>
                        {transitions.map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError message={form.errors.status} />
            </div>
            <div className="flex flex-col gap-2">
                <Label htmlFor="review-note">Note (facultative)</Label>
                <textarea
                    id="review-note"
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                    maxLength={1000}
                    rows={3}
                    className="rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                />
                <InputError message={form.errors.note} />
            </div>
            <Button
                type="submit"
                disabled={form.processing || form.data.status === ''}
            >
                Enregistrer
            </Button>
        </form>
    );
}

export default function EventShow({
    event,
    can_review,
    transitions,
}: {
    event: { data: SecurityEvent };
    can_review: boolean;
    transitions: StatusOption[];
}) {
    const data = event.data;
    const media = data.media ?? [];

    return (
        <>
            <Head title={`${data.label_text} — ${data.camera?.name ?? ''}`} />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <div>
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={eventsIndex()}>
                            <ArrowLeft className="size-4" /> Tous les événements
                        </Link>
                    </Button>
                </div>
                <div className="grid gap-4 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <CardTitle>
                                        {data.label_text} — {data.camera?.name}
                                    </CardTitle>
                                    <CardDescription>
                                        {formatDateTime(data.started_at)} ·
                                        durée{' '}
                                        {formatDuration(
                                            data.started_at,
                                            data.ended_at,
                                        )}
                                    </CardDescription>
                                </div>
                                <EventStatusBadge
                                    status={data.review_status}
                                    label={data.review_status_label}
                                />
                            </div>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            {media.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Aucune capture disponible pour cet
                                    événement.
                                </p>
                            ) : (
                                media.map((m) => (
                                    <MediaViewer key={m.id} media={m} />
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <div className="flex flex-col gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Détails</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                                    <dt className="text-muted-foreground">
                                        Type
                                    </dt>
                                    <dd>
                                        {data.type === 'alert'
                                            ? 'Alerte'
                                            : 'Détection'}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Objets
                                    </dt>
                                    <dd>{data.objects.join(', ') || '—'}</dd>
                                    <dt className="text-muted-foreground">
                                        Zones
                                    </dt>
                                    <dd>{data.zones.join(', ') || '—'}</dd>
                                    <dt className="text-muted-foreground">
                                        Revu par
                                    </dt>
                                    <dd>
                                        {data.reviewer
                                            ? `${data.reviewer}, ${formatDateTime(data.reviewed_at)}`
                                            : '—'}
                                    </dd>
                                    {data.review_note ? (
                                        <>
                                            <dt className="text-muted-foreground">
                                                Note
                                            </dt>
                                            <dd className="whitespace-pre-line">
                                                {data.review_note}
                                            </dd>
                                        </>
                                    ) : null}
                                </dl>
                            </CardContent>
                        </Card>

                        {can_review ? (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Qualifier l’incident</CardTitle>
                                    <CardDescription>
                                        Une intrusion confirmée protège ses
                                        images de toute suppression automatique.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <ReviewForm
                                        key={data.review_status}
                                        event={data}
                                        transitions={transitions}
                                    />
                                </CardContent>
                            </Card>
                        ) : null}
                    </div>
                </div>
            </div>
        </>
    );
}

EventShow.layout = {
    breadcrumbs: [{ title: 'Événements', href: eventsIndex() }],
};
