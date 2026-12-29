<?php
define('IN_SUBFOLDER', 1); require dirname(__DIR__) . '/app/bootstrap.php';
$to = safe_return(input('to', '', 1000), url('account/index')); if (customer()) redirect($to);
$err = []; $v = ['name' => input('name', '', 120), 'email' => strtolower(input('email'))];
if (is_post()) {
    csrf_check(); $pw = (string)($_POST['password'] ?? '');
    if ($v['name'] === '') $err['name'] = t('error.required'); if (!valid_email($v['email'])) $err['email'] = t('error.email'); if ($p = password_problem($pw)) $err['password'] = $p;
    if (!$err && !rate_ok('register' . client_ip(), 10, 3600)) $err['form'] = t('error.too_many');
    if (!$err) {
        try { $id = insert('customers', $v + ['password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'created_at' => now()]); }
        catch (PDOException $x) { if (!is_duplicate($x)) throw $x; $err['email'] = t('account.exists'); }
        if (!$err) {
            queue_email('verify_email', $v['email'], ['name' => $v['name'], 'link' => abs_url(url('account/verify', ['t' => make_token('verify', $id, 86400 * 3)]))]); send_mail_after_response();
            sign_in_session('customer_id', row('SELECT * FROM customers WHERE id=?', [$id])); flash(t('account.verify_sent')); redirect($to);
        }
    }
}
render_page('account_form', ['title' => t('account.register'), 'noindex' => true, 'mode' => 'register', 'to' => $to, 'v' => $v, 'err' => $err]);
