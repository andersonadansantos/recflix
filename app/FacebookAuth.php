<?php

/**
 * Login com Facebook (OAuth 2.0 - fluxo de redirecionamento).
 * O navegador vai para o Facebook, volta com um "code" e o servidor troca esse
 * code por um token de acesso. O token nunca vai para o navegador.
 */
class FacebookAuth
{
    private const API_VERSION = 'v19.0';

    private static function setting(string $key): string
    {
        $value = Db::val('SELECT v FROM settings WHERE k = ?', [$key]);
        return $value !== null ? trim((string) $value) : '';
    }

    public static function appId(): string
    {
        return self::setting('facebook_app_id');
    }

    public static function appSecret(): string
    {
        return self::setting('facebook_app_secret');
    }

    /**
     * Aceita conta do Facebook sem e-mail (conta so com telefone).
     * Padrao: aceita. Para exigir e-mail, grave facebook_allow_no_email = 0.
     */
    private static function allowsEmptyEmail(): bool
    {
        return self::setting('facebook_allow_no_email') !== '0';
    }

    public static function enabled(): bool
    {
        if (self::appId() === '' || self::appSecret() === '') {
            return false;
        }
        return self::setting('facebook_login_enabled') !== '0';
    }

    /** URL base publica do site, sem barra no fim. */
    public static function siteBase(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme = $https ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        return $scheme . '://' . $host . $base;
    }

    /** URL de retorno. Deve ser identica a cadastrada no app do Facebook. */
    public static function redirectUri(): string
    {
        return self::siteBase() . '/auth/facebook/callback';
    }

    public static function loginUrl(string $state): string
    {
        $params = [
            'client_id' => self::appId(),
            'redirect_uri' => self::redirectUri(),
            'state' => $state,
            'response_type' => 'code',
            'scope' => 'email,public_profile',
            // Pede de novo a permissao de e-mail quando o usuario recusou antes.
            'auth_type' => 'rerequest',
        ];
        return 'https://www.facebook.com/' . self::API_VERSION . '/dialog/oauth?' . http_build_query($params);
    }

    private static function graphGet(string $path, array $params): array
    {
        $url = 'https://graph.facebook.com/' . self::API_VERSION . '/' . ltrim($path, '/') . '?' . http_build_query($params);
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Falha ao falar com o Facebook.');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $error !== '') {
            throw new RuntimeException('Nao foi possivel falar com o Facebook. Tente novamente.');
        }
        $data = json_decode((string) $response, true);
        if (!is_array($data)) {
            throw new RuntimeException('Resposta invalida do Facebook.');
        }
        if ($code !== 200 || isset($data['error'])) {
            $message = (string) ($data['error']['message'] ?? '');
            throw new RuntimeException($message !== ''
                ? 'Facebook: ' . mb_substr($message, 0, 180)
                : 'O Facebook recusou a solicitacao. Tente novamente.');
        }
        return $data;
    }

    public static function exchangeCode(string $code): string
    {
        $code = trim($code);
        if ($code === '') {
            throw new RuntimeException('Codigo de autorizacao do Facebook ausente.');
        }
        $data = self::graphGet('oauth/access_token', [
            'client_id' => self::appId(),
            'client_secret' => self::appSecret(),
            'redirect_uri' => self::redirectUri(),
            'code' => $code,
        ]);
        $token = (string) ($data['access_token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('O Facebook nao devolveu o token de acesso.');
        }
        return $token;
    }

    /**
     * @return array{id:string,email:string,name:string,picture:string}
     */
    public static function fetchProfile(string $token): array
    {
        $data = self::graphGet('me', [
            'fields' => 'id,name,email,picture.type(large)',
            'access_token' => $token,
        ]);
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '' && !self::allowsEmptyEmail()) {
            throw new RuntimeException('O Facebook nao enviou o e-mail desta conta. Ao entrar de novo, marque a opcao de compartilhar o e-mail. Se a conta do Facebook nao tiver e-mail confirmado, cadastre um e-mail no Facebook ou entre com e-mail e senha.');
        }
        if ($email === '') {
            // Conta do Facebook sem e-mail: usa um endereco interno, so para identificar a conta.
            $id = trim((string) ($data['id'] ?? ''));
            if ($id === '') {
                throw new RuntimeException('O Facebook nao devolveu os dados da conta. Tente novamente.');
            }
            $email = 'fb' . $id . '@facebook.local';
        }
        return [
            'id' => (string) ($data['id'] ?? ''),
            'email' => $email,
            'name' => (string) ($data['name'] ?? ''),
            'picture' => (string) ($data['picture']['data']['url'] ?? ''),
        ];
    }
}
