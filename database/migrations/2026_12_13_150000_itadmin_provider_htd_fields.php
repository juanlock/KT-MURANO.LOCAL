<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin Providers as HTD-IT: Code PRV-#### (per company), its home location, other service types, bandwidth / circuit /
 * static IP block, contract status, the billing contact and the Source column. Safe to run twice.
 */
return new class extends Migration
{
    private const COLS = [
        'provider_code' => ['string', 20, 'company_id'], 'location_id' => ['ubig', null, 'provider_code'], 'other_service_types' => ['string', 255, 'service_type'],
        'bandwidth' => ['string', 100, 'account_number'], 'circuit_id' => ['string', 191, 'bandwidth'], 'static_ip_block' => ['string', 100, 'circuit_id'],
        'contract_status' => ['string', 30, 'auto_renew'], 'billing_address' => ['text', null, 'address'], 'billing_phone' => ['string', 100, 'billing_address'],
        'billing_email' => ['string', 191, 'billing_phone'], 'source_note' => ['text', null, 'notes'],
    ];

    public function up(): void
    {
        foreach (self::COLS as $c => [$type, $len, $after]) {
            if (! Schema::hasColumn('it_providers', $c)) {
                Schema::table('it_providers', function (Blueprint $t) use ($c, $type, $len, $after) {
                    $col = match ($type) { 'text' => $t->text($c), 'ubig' => $t->unsignedBigInteger($c), default => $t->string($c, $len) };
                    $col->nullable()->after($after);
                });
            }
        }
        foreach (DB::table('it_providers')->whereNull('provider_code')->orderBy('company_id')->orderBy('id')->get(['id', 'company_id']) as $p) {
            $max = DB::table('it_providers')->where('company_id', $p->company_id)->where('provider_code', 'like', 'PRV-%')->pluck('provider_code')
                ->map(fn ($c) => (int) substr($c, 4))->max() ?? 0;
            DB::table('it_providers')->where('id', $p->id)->update(['provider_code' => sprintf('PRV-%04d', $max + 1)]);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::COLS) as $c) {
            if (Schema::hasColumn('it_providers', $c)) {
                Schema::table('it_providers', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
