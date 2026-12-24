<?php

/*
 * Writes the first .env on a server. Every secret is made here and none is printed.
 *   CLINIC_DB=name CLINIC_DB_USER=user CLINIC_DB_PASS=password php deploy/configure.php https://geckox.net/diagnostic
 */

$target = getenv('CLINIC_ENV_FILE') ?: dirname(__DIR__).'/.env';
if (file_exists($target)) {
    exit("The .env file is there already. Nothing was changed.\n");
}
[$name, $user, $password, $url] = [getenv('CLINIC_DB'), getenv('CLINIC_DB_USER'), getenv('CLINIC_DB_PASS'), rtrim($argv[1] ?? '', '/')];
if (! $name || ! $user || $password === false || ! preg_match('#^https?://[^/\s]+(/[\w./-]*)?$#', $url)) {
    fwrite(STDERR, "Needed: CLINIC_DB, CLINIC_DB_USER, CLINIC_DB_PASS and the address of the software.\n");
    exit(1);
}
$host = getenv('CLINIC_DB_HOST') ?: '127.0.0.1';
new PDO("mysql:host=$host;dbname=$name", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$key = fn () => 'base64:'.base64_encode(random_bytes(32));
$quote = fn (string $v) => '"'.addcslashes($v, '"\\$').'"';
$values = [
    'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_KEY' => $key(), 'APP_URL' => $url,
    'DB_HOST' => $host, 'DB_DATABASE' => $name, 'DB_USERNAME' => $user, 'DB_PASSWORD' => $quote($password),
    'SESSION_PATH' => parse_url($url, PHP_URL_PATH) ?: '/', 'SESSION_SECURE_COOKIE' => str_starts_with($url, 'https') ? 'true' : 'false',
    'PATIENT_KEY' => $key(), 'BACKUP_KEY' => $key(),
];
$lines = file_get_contents(dirname(__DIR__).'/.env.example');
foreach ($values as $setting => $value) {
    $lines = preg_replace_callback("/^$setting=.*$/m", fn () => "$setting=$value", $lines, 1, $found);
    $found || $lines .= "$setting=$value\n";
}
umask(0077);
file_put_contents($target, $lines);
echo "The .env file is ready. Still empty: HUB_SECRET.\nCopy PATIENT_KEY, BACKUP_KEY and APP_KEY to a safe place that is not this server, now: without them no patient and no backup can be read again.\n";
