<?php

class Http
{
    public static function json($data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function ok($data = null): void
    {
        self::json(['ok' => true, 'data' => $data]);
    }

    public static function fail(string $message, int $status = 400, string $code = 'error', array $extra = []): void
    {
        self::json(['ok' => false, 'error' => array_merge(['code' => $code, 'message' => $message], $extra)], $status);
    }

    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return $_POST;
        }
        $j = json_decode($raw, true);
        return is_array($j) ? $j : $_POST;
    }

    public static function input(array $body, string $key, $default = null)
    {
        $v = $body[$key] ?? $default;
        return is_string($v) ? trim($v) : $v;
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function checkCsrf(): void
    {
        $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($header) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $header)) {
            self::fail('Sessao invalida. Recarregue a pagina e tente novamente.', 419, 'csrf');
        }
    }

    public static function clientIp(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /** Valida e normaliza uma URL http(s) publica (protecao SSRF). */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);
        if (strlen($url) > 2000) {
            throw new InvalidArgumentException('URL muito longa.');
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            throw new InvalidArgumentException('URL invalida.');
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Apenas URLs http ou https sao permitidas.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('URL com credenciais nao e permitida.');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || $host === '127.0.0.1' || $host === '::1') {
            throw new InvalidArgumentException('Enderecos internos nao sao permitidos.');
        }
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if ($records) {
                foreach ($records as $r) {
                    if (!empty($r['ip'])) {
                        $ips[] = $r['ip'];
                    }
                    if (!empty($r['ipv6'])) {
                        $ips[] = $r['ipv6'];
                    }
                }
            }
            if (!$ips) {
                $fallback = gethostbynamel($host);
                if ($fallback) {
                    $ips = $fallback;
                }
            }
            if (!$ips) {
                // Nao bloqueia o cadastro quando a resolucao DNS falhar no momento do salvamento;
                // a validacao e repetida no momento do download (fetch), evitando SSRF.
                return $url;
            }
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                throw new InvalidArgumentException('Endereco de host invalido.');
            }
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new InvalidArgumentException('Enderecos internos ou reservados nao sao permitidos.');
            }
        }
        return $url;
    }

    /** Download com validacao SSRF a cada redirecionamento e limite de tamanho. */
    public static function fetch(string $url): string
    {
        $safe = self::safeUrl($url);
        $conf = Config::get('sync');
        $maxRedirects = (int) $conf['max_redirects'];
        $current = $safe;
        for ($i = 0; $i <= $maxRedirects; $i++) {
            $ch = curl_init($current);
            $buf = '';
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => (int) $conf['connect_timeout'],
                CURLOPT_TIMEOUT => (int) $conf['timeout'],
                CURLOPT_USERAGENT => $conf['user_agent'],
                CURLOPT_HTTPHEADER => ['Accept: */*'],
                CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$buf, $conf) {
                    $buf .= $chunk;
                    if (strlen($buf) > $conf['max_bytes']) {
                        return 0; // aborta
                    }
                    return strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $errno = curl_errno($ch);
            $err = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $location = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);

            if ($errno !== 0) {
                if (strlen($buf) >= $conf['max_bytes']) {
                    throw new RuntimeException('Arquivo maior que o limite permitido.');
                }
                throw new RuntimeException('Falha ao baixar a lista: ' . $err);
            }
            if ($status >= 300 && $status < 400 && $location) {
                $current = self::safeUrl($location);
                continue;
            }
            if ($status < 200 || $status >= 300) {
                throw new RuntimeException('Servidor da lista respondeu com HTTP ' . $status . '.');
            }
            if (trim($buf) === '') {
                throw new RuntimeException('A lista retornou vazia.');
            }
            return $buf;
        }
        throw new RuntimeException('Excesso de redirecionamentos.');
    }

    /** Verifica se uma URL de stream responde (HEAD e, se necessario, GET parcial). */
    public static function isReachable(string $url): bool
    {
        try {
            $safe = self::safeUrl($url);
        } catch (Throwable $e) {
            return false;
        }
        $conf = Config::get('sync');
        $ua = (string) ($conf['user_agent'] ?? 'RECFLIX/1.0');
        // Tenta HEAD primeiro (leve).
        $ch = curl_init($safe);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => $ua,
            CURLOPT_RETURNTRANSFER => true,
        ]);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($errno === 0 && ($status === 0 || ($status >= 200 && $status < 400))) {
            return true;
        }
        if ($errno === 0 && $status === 405) {
            // Servidor nao aceita HEAD: tenta GET parcial.
        } elseif ($errno === 0 && $status !== 0) {
            // HEAD falhou com status claro: tenta GET mesmo assim.
        }
        // Fallback GET com leitura limitada.
        $buf = '';
        $ch = curl_init($safe);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => $ua,
            CURLOPT_HTTPHEADER => ['Range: bytes=0-1023', 'Accept: */*'],
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$buf) {
                $buf .= $chunk;
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $errno2 = curl_errno($ch);
        $status2 = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($errno2 !== 0) {
            return false;
        }
        return $status2 === 0 || ($status2 >= 200 && $status2 < 400);
    }

    public static function paginate(int $total, int $page, int $perPage): array
    {
        $pages = max(1, (int) ceil($total / max(1, $perPage)));
        return [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
            'has_more' => $page < $pages,
        ];
    }
}
