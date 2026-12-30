<?php
/** Configuration, URLs, escaping, small helpers. */

class NotFound extends RuntimeException {}
class UserError extends RuntimeException {}   // message is safe to show to the person using the site

function storage_path(string $sub = '', ?string $set = null): string {
    static $dir;
    if ($set) $dir = $set;
    if (!$dir) {
        $local = is_file(APP . '/local.php') ? require APP . '/local.php' : [];
        $dir = $local['storage'] ?? ROOT . '/storage';
    }
    return $dir . ($sub === '' ? '' : '/' . $sub);
}
function config(?string $key = null, ?array $set = null) {
    static $c;
    if ($set) return $c = $set;
    if ($c === null) { $f = storage_path('config.php'); $c = is_file($f) ? require $f : false; if ($c && empty($c['installed']) && !defined('INSTALLING')) $c = false; }
    return $key === null ? $c : ($c[$key] ?? null);
}
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function now(int $offset = 0): string { return gmdate('Y-m-d H:i:s', time() + $offset); }
function base_path(): string { return rtrim((string)parse_url((string)config('base_url'), PHP_URL_PATH), '/'); }
function origin(): string { $u = parse_url((string)config('base_url')); return $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : ''); }
function abs_url(string $path): string { return preg_match('~^https?://~', $path) ? $path : origin() . $path; }
function asset(string $file): string { $f = ROOT . "/assets/$file"; return base_path() . "/assets/$file?v=" . (is_file($f) ? filemtime($f) : APP_VERSION); }

/** Address of a public screen. Works with or without server rewrites. */
function url(string $route, array $q = []): string {
    static $pretty = ['home' => '', 'shop' => 'shop', 'book' => 'books', 'merch' => 'merchandise', 'digital' => 'digital', 'videos' => 'videos', 'articles' => 'articles'];
    static $files = ['book' => 'shop.php?type=book', 'merch' => 'shop.php?type=merch', 'digital' => 'shop.php?type=digital', 'home' => ''];
    static $keyed = ['product' => 'slug', 'article' => 'slug', 'video' => 'id', 'page' => 'slug', 'collection' => 'slug'];
    $b = base_path() . '/';
    $rw = (bool)setting('site.pretty_urls');
    if (isset($keyed[$route])) {
        $k = $keyed[$route]; $v = $q[$k]; unset($q[$k]);
        if ($rw) $p = ($route === 'page' ? '' : "$route/") . $v;
        else $p = $route === 'collection' ? "shop.php?collection=$v" : "$route.php?$k=$v";
    } elseif ($rw && isset($pretty[$route])) $p = $pretty[$route];
    else $p = $files[$route] ?? "$route.php";
    if ($q) $p .= (str_contains($p, '?') ? '&' : '?') . http_build_query($q);
    return $b . $p;
}
function admin_url(string $file, array $q = []): string { return base_path() . "/admin/$file.php" . ($q ? '?' . http_build_query($q) : ''); }

/** Only the page's own host, or a same-site path, is accepted as a return target. */
function safe_return(?string $to, string $fallback): string {
    return $to && preg_match('~^/(?![/\\\\])[^\r\n\\\\]*$~', $to) ? $to : $fallback;
}
function redirect(string $to, int $code = 303): never { header('Location: ' . $to, true, $code); exit; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function input(string $k, string $default = '', int $max = 500): string {
    $v = $_POST[$k] ?? $_GET[$k] ?? $default;
    return is_string($v) ? mb_substr(trim(mb_scrub($v)), 0, $max) : $default;
}
function input_int(string $k, int $default = 0): int { return (int)filter_var($_POST[$k] ?? $_GET[$k] ?? $default, FILTER_VALIDATE_INT, ['options' => ['default' => $default]]); }
function slugify(string $s): string {
    $s = function_exists('transliterator_transliterate') ? transliterator_transliterate('Any-Latin; Latin-ASCII', $s) : $s;
    return trim(mb_substr(trim(preg_replace('~[^a-z0-9]+~', '-', strtolower((string)$s)), '-'), 0, 100), '-') ?: 'item';
}
function local_date(?string $utc, string $fmt = 'j M Y'): string {
    if (!$utc) return '';
    return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(setting('site.timezone')))->format($fmt);
}
function to_utc(string $local): string { return (new DateTime($local, new DateTimeZone(setting('site.timezone'))))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'); }
function j($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); }
function unj(?string $s): array { $v = $s ? json_decode($s, true) : []; return is_array($v) ? $v : []; }

/* Money is always integer minor units plus an ISO code. AED, USD and GBP all have two decimals. */
const CURRENCIES = ['AED' => 'AED ', 'USD' => '$', 'GBP' => '£'];
function money(int $minor, string $cur): string { return ($minor < 0 ? '−' : '') . CURRENCIES[$cur] . number_format(abs($minor) / 100, 2); }
function to_minor(string $s): ?int {
    $s = str_replace([',', ' '], '', trim($s));
    if (!preg_match('~^(\d{1,7})(?:\.(\d{1,2}))?$~', $s, $m)) return null;
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
}
function from_minor(?int $m): string { return $m === null ? '' : number_format($m / 100, 2, '.', ''); }

function app_log(string $msg, string $file = 'app'): void {
    $dir = storage_path('logs');
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    @file_put_contents("$dir/$file-" . gmdate('Y-m') . '.log', '[' . gmdate('c') . '] ' . preg_replace('~\s*\n\s*~', ' | ', $msg) . "\n", FILE_APPEND | LOCK_EX);
}
function fail_page(Throwable $x): void {
    if (PHP_SAPI === 'cli') { fwrite(STDERR, $x . "\n"); exit(1); }
    if ($x instanceof NotFound) { not_found(); }
    $ref = bin2hex(random_bytes(4));
    app_log("$ref " . get_class($x) . ': ' . $x->getMessage() . ' at ' . $x->getFile() . ':' . $x->getLine() . "\n" . $x->getTraceAsString());
    while (ob_get_level()) ob_end_clean();
    http_response_code(500);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) { header('Content-Type: application/json'); echo j(['error' => "Something went wrong. Reference $ref."]); exit; }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Something went wrong</title><body><h1>Something went wrong</h1><p>Please try again in a minute. If it keeps happening, quote reference <strong>' . $ref . '</strong>.</p>';
    exit;
}
function not_found(): never {
    while (ob_get_level()) ob_end_clean();
    http_response_code(404);
    render_page('404', ['title' => t('notfound.title'), 'noindex' => true]);
    exit;
}
function json_out(array $data, int $code = 200): never { http_response_code($code); header('Content-Type: application/json'); header('Cache-Control: no-store'); echo j($data); exit; }

/** Small HTTP client for provider APIs. Never logs bodies. */
function http_request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 15): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch);
    if ($res === false) throw new RuntimeException("Provider could not be reached: $err");
    return ['code' => $code, 'body' => (string)$res, 'json' => json_decode((string)$res, true)];
}
