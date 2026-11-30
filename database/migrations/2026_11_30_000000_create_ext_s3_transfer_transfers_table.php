<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ext_s3_transfer_transfers')) {
            return;
        }

        Schema::create('ext_s3_transfer_transfers', function (Blueprint $table) {
            $table->increments('id');
            $table->char('uuid', 36)->unique();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id');
            $table->string('s3_key');
            $table->string('file_path');
            $table->string('direction');
            $table->string('status')->default('pending');
            $table->text('error')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();

            $table->index(['server_id', 'direction', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_s3_transfer_transfers');
    }
};
