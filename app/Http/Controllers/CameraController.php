<?php

namespace App\Http\Controllers;

use App\Enums\CameraSource;
use App\Enums\SiteRole;
use App\Jobs\SyncFrigateConfig;
use App\Models\Camera;
use App\Models\Site;
use App\Rules\StreamUrl;
use App\Services\AuditLogger;
use App\Services\Frigate\ConfigSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page Caméras : ajout, modification, activation et suppression des caméras d'un site.
 * Réservée aux administrateurs du site. Chaque changement régénère la configuration
 * Frigate/go2rtc (SyncFrigateConfig).
 */
class CameraController extends Controller
{
    public function index(Request $request, ConfigSync $sync): Response
    {
        $siteIds = $this->administeredSiteIds($request);

        $cameras = Camera::query()
            ->with('site:id,name')
            ->withCount('events')
            ->whereIn('site_id', $siteIds)
            ->orderBy('site_id')
            ->orderBy('name')
            ->get()
            ->map(fn (Camera $camera) => $this->present($camera));

        return Inertia::render('cameras/index', [
            'cameras' => $cameras,
            'frigate_sync' => $sync->lastResult(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('cameras/form', [
            'camera' => null,
            ...$this->formOptions($request),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, ConfigSync $sync): RedirectResponse
    {
        $data = $request->validate([
            'site_id' => ['required', 'integer', Rule::in($this->administeredSiteIds($request))],
            ...$this->rules(null),
        ]);

        $site = Site::query()->findOrFail((int) $data['site_id']);
        Gate::authorize('administer', $site);

        $camera = $site->cameras()->create([
            'name' => $data['name'],
            'frigate_name' => $this->uniqueFrigateName($data['name']),
            'source_type' => $data['source_type'],
            'source_url' => $data['source_type'] === CameraSource::Rtsp->value ? $data['source_url'] : null,
            'enabled' => $data['enabled'] ?? true,
        ]);

        // Jamais l'adresse du flux dans le journal : elle peut contenir un mot de passe.
        $audit->record('camera.created', $camera, ['via' => 'web', 'source' => $camera->source_type->value], $site);
        $this->syncFrigate($sync);
        $this->toast('success', "Caméra « {$camera->name} » ajoutée. Frigate redémarre pour la prendre en compte.");

        return to_route('cameras.index');
    }

    public function edit(Request $request, Camera $camera): Response
    {
        Gate::authorize('administer', $camera->site);

        return Inertia::render('cameras/form', [
            'camera' => $this->present($camera->loadCount('events')),
            ...$this->formOptions($request),
        ]);
    }

    public function update(Request $request, Camera $camera, AuditLogger $audit, ConfigSync $sync): RedirectResponse
    {
        Gate::authorize('administer', $camera->site);

        $data = $request->validate($this->rules($camera));
        $source = CameraSource::from($data['source_type']);

        $camera->name = $data['name'];
        $camera->source_type = $source;
        $camera->enabled = (bool) ($data['enabled'] ?? $camera->enabled);

        if ($source !== CameraSource::Rtsp) {
            $camera->source_url = null;
        } elseif (($data['source_url'] ?? '') !== '') {
            // Champ vide : l'adresse actuelle (masquée à l'écran) est conservée.
            $camera->source_url = $data['source_url'];
        }

        $changed = array_keys($camera->getDirty());
        $camera->save();

        $audit->record('camera.updated', $camera, ['via' => 'web', 'fields' => $changed], $camera->site);
        $this->syncFrigate($sync);
        $this->toast('success', "Caméra « {$camera->name} » mise à jour.");

        return to_route('cameras.index');
    }

    public function toggle(Camera $camera, AuditLogger $audit, ConfigSync $sync): RedirectResponse
    {
        Gate::authorize('administer', $camera->site);

        $camera->enabled = ! $camera->enabled;

        if (! $camera->enabled) {
            // Caméra arrêtée : plus d'état attendu de Frigate (pas de fausse alerte d'écart).
            $camera->frigate_desired = null;
            $camera->frigate_reported = null;
        }

        $camera->save();

        $audit->record($camera->enabled ? 'camera.enabled' : 'camera.disabled', $camera, [], $camera->site);
        $this->syncFrigate($sync);

        $this->toast('success', $camera->enabled
            ? "Caméra « {$camera->name} » activée."
            : "Caméra « {$camera->name} » désactivée.");

        return back();
    }

    public function destroy(Camera $camera, AuditLogger $audit, ConfigSync $sync): RedirectResponse
    {
        Gate::authorize('administer', $camera->site);

        // Supprimer la caméra effacerait ses événements (preuves) : on la désactive plutôt.
        if ($camera->events()->exists()) {
            $this->toast('error', "« {$camera->name} » a des événements enregistrés : supprimer la caméra effacerait ces preuves. Désactivez-la à la place.");

            return back();
        }

        $name = $camera->name;
        $site = $camera->site;
        $audit->record('camera.deleted', $camera, ['frigate_name' => $camera->frigate_name], $site);
        $camera->delete();
        $this->syncFrigate($sync);

        $this->toast('success', "Caméra « {$name} » supprimée.");

        return to_route('cameras.index');
    }

    public function sync(Request $request, ConfigSync $sync): RedirectResponse
    {
        $this->administeredSiteIds($request);
        $this->syncFrigate($sync);

        $this->toast('success', 'Synchronisation avec Frigate demandée.');

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?Camera $camera): array
    {
        $keepsUrl = $camera !== null && $camera->source_url !== null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'source_type' => ['required', Rule::enum(CameraSource::class)],
            'source_url' => [
                // Uniquement pour une caméra réseau ou un téléphone. En modification,
                // laisser vide conserve l'adresse déjà enregistrée (jamais réaffichée).
                'exclude_unless:source_type,'.CameraSource::Rtsp->value,
                $keepsUrl ? 'nullable' : 'required',
                new StreamUrl,
            ],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return list<int>
     */
    private function administeredSiteIds(Request $request): array
    {
        /** @var list<int> $ids */
        $ids = $request->user()->sites()
            ->wherePivot('role', SiteRole::Admin->value)
            ->pluck('sites.id')->map(fn ($id) => (int) $id)->values()->all();

        abort_if($ids === [], 403);

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Request $request): array
    {
        return [
            'sites' => Site::query()
                ->whereIn('id', $this->administeredSiteIds($request))
                ->orderBy('name')
                ->get(['id', 'name']),
            'sources' => array_map(
                fn (CameraSource $s) => ['value' => $s->value, 'label' => $s->label()],
                CameraSource::cases(),
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Camera $camera): array
    {
        return [
            'id' => $camera->id,
            'name' => $camera->name,
            'site' => ['id' => $camera->site_id, 'name' => $camera->site->name],
            'frigate_name' => $camera->frigate_name,
            'enabled' => $camera->enabled,
            'source_type' => $camera->source_type->value,
            'source_label' => $camera->source_type->label(),
            // Mot de passe masqué : l'adresse complète n'est jamais renvoyée au navigateur.
            'source_url_masked' => $camera->maskedSourceUrl(),
            'events_count' => (int) $camera->getAttribute('events_count'),
            'frigate_sync' => $camera->frigateSyncState(),
        ];
    }

    private function uniqueFrigateName(string $name): string
    {
        $base = Str::limit(Str::slug(Str::ascii($name), '_'), 40, '') ?: 'camera';
        $candidate = $base;
        $i = 2;

        while (Camera::where('frigate_name', $candidate)->exists()) {
            $candidate = "{$base}_{$i}";
            $i++;
        }

        return $candidate;
    }

    private function toast(string $type, string $message): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }

    private function syncFrigate(ConfigSync $sync): void
    {
        $sync->markPending();
        SyncFrigateConfig::dispatch()->onQueue(config('smarthome.queues.normal'));
    }
}
