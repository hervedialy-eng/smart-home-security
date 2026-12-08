<?php

namespace App\Services\Frigate;

use Illuminate\Support\Facades\Validator;

/**
 * Message « frigate/reviews » validé. Seuls les champs utiles sont retenus :
 * les sous-étiquettes (noms reconnus, plaques) sont volontairement ignorées,
 * la reconnaissance faciale restant désactivée jusqu'à validation juridique.
 */
final readonly class ReviewMessage
{
    public const string ID_PATTERN = '/^[A-Za-z0-9._-]{1,64}$/';

    /**
     * @param  list<string>  $objects
     * @param  list<string>  $zones
     * @param  list<string>  $detections
     */
    public function __construct(
        public string $type,
        public string $reviewId,
        public string $camera,
        public string $severity,
        public float $startTime,
        public ?float $endTime,
        public array $objects,
        public array $zones,
        public array $detections,
    ) {}

    /**
     * @param  array<mixed>  $payload
     */
    public static function fromPayload(array $payload): self
    {
        $validator = Validator::make($payload, [
            'type' => ['required', 'string', 'in:new,update,end'],
            'after' => ['required', 'array'],
            'after.id' => ['required', 'string', 'regex:'.self::ID_PATTERN],
            'after.camera' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,64}$/'],
            'after.severity' => ['required', 'string', 'in:alert,detection'],
            'after.start_time' => ['required', 'numeric', 'min:0'],
            'after.end_time' => ['nullable', 'numeric', 'gte:after.start_time'],
            'after.data' => ['nullable', 'array'],
            'after.data.objects' => ['nullable', 'array', 'max:20'],
            'after.data.objects.*' => ['string', 'regex:/^[A-Za-z0-9_ -]{1,32}$/'],
            'after.data.zones' => ['nullable', 'array', 'max:20'],
            'after.data.zones.*' => ['string', 'regex:/^[A-Za-z0-9_-]{1,64}$/'],
            'after.data.detections' => ['nullable', 'array', 'max:50'],
            'after.data.detections.*' => ['string', 'regex:'.self::ID_PATTERN],
        ]);

        if ($validator->fails()) {
            // Seuls les noms de champs fautifs sont remontés, jamais les valeurs.
            throw new InvalidFrigateMessage('Champs invalides : '.implode(', ', $validator->errors()->keys()));
        }

        /** @var array{type: string, after: array{id: string, camera: string, severity: string, start_time: int|float|string, end_time?: int|float|string|null, data?: array{objects?: list<string>, zones?: list<string>, detections?: list<string>}|null}} $valid */
        $valid = $validator->validated();
        $after = $valid['after'];
        $data = $after['data'] ?? [];

        $endTime = $after['end_time'] ?? null;

        return new self(
            type: $valid['type'],
            reviewId: $after['id'],
            camera: $after['camera'],
            severity: $after['severity'],
            startTime: (float) $after['start_time'],
            endTime: $endTime === null ? null : (float) $endTime,
            objects: array_values(array_unique(array_map('strtolower', $data['objects'] ?? []))),
            zones: array_values(array_unique($data['zones'] ?? [])),
            detections: array_values(array_unique($data['detections'] ?? [])),
        );
    }

    public function isEnd(): bool
    {
        return $this->type === 'end';
    }
}
