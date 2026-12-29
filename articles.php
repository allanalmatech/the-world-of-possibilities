<?php
require __DIR__ . '/app/bootstrap.php';
$cats = rows("SELECT * FROM categories WHERE kind='article' AND id IN (SELECT category_id FROM articles) ORDER BY sort, name"); $cat = null; foreach ($cats as $c) if ($c['slug'] === input('category')) $cat = $c;
render_page('listing', ['title' => $cat['name'] ?? t('articles.title'), 'intro' => $cat['description'] ?? t('articles.intro'), 'canonical' => url('articles', $cat ? ['category' => $cat['slug']] : []), 'cats' => $cats, 'cat' => $cat, 'route' => 'articles', 'res' => articles(['category' => $cat['id'] ?? null, 'page' => max(1, input_int('page', 1))]), 'cards' => 'article_cards', 'empty' => t('articles.empty')]);
