<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hapag_live_temperature_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracking_container_id')->constrained()->cascadeOnDelete();
            $table->dateTime('measured_at');
            $table->decimal('temperature_celsius', 6, 2);
            $table->timestamps();
            $table->unique(['tracking_container_id', 'measured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hapag_live_temperature_readings');
    }
};
