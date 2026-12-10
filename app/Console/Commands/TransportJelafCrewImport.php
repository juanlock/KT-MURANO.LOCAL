<?php

namespace App\Console\Commands;

use App\Services\JelafSync;
use App\Support\PdfText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Jelaf's crew lists (2026-12-07): the PDFs of Programación -> Reportes -> Listado de bus piloto ayudantes
 * (ReporteFormato_Listar_LPB_Chofer.pdf = pilots, ..._Terramoza.pdf = hostesses) into transport_jelaf_crew, by Jelaf's
 * code, each linked to Turismo's employee with the same DNI. Repeatable: a person is updated, never doubled.
 *
 *   php artisan transport:jelaf-crew-import [--dir=] [--company=]
 */
class TransportJelafCrewImport extends Command
{
    protected $signature = 'transport:jelaf-crew-import {--dir= : folder with the PDFs} {--company=}';

    protected $description = 'Import Jelaf\'s pilot and hostess lists (PDF) into transport_jelaf_crew (Turismo Cautivo).';

    public function handle(): int
    {
        $cid = (int) ($this->option('company') ?: JelafSync::companyId());
        $dir = rtrim($this->option('dir') ?: JelafSync::archiveDir('08 Programacion--AUTOMATICO/Listados'), '\\/');
        $emp = [];
        foreach (DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->get(['id', 'dni', 'document']) as $e) {
            foreach ([$e->dni, $e->document] as $d) {
                if ($d && preg_match('/\d{8}/', $d, $m)) {
                    $emp[$m[0]] = $e->id;
                }
            }
        }
        $now = now();
        foreach (['pilot' => 'LPB_Chofer', 'hostess' => 'LPB_Terramoza'] as $kind => $pat) {
            $files = glob($dir."/*$pat*.pdf") ?: [];
            if (! $files) {
                $this->warn("$kind: no *$pat*.pdf in $dir");

                continue;
            }
            usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));   // the newest list
            $people = self::parse($files[0]);
            $new = $upd = $linked = 0;
            foreach ($people as $p) {
                $row = ['dni' => $p['dni'], 'name' => mb_substr($p['name'], 0, 150), 'address' => $p['address'] ? mb_substr($p['address'], 0, 200) : null,
                    'license' => $p['license'], 'phone' => $p['phone'], 'active' => $p['status'] === null ? null : $p['status'] === 'ACTIVO',
                    'employee_id' => $emp[$p['dni']] ?? null, 'updated_at' => $now];
                $linked += $row['employee_id'] ? 1 : 0;
                $key = ['company_id' => $cid, 'kind' => $kind, 'jelaf_code' => $p['code']];
                if (DB::table('transport_jelaf_crew')->where($key)->exists()) {
                    DB::table('transport_jelaf_crew')->where($key)->update($row);
                    $upd++;
                } else {
                    DB::table('transport_jelaf_crew')->insert($key + $row + ['created_at' => $now]);
                    $new++;
                }
            }
            $act = count(array_filter($people, fn ($p) => $p['status'] === 'ACTIVO'));
            $this->info(sprintf('%s (%s): %d people, %d active, %d are employees; new %d, updated %d', $kind, basename($files[0]), count($people), $act, $linked, $new, $upd));
        }

        return self::SUCCESS;
    }

    /** One person per Jelaf code + DNI; the fields after the name: address, licence, phone, ACTIVO / NO ACTIVO. */
    public static function parse(string $file): array
    {
        $t = array_values(array_filter(array_map('trim', PdfText::lines($file)), fn ($x) => $x !== ''));
        $out = [];
        $cur = null;
        for ($i = 0, $n = count($t); $i < $n; $i++) {
            if (preg_match('/^[0-9A-Z]\d{4}$/', $t[$i]) && isset($t[$i + 1]) && preg_match('/^\d{8}$/', $t[$i + 1])) {
                if ($cur) {
                    $out[] = $cur;
                }
                $cur = ['code' => $t[$i], 'dni' => $t[$i + 1], 'name' => $t[$i + 2] ?? '', 'address' => null, 'license' => null, 'phone' => null, 'status' => null];
                $i += 2;

                continue;
            }
            if (! $cur) {
                continue;
            }
            $x = $t[$i];
            if ($x === 'ACTIVO' || $x === 'NO ACTIVO') {
                $cur['status'] = $x;
            } elseif (preg_match('/^[A-Z]\d{8}$/', $x) || $x === $cur['dni']) {
                $cur['license'] = $x;
            } elseif (preg_match('/^\+?\d{6,12}$/', $x)) {
                $cur['phone'] = $x;
            } elseif (! preg_match('/^(EMPRESA DE|Fecha de|LISTADO|CODIGO|DNI|NOMBRE|DIRECCION|BREVETE|TELEFONO|ESTADO|P[aá]gina)/iu', $x)) {
                $cur['address'] = trim(($cur['address'] ? $cur['address'].' ' : '').$x);
            }
        }
        if ($cur) {
            $out[] = $cur;
        }

        return $out;
    }
}
