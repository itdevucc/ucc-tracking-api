<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hapag_live_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracking_container_id')->constrained()->cascadeOnDelete();
            $table->string('event_id', 191);
            $table->dateTime('received_at');
            $table->json('payload');
            $table->unique(['tracking_container_id', 'event_id']);
        });

        Schema::table('hapag_live_temperature_readings', function (Blueprint $table) {
            $table->decimal('ambient_temperature_celsius', 6, 2)->nullable();
            $table->decimal('supply_air_celsius', 6, 2)->nullable();
            $table->decimal('setpoint_celsius', 6, 2)->nullable();
            $table->string('power_status', 32)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hapag_live_temperature_readings', function (Blueprint $table) {
            $table->dropColumn(['ambient_temperature_celsius', 'supply_air_celsius', 'setpoint_celsius', 'power_status', 'latitude', 'longitude']);
        });

        Schema::dropIfExists('hapag_live_events');
    }
};
