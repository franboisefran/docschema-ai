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
            $table->jsonb('review_diff')->nullable()->after('reviewed_data');
            $table->timestamp('reviewed_at')->nullable()->after('review_diff');
        });
    }

    public function down(): void
    {
        Schema::table('extraction_jobs', function (Blueprint $table): void {
            $table->dropColumn([
                'review_diff',
                'reviewed_at',
            ]);
        });
    }
};
