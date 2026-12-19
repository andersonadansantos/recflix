<?php
require_once __DIR__ . '/app/bootstrap.php';
$token = isset($_GET['token']) ? (string) $_GET['token'] : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>RECFLIX — Excluir conta</title>
<meta name="robots" content="index, follow">
<link rel="icon" href="favicon.ico?v=20261218" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png?v=20261218">
<link rel="apple-touch-icon" sizes="180x180" href="assets/img/apple-touch-icon.png?v=20261218">
<link rel="stylesheet" href="assets/css/app.css?v=20261380">
<script src="assets/js/favicon-blink.js?v=20261357"></script>
</head>
<body style="background:#080808">
<header class="topbar" style="position:static">
  <a class="brand" href="./"><span class="brand-logo"><img src="assets/img/recflix-logo.webp?v=20261357" alt="RECFLIX" width="824" height="156"></span></a>
</header>
<main class="privacy-page" style="max-width:640px">
  <h1>Excluir conta</h1>
  <p class="meta">Solicite a exclusao da sua conta Recflix. A exclusao e permanente e remove seus dados pessoais e preferencias, conforme a Politica de Privacidade.</p>

  <?php if ($token === ''): ?>
  <div class="admin-card" style="background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-radius:12px;padding:20px">
    <h2 style="margin-top:0">Solicitar exclusao</h2>
    <p>Informe o e-mail da conta. Enviaremos (ou registraremos, em ambiente de desenvolvimento) um link seguro para confirmar a exclusao.</p>
    <div class="field" style="margin:12px 0">
      <label>E-mail da conta</label>
      <input class="input" id="del-email" type="email" placeholder="voce@email.com">
    </div>
    <button class="btn btn-danger" id="del-request" type="button">Solicitar exclusao</button>
    <div id="del-msg" style="margin-top:12px;color:#ccc"></div>
  </div>
  <?php else: ?>
  <div class="admin-card" style="background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-radius:12px;padding:20px">
    <h2 style="margin-top:0">Confirmar exclusao</h2>
    <p>Para confirmar, informe a senha da conta.</p>
    <div class="field" style="margin:12px 0">
      <label>Senha</label>
      <input class="input" id="del-password" type="password" placeholder="Sua senha">
    </div>
    <button class="btn btn-danger" id="del-confirm" type="button">Confirmar exclusao</button>
    <div id="del-msg" style="margin-top:12px;color:#ccc"></div>
  </div>
  <?php endif; ?>

  <div class="notice-box" style="margin-top:20px">
    <strong>Importante: </strong>a exclusao da conta Recflix nao cancela automaticamente uma assinatura cobrada pela Google Play ou pelo Mercado Pago. Cancele a assinatura no respectivo gateway, quando aplicavel.
  </div>
  <p style="margin-top:20px">Canal de contato para duvidas: contato@recflix.com.br.</p>
</main>
<script src="assets/js/api.js?v=20261241"></script>
<script>
(function () {
  const msg = document.getElementById('del-msg');
  const reqBtn = document.getElementById('del-request');
  if (reqBtn) {
    reqBtn.addEventListener('click', async () => {
      const email = document.getElementById('del-email').value.trim();
      reqBtn.disabled = true;
      try {
        const res = await API.post('auth/request-deletion', { email });
        msg.textContent = res.message || 'Solicitacao registrada.';
        if (res.link) {
          const a = document.createElement('a');
          a.href = res.link;
          a.textContent = 'Abrir link de confirmacao (ambiente de desenvolvimento)';
          a.style.display = 'block';
          a.style.marginTop = '8px';
          msg.appendChild(a);
        }
      } catch (err) {
        msg.textContent = err.message;
      } finally {
        reqBtn.disabled = false;
      }
    });
  }
  const confBtn = document.getElementById('del-confirm');
  if (confBtn) {
    confBtn.addEventListener('click', async () => {
      const password = document.getElementById('del-password').value;
      confBtn.disabled = true;
      try {
        const res = await API.post('auth/confirm-deletion', { token: <?php echo json_encode($token); ?>, password });
        msg.textContent = res.message || 'Conta excluida.';
        setTimeout(() => { window.location.href = './'; }, 1500);
      } catch (err) {
        msg.textContent = err.message;
        confBtn.disabled = false;
      }
    });
  }
})();
</script>
</body>
</html>
