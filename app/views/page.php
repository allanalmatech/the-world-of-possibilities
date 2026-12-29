<?php $lead = $c['blocks'][array_key_first($c['blocks'] ?: [0]) ?? 0]['type'] ?? ''; ?>
<?php if (empty($home) && $lead !== 'hero' && ($c['show_title'] ?? true)): ?><div class="page-head"><div class="wrap"><?= view('crumbs', ['crumbs' => $crumbs ?? []]) ?><h1><?= e($c['title']) ?></h1></div></div><?php endif ?>
<?= render_blocks($c['blocks']) ?>
