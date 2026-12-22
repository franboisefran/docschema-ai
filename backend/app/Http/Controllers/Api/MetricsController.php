<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Extraction\Enums\ExtractionStatus;
use App\Http\Controllers\Controller;
use App\Models\ExtractionBatch;
use App\Models\ExtractionJob;
use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;

class MetricsController extends Controller
{
    public function index(): JsonResponse
    {
        $jobs = ExtractionJob::query()
            ->with('template:id,name,slug')
            ->get();

        $totalJobs = $jobs->count();
        $completedJobs = 0;
        $needsReviewJobs = 0;
        $failedJobs = 0;
        $inFlightJobs = 0;
        $deduplicatedJobs = 0;
        $reviewedJobs = 0;
        $humanEditedFieldsCount = 0;

        $processedCount = 0;
        $firstPassHits = 0;
        $repairTriggered = 0;
        $repairRecovered = 0;

        $latencies = [];
        $promptTokens = 0;
        $completionTokens = 0;
        $totalTokens = 0;
        $totalCostUsd = 0.0;

        /** @var array<string, array<string, mixed>> $byTemplate */
        $byTemplate = [];

        /** @var array<string, array{field: string, code: string, count: int}> $issueBreakdown */
        $issueBreakdown = [];

        /** @var array<string, int> $editedFieldsBreakdown */
        $editedFieldsBreakdown = [];

        foreach ($jobs as $job) {
            $isDeduplicated = $job->reused_from_job_id !== null;

            if ($isDeduplicated) {
                $deduplicatedJobs++;
            }

            if ($job->reviewed_at !== null || ! empty($job->reviewed_data)) {
                $reviewedJobs++;
            }

            foreach (($job->review_diff ?? []) as $diffEntry) {
                if (! is_array($diffEntry) || ! is_string($diffEntry['field'] ?? null)) {
                    continue;
                }

                $fieldName = $diffEntry['field'];
                $editedFieldsBreakdown[$fieldName] = ($editedFieldsBreakdown[$fieldName] ?? 0) + 1;
                $humanEditedFieldsCount++;
            }

            match ($job->status) {
                ExtractionStatus::COMPLETED => $completedJobs++,
                ExtractionStatus::NEEDS_REVIEW => $needsReviewJobs++,
                ExtractionStatus::FAILED => $failedJobs++,
                default => $inFlightJobs++,
            };

            if (! $isDeduplicated && in_array($job->status, [ExtractionStatus::COMPLETED, ExtractionStatus::NEEDS_REVIEW], true)) {
                $processedCount++;

                if ($job->status === ExtractionStatus::COMPLETED && ($job->repair_attempts ?? 0) === 0 && empty($job->reviewed_data)) {
                    $firstPassHits++;
                }

                if (($job->repair_attempts ?? 0) > 0) {
                    $repairTriggered++;

                    if ($job->status === ExtractionStatus::COMPLETED) {
                        $repairRecovered++;
                    }
                }

                if ($job->processing_time_ms !== null) {
                    $latencies[] = $job->processing_time_ms;
                }
            }

            $promptTokens += (int) ($job->prompt_tokens ?? 0);
            $completionTokens += (int) ($job->completion_tokens ?? 0);
            $totalTokens += (int) ($job->total_tokens ?? 0);
            $totalCostUsd += (float) ($job->estimated_cost_usd ?? 0.0);

            $templateKey = $job->extraction_template_id ?? 'deleted';
            if (! isset($byTemplate[$templateKey])) {
                $byTemplate[$templateKey] = [
                    'template_id' => $job->extraction_template_id,
                    'template_name' => $job->template?->name ?? 'Template removido',
                    'template_slug' => $job->template?->slug,
                    'total_jobs' => 0,
                    'completed_jobs' => 0,
                    'needs_review_jobs' => 0,
                    'failed_jobs' => 0,
                    'total_tokens' => 0,
                    'estimated_cost_usd' => 0.0,
                    'latencies' => [],
                ];
            }

            $byTemplate[$templateKey]['total_jobs']++;
            if ($job->status === ExtractionStatus::COMPLETED) {
                $byTemplate[$templateKey]['completed_jobs']++;
            } elseif ($job->status === ExtractionStatus::NEEDS_REVIEW) {
                $byTemplate[$templateKey]['needs_review_jobs']++;
            } elseif ($job->status === ExtractionStatus::FAILED) {
                $byTemplate[$templateKey]['failed_jobs']++;
            }

            $byTemplate[$templateKey]['total_tokens'] += (int) ($job->total_tokens ?? 0);
            $byTemplate[$templateKey]['estimated_cost_usd'] += (float) ($job->estimated_cost_usd ?? 0.0);

            if (! $isDeduplicated && $job->processing_time_ms !== null) {
                $byTemplate[$templateKey]['latencies'][] = $job->processing_time_ms;
            }

            foreach (($job->validation_issues ?? []) as $issue) {
                if (! is_array($issue)) {
                    continue;
                }

                $field = (string) ($issue['field'] ?? 'unknown');
                $code = (string) ($issue['code'] ?? 'unknown');
                $key = "{$field}::{$code}";

                if (! isset($issueBreakdown[$key])) {
                    $issueBreakdown[$key] = [
                        'field' => $field,
                        'code' => $code,
                        'count' => 0,
                    ];
                }

                $issueBreakdown[$key]['count']++;
            }
        }

        $avgLatencyMs = $latencies !== []
            ? (int) round(array_sum($latencies) / count($latencies))
            : 0;

        $firstPassRate = $processedCount > 0
            ? round(($firstPassHits / $processedCount) * 100, 1)
            : 0.0;

        $selfHealingRecoveryRate = $repairTriggered > 0
            ? round(($repairRecovered / $repairTriggered) * 100, 1)
            : 0.0;

        $templateRows = array_values(array_map(static function (array $row): array {
            $avg = $row['latencies'] !== []
                ? (int) round(array_sum($row['latencies']) / count($row['latencies']))
                : 0;

            return [
                'template_id' => $row['template_id'],
                'template_name' => $row['template_name'],
                'template_slug' => $row['template_slug'],
                'total_jobs' => $row['total_jobs'],
                'completed_jobs' => $row['completed_jobs'],
                'needs_review_jobs' => $row['needs_review_jobs'],
                'failed_jobs' => $row['failed_jobs'],
                'avg_processing_time_ms' => $avg,
                'total_tokens' => $row['total_tokens'],
                'estimated_cost_usd' => round($row['estimated_cost_usd'], 6),
            ];
        }, $byTemplate));

        usort($templateRows, static fn (array $a, array $b): int => $b['total_jobs'] <=> $a['total_jobs']);

        $topIssues = array_values($issueBreakdown);
        usort($topIssues, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $topIssues = array_slice($topIssues, 0, 10);

        arsort($editedFieldsBreakdown);
        $mostEditedFields = [];

        foreach (array_slice($editedFieldsBreakdown, 0, 10, true) as $field => $count) {
            $mostEditedFields[] = [
                'field' => $field,
                'edits_count' => $count,
            ];
        }

        return response()->json([
            'data' => [
                'summary' => [
                    'total_jobs' => $totalJobs,
                    'total_batches' => ExtractionBatch::query()->count(),
                    'active_webhooks' => WebhookEndpoint::query()->where('is_active', true)->count(),
                    'completed_jobs' => $completedJobs,
                    'needs_review_jobs' => $needsReviewJobs,
                    'failed_jobs' => $failedJobs,
                    'in_flight_jobs' => $inFlightJobs,
                    'deduplicated_jobs' => $deduplicatedJobs,
                    'reviewed_jobs' => $reviewedJobs,
                    'human_edited_fields_count' => $humanEditedFieldsCount,
                    'first_pass_accuracy_rate' => $firstPassRate,
                    'self_healing_triggered_jobs' => $repairTriggered,
                    'self_healing_recovery_rate' => $selfHealingRecoveryRate,
                    'avg_processing_time_ms' => $avgLatencyMs,
                    'total_prompt_tokens' => $promptTokens,
                    'total_completion_tokens' => $completionTokens,
                    'total_tokens' => $totalTokens,
                    'total_estimated_cost_usd' => round($totalCostUsd, 6),
                ],
                'by_template' => $templateRows,
                'top_validation_issues' => $topIssues,
                'most_edited_fields' => $mostEditedFields,
            ],
        ]);
    }
}
