<?php
// Proxy para carregar scripts do Adsterra com User-Agent de desktop.
// Uso: ad-proxy.php?url=https://bancadeltempoidea.org/22/xxx
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-store');

$url = isset($_GET['url']) ? $_GET['url'] : '';
if (!$url || !preg_match('#^https://[a-z0-9.-]+/#i', $url)) {
    http_response_code(400);
    echo '// invalid url';
    exit;
}

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36');
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Accept: */*',
    'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
]);
$result = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($result === false || $httpCode < 200 || $httpCode >= 400) {
    http_response_code(502);
    echo '// proxy error';
    exit;
}

echo $result;