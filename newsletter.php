<?php
/** Newsletter signup with recorded consent, confirmation and one-click unsubscribe. */
require __DIR__ . '/app/bootstrap.php';
if (is_post() && input('do') !== 'off') {
    $back = safe_return(input('to', '', 1000), url('home')); $e = strtolower(input('email'));
    if (input('website') !== '') redirect($back);
    if (!valid_email($e) || input('consent') !== '1') flash(t('error.email'), 'error');
    elseif (!rate_ok('news' . client_ip(), 6, 900)) flash(t('error.too_many'), 'error');
    else {
        $dbl = setting('email.double_optin'); $s = row('SELECT * FROM subscribers WHERE email=?', [$e]);
        if (!$s || $s['status'] !== 'active') {
            q("INSERT INTO subscribers (email,status,consent_text,consent_at,source) VALUES (?,?,?,?,'website') ON DUPLICATE KEY UPDATE status=VALUES(status), consent_text=VALUES(consent_text), consent_at=VALUES(consent_at), unsubscribed_at=NULL", [$e, $dbl ? 'pending' : 'active', t('news.consent'), now()]);
            $id = (int)val('SELECT id FROM subscribers WHERE email=?', [$e]);
            if ($dbl) { queue_email('newsletter_confirm', $e, ['link' => abs_url(url('newsletter', ['ok' => $id, 'k' => sign_ref("news$id", time() + 86400 * 7)]))], "news$id-" . gmdate('YmdH')); send_mail_after_response(); }
        }
        flash(t($dbl ? 'news.check' : 'news.done'));
    }
    redirect($back);
}
$id = input_int('ok') ?: input_int('off'); $k = input('k', '', 100); $msg = t('news.bad_link');
if (input_int('ok') && check_ref("news$id", $k)) { q("UPDATE subscribers SET status='active', confirmed_at=? WHERE id=? AND status='pending'", [now(), $id]); $msg = t('news.done'); }
if (input_int('off') && check_ref("unsub$id", $k)) { if (is_post()) { q("UPDATE subscribers SET status='unsubscribed', unsubscribed_at=? WHERE id=?", [now(), $id]); $msg = t('news.removed'); } else $msg = null; }
render_page('newsletter', ['title' => 'Newsletter', 'noindex' => true, 'msg' => $msg, 'id' => $id, 'k' => $k]);
