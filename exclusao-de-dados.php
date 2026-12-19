<?php
require_once __DIR__ . '/app/bootstrap.php';
$settings = [];
foreach (Db::all('SELECT k, v FROM settings') as $r) {
    $settings[$r['k']] = $r['v'];
}
$contactEmail = trim((string) ($settings['privacy_contact_email'] ?? '')) ?: 'contato@recflix.com.br';
$siteName = trim((string) ($settings['site_name'] ?? '')) ?: 'RECFLIX';
$updated = trim((string) ($settings['privacy_updated_at'] ?? '')) ?: '14/12/2026';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — Exclusao de dados do usuario</title>
<meta name="description" content="Como excluir sua conta e seus dados pessoais na RECFLIX: passo a passo, o que e apagado, o que pode ser mantido por lei e como pedir ajuda.">
<meta name="robots" content="index, follow">
<link rel="canonical" href="exclusao-de-dados">
<link rel="icon" href="favicon.ico?v=20261218" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png?v=20261218">
<link rel="apple-touch-icon" sizes="180x180" href="assets/img/apple-touch-icon.png?v=20261218">
<link rel="stylesheet" href="assets/css/app.css?v=20261380">
<style>
  .doc-page { max-width: 900px; margin: 0 auto; padding: 32px 20px 80px; color: #e5e5e5; line-height: 1.7; }
  .doc-page h1 { font-size: 32px; margin: 0 0 8px; }
  .doc-page h2 { font-size: 22px; margin: 30px 0 10px; color: #fff; }
  .doc-page p { margin: 0 0 12px; }
  .doc-page ul, .doc-page ol { margin: 0 0 12px 22px; }
  .doc-page li { margin-bottom: 6px; }
  .doc-page .meta { color: #9a9a9a; font-size: 13px; margin-bottom: 24px; }
  .doc-page a { color: #e50914; }
  .doc-page .box { border: 1px solid rgba(255,255,255,.12); background: rgba(255,255,255,.03); border-radius: 10px; padding: 14px 16px; margin: 0 0 16px; }
  .doc-page .btn-row { display: flex; gap: 10px; flex-wrap: wrap; margin: 16px 0 8px; }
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
    <a href="exclusao-de-dados">Exclusao de dados</a>
  </div>

  <h1>Como excluir seus dados</h1>
  <p class="meta">
    <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — Ultima atualizacao em <?= htmlspecialchars($updated, ENT_QUOTES, 'UTF-8') ?>.<br>
    A exclusao apaga somente a sua conta <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> e os dados ligados a ela.
  </p>

  <div class="box">
    <p><strong>Resumo:</strong> entre na sua conta e use Minha conta → Conta e sessao → Excluir minha conta. Se voce nao consegue entrar, use a <a href="excluir-conta">pagina de exclusao</a>. A conta e os dados pessoais sao apagados. A exclusao nao cancela assinaturas cobradas pela Google Play ou pelo Mercado Pago.</p>
    <div class="btn-row">
      <a class="btn btn-primary" href="#/account">Abrir minha conta</a>
      <a class="btn btn-outline" href="excluir-conta">Excluir sem entrar na conta</a>
    </div>
  </div>

  <h2>1. O que a exclusao faz</h2>
  <p>Ao excluir a conta, a <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> apaga a conta e os dados pessoais ligados a ela. A acao e permanente. Nao e possivel recuperar a conta depois da exclusao.</p>
  <p>A exclusao remove somente a conta <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>. Ela nao apaga a sua conta do Google, do Facebook ou de qualquer outro servico. Tambem nao altera dados que voce mantem fora do site.</p>

  <h2>2. Dados que sao apagados</h2>
  <ul>
    <li>Nome, e-mail e senha da conta.</li>
    <li>Perfis criados na conta, com nome, avatar e limite de idade.</li>
    <li>Minha lista, historico de reproducao e "continuar assistindo".</li>
    <li>Preferencias, como qualidade de video, idioma e modo de reproducao.</li>
    <li>Vinculo com o login do Google ou do Facebook.</li>
    <li>Registro de aceite da Politica de Privacidade.</li>
  </ul>

  <h2>3. Dados que podem ser mantidos</h2>
  <p>Alguns registros podem ser guardados, sem ligacao com a sua identidade, para cumprir obrigacao legal ou para defesa de direitos:</p>
  <ul>
    <li>Registros financeiros e fiscais de compras feitas no site.</li>
    <li>Registros de acesso exigidos pelo Marco Civil da Internet (Lei no 12.965/2014), guardados por 6 meses.</li>
    <li>Registros de prevencao a fraude e de bloqueio de conta por uso indevido.</li>
  </ul>
  <p>Esses registros ficam com acesso restrito e sao descartados no fim do prazo legal.</p>

  <h2>4. Passo a passo pela conta</h2>
  <ol>
    <li>Entre no site com o seu e-mail e senha, ou com o Google ou o Facebook.</li>
    <li>Abra <strong>Minha conta</strong>.</li>
    <li>Va ate a secao <strong>Conta e sessao</strong>.</li>
    <li>Clique em <strong>Excluir minha conta</strong>.</li>
    <li>Digite a sua senha e confirme a exclusao.</li>
  </ol>
  <p>A conta e encerrada na hora, e o acesso ao catalogo deixa de funcionar.</p>

  <h2>5. Passo a passo sem entrar na conta</h2>
  <ol>
    <li>Abra a <a href="excluir-conta">pagina de exclusao</a>.</li>
    <li>Informe o e-mail da conta.</li>
    <li>Abra o link de confirmacao enviado para esse e-mail.</li>
    <li>Digite a senha da conta e confirme.</li>
  </ol>
  <p>Se voce entrou com o Google ou com o Facebook e nao tem senha, use o caminho da secao 4 ou peca ajuda pelo e-mail abaixo.</p>

  <h2>6. Login com Google ou Facebook</h2>
  <p>Ao excluir a conta, o site para de usar os dados recebidos do Google ou do Facebook. Voce tambem pode remover o acesso do site no proprio provedor:</p>
  <ul>
    <li><strong>Google:</strong> acesse <em>myaccount.google.com</em> → Seguranca → Aplicativos de terceiros com acesso a conta → remova a <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>.</li>
    <li><strong>Facebook:</strong> acesse <em>facebook.com/settings</em> → Aplicativos e sites → remova a <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>.</li>
  </ul>

  <h2>7. Assinaturas</h2>
  <p>A exclusao da conta nao cancela assinaturas cobradas pela Google Play ou pelo Mercado Pago. Cancele a assinatura no provedor de pagamento usado antes de excluir a conta.</p>

  <h2>8. Prazo</h2>
  <p>A exclusao pela conta acontece na hora. Pedidos feitos por e-mail sao atendidos em ate 15 dias corridos. Voce recebe a confirmacao no e-mail cadastrado.</p>

  <h2>9. Ajuda</h2>
  <p>Se tiver duvida ou dificuldade para excluir os dados, escreva para <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a> ou use a <a href="contato">pagina de contato</a>. Veja tambem a <a href="politica-de-privacidade">Politica de Privacidade</a> e os <a href="termos">Termos de Servico</a>.</p>
</main>
<footer class="footer" style="max-width:900px;margin:0 auto;padding:0 20px 40px">
  <span><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — plataforma de conteudos autorizados.</span>
  <a href="./">Voltar ao site</a>
  <a href="sobre">Sobre</a>
  <a href="termos">Termos de Servico</a>
  <a href="politica-de-privacidade">Privacidade</a>
  <a href="exclusao-de-dados">Excluir meus dados</a>
  <a href="contato">Contato</a>
  <span class="footer-dev">Desenvolvidor por: <a href="https://www.agenciawd.com.br" target="_blank" rel="noopener" aria-label="WD Solu&ccedil;&otilde;es Digitais LTDA" title="WD Solu&ccedil;&otilde;es Digitais LTDA"><img src="assets/img/wd-logo.png?v=20261360" alt="WD Solu&ccedil;&otilde;es Digitais LTDA" loading="lazy"></a></span>
</footer>
</body>
</html>
