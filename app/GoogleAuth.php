<?php

/**
 * Login com Google (Google Identity Services).
 * O frontend recebe um ID token ("credential") e o servidor valida antes de abrir a sessao.
 */
class GoogleAuth
{
    public static function clientId(): string
    {
        $value = Db::val('SELECT v FROM settings WHERE k = ?', ['google_client_id']);
        return $value !== null ? trim((string) $value) : '';
    }

    public static function enabled(): bool
    {
        if (self::clientId() === '') {
            return false;
        }
        $flag = Db::val('SELECT v FROM settings WHERE k = ?', ['google_login_enabled']);
        return $flag === null || (string) $flag === '1';
    }

    /**
     * Valida o ID token com a Google e devolve os dados do usuario.
     *
     * @return array{sub:string,email:string,name:string,picture:string}
     */
    public static function verifyCredential(string $credential): array
    {
        $credential = trim($credential);
        $clientId = self::clientId();
        if ($clientId === '') {
            throw new RuntimeException('Login com Google nao configurado. Avise o administrador.');
        }
        if ($credential === '' || substr_count($credential, '.') !== 2 || strlen($credential) > 5000) {
            throw new RuntimeException('Credencial do Google invalida.');
        }

        $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($credential));
        if ($ch === false) {
            throw new RuntimeException('Falha ao validar a credencial do Google.');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $curlError !== '') {
            throw new RuntimeException('Nao foi possivel validar o login com o Google. Tente novamente.');
        }
        if ($httpCode !== 200) {
            throw new RuntimeException('Credencial do Google expirada ou invalida. Tente novamente.');
        }

        $data = json_decode((string) $response, true);
        if (!is_array($data)) {
            throw new RuntimeException('Resposta invalida do Google.');
        }
        $aud = (string) ($data['aud'] ?? '');
        if ($aud !== $clientId) {
            throw new RuntimeException('Credencial do Google nao pertence a este aplicativo.');
        }
        $iss = (string) ($data['iss'] ?? '');
        if (!in_array($iss, ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw new RuntimeException('Origem da credencial do Google invalida.');
        }
        if ((int) ($data['exp'] ?? 0) < time()) {
            throw new RuntimeException('Credencial do Google expirada. Tente novamente.');
        }
        $verified = $data['email_verified'] ?? false;
        if (!($verified === true || $verified === 'true' || $verified === 1 || $verified === '1')) {
            throw new RuntimeException('O e-mail da conta Google nao esta verificado.');
        }
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '') {
            throw new RuntimeException('O Google nao informou um e-mail para esta conta.');
        }

        return [
            'sub' => (string) ($data['sub'] ?? ''),
            'email' => $email,
            'name' => (string) ($data['name'] ?? ''),
            'picture' => (string) ($data['picture'] ?? ''),
        ];
    }
}
