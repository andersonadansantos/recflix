<?php
/**
 * Cache de respostas em arquivo. Simples, sem dependencias.
 * A chave inclui uma versao global, incrementada quando o catalogo muda.
 */
class Cache
{
    private static function dir(): string
    {
        $dir = RECFLIX_STORAGE . '/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private static function version(): int
    {
        $file = self::dir() . '/version.txt';
        if (!is_file($file)) {
            @file_put_contents($file, '1');
            return 1;
        }
        return (int) @file_get_contents($file) ?: 1;
    }

    public static function key(string $action, array $params, int $profileId): string
    {
        ksort($params);
        return self::slug($action) . '--' . hash('sha256', $action . '|' . json_encode($params) . '|p' . $profileId . '|v' . self::version());
    }

    /** Prefixo estavel por acao, usado para invalidacao seletiva. */
    private static function slug(string $action): string
    {
        $slug = strtolower((string) preg_replace('/[^a-z0-9_-]+/', '_', $action));
        return substr($slug, 0, 40) ?: 'a';
    }

    public static function get(string $key): ?string
    {
        $file = self::dir() . '/' . $key . '.json';
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['expires'], $data['body'])) {
            return null;
        }
        if ($data['expires'] < time()) {
            @unlink($file);
            return null;
        }
        return $data['body'];
    }

    public static function set(string $key, string $body, int $ttl = 45): void
    {
        if ($ttl <= 0) {
            return;
        }
        $file = self::dir() . '/' . $key . '.json';
        @file_put_contents($file, json_encode([
            'expires' => time() + $ttl,
            'body' => $body,
        ]), LOCK_EX);

        // Limpeza ocasional de arquivos vencidos.
        if (random_int(1, 40) === 1) {
            foreach ((array) glob(self::dir() . '/*.json') as $f) {
                $d = json_decode((string) @file_get_contents($f), true);
                if (!is_array($d) || ($d['expires'] ?? 0) < time()) {
                    @unlink($f);
                }
            }
        }
    }

    /** Invalida todo o cache (catalogo, favoritos, ajustes). */
    public static function flush(): void
    {
        $dir = self::dir();
        @file_put_contents($dir . '/version.txt', (string) (self::version() + 1), LOCK_EX);
        foreach ((array) glob($dir . '/*.json') as $f) {
            @unlink($f);
        }
    }

    /**
     * Invalida apenas as acoes informadas. Usado em escritas leves
     * (ex.: progresso de reproducao) para nao derrubar o catalogo inteiro.
     */
    public static function flushFor(array $actions): void
    {
        $dir = self::dir();
        foreach (array_unique($actions) as $action) {
            foreach ((array) glob($dir . '/' . self::slug((string) $action) . '--*.json') as $f) {
                @unlink($f);
            }
        }
    }
}
