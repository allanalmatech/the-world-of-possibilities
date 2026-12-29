<?php
$o = ['limit' => $b['limit']]; $skip = false;
if ($b['source'] === 'featured') $o['featured'] = 1; elseif ($b['source'] === 'playlist') { $o['playlist'] = $b['playlist']; $skip = !$b['playlist']; } elseif ($b['source'] === 'manual') { $o['ids'] = $b['videos']; $skip = !$b['videos']; }
$list = $skip ? [] : videos($o); if (!$list && $b['empty_text'] === '') return; $ch = setting('youtube.channel_url');
echo section_open($b, 's-vids', $id) . section_head($b, $b['subscribe'] && $ch ? '<a class="more" href="' . e($ch) . '" rel="noopener">' . e(t('videos.subscribe')) . '</a>' : '');
echo $list ? view('video_cards', ['list' => $list]) : '<p class="empty">' . e($b['empty_text']) . '</p>'; ?></div></section>
