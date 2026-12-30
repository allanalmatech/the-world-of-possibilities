<?php
/**
 * Browser installer. Nothing can be entered until the visitor proves they own the hosting account by copying a code from a private file.
 * Each step can be repeated safely, so an interrupted install continues where it stopped.
 */
const INSTALLING = true;
if (PHP_VERSION_ID < 80300) { header('Content-Type: text/plain'); exit("This website needs PHP 8.3 or newer. This account runs PHP " . PHP_VERSION . ".\nIn cPanel, open Select PHP Version (or MultiPHP Manager), choose 8.3 or newer, then reload this page."); }
$missing = array_filter(['pdo_mysql', 'mbstring', 'fileinfo', 'curl', 'gd', 'dom', 'sodium', 'openssl', 'session'], fn($x) => !extension_loaded($x));
if ($missing) { header('Content-Type: text/plain'); exit("Turn on these PHP extensions in cPanel > Select PHP Version > Extensions, then reload this page:\n\n" . implode("\n", $missing)); }
require dirname(__DIR__) . '/app/bootstrap.php';
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); header("Content-Security-Policy: default-src 'self'; script-src 'self'; frame-ancestors 'none'");
if (config('installed')) { http_response_code(404); echo 'Not found'; exit; }

$local = ROOT . '/storage'; $gate = "$local/setup-code.php"; $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$self = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/'); $err = []; $e500 = '';
if (!is_writable($local) || !is_writable(ROOT . '/uploads') || !is_writable(APP)) { header('Content-Type: text/plain'); exit("These folders must be writable (permission 755, owned by your account):\n\nstorage\nuploads\napp\n\nFix this in cPanel > File Manager, then reload this page."); }
if (!is_file($gate)) file_put_contents($gate, "<?php exit; /*\n\nYour setup code: " . strtoupper(implode('-', str_split(bin2hex(random_bytes(8)), 4))) . "\n\n*/\n");
preg_match('~code: ([A-F0-9-]{19})~', (string)file_get_contents($gate), $m); $code = $m[1] ?? '';
session_name('wop_setup'); session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'cookie_secure' => $https]); $_SESSION['t'] ??= bin2hex(random_bytes(16)); $post = $_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($_SESSION['t'], (string)($_POST['t'] ?? ''));
if ($post && isset($_POST['code'])) {
    $n = (int)@file_get_contents("$local/setup-tries"); if ($n > 20) $err['code'] = 'Too many tries. Delete setup-code.php and setup-tries from the storage folder, then reload to get a new code.';
    elseif ($code !== '' && hash_equals($code, strtoupper(trim((string)$_POST['code'])))) { session_regenerate_id(true); $_SESSION['ok'] = $code; @unlink("$local/setup-tries"); header('Location: ./'); exit; } else { file_put_contents("$local/setup-tries", $n + 1); $err['code'] = 'That code does not match. Copy it again from the file.'; }
}
$in = ($_SESSION['ok'] ?? '') === $code && $code !== ''; $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
if ($in) @file_put_contents("$local/web-check.txt", 'private-file-open');   // setup.js tries to open this from the web
$old = $in && config() ? config() : []; $sib = dirname(ROOT) . '/wop-private'; $out = $self === '' && is_writable(dirname(ROOT)) && !is_file("$sib/config.php");
$v = ['base_url' => ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $self, 'db_host' => $old['db']['host'] ?? 'localhost', 'db_name' => $old['db']['name'] ?? '', 'db_user' => $old['db']['user'] ?? '', 'site_name' => 'The World of Possibilities', 'name' => '', 'email' => '', 'storage' => $old ? storage_path() : ($out ? $sib : $local), 'samples' => '1', 'mode' => 'new', 'app_key' => '']; $zips = array_map('basename', glob("$local/backup-*.zip") ?: []);
if ($in && $post && isset($_POST['go'])) {
    foreach ($v as $k => $_) $v[$k] = trim((string)($_POST[$k] ?? '')); $pass = (string)($_POST['db_pass'] ?? ''); if ($pass === '' && $old) $pass = $old['db']['pass']; $pw = (string)($_POST['password'] ?? ''); $v['base_url'] = rtrim($v['base_url'], '/'); $restore = $v['mode'] === 'restore';
    if (!preg_match('~^https?://[a-z0-9.-]+(:\d+)?(/[\w./-]*)?$~i', $v['base_url'])) $err['base_url'] = 'Enter the full address of the site.'; if ($v['db_name'] === '') $err['db_name'] = 'Enter the database name.'; if ($v['db_user'] === '') $err['db_user'] = 'Enter the database user.'; if ($v['site_name'] === '') $err['site_name'] = 'Enter a name.';
    if (!$restore) { if ($v['name'] === '') $err['name'] = 'Enter your name.'; if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err['email'] = 'Enter a full email address.'; if (mb_strlen($pw) < 10) $err['password'] = 'Use at least 10 characters.'; } elseif (!$zips) $err['mode'] = 'Upload a backup ZIP to the storage folder first.';
    if ($v['app_key'] !== '' && strlen((string)base64_decode($v['app_key'], true)) !== 32) $err['app_key'] = 'Paste the whole app_key value from the old config.php.';
    if ($v['storage'] !== $local && !preg_match('~^(/|[A-Z]:[\\\\/])~i', $v['storage'])) $err['storage'] = 'Enter the full path of the folder.'; elseif (!is_dir($v['storage']) && !@mkdir($v['storage'], 0700, true)) $err['storage'] = 'This folder could not be created. Create it in File Manager, or use ' . $local; elseif (!is_writable($v['storage'])) $err['storage'] = 'The website cannot write to this folder.';
    if (!$err) { try { $pdo = db_connect($v['db_host'], $v['db_name'], $v['db_user'], $pass); $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn(); if (version_compare(preg_replace('~[^0-9.].*$~', '', $ver), stripos($ver, 'maria') !== false ? '10.11' : '8.0', '<')) $err['db_name'] = "This server runs database version $ver. The site needs MySQL 8.0 or MariaDB 10.11 or newer. Ask your host to upgrade it."; db($pdo); } catch (PDOException $x) { $err['db_name'] = match ($x->getCode()) { 1045 => 'The user name or password is wrong.', 1044 => 'This user cannot use this database. In cPanel, add the user to the database with All Privileges.', 1049 => 'There is no database with this name. cPanel adds your account name in front, like account_shop.', default => 'Could not connect: ' . $x->getMessage() }; } }
    if (!$err) {
        $has = (int)val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()'); $ours = (bool)val("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='schema_migrations'");
        if ($has && (!$ours || $restore)) $err['db_name'] = 'This database already has tables in it. Use a new, empty database so nothing is overwritten.'; elseif ($ours && !$old) $err['db_name'] = 'This database already holds a copy of this website. Use a new, empty database, or put back the old config.php.';
    }
    if (!$err) {
        @set_time_limit(280);
        try {
            if ($v['storage'] !== $local) { file_put_contents($v['storage'] . '/.htaccess', "Require all denied\n"); file_put_contents(APP . '/local.php', "<?php\nreturn ['storage' => " . var_export($v['storage'], true) . "];\n"); if (function_exists('opcache_invalidate')) opcache_invalidate(APP . '/local.php', true); }
            $cfg = ['installed' => false, 'base_url' => $v['base_url'], 'app_key' => $v['app_key'] ?: ($old['app_key'] ?? base64_encode(random_bytes(32))), 'db' => ['host' => $v['db_host'], 'port' => 3306, 'name' => $v['db_name'], 'user' => $v['db_user'], 'pass' => $pass]]; $file = $v['storage'] . '/config.php';
            $write = function () use (&$cfg, $file) { file_put_contents($file, "<?php\n// Private. Keep a copy of this file somewhere safe, apart from your backups.\nreturn " . var_export($cfg, true) . ";\n", LOCK_EX); @chmod($file, 0600); if (function_exists('opcache_invalidate')) opcache_invalidate($file, true); config(null, $cfg); }; $write(); storage_path('', $v['storage']);
            foreach (['logs', 'sessions', 'digital', 'backups', 'tmp'] as $d) if (!is_dir(storage_path($d))) mkdir(storage_path($d), 0700, true);
            if ($restore) { $z = "$local/" . (in_array($_POST['zip'] ?? '', $zips, true) ? $_POST['zip'] : $zips[0]); backup_restore($z); run_migrations(); setting_save('site.pretty_urls', ($_POST['pretty'] ?? '') === '1'); }
            else {
                run_migrations(); setting_save('site.pretty_urls', ($_POST['pretty'] ?? '') === '1'); if (settings_db()['site.contact_email'] ?? true) { setting_save('site.contact_email', $v['email']); setting_save('site.coming_soon', true); setting_save('discovery.title_suffix', $v['site_name']); setting_save('email.from_name', $v['site_name']); }
                require APP . '/seeds/seed.php'; seed_site(['site_name' => $v['site_name'], 'samples' => $v['samples'] === '1']);
                q("INSERT INTO admins (name,email,password_hash,role,created_at) VALUES (?,?,?,'owner',?) ON DUPLICATE KEY UPDATE name=VALUES(name), password_hash=VALUES(password_hash)", [$v['name'], strtolower($v['email']), password_hash($pw, PASSWORD_DEFAULT), now()]);
            }
            $cfg['installed'] = true; $write(); @unlink($gate); @unlink("$local/web-check.txt"); $_SESSION = []; session_destroy(); header('Location: ' . $v['base_url'] . '/admin/login.php'); exit;
        } catch (Throwable $x) { $e500 = $x->getMessage(); app_log('install: ' . $x); }
    }
}
$F = function (string $k, string $l, string $type = 'text', string $help = '') use (&$v, &$err, $h) { return "<div class=\"fld" . (isset($err[$k]) ? ' bad' : '') . "\"><label for=\"$k\">$l</label><input id=\"$k\" name=\"$k\" type=\"$type\" value=\"" . ($type === 'password' ? '' : $h($v[$k] ?? '')) . "\" autocomplete=\"" . ($type === 'password' ? 'new-password' : 'off') . "\">" . ($help ? "<p class=\"hlp\">$help</p>" : '') . (isset($err[$k]) ? '<p class="er" role="alert">' . $h($err[$k]) . '</p>' : '') . '</div>'; };
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Set up your website</title><link rel="stylesheet" href="../assets/css/admin.css"></head><body class="out"><main class="signin setup" id="main">
<h1>Set up your website</h1>
<?php if (!$in): ?>
<p>First, show that this hosting account is yours.</p><ol><li>In cPanel, open File Manager.</li><li>Open the folder <code><?= $h($local) ?></code></li><li>Right-click <code>setup-code.php</code>, choose View, and copy the code.</li></ol>
<form method="post"><input type="hidden" name="t" value="<?= $_SESSION['t'] ?>"><?= $F('code', 'Setup code') ?><button class="btn main">Continue</button></form>
<?php else: ?>
<?php if ($e500): ?><p class="flash bad" role="alert">Setup stopped: <?= $h($e500) ?>. Nothing is lost. Fix the cause and press Install again; it continues from the same step.</p><?php elseif ($err): ?><p class="flash bad" role="alert">Check the highlighted fields.</p><?php elseif ($old): ?><p class="flash">An earlier setup did not finish. Fill in this page again to continue it.</p><?php endif ?>
<ul class="checks"><li>PHP <?= PHP_VERSION ?> and all extensions: ready</li><li>Folders: writable</li><li><?= $https ? 'Secure address (HTTPS): ready' : '<strong>This page is not on HTTPS.</strong> Turn on the free certificate in cPanel > SSL/TLS Status before you take orders. If you add it later, update base_url in config.php.' ?></li><li>Largest upload: <?= $h(ini_get('upload_max_filesize')) ?>. <?= (int)ini_get('upload_max_filesize') < 32 && !str_contains(ini_get('upload_max_filesize'), 'G') ? 'Raise it in cPanel > Select PHP Version > Options if your download files are bigger.' : '' ?></li><li>Backups: <?= class_exists('ZipArchive') ? 'ready' : 'turn on the zip extension to use them' ?></li><li data-probe data-local="<?= $h($local) ?>">Checking private folders and friendly addresses…</li></ul>
<form method="post"><input type="hidden" name="t" value="<?= $_SESSION['t'] ?>"><input type="hidden" name="go" value="1"><input type="hidden" name="pretty" value="0">
<h2>Database</h2><p>In cPanel > MySQL Databases, create a database and a user, then add the user to the database with All Privileges.</p><?= $F('db_name', 'Database name') . $F('db_user', 'Database user') . $F('db_pass', 'Database password', 'password', $old ? 'Leave empty to keep the one already saved.' : '') . $F('db_host', 'Database server', 'text', 'Usually localhost.') ?>
<h2>Website</h2><?= $F('base_url', 'Address', 'url') . $F('site_name', 'Name') . $F('storage', 'Private folder', 'text', 'Holds your settings, download files and backups. A folder outside public_html is safest.') ?>
<fieldset><legend>Start with</legend><label class="ck"><input type="radio" name="mode" value="new"<?= $v['mode'] !== 'restore' ? ' checked' : '' ?>> A new website</label><label class="ck"><input type="radio" name="mode" value="restore"<?= $v['mode'] === 'restore' ? ' checked' : '' ?>> A backup</label><?= isset($err['mode']) ? '<p class="er">' . $h($err['mode']) . '</p>' : '' ?></fieldset>
<div data-when="new"><label class="ck"><input type="checkbox" name="samples" value="1"<?= $v['samples'] === '1' ? ' checked' : '' ?>> Add example products and articles as drafts</label><h2>Your owner account</h2><?= $F('name', 'Your name') . $F('email', 'Your email', 'email') . $F('password', 'Choose a password', 'password', 'At least 10 characters.') ?></div>
<div data-when="restore"><p><?= $zips ? 'Backup to use:' : 'Upload the backup ZIP to ' . $h($local) . ' with File Manager, then reload this page.' ?></p><?php if ($zips): ?><p><select name="zip" aria-label="Backup"><?php foreach ($zips as $z): ?><option><?= $h($z) ?></option><?php endforeach ?></select></p><?php endif ?><?= $F('app_key', 'Encryption key from the old site', 'text', 'The app_key value in the old config.php. Without it you will need to type your payment keys again.') ?></div>
<p class="er" data-stop role="alert" hidden>Install is switched off because this private folder can be opened from the web. Close it on the server and reload, or enter a folder outside the website above.</p><button class="btn main">Install</button></form><script src="setup.js"></script><?php endif ?></main></body></html>
