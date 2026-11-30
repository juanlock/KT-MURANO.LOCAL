<?php

namespace App\Support;

/**
 * Which server this install is (2026-11-29). Production = Hostinger's murano.kcoltech.com. A developer PC (database
 * dbmurano) and the standby copy on DreamHost (.env MURANO_SECONDARY=1, https://muranotech.com) are not: jobs that talk
 * to the outside world in the company's name -- the nightly Jelaf / AuraSoft download -- run only on production
 * (user's rule, 2026-11-29: "ni el dev ni el servidor de producción backup deben sincronizar los archivos de Jelaf").
 */
class ServerRole
{
    public const PRODUCTION_HOST = 'murano.kcoltech.com';

    public static function isProduction(): bool
    {
        if (filter_var(env('MURANO_SECONDARY', false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }
        if (config('database.connections.'.config('database.default').'.database') === 'dbmurano') {
            return false;
        }

        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)) === self::PRODUCTION_HOST;
    }

    /** "production", "secondary" or "dev" -- for messages. */
    public static function name(): string
    {
        if (filter_var(env('MURANO_SECONDARY', false), FILTER_VALIDATE_BOOLEAN)) {
            return 'secondary';
        }

        return self::isProduction() ? 'production' : 'dev';
    }
}
