<?php
/** Saves records, settings and wording from the admin form. JSON in, JSON out. */
require dirname(__DIR__) . '/app/bootstrap.php'; require_admin(); if (!is_post()) json_out(['error' => 'POST only'], 405);
$in = json_decode(file_get_contents('php://input'), true) ?: []; $r = (string)($in['r'] ?? ''); $data = (array)($in['content'] ?? []);
$deny = fn() => json_out(['error' => 'Your role does not allow this.'], 403);
try {
    if ($r === 'settings') {
        if (!can('settings')) $deny(); $g = (string)($in['id'] ?? ''); $def = settings_schema()[$g] ?? null; if (!$def) json_out(['error' => 'Unknown settings'], 404);
        [$v, $err] = validate_fields($def['fields'], $data);
        if ($g === 'payments' && $v['mode'] === 'live') { if ($v['stripe_live_key'] !== '' && !preg_match('~^(sk|rk)_live_~', $v['stripe_live_key'])) $err['stripe_live_key'] = 'A live key starts with sk_live_ or rk_live_.'; }
        if ($g === 'payments' && $v['stripe_test_key'] !== '' && !preg_match('~^(sk|rk)_test_~', $v['stripe_test_key'])) $err['stripe_test_key'] = 'A test key starts with sk_test_ or rk_test_.';
        if ($g === 'store' && !$v['cur_' . strtolower($v['default_currency'])]) $err['default_currency'] = 'Turn this currency on first.';
        if ($g === 'payments') foreach (['telr', 'paytabs', 'checkout'] as $k) if (array_diff($v["{$k}_currencies"], array_keys(CURRENCIES))) $err["{$k}_currencies"] = 'Use AED, USD or GBP.';
        if ($g === 'channels' && $v['woo_url'] !== '' && !str_starts_with($v['woo_url'], 'https://')) $err['woo_url'] = 'The address must start with https://.';
        if ($g === 'marketing' && !in_array($v['key'], ['', 'REMOVE'], true) && !preg_match('~-[a-z]{2}\d{1,3}$~', $v['key'])) $err['key'] = 'A Mailchimp key ends with a data centre, such as -us21.';
        if ($err) json_out(['errors' => $err, 'error' => 'Nothing was saved. Fix the highlighted fields first.'], 422); $changed = [];
        tx(function () use ($def, $g, $v, &$changed) { foreach ($def['fields'] as $f) { $k = "$g.{$f['key']}"; if ($f['type'] === 'secret') { if ($v[$f['key']] !== '') { secret_save($k, $v[$f['key']] === 'REMOVE' ? '' : $v[$f['key']]); $changed[] = $f['label']; } } elseif (setting($k) !== $v[$f['key']]) { setting_save($k, $v[$f['key']]); $changed[] = $f['label']; } } if ($g === 'channels') foreach (['shopify', 'amazon'] as $k) if ($v["{$k}_secret"] !== '' || ($v["{$k}_refresh"] ?? '') !== '') secret_save("token.$k", ''); if ($changed) audit('settings', $g, '', implode(', ', $changed)); });
        json_out(['ok' => true, 'message' => 'Saved.', 'reload' => (bool)array_filter($def['fields'], fn($f) => $f['type'] === 'secret' && $v[$f['key']] !== '')]);
    }
    if ($r === 'wording') {
        if (!can('wording')) $deny(); $g = array_values(string_defaults())[(int)($in['id'] ?? 0)] ?? []; foreach ($g as $k => $def) { $key = str_replace('.', '__', $k); if (!isset($data[$key]) || !is_string($data[$key])) continue; $v = mb_substr(trim($data[$key]), 0, 500); if ($v === '' || $v === $def) q('DELETE FROM ui_strings WHERE k=?', [$k]); else q('INSERT INTO ui_strings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [$k, $v]); }
        audit('wording', 'wording', $in['id'] ?? 0); json_out(['ok' => true, 'message' => 'Saved. The site uses this wording now.']);
    }
    $def = resources()[$r] ?? null; if (!$def) json_out(['error' => 'Unknown record'], 404); if (!can_any($def['perm'])) $deny();
    $id = isset($def['key']) ? (string)($in['id'] ?? '') : ((int)($in['id'] ?? 0) ?: null); if (!$id && !empty($def['nonew'])) json_out(['error' => 'Not allowed'], 403);
    if ($id && !($def['load'])($id)) json_out(['error' => 'This record no longer exists.'], 404);
    [$v, $err] = validate_fields($def['fields'], $data); if ($err) json_out(['errors' => $err, 'error' => 'Nothing was saved. Fix the highlighted fields first.'], 422);
    $new = tx(fn() => $def['save'] === 'product_form_save' ? product_form_save($id, $v, (int)($in['version'] ?? 0)) : ($def['save'])($id, $v)); if (in_array($r, ['coupons', 'taxes', 'zones'], true)) audit('save', $r, $new);
    json_out(['ok' => true, 'id' => $new, 'message' => 'Saved.', 'goto' => admin_url('edit', ['r' => $r, 'id' => $new, 'saved' => 1])]);
} catch (FieldErrors $x) { json_out(['errors' => $x->errors, 'error' => 'Nothing was saved. ' . $x->getMessage()], 422); }
catch (UserError $x) { json_out(['error' => $x->getMessage()], 422); }
