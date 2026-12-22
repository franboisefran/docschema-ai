<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extraction_jobs', function (Blueprint $table): void {
            $table->foreignUuid('extraction_batch_id')
                ->nullable()
                ->after('extraction_template_id')
                ->constrained('extraction_batches')
                ->nullOnDelete();

            $table->string('file_sha256', 64)->nullable()->after('file_size_bytes');
            $table->uuid('reused_from_job_id')->nullable()->after('file_sha256');

            $table->unsignedInteger('prompt_tokens')->nullable()->after('processing_time_ms');
            $table->unsignedInteger('completion_tokens')->nullable()->after('prompt_tokens');
            $table->unsignedInteger('total_tokens')->nullable()->after('completion_tokens');
            $table->decimal('estimated_cost_usd', 10, 6)->nullable()->after('total_tokens');

            $table->index(['file_sha256', 'extraction_template_id', 'template_version'], 'extraction_jobs_idempotency_idx');
            $table->foreign('reused_from_job_id')
                ->references('id')
                ->on('extraction_jobs')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('extraction_jobs', function (Blueprint $table): void {
            $table->dropForeign(['extraction_batch_id']);
            $table->dropForeign(['reused_from_job_id']);
            $table->dropIndex('extraction_jobs_idempotency_idx');

            $table->dropColumn([
                'extraction_batch_id',
                'file_sha256',
                'reused_from_job_id',
                'prompt_tokens',
                'completion_tokens',
                'total_tokens',
                'estimated_cost_usd',
            ]);
        });
    }
};
