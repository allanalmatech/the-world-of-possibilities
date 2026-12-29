<?php
/** Etsy sign-in (OAuth 2 with PKCE). Etsy sends the owner back here. */
require dirname(__DIR__) . '/app/bootstrap.php'; require_admin('settings'); $back = admin_url('connect', ['p' => 'etsy']); $c = new Etsy;
if (input('go') === '1') {
    if (!conn_has('etsy', ['key'], ['secret'])) { flash('Add your Etsy key and secret in Settings first.', 'error'); redirect($back); }
    $ver = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '='); $state = bin2hex(random_bytes(16)); $_SESSION['etsy'] = [$state, $ver, time()];
    redirect(api_url('https://www.etsy.com/oauth/connect') . '?' . http_build_query(['response_type' => 'code', 'client_id' => conn('etsy', 'key'), 'redirect_uri' => $c->redirectUri(), 'scope' => Etsy::SCOPES, 'state' => $state, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $ver, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256'], '', '&', PHP_QUERY_RFC3986));
}
[$state, $ver, $at] = $_SESSION['etsy'] ?? ['', '', 0]; unset($_SESSION['etsy']);
try {
    if ($state === '' || time() - $at > 900 || !hash_equals($state, input('state'))) throw new UserError('That Etsy sign-in was not started here, or it took too long. Try again.');
    if (input('code') === '') throw new UserError('Etsy did not give access. Nothing was changed.');
    [$tok, $ttl] = $c->signIn(['grant_type' => 'authorization_code', 'redirect_uri' => $c->redirectUri(), 'code' => input('code', '', 1000), 'code_verifier' => $ver]);
    secret_save('token.etsy', j(['token' => $tok, 'until' => time() + $ttl])); $s = $c->findShop((int)explode('.', $tok)[0]); $s = $s['results'][0] ?? $s; if (empty($s['shop_id'])) throw new UserError('This Etsy account has no shop.');
    setting_save('system.etsy_shop', (int)$s['shop_id']); audit('connect', 'connection', 'etsy', (string)$s['shop_name']); flash('Signed in to ' . $s['shop_name'] . '.');
} catch (UserError | ProviderRefused $x) { flash($x->getMessage(), 'error'); } catch (RuntimeException $x) { flash(clean_message($x->getMessage()), 'error'); }
redirect($back);
