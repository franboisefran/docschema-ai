<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_endpoints', function (Blueprint $table): void {
            $table->text('secret')->change();
        });

        DB::table('webhook_endpoints')
            ->select(['id', 'secret'])
            ->get()
            ->each(function (object $row): void {
                try {
                    Crypt::decryptString((string) $row->secret);
                } catch (DecryptException) {
                    DB::table('webhook_endpoints')
                        ->where('id', $row->id)
                        ->update(['secret' => Crypt::encryptString((string) $row->secret)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('webhook_endpoints', function (Blueprint $table): void {
            $table->string('secret', 128)->change();
        });
    }
};
