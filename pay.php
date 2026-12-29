<?php
/** Practice payment page. Only exists in Test mode; behaves like a provider's hosted page and sends a signed callback. */
require __DIR__ . '/app/bootstrap.php';
if (gateway_mode() !== 'test') not_found();
$p = row("SELECT * FROM payments WHERE provider='test' AND session_ref=?", [input('s')]); if (!$p) not_found();
$o = order_get((int)$p['order_id']);
if (is_post()) {
    csrf_check(); $g = new TestGateway; $do = input('do');
    if (in_array($do, ['paid', 'failed'], true) && $p['status'] === 'started') {
        $g->decide($p['session_ref'], $do);
        $body = j(['id' => 'evt_' . substr($p['session_ref'], 5) . "_$do", 'type' => "test.$do", 'session' => $p['session_ref']]);
        handle_callback('test', $body, ['x-test-signature' => TestGateway::sign($body)]);
    } elseif ($do === 'later') { $g->decide($p['session_ref'], 'paid'); }   // the money arrives, but the callback is late: the scheduled check finds it
    redirect(order_link($o));
}
render_page('pay', ['title' => t('pay.test'), 'noindex' => true, 'bare' => true, 'p' => $p, 'o' => $o]);
