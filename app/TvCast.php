<?php

/**
 * Pareamento simples entre o celular/computador e a TV.
 * Cada codigo de 6 digitos fica em storage/tv/<codigo>.json por 2 horas.
 */
final class TvCast
{
    private const TTL = 7200;
    private const MAX_FILE_AGE = 14400;

    private static function dir(): string
    {
        $dir = RECFLIX_STORAGE . '/tv';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private static function path(string $code): string
    {
        if (!preg_match('/^[0-9]{6}$/', $code)) {
            throw new InvalidArgumentException('Informe o codigo de 6 digitos que aparece na TV.');
        }
        return self::dir() . '/' . $code . '.json';
    }

    private static function read(string $code): ?array
    {
        $path = self::path($code);
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        $data = $raw ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return null;
        }
        if (time() - (int) ($data['created'] ?? 0) > self::TTL) {
            @unlink($path);
            return null;
        }
        return $data;
    }

    private static function write(array $data): void
    {
        @file_put_contents(self::path((string) $data['code']), json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public static function create(int $userId): array
    {
        self::cleanup();
        for ($i = 0; $i < 12; $i++) {
            $code = (string) random_int(100000, 999999);
            $path = self::path($code);
            if (file_exists($path)) {
                continue;
            }
            $data = [
                'code' => $code,
                'token' => bin2hex(random_bytes(16)),
                'user_id' => $userId,
                'created' => time(),
                'seen' => 0,
                'seq' => 0,
                'command' => null,
            ];
            self::write($data);
            return $data;
        }
        throw new RuntimeException('Nao foi possivel gerar um codigo. Tente novamente.');
    }

    /** Chamado pela TV: marca presenca e devolve o comando pendente. */
    public static function status(string $code): array
    {
        $data = self::read($code);
        if (!$data) {
            throw new RuntimeException('Codigo expirado ou invalido. Gere outro no site.');
        }
        $data['seen'] = time();
        self::write($data);
        return [
            'code' => (string) $data['code'],
            'seq' => (int) $data['seq'],
            'command' => $data['command'],
        ];
    }

    /** Chamado pelo site: envia o video para a TV pareada. */
    public static function send(string $code, string $token, array $payload): array
    {
        $data = self::read($code);
        if (!$data) {
            throw new RuntimeException('Codigo expirado ou invalido. Gere outro codigo.');
        }
        if (!is_string($token) || !hash_equals((string) $data['token'], $token)) {
            throw new RuntimeException('Codigo nao autorizado. Gere outro codigo.');
        }
        $data['seq'] = (int) $data['seq'] + 1;
        $data['command'] = [
            'seq' => $data['seq'],
            'url' => $payload['url'],
            'name' => $payload['name'],
            'subtitle' => $payload['subtitle'],
            'live' => (bool) $payload['live'],
            'position' => (int) $payload['position'],
            'sent_at' => time(),
        ];
        self::write($data);
        return ['code' => (string) $data['code'], 'seq' => $data['seq']];
    }

    /** Chamado pela TV: confirma que o comando foi iniciado. */
    public static function ack(string $code, int $seq): void
    {
        $data = self::read($code);
        if (!$data || !$data['command']) {
            return;
        }
        if ((int) ($data['command']['seq'] ?? 0) === $seq) {
            $data['command'] = null;
            self::write($data);
        }
    }

    private static function cleanup(): void
    {
        $files = @glob(self::dir() . '/*.json') ?: [];
        $limit = time() - self::MAX_FILE_AGE;
        foreach ($files as $file) {
            if (@filemtime($file) < $limit) {
                @unlink($file);
            }
        }
    }
}
