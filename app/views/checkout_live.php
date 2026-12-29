<?php if ($ship): ?><fieldset class="methods"><legend><?= e(t('checkout.method')) ?></legend><?php if (!$opts): ?><p class="err"><?= e(t('checkout.no_methods')) ?></p><?php endif ?><?php foreach ($opts as $o): $free = $o['free_over'] !== null && $t['subtotal'] - $t['discount'] - $t['points_discount'] >= $o['free_over']; ?><label class="opt-row"><input type="radio" name="rate" value="<?= $o['id'] ?>"<?= $rate && $o['id'] === $rate['id'] ? ' checked' : '' ?>><span><?= e($o['name']) ?><?php if ($o['estimate']): ?><small><?= e($o['estimate']) ?></small><?php endif ?></span><strong><?= $free ? e(t('checkout.free')) : money((int)$o['amount'], $cur) ?></strong></label><?php endforeach ?></fieldset><?php endif ?>
<input type="hidden" name="expect" value="<?= $t['total'] ?>">
<dl class="sums"><div><dt><?= e(t('cart.subtotal')) ?></dt><dd><?= money($t['subtotal'], $cur) ?></dd></div>
<?php if ($t['discount']): ?><div><dt><?= e(t('cart.discount')) ?> (<?= e($coupon['code']) ?>)</dt><dd><?= money(-$t['discount'], $cur) ?></dd></div><?php endif ?>
<?php if ($t['points_discount']): ?><div><dt><?= e(t('loyalty.discount')) ?></dt><dd><?= money(-$t['points_discount'], $cur) ?></dd></div><?php endif ?>
<?php if ($ship && $rate): ?><div><dt><?= e(t('cart.shipping')) ?></dt><dd><?= $t['shipping'] ? money($t['shipping'], $cur) : e(t('checkout.free')) ?></dd></div><?php endif ?>
<?php if (!$t['inclusive'] && $t['tax']): ?><div><dt><?= e($t['tax_name']) ?></dt><dd><?= money($t['tax'], $cur) ?></dd></div><?php endif ?>
<div class="tot"><dt><?= e(t('cart.total')) ?></dt><dd><?= money($t['total'], $cur) ?></dd></div></dl>
<?php if ($t['inclusive'] && $t['tax']): ?><p class="by"><?= e(t('cart.tax_included', ['amount' => money($t['tax'], $cur), 'name' => $t['tax_name']])) ?></p><?php endif ?>
<?php if ($me && loyalty_on() && ($earn = loyalty_earned(['total' => $t['total'], 'shipping' => $t['shipping'], 'shipping_tax' => $t['shipping_tax'], 'prices_include_tax' => $t['inclusive'], 'currency' => $cur]))): ?><p class="by"><?= e(t('loyalty.will_earn', ['points' => number_format($earn)])) ?></p><?php endif ?>
<?php if ($bad): ?><p class="err"><?= e($bad) ?></p><?php endif ?>
<p class="by"><?= e(t('checkout.charged', ['currency' => $cur])) ?></p>
