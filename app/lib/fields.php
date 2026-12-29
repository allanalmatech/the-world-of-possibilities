<?php
/** Field definitions drive the admin forms, server validation and defaults. The browser form in admin.js reads the same definitions. */

const ICONS = ['book', 'play', 'bag', 'star', 'spark', 'heart', 'gift', 'truck', 'download', 'mail', 'globe', 'pencil', 'balloon', 'cape', 'lock', 'home'];
const ROUTES = ['home' => 'Home', 'book' => 'Books', 'merch' => 'Merchandise', 'digital' => 'Digital products', 'shop' => 'All products', 'videos' => 'Videos', 'articles' => 'Articles', 'search' => 'Search', 'contact' => 'Contact', 'cart' => 'Cart', 'track' => 'Track an order', 'account/index' => 'My account', 'cookies' => 'Cookie choices'];

function f(string $type, string $key, string $label, array $more = []): array { return ['type' => $type, 'key' => $key, 'label' => $label] + $more; }
function field_empty(array $f) {
    return match ($f['type']) { 'bool' => false, 'int' => $f['min'] ?? 0, 'hidden' => 0, 'rows', 'refs', 'media_list', 'tags' => [], 'media', 'ref', 'money', 'date', 'datetime', 'int_null' => null, 'choice' => array_key_first($f['options']), default => '' };
}
function field_defaults(array $fields): array { $o = []; foreach ($fields as $f) if (isset($f['key'])) $o[$f['key']] = $f['default'] ?? field_empty($f); return $o; }

/** Fill gaps left by older content versions so templates can rely on every key. */
function with_defaults(array $fields, array $v): array {
    foreach ($fields as $f) {
        if (!isset($f['key'])) continue;
        $k = $f['key'];
        if (!array_key_exists($k, $v)) $v[$k] = $f['default'] ?? field_empty($f);
        if ($f['type'] === 'rows') $v[$k] = array_map(fn($r) => with_defaults($f['fields'], (array)$r), (array)$v[$k]);
    }
    return $v;
}

/** @return array{0: array, 1: array<string,string>} cleaned values and errors keyed by path */
function validate_fields(array $fields, $in, string $path = ''): array {
    $in = is_array($in) ? $in : []; $out = []; $err = [];
    foreach ($fields as $f) {
        if (!isset($f['key'])) continue;
        $k = $f['key']; $p = $path . $k; $v = $in[$k] ?? null; $fail = null;
        $s = is_scalar($v) ? trim(str_replace("\r\n", "\n", mb_scrub((string)$v))) : '';
        switch ($f['type']) {
            case 'text': case 'textarea': case 'slug': case 'url': case 'email': case 'secret':
                $max = $f['max'] ?? ($f['type'] === 'textarea' ? 2000 : 190);
                if ($f['type'] === 'text') $s = preg_replace('~\s+~u', ' ', $s);
                if (mb_strlen($s) > $max) $fail = "Use $max characters or fewer.";
                if ($f['type'] === 'slug' && $s !== '') { $s = slugify($s); }
                if ($f['type'] === 'email' && $s !== '' && !valid_email($s)) $fail = 'Enter a full email address, like name@example.com.';
                if ($f['type'] === 'url' && $s !== '' && !(filter_var($s, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $s))) $fail = 'Enter a full web address starting with https://';
                if (isset($f['pattern']) && $s !== '' && !preg_match($f['pattern'], $s)) $fail = $f['pattern_help'] ?? 'Check this value.';
                $out[$k] = $s; break;
            case 'rich': $out[$k] = clean_html(mb_substr((string)(is_string($v) ? $v : ''), 0, 200000)); break;
            case 'hidden': $out[$k] = (int)$s; break;
            case 'bool': $out[$k] = filter_var($v, FILTER_VALIDATE_BOOL); break;
            case 'int': case 'int_null':
                if (($v === null || $s === '') && $f['type'] === 'int_null') { $out[$k] = null; break; }
                $n = filter_var($v ?? $f['default'] ?? 0, FILTER_VALIDATE_INT);
                $lo = $f['min'] ?? 0; $hi = $f['max'] ?? 1000000;
                if ($n === false || $n < $lo || $n > $hi) $fail = "Enter a whole number from $lo to $hi.";
                $out[$k] = (int)$n; break;
            case 'choice': case 'icon':
                $opts = $f['type'] === 'icon' ? ['' => 'None'] + array_combine(ICONS, ICONS) : $f['options'];
                if (!array_key_exists($s, $opts)) { if ($s === '' || $v === null) $s = (string)($f['default'] ?? array_key_first($opts)); else $fail = 'Choose one of the options.'; }
                $out[$k] = $s; break;
            case 'color':
                if (!preg_match('~^#[0-9a-f]{6}$~i', $s)) $fail = 'Use a colour like #2f3fc4.';
                $out[$k] = strtolower($s); break;
            case 'money':
                if ($s === '') { $out[$k] = null; break; }
                $m = to_minor($s); if ($m === null) $fail = 'Enter an amount like 45 or 45.50.';
                $out[$k] = $m; break;
            case 'date': case 'datetime':
                if ($s === '' || preg_match('~^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$~', $s)) { $out[$k] = $s ?: null; break; }   // already stored as UTC
                $d = DateTime::createFromFormat($f['type'] === 'date' ? '!Y-m-d' : '!Y-m-d\TH:i', substr($s, 0, $f['type'] === 'date' ? 10 : 16));
                if (!$d) $fail = 'Enter a valid date.';
                $out[$k] = $s === '' || !$d ? null : ($f['type'] === 'date' ? $d->format('Y-m-d') : to_utc($d->format('Y-m-d H:i'))); break;
            case 'link':
                if ($s !== '' && !link_ok($s)) $fail = 'Choose a page, or enter an address starting with https://, mailto: or tel:';
                $out[$k] = $s; break;
            case 'media': $out[$k] = (int)$s && val('SELECT id FROM media WHERE id=?', [(int)$s]) ? (int)$s : null; break;
            case 'media_list': $ids = array_slice(array_values(array_unique(array_map('intval', (array)$v))), 0, 20); $ok = $ids ? col('SELECT id FROM media WHERE id IN (' . marks($ids) . ')', $ids) : []; $out[$k] = array_values(array_intersect($ids, $ok)); break;
            case 'ref': $out[$k] = (int)$s && isset(ref_titles($f['to'], [(int)$s])[(int)$s]) ? (int)$s : null; break;
            case 'refs': $ids = array_slice(array_values(array_unique(array_map('intval', (array)$v))), 0, 100); $ok = ref_titles($f['to'], $ids); $out[$k] = array_values(array_filter($ids, fn($i) => isset($ok[$i]))); break;
            case 'tags':
                $a = is_array($v) ? $v : explode(',', $s);
                $out[$k] = array_slice(array_values(array_unique(array_filter(array_map(fn($x) => is_scalar($x) ? mb_substr(trim((string)$x), 0, 60) : '', $a), fn($x) => $x !== ''))), 0, $f['max'] ?? 60); break;
            case 'rows':
                $list = array_slice(array_values((array)$v), 0, $f['max'] ?? 30); $out[$k] = [];
                foreach ($list as $i => $r) { [$c, $e2] = validate_fields($f['fields'], $r, "$p.$i."); $out[$k][] = $c; $err += $e2; }
                if (count($list) < ($f['min_rows'] ?? 0)) $fail = 'Add at least ' . $f['min_rows'] . '.';
                break;
        }
        $empty = in_array($out[$k] ?? null, ['', null, []], true);
        if (!$fail && !empty($f['required']) && $empty) $fail = 'Fill this in.';
        if ($fail) $err[$p] = $fail;
    }
    return [$out, $err];
}

