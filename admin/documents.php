<?php
/** Lists for pages, articles, reusable blocks, menus and shared areas. */
require dirname(__DIR__) . '/app/bootstrap.php'; require_admin('content');
$k = in_array(input('kind'), ['page', 'article', 'block', 'menu'], true) ? input('kind') : 'page'; $def = doc_kinds()[$k]; $self = admin_url('documents', ['kind' => $k]);
if (is_post()) {
    try {
        $id = input_int('id');
        switch (input('do')) {
            case 'new': $t = input('title', '', 190); if ($t === '') throw new UserError('Enter a title first.'); if ($k === 'menu') throw new UserError('Menus are fixed.'); redirect(admin_url('document', ['id' => doc_create($k, ['title' => $t, 'slug' => slugify($t)])]));
            case 'copy': redirect(admin_url('document', ['id' => doc_duplicate($id)]));
            case 'archive': doc_archive($id, true); flash('Archived. You can bring it back from the Archived filter.'); break;
            case 'unarchive': doc_archive($id, false); flash('Restored.'); break;
            case 'home': $d = doc_get($id); if ($d['kind'] !== 'page' || $d['status'] !== 'published') throw new UserError('Publish the page before making it the homepage.'); setting_save('site.home_id', $id); audit('homepage', 'page', $id, $d['title']); flash('"' . $d['title'] . '" is now the homepage.'); break;
        }
    } catch (UserError $x) { flash($x->getMessage(), 'error'); }
    redirect($self);
}
$st = in_array(input('status'), ['draft', 'published', 'archived'], true) ? input('status') : ''; $s = input('q', '', 80);
$w = $k === 'menu' ? "d.kind IN ('menu','region')" : "d.kind='$k'"; $p = []; $w .= $st ? ' AND d.status=?' : " AND d.status<>'archived'"; if ($st) $p[] = $st; if ($s !== '') { $w .= ' AND d.title LIKE ?'; $p[] = "%$s%"; }
$r = paginate("SELECT d.*, a.name editor FROM documents d LEFT JOIN admins a ON a.id=d.updated_by WHERE $w ORDER BY " . ($k === 'article' ? 'd.updated_at DESC' : 'd.title'), $p, max(1, input_int('page', 1)), 40);
$home = (int)setting('site.home_id'); $title = ['page' => 'Pages', 'article' => 'Articles', 'block' => 'Reusable blocks', 'menu' => 'Menus and shared areas'][$k];
$h = $k === 'menu' ? '' : '<form class="filterbar" method="get"><input type="hidden" name="kind" value="' . $k . '"><label>Search <input type="search" name="q" value="' . e($s) . '"></label><label>Status <select name="status"><option value="">All but archived</option>' . implode('', array_map(fn($x) => "<option value=\"$x\"" . ($x === $st ? ' selected' : '') . '>' . ucfirst($x) . '</option>', ['published', 'draft', 'archived'])) . '</select></label><button class="btn">Filter</button></form>';
$h .= '<table><thead><tr><th>Title</th><th>Status</th><th>Changed</th><th></th></tr></thead><tbody>';
foreach ($r['rows'] as $d) {
    $acts = ''; if ($k !== 'menu') { $acts = btn_post('Duplicate', ['do' => 'copy', 'id' => $d['id']], 'link'); if ($k === 'page' && $d['status'] === 'published' && (int)$d['id'] !== $home) $acts .= btn_post('Make homepage', ['do' => 'home', 'id' => $d['id']], 'link', "Show \"{$d['title']}\" as the homepage now?"); $acts .= $d['status'] === 'archived' ? btn_post('Restore', ['do' => 'unarchive', 'id' => $d['id']], 'link') : btn_post('Archive', ['do' => 'archive', 'id' => $d['id']], 'link', "Archive \"{$d['title']}\"? Visitors will no longer see it."); }
    $h .= '<tr><td><a class="strong" href="' . admin_url('document', ['id' => $d['id']]) . '">' . e($d['title']) . '</a>' . ((int)$d['id'] === $home ? ' ' . badge('homepage') : '') . ($d['is_sample'] ? ' <span class="badge warn">Example copy</span>' : '') . '</td><td>' . badge($d['status']) . ($d['has_changes'] && $d['status'] === 'published' ? ' <span class="badge warn">Unpublished changes</span>' : '') . '</td><td>' . local_date($d['updated_at'], 'j M Y, H:i') . ($d['editor'] ? ' by ' . e($d['editor']) : '') . '</td><td class="right">' . $acts . '</td></tr>';
}
$h .= '</tbody></table>' . ($r['rows'] ? '' : '<p>Nothing here yet.</p>') . pager($r);
$new = $k === 'menu' ? '' : '<form method="post" class="ib newdoc">' . csrf_field() . '<input type="hidden" name="do" value="new"><label class="vh" for="nt">Title</label><input id="nt" name="title" placeholder="Title of the new ' . $k . '" required><button class="btn main">Create ' . $k . '</button></form>';
admin_page($title, $h, ['actions' => $new]);
