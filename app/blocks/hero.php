<?php $tag = $first ? 'h1' : 'h2'; ?><section class="hero lay-<?= e($b['layout']) ?> bg-<?= e($b['background']) ?>" id="<?= e($id) ?>"><div class="wrap">
<div class="hero-text"><?php if ($b['eyebrow'] !== ''): ?><p class="eyebrow"><?= e($b['eyebrow']) ?></p><?php endif ?><<?= $tag ?>><?= e($b['heading']) ?></<?= $tag ?>><?php if ($b['text'] !== ''): ?><p class="lead"><?= nl2br(e($b['text'])) ?></p><?php endif ?><p class="btns"><?= button($b['primary_label'], $b['primary_link']) . button($b['second_label'], $b['second_link'], 'btn line') ?></p></div>
<?php if ($b['layout'] !== 'text'): ?><div class="hero-art"><?= $b['image'] ? img($b['image'], '(max-width:900px) 100vw, 640px', '', null, true) : view('hero_art') ?></div><?php endif ?>
</div></section>
