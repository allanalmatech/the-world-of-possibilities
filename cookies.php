<?php
require __DIR__ . '/app/bootstrap.php';
if (is_post()) { set_cookie('wop_consent', input('analytics') === '1' ? 'yes' : 'no', 86400 * 180); $to = safe_return(input('to', '', 1000), ''); if ($to === '') flash(t('cookies.saved')); redirect($to ?: url('cookies')); }
render_page('cookies', ['title' => t('cookies.title'), 'canonical' => url('cookies')]);
