<?php
/** Uploads a private download file for one version of a product. */
require dirname(__DIR__) . '/app/bootstrap.php'; require_admin('catalog'); $v = row("SELECT * FROM variants WHERE id=? AND fulfilment='digital'", [input_int('variant')]); if (!is_post() || !$v) { flash('That upload was too large or incomplete. This hosting account accepts files up to ' . ini_get('upload_max_filesize') . '.', 'error'); redirect(admin_url('list', ['r' => 'products'])); }
$back = admin_url('edit', ['r' => 'products', 'id' => $v['product_id']]) . '#files';
try {
    $f = $_FILES['file'] ?? null; if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new UserError('The file did not arrive. This hosting account accepts files up to ' . ini_get('upload_max_filesize') . '.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)); $ok = ['pdf' => ['application/pdf'], 'epub' => ['application/epub+zip', 'application/zip'], 'zip' => ['application/zip'], 'mp3' => ['audio/mpeg'], 'm4b' => ['audio/mp4', 'video/mp4', 'audio/x-m4a', 'audio/x-m4b']];
    if (!isset($ok[$ext]) || !in_array($mime, $ok[$ext], true)) throw new UserError('Upload a PDF, EPUB, ZIP, MP3 or M4B file.');
    $n = bin2hex(random_bytes(20)) . '.bin'; $d = storage_path('digital'); if (!is_dir($d)) mkdir($d, 0700, true); if (!move_uploaded_file($f['tmp_name'], "$d/$n")) throw new UserError('The file could not be stored. Check the storage folder permissions.');
    tx(function () use ($v, $n, $f, $mime, $d) { update('digital_files', ['current' => 0], 'variant_id=?', [$v['id']]); insert('digital_files', ['variant_id' => $v['id'], 'storage_name' => $n, 'original_name' => mb_substr(basename($f['name']), 0, 190), 'mime' => $mime, 'bytes' => filesize("$d/$n"), 'created_at' => now()]); audit('file', 'variant', $v['id'], $v['sku']); }); flash('File saved.');
} catch (UserError $x) { flash($x->getMessage(), 'error'); }
redirect($back);
