<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin Home office form as HTD-IT: the home's billing address, the home's internet line (it_isp_connections.home_network_id,
 * source_note) and its pictures (it_photos.network_id). Safe to run twice.
 */
return new class extends Migration
{
    private const COLS = [
        'it_networks' => ['home_billing_address' => ['text', 'home_phone']],
        'it_isp_connections' => ['home_network_id' => ['ubig', 'location_id'], 'source_note' => ['text', 'notes']],
        'it_photos' => ['network_id' => ['ubig', 'asset_id']],
    ];

    public function up(): void
    {
        foreach (self::COLS as $table => $cols) {
            foreach ($cols as $c => [$type, $after]) {
                if (Schema::hasTable($table) && ! Schema::hasColumn($table, $c)) {
                    Schema::table($table, function (Blueprint $t) use ($c, $type, $after) {
                        $col = $type === 'text' ? $t->text($c) : $t->unsignedBigInteger($c);
                        $col->nullable()->after($after);
                        if ($type === 'ubig') {
                            $t->index($c);
                        }
                    });
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLS as $table => $cols) {
            foreach (array_keys($cols) as $c) {
                if (Schema::hasColumn($table, $c)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }
    }
};
