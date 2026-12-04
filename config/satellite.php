<?php

/*
 * Satellite mode (2026-12-04, HORDEX): a Murano install on a client's own PC that works without internet and sends its
 * changes to the central (production) in the background. Central side: nothing to set here (the satellites are in the
 * `satellites` table, managed from the company profile). Satellite side: the .env written into the package sets these.
 */
return [
    // true only on a satellite install
    'mode' => (bool) env('SATELLITE_MODE', false),
    'id' => (int) env('SATELLITE_ID', 0),
    'company_id' => (int) env('SATELLITE_COMPANY', 0),
    'key' => (string) env('SATELLITE_KEY', ''),
    'central' => rtrim((string) env('SATELLITE_CENTRAL', ''), '/'),
    // Ed25519 public key (base64) of the central, to check the signed permit
    // the code version the package was built from
    'version' => (string) env('SATELLITE_VERSION', ''),
    'public_key' => (string) env('SATELLITE_PUBLIC_KEY', ''),
    // central side: Ed25519 secret key (base64) that signs the permits; created on first use when empty (stored in settings)
    'sign_secret' => (string) env('SATELLITE_SIGN_SECRET', ''),
    // modules the satellite carries (every other Business Module is off there)
    'modules' => ['sales', 'purchases', 'suppliers', 'products', 'customers', 'b2b'],
    // days a permit lasts; after it expires the satellite still works this many days without internet
    'permit_days' => 7,
    'grace_days' => 3,
];
