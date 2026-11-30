<?php
// Copies the 1.x fork's FILE_TRANSFER_S3_* .env values into the s3-transfer extension settings.
// Run as the web user, e.g.:
//   sudo -u www-data PANEL_DIR=/var/www/pterodactyl LEGACY_ENV=/var/www/pterodactyl-1.x/.env php scripts/seed-from-legacy-env.php
$root = getenv('PANEL_DIR') ?: '/var/www/pterodactyl';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$env = Dotenv\Dotenv::parse(file_get_contents(getenv('LEGACY_ENV') ?: '/var/www/pterodactyl-1.x/.env'));
$v = fn (string $k, string $d = '') => $env[$k] ?? $d;
$bool = fn (string $s) => in_array(strtolower($s), ['1', 'true', 'yes', 'on'], true);

$def = app(Pterodactyl\Services\Extensions\ExtensionSettingsRegistry::class)->get('s3-transfer');
$def->update([
    'enabled' => $bool($v('FILE_TRANSFER_S3_ENABLED')),
    'icon_url' => $v('FILE_TRANSFER_S3_ICON_URL'),
    'endpoint' => $v('FILE_TRANSFER_S3_ENDPOINT'),
    'region' => $v('FILE_TRANSFER_S3_REGION', 'oss-cn-hangzhou'),
    'bucket' => $v('FILE_TRANSFER_S3_BUCKET'),
    'key' => $v('FILE_TRANSFER_S3_KEY'),
    'secret' => $v('FILE_TRANSFER_S3_SECRET'),
    'path_style' => $bool($v('FILE_TRANSFER_S3_PATH_STYLE')),
    'public_url' => $v('FILE_TRANSFER_S3_PUBLIC_URL'),
    'url_lifespan' => (int) $v('FILE_TRANSFER_URL_LIFESPAN', '60'),
]);

foreach (['enabled', 'region', 'path_style', 'url_lifespan'] as $k) {
    echo $k, '=', var_export($def->get($k), true), PHP_EOL;
}
foreach (['icon_url', 'endpoint', 'bucket', 'key', 'secret', 'public_url'] as $k) {
    echo $k, ' set=', (string) $def->get($k) !== '' ? 'yes' : 'no', PHP_EOL;
}
