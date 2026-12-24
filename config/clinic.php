<?php

/** Everything about the place this runs in. Another server, also one inside the country, needs a new .env and no change of code. */
return [
    // The licence panel takes at most 16 letters, so not geckox-diagnostic. See docs/DECISIONS.md.
    'code' => env('CLINIC_CODE', 'geckox-diag'),
    // Names, phones, NID, results and files are encrypted with this key. It is never in the database, and a backup without it is unreadable.
    'patient_key' => env('PATIENT_KEY'),
    // Keys used before, separated by commas. They only read.
    'patient_key_old' => array_filter(explode(',', (string) env('PATIENT_KEY_OLD', ''))),
    'hub' => ['url' => env('HUB_URL', 'https://geckox.net'), 'secret' => env('HUB_SECRET'), 'access_minutes' => 15],
    'disk' => env('CLINIC_DISK', 'local'),
    'location' => env('CLINIC_LOCATION', 'unknown'),
    // A second place inside the country for the encrypted backups. A disk of config/filesystems.php; empty means there is none.
    'copy' => ['disk' => env('CLINIC_COPY_DISK')],
    'backup' => ['key' => env('BACKUP_KEY'), 'disk' => env('BACKUP_DISK', 'local'), 'days' => 14],
    'whatsapp_version' => env('WHATSAPP_VERSION', 'v23.0'),
    // Signs somebody in without the website. Only for a computer of a developer.
    'demo_login' => env('CLINIC_DEMO_LOGIN', false),
    'link_days' => 30,
];
