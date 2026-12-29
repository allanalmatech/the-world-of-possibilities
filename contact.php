<?php
require __DIR__ . '/app/bootstrap.php';
$v = []; $err = [];
if (is_post()) {
    csrf_check(); foreach (['name' => 120, 'email' => 190, 'subject' => 190, 'body' => 5000] as $k => $n) $v[$k] = input($k, '', $n);
    foreach (['name', 'email', 'body'] as $k) if ($v[$k] === '') $err[$k] = t('error.required');
    if ($v['email'] !== '' && !valid_email($v['email'])) $err['email'] = t('error.email');
    if (!$err && !rate_ok('contact' . client_ip(), 5, 3600)) $err['body'] = t('error.too_many');
    if (!$err) { if (input('website') === '') { $id = insert('contact_messages', $v + ['created_at' => now()]); if ($to = setting('site.contact_email')) { queue_email('staff_message', $to, ['name' => $v['name'], 'email' => $v['email'], 'message' => $v['body'], 'link' => abs_url(admin_url('list', ['r' => 'messages']))], "msg$id"); send_mail_after_response(); } } flash(t('contact.sent')); redirect(url('contact')); }
}
render_page('contact', ['title' => t('contact.title'), 'v' => $v, 'err' => $err, 'canonical' => url('contact')]);
