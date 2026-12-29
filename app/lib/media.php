<?php
/** Image library. Every upload is re-encoded, renamed and stored in several widths. */

const MEDIA_WIDTHS = [400, 800, 1400, 2000];

function media_store(string $tmp, string $name, string $alt = '', bool $sample = false, string $credit = ''): int {
    $bytes = filesize($tmp);
    if ($bytes > 15 * 1048576) throw new UserError('That image is over 15 MB. Save a smaller copy and upload it again.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $load = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp', 'image/gif' => 'imagecreatefromgif'][$mime] ?? null;
    if (!$load) throw new UserError('Upload a JPG, PNG, WebP or GIF image.');
    $dim = @getimagesize($tmp);
    if (!$dim || $dim[0] < 1 || $dim[0] * $dim[1] > 40e6) throw new UserError('That image is larger than 40 megapixels. Resize it and upload it again.');
    @ini_set('memory_limit', '384M');
    $src = @$load($tmp);
    if (!$src) throw new UserError('That image could not be read. Open it, save it again, and retry.');
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $o = (int)((@exif_read_data($tmp) ?: [])['Orientation'] ?? 1);
        if ($deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0) $src = imagerotate($src, $deg, 0);
    }
    if (!imageistruecolor($src)) imagepalettetotruecolor($src);
    [$w, $h] = [imagesx($src), imagesy($src)];
    $webp = function_exists('imagewebp');
    $id = gmdate('ym') . '/' . bin2hex(random_bytes(9));
    if (!is_dir(ROOT . '/uploads/' . dirname($id))) mkdir(ROOT . '/uploads/' . dirname($id), 0755, true);
    $sizes = [];
    $widths = array_values(array_unique([...array_filter(MEDIA_WIDTHS, fn($x) => $x < $w), min($w, 2000)]));
    foreach ($widths as $nw) {
        $nh = max(1, (int)round($h * $nw / $w));
        $im = imagecreatetruecolor($nw, $nh); imagealphablending($im, false); imagesavealpha($im, true);
        imagecopyresampled($im, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $f = "$id-$nw." . ($webp ? 'webp' : 'png');
        $webp ? imagewebp($im, ROOT . "/uploads/$f", 84) : imagepng($im, ROOT . "/uploads/$f", 7);
        $sizes[$nw] = $f;
    }
    // One JPEG at sharing size, because some social networks ignore WebP.
    $sw = min($w, 1200); $sh = max(1, (int)round($h * $sw / $w));
    $im = imagecreatetruecolor($sw, $sh); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
    imagecopyresampled($im, $src, 0, 0, 0, 0, $sw, $sh, $w, $h); imagejpeg($im, ROOT . "/uploads/$id-share.jpg", 84);
    $sizes['share'] = "$id-share.jpg";
    $nw = max(array_filter(array_keys($sizes), 'is_int'));
    return insert('media', ['file' => $sizes[$nw], 'original_name' => mb_substr($name, 0, 190), 'mime' => $webp ? 'image/webp' : 'image/png', 'width' => $nw, 'height' => max(1, (int)round($h * $nw / $w)), 'bytes' => filesize(ROOT . '/uploads/' . $sizes[$nw]),
        'sizes' => j($sizes), 'alt' => mb_substr($alt, 0, 300), 'credit' => $credit, 'is_sample' => (int)$sample, 'created_at' => now()]);
}
function media_get(?int $id): ?array {
    static $m = [];
    if (!$id) return null;
    return $m[$id] ??= row('SELECT * FROM media WHERE id=?', [$id]);
}
function media_url(?int $id, int $want = 800): string {
    $m = media_get($id); if (!$m) return '';
    $best = $m['file'];
    foreach (unj($m['sizes']) as $w => $f) if (is_int($w) && $w >= $want) { $best = $f; break; }
    return base_path() . '/uploads/' . $best;
}
function media_share_url(?int $id): string { $m = media_get($id); return $m ? abs_url(base_path() . '/uploads/' . (unj($m['sizes'])['share'] ?? $m['file'])) : ''; }
/** Responsive image tag. $alt null uses the library description; '' marks the picture as decorative. */
function img(?int $id, string $sizes = '100vw', string $class = '', ?string $alt = null, bool $eager = false): string {
    $m = media_get($id); if (!$m) return '';
    $set = [];
    foreach (unj($m['sizes']) as $w => $f) if (is_int($w)) $set[] = base_path() . "/uploads/$f {$w}w";
    return '<img src="' . e(media_url($id)) . '" srcset="' . e(implode(', ', $set)) . '" sizes="' . e($sizes) . "\" width=\"{$m['width']}\" height=\"{$m['height']}\" alt=\"" . e($alt ?? $m['alt']) . '"' . ($class ? " class=\"$class\"" : '') . ($eager ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"') . '>';
}
function media_track(string $entity, int $id, array $ids, string $state = 'live'): void {
    q('DELETE FROM media_usage WHERE entity=? AND entity_id=? AND state=?', [$entity, $id, $state]);
    foreach (array_unique(array_filter($ids)) as $m) q('INSERT IGNORE INTO media_usage (media_id, entity, entity_id, state) VALUES (?,?,?,?)', [$m, $entity, $id, $state]);
}
/** @return list<array{label:string,url:string}> */
function media_where_used(int $id): array {
    $out = [];
    foreach (rows('SELECT DISTINCT entity, entity_id FROM media_usage WHERE media_id=?', [$id]) as $u) {
        [$t, $label, $r] = ['document' => ['documents', 'title', ''], 'product' => ['products', 'title', 'products'], 'collection' => ['collections', 'name', 'collections'], 'video' => ['videos', 'title', 'videos']][$u['entity']];
        $name = val("SELECT $label FROM $t WHERE id=?", [$u['entity_id']]);
        $out[] = ['label' => $name . ' (' . $u['entity'] . ')', 'url' => $r ? admin_url('edit', ['r' => $r, 'id' => $u['entity_id']]) : admin_url('document', ['id' => $u['entity_id']])];
    }
    return $out;
}
function media_delete(int $id): void {
    if (media_where_used($id)) throw new UserError('This image is in use. Replace it there first, or archive it to hide it from the library.');
    $m = media_get($id); if (!$m) return;
    // Older revisions may still show it, so the files stay until no revision does.
    foreach (rows('SELECT r.content, d.kind FROM revisions r JOIN documents d ON d.id=r.document_id WHERE r.content LIKE ?', ['%' . $id . '%']) as $r)
        if (in_array($id, doc_media($r['kind'], unj($r['content'])), true)) { update('media', ['archived_at' => now()], 'id=?', [$id]); throw new UserError('An earlier version of a page uses this image, so it was archived instead of deleted.'); }
    q('DELETE FROM media WHERE id=?', [$id]);
    foreach (unj($m['sizes']) as $f) @unlink(ROOT . '/uploads/' . basename(dirname($f)) . '/' . basename($f));
}
