import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    index as camerasIndex,
    store as camerasStore,
    update as camerasUpdate,
} from '@/routes/cameras';
import type { CameraSourceType, ManagedCamera, Option } from '@/types/cameras';

const HELP: Record<CameraSourceType, string> = {
    mac_webcam:
        'Lancez d’abord scripts/webcam-mac.sh dans le Terminal du Mac et laissez la fenêtre ouverte. Docker ne peut pas lire la webcam directement : ce script la diffuse en local, sans rien ouvrir sur le réseau.',
    rtsp: 'Copiez l’adresse rtsp://… affichée par l’application du téléphone ou de la caméra (même Wi-Fi que le Mac). Si l’adresse contient un mot de passe, il est chiffré et ne sera plus jamais affiché en clair.',
    test: 'Image de test générée par la plateforme, sans caméra réelle. Utile pour vérifier que tout fonctionne.',
};

export default function CameraForm({
    camera,
    sites,
    sources,
}: {
    camera: ManagedCamera | null;
    sites: { id: number; name: string }[];
    sources: Option<CameraSourceType>[];
}) {
    const editing = camera !== null;

    const form = useForm({
        site_id: String(camera?.site.id ?? sites[0]?.id ?? ''),
        name: camera?.name ?? '',
        source_type: (camera?.source_type ?? 'mac_webcam') as CameraSourceType,
        source_url: '',
        enabled: camera?.enabled ?? true,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (editing) {
            form.put(camerasUpdate(camera.id).url);
        } else {
            form.transform((data) => ({
                ...data,
                site_id: Number(data.site_id),
            }));
            form.post(camerasStore().url);
        }
    };

    const title = editing
        ? `Modifier « ${camera.name} »`
        : 'Ajouter une caméra';

    return (
        <>
            <Head title={title} />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card className="max-w-2xl">
                    <CardHeader>
                        <CardTitle>{title}</CardTitle>
                        <CardDescription>
                            Après l’enregistrement, Frigate redémarre pour
                            prendre la caméra en compte (environ 30 secondes).
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
                            {!editing && sites.length > 1 && (
                                <div className="grid gap-2">
                                    <Label htmlFor="site_id">Site</Label>
                                    <Select
                                        value={form.data.site_id}
                                        onValueChange={(v) =>
                                            form.setData('site_id', v)
                                        }
                                    >
                                        <SelectTrigger id="site_id">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {sites.map((site) => (
                                                <SelectItem
                                                    key={site.id}
                                                    value={String(site.id)}
                                                >
                                                    {site.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={form.errors.site_id} />
                                </div>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="name">Nom de la caméra</Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    placeholder="Ex. : Bureau, Entrée, Téléphone salon"
                                    required
                                    maxLength={100}
                                />
                                <InputError message={form.errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="source_type">
                                    Source vidéo
                                </Label>
                                <Select
                                    value={form.data.source_type}
                                    onValueChange={(v) =>
                                        form.setData(
                                            'source_type',
                                            v as CameraSourceType,
                                        )
                                    }
                                >
                                    <SelectTrigger id="source_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {sources.map((s) => (
                                            <SelectItem
                                                key={s.value}
                                                value={s.value}
                                            >
                                                {s.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-sm text-muted-foreground">
                                    {HELP[form.data.source_type]}
                                </p>
                                <InputError message={form.errors.source_type} />
                            </div>

                            {form.data.source_type === 'rtsp' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="source_url">
                                        Adresse du flux
                                    </Label>
                                    <Input
                                        id="source_url"
                                        value={form.data.source_url}
                                        onChange={(e) =>
                                            form.setData(
                                                'source_url',
                                                e.target.value,
                                            )
                                        }
                                        placeholder={
                                            camera?.source_url_masked
                                                ? `Actuelle : ${camera.source_url_masked} (laisser vide pour la garder)`
                                                : 'rtsp://192.168.1.25:8554/live'
                                        }
                                        autoComplete="off"
                                        spellCheck={false}
                                    />
                                    <InputError
                                        message={form.errors.source_url}
                                    />
                                </div>
                            )}

                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="enabled"
                                    checked={form.data.enabled}
                                    onCheckedChange={(v) =>
                                        form.setData('enabled', v === true)
                                    }
                                />
                                <Label htmlFor="enabled">Caméra active</Label>
                            </div>

                            <div className="flex gap-2">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {editing ? 'Enregistrer' : 'Ajouter'}
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={camerasIndex()}>Annuler</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

CameraForm.layout = {
    breadcrumbs: [{ title: 'Caméras', href: camerasIndex() }],
};
