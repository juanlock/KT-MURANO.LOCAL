<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin Gallery as HTD-IT (2026-12-13): a picture is a normal photo, the location's Main (featured) photo or its
 * Front (the building) photo -- one of each per location -- and a gallery item can be a video. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_photos')) {
            return;
        }
        Schema::table('it_photos', function (Blueprint $t) {
            if (! Schema::hasColumn('it_photos', 'kind')) {
                $t->string('kind', 10)->default('photo')->after('path');          // photo | main | front
            }
            if (! Schema::hasColumn('it_photos', 'media_type')) {
                $t->string('media_type', 10)->default('image')->after('kind');    // image | video
            }
            if (! Schema::hasColumn('it_photos', 'file_name')) {
                $t->string('file_name', 191)->nullable()->after('media_type');   // the name it was uploaded with (sort by name)
            }
        });
    }

    public function down(): void
    {
        foreach (['kind', 'media_type', 'file_name'] as $c) {
            if (Schema::hasColumn('it_photos', $c)) {
                Schema::table('it_photos', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
