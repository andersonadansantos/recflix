<?php
/**
 * Entrega os avatares DiceBear gerados pela API local (apenas estilos CC0).
 * Uso: avatar.php?style=<estilo>&seed=<seed>
 */

require_once __DIR__ . '/app/bootstrap.php';

$style = isset($_GET['style']) ? (string) $_GET['style'] : '';
$seed = isset($_GET['seed']) ? (string) $_GET['seed'] : '';

if (!Avatars::validPair($style, $seed)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Avatar nao encontrado.';
    exit;
}

$svg = Avatars::svg($style, $seed);
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
echo $svg !== null ? $svg : Avatars::fallbackSvg();
