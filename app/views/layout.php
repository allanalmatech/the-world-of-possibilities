<?php
$th = theme(); $suffix = setting('discovery.title_suffix'); $full = $title && !$home ? "$title | $suffix" : ($title ?: $suffix);
$desc = $description ?: setting('discovery.description') ?: $th['tagline']; $share = $image ?: media_share_url($th['share_image']);
$cur = currency(); $consent = $_COOKIE['wop_consent'] ?? ''; $ga = setting('discovery.ga_id'); $n = cart_count();
$logo = $th['logo'] ? img($th['logo'], '200px', 'logo-img', $th['site_name'], true) : view('logo_mark') . '<span class="logo-text">' . e($th['site_name']) . '</span>';
$nav = $bare ? [] : menu('header'); $here = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($full) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if ($noindex || preview_mode() || setting('discovery.noindex_all')): ?><meta name="robots" content="noindex"><?php elseif ($canonical): ?><link rel="canonical" href="<?= e(abs_url($canonical)) ?>"><?php endif ?>
<meta property="og:title" content="<?= e($title ?: $suffix) ?>"><meta property="og:description" content="<?= e($desc) ?>"><meta property="og:site_name" content="<?= e($th['site_name']) ?>"><meta property="og:type" content="website">
<?php if ($canonical): ?><meta property="og:url" content="<?= e(abs_url($canonical)) ?>"><?php endif ?>
<?php if ($share): ?><meta property="og:image" content="<?= e($share) ?>"><meta name="twitter:card" content="summary_large_image"><?php endif ?>
<?php if ($g = setting('discovery.google_verify')): ?><meta name="google-site-verification" content="<?= e($g) ?>"><?php endif ?>
<?php if ($th['favicon']): ?><link rel="icon" href="<?= e(media_url($th['favicon'], 100)) ?>"><?php else: ?><link rel="icon" href="<?= asset('img/favicon.svg') ?>" type="image/svg+xml"><link rel="icon" href="<?= asset('img/favicon.png') ?>" sizes="96x96"><?php endif ?>
<style nonce="<?= csp_nonce() ?>"><?= theme_css() ?></style>
<link rel="stylesheet" href="<?= asset('css/site.css') ?>">
<?php foreach ($jsonld as $ld): ?><script type="application/ld+json" nonce="<?= csp_nonce() ?>"><?= json_encode($ld, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script><?php endforeach ?>
<script src="<?= asset('js/site.js') ?>" defer></script>
</head>
<body>
<a class="skip" href="#main"><?= e(t('skip')) ?></a>
<?php if (preview_mode()): ?><p class="preview-bar">Preview of unpublished changes. Only signed-in staff can see this.</p><?php endif ?>
<?php if (!$bare): ?>
<?= region('notice') ?>
<header class="top"><div class="wrap top-in">
  <a class="logo" href="<?= url('home') ?>"><?= $logo ?></a>
  <button class="menu-btn" type="button" aria-expanded="false" aria-controls="nav" hidden><?= icon('menu') ?><span><?= e(t('menu')) ?></span></button>
  <nav id="nav" class="nav" aria-label="<?= e(t('menu')) ?>"><ul>
  <?php foreach ($nav as $i): ?><li<?= $i['items'] ? ' class="has-sub"' : '' ?>><?php if ($i['href']): ?><a href="<?= e($i['href']) ?>"<?= $i['new'] ? ' target="_blank" rel="noopener"' : '' ?><?= $i['href'] === $here ? ' aria-current="page"' : '' ?>><?= e($i['label']) ?></a><?php else: ?><span><?= e($i['label']) ?></span><?php endif ?>
    <?php if ($i['items']): ?><ul><?php foreach ($i['items'] as $s): ?><li><a href="<?= e($s['href']) ?>"<?= $s['new'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($s['label']) ?></a></li><?php endforeach ?></ul><?php endif ?></li><?php endforeach ?>
  <li class="phone"><a href="<?= url('account/index') ?>"><?= e(t('account')) ?></a></li></ul></nav>
  <div class="tools">
    <?php if (count(currencies()) > 1): ?><form class="cur" method="post" action="<?= url('currency') ?>"><input type="hidden" name="to" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>"><label class="vh" for="cur"><?= e(t('currency')) ?></label><select id="cur" name="currency" data-autosubmit><?php foreach (currencies() as $c): ?><option<?= $c === $cur ? ' selected' : '' ?>><?= $c ?></option><?php endforeach ?></select><noscript><button>OK</button></noscript></form><?php endif ?>
    <a class="tool" href="<?= url('search') ?>"><?= icon('search') ?><span class="vh"><?= e(t('search')) ?></span></a>
    <a class="tool acc" href="<?= url('account/index') ?>"><?= icon('user') ?><span class="vh"><?= e(t('account')) ?></span></a>
    <a class="tool cart-link" href="<?= url('cart') ?>"><?= icon('bag') ?><span class="vh"><?= e(t('cart')) ?></span><span class="count"<?= $n ? '' : ' hidden' ?>><?= $n ?></span></a>
  </div>
</div></header>
<?php endif ?>
<main id="main" tabindex="-1">
<?php foreach (flash() as [$k, $m]): ?><div class="wrap"><p class="flash <?= $k === 'error' ? 'bad' : 'good' ?>" role="<?= $k === 'error' ? 'alert' : 'status' ?>"><?= e($m) ?></p></div><?php endforeach ?>
<?= $content ?>
</main>
<?php if (!$bare): ?>
<?= region('footer') ?>
<footer class="foot"><div class="wrap">
  <div class="foot-brand"><a class="logo" href="<?= url('home') ?>"><?= $th['logo_light'] ? img($th['logo_light'], '200px', 'logo-img', $th['site_name']) : view('logo_mark') . '<span class="logo-text">' . e($th['site_name']) . '</span>' ?></a><p><?= e($th['tagline']) ?></p>
    <?php if ($soc = setting('site.social')): ?><ul class="social"><?php foreach ($soc as $s): ?><li><a href="<?= e($s['url']) ?>" rel="noopener me"><?= e($s['name']) ?></a></li><?php endforeach ?></ul><?php endif ?></div>
  <?php foreach (menu('footer') as $g): ?><nav aria-label="<?= e($g['label']) ?>"><h2><?= $g['href'] ? '<a href="' . e($g['href']) . '">' . e($g['label']) . '</a>' : e($g['label']) ?></h2><ul><?php foreach ($g['items'] as $s): ?><li><a href="<?= e($s['href']) ?>"><?= e($s['label']) ?></a></li><?php endforeach ?></ul></nav><?php endforeach ?>
  <p class="legal">© <?= gmdate('Y') ?> <?= e($th['site_name']) ?>. <?= e(t('footer.rights')) ?> <a href="<?= url('cookies') ?>"><?= e(t('cookies.change')) ?></a></p>
</div></footer>
<?php endif ?>
<?php if ($ga && $consent === '' && !preview_mode()): ?>
<form class="cookie" method="post" action="<?= url('cookies') ?>" aria-label="<?= e(t('cookies.title')) ?>"><p><?= e(t('cookies.text')) ?></p><input type="hidden" name="to" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>"><button class="btn small" name="analytics" value="0"><?= e(t('cookies.decline')) ?></button><button class="btn small" name="analytics" value="1"><?= e(t('cookies.accept')) ?></button></form>
<?php elseif ($ga && $consent === 'yes' && !preview_mode()): ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($ga) ?>"></script><script nonce="<?= csp_nonce() ?>">window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config',<?= json_encode($ga, JSON_HEX_TAG) ?>)</script>
<?php endif ?>
</body></html>
