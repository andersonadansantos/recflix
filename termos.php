<?php
require_once __DIR__ . '/app/bootstrap.php';
$settings = [];
foreach (Db::all('SELECT k, v FROM settings') as $r) {
    $settings[$r['k']] = $r['v'];
}
$contactEmail = trim((string) ($settings['privacy_contact_email'] ?? '')) ?: 'contato@recflix.com.br';
$siteName = trim((string) ($settings['site_name'] ?? '')) ?: 'RECFLIX';
$termsVersion = trim((string) ($settings['privacy_version'] ?? '')) ?: '1.0';
$termsUpdated = trim((string) ($settings['privacy_updated_at'] ?? '')) ?: '14/12/2026';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — Termos de Servico</title>
<meta name="description" content="Termos de Servico da RECFLIX: conta, login com Google e Facebook, planos, anuncios, conteudo, uso proibido, cancelamento e contato.">
<meta name="robots" content="index, follow">
<link rel="canonical" href="termos">
<link rel="icon" href="favicon.ico?v=20261218" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png?v=20261218">
<link rel="apple-touch-icon" sizes="180x180" href="assets/img/apple-touch-icon.png?v=20261218">
<link rel="stylesheet" href="assets/css/app.css?v=20261380">
<style>
  .doc-page { max-width: 900px; margin: 0 auto; padding: 32px 20px 80px; color: #e5e5e5; line-height: 1.7; }
  .doc-page h1 { font-size: 32px; margin: 0 0 8px; }
  .doc-page h2 { font-size: 22px; margin: 30px 0 10px; color: #fff; }
  .doc-page h3 { font-size: 17px; margin: 20px 0 8px; color: #fff; }
  .doc-page p { margin: 0 0 12px; }
  .doc-page ul, .doc-page ol { margin: 0 0 12px 22px; }
  .doc-page li { margin-bottom: 6px; }
  .doc-page .meta { color: #9a9a9a; font-size: 13px; margin-bottom: 24px; }
  .doc-page a { color: #e50914; }
  .doc-page .box { border: 1px solid rgba(255,255,255,.12); background: rgba(255,255,255,.03); border-radius: 10px; padding: 14px 16px; margin: 0 0 16px; }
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
    <a href="excluir-conta">Excluir conta</a>
  </div>

  <h1>Termos de Servico</h1>
  <div class="meta">
    <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — Versao <?= htmlspecialchars($termsVersion, ENT_QUOTES, 'UTF-8') ?><br>
    Ultima atualizacao em <?= htmlspecialchars($termsUpdated, ENT_QUOTES, 'UTF-8') ?>.<br>
    Leia estes termos antes de criar uma conta ou de usar o site, o aplicativo e a TV.
  </div>

  <div class="box">
    <p><strong>Resumo:</strong> a <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> e uma plataforma de catalogo que organiza filmes, series, animacoes e canais ao vivo em um so lugar. Voce precisa de uma conta para assistir. O uso e pessoal e nao comercial. Voce pode excluir a conta quando quiser. Duvidas: <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a>.</p>
  </div>

  <h2>1. Aceitacao destes termos</h2>
  <p>Estes Termos de Servico formam um contrato entre voce e o administrador da <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>. Ao criar uma conta, ao entrar com o Google ou com o Facebook, ou ao usar qualquer parte do servico, voce confirma que leu e aceita estes termos e a <a href="politica-de-privacidade">Politica de Privacidade</a>.</p>
  <p>Se voce nao concorda com alguma condicao, nao use o servico.</p>

  <h2>2. Quem pode usar o servico</h2>
  <ul>
    <li>Voce deve ter 18 anos ou mais. Menores de 18 anos so podem usar com autorizacao e supervisao do responsavel legal.</li>
    <li>Voce deve informar dados verdadeiros e manter esses dados atualizados.</li>
    <li>Voce deve ter capacidade legal para aceitar estes termos.</li>
    <li>O servico pode ser usado apenas em paises onde a plataforma esta disponivel.</li>
  </ul>

  <h2>3. Descricao do servico</h2>
  <p>A <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> organiza um catalogo de filmes, series, animacoes, novelas e canais ao vivo. A plataforma fornece busca, paginas de titulos, sinopses, elenco, trailers, episodios, perfis, lista pessoal, historico e continuar assistindo.</p>
  <ul>
    <li>A plataforma nao hospeda arquivos de video. Ela reproduz os enderecos da lista de reproducao autorizada cadastrada pelo administrador do site.</li>
    <li>Capas, sinopses, elencos e trailers vem das bases TMDB e TVmaze, conforme as licencas dessas fontes.</li>
    <li>O catalogo pode mudar. Titulos podem entrar ou sair sem aviso previo.</li>
    <li>A qualidade da transmissao depende do provedor da lista e da sua conexao com a internet.</li>
    <li>O servico pode ficar fora do ar por manutencao, atualizacao ou falha tecnica.</li>
  </ul>

  <h2>4. Sua conta</h2>
  <ul>
    <li>Voce pode criar a conta com e-mail e senha ou entrar com uma conta do Google ou do Facebook.</li>
    <li>Ao entrar com o Google ou com o Facebook, voce autoriza o recebimento dos dados basicos do seu perfil: nome, e-mail e foto. Esses dados sao usados apenas para criar e identificar a sua conta na plataforma.</li>
    <li>Voce e responsavel por manter a senha em seguranca e por todas as atividades feitas na sua conta.</li>
    <li>Cada conta tem um perfil principal e pode ter perfis adicionais, conforme o limite informado no site.</li>
    <li>Avise a equipe pelo e-mail <?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?> se perceber uso nao autorizado da sua conta.</li>
    <li>Voce pode excluir a conta quando quiser na <a href="excluir-conta">pagina de exclusao de conta</a>.</li>
  </ul>

  <h2>5. Uso permitido e uso proibido</h2>
  <p>O uso do servico e pessoal e nao comercial. Voce concorda em nao:</p>
  <ul>
    <li>Copiar, gravar, baixar, redistribuir, transmitir ou revender o conteudo do catalogo.</li>
    <li>Exibir o servico em locais publicos com cobranca de ingresso ou com fins comerciais.</li>
    <li>Compartilhar a conta com terceiros, vender o acesso ou criar contas em massa.</li>
    <li>Usar robos, scripts ou qualquer forma de automacao para acessar o servico.</li>
    <li>Burlar anuncios, limites de plano, bloqueios de idade ou mecanismos de seguranca.</li>
    <li>Tentar invadir, sobrecarregar, modificar ou interferir no funcionamento do site, do aplicativo ou dos servidores.</li>
    <li>Usar o servico para atividade ilegal, para difamacao, para assedio ou para violar direitos de terceiros.</li>
  </ul>
  <p>O descumprimento destas regras pode levar a suspensao ou ao encerramento da conta, sem prejuizo das medidas legais cabiveis.</p>

  <h2>6. Planos, pagamentos e cancelamento</h2>
  <ul>
    <li>O acesso pode ser gratuito, com anuncios, ou por um plano pago definido pelo administrador do site.</li>
    <li>Preco, periodo, beneficios e forma de renovacao aparecem antes da confirmacao da compra.</li>
    <li>Pagamentos feitos no site sao processados pelo Mercado Pago. Pagamentos feitos no aplicativo Android sao processados pela Google Play.</li>
    <li>Assinaturas compradas pela Google Play seguem as regras de cobranca e de cancelamento da Google Play. Assinaturas compradas no site seguem as regras do Mercado Pago.</li>
    <li>O cancelamento interrompe a renovacao. O acesso pago continua ate o fim do periodo ja pago.</li>
    <li>Pedidos de reembolso seguem a legislacao aplicavel e as regras do provedor de pagamento usado.</li>
  </ul>

  <h2>7. Anuncios</h2>
  <p>O plano gratuito mostra anuncios do Google AdSense. Os anuncios ajudam a manter o servico em funcionamento. O Google e seus parceiros podem usar cookies para mostrar anuncios com base nas suas visitas a este e a outros sites. Os detalhes e as opcoes para limitar a publicidade personalizada estao na <a href="politica-de-privacidade">Politica de Privacidade</a>.</p>
  <p>O uso de bloqueadores de anuncios pode limitar o acesso em algumas areas do servico.</p>

  <h2>8. Conteudo de terceiros e propriedade intelectual</h2>
  <p>Marcas, capas, sinopses, trailers e demais metadados pertencem a seus titulares. O nome, a marca, o layout e o codigo da plataforma pertencem ao administrador do site e nao podem ser copiados sem autorizacao.</p>

  <h2>9. Denuncia de violacao de direitos autorais</h2>
  <p>Se voce e titular de direitos e acredita que um item do catalogo viola seus direitos, envie uma solicitacao para <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a> com:</p>
  <ol>
    <li>Identificacao da obra protegida e a prova de titularidade ou de representacao.</li>
    <li>O endereco (URL) do titulo no site.</li>
    <li>Seu nome completo, e-mail e telefone para contato.</li>
    <li>Declaracao de que a informacao e verdadeira e de que voce tem boa-fe na denuncia.</li>
  </ol>
  <p>A solicitacao e analisada. Quando procedente, o item e removido do catalogo.</p>

  <h2>10. Suspensao e encerramento</h2>
  <p>O acesso pode ser suspenso ou encerrado se voce violar estes termos, se houver ordem judicial, se houver suspeita de fraude ou se o servico for descontinuado. Voce tambem pode encerrar a conta quando quiser na <a href="excluir-conta">pagina de exclusao de conta</a>. A exclusao nao cancela automaticamente assinaturas cobradas pela Google Play ou pelo Mercado Pago.</p>

  <h2>11. Isencao de garantias</h2>
  <p>O servico e fornecido como esta e conforme disponibilidade. O administrador nao garante que o servico sera ininterrupto, livre de erros, que os titulos do catalogo estarao sempre disponiveis ou que a transmissao tera qualidade constante. A legislacao do consumidor continua aplicavel.</p>

  <h2>12. Limitacao de responsabilidade</h2>
  <p>Na medida permitida pela lei, o administrador nao responde por danos indiretos, lucros cessantes, perda de dados ou interrupcoes causadas pelo provedor da lista, pela operadora de internet, por falha de terceiros, por caso fortuito ou por uso indevido da conta pelo usuario. Nada nestes termos exclui direitos do consumidor previstos em lei.</p>

  <h2>13. Alteracoes destes termos</h2>
  <p>Estes termos podem ser atualizados. Mudancas importantes sao informadas no site e a data de atualizacao aparece no inicio desta pagina. O uso do servico depois da atualizacao significa concordancia com a nova versao.</p>

  <h2>14. Lei aplicavel e foro</h2>
  <p>Estes termos seguem a legislacao brasileira, em especial o Codigo de Defesa do Consumidor (Lei no 8.078/1990), o Marco Civil da Internet (Lei no 12.965/2014) e a LGPD (Lei no 13.709/2018). Fica eleito o foro do domicilio do consumidor.</p>

  <h2>15. Contato</h2>
  <p>Duvidas sobre estes termos, sobre a conta ou sobre o catalogo: <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a> ou a <a href="contato">pagina de contato</a>.</p>
</main>
<footer class="footer" style="max-width:900px;margin:0 auto;padding:0 20px 40px">
  <span><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?> — plataforma de conteudos autorizados.</span>
  <a href="./">Voltar ao site</a>
  <a href="sobre">Sobre</a>
  <a href="contato">Contato</a>
  <a href="politica-de-privacidade">Privacidade</a>
  <a href="exclusao-de-dados">Excluir meus dados</a>
  <a href="excluir-conta">Excluir conta</a>
  <span class="footer-dev">Desenvolvidor por: <a href="https://www.agenciawd.com.br" target="_blank" rel="noopener" aria-label="WD Solu&ccedil;&otilde;es Digitais LTDA" title="WD Solu&ccedil;&otilde;es Digitais LTDA"><img src="assets/img/wd-logo.png?v=20261360" alt="WD Solu&ccedil;&otilde;es Digitais LTDA" loading="lazy"></a></span>
</footer>
</body>
</html>
