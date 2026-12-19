<?php
require_once __DIR__ . '/app/bootstrap.php';
$settings = [];
foreach (Db::all('SELECT k, v FROM settings') as $r) {
    $settings[$r['k']] = $r['v'];
}
$company = trim((string) ($settings['privacy_company_name'] ?? '')) ?: 'RECFLIX';
$appName = trim((string) ($settings['privacy_app_name'] ?? '')) ?: 'RECFLIX';
$contactEmail = trim((string) ($settings['privacy_contact_email'] ?? '')) ?: 'contato@recflix.com.br';
$privacyEmail = trim((string) ($settings['privacy_privacy_email'] ?? '')) ?: $contactEmail;
$address = trim((string) ($settings['privacy_address'] ?? ''));
$publishedAt = trim((string) ($settings['privacy_published_at'] ?? ''));
$updatedAt = trim((string) ($settings['privacy_updated_at'] ?? ''));
$version = trim((string) ($settings['privacy_version'] ?? '')) ?: '1.0';
$siteName = trim((string) ($settings['site_name'] ?? '')) ?: 'RECFLIX';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo htmlspecialchars($appName, ENT_QUOTES, 'UTF-8'); ?> — Politica de Privacidade</title>
<meta name="robots" content="index, follow">
<link rel="icon" href="favicon.ico?v=20261218" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png?v=20261218">
<link rel="apple-touch-icon" sizes="180x180" href="assets/img/apple-touch-icon.png?v=20261218">
<link rel="stylesheet" href="assets/css/app.css?v=20261380">
<style>
  .privacy-page { max-width: 900px; margin: 0 auto; padding: 32px 20px 80px; color: #e5e5e5; line-height: 1.7; }
  .privacy-page h1 { font-size: 32px; margin: 0 0 8px; }
  .privacy-page h2 { font-size: 22px; margin: 32px 0 10px; color: #fff; }
  .privacy-page h3 { font-size: 16px; margin: 18px 0 6px; color: #ddd; }
  .privacy-page p { margin: 0 0 12px; }
  .privacy-page ul { margin: 0 0 12px 22px; }
  .privacy-page .meta { color: #9a9a9a; font-size: 13px; margin-bottom: 24px; }
  .privacy-page a { color: #e50914; }
  .privacy-nav { position: sticky; top: 0; background: rgba(8,8,8,.92); backdrop-filter: blur(8px); padding: 10px 0; margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,.08); }
  .privacy-nav a { color: #ccc; font-size: 13px; margin-right: 14px; text-decoration: none; }
  .privacy-nav a:hover { color: #fff; }
</style>
<script src="assets/js/favicon-blink.js?v=20261357"></script>
</head>
<body style="background:#080808">
<header class="topbar" style="position:static">
  <a class="brand" href="./"><span class="brand-logo"><img src="assets/img/recflix-logo.webp?v=20261357" alt="RECFLIX" width="824" height="156"></span></a>
</header>
<main class="privacy-page">
  <div class="privacy-nav">
    <a href="#identificacao">Identificacao</a>
    <a href="#dados">Dados coletados</a>
    <a href="#finalidades">Finalidades</a>
    <a href="#compartilhamento">Compartilhamento</a>
    <a href="#cookies">Cookies</a>
    <a href="#publicidade">Publicidade</a>
    <a href="#seguranca">Seguranca</a>
    <a href="#retencao">Retencao</a>
    <a href="#exclusao">Exclusao</a>
    <a href="#direitos">Direitos</a>
    <a href="#contato">Contato</a>
  </div>
  <h1>Politica de Privacidade</h1>
  <div class="meta">
    <?php echo htmlspecialchars($appName, ENT_QUOTES, 'UTF-8'); ?> — Versao <?php echo htmlspecialchars($version, ENT_QUOTES, 'UTF-8'); ?><br>
    <?php if ($publishedAt !== ''): ?>Publicada em <?php echo htmlspecialchars($publishedAt, ENT_QUOTES, 'UTF-8'); ?>.<br><?php endif; ?>
    <?php if ($updatedAt !== ''): ?>Ultima atualizacao em <?php echo htmlspecialchars($updatedAt, ENT_QUOTES, 'UTF-8'); ?>.<br><?php endif; ?>
    Esta politica descreve como o <?php echo htmlspecialchars($appName, ENT_QUOTES, 'UTF-8'); ?> trata dados pessoais, em conformidade com a LGPD (Lei no 13.709/2018) e com as diretrizes de protecao de dados da Google Play.
  </div>

  <h2 id="identificacao">1. Identificacao e responsavel pelo tratamento</h2>
  <p>O <?php echo htmlspecialchars($appName, ENT_QUOTES, 'UTF-8'); ?> e uma plataforma de streaming que organiza filmes, series e canais ao vivo a partir de fontes autorizadas pelo administrador. O responsavel pelo tratamento dos dados pessoais e <?php echo htmlspecialchars($company, ENT_QUOTES, 'UTF-8'); ?>.</p>
  <?php if ($address !== ''): ?><p>Endereco comercial: <?php echo htmlspecialchars($address, ENT_QUOTES, 'UTF-8'); ?>.</p><?php endif; ?>
  <p>Contato geral: <?php echo htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8'); ?>. Contato para assuntos de privacidade: <?php echo htmlspecialchars($privacyEmail, ENT_QUOTES, 'UTF-8'); ?>.</p>

  <h2>2. Objetivo desta politica</h2>
  <p>Esta politica explica quais dados sao coletados, como sao usados, com quem podem ser compartilhados e quais sao os direitos do titular. Ela deve ser lida antes da criacao de uma conta.</p>

  <h2 id="dados">3. Quais dados pessoais sao coletados</h2>
  <h3>3.1 Dados fornecidos no cadastro</h3>
  <ul>
    <li>Nome.</li>
    <li>Endereco de e-mail.</li>
    <li>Senha, armazenada apenas como hash seguro.</li>
    <li>Perfis criados na conta (nome, avatar, preferencias).</li>
  </ul>
  <h3>3.2 Dados de autenticacao e seguranca</h3>
  <ul>
    <li>Registros de tentativas de login (e-mail, endereco IP, data e hora, sucesso ou falha).</li>
    <li>Identificadores de sessao e token CSRF.</li>
    <li>Data do ultimo acesso.</li>
  </ul>
  <h3>3.3 Assinatura e pagamentos</h3>
  <ul>
    <li>Plano contratado, status da assinatura, datas de inicio e vencimento.</li>
    <li>Registros de pagamento (valor, moeda, metodo, status, data).</li>
    <li>No aplicativo Android, identificadores de compra da Google Play (purchase token, product id, base plan id, order id).</li>
  </ul>
  <h3>3.4 Dados tecnicos</h3>
  <ul>
    <li>Endereco IP, dispositivo, navegador e registros de acesso, quando efetivamente coletados nos logs do servidor.</li>
    <li>Informacoes de erro e diagnosticos tecnicos.</li>
  </ul>
  <h3>3.5 Dados de utilizacao</h3>
  <ul>
    <li>Historico de reproducao e progresso por perfil.</li>
    <li>Favoritos e lista pessoal.</li>
    <li>Contagem de visualizacoes agregadas.</li>
  </ul>

  <h2 id="finalidades">4. Finalidades de utilizacao dos dados</h2>
  <ul>
    <li>Criar e manter a conta do usuario.</li>
    <li>Autenticar e proteger o acesso.</li>
    <li>Oferecer os conteudos e funcionalidades da plataforma.</li>
    <li>Processar assinaturas e pagamentos.</li>
    <li>Personalizar a experiencia por perfil.</li>
    <li>Cumprir obrigacoes legais, fiscais e regulatórias.</li>
    <li>Prevenir fraudes e proteger a seguranca do sistema.</li>
  </ul>

  <h2 id="compartilhamento">5. Compartilhamento de dados</h2>
  <p>Os dados podem ser compartilhados com prestadores de servico necessarios ao funcionamento da plataforma:</p>
  <ul>
    <li><strong>Mercado Pago:</strong> pagamentos realizados pelo site.</li>
    <li><strong>Google Play Billing:</strong> pagamentos realizados pelo aplicativo Android.</li>
    <li><strong>TMDB e TVmaze:</strong> consulta de metadados de filmes e series (o usuario nao envia dados pessoais a esses servicos; a plataforma consulta titulos).</li>
    <li><strong>Facebook:</strong> quando o usuario escolhe entrar com o Facebook, recebemos do Facebook o nome, o e-mail e a foto do perfil. O Facebook recebe dados tecnicos da conexao, conforme as politicas dele.</li>
    <li><strong>Google AdSense:</strong> exibicao de anuncios, com cookies de publicidade apenas quando o usuario aceita o aviso de cookies (ver item 6).</li>
    <li>Fornecedores de hospedagem, infraestrutura e logs, quando aplicavel.</li>
  </ul>
  <p>Nao vendemos dados pessoais. O compartilhamento ocorre apenas para as finalidades descritas.</p>

  <h2 id="cookies">6. Cookies, sessoes e tecnologias semelhantes</h2>
  <p>O sistema usa cookies proprios, necessarios ao funcionamento: cookie de sessao autenticada, token CSRF e preferencias de interface, como o modo TV. Sem esses cookies o login nao funciona.</p>
  <p>O aviso exibido no site informa o uso desses cookies de sessao. Os cookies de publicidade descritos no item 6.1 podem ser gravados ao carregar os anuncios, e o usuario pode desativa-los nos links indicados abaixo.</p>
  <h3>6.1 Cookies de publicidade do Google</h3>
  <ul>
    <li>Fornecedores, incluindo o Google, usam cookies para exibir anuncios com base em visitas anteriores do usuario a este e a outros sites.</li>
    <li>O uso de cookies de publicidade permite ao Google e a seus parceiros exibir anuncios ao usuario com base na visita a este site e a outros sites da internet.</li>
    <li>O usuario pode desativar a publicidade personalizada em <a href="https://www.google.com/settings/ads" rel="noopener nofollow" target="_blank">google.com/settings/ads</a> e as exclusoes de terceiros em <a href="https://www.aboutads.info/choices/" rel="noopener nofollow" target="_blank">aboutads.info/choices</a>.</li>
    <li>O usuario pode limpar ou bloquear cookies no navegador. Bloquear cookies de publicidade nao impede o uso do site.</li>
  </ul>
  <p>Detalhes sobre o uso de cookies pelo Google: <a href="https://policies.google.com/technologies/ads" rel="noopener nofollow" target="_blank">policies.google.com/technologies/ads</a>.</p>

  <h2 id="publicidade">7. Publicidade</h2>
  <p>Usuarios do plano gratuito podem ver anuncios. Os anuncios vem do Google AdSense, quando configurado pelo administrador. O Google pode usar cookies e identificadores para escolher os anuncios, conforme o item 6.</p>
  <p>Nao enviamos ao Google os dados pessoais de cadastro. O Google recebe dados tecnicos do navegador, como endereco IP, agente do usuario e pagina visitada.</p>
  <p>Para limitar a publicidade personalizada, use os links do item 6.1 ou bloqueie cookies de terceiros no navegador. O site continua funcionando.</p>

  <h2 id="seguranca">8. Armazenamento, protecao e seguranca</h2>
  <ul>
    <li>Senhas armazenadas com hash seguro.</li>
    <li>Sessoes com cookie httpOnly, SameSite e token CSRF.</li>
    <li>Credenciais de servidores de pagamento armazenadas apenas no servidor.</li>
    <li>Comunicacao protegida em transito quando HTTPS estiver habilitado.</li>
    <li>Logs de auditoria para operacoes sensiveis.</li>
  </ul>

  <h2 id="retencao">9. Prazo de retencao</h2>
  <p>Os dados sao mantidos enquanto a conta estiver ativa ou conforme necessario para cumprir obrigacoes legais, fiscais, prevencao a fraudes e defesa de direitos. Apos a exclusao da conta, os dados pessoais sao removidos ou anonimizados, exceto os registros que precisem ser preservados por lei.</p>

  <h2 id="exclusao">10. Exclusao de conta e dados</h2>
  <p>O usuario pode excluir a conta dentro da plataforma (Minha Conta → Conta e sessao → Excluir minha conta) ou pela pagina externa <?php echo htmlspecialchars($appName, ENT_QUOTES, 'UTF-8'); ?>/excluir-conta. A exclusao e permanente e remove dados pessoais e preferencias. Registros financeiros necessarios podem ser retidos de forma anonimizada.</p>
  <p>O passo a passo, com a lista dos dados apagados e dos dados mantidos por lei, esta na pagina <a href="exclusao-de-dados">Como excluir seus dados</a>.</p>
  <p>A exclusao da conta Recflix nao cancela automaticamente uma assinatura cobrada pela Google Play ou pelo Mercado Pago. O usuario deve cancelar a assinatura no respectivo gateway, quando aplicavel.</p>

  <h2>11. Informacoes retidas por obrigacao legal</h2>
  <p>Quando necessario, poderão ser mantidos registros financeiros, fiscais, de prevencao a fraudes e de defesa de direitos, com acesso restrito e prazo de retencao definido.</p>

  <h2 id="direitos">12. Direitos do titular (LGPD)</h2>
  <ul>
    <li>Confirmacao da existencia de tratamento.</li>
    <li>Acesso aos dados.</li>
    <li>Correcao de dados incompletos, inexatos ou desatualizados.</li>
    <li>Anonimizacao, bloqueio ou eliminacao de dados desnecessarios.</li>
    <li>Portabilidade.</li>
    <li>Eliminacao dos dados tratados com consentimento.</li>
    <li>Informacao sobre compartilhamento.</li>
    <li>Revogacao do consentimento.</li>
  </ul>

  <h2 id="contato">13. Como solicitar acesso, correcao, portabilidade ou exclusao</h2>
  <p>Envie sua solicitacao para <?php echo htmlspecialchars($privacyEmail, ENT_QUOTES, 'UTF-8'); ?>. Responderemos conforme os prazos legais.</p>

  <h2>14. Atualizacoes desta politica</h2>
  <p>Esta politica pode ser atualizada. Alteracoes substanciais podem exigir novo aceite do usuario. A data da ultima atualizacao e indicada no topo desta pagina.</p>
</main>
<footer class="footer" style="max-width:900px;margin:0 auto;padding:0 20px 40px">
  <span><?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?> — plataforma de conteudos autorizados.</span>
  <a href="./">Voltar ao site</a>
  <a href="sobre">Sobre</a>
  <a href="termos">Termos de Servico</a>
  <a href="contato">Contato</a>
  <a href="excluir-conta">Excluir conta</a>
  <a href="exclusao-de-dados">Excluir meus dados</a>
  <span class="footer-dev">Desenvolvidor por: <a href="https://www.agenciawd.com.br" target="_blank" rel="noopener" aria-label="WD Solu&ccedil;&otilde;es Digitais LTDA" title="WD Solu&ccedil;&otilde;es Digitais LTDA"><img src="assets/img/wd-logo.png?v=20261360" alt="WD Solu&ccedil;&otilde;es Digitais LTDA" loading="lazy"></a></span>
</footer>
</body>
</html>
