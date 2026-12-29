<?php
define('IN_SUBFOLDER', 1); require dirname(__DIR__) . '/app/bootstrap.php';
$to = safe_return(input('to', '', 1000), url('account/index')); if (customer()) redirect($to);
$err = null; $email = strtolower(input('email'));
if (is_post()) {
    csrf_check();
    if (!rate_ok('login-ip' . client_ip(), 30, 900) || !rate_ok('login' . $email, 8, 900)) $err = t('error.too_many');
    else {
        $u = row("SELECT * FROM customers WHERE email=? AND status='active'", [$email]);
        if (password_verify((string)($_POST['password'] ?? ''), $u['password_hash'] ?? '$2y$12$usesomesillystringforeDk2wDQQXzWcXGmDXm3P0xV2n1xqK0b7G2') && $u) {
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) update('customers', ['password_hash' => password_hash((string)$_POST['password'], PASSWORD_DEFAULT)], 'id=?', [$u['id']]);
            update('customers', ['last_login_at' => now()], 'id=?', [$u['id']]); sign_in_session('customer_id', $u); redirect($to);
        }
        $err = t('account.wrong');
    }
}
render_page('account_form', ['title' => t('account.login'), 'noindex' => true, 'mode' => 'login', 'to' => $to, 'v' => ['email' => $email], 'err' => $err ? ['form' => $err] : []]);
