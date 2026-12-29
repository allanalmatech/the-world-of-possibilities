<?php
/** Saves, publishes and restores documents. JSON in, JSON out. */
require dirname(__DIR__) . '/app/bootstrap.php'; require_admin('content'); if (!is_post()) json_out(['error' => 'POST only'], 405);
$in = json_decode(file_get_contents('php://input'), true) ?: []; $id = (int)($in['id'] ?? 0); $do = $in['do'] ?? '';
try {
    if ($do === 'restore') { doc_restore($id, (int)$in['revision']); json_out(['ok' => true, 'reload' => true]); }
    $r = doc_save($id, (array)($in['content'] ?? []), (int)($in['version'] ?? 0));
    if (isset($r['conflict'])) json_out(['error' => $r['conflict']], 409); if (isset($r['errors'])) json_out(['errors' => $r['errors'], 'error' => 'Nothing was saved. Fix the highlighted fields first.'], 422);
    if ($do === 'publish') { doc_publish($id); $d = doc_get($id); json_out(['ok' => true, 'version' => $r['version'], 'state' => 'published', 'message' => 'Published. Visitors see this now.']); }
    json_out(['ok' => true, 'version' => $r['version'], 'state' => doc_get($id)['status'], 'message' => 'Draft saved. Only staff can see it until you publish.']);
} catch (UserError $x) { json_out(['error' => $x->getMessage()], 422); }
