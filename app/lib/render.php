<?php
/** Templates receive prepared data only. Public pages share app/views/layout.php. */
function view(string $name, array $vars = []): string {
    extract($vars, EXTR_SKIP); ob_start();
    try { require APP . "/views/$name.php"; } catch (Throwable $x) { ob_end_clean(); throw $x; }
    return ob_get_clean();
}
function staff_browsing(): bool { return isset($_COOKIE['wop_staff']) && check_ref('staff', (string)$_COOKIE['wop_staff']); }
function render_page(string $name, array $v = []): void {
    header('Content-Type: text/html; charset=utf-8');
    if (!preview_mode()) header('Cache-Control: private, no-cache');
    if (setting('site.coming_soon') && !preview_mode() && !staff_browsing() && empty($v['always'])) { http_response_code(503); header('Retry-After: 86400'); $name = 'soon'; $v = ['title' => t('soon.title'), 'noindex' => true, 'bare' => true]; }
    if (!empty($v['noindex']) || preview_mode() || setting('discovery.noindex_all')) header('X-Robots-Tag: noindex');
    $content = view($name, $v);
    echo view('layout', $v + ['content' => $content, 'title' => '', 'description' => '', 'image' => '', 'canonical' => '', 'noindex' => false, 'jsonld' => [], 'bare' => false, 'home' => false]);
}
function render_blocks(array $blocks, int $depth = 0): string {
    $o = '';
    foreach ($blocks as $n => $b) {
        if ($b['hidden']) continue;
        if ($b['type'] === 'reusable') {
            $d = $b['settings']['block'] ? row("SELECT * FROM documents WHERE id=? AND kind='block' AND status<>'archived'", [$b['settings']['block']]) : null; $c = $d ? doc_content($d) : null;
            if ($c && $depth < 1) $o .= render_blocks($c['blocks'], $depth + 1);
            continue;
        }
        $o .= view('../blocks/' . $b['type'], ['b' => $b['settings'], 'id' => $b['id'], 'first' => $n === array_key_first($blocks) && $depth === 0]);
    }
    return $o;
}
function region(string $slug): string { $c = doc_by_slug('region', $slug); return $c ? render_blocks($c['blocks']) : ''; }
/** Menu entries whose target is not public are left out. */
function menu(string $slug): array {
    $f = function (array $items) use (&$f) { $o = []; foreach ($items as $i) { $h = link_href($i['link']); $kids = $f($i['items'] ?? []); if ($h || $kids) $o[] = ['label' => $i['label'], 'href' => $h, 'new' => $i['new_tab'], 'items' => $kids]; } return $o; };
    return $f(doc_by_slug('menu', $slug)['items'] ?? []);
}
function button(string $label, string $link, string $class = 'btn'): string { $h = link_href($link); return $label !== '' && $h ? '<a class="' . $class . '" href="' . e($h) . '">' . e($label) . '</a>' : ''; }
function section_open(array $b, string $class, string $id): string { return '<section class="sec ' . $class . ' bg-' . e($b['background'] ?? 'white') . '" id="' . e(($b['anchor'] ?? '') ?: $id) . '"><div class="wrap">'; }
function section_head(array $b, string $extra = ''): string {
    if (($b['heading'] ?? '') === '' && ($b['intro'] ?? '') === '' && $extra === '') return '';
    return '<div class="sec-head"><div>' . (($b['heading'] ?? '') !== '' ? '<h2>' . e($b['heading']) . '</h2>' : '') . (($b['intro'] ?? '') !== '' ? '<p>' . nl2br(e($b['intro'])) . '</p>' : '') . '</div>' . $extra . '</div>';
}
function icon(string $n): string {
    static $p = ['book' => 'M12 6C10 4.5 7 4 3 4v14c4 0 7 .5 9 2 2-1.500 5-2 9-2V4c-4 0-7 .5-9 2zm0 0v14', 'play' => 'M7 4.500v15L20 12z', 'bag' => 'M5 8h14l1 13H4zM8.500 8V6.500a3.500 3.500 0 0 1 7 0V8', 'star' => 'M12 3l2.700 5.800 6.300.7-4.700 4.200 1.400 6.300L12 16.800 6.300 20l1.400-6.300L3 9.500l6.300-.7z', 'spark' => 'M12 2c.6 6 4 9.400 10 10-6 .6-9.400 4-10 10-.6-6-4-9.400-10-10 6-.6 9.400-4 10-10z', 'heart' => 'M12 20.500S3 15 3 8.800A4.800 4.800 0 0 1 12 6.500a4.800 4.800 0 0 1 9 2.300C21 15 12 20.500 12 20.500z', 'gift' => 'M4 11h16v10H4zM3 7h18v4H3zM12 7v14M12 7S10.500 3 8 3a2 2 0 0 0 0 4zm0 0s1.500-4 4-4a2 2 0 0 1 0 4z', 'truck' => 'M2 6h12v11H2zM14 10h4.500L22 13.500V17h-8zM6.500 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm11 0a2 2 0 1 0 0-4 2 2 0 0 0 0 4z', 'download' => 'M12 3v12m-5-5l5 5 5-5M4 20h16', 'mail' => 'M3 5h18v14H3zM3 6l9 7 9-7', 'globe' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18', 'pencil' => 'M4 20l1-5L16 4l4 4L9 19zM13.500 6.500l4 4', 'balloon' => 'M12 16c4-1.500 6-4.500 6-7.500A6 6 0 0 0 6 8.500c0 3 2 6 6 7.500zM10 19h4v2.500h-4zM10.500 16l-.5 3m3.500-3l.5 3', 'cape' => 'M9 3h6l-1 3 5 14c-4-1.500-10-1.500-14 0L10 6z', 'lock' => 'M5 10h14v11H5zM8 10V7a4 4 0 0 1 8 0v3', 'home' => 'M3 11l9-8 9 8v10h-6v-6H9v6H3z',
        'search' => 'M10.500 18a7.500 7.500 0 1 0 0-15 7.500 7.500 0 0 0 0 15zM16 16l5 5', 'user' => 'M12 12a4.500 4.500 0 1 0 0-9 4.500 4.500 0 0 0 0 9zM3.500 21c.5-5 4-7 8.500-7s8 2 8.500 7', 'menu' => 'M3 6h18M3 12h18M3 18h18', 'x' => 'M5 5l14 14M19 5L5 19'];
    return isset($p[$n]) ? '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $p[$n] . '"/></svg>' : '';
}
function field_html(string $name, string $label, string $type = 'text', string $value = '', ?string $err = null, array $a = []): string {
    static $used = []; $id = 'f-' . preg_replace('~\W~', '-', $name); $used[$id] = ($used[$id] ?? 0) + 1; if ($used[$id] > 1) $id .= '-' . $used[$id]; $help = $a['help'] ?? ''; $opt = $a['optional'] ?? false; unset($a['help'], $a['optional']);
    $desc = trim(($help ? "$id-h " : '') . ($err ? "$id-e" : '')); $at = '';
    foreach ($a as $k => $v) if ($v !== false && $k !== 'options') $at .= " $k" . ($v === true ? '' : '="' . e($v) . '"');
    $at .= ($desc ? " aria-describedby=\"$desc\"" : '') . ($err ? ' aria-invalid="true"' : '') . ($opt ? '' : ' required');
    $o = "<div class=\"field\"><label for=\"$id\">" . e($label) . ($opt ? ' <span class="opt">(' . e(t('checkout.optional')) . ')</span>' : '') . '</label>';
    if ($type === 'textarea') $o .= "<textarea id=\"$id\" name=\"$name\"$at>" . e($value) . '</textarea>';
    elseif ($type === 'select') { $o .= "<select id=\"$id\" name=\"$name\"$at>"; foreach ($a['options'] as $k => $l) $o .= '<option value="' . e($k) . '"' . ((string)$k === $value ? ' selected' : '') . '>' . e($l) . '</option>'; $o .= '</select>'; }
    else $o .= "<input id=\"$id\" name=\"$name\" type=\"$type\"" . ($type === 'password' ? '' : ' value="' . e($value) . '"') . "$at>";
    return $o . ($help ? "<p class=\"help\" id=\"$id-h\">" . e($help) . '</p>' : '') . ($err ? "<p class=\"err\" id=\"$id-e\">" . e($err) . '</p>' : '') . '</div>';
}
function pager(array $p): string {
    if ($p['pages'] < 2) return '';
    $l = function (int $n) { $q = $_GET; $q['page'] = $n; unset($q['slug']); return '?' . http_build_query($q); };
    return '<nav class="pager" aria-label="' . e(t('pagination.page', ['n' => $p['page'], 'total' => $p['pages']])) . '">' . ($p['page'] > 1 ? '<a rel="prev" href="' . e($l($p['page'] - 1)) . '">' . e(t('pagination.prev')) . '</a>' : '<span></span>') . '<span>' . e(t('pagination.page', ['n' => $p['page'], 'total' => $p['pages']])) . '</span>' . ($p['page'] < $p['pages'] ? '<a rel="next" href="' . e($l($p['page'] + 1)) . '">' . e(t('pagination.next')) . '</a>' : '<span></span>') . '</nav>';
}
function price_html(array $p): string {
    if ($p['price'] === null) return '';
    $c = currency(); $s = money((int)$p['price'], $c);
    return '<span class="price">' . ($p['price_max'] > $p['price'] ? e(t('shop.from', ['price' => $s])) : ($p['was'] ? '<s>' . money((int)$p['was'], $c) . '</s> ' : '') . $s) . '</span>';
}
function product_shelf(array $list, string $h = 'h3'): string { return view('shelf', ['list' => $list, 'h' => $h]); }
function theme_css(): string {
    $t = theme(); $fam = ['caprasimo' => "'Caprasimo'", 'young-serif' => "'Young Serif'", 'bricolage' => "'Bricolage Grotesque'", 'lora' => "'Lora'", 'figtree' => "'Figtree'", 'nunito-sans' => "'Nunito Sans'", 'atkinson' => "'Atkinson Hyperlegible'"];
    $files = ['caprasimo' => [['caprasimo', '400']], 'young-serif' => [['young-serif', '400']], 'bricolage' => [['bricolage', '200 800']], 'lora' => [['lora-400', '400'], ['lora-700', '700']], 'figtree' => [['figtree', '300 900']], 'nunito-sans' => [['nunito-sans', '200 1000']], 'atkinson' => [['atkinson-400', '400'], ['atkinson-700', '700']]];
    $css = '';
    foreach (array_unique([$t['font_head'], $t['font_body']]) as $f) foreach ($files[$f] as [$n, $w]) $css .= "@font-face{font-family:{$fam[$f]};src:url(" . asset("fonts/$n.woff2") . ") format('woff2');font-weight:$w;font-display:swap}";
    $on = fn($c) => on_color($c, $t['c_ink']);
    $v = ['primary' => $t['c_primary'], 'on-primary' => $on($t['c_primary']), 'accent' => $t['c_accent'], 'on-accent' => $on($t['c_accent']), 'warm' => $t['c_warm'], 'on-warm' => $on($t['c_warm']), 'tint' => $t['c_tint'], 'on-tint' => $on($t['c_tint']), 'ink' => readable($t['c_ink']), 'link' => readable($t['c_primary']),
        'head' => $fam[$t['font_head']] . ',Georgia,serif', 'body' => $fam[$t['font_body']] . ',system-ui,sans-serif', 'head-w' => in_array($t['font_head'], ['caprasimo', 'young-serif'], true) ? '400' : '700', 'sec' => ['snug' => '3rem', 'normal' => '4.75rem', 'roomy' => '6.5rem'][$t['space']], 'r' => ['square' => '0px', 'soft' => '8px', 'round' => '20px'][$t['corners']], 'w' => ['narrow' => '1040px', 'normal' => '1200px', 'wide' => '1400px'][$t['width']]];
    return $css . ':root{' . implode('', array_map(fn($k, $x) => "--$k:$x;", array_keys($v), $v)) . '}';
}
function luminance(string $hex): float { $l = 0; foreach ([.2126, .7152, .0722] as $i => $w) { $c = hexdec(substr($hex, 1 + $i * 2, 2)) / 255; $l += $w * ($c <= .03928 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4); } return $l; }
function contrast(string $a, string $b): float { [$x, $y] = [luminance($a), luminance($b)]; return (max($x, $y) + .05) / (min($x, $y) + .05); }
function on_color(string $bg, string $ink): string { $best = '#ffffff'; foreach (['#ffffff', $ink, '#000000'] as $c) { if (contrast($bg, $c) >= 4.5) return $c; if (contrast($bg, $c) > contrast($bg, $best)) $best = $c; } return $best; }
/** Darkens a colour until it reads clearly on white. */
function readable(string $hex): string { for ($i = 0; $i < 20 && contrast($hex, '#ffffff') < 4.6; $i++) { $o = '#'; for ($k = 0; $k < 3; $k++) $o .= sprintf('%02x', (int)(hexdec(substr($hex, 1 + $k * 2, 2)) * .9)); $hex = $o; } return $hex; }
function article_vars(array $d, array $c): array {
    $u = url('article', ['slug' => $d['slug']]); $cat = $c['category'] ? row('SELECT * FROM categories WHERE id=?', [$c['category']]) : null; $on = $d['published_on'] ?? $c['published_on'] ?? now();
    return ['title' => $c['seo_title'] ?: $c['title'], 'description' => $c['seo_description'] ?: ($c['excerpt'] ?: plain($c['body'])), 'image' => media_share_url($c['share_image'] ?: $c['cover']), 'noindex' => $c['noindex'], 'canonical' => $u, 'c' => $c, 'cat' => $cat, 'on' => $on, 'share' => abs_url($u),
        'prods' => $c['products'] ? products(['ids' => $c['products']]) : [], 'vids' => $c['videos'] ? videos(['ids' => $c['videos']]) : [], 'more' => articles(['category' => $c['category'], 'not' => $d['id'], 'limit' => 3]),
        'jsonld' => [['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $c['title'], 'datePublished' => str_replace(' ', 'T', $on) . 'Z', 'image' => array_filter([media_share_url($c['cover'])]), 'author' => ['@type' => 'Person', 'name' => $c['author'] ?: theme()['site_name']]]]];
}
