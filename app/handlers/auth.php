<?php

const AVATARS = ['red', 'blue', 'green', 'purple', 'gold', 'teal', 'pink', 'slate'];

/**
 * Carrega ou cria o usuario a partir do perfil do Facebook.
 * Usado pelo retorno do OAuth e pela verificacao de status do SDK.
 *
 * @return array{user:array,created:bool}
 */
function facebook_user_from_profile(array $info): array
{
    $email = Auth::validateEmail($info['email']);
    Auth::throttleCheck($email);
    $user = Db::one('SELECT * FROM users WHERE email = ?', [$email]);
    if ($user) {
        if ($user['status'] !== 'active') {
            throw new RuntimeException('Conta bloqueada. Fale com o administrador.');
        }
        return ['user' => $user, 'created' => false];
    }

    $version = (string) (Db::val('SELECT v FROM settings WHERE k = ?', ['privacy_version']) ?: '1.0');
    $name = trim((string) ($info['name'] ?? ''));
    if ($name === '') {
        $name = (string) strstr($email, '@', true);
    }
    $id = Db::insert('users', [
        'name' => mb_substr($name, 0, 120),
        'email' => $email,
        'password_hash' => Auth::hash(bin2hex(random_bytes(24))),
        'role' => 'user',
        'status' => 'active',
        'privacy_accepted_at' => date('Y-m-d H:i:s'),
        'privacy_version' => $version,
    ]);
    Db::insert('profiles', ['user_id' => $id, 'name' => 'Principal', 'avatar' => 'red']);
    Db::insert('privacy_acceptances', [
        'user_id' => $id,
        'policy_version' => $version,
        'accepted_at' => date('Y-m-d H:i:s'),
        'ip' => Http::clientIp(),
        'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        'source' => 'facebook',
    ]);
    return ['user' => Db::one('SELECT * FROM users WHERE id = ?', [$id]), 'created' => true];
}

