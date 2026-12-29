<ul class="shelf"><?php foreach ($list as $p): $u = url('product', ['slug' => $p['slug']]); ?>
<li class="item t-<?= $p['type'] ?>">
  <a class="stand" href="<?= e($u) ?>" tabindex="-1" aria-hidden="true"><?= $p['cover_id'] ? img((int)$p['cover_id'], '(max-width:640px) 45vw, 260px', 'cover', '') : '<span class="cover blank">' . e($p['title']) . '</span>' ?></a>
  <div class="plate"><<?= $h ?>><a href="<?= e($u) ?>"><?= e($p['title']) ?></a></<?= $h ?>>
  <?php if ($p['author']): ?><p class="by"><?= e($p['author']) ?></p><?php elseif ($p['subtitle']): ?><p class="by"><?= e($p['subtitle']) ?></p><?php endif ?>
  <p class="row"><?= price_html($p) ?><?php if (!$p['available']): ?> <span class="tag"><?= e(t('badge.sold_out')) ?></span><?php elseif ($p['was'] && $p['price'] == $p['price_max']): ?> <span class="tag hot"><?= e(t('badge.sale')) ?></span><?php elseif ($p['published_on'] && $p['published_on'] > gmdate('Y-m-d', time() - 86400 * 45)): ?> <span class="tag new"><?= e(t('badge.new')) ?></span><?php endif ?></p></div>
</li><?php endforeach ?></ul>
