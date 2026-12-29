<?php
/**
 * One draft / preview / publish / revision engine for pages, shared regions, reusable blocks, menus, the theme and articles.
 * A document has a private draft and, once published, points at one immutable revision. Publishing swaps that pointer in a
 * transaction, so a page and all its blocks change together.
 */

function block_registry(): array { static $b; return $b ??= require APP . '/blocks.php'; }
function doc_kinds(): array { static $k; return $k ??= require APP . '/document_kinds.php'; }

const RESERVED_SLUGS = ['admin', 'account', 'app', 'assets', 'install', 'storage', 'uploads', 'brand', 'docs', 'tests', 'books', 'merchandise', 'digital', 'shop', 'videos', 'articles', 'cart', 'checkout', 'search', 'contact', 'track', 'order', 'product', 'article', 'video', 'page', 'collection', 'cookies', 'newsletter', 'index', '404', 'pay', 'webhook', 'cron', 'download', 'return', 'remind'];

/** Validates a whole document. Blocks keep their stable ids; unknown block types are refused. */
function doc_validate(string $kind, array $in): array {
    $def = doc_kinds()[$kind];
    [$out, $err] = validate_fields($def['fields'], $in);
    if (!empty($def['blocks'])) {
        $out['blocks'] = []; $seen = [];
        foreach (array_slice((array)($in['blocks'] ?? []), 0, 60) as $i => $b) {
            $type = $b['type'] ?? '';
            $reg = block_registry()[$type] ?? null;
            if (!$reg || (isset($reg['only']) && !in_array($kind, $reg['only'], true)) || ($kind === 'block' && $type === 'reusable')) { $err["blocks.$i"] = 'This section type is not available here.'; continue; }
            [$s, $e2] = validate_fields($reg['fields'], $b['settings'] ?? [], "blocks.$i.");
            $id = preg_match('~^b[a-z0-9]{8}$~', $b['id'] ?? '') && !isset($seen[$b['id']]) ? $b['id'] : 'b' . bin2hex(random_bytes(4));
            $seen[$id] = 1;
            $out['blocks'][] = ['id' => $id, 'type' => $type, 'v' => 1, 'hidden' => !empty($b['hidden']), 'settings' => $s];
            $err += $e2;
        }
    }
    return [$out, $err];
}
function doc_media(string $kind, array $c): array {
    $ids = media_ids_in(doc_kinds()[$kind]['fields'], $c);
    foreach ($c['blocks'] ?? [] as $b) $ids = [...$ids, ...media_ids_in(block_registry()[$b['type']]['fields'] ?? [], $b['settings'])];
    return $ids;
}
function doc_get(int $id): array { $d = row('SELECT * FROM documents WHERE id=?', [$id]); if (!$d) throw new NotFound('document'); return $d; }
function doc_admin_id(): ?int { return $_SESSION['admin_id'] ?? null; }

