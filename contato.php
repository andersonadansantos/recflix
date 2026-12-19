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
<title><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — Contato</title>
<meta name="description" content="Canais de contato da RECFLIX: suporte, privacidade, exclusao de conta e direitos autorais.">
<meta name="robots" content="index, follow">
<link rel="canonical" href="contato">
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
  .doc-page .mail-box { background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.12); border-radius: 12px; padding: 18px 20px; margin: 18px 0; }
  .doc-page .mail-box strong { color: #fff; font-size: 18px; }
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

  <h1>Contato</h1>
  <p class="meta">Atendimento em portugues, de segunda a sexta, em dias uteis.</p>

  <p>Fale com a equipe da <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> pelo e-mail abaixo. Respondemos em ate 5 dias uteis.</p>

  <div class="mail-box">
    <p style="margin:0 0 6px"><strong>E-mail</strong></p>
    <p style="margin:0"><a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a></p>
  </div>

  <h2>Assuntos e o que enviar</h2>
  <ul>
    <li><strong>Suporte e acesso:</strong> e-mail da conta e descricao do problema.</li>
    <li><strong>Assinatura e pagamento:</strong> e-mail da conta e identificador do pagamento.</li>
    <li><strong>Privacidade e dados (LGPD):</strong> pedido de acesso, correcao, portabilidade ou exclusao.</li>
    <li><strong>Exclusao de conta:</strong> use a <a href="excluir-conta">pagina de exclusao</a>.</li>
    <li><strong>Direitos autorais:</strong> identificacao do titular, obra e endereco do titulo no site.</li>
    <li><strong>Anuncios:</strong> print da tela, endereco da pagina e navegador usado.</li>
  </ul>

  <h2>Links uteis</h2>
  <ul>
    <li><a href="politica-de-privacidade">Politica de Privacidade</a></li>
    <li><a href="termos">Termos de Servico</a></li>
    <li><a href="excluir-conta">Excluir conta</a></li>
    <li><a href="sobre">Sobre a <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></a></li>
  </ul>
</main>
<footer class="footer" style="max-width:900px;margin:0 auto;padding:0 20px 40px">
  <span><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — plataforma de conteudos autorizados.</span>
  <a href="./">Voltar ao site</a>
  <a href="sobre">Sobre</a>
  <a href="termos">Termos de Servico</a>
  <a href="politica-de-privacidade">Privacidade</a>
  <a href="exclusao-de-dados">Excluir meus dados</a>
  <span class="footer-dev">Desenvolvidor por: <a href="https://www.agenciawd.com.br" target="_blank" rel="noopener" aria-label="WD Solu&ccedil;&otilde;es Digitais LTDA" title="WD Solu&ccedil;&otilde;es Digitais LTDA"><img src="assets/img/wd-logo.png?v=20261360" alt="WD Solu&ccedil;&otilde;es Digitais LTDA" loading="lazy"></a></span>
</footer>
</body>
</html>
