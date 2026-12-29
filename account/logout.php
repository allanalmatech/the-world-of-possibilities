<?php
define('IN_SUBFOLDER', 1); require dirname(__DIR__) . '/app/bootstrap.php';
if (is_post()) { csrf_check(); $_SESSION = []; session_regenerate_id(true); set_cookie('wop_cart', '', 0); }
redirect(url('home'));
