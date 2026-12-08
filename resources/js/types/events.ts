export type EventMedia = {
    id: number;
    kind: 'snapshot' | 'clip';
    label: string;
    content_type: string;
    url: string;
    protected: boolean;
    retained: boolean;
    expired: boolean;
    retention_until: string | null;
};

export type SecurityEvent = {
    id: number;
    site_id: number;
    camera?: { id: number; name: string };
    type: string;
    label: string | null;
    label_text: string;
    objects: string[];
    zones: string[];
    confidence: number | null;
    started_at: string;
    ended_at: string | null;
    review_status: string;
    review_status_label: string;
    reviewed_at: string | null;
    reviewer?: string | null;
    review_note: string | null;
    media?: EventMedia[];
};

export type StatusOption = { value: string; label: string };
