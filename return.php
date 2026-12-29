<?php
/** Where a payment page sends the shopper back with a form post. It only forwards them to their signed order link; it confirms nothing. */
require __DIR__ . '/app/bootstrap.php';
$n = is_string($_GET['n'] ?? null) ? $_GET['n'] : ''; $k = is_string($_GET['k'] ?? null) ? $_GET['k'] : '';
if (!preg_match('~^WP-[A-Z0-9]{8}$~', $n) || !preg_match('~^[0-9]+\.[a-f0-9]{40}$~', $k)) not_found();
redirect(url('order', ['n' => $n, 'k' => $k]));