function doc_create(string $kind, array $content, array $more = []): int {
    [$c] = doc_validate($kind, $content + field_defaults(doc_kinds()[$kind]['fields']));
    $slug = doc_free_slug($kind, $more['slug'] ?? ($c['slug'] ?? '') ?: slugify($c['title'] ?? $kind));
    if (isset($c['slug'])) $c['slug'] = $slug;
    $id = insert('documents', ['kind' => $kind, 'slug' => $slug, 'title' => $more['title'] ?? $c['title'] ?? $kind, 'draft' => j($c), 'is_sample' => (int)($more['is_sample'] ?? 0), 'parent_id' => $c['parent'] ?? null, 'updated_by' => doc_admin_id(), 'updated_at' => now(), 'created_at' => now()]);
    media_track('document', $id, doc_media($kind, $c), 'draft');
    return $id;
}
function doc_free_slug(string $kind, string $want, int $except = 0): string {
    $s = $want; $n = 2;
    while (($kind === 'page' && in_array($s, RESERVED_SLUGS, true)) || val('SELECT id FROM documents WHERE kind=? AND slug=? AND id<>?', [$kind, $s, $except])) $s = $want . '-' . $n++;
    return $s;
}
/** Saves the draft only. $version is the draft version the editor opened; a mismatch means someone else saved first. */
function doc_save(int $id, array $in, int $version): array {
    return tx(function () use ($id, $in, $version) {
        $d = row('SELECT * FROM documents WHERE id=? FOR UPDATE', [$id]); if (!$d) throw new NotFound('document');
        if ((int)$d['draft_version'] !== $version) {
            $who = val('SELECT name FROM admins WHERE id=?', [$d['updated_by']]) ?: 'Someone';
            return ['conflict' => "$who saved a newer version at " . local_date($d['updated_at'], 'H:i, j M') . '. Your changes were not saved over it. Copy anything you need, then reload to see theirs.'];
        }
        [$c, $err] = doc_validate($d['kind'], $in);
        if (($c['parent'] ?? null) && doc_is_ancestor($id, (int)$c['parent'])) $err['parent'] = 'A page cannot sit under itself.';
        if (isset($c['slug'])) {
            if ($c['slug'] === '') $c['slug'] = slugify($c['title']);
            if ($d['kind'] === 'page' && in_array($c['slug'], RESERVED_SLUGS, true)) $err['slug'] = 'The site already uses this address. Choose another.';
            elseif (val('SELECT id FROM documents WHERE kind=? AND slug=? AND id<>?', [$d['kind'], $c['slug'], $id])) $err['slug'] = 'Another ' . $d['kind'] . ' uses this address.';
        }
        if ($err) return ['errors' => $err];
        $upd = ['draft' => j($c), 'draft_version' => $version + 1, 'has_changes' => 1, 'updated_by' => doc_admin_id(), 'updated_at' => now()];
        if (!$d['published_revision_id']) { $upd['title'] = $c['title'] ?? $d['title']; if (isset($c['slug'])) $upd['slug'] = $c['slug']; }
        update('documents', $upd, 'id=?', [$id]);
        media_track('document', $id, doc_media($d['kind'], $c), 'draft');
        return ['ok' => true, 'version' => $version + 1, 'content' => $c];
    });
}
function doc_is_ancestor(int $id, int $of): bool { for ($i = 0; $of && $i < 20; $i++) { if ($of === $id) return true; $of = (int)val('SELECT parent_id FROM documents WHERE id=?', [$of]); } return false; }