/** Stored values in the shape the form shows: decimal amounts and local times. */
function fields_to_form(array $fields, array $v): array {
    foreach ($fields as $f) {
        $k = $f['key'] ?? null; if (!$k || !isset($v[$k])) continue;
        if ($f['type'] === 'money') $v[$k] = from_minor((int)$v[$k]);
        elseif ($f['type'] === 'datetime') $v[$k] = local_date($v[$k], 'Y-m-d\TH:i');
        elseif ($f['type'] === 'rows') $v[$k] = array_map(fn($r) => fields_to_form($f['fields'], $r), $v[$k]);
        elseif ($f['type'] === 'bool') $v[$k] = (bool)$v[$k];
    }
    return $v;
}

/** Titles for picker fields. $to is one of a fixed set, never user input. */
function ref_sources(): array {
    return [
        'product' => ['products', 'title', "status<>'archived'"], 'collection' => ['collections', 'name', "status<>'archived'"], 'video' => ['videos', 'title', "status<>'archived'"],
        'book_cat' => ['categories', 'name', "kind='book'"], 'merch_cat' => ['categories', 'name', "kind='merch'"], 'digital_cat' => ['categories', 'name', "kind='digital'"], 'product_cat' => ['categories', "CONCAT(name, ' (', kind, ')')", "kind IN ('book','merch','digital')"],
        'article_cat' => ['categories', 'name', "kind='article'"], 'video_cat' => ['categories', 'name', "kind='video'"], 'playlist' => ['playlists', 'title', '1=1'],
        'page' => ['documents', 'title', "kind='page' AND status<>'archived'"], 'article' => ['documents', 'title', "kind='article' AND status<>'archived'"], 'block' => ['documents', 'title', "kind='block' AND status<>'archived'"],
    ];
}
function ref_titles(string $to, ?array $ids = null): array {
    [$table, $label, $where] = ref_sources()[$to];
    if ($ids !== null) { $ids = array_values(array_filter(array_map('intval', $ids))); if (!$ids) return []; return pairs("SELECT id, $label FROM $table WHERE $where AND id IN (" . marks($ids) . ')', $ids); }
    return pairs("SELECT id, $label AS l FROM $table WHERE $where ORDER BY l LIMIT 1000");
}

