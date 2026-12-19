<?php
require_once __DIR__ . '/app/bootstrap.php';
$settings = [];
foreach (Db::all('SELECT k, v FROM settings') as $r) {
    $settings[$r['k']] = $r['v'];
}
$contactEmail = trim((string) ($settings['privacy_contact_email'] ?? '')) ?: 'contato@recflix.com.br';
$siteName = trim((string) ($settings['site_name'] ?? '')) ?: 'RECFLIX';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — Sobre</title>
<meta name="description" content="O que e a RECFLIX, de onde vem o catalogo e como a plataforma funciona.">
<meta name="robots" content="index, follow">
<link rel="canonical" href="sobre">
<link rel="icon" href="favicon.ico?v=20261218" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png?v=20261218">
<link rel="apple-touch-icon" sizes="180x180" href="assets/img/apple-touch-icon.png?v=20261218">
<link rel="stylesheet" href="assets/css/app.css?v=20261380">
<style>
  .doc-page { max-width: 900px; margin: 0 auto; padding: 32px 20px 80px; color: #e5e5e5; line-height: 1.7; }
  .doc-page h1 { font-size: 32px; margin: 0 0 8px; }
  .doc-page h2 { font-size: 22px; margin: 30px 0 10px; color: #fff; }
  .doc-page p { margin: 0 0 12px; }
  .doc-page ul { margin: 0 0 12px 22px; }
  .doc-page .meta { color: #9a9a9a; font-size: 13px; margin-bottom: 24px; }
  .doc-page a { color: #e50914; }
  .doc-nav { position: sticky; top: 0; background: rgba(8,8,8,.92); backdrop-filter: blur(8px); padding: 10px 0; margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,.08); }
  .doc-nav a { color: #ccc; font-size: 13px; margin-right: 14px; text-decoration: none; }
  .doc-nav a:hover { color: #fff; }
</style>
<script src="assets/js/favicon-blink.js?v=20261357"></script>
</head>
<body style="background:#080808">
<header class="topbar" style="position:static">
  <a class="brand" href="./"><span class="brand-logo"><img src="assets/img/recflix-logo.webp?v=20261357" alt="RECFLIX" width="824" height="156"></span></a>
</header>
<main class="doc-page">
  <div class="doc-nav">
    <a href="sobre">Sobre</a>
    <a href="contato">Contato</a>
    <a href="termos">Termos de Servico</a>
    <a href="politica-de-privacidade">Privacidade</a>
  <a href="exclusao-de-dados">Excluir meus dados</a>
  </div>

  <h1>O que e a <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></h1>
  <p class="meta">Pagina institucional da plataforma.</p>

  <p>A <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> organiza filmes, series, animacoes e canais ao vivo em um catalogo unico. A pessoa escolhe um titulo, ve a capa, a sinopse, o elenco, o trailer, as temporadas e os episodios, e entao assiste.</p>

  <h2>De onde vem o catalogo</h2>
  <p>A lista de reproducao vem do provedor autorizado cadastrado pelo administrador do site. As capas, sinopses, elencos e trailers vem do TMDB e, para campos ausentes, do TVmaze.</p>

  <h2>O que a plataforma faz</h2>
  <ul>
    <li>Busca por nome, categoria e tipo de conteudo.</li>
    <li>Pagina de cada titulo com sinopse, elenco, trailer e episodios.</li>
    <li>Continuar assistindo, minha lista e historico por perfil.</li>
    <li>Reproducao no navegador, no celular e na TV.</li>
    <li>Anuncios que mantem o plano gratuito em funcionamento.</li>
  </ul>

  <h2>O que a plataforma nao faz</h2>
  <ul>
    <li>Nao hospeda arquivos de video. Ela reproduz os enderecos de transmissao da lista autorizada.</li>
    <li>Nao vende dados pessoais.</li>
    <li>Nao exibe conteudo adulto no catalogo publico.</li>
  </ul>

  <h2>Como entrar em contato</h2>
  <p>Duvidas, pedidos de suporte e assuntos de privacidade: <a href="contato">pagina de contato</a> ou o e-mail <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a>.</p>
</main>
<footer class="footer" style="max-width:900px;margin:0 auto;padding:0 20px 40px">
  <span><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — plataforma de conteudos autorizados.</span>
  <a href="./">Voltar ao site</a>
  <a href="termos">Termos de Servico</a>
  <a href="contato">Contato</a>
  <a href="politica-de-privacidade">Privacidade</a>
  <a href="exclusao-de-dados">Excluir meus dados</a>
  <span class="footer-dev">Desenvolvidor por: <a href="https://www.agenciawd.com.br" target="_blank" rel="noopener" aria-label="WD Solu&ccedil;&otilde;es Digitais LTDA" title="WD Solu&ccedil;&otilde;es Digitais LTDA"><img src="assets/img/wd-logo.png?v=20261360" alt="WD Solu&ccedil;&otilde;es Digitais LTDA" loading="lazy"></a></span>
</footer>
</body>
</html>
