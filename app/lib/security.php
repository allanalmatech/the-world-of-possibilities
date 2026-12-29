<?php
/** Sessions, CSRF, permissions, rate limits, tokens, audit. */

function csp_nonce(): string { static $n; return $n ??= base64_encode(random_bytes(12)); }
function send_security_headers(): void {
    $ga = setting('discovery.ga_id') ? ' https://www.googletagmanager.com' : '';
    $gc = $ga ? ' https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com' : '';
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "'$ga; style-src 'self' 'nonce-" . csp_nonce() . "'; img-src 'self' data: blob:$gc; connect-src 'self'$gc; frame-src 'self' https://www.youtube-nocookie.com; object-src 'none'; base-uri 'self'; form-action 'self' https://checkout.stripe.com https://www.paypal.com https://www.sandbox.paypal.com" . (setting('payments.telr_enabled') ? ' https://secure.telr.com' : '') . (setting('payments.paytabs_enabled') ? ' https://' . PayTabsGateway::host() : '') . (setting('payments.checkout_enabled') ? ' https://*.checkout.com' : '') . (defined('STRIPE_API') ? ' ' . STRIPE_API : '') . "; frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (is_https()) header('Strict-Transport-Security: max-age=15552000');
}
function is_https(): bool { return str_starts_with((string)config('base_url'), 'https://'); }
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? 'cli'; }

function start_session(string $name): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = storage_path('sessions');
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    session_save_path($dir);
    session_name($name);
    session_start(['cookie_httponly' => true, 'cookie_secure' => is_https(), 'cookie_samesite' => 'Lax', 'cookie_path' => base_path() . '/', 'use_strict_mode' => true, 'cache_limiter' => '',
        'gc_maxlifetime' => 43200, 'gc_probability' => 1, 'gc_divisor' => 200]);
}
/** Visitors only get a session once they do something that needs one. */
function shop_session(bool $force = false): bool {
    if (session_status() === PHP_SESSION_ACTIVE) return true;
    if (!$force && empty($_COOKIE['wop_shop'])) return false;
    start_session('wop_shop');
    return true;
}
function flash(?string $msg = null, string $kind = 'ok'): array {
    if ($msg !== null) { if (session_status() !== PHP_SESSION_ACTIVE) shop_session(true); $_SESSION['flash'][] = [$kind, $msg]; return []; }
    if (session_status() !== PHP_SESSION_ACTIVE && !shop_session()) return [];
    $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f;
}
function csrf_token(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) shop_session(true);
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(20));
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void {
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) json_out(['error' => 'Your session has ended. Reload the page and sign in again; copy any unsaved text first.'], 419);
        http_response_code(419);
        flash(t('error.expired_form'), 'error');
        redirect(safe_return(parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH) ?: null, url('home')));
    }
}
/** Fixed-window limiter. Returns false once the limit is passed. */
function rate_ok(string $bucket, int $max, int $seconds): bool {
    $k = hash('sha256', $bucket); $t = time();
    q('INSERT INTO rate_limits (k, window_start, hits) VALUES (?,?,1) ON DUPLICATE KEY UPDATE hits = IF(window_start < ?, 1, hits + 1), window_start = IF(window_start < ?, ?, window_start)', [$k, $t, $t - $seconds, $t - $seconds, $t]);
    return (int)val('SELECT hits FROM rate_limits WHERE k=?', [$k]) <= $max;
}
/** Signed, expiring reference used in guest order links and downloads. */
function sign_ref(string $what, int $expires): string { return $expires . '.' . substr(hash_hmac('sha256', "$what|$expires", app_key()), 0, 40); }
function check_ref(string $what, string $token): bool {
    [$exp] = explode('.', $token . '.', 2);
    return ctype_digit($exp) && (int)$exp > time() && hash_equals(sign_ref($what, (int)$exp), $token);
}
function make_token(string $kind, int $subject, int $ttl): string {
    $t = bin2hex(random_bytes(24));
    q('UPDATE auth_tokens SET used_at=? WHERE kind=? AND subject_id=? AND used_at IS NULL', [now(), $kind, $subject]);
    insert('auth_tokens', ['kind' => $kind, 'subject_id' => $subject, 'token_hash' => hash('sha256', $t), 'expires_at' => now($ttl), 'created_at' => now()]);
    return $t;
}
function use_token(string $kind, string $t, bool $consume = true): ?int {
    $r = row('SELECT * FROM auth_tokens WHERE kind=? AND token_hash=? AND used_at IS NULL AND expires_at>?', [$kind, hash('sha256', $t), now()]);
    if (!$r) return null;
    if ($consume && !q('UPDATE auth_tokens SET used_at=? WHERE id=? AND used_at IS NULL', [now(), $r['id']])->rowCount()) return null;
    return (int)$r['subject_id'];
}

