<?php
$o = ['limit' => $b['limit']]; $skip = false;
if ($b['source'] === 'featured') $o['featured'] = 1; elseif ($b['source'] === 'category') { $o['category'] = $b['category']; $skip = !$b['category']; } elseif ($b['source'] === 'manual') { $o['ids'] = $b['articles']; $skip = !$b['articles']; }
$list = $skip ? [] : articles($o); if (!$list && $b['empty_text'] === '') return;
echo section_open($b, 's-arts', $id) . section_head($b, $list ? button($b['button_label'], $b['button_link'], 'more') : '');
echo $list ? view('article_cards', ['list' => $list]) : '<p class="empty">' . e($b['empty_text']) . '</p>'; ?></div></section>
