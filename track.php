<?php
/** Emails a fresh order link. The answer is the same whether or not the details match. */
require __DIR__ . '/app/bootstrap.php';
$sent = false;
if (is_post()) {
    csrf_check();
    if (!rate_ok('track' . client_ip(), 8, 900)) flash(t('error.too_many'), 'error');
    else { $o = row('SELECT * FROM orders WHERE number=? AND email=?', [strtoupper(input('number', '', 20)), input('email')]); if ($o) { queue_email('order_link', $o['email'], ['name' => $o['name'], 'number' => $o['number'], 'link' => order_link($o)]); send_mail_after_response(); } $sent = true; }
}
render_page('track', ['title' => t('track.title'), 'sent' => $sent, 'canonical' => url('track')]);