/* Staff */
const ROLES = [
    'owner' => ['label' => 'Owner', 'can' => ['*']],
    'editor' => ['label' => 'Content Editor', 'can' => ['content', 'media', 'videos', 'wording', 'messages']],
    'store' => ['label' => 'Store Manager', 'can' => ['catalog', 'media', 'orders', 'coupons', 'reviews', 'reports', 'messages']],
];  // Owner only: refunds, customers export, settings, integrations, users, backups, audit.
function admin(): ?array {
    static $a = false;
    if ($a !== false) return $a;
    if (session_status() !== PHP_SESSION_ACTIVE) start_session('wop_admin');
    $id = $_SESSION['admin_id'] ?? 0;
    $u = $id ? row("SELECT * FROM admins WHERE id=? AND status='active'", [$id]) : null;
    if ($u && ((int)$u['session_epoch'] !== ($_SESSION['epoch'] ?? 0) || time() - ($_SESSION['seen'] ?? 0) > 7200)) { $u = null; $_SESSION = []; }
    if ($u) $_SESSION['seen'] = time();
    return $a = $u;
}
function can(string $perm): bool { $r = ROLES[admin()['role'] ?? ''] ?? null; return $r && (in_array('*', $r['can'], true) || in_array($perm, $r['can'], true)); }
function require_admin(string $perm = ''): array {
    header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    $json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    if (!admin()) { if ($json) json_out(['error' => 'You have been signed out. Sign in again in another tab, then save.'], 401); redirect(admin_url('login', ['to' => $_SERVER['REQUEST_URI'] ?? ''])); }
    if ($perm && !can($perm)) {
        if ($json) json_out(['error' => 'Your role does not allow this.'], 403);
        http_response_code(403); admin_page('No access', '<p>Your role does not include this screen. Ask an owner if you need it.</p>'); exit;
    }
    if (is_post()) csrf_check();
    return admin();
}
function audit(string $action, string $entity = '', $id = '', string $detail = ''): void {
    insert('audit_log', ['admin_id' => $_SESSION['admin_id'] ?? null, 'action' => $action, 'entity' => $entity, 'entity_id' => (string)$id, 'detail' => mb_substr($detail, 0, 1000), 'created_at' => now()]);
}

/* Customers */
function customer(): ?array {
    static $c = false;
    if ($c !== false) return $c;
    if (!shop_session()) return $c = null;
    $id = $_SESSION['customer_id'] ?? 0;
    $u = $id ? row("SELECT * FROM customers WHERE id=? AND status='active'", [$id]) : null;
    if ($u && (int)$u['session_epoch'] !== ($_SESSION['epoch'] ?? 0)) $u = null;
    return $c = $u;
}
function require_customer(): array {
    header('Cache-Control: no-store');
    if (!customer()) redirect(url('account/login', ['to' => $_SERVER['REQUEST_URI'] ?? '']));
    return customer();
}
function sign_in_session(string $key, array $u): void {
    session_regenerate_id(true);
    $_SESSION[$key] = (int)$u['id']; $_SESSION['epoch'] = (int)$u['session_epoch']; $_SESSION['seen'] = time(); unset($_SESSION['csrf']);
}
function password_problem(string $p): ?string {
    if (mb_strlen($p) < 10) return t('error.password_short');
    if (strlen($p) > 200) return t('error.password_long');
    if (preg_match('~^(.)\1+$|^(password|1234567890|qwertyuiop)~i', $p)) return t('error.password_common');
    return null;
}
function valid_email(string $s): bool { return strlen($s) <= 190 && filter_var($s, FILTER_VALIDATE_EMAIL) !== false; }
