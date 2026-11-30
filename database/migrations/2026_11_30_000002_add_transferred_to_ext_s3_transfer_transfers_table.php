<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('ext_s3_transfer_transfers', 'transferred')) {
            return;
        }

        Schema::table('ext_s3_transfer_transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('transferred')->nullable()->after('upload_id');
        });
    }

    public function down(): void
    {
        Schema::table('ext_s3_transfer_transfers', function (Blueprint $table) {
            $table->dropColumn('transferred');
        });
    }
};
