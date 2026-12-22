<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extraction_template_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('extraction_template_id')
                ->constrained('extraction_templates')
                ->cascadeOnDelete();

            $table->unsignedInteger('version');
            $table->jsonb('fields');
            $table->jsonb('validation_rules')->nullable();
            $table->decimal('confidence_threshold', 3, 2)->default(0.75);
            $table->string('change_note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['extraction_template_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extraction_template_versions');
    }
};
