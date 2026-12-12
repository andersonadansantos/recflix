<?php

/** Pareamento do site com a TV pelo navegador da propria televisao. */
function handle_cast(string $action, string $method): void
{
    $body = $method === 'POST' ? Http::body() : [];

    if ($action === 'tv/create') {
        $user = Auth::requireUser();
        $row = TvCast::create((int) $user['id']);
        $base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        Http::ok([
            'code' => (string) $row['code'],
            'token' => (string) $row['token'],
            'tv_url' => $base . '/tv.php',
        ]);
        return;
    }

    if ($action === 'tv/status') {
        $code = (string) ($_GET['code'] ?? '');
        try {
            Http::ok(TvCast::status($code));
        } catch (InvalidArgumentException $e) {
            Http::fail($e->getMessage(), 422, 'validation');
        } catch (RuntimeException $e) {
            Http::fail($e->getMessage(), 404, 'not_found');
        }
        return;
    }

    if ($action === 'tv/send') {
        Auth::requireUser();
        $url = (string) Http::input($body, 'url', '');
        if (!preg_match('#^https?://#i', $url) || strlen($url) > 2000) {
            Http::fail('Link de video invalido.', 422, 'validation');
        }
        $payload = [
            'url' => $url,
            'name' => mb_substr((string) Http::input($body, 'name', 'RECFLIX'), 0, 160),
            'subtitle' => mb_substr((string) Http::input($body, 'subtitle', ''), 0, 160),
            'live' => !empty($body['live']),
            'position' => max(0, (int) Http::input($body, 'position', 0)),
        ];
        try {
            Http::ok(TvCast::send(
                (string) Http::input($body, 'code', ''),
                (string) Http::input($body, 'token', ''),
                $payload
            ));
        } catch (InvalidArgumentException $e) {
            Http::fail($e->getMessage(), 422, 'validation');
        } catch (RuntimeException $e) {
            Http::fail($e->getMessage(), 404, 'not_found');
        }
        return;
    }

    if ($action === 'tv/ack') {
        try {
            TvCast::ack((string) ($_GET['code'] ?? ''), (int) ($_GET['seq'] ?? 0));
        } catch (Throwable $e) {
            /* confirmação best-effort */
        }
        Http::ok();
        return;
    }

    Http::fail('Acao de TV desconhecida.', 404, 'not_found');
}
