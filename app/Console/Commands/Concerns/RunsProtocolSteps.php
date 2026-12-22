<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\Process;

/**
 * Shared runner for murano:wake-up / murano:pa-llevar (user's rule, 2026-12-03: the protocols spent too many credits,
 * one tool call per step with its whole output). Each step runs as its own process; the FULL output goes to
 * storage/logs/<protocol>-<date>.log and the console only gets the lines that matter, so Jarvis reads a short summary.
 */
trait RunsProtocolSteps
{
    protected string $logFile = '';

    protected ?string $gitBin = null;

    protected function openLog(string $name): void
    {
        $this->logFile = storage_path('logs/'.$name.'-'.now()->format('Y-m-d').'.log');
        @file_put_contents($this->logFile, "\n===== ".now()->format('Y-m-d H:i:s').' '.gethostname()." =====\n", FILE_APPEND);
    }

    protected function log(string $text): void
    {
        @file_put_contents($this->logFile, $text."\n", FILE_APPEND);
    }

    /** Runs a command (array = no shell), logs everything, returns [exitCode, output lines]. */
    protected function step(array|string $cmd, int $timeout = 600): array
    {
        $label = is_array($cmd) ? implode(' ', $cmd) : $cmd;
        $this->log("\n$ ".$label);
        $result = Process::path(base_path())->timeout($timeout)->run($cmd);
        $out = trim($result->output()."\n".$result->errorOutput());
        $this->log($out);
        $this->log('exit '.$result->exitCode());

        return [$result->exitCode(), $out === '' ? [] : preg_split('/\r?\n/', $out)];
    }

    /** php artisan tinker --execute="<pre> require '<script>';" with an optional memory limit. */
    protected function script(string $script, string $pre = '', int $timeout = 1200, ?string $memory = null): array
    {
        $php = PHP_BINARY;
        $cmd = [$php];
        if ($memory) {
            $cmd[] = '-d';
            $cmd[] = 'memory_limit='.$memory;
        }
        $path = base_path('database'.DIRECTORY_SEPARATOR.'scripts'.DIRECTORY_SEPARATOR.$script);

        return $this->step(array_merge($cmd, ['artisan', 'tinker', '--execute='.$pre." require '".$path."';"]), $timeout);
    }

    protected function artisan(array $args, int $timeout = 1200): array
    {
        return $this->step(array_merge([PHP_BINARY, 'artisan'], $args), $timeout);
    }

    protected function npm(array $args, int $timeout = 900): array
    {
        return $this->step(array_merge([PHP_OS_FAMILY === 'Windows' ? 'npm.cmd' : 'npm'], $args), $timeout);
    }

    protected function git(array $args, int $timeout = 300): array
    {
        return $this->step(array_merge([$this->gitBin()], $args), $timeout);
    }

    protected function gitBin(): string
    {
        if ($this->gitBin) {
            return $this->gitBin;
        }
        try {
            if (Process::run(['git', '--version'])->successful()) {
                return $this->gitBin = 'git';
            }
        } catch (\Throwable) {
            // not on PATH: GitHub Desktop's bundled git below
        }
        $found = glob(getenv('LOCALAPPDATA').'\\GitHubDesktop\\app-*\\resources\\app\\git\\cmd\\git.exe') ?: [];
        usort($found, 'version_compare');
        if (! $found) {
            throw new \RuntimeException('git not found (PATH or GitHub Desktop).');
        }

        return $this->gitBin = end($found);
    }

    /** Lines matching any pattern, at most $max. */
    protected function pick(array $lines, array $patterns, int $max = 20): array
    {
        $keep = [];
        foreach ($lines as $l) {
            foreach ($patterns as $p) {
                if (preg_match($p, $l)) {
                    $keep[] = rtrim($l);
                    break;
                }
            }
        }

        return count($keep) > $max ? array_merge(array_slice($keep, 0, $max), ['  ... ('.(count($keep) - $max).' more in the log)']) : $keep;
    }

    protected function say(string $title, array $lines = []): void
    {
        $this->line($title);
        foreach ($lines as $l) {
            $this->line('   '.$l);
        }
    }

    protected function tail(array $lines, int $n = 5): array
    {
        return array_slice(array_values(array_filter($lines, fn ($l) => trim($l) !== '')), -$n);
    }

    protected function location(): string
    {
        return match (strtoupper((string) gethostname())) {
            'KT-THUNDERA' => 'Thundera',
            'KTOPTIMUM_NB' => 'Optimum',
            'KT-HOGWARTS' => 'Hogwarts',
            default => 'Home',
        };
    }
}
