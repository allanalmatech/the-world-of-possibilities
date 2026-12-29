<?php
/** Scheduled jobs. In cPanel > Cron Jobs run every 5 minutes: php -q /home/USER/public_html/cron.php */
require __DIR__ . '/app/bootstrap.php';
if (PHP_SAPI !== 'cli') { if (!hash_equals(hash_hmac('sha256', 'cron', app_key()), input('key', '', 100))) { http_response_code(404); exit; } header('Content-Type: text/plain'); }
foreach (job_list() as $n => $_) echo "$n: " . run_job($n) . "\n";
q("INSERT INTO settings (k,v,updated_at) VALUES ('system.cron_seen','1',?) ON DUPLICATE KEY UPDATE updated_at=VALUES(updated_at)", [now()]);
