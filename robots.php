<?php
require __DIR__ . '/app/bootstrap.php'; header('Content-Type: text/plain'); $b = base_path();
echo "User-agent: *\n"; if (setting('discovery.noindex_all') || setting('site.coming_soon')) { echo "Disallow: /\n"; exit; }
foreach (['admin/', 'account/', 'cart.php', 'checkout.php', 'order.php', 'pay.php', 'download.php', 'search.php'] as $x) echo "Disallow: $b/$x\n";
echo 'Sitemap: ' . abs_url(setting('site.pretty_urls') ? "$b/sitemap.xml" : "$b/sitemap.php") . "\n";
