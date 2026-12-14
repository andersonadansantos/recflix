<?php
/**
 * Tela da TV: recebe o video enviado pelo site a partir de um codigo de pareamento.
 * Funciona no navegador de qualquer Smart TV, TV box ou computador ligado a TV.
 */
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>RECFLIX na TV</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#080808">
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="manifest" href="site.webmanifest">
<link rel="stylesheet" href="assets/css/app.css?v=20261284">
<style>
  .tv-page { min-height: 100vh; min-height: 100svh; display: flex; flex-direction: column; background: radial-gradient(ellipse at 50% 0%, #1a0b0c 0%, #080808 62%); }
  .tv-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 22px 4vw; }
  .tv-head .brand-logo { height: clamp(26px, 3vw, 34px); width: auto; }
  .tv-main { flex: 1; display: grid; place-items: center; padding: 10px 4vw 34px; }
  .tv-card { width: min(520px, 100%); background: rgba(18, 18, 18, .92); border: 1px solid var(--line); border-radius: 20px; padding: 34px; text-align: center; box-shadow: var(--shadow); }
  .tv-card h1 { margin: 0 0 8px; font-size: 27px; letter-spacing: -.02em; }
  .tv-card p { color: var(--muted); margin: 0 0 20px; font-size: 14.5px; line-height: 1.55; }
  .tv-code-input { width: 100%; text-align: center; font-size: 30px; font-weight: 800; letter-spacing: .3em; padding: 14px 10px; border-radius: 12px; border: 1px solid rgba(255, 255, 255, .16); background: #1b1b1b; color: #fff; }
  .tv-code-input:focus { outline: none; border-color: var(--red); }
  .tv-code-note { margin: 12px 0 0; font-size: 12.5px; color: var(--muted-2); }
  .tv-error { display: none; margin: 0 0 16px; padding: 10px 12px; border-radius: 8px; font-size: 13px; background: rgba(229, 9, 20, .14); border: 1px solid rgba(229, 9, 20, .45); color: #ffb3b7; }
  .tv-error.show { display: block; }
  .tv-stage { position: fixed; inset: 0; background: #000; display: none; }
  .tv-stage.on { display: block; }
  .tv-stage video { width: 100%; height: 100%; object-fit: contain; background: #000; }
  .tv-bar { position: absolute; top: 0; left: 0; right: 0; display: flex; align-items: center; gap: 14px; padding: 16px 20px; background: linear-gradient(180deg, rgba(0, 0, 0, .82), transparent); transition: opacity .3s; }
  .tv-bar.hide { opacity: 0; pointer-events: none; }
  .tv-bar .txt { min-width: 0; }
  .tv-bar strong { display: block; font-size: 16px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .tv-bar small { color: #bbb; font-size: 12.5px; }
  .tv-bar .grow { flex: 1; }
  .tv-chip { display: inline-flex; align-items: center; gap: 7px; font-size: 11px; letter-spacing: .1em; font-weight: 800; background: rgba(229, 9, 20, .9); border-radius: 4px; padding: 4px 9px; }
  .tv-bigplay { position: absolute; inset: 0; display: none; place-items: center; background: rgba(0, 0, 0, .55); border: 0; color: #fff; }
  .tv-bigplay.on { display: grid; }
  .tv-bigplay span { width: 92px; height: 92px; border-radius: 50%; border: 2px solid rgba(255, 255, 255, .85); background: rgba(0, 0, 0, .45); display: grid; place-items: center; }
  .tv-bigplay svg { width: 38px; height: 38px; margin-left: 5px; }

  /* TV Full HD: tela grande, lida a distancia */
  @media (min-width: 1600px) and (min-aspect-ratio: 16/9) {
    .tv-head { padding: 3vh 4vw; }
    .tv-head .brand-logo { height: 46px; }
    .tv-head .muted { font-size: 18px !important; }
    .tv-card { width: min(760px, 90vw); padding: 56px 60px; border-radius: 26px; }
    .tv-card h1 { font-size: 46px; margin-bottom: 14px; }
    .tv-card p { font-size: 20px; line-height: 1.5; margin-bottom: 26px; }
    .tv-code-input { font-size: 50px; padding: 22px 14px; letter-spacing: .34em; }
    .tv-code-note { font-size: 17px; margin-top: 16px; }
    .tv-card .btn { font-size: 22px; padding: 20px 34px; }
    .tv-error { font-size: 18px; padding: 14px 16px; }
    .tv-bar { padding: 26px 34px; gap: 20px; }
    .tv-bar strong { font-size: 24px; }
    .tv-bar small { font-size: 18px; }
    .tv-chip { font-size: 15px; padding: 6px 12px; }
    .tv-bar .icon-btn { width: 54px; height: 54px; }
    .tv-bar .icon-btn svg { width: 28px; height: 28px; }
    .tv-bigplay span { width: 140px; height: 140px; }
    .tv-bigplay svg { width: 58px; height: 58px; }
  }
</style>
</head>
<body>
<div class="tv-page">
  <header class="tv-head">
    <a class="brand" href="./"><img class="brand-logo" src="assets/img/recflix.webp" alt="RECFLIX" width="824" height="156"></a>
    <span class="muted" style="color:#8c8c8c;font-size:12.5px">Espelhamento pela TV</span>
  </header>

  <main class="tv-main">
    <section class="tv-card" id="tv-connect">
      <h1>Conectar na TV</h1>
      <p>No celular ou computador, abra o RECFLIX, toque em <strong>Espelhar para TV</strong> e digite aqui o codigo de 6 digitos.</p>
      <div class="tv-error" id="tv-error" role="alert"></div>
      <form id="tv-form" novalidate>
        <input class="tv-code-input" id="tv-code" inputmode="numeric" autocomplete="off" maxlength="6" placeholder="000000" aria-label="Codigo da TV">
        <p class="tv-code-note">O codigo aparece no site e vale por 2 horas.</p>
        <button class="btn btn-primary btn-block btn-lg" type="submit" id="tv-connect-btn" style="margin-top:18px">Conectar</button>
      </form>
    </section>
  </main>
</div>

<div class="tv-stage" id="tv-stage" aria-hidden="true">
  <video id="tv-video" playsinline controls></video>
  <div class="tv-bar" id="tv-bar">
    <button class="icon-btn" type="button" id="tv-back" aria-label="Trocar codigo" title="Trocar codigo">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>
    <div class="txt">
      <strong id="tv-title">RECFLIX</strong>
      <small id="tv-sub">Conectado</small>
    </div>
    <span class="grow"></span>
    <span class="tv-chip" id="tv-live" style="display:none"><span style="width:7px;height:7px;border-radius:50%;background:#fff"></span> AO VIVO</span>
    <button class="icon-btn" type="button" id="tv-full" aria-label="Tela cheia" title="Tela cheia">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>
  </div>
  <button class="tv-bigplay" type="button" id="tv-bigplay" aria-label="Reproduzir">
    <span><svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></span>
  </button>
</div>

<script src="https://cdn.jsdelivr.net/npm/hls.js@1.5.17/dist/hls.min.js" defer></script>
<script src="assets/js/tv.js?v=20261262" defer></script>
<script>
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('sw.js').catch(() => {});
  });
}
</script>
</body>
</html>
