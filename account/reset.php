<?php
define('IN_SUBFOLDER', 1); require dirname(__DIR__) . '/app/bootstrap.php';
header('Referrer-Policy: no-referrer'); $t = input('t', '', 100); $err = [];
if (!use_token('reset', $t, false)) { flash(t('account.reset_bad'), 'error'); redirect(url('account/forgot')); }
if (is_post()) {
    csrf_check(); $pw = (string)($_POST['password'] ?? '');
    if ($p = password_problem($pw)) $err['password'] = $p;
    elseif ($id = use_token('reset', $t)) { q('UPDATE customers SET password_hash=?, session_epoch=session_epoch+1 WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $id]); flash(t('account.reset_done')); redirect(url('account/login')); }
}
render_page('account_form', ['title' => t('account.new_password'), 'noindex' => true, 'mode' => 'reset', 'to' => '', 't' => $t, 'v' => [], 'err' => $err]);
