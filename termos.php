<?php
require_once __DIR__ . '/app/bootstrap.php';
$settings = [];
foreach (Db::all('SELECT k, v FROM settings') as $r) {
    $settings[$r['k']] = $r['v'];
}
$contactEmail = trim((string) ($settings['privacy_contact_email'] ?? '')) ?: 'contato@recflix.com.br';
$siteName = trim((string) ($settings['site_name'] ?? '')) ?: 'RECFLIX';
$termsVersion = trim((string) ($settings['privacy_version'] ?? '')) ?: '1.0';
$termsUpdated = trim((string) ($settings['privacy_updated_at'] ?? ''));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — Termos de uso</title>
<meta name="description" content="Termos de uso da RECFLIX: conta, planos, conteudo, anuncios, uso proibido e cancelamento.">
<meta name="robots" content="index, follow">
<link rel="canonical" href="termos">
<link rel="stylesheet" href="assets/css/app.css?v=20261287">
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
</head>
<body style="background:#080808">
<header class="topbar" style="position:static">
  <a class="brand" href="./"><img class="brand-logo" src="assets/img/recflix.webp" alt="RECFLIX" width="824" height="156"></a>
</header>
<main class="doc-page">
  <div class="doc-nav">
    <a href="sobre">Sobre</a>
    <a href="contato">Contato</a>
    <a href="termos">Termos de uso</a>
    <a href="politica-de-privacidade">Privacidade</a>
  </div>

  <h1>Termos de uso</h1>
  <div class="meta">
    <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — Versao <?= htmlspecialchars($termsVersion, ENT_QUOTES, 'UTF-8') ?><br>
    <?php if ($termsUpdated !== ''): ?>Ultima atualizacao em <?= htmlspecialchars($termsUpdated, ENT_QUOTES, 'UTF-8') ?>.<br><?php endif; ?>
    Ao criar uma conta ou usar o site, voce concorda com estes termos.
  </div>

  <h2>1. Objeto</h2>
  <p>Estes termos regulam o uso do site e dos aplicativos da <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>, que organiza filmes, series, animacoes e canais ao vivo a partir de uma lista de reproducao autorizada cadastrada pelo administrador.</p>

  <h2>2. Conta</h2>
  <ul>
    <li>O usuario deve ter 18 anos ou mais, ou ter autorizacao do responsavel legal.</li>
    <li>Os dados informados devem ser verdadeiros e atualizados.</li>
    <li>A senha e pessoal. O usuario e responsavel pelas atividades feitas na conta.</li>
    <li>Em caso de uso indevido, o acesso pode ser suspenso.</li>
  </ul>

  <h2>3. Planos e pagamentos</h2>
  <p>O acesso pode ser gratuito, com anuncios, ou por plano pago definido pelo administrador. O pagamento feito no site e processado pelo Mercado Pago e o pagamento no aplicativo Android e processado pela Google Play. Precos, periodo e renovacao aparecem antes da confirmacao da compra. O cancelamento segue as regras do provedor de pagamento usado.</p>

  <h2>4. Conteudo e disponibilidade</h2>
  <ul>
    <li>A plataforma nao hospeda arquivos de video. Ela reproduz os enderecos da lista autorizada.</li>
    <li>Titulos podem entrar ou sair do catalogo sem aviso previo.</li>
    <li>A qualidade da transmissao depende do provedor da lista e da conexao do usuario.</li>
    <li>O site pode ficar fora do ar durante manutencao.</li>
  </ul>

  <h2>5. Anuncios</h2>
  <p>O plano gratuito mostra anuncios do Google AdSense. O usuario pode recusar cookies de publicidade no aviso exibido no site e continua com acesso ao catalogo. Ver a <a href="politica-de-privacidade">Politica de Privacidade</a>.</p>

  <h2>6. Uso proibido</h2>
  <ul>
    <li>Copiar, gravar, redistribuir ou revender o conteudo.</li>
    <li>Usar ferramentas que sobrecarreguem ou tentem invadir o sistema.</li>
    <li>Compartilhar a conta com terceiros ou automatizar o acesso.</li>
    <li>Burlar limites de plano, anuncios ou mecanismos de seguranca.</li>
  </ul>

  <h2>7. Propriedade intelectual</h2>
  <p>Marcas, capas, sinopses, trailers e demais metadados pertencem a seus titulares e sao usados conforme as licencas das fontes TMDB e TVmaze. O nome e a interface da plataforma pertencem ao administrador do site.</p>

  <h2>8. Direitos autorais</h2>
  <p>Se voce e titular de direitos e acredita que um item do catalogo viola seus direitos, envie a solicitacao para <?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?> com a identificacao da obra, a prova de titularidade e o endereco do titulo no site. O item e analisado e, quando procedente, removido.</p>

  <h2>9. Limitacao de responsabilidade</h2>
  <p>A plataforma nao responde por interrupcoes causadas pelo provedor da lista, pela operadora de internet, por caso fortuito ou por uso indevido da conta pelo usuario.</p>

  <h2>10. Exclusao da conta</h2>
  <p>O usuario pode excluir a conta na <a href="excluir-conta">pagina de exclusao</a>. A exclusao nao cancela automaticamente assinaturas cobradas pela Google Play ou pelo Mercado Pago.</p>

  <h2>11. Alteracoes destes termos</h2>
  <p>Estes termos podem ser atualizados. Mudancas importantes sao informadas no site. O uso continuado depois da atualizacao significa concordancia com a nova versao.</p>

  <h2>12. Lei aplicavel e foro</h2>
  <p>Estes termos seguem a legislacao brasileira, em especial o Codigo de Defesa do Consumidor, o Marco Civil da Internet (Lei no 12.965/2014) e a LGPD (Lei no 13.709/2018). Fica eleito o foro do domicilio do consumidor.</p>

  <h2>13. Contato</h2>
  <p>Duvidas sobre estes termos: <?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?> ou a <a href="contato">pagina de contato</a>.</p>
</main>
<footer class="footer" style="max-width:900px;margin:0 auto;padding:0 20px 40px">
  <span><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — plataforma de conteudos autorizados.</span>
  <a href="./">Voltar ao site</a>
  <a href="sobre">Sobre</a>
  <a href="contato">Contato</a>
  <a href="politica-de-privacidade">Privacidade</a>
</footer>
</body>
</html>
