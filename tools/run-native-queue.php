<?php
declare(strict_types=1);

// The local equivalent of running the Woo Action Scheduler cron. Business
// logic is in the Hub plugin so this process only boots WordPress and ticks it.
if (PHP_SAPI !== 'cli' || $argc !== 2 || !($site = realpath($argv[1]))) {
    exit(1);
}
$config = file_get_contents($site . '/wp-config.php');
if (!str_contains($config, "define('BARBERLAND_LOCAL_POC', true)")
    || !str_contains($config, "define('BARBERLAND_POC_WP_QUEUE', true)")
    || !str_contains($config, "define('WP_ENVIRONMENT_TYPE', 'local')")
    || !str_contains($config, "define('WP_HOME', 'http://127.0.0.1:9447')")
    || !preg_match("~define\('DB_HOST', '127\.0\.0\.1:[0-9]{1,5}'\)~", $config)) {
    throw new RuntimeException('Use a prepared local Hub.');
}
$_SERVER['HTTP_HOST'] = '127.0.0.1:9447';
$_SERVER['REQUEST_URI'] = '/';
require $site . '/wp-load.php';
ActionScheduler::runner()->run('Barberland local cron');
