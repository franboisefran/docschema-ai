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
            $table->unsignedInteger('template_version')->default(1)->after('extraction_template_id');
            $table->jsonb('validation_rules_snapshot')->nullable()->after('schema_snapshot');
            $table->decimal('confidence_threshold_snapshot', 3, 2)->default(0.75)->after('validation_rules_snapshot');
            $table->jsonb('validation_issues')->nullable()->after('extracted_data');
            $table->unsignedTinyInteger('repair_attempts')->default(0)->after('validation_issues');
            $table->jsonb('repair_history')->nullable()->after('repair_attempts');
        });
    }

    public function down(): void
    {
        Schema::table('extraction_jobs', function (Blueprint $table): void {
            $table->dropColumn([
                'template_version',
                'validation_rules_snapshot',
                'confidence_threshold_snapshot',
                'validation_issues',
                'repair_attempts',
                'repair_history',
            ]);
        });
    }
};
