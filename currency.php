<?php
require __DIR__ . '/app/bootstrap.php';
if (is_post() && in_array(input('currency'), currencies(), true)) set_cookie('wop_cur', input('currency'), 86400 * 365);
redirect(safe_return(input('to', '', 1000), url('home')));
