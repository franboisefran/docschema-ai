<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extraction_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->foreignUuid('extraction_template_id')
                ->nullable()
                ->constrained('extraction_templates')
                ->nullOnDelete();
            $table->unsignedInteger('template_version')->default(1);
            $table->string('laravel_batch_id')->nullable()->index();
            $table->unsignedInteger('total_files')->default(0);
            $table->string('status')->default('pending')->index();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extraction_batches');
    }
};
