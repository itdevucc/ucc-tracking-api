<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_logs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('created_at')->index();
            $table->string('module', 32);
            $table->string('level', 16);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->boolean('tracking_noise')->default(false);
            $table->text('message');
            $table->json('context')->nullable();
            $table->string('exception')->nullable();
            $table->text('trace')->nullable();
            $table->index(['tracking_noise', 'id']);
            $table->index(['module', 'id']);
            $table->index(['level', 'id']);
            $table->index(['http_status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_logs');
    }
};
