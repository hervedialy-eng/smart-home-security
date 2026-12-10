export type CameraSourceType = 'test' | 'mac_webcam' | 'rtsp';

export type ManagedCamera = {
    id: number;
    name: string;
    site: { id: number; name: string };
    frigate_name: string;
    enabled: boolean;
    source_type: CameraSourceType;
    source_label: string;
    // Adresse avec mot de passe masqué ; l'adresse complète n'est jamais envoyée.
    source_url_masked: string | null;
    events_count: number;
    frigate_sync: string;
};

export type Option<T = string> = { value: T; label: string };
