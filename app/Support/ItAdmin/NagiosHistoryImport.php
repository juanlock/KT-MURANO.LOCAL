<?php

namespace App\Support\ItAdmin;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> Monitoring (2026-12-24, from HTD-IT's App\Support\Monitor\NagiosHistoryImport, v340): backfill the alert history
 * (it_monitor_events, kind "alert") from the alert archive of a company's Nagios servers (it_monitor_nagios; archivejson
 * alertlist, READ ONLY), so the alerts history and charts show the real past and keep working after Nagios is retired.
 * Only HARD problems (no recoveries, no soft states). Each alert goes to the check imported from that server
 * (source nagios:<id>, matched by nagios_host / nagios_service; a host alert goes to the host's PING check). Re-runnable:
 * an event already stored (same check + time + state) is skipped. One month per request, spaced by a delay (that CGI is fragile).
 */
class NagiosHistoryImport
{
    private const STATE = ['DOWN' => 2, 'UNREACHABLE' => 2, 'CRITICAL' => 2, 'WARNING' => 1, 'UNKNOWN' => 3];

    /**
     * @param  callable|null  $log  fn(string $line)
     * @return array report per server name
     */
    public function run(object $server, bool $apply, Carbon $from, Carbon $to, int $delayMs = 1200, ?callable $log = null): array
    {
        $say = $log ?? fn ($l) => null;
        $r = ['read' => 0, 'hard' => 0, 'matched' => 0, 'inserted' => 0, 'skipped' => 0, 'unmatched' => 0, 'unmatched_hosts' => [], 'months' => 0, 'error' => null];
        try {
            $src = 'nagios:' . $server->id;
            $checks = DB::table('it_monitor_checks')->where('company_id', $server->company_id)->where('source', $src)
                ->get(['id', 'location_id', 'nagios_host', 'nagios_service', 'type']);
            $hostCheck = [];   // lower host => check id (its PING check, else any of its checks)
            $svcCheck = [];    // lower host | lower service => check id
            foreach ($checks as $c) {
                $h = strtolower(trim((string) $c->nagios_host));
                if ($c->nagios_service === null || $c->nagios_service === '') {
                    $hostCheck[$h] = $c->id;
                } else {
                    $svcCheck[$h . '|' . strtolower(trim((string) $c->nagios_service))] = $c->id;
                    $hostCheck[$h] ??= null;
                }
            }
            $locOf = $checks->pluck('location_id', 'id');
            $ids = $checks->pluck('id')->all();

            $seen = [];   // check|unixtime|state already stored
            if ($ids) {
                DB::table('it_monitor_events')->whereIn('check_id', $ids)->where('kind', 'alert')
                    ->whereBetween('created_at', [$from->toDateTimeString(), $to->toDateTimeString()])
                    ->orderBy('id')->select('id', 'check_id', 'state', 'created_at')
                    ->chunkById(5000, function ($rows) use (&$seen) {
                        foreach ($rows as $e) {
                            $seen[$e->check_id . '|' . strtotime($e->created_at) . '|' . $e->state] = true;
                        }
                    });
            }

            $nagios = new Nagios($server);
            $batch = [];
            $cursor = $from->copy()->startOfMonth();
            while ($cursor->lte($to)) {
                $mStart = $cursor->lt($from) ? $from->copy() : $cursor->copy();
                $mEnd = $cursor->copy()->endOfMonth();
                if ($mEnd->gt($to)) {
                    $mEnd = $to->copy();
                }
                $alerts = $nagios->alerts($mStart, $mEnd);
                $r['read'] += count($alerts);
                $r['months']++;
                foreach ($alerts as $a) {
                    if (! $a['time'] || $a['state_type'] !== 'HARD' || ! isset(self::STATE[$a['state']])) {
                        continue;
                    }
                    $r['hard']++;
                    $h = strtolower(trim($a['host']));
                    $cid = $a['kind'] === 'service' ? ($svcCheck[$h . '|' . strtolower(trim($a['service']))] ?? null) : ($hostCheck[$h] ?? null);
                    if (! $cid) {
                        $r['unmatched']++;
                        $key = $a['host'] . ($a['kind'] === 'service' ? ' / ' . $a['service'] : '');
                        $r['unmatched_hosts'][$key] = ($r['unmatched_hosts'][$key] ?? 0) + 1;
                        continue;
                    }
                    $r['matched']++;
                    $state = self::STATE[$a['state']];
                    $ts = Carbon::parse($a['time']);
                    $sig = $cid . '|' . $ts->getTimestamp() . '|' . $state;
                    if (isset($seen[$sig])) {
                        $r['skipped']++;
                        continue;
                    }
                    $seen[$sig] = true;
                    $batch[] = ['company_id' => $server->company_id, 'check_id' => $cid, 'location_id' => $locOf[$cid] ?? null, 'state' => $state, 'prev_state' => null,
                        'state_type' => 'hard', 'kind' => 'alert', 'output' => mb_strimwidth('[Nagios] ' . $a['output'], 0, 500), 'notified' => 0, 'created_at' => $ts->toDateTimeString()];
                    if ($apply && count($batch) >= 500) {
                        DB::table('it_monitor_events')->insert($batch);
                        $r['inserted'] += count($batch);
                        $batch = [];
                    } elseif (! $apply) {
                        $r['inserted']++;
                        $batch = [];
                    }
                }
                $say(sprintf('  %s %s: read %d · matched %d · %s %d', $server->name, $mStart->format('Y-m'), count($alerts), $r['matched'], $apply ? 'inserted' : 'to insert', $r['inserted'] + count($batch)));
                $cursor->addMonth()->startOfMonth();
                if ($delayMs > 0) {
                    usleep($delayMs * 1000);
                }
            }
            if ($apply && $batch) {
                DB::table('it_monitor_events')->insert($batch);
                $r['inserted'] += count($batch);
            }
            arsort($r['unmatched_hosts']);
            $r['unmatched_hosts'] = array_slice($r['unmatched_hosts'], 0, 15, true);
        } catch (\Throwable $e) {
            $r['error'] = $e->getMessage();
        }

        return $r;
    }
}
