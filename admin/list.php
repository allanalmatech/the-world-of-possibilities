<?php
/** List screen for the records declared in app/resources.php. */
require dirname(__DIR__) . '/app/bootstrap.php'; require_admin(); $r = input('r'); $def = resources()[$r] ?? null; if (!$def) not_found(); if (!can_any($def['perm'])) require_admin('none');
$self = admin_url('list', ['r' => $r]);
if (is_post()) {
    try {
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))); $b = input('bulk'); $n = 0;
        if (!$ids) throw new UserError('Tick at least one row first.'); if (!isset($def['bulk'][$b])) throw new UserError('Choose what to do.');
        foreach ($ids as $id) { $d = ($def['load'])($id); if (!$d || $d['status'] === $b) continue; $vals = array_intersect_key($d, array_flip(array_column($def['fields'], 'key'))); $vals['status'] = $b; try { tx(fn() => $def['save'] === 'product_form_save' ? product_form_save($id, $vals, (int)$d['lock_version']) : ($def['save'])($id, $vals)); $n++; } catch (FieldErrors $x) { flash(($d['title'] ?? $d['name'] ?? "#$id") . ': ' . reset($x->errors), 'error'); } }
        flash("$n changed.");
    } catch (UserError $x) { flash($x->getMessage(), 'error'); }
    redirect($self);
}
$w = []; $p = []; foreach ($def['filter'] ?? [] as $k => $opts) if (in_array($v = input($k), $opts, true)) { $w[] = "$k=?"; $p[] = $v; } $s = input('q', '', 80); $base = $def['sql'];
if ($s !== '') { $l = implode(' OR ', array_map(fn($c) => "$c LIKE ?", $def['search'])); $base .= " WHERE ($l)"; $p = [...array_fill(0, count($def['search']), '%' . str_replace(['%', '_'], ['\%', '\_'], $s) . '%'), ...$p]; }
$sql = $base . ' ORDER BY ' . $def['order']; if ($w) $sql = "SELECT * FROM ($base ORDER BY {$def['order']} LIMIT 100000) z WHERE " . implode(' AND ', $w);
$res = paginate($sql, $p, max(1, input_int('page', 1)), 40);
$h = '<form class="filterbar" method="get"><input type="hidden" name="r" value="' . e($r) . '"><label>Search <input type="search" name="q" value="' . e($s) . '"></label>'; foreach ($def['filter'] ?? [] as $k => $opts) { $h .= '<label>' . ucfirst(str_replace('_', ' ', $k)) . ' <select name="' . $k . '"><option value="">All</option>'; foreach ($opts as $x) $h .= "<option value=\"$x\"" . (input($k) === $x ? ' selected' : '') . '>' . ucfirst(str_replace('_', ' ', $x)) . '</option>'; $h .= '</select></label>'; } $h .= '<button class="btn">Filter</button><span>' . $res['total'] . ' in total</span></form>';
$bulk = $def['bulk'] ?? null; if ($bulk) $h .= '<form method="post" id="bulk">' . csrf_field() . '</form>';
$h .= '<div class="scroll"><table><thead><tr>' . ($bulk ? '<th><input type="checkbox" data-all aria-label="Select all rows on this page"></th>' : '') . implode('', array_map(fn($c) => "<th>$c</th>", $def['cols'])) . '</tr></thead><tbody>';
foreach ($res['rows'] as $x) {
    $h .= '<tr>' . ($bulk ? '<td><input type="checkbox" form="bulk" name="ids[]" value="' . $x['id'] . '" aria-label="Select ' . e((string)($x[array_key_first($def["cols"])] ?? $x["id"])) . '"></td>' : ''); $first = true;
    foreach ($def['cols'] as $c => $_) { $v = $x[$c]; $t = match (true) { in_array($c, ['status', 'state', 'remote_state'], true) => badge((string)$v), str_ends_with($c, '_at') || $c === 'published_on' => local_date($v), $c === 'countries' => e(implode(', ', unj($v))), $c === 'stock' => $v === null ? '' : ($x['low'] ? '<span class="badge warn">' . (int)$v . '</span>' : (int)$v), default => e(plain((string)$v, 90)) }; if ($first) { $t = '<a class="strong" href="' . e(admin_url('edit', ['r' => $r, 'id' => $x['id']])) . '">' . ($t ?: 'Open') . '</a>' . (!empty($x['is_sample']) ? ' <span class="badge warn">Example</span>' : ''); $first = false; } $h .= "<td>$t</td>"; }
    $h .= '</tr>';
}
$h .= '</tbody></table></div>' . ($res['rows'] ? '' : '<p>Nothing to show.</p>'); if ($bulk && $res['rows']) { $h .= '<p class="bulk"><label>With ticked rows <select form="bulk" name="bulk">'; foreach ($bulk as $k => $l) $h .= "<option value=\"$k\">$l</option>"; $h .= '</select></label><button class="btn" form="bulk">Apply</button></p>'; }
admin_page($def['label'], $h . pager($res), ['actions' => ($def['actions'] ?? '') . (empty($def['nonew']) ? '<a class="btn main" href="' . admin_url('edit', ['r' => $r]) . '">Add ' . $def['one'] . '</a>' : '')]);