/* Links are stored as "route:books", "page:12", "product:5" or an address, so they survive slug changes. */
function link_ok(string $s): bool {
    if (preg_match('~^route:([a-z/]+)$~', $s, $m)) return isset(ROUTES[$m[1]]);
    if (preg_match('~^(page|product|collection|article|video):\d+$~', $s)) return true;
    if (preg_match('~^#[A-Za-z][\w-]*$~', $s)) return true;
    if (preg_match('~^(mailto:[^\s<>"]+@[^\s<>"]+|tel:\+?[0-9 ()-]+)$~', $s)) return true;
    return (bool)preg_match('~^https?://[^\s<>"\'\\\\]+$~i', $s) && filter_var($s, FILTER_VALIDATE_URL);
}
/** Resolves a stored link; null when the target is not public (the button is then left out). */
function link_href(?string $s): ?string {
    static $memo = [];
    if (!$s || !link_ok($s)) return null;
    if (isset($memo[$s])) return $memo[$s] ?: null;
    if (str_starts_with($s, 'route:')) return $memo[$s] = url(substr($s, 6));
    if (!preg_match('~^(page|product|collection|article|video):(\d+)$~', $s, $m)) return $s;
    [$_, $kind, $id] = $m;
    $r = match ($kind) {
        'page' => (int)$id === (int)setting('site.home_id') ? '__home' : val("SELECT slug FROM documents WHERE id=? AND kind='page' AND status='published'", [$id]),
        'article' => val("SELECT d.slug FROM documents d JOIN articles a ON a.document_id=d.id WHERE d.id=? AND d.status='published' AND a.published_on<=?", [$id, now()]),
        'product' => val("SELECT slug FROM products WHERE id=? AND status='published'", [$id]),
        'collection' => val("SELECT slug FROM collections WHERE id=? AND status='published'", [$id]),
        'video' => val("SELECT youtube_id FROM videos WHERE id=? AND status='published'", [$id]),
    };
    $memo[$s] = !$r ? '' : ($r === '__home' ? url('home') : url($kind, [$kind === 'video' ? 'id' : 'slug' => $r]));
    return $memo[$s] ?: null;
}

/** Rich text allowlist. Everything else is unwrapped or dropped. */
function clean_html(string $html): string {
    if (trim($html) === '') return '';
    static $ok = ['p' => [], 'br' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'strong' => [], 'em' => [], 'u' => [], 'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [], 'a' => ['href'], 'hr' => [], 'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['scope'], 'td' => []];
    static $drop = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'svg', 'math', 'template', 'noscript', 'textarea', 'select', 'title', 'head'];
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div id="x">' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $walk = function (DOMNode $n) use (&$walk, $ok, $drop): string {
        $o = '';
        foreach ($n->childNodes as $c) {
            if ($c instanceof DOMText) { $o .= htmlspecialchars($c->data, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'); continue; }
            if (!$c instanceof DOMElement) continue;
            $tag = strtolower($c->tagName);
            if (in_array($tag, $drop, true)) continue;
            $tag = ['b' => 'strong', 'i' => 'em', 'div' => 'p', 'h1' => 'h2'][$tag] ?? $tag;
            $in = $walk($c);
            if (!isset($ok[$tag])) { $o .= $in; continue; }
            if ($tag === 'br' || $tag === 'hr') { $o .= "<$tag>"; continue; }
            if ($tag === 'p' && (trim(str_replace("\u{a0}", ' ', strip_tags($in))) === '')) continue;
            if ($tag === 'p' && preg_match('~<(p|h[2-4]|ul|ol|blockquote|table)[ >]~', $in)) { $o .= $in; continue; }
            $attr = '';
            if ($tag === 'a') {
                $h = trim($c->getAttribute('href'));
                if (!link_ok($h)) { $o .= $in; continue; }
                $attr = ' href="' . e($h) . '"';
            }
            if ($tag === 'th' && in_array($c->getAttribute('scope'), ['row', 'col'], true)) $attr = ' scope="' . $c->getAttribute('scope') . '"';
            $o .= "<$tag$attr>$in</$tag>";
        }
        return $o;
    };
    $root = $doc->getElementsByTagName('div')->item(0);
    return $root ? trim($walk($root)) : '';
}
/** Stored rich text for display: internal links are resolved, outside links are marked. */
function rich(?string $html): string {
    return preg_replace_callback('~<a href="([^"]*)">~', function ($m) {
        $h = link_href(html_entity_decode($m[1], ENT_QUOTES)) ?? '#';
        return '<a href="' . e($h) . '"' . (preg_match('~^https?://~', $h) ? ' rel="noopener"' : '') . '>';
    }, (string)$html);
}
function plain(?string $html, int $max = 160): string {
    $s = trim(preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string)$html)), ENT_QUOTES, 'UTF-8')));
    return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
}
/** Every media id used in a value, following the field definitions. */
function media_ids_in(array $fields, array $v): array {
    $ids = [];
    foreach ($fields as $f) {
        $x = $v[$f['key'] ?? ''] ?? null;
        if (!$x) continue;
        if ($f['type'] === 'media') $ids[] = (int)$x;
        elseif ($f['type'] === 'media_list') $ids = [...$ids, ...array_map('intval', $x)];
        elseif ($f['type'] === 'rows') foreach ($x as $r) $ids = [...$ids, ...media_ids_in($f['fields'], $r)];
    }
    return $ids;
}
