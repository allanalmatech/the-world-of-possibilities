<?php
/** Links inside cart reminder emails: open the saved cart, or stop the reminders. Opening a link changes nothing until a button is pressed. */
require __DIR__ . '/app/bootstrap.php'; header('Cache-Control: no-store');
if (isset($_GET['off'])) {
    $mail = unseal((string)(is_string($_GET['off']) ? $_GET['off'] : '')); if ($mail === null) not_found();
    if (is_post()) { q('INSERT IGNORE INTO reminder_optouts (email,created_at) VALUES (?,?)', [$mail, now()]); q("UPDATE cart_reminders SET status='stopped', note='Asked to stop' WHERE email=? AND status='waiting'", [$mail]); q("DELETE FROM emails WHERE to_email=? AND template='cart_reminder' AND status='queued'", [$mail]); }
    render_page('remind', ['title' => t('reminder.stop'), 'noindex' => true, 'mode' => is_post() ? 'stopped' : 'stop']); exit;
}
$id = input_int('r'); $r = check_ref("cart$id", input('k', '', 100)) ? row('SELECT * FROM cart_reminders WHERE id=?', [$id]) : null;
if (!$r) { render_page('remind', ['title' => t('cart.title'), 'noindex' => true, 'mode' => 'gone']); exit; }
if (is_post()) {
    csrf_check(); $c = cart(true);
    if ((int)$c['id'] !== (int)$r['cart_id']) q('INSERT INTO cart_items (cart_id,variant_id,qty,saved,added_at) SELECT ?, i.variant_id, i.qty, 0, i.added_at FROM cart_items i WHERE i.cart_id=? AND i.saved=0 ON DUPLICATE KEY UPDATE qty=GREATEST(cart_items.qty, VALUES(qty)), saved=0', [$c['id'], $r['cart_id']]);
    redirect(url('cart'));
}
render_page('remind', ['title' => t('cart.title'), 'noindex' => true, 'mode' => 'open']);