function handle_auth(string $action, string $method): void
{
    $body = $method === 'POST' ? Http::body() : [];
    $path = substr($action, strpos($action, '/') + 1);

    if ($action === 'auth/status') {
        $user = Auth::user();
        $profiles = $user ? Db::all('SELECT id, name, avatar, is_kids, max_age, autoplay, preferred_quality FROM profiles WHERE user_id = ? ORDER BY id', [$user['id']]) : [];
        $access = Plans::current($user ? (int) $user['id'] : 0);
        Http::ok([
            'authenticated' => (bool) $user,
            'user' => $user,
            'profiles' => $profiles,
            'profile' => Auth::profile(),
            'csrf' => Http::csrfToken(),
            'dev' => (bool) Config::get('app.dev'),
            'max_profiles' => (int) Config::get('app.max_profiles', 5),
            'site_name' => Db::val('SELECT v FROM settings WHERE k = ?', ['site_name']) ?: 'RECFLIX',
            'turnstile_site_key' => Db::val('SELECT v FROM settings WHERE k = ?', ['turnstile_site_key']) ?: '0x4AAAAAAGrN45WED5EHQxEK',
            'turnstile_required' => Turnstile::requiredForCurrentHost(),
            'google_client_id' => GoogleAuth::enabled() ? GoogleAuth::clientId() : '',
            'google_login' => GoogleAuth::enabled(),
            'facebook_login' => FacebookAuth::enabled(),
            'facebook_app_id' => FacebookAuth::appId(),
            'plan' => $access['plan'] ? Plans::publicRow($access['plan']) : null,
            'is_paid' => $access['is_paid'],
            'show_ads' => $access['show_ads'],
            'pending_plan' => $access['pending']['plan_name'] ?? null,
        ]);
        return;
    }

    // ---------- Login / cadastro com Facebook (redirecionamento) ----------
    if ($action === 'auth/facebook/start') {
        $base = FacebookAuth::siteBase();
        if (!FacebookAuth::enabled()) {
            header('Location: ' . $base . '/?fb_error=' . rawurlencode('Login com Facebook nao configurado. Avise o administrador.'), true, 302);
            exit;
        }
        $mode = (string) ($_GET['mode'] ?? 'login') === 'register' ? 'register' : 'login';
        $state = bin2hex(random_bytes(16));
        $_SESSION['fb_state'] = $state;
        $_SESSION['fb_mode'] = $mode;
        $_SESSION['fb_time'] = time();
        header('Location: ' . FacebookAuth::loginUrl($state), true, 302);
        exit;
    }

    if ($action === 'auth/facebook/callback') {
        $base = FacebookAuth::siteBase();
        $back = static function (string $message) use ($base): void {
            header('Location: ' . $base . '/?fb_error=' . rawurlencode($message), true, 302);
            exit;
        };
        $code = (string) ($_GET['code'] ?? '');
        $state = (string) ($_GET['state'] ?? '');
        $expected = (string) ($_SESSION['fb_state'] ?? '');
        $issuedAt = (int) ($_SESSION['fb_time'] ?? 0);
        unset($_SESSION['fb_state'], $_SESSION['fb_mode'], $_SESSION['fb_time']);

        if (!FacebookAuth::enabled()) {
            $back('Login com Facebook nao configurado. Avise o administrador.');
        }
        if (!empty($_GET['error']) || !empty($_GET['error_description'])) {
            $back('O login com o Facebook foi cancelado.');
        }
        if ($code === '' || $expected === '' || $state === '' || !hash_equals($expected, $state)) {
            $back('Sessao do login com Facebook expirada. Tente novamente.');
        }
        if ($issuedAt > 0 && time() - $issuedAt > 900) {
            $back('Sessao do login com Facebook expirada. Tente novamente.');
        }

        try {
            $token = FacebookAuth::exchangeCode($code);
            $info = FacebookAuth::fetchProfile($token);
            $email = Auth::validateEmail($info['email']);
            Auth::throttleCheck($email);
        } catch (Throwable $e) {
            $back($e->getMessage());
        }

        try {
            $result = facebook_user_from_profile($info);
        } catch (Throwable $e) {
            $back($e->getMessage());
        }
        Auth::recordAttempt($result['user']['email'], true);
        Auth::login($result['user']);
        header('Location: ' . $base . ($result['created'] ? '/?fb_created=1' : '/?fb=1'), true, 302);
        exit;
    }

    // Login pelo token do SDK do Facebook (FB.getLoginStatus).
    if ($action === 'auth/facebook/token') {
        if (!FacebookAuth::enabled()) {
            Http::fail('Login com Facebook nao configurado. Avise o administrador.', 400, 'facebook');
        }
        $token = trim((string) Http::input($body, 'access_token', ''));
        if ($token === '' || strlen($token) > 500) {
            Http::fail('Token do Facebook ausente.', 422, 'validation');
        }
        try {
            $info = FacebookAuth::fetchProfile($token);
            $result = facebook_user_from_profile($info);
        } catch (Throwable $e) {
            Http::fail($e->getMessage(), 400, 'facebook');
        }
        Auth::recordAttempt($result['user']['email'], true);
        Auth::login($result['user']);
        Http::ok([
            'created' => $result['created'],
            'csrf' => Http::csrfToken(),
            'role' => $result['user']['role'],
        ]);
        return;
    }

    if ($action === 'auth/login') {
        $turnstileToken = (string) Http::input($body, 'turnstile_token', '');
        if ($turnstileToken === '') {
            $turnstileToken = (string) Http::input($body, 'cf-turnstile-response', '');
        }
        try {
            Turnstile::verify($turnstileToken, Http::clientIp());
        } catch (Throwable $e) {
            Http::fail($e->getMessage(), 403, 'turnstile');
        }
        $email = Auth::validateEmail((string) Http::input($body, 'email', ''));
        $password = (string) Http::input($body, 'password', '');
        Auth::throttleCheck($email);
        $user = Db::one('SELECT * FROM users WHERE email = ?', [$email]);
        $ok = $user && password_verify($password, $user['password_hash']);
        Auth::recordAttempt($email, (bool) $ok);
        if (!$ok) {
            Http::fail('E-mail ou senha invalidos.', 401, 'credentials');
        }
        if ($user['status'] !== 'active') {
            Http::fail('Conta bloqueada. Fale com o administrador.', 403, 'blocked');
        }
        Auth::login($user);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Db::update('users', ['password_hash' => Auth::hash($password)], 'id = ?', [$user['id']]);
        }
        Http::ok(['csrf' => Http::csrfToken(), 'role' => $user['role']]);
        return;
    }

    if ($action === 'auth/register') {
        $turnstileToken = (string) Http::input($body, 'turnstile_token', '');
        if ($turnstileToken === '') {
            $turnstileToken = (string) Http::input($body, 'cf-turnstile-response', '');
        }
        try {
            Turnstile::verify($turnstileToken, Http::clientIp());
        } catch (Throwable $e) {
            Http::fail($e->getMessage(), 403, 'turnstile');
        }
        $name = trim((string) Http::input($body, 'name', ''));
        $email = Auth::validateEmail((string) Http::input($body, 'email', ''));
        $password = Auth::validatePassword((string) Http::input($body, 'password', ''));
        $privacyAccepted = !empty($body['privacy_accepted']);
        $privacyVersion = trim((string) Http::input($body, 'privacy_version', ''));
        if (mb_strlen($name) < 2) {
            Http::fail('Informe seu nome.', 422, 'validation');
        }
        if (!$privacyAccepted) {
            Http::fail('E necessario aceitar a Politica de Privacidade para criar a conta.', 422, 'privacy');
        }
        if (Db::val('SELECT id FROM users WHERE email = ?', [$email])) {
            Http::fail('Este e-mail ja esta cadastrado.', 409, 'exists');
        }
        $currentVersion = (string) (Db::val('SELECT v FROM settings WHERE k = ?', ['privacy_version']) ?: '1.0');
        if ($privacyVersion === '') {
            $privacyVersion = $currentVersion;
        }
        $id = Db::insert('users', [
            'name' => mb_substr($name, 0, 120),
            'email' => $email,
            'password_hash' => Auth::hash($password),
            'role' => 'user',
            'status' => 'active',
            'privacy_accepted_at' => date('Y-m-d H:i:s'),
            'privacy_version' => $privacyVersion,
        ]);
        Db::insert('profiles', ['user_id' => $id, 'name' => 'Principal', 'avatar' => 'red']);
        Db::insert('privacy_acceptances', [
            'user_id' => $id,
            'policy_version' => $privacyVersion,
            'accepted_at' => date('Y-m-d H:i:s'),
            'ip' => Http::clientIp(),
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'source' => 'register',
        ]);
        $user = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
        Auth::login($user);
        Mailer::sendWelcome($email, $name, $password);
        Http::ok(['csrf' => Http::csrfToken(), 'privacy_version' => $privacyVersion]);
        return;
    }

    // ---------- Login / cadastro com Google (OAuth redirect + PKCE) ----------
    if ($action === 'auth/google/start') {
        $base = GoogleAuth::redirectUri();
        if (!GoogleAuth::enabled()) {
            header('Location: ' . rtrim(str_replace('\\', '/', dirname($base)), '/') . '/?g_error=' . rawurlencode('Login com Google nao configurado. Avise o administrador.'), true, 302);
            exit;
        }
        $state = bin2hex(random_bytes(16));
        $verifier = bin2hex(random_bytes(32));
        $_SESSION['google_state'] = $state;
        $_SESSION['google_verifier'] = $verifier;
        $_SESSION['google_time'] = time();
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $redirectUri = GoogleAuth::redirectUri();
        $siteBase = rtrim(str_replace('\\', '/', dirname($redirectUri)), '/');
        $params = [
            'client_id' => GoogleAuth::clientId(),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ];
        header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params), true, 302);
        exit;
    }

    if ($action === 'auth/google/callback') {
        $base = rtrim(str_replace('\\', '/', dirname(GoogleAuth::redirectUri())), '/');
        $back = static function (string $message) use ($base): void {
            header('Location: ' . $base . '/?g_error=' . rawurlencode($message), true, 302);
            exit;
        };
        $code = (string) ($_GET['code'] ?? '');
        $state = (string) ($_GET['state'] ?? '');
        $expected = (string) ($_SESSION['google_state'] ?? '');
        $verifier = (string) ($_SESSION['google_verifier'] ?? '');
        $issuedAt = (int) ($_SESSION['google_time'] ?? 0);
        unset($_SESSION['google_state'], $_SESSION['google_verifier'], $_SESSION['google_time']);

        if (!GoogleAuth::enabled()) {
            $back('Login com Google nao configurado. Avise o administrador.');
        }
        if (!empty($_GET['error']) || !empty($_GET['error_description'])) {
            $back('O login com o Google foi cancelado.');
        }
        if ($code === '' || $expected === '' || $state === '' || !hash_equals($expected, $state)) {
            $back('Sessao do login com o Google expirada. Tente novamente.');
        }
        if ($issuedAt > 0 && time() - $issuedAt > 900) {
            $back('Sessao do login com o Google expirada. Tente novamente.');
        }
        try {
            $idToken = GoogleAuth::exchangeCode($code, $verifier);
            $info = GoogleAuth::verifyCredential($idToken);
            $email = Auth::validateEmail($info['email']);
            Auth::throttleCheck($email);
        } catch (Throwable $e) {
            $back($e->getMessage());
        }
        $user = Db::one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($user) {
            if ($user['status'] !== 'active') {
                $back('Conta bloqueada. Fale com o administrador.');
            }
            Auth::recordAttempt($email, true);
            Auth::login($user);
            header('Location: ' . $base . '/?g=1', true, 302);
            exit;
        }
        $version = (string) (Db::val('SELECT v FROM settings WHERE k = ?', ['privacy_version']) ?: '1.0');
        $name = trim($info['name']);
        if ($name === '') {
            $name = (string) strstr($email, '@', true);
        }
        $id = Db::insert('users', [
            'name' => mb_substr($name, 0, 120),
            'email' => $email,
            'password_hash' => Auth::hash(bin2hex(random_bytes(24))),
            'role' => 'user',
            'status' => 'active',
            'privacy_accepted_at' => date('Y-m-d H:i:s'),
            'privacy_version' => $version,
        ]);
        Db::insert('profiles', ['user_id' => $id, 'name' => 'Principal', 'avatar' => 'red']);
        Db::insert('privacy_acceptances', [
            'user_id' => $id,
            'policy_version' => $version,
            'accepted_at' => date('Y-m-d H:i:s'),
            'ip' => Http::clientIp(),
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'source' => 'google',
        ]);
        $user = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
        Auth::recordAttempt($email, true);
        Auth::login($user);
        header('Location: ' . $base . '/?g_created=1', true, 302);
        exit;
    }

    // ---------- Login / cadastro com Google (GIS) ----------
    if ($action === 'auth/google') {
        $credential = (string) Http::input($body, 'credential', '');
        try {
            $info = GoogleAuth::verifyCredential($credential);
        } catch (Throwable $e) {
            Http::fail($e->getMessage(), 401, 'google');
        }
        $email = Auth::validateEmail($info['email']);
        Auth::throttleCheck($email);
        $user = Db::one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($user) {
            if ($user['status'] !== 'active') {
                Http::fail('Conta bloqueada. Fale com o administrador.', 403, 'blocked');
            }
            Auth::recordAttempt($email, true);
            Auth::login($user);
            Http::ok(['csrf' => Http::csrfToken(), 'role' => $user['role'], 'created' => false]);
            return;
        }
        $version = (string) (Db::val('SELECT v FROM settings WHERE k = ?', ['privacy_version']) ?: '1.0');
        $name = trim($info['name']);
        if ($name === '') {
            $name = (string) strstr($email, '@', true);
        }
        $id = Db::insert('users', [
            'name' => mb_substr($name, 0, 120),
            'email' => $email,
            'password_hash' => Auth::hash(bin2hex(random_bytes(24))),
            'role' => 'user',
            'status' => 'active',
            'privacy_accepted_at' => date('Y-m-d H:i:s'),
            'privacy_version' => $version,
        ]);
        Db::insert('profiles', ['user_id' => $id, 'name' => 'Principal', 'avatar' => 'red']);
        Db::insert('privacy_acceptances', [
            'user_id' => $id,
            'policy_version' => $version,
            'accepted_at' => date('Y-m-d H:i:s'),
            'ip' => Http::clientIp(),
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'source' => 'google',
        ]);
        $user = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
        Auth::recordAttempt($email, true);
        Auth::login($user);
        Http::ok(['csrf' => Http::csrfToken(), 'role' => 'user', 'created' => true]);
        return;
    }

    if ($action === 'auth/logout') {
        Auth::logout();
        Http::ok();
        return;
    }

    if ($action === 'auth/forgot') {
        $email = Auth::validateEmail((string) Http::input($body, 'email', ''));
        $user = Db::one('SELECT id, name FROM users WHERE email = ?', [$email]);
        $devLink = null;
        $generic = 'Se o e-mail existir, enviaremos as instrucoes de redefinicao.';
        if ($user) {
            $token = bin2hex(random_bytes(32));
            Db::q('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$user['id']]);
            Db::insert('password_resets', [
                'user_id' => $user['id'],
                'token_hash' => hash('sha256', $token),
                'expires_at' => date('Y-m-d H:i:s', time() + 3600),
            ]);
            $link = rtrim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''), '/') . '/?reset=' . $token;
            @file_put_contents(
                RECFLIX_STORAGE . '/logs/mail.log',
                date('c') . " reset para {$email}: {$link}\n",
                FILE_APPEND
            );
            if (Config::get('app.dev')) {
                $devLink = $link;
            }
        }
        Http::ok(['message' => $generic, 'reset_link' => $devLink]);
        return;
    }

    if ($action === 'auth/reset') {
        $token = (string) Http::input($body, 'token', '');
        $password = Auth::validatePassword((string) Http::input($body, 'password', ''));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            Http::fail('Token invalido.', 422, 'token');
        }
        $row = Db::one(
            'SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
            [hash('sha256', $token)]
        );
        if (!$row) {
            Http::fail('Token expirado ou invalido. Solicite um novo.', 422, 'token');
        }
        Db::update('users', ['password_hash' => Auth::hash($password)], 'id = ?', [$row['user_id']]);
        Db::update('password_resets', ['used_at' => date('Y-m-d H:i:s')], 'id = ?', [$row['id']]);
        Http::ok(['message' => 'Senha redefinida. Faca login.']);
        return;
    }

    if ($action === 'auth/change-password') {
        $user = Auth::requireUser();
        $current = (string) Http::input($body, 'current_password', '');
        $new = Auth::validatePassword((string) Http::input($body, 'new_password', ''));
        $hash = Db::val('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
        if (!$hash || !password_verify($current, $hash)) {
            Http::fail('A senha atual esta incorreta.', 422, 'credentials');
        }
        Db::update('users', ['password_hash' => Auth::hash($new)], 'id = ?', [$user['id']]);
        Http::ok(['message' => 'Senha alterada com sucesso.']);
        return;
    }

    // ---------- Exclusao de conta (usuario autenticado) ----------
    if ($action === 'auth/delete-account') {
        $user = Auth::requireUser();
        $body2 = Http::body();
        $password = (string) Http::input($body2, 'password', '');
        $reason = trim((string) Http::input($body2, 'reason', ''));
        $hash = Db::val('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
        if (!$hash || !password_verify($password, $hash)) {
            Http::fail('Senha incorreta.', 422, 'credentials');
        }
        // Registrar solicitacao.
        $reqId = Db::insert('account_deletion_requests', [
            'user_id' => $user['id'],
            'email' => $user['email'],
            'status' => 'processing',
            'reason' => $reason !== '' ? mb_substr($reason, 0, 2000) : null,
            'request_source' => 'account',
        ]);
        // Revogar resets e encerrar sessao atual apos processamento.
        Db::q('DELETE FROM password_resets WHERE user_id = ?', [$user['id']]);
        // Anonimizar registros financeiros retidos.
        Db::q('UPDATE payments SET user_id = NULL WHERE user_id = ?', [$user['id']]);
        Db::q('UPDATE subscriptions SET user_id = NULL, status = "canceled" WHERE user_id = ? AND status IN ("active","pending")', [$user['id']]);
        Db::q('UPDATE google_play_purchases SET user_id = NULL WHERE user_id = ?', [$user['id']]);
        Db::q('UPDATE privacy_acceptances SET user_id = NULL WHERE user_id = ?', [$user['id']]);
        // Excluir dados pessoais.
        Db::q('DELETE FROM profiles WHERE user_id = ?', [$user['id']]);
        Db::q('DELETE FROM users WHERE id = ?', [$user['id']]);
        Db::update('account_deletion_requests', [
            'status' => 'completed',
            'completed_at' => date('Y-m-d H:i:s'),
            'retention_notes' => 'Registros financeiros anonimizados e retidos por obrigacao legal.',
        ], 'id = ?', [$reqId]);
        try {
            Db::insert('audit_log', [
                'user_id' => null,
                'admin_id' => null,
                'action' => 'account_deleted',
                'entity' => 'user',
                'entity_id' => $user['id'],
                'details' => json_encode(['request_id' => $reqId, 'source' => 'account'], JSON_UNESCAPED_UNICODE),
            ]);
        } catch (Throwable $e) { /* ignore */ }
        Auth::logout();
        Http::ok(['message' => 'Conta excluida com sucesso.']);
        return;
    }

    // ---------- Solicitacao externa de exclusao ----------
    if ($action === 'auth/request-deletion') {
        $email = Auth::validateEmail((string) Http::input($body, 'email', ''));
        $user = Db::one('SELECT id, email FROM users WHERE email = ?', [$email]);
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $reqId = Db::insert('account_deletion_requests', [
            'user_id' => $user ? $user['id'] : null,
            'email' => $email,
            'status' => 'received',
            'request_source' => 'external',
            'token_hash' => $tokenHash,
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
        ]);
        $link = rtrim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''), '/') . '/excluir-conta?token=' . $token;
        @file_put_contents(RECFLIX_STORAGE . '/logs/mail.log', date('c') . " exclusao para {$email}: {$link}\n", FILE_APPEND);
        $devLink = Config::get('app.dev') ? $link : null;
        Http::ok(['message' => 'Se o e-mail existir, enviaremos as instrucoes de exclusao.', 'request_id' => $reqId, 'link' => $devLink]);
        return;
    }

    if ($action === 'auth/confirm-deletion') {
        $token = (string) Http::input($body, 'token', '');
        $password = (string) Http::input($body, 'password', '');
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            Http::fail('Token invalido.', 422, 'token');
        }
        $row = Db::one(
            'SELECT * FROM account_deletion_requests WHERE token_hash = ? AND expires_at > NOW() AND status IN ("received","processing") ORDER BY id DESC LIMIT 1',
            [hash('sha256', $token)]
        );
        if (!$row) {
            Http::fail('Solicitacao expirada ou invalida.', 422, 'token');
        }
        $userId = $row['user_id'] ? (int) $row['user_id'] : null;
        $user = $userId ? Db::one('SELECT * FROM users WHERE id = ?', [$userId]) : null;
        if ($user) {
            $hash = Db::val('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
            if (!$hash || !password_verify($password, $hash)) {
                Http::fail('Senha incorreta.', 422, 'credentials');
            }
        }
        Db::update('account_deletion_requests', ['status' => 'processing'], 'id = ?', [$row['id']]);
        if ($user) {
            Db::q('DELETE FROM password_resets WHERE user_id = ?', [$user['id']]);
            Db::q('UPDATE payments SET user_id = NULL WHERE user_id = ?', [$user['id']]);
            Db::q('UPDATE subscriptions SET user_id = NULL, status = "canceled" WHERE user_id = ? AND status IN ("active","pending")', [$user['id']]);
            Db::q('UPDATE google_play_purchases SET user_id = NULL WHERE user_id = ?', [$user['id']]);
            Db::q('UPDATE privacy_acceptances SET user_id = NULL WHERE user_id = ?', [$user['id']]);
            Db::q('DELETE FROM profiles WHERE user_id = ?', [$user['id']]);
            Db::q('DELETE FROM users WHERE id = ?', [$user['id']]);
        }
        Db::update('account_deletion_requests', [
            'status' => 'completed',
            'completed_at' => date('Y-m-d H:i:s'),
            'retention_notes' => 'Registros financeiros anonimizados e retidos por obrigacao legal.',
        ], 'id = ?', [$row['id']]);
        try {
            Db::insert('audit_log', [
                'user_id' => null,
                'admin_id' => null,
                'action' => 'account_deleted',
                'entity' => 'user',
                'entity_id' => $userId,
                'details' => json_encode(['request_id' => $row['id'], 'source' => 'external'], JSON_UNESCAPED_UNICODE),
            ]);
        } catch (Throwable $e) { /* ignore */ }
        Http::ok(['message' => 'Conta excluida com sucesso.']);
        return;
    }

    // ---------- Google Play Billing: validacao no servidor ----------
    if ($action === 'billing/validate') {
        $user = Auth::requireUser();
        $purchaseToken = (string) Http::input($body, 'purchase_token', '');
        $productId = (string) Http::input($body, 'product_id', '');
        try {
            $res = GooglePlay::syncPurchase((int) $user['id'], $purchaseToken, $productId !== '' ? $productId : null);
            Http::ok($res);
        } catch (Throwable $e) {
            Http::fail($e->getMessage(), 400, 'billing');
        }
        return;
    }

    // ---------- Perfis ----------
    $user = Auth::requireUser();

    if ($action === 'profiles/list') {
        Http::ok(Db::all('SELECT * FROM profiles WHERE user_id = ? ORDER BY id', [$user['id']]));
        return;
    }

    if ($action === 'profiles/create') {
        $max = (int) Config::get('app.max_profiles', 5);
        $count = (int) Db::val('SELECT COUNT(*) FROM profiles WHERE user_id = ?', [$user['id']]);
        if ($count >= $max) {
            Http::fail("Limite de $max perfis por conta.", 422, 'limit');
        }
        $name = trim((string) Http::input($body, 'name', ''));
        if (mb_strlen($name) < 1) {
            Http::fail('Informe o nome do perfil.', 422, 'validation');
        }
        $avatar = (string) Http::input($body, 'avatar', 'red');
        if (!in_array($avatar, AVATARS, true)) {
            $avatar = 'red';
        }
        $isKids = !empty($body['is_kids']) ? 1 : 0;
        $id = Db::insert('profiles', [
            'user_id' => $user['id'],
            'name' => mb_substr($name, 0, 60),
            'avatar' => $avatar,
            'is_kids' => $isKids,
            'max_age' => $isKids ? (string) Http::input($body, 'max_age', '10') : null,
        ]);
        Http::ok(Db::one('SELECT * FROM profiles WHERE id = ?', [$id]));
        return;
    }

    if ($action === 'profiles/update') {
        $id = (int) Http::input($body, 'id', 0);
        $profile = Db::one('SELECT * FROM profiles WHERE id = ? AND user_id = ?', [$id, $user['id']]);
        if (!$profile) {
            Http::fail('Perfil nao encontrado.', 404, 'not_found');
        }
        $name = trim((string) Http::input($body, 'name', $profile['name']));
        if ($name === '') {
            Http::fail('Informe o nome do perfil.', 422, 'validation');
        }
        $avatar = (string) Http::input($body, 'avatar', $profile['avatar']);
        if (!in_array($avatar, AVATARS, true)) {
            $avatar = $profile['avatar'];
        }
        $data = [
            'name' => mb_substr($name, 0, 60),
            'avatar' => $avatar,
            'is_kids' => !empty($body['is_kids']) ? 1 : 0,
            'autoplay' => !isset($body['autoplay']) || !empty($body['autoplay']) ? 1 : 0,
            'preferred_quality' => in_array(($body['preferred_quality'] ?? ''), ['auto', '1080', '720', '480'], true) ? $body['preferred_quality'] : 'auto',
        ];
        $data['max_age'] = $data['is_kids'] ? (string) Http::input($body, 'max_age', '10') : null;
        Db::update('profiles', $data, 'id = ?', [$id]);
        Http::ok(Db::one('SELECT * FROM profiles WHERE id = ?', [$id]));
        return;
    }

    if ($action === 'profiles/delete') {
        $id = (int) Http::input($body, 'id', 0);
        $count = (int) Db::val('SELECT COUNT(*) FROM profiles WHERE user_id = ?', [$user['id']]);
        if ($count <= 1) {
            Http::fail('E necessario manter pelo menos um perfil.', 422, 'limit');
        }
        Db::q('DELETE FROM profiles WHERE id = ? AND user_id = ?', [$id, $user['id']]);
        if (($_SESSION['pid'] ?? null) == $id) {
            unset($_SESSION['pid']);
        }
        Http::ok();
        return;
    }

    if ($action === 'profiles/select') {
        $id = (int) Http::input($body, 'id', 0);
        $profile = Db::one('SELECT * FROM profiles WHERE id = ? AND user_id = ?', [$id, $user['id']]);
        if (!$profile) {
            Http::fail('Perfil nao encontrado.', 404, 'not_found');
        }
        $_SESSION['pid'] = (int) $profile['id'];
        Http::ok($profile);
        return;
    }

    Http::fail('Acao de autenticacao desconhecida.', 404, 'not_found');
}
