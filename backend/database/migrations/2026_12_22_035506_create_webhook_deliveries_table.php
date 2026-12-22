<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('webhook_endpoint_id')
                ->constrained('webhook_endpoints')
                ->cascadeOnDelete();
            $table->foreignUuid('extraction_job_id')
                ->nullable()
                ->constrained('extraction_jobs')
                ->nullOnDelete();
            $table->foreignUuid('extraction_batch_id')
                ->nullable()
                ->constrained('extraction_batches')
                ->nullOnDelete();

            $table->string('event', 64)->index();
            $table->jsonb('payload');
            $table->string('signature', 128);
            $table->unsignedBigInteger('signature_timestamp');
            $table->string('status', 24)->default('pending')->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('response_body')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
