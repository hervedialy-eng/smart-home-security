import { Badge } from '@/components/ui/badge';

const VARIANTS: Record<
    string,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    detected: 'outline',
    notified: 'destructive',
    in_review: 'default',
    confirmed: 'destructive',
    false_alarm: 'secondary',
    ignored: 'secondary',
    closed: 'secondary',
};

export function EventStatusBadge({
    status,
    label,
}: {
    status: string;
    label: string;
}) {
    return <Badge variant={VARIANTS[status] ?? 'outline'}>{label}</Badge>;
}
