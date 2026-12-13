<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin FloorMap as HTD-IT (2026-12-13): the floor plans of a location -- shapes (desk / room / block / label / printer /
 * legend) over an optional background picture, as JSON `items`. The background is a private company file
 * (files/company_{id}/itadmin/floor-maps/...). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_floor_maps')) {
            Schema::create('it_floor_maps', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('location_id')->index();
                $t->string('name', 120);
                $t->string('background_path')->nullable();
                $t->unsignedSmallInteger('background_opacity')->default(100);
                $t->unsignedInteger('width')->default(1600);
                $t->unsignedInteger('height')->default(1000);
                $t->longText('items')->nullable();
                $t->integer('sort_order')->default(0);
                $t->string('status', 20)->default('Active');
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('it_floor_maps');
    }
};
