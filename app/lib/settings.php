<?php
/** Settings, encrypted secrets, and editable interface wording. */

function settings_schema(): array { static $s; return $s ??= require APP . '/settings_schema.php'; }
function setting(string $key) {
    static $defaults;
    if ($defaults === null) { $defaults = []; foreach (settings_schema() as $g => $def) foreach ($def['fields'] as $f) if (isset($f['key'])) $defaults["$g.{$f['key']}"] = $f['default'] ?? field_empty($f); }
    $all = settings_db();
    return array_key_exists($key, $all) ? $all[$key] : ($defaults[$key] ?? null);
}
function settings_db(bool $reset = false): array {
    static $all;
    if ($reset) $all = null;
    if ($all === null) { $all = []; if (config()) foreach (pairs('SELECT k, v FROM settings') as $k => $v) $all[$k] = json_decode($v, true); }
    return $all;
}
function setting_save(string $key, $v): void {
    q('INSERT INTO settings (k,v,updated_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE v=VALUES(v), updated_at=VALUES(updated_at)', [$key, j($v), now()]);
    settings_db(true);
}
/* Secrets are sealed with the key in config.php, which is never stored in the database or in backups. */
function app_key(): string { return base64_decode((string)config('app_key')); }
function secret_save(string $k, string $plain): void {
    if ($plain === '') { q('DELETE FROM secrets WHERE k=?', [$k]); return; }
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    q('INSERT INTO secrets (k,v,hint,updated_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE v=VALUES(v), hint=VALUES(hint), updated_at=VALUES(updated_at)',
        [$k, base64_encode($n . sodium_crypto_secretbox($plain, $n, app_key())), mb_strlen($plain) > 12 ? mb_substr($plain, -4) : '', now()]);
}
function secret(string $k): string {
    $v = val('SELECT v FROM secrets WHERE k=?', [$k]);
    if (!$v) return '';
    $raw = base64_decode($v);
    $p = sodium_crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), app_key());
    return $p === false ? '' : $p;
}
function secret_hint(string $k): ?string { $r = row('SELECT hint FROM secrets WHERE k=?', [$k]); return $r ? ($r['hint'] !== '' ? 'Saved, ends in ' . $r['hint'] : 'Saved') : null; }

function string_defaults(): array { static $s; return $s ??= require APP . '/seeds/strings.php'; }
/** Public wording. Editors change it in Wording; {name} placeholders are filled here. */
function t(string $k, array $vars = []): string {
    static $over;
    $over ??= config() ? pairs('SELECT k, v FROM ui_strings') : [];
    $s = $over[$k] ?? null;
    if ($s === null) foreach (string_defaults() as $group) if (isset($group[$k])) { $s = $group[$k]; break; }
    $s ??= $k;
    foreach ($vars as $n => $v) $s = str_replace('{' . $n . '}', (string)$v, $s);
    return $s;
}
