<?php
/** Provider callbacks: webhook.php?p=stripe, paypal, telr, paytabs or checkout. Signature checked before anything is read. */
require __DIR__ . '/app/bootstrap.php';
$p = input('p'); if (!is_post() || !isset(CARD_GATEWAYS[$p])) { http_response_code(404); exit; }
if (!setting("payments.{$p}_enabled")) { http_response_code(404); exit; }
$body = file_get_contents('php://input', false, null, 0, 1048576); $h = [];
foreach ($_SERVER as $k => $v) if (str_starts_with($k, 'HTTP_')) $h[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
try { http_response_code(handle_callback($p, $body, $h)); } catch (Throwable $x) { app_log("$p callback: " . $x->getMessage(), 'payments'); http_response_code(500); }
