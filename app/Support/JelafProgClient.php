<?php

namespace App\Support;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Jelaf "SoftProgramación" (scautivo.2jelaf.net.pe/programacion, 2026-12-07; Turismo Cautivo's own data, the user's yes):
 * the operation's side of Jelaf -- which bus, pilot, co-pilot and hostess go on each departure. Unlike the reports site
 * (JelafClient) it is not limited by IP. Login = POST Autenticacion/Login {codiUsuario, NomUsuario, password} and then the
 * form GET Autenticacion/Redirect (cookies). Murano only READS its lists: the user (359) is an Administrador there, so no
 * call of this class may save, update or delete anything.
 *
 * Login in .env.jelaf: JELAF_PROG_URL, JELAF_PROG_USER, JELAF_PROG_NAME, JELAF_PROG_PASSWORD (the server's
 * ~/murano_deploy/.env.jelaf is the source; every PC takes its copy at Wake-up).
 */
class JelafProgClient
{
    private string $base;

    private CookieJar $jar;

    public function __construct(private string $user, private string $name, private string $password, string $url)
    {
        $this->base = rtrim($url, '/').'/';
        $this->jar = new CookieJar();
    }

    public static function fromEnvFile(?string $file = null): self
    {
        $file ??= JelafClient::envFile();
        if (! $file || ! is_file($file)) {
            throw new RuntimeException('No Jelaf login on this machine (.env.jelaf).');
        }
        $env = [];
        foreach (file($file) as $line) {
            if (preg_match('/^([A-Z_]+)=(.*)$/', trim($line), $m)) {
                $env[$m[1]] = trim($m[2], '"');
            }
        }
        foreach (['JELAF_PROG_URL', 'JELAF_PROG_USER', 'JELAF_PROG_NAME', 'JELAF_PROG_PASSWORD'] as $k) {
            if (empty($env[$k])) {
                throw new RuntimeException("Jelaf Programación login incomplete ($k).");
            }
        }

        return new self($env['JELAF_PROG_USER'], $env['JELAF_PROG_NAME'], $env['JELAF_PROG_PASSWORD'], $env['JELAF_PROG_URL']);
    }

    private function http()
    {
        return Http::withOptions(['cookies' => $this->jar])->timeout(180)->retry(2, 5000, throw: false);
    }

    public function login(): void
    {
        $this->http()->get($this->base.'Autenticacion/Login');
        $r = $this->http()->asJson()->post($this->base.'Autenticacion/Login', ['codiUsuario' => $this->user, 'NomUsuario' => $this->name,
            'password' => $this->password, 'Sucursal' => '0', 'PuntoVenta' => '0', 'Panel481' => '0'])->json();
        if (empty($r['State'])) {
            throw new RuntimeException('Jelaf Programación: login refused ('.($r['Message'] ?? 'no answer').').');
        }
        $this->http()->get($this->base.'Autenticacion/Redirect');
    }

    /** A list call ({request: json} body); returns its rows. */
    private function list(string $path, array $request): array
    {
        $r = $this->http()->asJson()->post($this->base.$path, ['request' => json_encode($request, JSON_UNESCAPED_UNICODE)]);
        $j = $r->json();
        if (! is_array($j) || ! ($j['EsCorrecto'] ?? $j['IsCorrect'] ?? false)) {
            throw new RuntimeException("Jelaf Programación $path: ".($j['Mensaje'] ?? $j['Message'] ?? 'HTTP '.$r->status()));
        }

        return array_values((array) ($j['Valor'] ?? $j['Value'] ?? []));
    }

    /** Tiempos entre oficinas: how long each route takes per service (HH:MM), every office. */
    public function travelTimes(): array
    {
        $r = $this->http()->get($this->base.'DistanciaCiudades/ListarTiempoOficina', ['Codi_Sucursal' => 0, 'Codi_Ruta' => 0, 'Codi_Servicio' => 0]);
        $j = $r->json();
        if (! is_array($j) || ! ($j['Estado'] ?? $j['EsCorrecto'] ?? false)) {
            throw new RuntimeException('Jelaf Programación DistanciaCiudades/ListarTiempoOficina: '.($j['Mensaje'] ?? 'HTTP '.$r->status()));
        }

        return array_values((array) ($j['Valor'] ?? []));
    }

    /** Rol de salidas: one row per departure of every company and office, dd/mm/yyyy dates (past and programmed). */
    public function roster(string $from, string $to): array
    {
        $dmy = fn ($d) => date('d/m/Y', strtotime($d));

        return $this->list('RolDeSalidas/Listar_RolDeSalidas', ['Cod_empresa' => 0, 'Cod_sucursal' => 0, 'Cod_ruta' => 0, 'Cod_servicio' => 0,
            'Cod_unidad' => '', 'Cod_chofer' => '', 'Cod_copiloto' => '', 'Cod_ayudante' => '', 'Cod_boletero' => '',
            'Fecha_inicio' => $dmy($from), 'Fecha_fin' => $dmy($to), 'chkEmpresas' => true]);
    }
}
