<?php
require dirname(__DIR__) . '/app/bootstrap.php'; require_admin(); if (is_post()) { $_SESSION = []; session_destroy(); set_cookie('wop_staff', '', 0); } redirect(admin_url('login'));
