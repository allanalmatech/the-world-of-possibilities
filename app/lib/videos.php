<?php
/** YouTube library: manual entry by address, and optional sync with the Data API v3. */

function youtube_id(string $s): ?string {
    $s = trim($s);
    if (preg_match('~^[\w-]{11}$~', $s)) return $s;
    if (preg_match('~^https?://(?:www\.|m\.|music\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|shorts/|embed/|live/)|youtu\.be/)([\w-]{11})(?:[?&#/]|$)~', $s, $m)) return $m[1];
    return null;
}
function yt_api(string $path, array $q): array {
    $base = defined('YOUTUBE_API') ? YOUTUBE_API : 'https://www.googleapis.com/youtube/v3';
    $r = http_request('GET', "$base/$path?" . http_build_query($q + ['key' => secret('youtube.api_key')]));
    if ($r['code'] !== 200) throw new RuntimeException('YouTube: ' . plain($r['json']['error']['message'] ?? "error {$r['code']}", 200));
    return $r['json'];
}
function iso_seconds(string $d): int { try { $i = new DateInterval($d); return $i->d * 86400 + $i->h * 3600 + $i->i * 60 + $i->s; } catch (Throwable) { return 0; } }
/** Pictures are copied here, so visitors do not contact Google until they press play. */
function video_cover(string $yt, string $title): ?int {
    foreach (['maxresdefault', 'hqdefault'] as $n) {
        try { $r = http_request('GET', "https://i.ytimg.com/vi/$yt/$n.jpg", [], null, 8); if ($r['code'] !== 200 || strlen($r['body']) < 2000) continue; $f = tempnam(sys_get_temp_dir(), 'yt'); file_put_contents($f, $r['body']); try { return media_store($f, "$yt.jpg", $title, false, 'YouTube thumbnail'); } finally { unlink($f); } }
        catch (Throwable) { return null; }
    }
    return null;
}
/** Adds or refreshes videos by id. Local titles, descriptions, status and picks are kept once an editor has changed them. */
function videos_upsert(array $ids): int {
    $n = 0;
    foreach (array_chunk($ids, 50) as $chunk) {
        $got = [];
        foreach (yt_api('videos', ['part' => 'snippet,contentDetails,status', 'id' => implode(',', $chunk), 'maxResults' => 50])['items'] as $i) {
            $got[$i['id']] = 1; $s = $i['snippet']; $old = row('SELECT * FROM videos WHERE youtube_id=?', [$i['id']]);
            $title = mb_substr($s['title'], 0, 190); $desc = $s['description'] ?? '';
            $d = ['title_remote' => $title, 'description_remote' => $desc, 'duration' => iso_seconds($i['contentDetails']['duration'] ?? ''), 'synced_at' => now(), 'published_on' => gmdate('Y-m-d H:i:s', strtotime($s['publishedAt'])),
                'remote_state' => ($i['status']['privacyStatus'] ?? '') === 'private' ? 'unavailable' : (($i['status']['embeddable'] ?? true) ? 'ok' : 'no_embed')];
            if (!$old) insert('videos', $d + ['youtube_id' => $i['id'], 'title' => $title, 'description' => $desc, 'category_id' => setting('youtube.default_category'), 'cover_id' => video_cover($i['id'], $title), 'status' => setting('youtube.auto_publish') ? 'published' : 'draft', 'created_at' => now()]);
            else { if ($old['title'] === $old['title_remote']) $d['title'] = $title; if ($old['description'] === $old['description_remote']) $d['description'] = $desc; if (!$old['cover_id'] && ($c = video_cover($i['id'], $title))) $d['cover_id'] = $c; update('videos', $d, 'id=?', [$old['id']]); }
            $n++;
        }
        foreach ($chunk as $id) if (!isset($got[$id])) q("UPDATE videos SET remote_state='unavailable', synced_at=? WHERE youtube_id=?", [now(), $id]);
    }
    return $n;
}
function youtube_playlist_ids(string $pl, int $maxPages): array {
    $ids = []; $tok = '';
    for ($i = 0; $i < $maxPages; $i++) { $r = yt_api('playlistItems', ['part' => 'contentDetails', 'playlistId' => $pl, 'maxResults' => 50] + ($tok ? ['pageToken' => $tok] : [])); foreach ($r['items'] as $x) $ids[] = $x['contentDetails']['videoId']; $tok = $r['nextPageToken'] ?? ''; if (!$tok) break; }
    return array_values(array_unique($ids));
}
function youtube_sync(): string {
    if (!secret_hint('youtube.api_key')) return 'Skipped: no API key';
    $n = 0;
    if ($ch = setting('youtube.channel_id')) $n += videos_upsert(youtube_playlist_ids('UU' . substr($ch, 2), 4));
    foreach (setting('youtube.playlists') as $pl) {
        $ids = youtube_playlist_ids($pl, 4); $n += videos_upsert($ids);
        $title = yt_api('playlists', ['part' => 'snippet', 'id' => $pl])['items'][0]['snippet']['title'] ?? $pl;
        q('INSERT INTO playlists (youtube_id,title) VALUES (?,?) ON DUPLICATE KEY UPDATE youtube_id=VALUES(youtube_id)', [$pl, mb_substr($title, 0, 190)]);
        $pid = val('SELECT id FROM playlists WHERE youtube_id=?', [$pl]);
        tx(function () use ($pid, $ids) { q('DELETE FROM playlist_videos WHERE playlist_id=?', [$pid]); foreach ($ids as $i => $y) q('INSERT INTO playlist_videos (playlist_id,video_id,sort) SELECT ?, id, ? FROM videos WHERE youtube_id=?', [$pid, $i, $y]); });
    }
    // Older videos already here are checked too, oldest check first, so removed ones stop showing.
    $stale = col("SELECT youtube_id FROM videos WHERE synced_at IS NULL OR synced_at<? ORDER BY synced_at LIMIT 100", [now(-3600)]);
    if ($stale) $n += videos_upsert($stale);
    return "$n videos checked";
}
