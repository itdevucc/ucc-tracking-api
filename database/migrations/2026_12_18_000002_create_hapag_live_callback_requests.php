<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {

        Schema::create('hapag_live_callback_requests', function (Blueprint $table) {

            $table->uuid('id')->primary();

            $table->dateTime('received_at', 6)->index();

            $table->dateTime('finished_at', 6)->nullable();

            $table->string('method', 32);

            $table->text('content_type')->nullable();

            $table->unsignedBigInteger('body_bytes');

            $table->string('payload_encoding', 12);

            $table->longText('payload');

            $table->string('status', 24)->index();

            $table->unsignedSmallInteger('http_status')->nullable();

            $table->string('reason', 100)->nullable()->index();

            $table->json('error_details')->nullable();

        });

    }

    public function down(): void
    {

        Schema::dropIfExists('hapag_live_callback_requests');

    }
};
