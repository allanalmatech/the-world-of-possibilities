<?php
require dirname(__DIR__) . '/app/bootstrap.php'; header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
$to = safe_return(input('to', '', 1000), admin_url('index')); if (admin()) redirect($to); $err = ''; $email = strtolower(input('email')); $mode = input('m'); $tok = input('t', '', 100);
if (is_post()) {
    csrf_check(); $pw = (string)($_POST['password'] ?? '');
    if (!rate_ok('alogin-ip' . client_ip(), 20, 900) || !rate_ok('alogin' . $email . $tok, 8, 900)) $err = 'Too many tries. Wait 15 minutes, then try again.';
    elseif ($mode === 'forgot') { if ($a = row("SELECT * FROM admins WHERE email=? AND status='active'", [$email])) { queue_email('password_reset', $email, ['name' => $a['name'], 'link' => abs_url(admin_url('login', ['m' => 'reset', 't' => make_token('admin_reset', (int)$a['id'], 1800)]))]); send_mail_after_response(); } flash('If that email belongs to a team member, a reset link is on its way.'); redirect(admin_url('login')); }
    elseif ($mode === 'reset') { if ($p = password_problem($pw)) $err = $p; elseif ($id = use_token('admin_reset', $tok)) { q('UPDATE admins SET password_hash=?, session_epoch=session_epoch+1 WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $id]); flash('Password changed. Sign in with the new one.'); redirect(admin_url('login')); } else $err = 'That link has expired. Ask for a new one.'; }
    else {
        $u = row("SELECT * FROM admins WHERE email=? AND status='active'", [$email]);
        if (password_verify($pw, $u['password_hash'] ?? '$2y$12$usesomesillystringforeDk2wDQQXzWcXGmDXm3P0xV2n1xqK0b7G2') && $u) { sign_in_session('admin_id', $u); update('admins', ['last_login_at' => now()], 'id=?', [$u['id']]); set_cookie('wop_staff', sign_ref('staff', time() + 43200), 43200); audit('sign_in'); redirect($to); }
        $err = 'That email and password do not match.';
    }
}
$h = '<div class="signin"><h1>' . (['forgot' => 'Reset your password', 'reset' => 'Choose a new password'][$mode] ?? 'Sign in') . '</h1>';
if ($err) $h .= '<p class="flash bad" role="alert">' . e($err) . '</p>';
$h .= '<form method="post">' . csrf_field() . '<input type="hidden" name="to" value="' . e($to) . '"><input type="hidden" name="m" value="' . e($mode) . '"><input type="hidden" name="t" value="' . e($tok) . '">';
if ($mode !== 'reset') $h .= '<p><label for="em">Email</label><input id="em" type="email" name="email" value="' . e($email) . '" required autocomplete="username"></p>';
if ($mode !== 'forgot') $h .= '<p><label for="pw">' . ($mode === 'reset' ? 'New password' : 'Password') . '</label><input id="pw" type="password" name="password" required autocomplete="' . ($mode === 'reset' ? 'new' : 'current') . '-password"></p>';
$h .= '<button class="btn main">' . ($mode === 'forgot' ? 'Email me a link' : ($mode === 'reset' ? 'Save password' : 'Sign in')) . '</button></form><p><a href="' . admin_url('login', $mode === '' ? ['m' => 'forgot'] : []) . '">' . ($mode === '' ? 'Forgotten your password?' : 'Back to sign in') . '</a></p></div>';
admin_page('Sign in', $h, ['nohead' => true, 'class' => 'out']);