function doc_publish(int $id, string $note = ''): void {
    tx(function () use ($id, $note) {
        $d = row('SELECT * FROM documents WHERE id=? FOR UPDATE', [$id]); if (!$d) throw new NotFound('document');
        [$c, $err] = doc_validate($d['kind'], unj($d['draft']));
        if ($err) throw new UserError('This draft has fields to fix before it can be published. Open it and save to see them.');
        $rev = insert('revisions', ['document_id' => $id, 'content' => j($c), 'note' => $note, 'admin_id' => doc_admin_id(), 'created_at' => now()]);
        $slug = $c['slug'] ?? $d['slug'];
        if ($d['published_revision_id'] && $slug !== $d['slug'] && in_array($d['kind'], ['page', 'article'], true)) {
            $from = $d['kind'] === 'page' ? $d['slug'] : 'article/' . $d['slug'];
            q('INSERT INTO redirects (from_path,to_url,code,created_at) VALUES (?,?,301,?) ON DUPLICATE KEY UPDATE to_url=VALUES(to_url)', [$from, "{$d['kind']}:$id", now()]);
            q('DELETE FROM redirects WHERE from_path=?', [$d['kind'] === 'page' ? $slug : "article/$slug"]);
        }
        update('documents', ['status' => 'published', 'published_revision_id' => $rev, 'has_changes' => 0, 'slug' => $slug, 'title' => $c['title'] ?? $d['title'], 'parent_id' => $c['parent'] ?? null, 'published_at' => $d['published_at'] ?? now()], 'id=?', [$id]);
        if ($d['kind'] === 'article') article_project($id, $c);
        media_track('document', $id, doc_media($d['kind'], $c));
        audit('publish', $d['kind'], $id, $c['title'] ?? $d['title']);
    });
}
/** Published articles are copied into a typed table so listings and search can filter them. */
function article_project(int $id, array $c): void {
    q('REPLACE INTO articles (document_id, category_id, excerpt, search_text, cover_id, author, featured, published_on) VALUES (?,?,?,?,?,?,?,?)',
        [$id, $c['category'], $c['excerpt'] ?: plain($c['body'], 200), $c['title'] . ' ' . plain($c['body'], 100000), $c['cover'], $c['author'], (int)$c['featured'], $c['published_on'] ?? now()]);
    q("DELETE FROM product_links WHERE entity='article' AND entity_id=?", [$id]);
    foreach ($c['products'] as $i => $p) insert('product_links', ['entity' => 'article', 'entity_id' => $id, 'product_id' => $p, 'sort' => $i]);
}
function doc_restore(int $id, int $rev): void {
    $r = row('SELECT * FROM revisions WHERE id=? AND document_id=?', [$rev, $id]); if (!$r) throw new NotFound('revision');
    $d = doc_get($id);
    [$c] = doc_validate($d['kind'], unj($r['content']));   // re-checked against today's block definitions
    if (isset($c['slug'])) $c['slug'] = doc_free_slug($d['kind'], $c['slug'], $id);
    q('UPDATE documents SET draft=?, draft_version=draft_version+1, has_changes=1, updated_by=?, updated_at=? WHERE id=?', [j($c), doc_admin_id(), now(), $id]);
    media_track('document', $id, doc_media($d['kind'], $c), 'draft');
    audit('restore_draft', $d['kind'], $id, "from revision $rev");
}
function doc_discard(int $id): void { $d = doc_get($id); if ($d['published_revision_id']) { doc_restore($id, (int)$d['published_revision_id']); update('documents', ['has_changes' => 0], 'id=?', [$id]); } }
function doc_duplicate(int $id): int {
    $d = doc_get($id); $c = unj($d['draft']); $c['title'] = 'Copy of ' . ($c['title'] ?? $d['title']); unset($c['slug']);
    foreach ($c['blocks'] ?? [] as $i => $_) $c['blocks'][$i]['id'] = '';
    if (isset($c['featured'])) $c['featured'] = false;
    return doc_create($d['kind'], $c + ['slug' => slugify($c['title'])]);
}
function doc_archive(int $id, bool $archive): void {
    $d = doc_get($id);
    if ($archive && $id === (int)setting('site.home_id')) throw new UserError('This is the homepage. Make another page the homepage first.');
    if (in_array($d['kind'], ['menu', 'region', 'theme'], true)) throw new UserError('Shared parts of the site cannot be archived.');
    if ($archive && $d['kind'] === 'block' && ($n = val("SELECT GROUP_CONCAT(title SEPARATOR ', ') FROM documents WHERE id<>? AND status<>'archived' AND draft REGEXP ?", [$id, '"block": ?' . $id . '[,}]'])))
        throw new UserError("This block is used on: $n. Remove it there first.");
    update('documents', ['status' => $archive ? 'archived' : ($d['published_revision_id'] ? 'published' : 'draft')], 'id=?', [$id]);
    audit($archive ? 'archive' : 'unarchive', $d['kind'], $id, $d['title']);
}

/* Reading. Preview mode is only ever switched on by admin/preview.php after a permission check, for one document. */
function preview_mode(?int $id = null): int { static $p = 0; if ($id !== null) $p = $id; return $p; }
function doc_content(array $d): ?array {
    $json = preview_mode() === (int)$d['id'] ? $d['draft'] : ($d['status'] === 'published' && $d['published_revision_id'] ? val('SELECT content FROM revisions WHERE id=?', [$d['published_revision_id']]) : null);
    if (!$json) return null;
    $c = with_defaults(doc_kinds()[$d['kind']]['fields'], unj($json));
    foreach ($c['blocks'] ?? [] as $i => $b) if (isset(block_registry()[$b['type']])) $c['blocks'][$i]['settings'] = with_defaults(block_registry()[$b['type']]['fields'], $b['settings']); else unset($c['blocks'][$i]);
    return $c;
}
function doc_by_slug(string $kind, string $slug): ?array {
    static $m = [];
    if (array_key_exists("$kind/$slug", $m)) return $m["$kind/$slug"];
    $d = row('SELECT * FROM documents WHERE kind=? AND slug=?', [$kind, $slug]);
    return $m["$kind/$slug"] = $d ? doc_content($d) : null;
}
function theme(): array { static $t; return $t ??= doc_by_slug('theme', 'theme') ?? field_defaults(doc_kinds()['theme']['fields']); }
