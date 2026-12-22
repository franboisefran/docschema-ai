<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Domain\Extraction\Services\WebhookDispatcher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExtractionBatch extends Model
{
    use HasUuids;

    protected $fillable = [
        'name',
        'extraction_template_id',
        'template_version',
        'laravel_batch_id',
        'total_files',
        'status',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template_version' => 'integer',
            'total_files' => 'integer',
            'finished_at' => 'datetime',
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
     * @return HasMany<ExtractionJob, $this>
     */
    public function jobs(): HasMany
    {
        return $this->hasMany(ExtractionJob::class, 'extraction_batch_id');
    }

    public function refreshStatus(): void
    {
        $wasFinished = $this->finished_at !== null;

        $counts = $this->jobs()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $pending = (int) ($counts[ExtractionStatus::PENDING->value] ?? 0);
        $processing = (int) ($counts[ExtractionStatus::PROCESSING->value] ?? 0);
        $completed = (int) ($counts[ExtractionStatus::COMPLETED->value] ?? 0);
        $needsReview = (int) ($counts[ExtractionStatus::NEEDS_REVIEW->value] ?? 0);
        $failed = (int) ($counts[ExtractionStatus::FAILED->value] ?? 0);

        $total = $pending + $processing + $completed + $needsReview + $failed;

        if ($total === 0) {
            return;
        }

        if ($pending === 0 && $processing === 0) {
            $status = match (true) {
                $failed === $total => 'failed',
                $failed > 0 || $needsReview > 0 => 'completed_with_warnings',
                default => 'completed',
            };

            $this->update([
                'status' => $status,
                'finished_at' => $this->finished_at ?? now(),
            ]);

            if (! $wasFinished) {
                app(WebhookDispatcher::class)->dispatchBatchCompleted($this->fresh() ?? $this);
            }

            return;
        }

        $this->update([
            'status' => $processing > 0 || ($completed + $needsReview + $failed) > 0 ? 'processing' : 'pending',
        ]);
    }
}
