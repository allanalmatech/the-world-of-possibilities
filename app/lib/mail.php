<?php
/** Email queue. Messages are written in the same transaction as the change they describe, then sent in small batches. */
require_once APP . '/vendor/phpmailer/Exception.php';
require_once APP . '/vendor/phpmailer/PHPMailer.php';
require_once APP . '/vendor/phpmailer/SMTP.php';

function queue_email(string $template, string $to, array $vars, ?string $dedupe = null, string $extraHtml = '', string $unsub = ''): void {
    $t = row('SELECT * FROM email_templates WHERE k=?', [$template]);
    if (!$t) { app_log("missing email template $template"); return; }
    $vars += ['site' => theme()['site_name']]; $sub = $t['subject']; $body = rich($t['body']);
    foreach ($vars as $k => $v) {
        $sub = str_replace('{' . $k . '}', (string)$v, $sub);
        $body = str_replace('{' . $k . '}', preg_match('~^https?://\S+$~', (string)$v) ? '<a href="' . e($v) . '">' . e($v) . '</a>' : nl2br(e($v)), $body);
    }
    $body = str_contains($body, '{details}') ? str_replace(['<p>{details}</p>', '{details}'], $extraHtml, $body) : $body . $extraHtml;
    q('INSERT IGNORE INTO emails (to_email,subject,body,template,dedupe_key,unsub_url,next_at,created_at) VALUES (?,?,?,?,?,?,?,?)', [$to, mb_substr(str_replace(["\r", "\n"], ' ', $sub), 0, 190), $body, $template, $dedupe, $unsub, now(), now()]);
}
function email_order(string $template, array $o, string $dedupe, ?string $to = null, array $vars = []): void {
    $cur = $o['currency']; $td = 'padding:8px 0;border-bottom:1px solid #dfe3f3;'; $rows = '';
    foreach (order_lines((int)$o['id']) as $l) $rows .= '<tr><td style="' . $td . '">' . e($l['title']) . ($l['options'] ? '<br><small>' . e($l['options']) . '</small>' : '') . ' × ' . $l['qty'] . '</td><td align="right" style="' . $td . '">' . money($l['unit_amount'] * $l['qty'], $cur) . '</td></tr>';
    $sum = [[t('cart.subtotal'), (int)$o['subtotal']]];
    if ($o['discount']) $sum[] = [t('cart.discount'), -$o['discount']];
    if ($o['points_discount']) $sum[] = [t('loyalty.discount'), -$o['points_discount']];
    if ($o['address']) $sum[] = [t('cart.shipping'), (int)$o['shipping']];
    if (!$o['prices_include_tax'] && $o['tax']) $sum[] = [t('cart.tax'), (int)$o['tax']];
    $sum[] = [t('cart.total'), (int)$o['total']];
    foreach ($sum as [$a, $b]) $rows .= '<tr><td style="padding:4px 0">' . e($a) . '</td><td align="right">' . money($b, $cur) . '</td></tr>';
    $html = '<table width="100%" cellspacing="0" cellpadding="0" style="margin:16px 0">' . $rows . '</table>';
    if ($o['prices_include_tax'] && $o['tax']) $html .= '<p>' . e(t('cart.tax_included', ['amount' => money((int)$o['tax'], $cur), 'name' => t('cart.tax')])) . '</p>';
    if (setting('store.tax_number')) $html .= '<p><small>' . e(setting('store.tax_number')) . '</small></p>';
    $link = $to ? abs_url(admin_url('order', ['id' => $o['id']])) : order_link($o);
    queue_email($template, $to ?? $o['email'], $vars + ['name' => $o['name'], 'number' => $o['number'], 'total' => money((int)$o['total'], $cur), 'link' => $link], $dedupe, $html);
}
function email_layout(string $body): string {
    $t = theme();
    return '<!doctype html><html lang="en"><body style="margin:0;background:' . $t['c_tint'] . ';font:16px/1.55 Arial,sans-serif;color:' . $t['c_ink'] . '"><table width="100%" cellspacing="0" cellpadding="24"><tr><td align="center"><table width="560" style="max-width:100%;background:#fff;border-radius:8px" cellspacing="0" cellpadding="32"><tr><td><p style="font-weight:bold;color:' . $t['c_primary'] . ';margin:0 0 20px">' . e($t['site_name']) . '</p>' . $body . '</td></tr></table></td></tr></table></body></html>';
}
function send_one(string $to, string $subject, string $body, string $unsub = ''): void {
    $html = email_layout($body); $tr = setting('email.transport');
    if ($tr === 'log') { $d = storage_path('logs/mail'); if (!is_dir($d)) mkdir($d, 0700, true); file_put_contents("$d/" . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.html', "<!-- To: $to | Subject: $subject" . ($unsub ? " | List-Unsubscribe: $unsub" : '') . " -->\n$html"); return; }
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    $m->CharSet = 'UTF-8'; $m->Timeout = 12; $m->XMailer = ' ';
    if ($tr === 'smtp') { $m->isSMTP(); $m->Host = setting('email.smtp_host'); $m->Port = (int)setting('email.smtp_port'); $m->SMTPSecure = setting('email.smtp_security'); if (setting('email.smtp_user')) { $m->SMTPAuth = true; $m->Username = setting('email.smtp_user'); $m->Password = secret('email.smtp_pass'); } }
    else $m->isMail();
    $m->setFrom(setting('email.from_email') ?: setting('site.contact_email'), setting('email.from_name')); $m->addAddress($to);
    if ($unsub !== '') { $m->addCustomHeader('List-Unsubscribe', "<$unsub>"); $m->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click'); }
    $m->isHTML(true); $m->Subject = $subject; $m->Body = $html; $m->AltBody = trim(html_entity_decode(strip_tags(preg_replace('~<(br|/p|/tr|/h\d)[^>]*>~', "\n", $body)), ENT_QUOTES, 'UTF-8'));
    $m->send();
}
/** Sends due messages. Each is claimed first, so two runs cannot send the same one. */
function send_mail_batch(int $max = 20): string {
    $sent = 0; $bad = 0; $end = time() + 40;
    q("UPDATE emails SET status='queued' WHERE status='sending' AND next_at<?", [now(-900)]);
    foreach (rows("SELECT * FROM emails WHERE status='queued' AND next_at<=? ORDER BY id LIMIT $max", [now()]) as $m) {
        if (time() > $end) break;
        if (!q("UPDATE emails SET status='sending', attempts=attempts+1, next_at=? WHERE id=? AND status='queued'", [now(), $m['id']])->rowCount()) continue;
        try { send_one($m['to_email'], $m['subject'], $m['body'], $m['unsub_url']); update('emails', ['status' => 'sent', 'sent_at' => now(), 'error' => ''], 'id=?', [$m['id']]); $sent++; }
        catch (Throwable $x) { $n = $m['attempts'] + 1; update('emails', ['status' => $n >= 6 ? 'failed' : 'queued', 'next_at' => now(60 * 4 ** $n), 'error' => mb_substr(preg_replace('~\s+~', ' ', strip_tags($x->getMessage())), 0, 300)], 'id=?', [$m['id']]); $bad++; }
    }
    return "$sent sent" . ($bad ? ", $bad failed" : '');
}
function send_mail_after_response(): void {
    static $on; if ($on) return; $on = true;
    register_shutdown_function(function () {
        try { if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request(); send_mail_batch(4); }
        catch (Throwable $x) { app_log('mail: ' . $x->getMessage()); }
    });
}
