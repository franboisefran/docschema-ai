<?php

declare(strict_types=1);

use App\Domain\Extraction\Enums\ExtractionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extraction_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('extraction_template_id')
                ->nullable()
                ->constrained('extraction_templates')
                ->nullOnDelete();

            $table->string('original_filename');
            $table->string('stored_path');
            $table->unsignedBigInteger('file_size_bytes');

            $table->string('status')
                ->default(ExtractionStatus::PENDING->value)
                ->index();

            $table->jsonb('schema_snapshot');
            $table->jsonb('extracted_data')->nullable();
            $table->jsonb('reviewed_data')->nullable();

            $table->string('driver')->nullable();
            $table->string('model')->nullable();
            $table->unsignedInteger('processing_time_ms')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extraction_jobs');
    }
};
