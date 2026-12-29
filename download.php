<?php
/** Digital delivery. Every request checks the signed link or the owner's account, then streams from private storage. */
require __DIR__ . '/app/bootstrap.php';
$id = input_int('e'); $e = row('SELECT * FROM entitlements WHERE id=?', [$id]); $c = customer();
if (!$e || !(check_ref("dl$id", input('k', '', 100)) || ($c && (int)$e['customer_id'] === (int)$c['id']))) { flash(t('order.link_expired'), 'error'); redirect(url('track')); }
$f = row('SELECT * FROM digital_files WHERE variant_id=? AND current=1 ORDER BY id DESC LIMIT 1', [$e['variant_id']]); $path = $f ? storage_path('digital/' . $f['storage_name']) : '';
if ($e['revoked_at'] || !$f || !is_file($path)) not_found();
$range = $_SERVER['HTTP_RANGE'] ?? ''; $size = filesize($path); $from = 0; $to = $size - 1;
if (preg_match('~^bytes=(\d+)-(\d*)$~', $range, $m) && (int)$m[1] < $size) { $from = (int)$m[1]; if ($m[2] !== '') $to = min($to, (int)$m[2]); }
// Only a request for the start of the file uses up a download, so a paused download can continue.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD' && $from === 0 && !q('UPDATE entitlements SET downloads=downloads+1 WHERE id=? AND revoked_at IS NULL AND downloads<max_downloads', [$id])->rowCount()) { flash(t('order.download_none'), 'error'); redirect(url('track')); }
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
while (ob_get_level()) ob_end_clean(); @set_time_limit(0);
if ($range && ($from > 0 || $to < $size - 1)) { http_response_code(206); header("Content-Range: bytes $from-$to/$size"); }
header('Content-Type: application/octet-stream'); header('Content-Length: ' . ($to - $from + 1)); header('Accept-Ranges: bytes'); header('Cache-Control: private, no-store'); header('X-Robots-Tag: noindex');
header('Content-Disposition: attachment; filename="' . preg_replace('~[^\w. -]~', '_', $f['original_name']) . "\"; filename*=UTF-8''" . rawurlencode($f['original_name']));
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') exit;
$h = fopen($path, 'rb'); fseek($h, $from); $left = $to - $from + 1;
while ($left > 0 && !feof($h) && !connection_aborted()) { $b = fread($h, min(262144, $left)); $left -= strlen($b); echo $b; flush(); }
