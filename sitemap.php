<?php
/**
 * Sitemap com URL absoluta calculada a partir do host da requisicao.
 * O app usa rotas com hash, por isso a pagina inicial e a unica pagina do
 * catalogo que e indexavel. As paginas institucionais entram como URLs fixas.
 */
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$scheme = $https ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$home = $scheme . '://' . $host . $base . '/';
$lastmod = gmdate('c', filemtime(__DIR__ . '/index.html') ?: time());

$pages = [
    'sobre' => __DIR__ . '/sobre.php',
    'termos' => __DIR__ . '/termos.php',
    'contato' => __DIR__ . '/contato.php',
    'politica-de-privacidade' => __DIR__ . '/privacy.php',
    'exclusao-de-dados' => __DIR__ . '/exclusao-de-dados.php',
];

header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc><?= htmlspecialchars($home, ENT_XML1 | ENT_QUOTES, 'UTF-8') ?></loc>
    <lastmod><?= htmlspecialchars($lastmod, ENT_XML1 | ENT_QUOTES, 'UTF-8') ?></lastmod>
    <changefreq>daily</changefreq>
    <priority>1.0</priority>
  </url>
  <?php foreach ($pages as $slug => $file): ?>
  <?php $mod = gmdate('c', (is_file($file) ? filemtime($file) : null) ?: time()); ?>
  <url>
    <loc><?= htmlspecialchars($home . $slug, ENT_XML1 | ENT_QUOTES, 'UTF-8') ?></loc>
    <lastmod><?= htmlspecialchars($mod, ENT_XML1 | ENT_QUOTES, 'UTF-8') ?></lastmod>
    <changefreq>monthly</changefreq>
    <priority>0.5</priority>
  </url>
  <?php endforeach; ?>
</urlset>
