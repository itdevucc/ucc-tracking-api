<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {

        Schema::table('tracking_containers', function (Blueprint $table) {

            $table->unique(['tracking_shipment_id', 'id'], 'container_shipment_id_unique');

        });

        Schema::create('tracking_bls', function (Blueprint $table) {

            $table->id();

            $table->foreignId('tracking_shipment_id')->constrained()->cascadeOnDelete();

            $table->string('bl_number', 100);

            $table->timestamps();

            $table->unique(['tracking_shipment_id', 'bl_number']);

            $table->unique(['tracking_shipment_id', 'id'], 'bl_shipment_id_unique');

        });

        Schema::create('tracking_container_bl', function (Blueprint $table) {

            $table->foreignId('tracking_shipment_id');

            $table->foreignId('tracking_container_id');

            $table->foreignId('tracking_bl_id');

            $table->dateTime('first_seen_at');

            $table->dateTime('last_seen_at');

            $table->primary(['tracking_container_id', 'tracking_bl_id']);

            $table->index('tracking_bl_id');

            $table->foreign(['tracking_shipment_id', 'tracking_container_id'], 'link_container_fk')
                ->references(['tracking_shipment_id', 'id'])->on('tracking_containers')->cascadeOnDelete();

            $table->foreign(['tracking_shipment_id', 'tracking_bl_id'], 'link_bl_fk')
                ->references(['tracking_shipment_id', 'id'])->on('tracking_bls')->cascadeOnDelete();

        });

    }

    public function down(): void
    {

        Schema::dropIfExists('tracking_container_bl');

        Schema::dropIfExists('tracking_bls');

        Schema::table('tracking_containers', fn (Blueprint $table) => $table->dropUnique('container_shipment_id_unique'));

    }
};
