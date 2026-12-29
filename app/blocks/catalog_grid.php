<?php
$o = ['limit' => $b['limit'], 'type' => $b['type'], 'in_stock' => $b['hide_sold_out']]; $skip = false;
switch ($b['source']) { case 'featured': $o['featured'] = 1; break; case 'bestseller': $o['sort'] = 'bestseller'; $o['sold_only'] = 1; break; case 'collection': $o['collection'] = $b['collection']; $skip = !$b['collection']; break; case 'manual': $o['ids'] = $b['products']; unset($o['type']); $skip = !$b['products']; }
if ($b['source'] !== 'bestseller' && $b['sort'] !== 'default') $o['sort'] = $b['sort'];
$list = $skip ? [] : products($o);
if (!$list && $b['empty_text'] === '') return;
echo section_open($b, 's-shelf', $id) . section_head($b, $list ? button($b['button_label'], $b['button_link'], 'more') : '');
echo $list ? product_shelf($list) : '<p class="empty">' . e($b['empty_text']) . '</p>'; ?></div></section>
