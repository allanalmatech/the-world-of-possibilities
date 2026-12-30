<?php
/** Shared start-up for every public, admin, account and scheduled script. No routing happens here. */
declare(strict_types=1);

const APP_VERSION = '1.1.1';
define('APP', __DIR__);
define('ROOT', dirname(__DIR__));
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', '0');

foreach (['core', 'db', 'settings', 'fields', 'security', 'media', 'documents', 'catalog', 'cart', 'orders', 'payments', 'gateways_uae', 'loyalty', 'reminders', 'marketing', 'connect', 'pod', 'channels', 'mail', 'videos', 'server', 'jobs', 'backup', 'render', 'admin'] as $lib) {
    require APP . "/lib/$lib.php";
}
set_exception_handler('fail_page');
set_error_handler(function (int $no, string $msg, string $file, int $line): bool {
    if (!(error_reporting() & $no)) return false;
    throw new ErrorException($msg, 0, $no, $file, $line);
});

if (!defined('INSTALLING')) {
    if (!config()) {
        if (PHP_SAPI === 'cli') { fwrite(STDERR, "Not installed yet.\n"); exit(1); }
        $at = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/'); header('Location: ' . preg_replace('~/(admin|account)$~', '', $at) . '/install/');
        exit;
    }
    if (PHP_SAPI !== 'cli') send_security_headers();
}
