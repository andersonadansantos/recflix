<?php

class Auth
{
    public static function user(): ?array
    {
        if (empty($_SESSION['uid'])) {
            return null;
        }
        $u = Db::one('SELECT id, name, email, role, status, created_at, last_login_at, privacy_version FROM users WHERE id = ?', [$_SESSION['uid']]);
        if (!$u || $u['status'] !== 'active') {
            self::logout();
            return null;
        }
        return $u;
    }

    public static function requireUser(): array
    {
        $u = self::user();
        if (!$u) {
            Http::fail('Faca login para continuar.', 401, 'unauthorized');
        }
        return $u;
    }

    public static function requireAdmin(): array
    {
        $u = self::requireUser();
        if (!in_array($u['role'], ['admin', 'superadmin'], true)) {
            Http::fail('Acesso restrito a administradores.', 403, 'forbidden');
        }
        // CSRF para POST e verificado no api.php (todas as acoes de escrita).
        return $u;
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        unset($_SESSION['pid']);
        Db::update('users', ['last_login_at' => date('Y-m-d H:i:s')], 'id = ?', [$user['id']]);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', [
                    'expires' => time() - 42000,
                    'path' => $p['path'] ?: '/',
                    'domain' => $p['domain'] ?? '',
                    'httponly' => (bool) ($p['httponly'] ?? true),
                    'samesite' => $p['samesite'] ?: 'Lax',
                    'secure' => (bool) ($p['secure'] ?? false),
                ]);
            }
            session_destroy();
        }
    }

    public static function profile(): ?array
    {
        $u = self::user();
        if (!$u) {
            return null;
        }
        if (empty($_SESSION['pid'])) {
            return null;
        }
        $p = Db::one('SELECT * FROM profiles WHERE id = ? AND user_id = ?', [$_SESSION['pid'], $u['id']]);
        return $p ?: null;
    }

    public static function requireProfile(): array
    {
        $u = self::requireUser();
        $p = self::profile();
        if (!$p) {
            Http::fail('Selecione um perfil para continuar.', 428, 'profile_required');
        }
        return $p;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public static function throttleCheck(string $email): void
    {
        $max = (int) Config::get('security.max_login_attempts', 8);
        $mins = (int) Config::get('security.lockout_minutes', 15);
        $count = (int) Db::val(
            'SELECT COUNT(*) FROM login_attempts WHERE (email = ? OR ip = ?) AND success = 0 AND created_at > (NOW() - INTERVAL ? MINUTE)',
            [$email, Http::clientIp(), $mins]
        );
        if ($count >= $max) {
            Http::fail('Muitas tentativas de login. Tente novamente em ' . $mins . ' minutos.', 429, 'throttled');
        }
    }

    public static function recordAttempt(string $email, bool $success): void
    {
        Db::q('INSERT INTO login_attempts (email, ip, success, created_at) VALUES (?,?,?,NOW())', [
            $email, Http::clientIp(), $success ? 1 : 0,
        ]);
        if (random_int(1, 20) === 1) {
            Db::q('DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 2 DAY)');
        }
    }

    public static function validatePassword(string $password): string
    {
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('A senha deve ter no minimo 8 caracteres.');
        }
        if (strlen($password) > 200) {
            throw new InvalidArgumentException('A senha e muito longa.');
        }
        return $password;
    }

    public static function validateEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            throw new InvalidArgumentException('Informe um e-mail valido.');
        }
        return $email;
    }

    /** Log generico de erro no banco (visivel no painel admin). */
    public static function log(?int $listId, string $level, string $message, ?string $context = null): void
    {
        Db::q('INSERT INTO error_log (list_id, level, message, context, created_at) VALUES (?,?,?,?,NOW())', [
            $listId, $level, mb_substr($message, 0, 1000), $context ? mb_substr($context, 0, 4000) : null,
        ]);
    }
}
