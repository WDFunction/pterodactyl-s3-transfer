<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('ext_s3_transfer_transfers', 'upload_id')) {
            return;
        }

        Schema::table('ext_s3_transfer_transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('size')->nullable()->after('file_path');
            $table->string('upload_id')->nullable()->after('size');
        });
    }

    public function down(): void
    {
        Schema::table('ext_s3_transfer_transfers', function (Blueprint $table) {
            $table->dropColumn(['size', 'upload_id']);
        });
    }
};
