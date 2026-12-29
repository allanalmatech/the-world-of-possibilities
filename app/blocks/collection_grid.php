<?php
$ids = $b['collections']; $list = rows("SELECT * FROM collections WHERE status='published'" . ($ids ? ' AND id IN (' . marks($ids) . ')' : '') . ' ORDER BY sort, name', $ids);
if ($ids) { $pos = array_flip($ids); usort($list, fn($x, $y) => $pos[$x['id']] <=> $pos[$y['id']]); }
$list = array_slice($list, 0, $b['limit']); if (!$list && $b['empty_text'] === '') return;
echo section_open($b, 's-colls', $id) . section_head($b); ?><?php if ($list): ?><ul class="colls"><?php foreach ($list as $c): ?><li><?= $c['media_id'] ? img((int)$c['media_id'], '(max-width:640px) 100vw, 400px', '', '') : '' ?><div><h3><a class="cover-link" href="<?= e(url('collection', ['slug' => $c['slug']])) ?>"><?= e($c['name']) ?></a></h3><p><?= e(plain($c['description'], 110)) ?></p></div></li><?php endforeach ?></ul><?php else: ?><p class="empty"><?= e($b['empty_text']) ?></p><?php endif ?></div></section>
