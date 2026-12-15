<?php

/**
 * Avatares DiceBear hospedados localmente (apenas estilos CC0).
 * O perfil guarda a referencia no formato db:<estilo>:<seed>.
 */
class Avatars
{
    /** Cores antigas mantidas para compatibilidade com perfis existentes. */
    public const COLORS = ['red', 'blue', 'green', 'purple', 'gold', 'teal', 'pink', 'slate'];

    /** Estilos DiceBear com licenca CC0 1.0 (uso livre, inclusive comercial). */
    public const CC0_STYLES = [
        'blobs', 'cameo', 'clay', 'constellation', 'critters', 'cutouts', 'disco', 'gaze',
        'glass', 'identicon', 'initial-face', 'initials', 'landscape', 'line-face', 'loops',
        'lorelei-neutral', 'lorelei', 'marbles', 'moods', 'notionists-neutral', 'notionists',
        'open-peeps', 'patchwork', 'pixel-art-neutral', 'pixel-art', 'pixelbot', 'planets',
        'rings', 'shadows', 'shape-grid', 'shapes', 'slice', 'sprouts', 'squircles', 'stack',
        'stripes', 'thumbs', 'triangles', 'voxel-art', 'voxel-bot', 'waves', 'weave',
    ];

    public const SEED_PATTERN = '/^[A-Za-z0-9_-]{1,12}$/';

    /** @return array{style:string,seed:string}|null */
    public static function parse(string $avatar): ?array
    {
        if (!preg_match('/^db:([a-z0-9-]+):([A-Za-z0-9_-]{1,12})$/', $avatar, $m)) {
            return null;
        }
        if (!in_array($m[1], self::CC0_STYLES, true)) {
            return null;
        }
        return ['style' => $m[1], 'seed' => $m[2]];
    }

    public static function valid(string $avatar): bool
    {
        return in_array($avatar, self::COLORS, true) || self::parse($avatar) !== null;
    }

    public static function validPair(string $style, string $seed): bool
    {
        return in_array($style, self::CC0_STYLES, true) && (bool) preg_match(self::SEED_PATTERN, $seed);
    }

    /** URLs da API DiceBear self-hosted, na ordem de tentativa. */
    private static function apiUrls(): array
    {
        $urls = Config::get('avatar.api_urls', []);
        if (!is_array($urls) || !$urls) {
            $urls = ['http://127.0.0.1:3100', 'http://recflix-dicebear:3000'];
        }
        return array_values(array_filter(array_map(static fn($u) => rtrim((string) $u, '/'), $urls)));
    }

    /** Devolve o SVG do avatar, usando cache local em storage/cache/avatars. */
    public static function svg(string $style, string $seed): ?string
    {
        if (!self::validPair($style, $seed)) {
            return null;
        }
        $dir = RECFLIX_STORAGE . '/cache/avatars/' . $style;
        $file = $dir . '/' . $seed . '.svg';
        if (is_file($file)) {
            $cached = @file_get_contents($file);
            if (is_string($cached) && str_contains($cached, '<svg')) {
                return $cached;
            }
        }
        foreach (self::apiUrls() as $base) {
            $url = $base . '/11.x/' . rawurlencode($style) . '/svg?seed=' . rawurlencode($seed);
            $svg = self::fetch($url);
            if ($svg === null) {
                continue;
            }
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @file_put_contents($file, $svg, LOCK_EX);
            return $svg;
        }
        return null;
    }

    private static function fetch(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 1,
                CURLOPT_TIMEOUT => 4,
                CURLOPT_USERAGENT => 'RECFLIX-Avatars/1.0',
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($body !== false && $code === 200 && str_contains($body, '<svg')) {
                return $body;
            }
            return null;
        }
        $ctx = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => false]]);
        $body = @file_get_contents($url, false, $ctx);
        return (is_string($body) && str_contains($body, '<svg')) ? $body : null;
    }

    /** SVG simples de reserva quando a API esta fora e nao ha cache. */
    public static function fallbackSvg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128">'
            . '<rect width="128" height="128" fill="#2a2a2a"/>'
            . '<circle cx="64" cy="48" r="24" fill="#555"/>'
            . '<path d="M20 128c0-26 20-44 44-44s44 18 44 44z" fill="#555"/>'
            . '</svg>';
    }
}
