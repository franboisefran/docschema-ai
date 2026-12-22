<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    use HasUuids;

    /**
     * @var array<int, string>
     */
    public const AVAILABLE_EVENTS = [
        'extraction.completed',
        'extraction.needs_review',
        'extraction.failed',
        'extraction.reviewed',
        'batch.completed',
        'webhook.test',
    ];

    protected $fillable = [
        'name',
        'url',
        'secret',
        'events',
        'extraction_template_id',
        'is_active',
    ];

    protected $hidden = [
        'secret',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'events' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ExtractionTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ExtractionTemplate::class, 'extraction_template_id');
    }

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class)->latest();
    }

    public function subscribesTo(string $event): bool
    {
        $events = $this->events ?? [];

        return in_array('*', $events, true) || in_array($event, $events, true);
    }
}
