<?php
define('IN_SUBFOLDER', 1); require dirname(__DIR__) . '/app/bootstrap.php';
if (is_post()) {
    csrf_check(); $e = strtolower(input('email'));
    if (!rate_ok('forgot-ip' . client_ip(), 10, 3600) || !rate_ok('forgot' . $e, 3, 3600)) flash(t('error.too_many'), 'error');
    else { if ($c = row("SELECT * FROM customers WHERE email=? AND status='active'", [$e])) { queue_email('password_reset', $e, ['name' => $c['name'], 'link' => abs_url(url('account/reset', ['t' => make_token('reset', (int)$c['id'], 3600)]))]); send_mail_after_response(); } flash(t('account.reset_sent')); }
    redirect(url('account/forgot'));
}
render_page('account_form', ['title' => t('account.forgot'), 'noindex' => true, 'mode' => 'forgot', 'to' => '', 'v' => [], 'err' => []]);
