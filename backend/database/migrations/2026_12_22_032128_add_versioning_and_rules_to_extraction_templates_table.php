<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extraction_templates', function (Blueprint $table): void {
            $table->unsignedInteger('version')->default(1)->after('fields');
            $table->jsonb('validation_rules')->nullable()->after('version');
            $table->decimal('confidence_threshold', 3, 2)->default(0.75)->after('validation_rules');
        });
    }

    public function down(): void
    {
        Schema::table('extraction_templates', function (Blueprint $table): void {
            $table->dropColumn([
                'version',
                'validation_rules',
                'confidence_threshold',
            ]);
        });
    }
};
