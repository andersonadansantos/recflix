/* RECFLIX na TV: recebe o video enviado pelo site. */
(function () {
  const API_URL = 'api.php';
  const POLL_MS = 3000;
  const form = document.getElementById('tv-form');
  const input = document.getElementById('tv-code');
  const errorBox = document.getElementById('tv-error');
  const connectBtn = document.getElementById('tv-connect-btn');
  const stage = document.getElementById('tv-stage');
  const video = document.getElementById('tv-video');
  const titleEl = document.getElementById('tv-title');
  const subEl = document.getElementById('tv-sub');
  const liveEl = document.getElementById('tv-live');
  const bar = document.getElementById('tv-bar');
  const bigPlay = document.getElementById('tv-bigplay');

  let code = '';
  let seq = 0;
  let timer = null;
  let hls = null;
  let stopped = false;
  let hideTimer = null;

  function showError(msg) {
    errorBox.textContent = msg;
    errorBox.classList.add('show');
  }

  function clearError() {
    errorBox.classList.remove('show');
    errorBox.textContent = '';
  }

  function normalize(value) {
    return String(value || '').replace(/\D/g, '').slice(0, 6);
  }

  async function api(action, params) {
    let url = `${API_URL}?action=${encodeURIComponent(action)}`;
    Object.entries(params || {}).forEach(([k, v]) => {
      if (v === undefined || v === null || v === '') return;
      url += `&${encodeURIComponent(k)}=${encodeURIComponent(v)}`;
    });
    const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    let json = null;
    try { json = await res.json(); } catch (e) { /* resposta invalida */ }
    if (!json || json.ok !== true) {
      const message = (json && json.error && json.error.message) || `Sem resposta do servidor (HTTP ${res.status}).`;
      throw new Error(message);
    }
    return json.data;
  }

  function stopPolling() {
    if (timer) clearTimeout(timer);
    timer = null;
  }

  function schedulePoll() {
    stopPolling();
    if (stopped) return;
    timer = setTimeout(poll, POLL_MS);
  }

  async function poll() {
    if (!code || stopped) return;
    try {
      const data = await api('tv/status', { code });
      if (data && data.command && Number(data.command.seq) > seq) {
        play(data.command);
      }
    } catch (err) {
      showError(err.message);
      stopPolling();
      return;
    }
    schedulePoll();
  }

  function destroyPlayer() {
    if (hls) {
      try { hls.destroy(); } catch (e) { /* ignora */ }
      hls = null;
    }
    try { video.pause(); } catch (e) { /* ignora */ }
    video.removeAttribute('src');
    video.load();
  }

  function play(command) {
    seq = Number(command.seq) || seq;
    clearError();
    destroyPlayer();
    titleEl.textContent = command.name || 'RECFLIX';
    subEl.textContent = command.subtitle || 'Enviado pelo site';
    liveEl.style.display = command.live ? 'inline-flex' : 'none';
    stage.classList.add('on');
    stage.setAttribute('aria-hidden', 'false');
    document.body.classList.add('no-scroll');

    const url = command.url;
    const isHls = /\.m3u8($|\?)/i.test(url);
    if (isHls && window.Hls && window.Hls.isSupported()) {
      hls = new window.Hls({ enableWorker: true, lowLatencyMode: false });
      hls.loadSource(url);
      hls.attachMedia(video);
      hls.on(window.Hls.Events.ERROR, (event, body) => {
        if (!body || !body.fatal) return;
        showError('A TV nao conseguiu abrir este video. Verifique o link no site.');
      });
    } else {
      video.src = url;
    }

    if (!command.live && command.position > 5) {
      video.addEventListener('loadedmetadata', () => {
        try { video.currentTime = Number(command.position); } catch (e) { /* ignora */ }
      }, { once: true });
    }

    const start = () => {
      video.play().then(() => {
        bigPlay.classList.remove('on');
      }).catch(() => {
        bigPlay.classList.add('on');
      });
    };
    if (video.readyState >= 1) start();
    else video.addEventListener('loadedmetadata', start, { once: true });

    api('tv/ack', { code, seq }).catch(() => {});
    flashBar();
  }

  function flashBar() {
    bar.classList.remove('hide');
    clearTimeout(hideTimer);
    hideTimer = setTimeout(() => {
      if (!video.paused) bar.classList.add('hide');
    }, 4000);
  }

  function reset() {
    stopped = true;
    stopPolling();
    destroyPlayer();
    stage.classList.remove('on');
    stage.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('no-scroll');
    bigPlay.classList.remove('on');
    code = '';
    input.value = '';
    input.focus();
    stopped = false;
  }

  async function connect(rawCode) {
    const value = normalize(rawCode);
    clearError();
    if (value.length !== 6) {
      showError('Digite os 6 digitos do codigo que aparece no site.');
      return;
    }
    code = value;
    input.value = value;
    connectBtn.disabled = true;
    connectBtn.textContent = 'Conectando...';
    stopPolling();
    stopped = false;
    try {
      const data = await api('tv/status', { code });
      if (data && data.command) play(data.command);
      schedulePoll();
    } catch (err) {
      showError(err.message);
      code = '';
    } finally {
      connectBtn.disabled = false;
      connectBtn.textContent = 'Conectar';
    }
  }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    connect(input.value);
  });

  input.addEventListener('input', () => {
    input.value = normalize(input.value);
  });

  document.getElementById('tv-back').addEventListener('click', reset);
  document.getElementById('tv-full').addEventListener('click', () => {
    if (!document.fullscreenElement) {
      (stage.requestFullscreen || stage.webkitRequestFullscreen || function () {}).call(stage);
    } else {
      (document.exitFullscreen || document.webkitExitFullscreen || function () {}).call(document);
    }
  });
  bigPlay.addEventListener('click', () => {
    video.play().then(() => bigPlay.classList.remove('on')).catch(() => {});
  });
  video.addEventListener('play', flashBar);
  stage.addEventListener('mousemove', flashBar);
  stage.addEventListener('touchstart', flashBar, { passive: true });

  const initial = normalize(new URLSearchParams(location.search).get('code'));
  if (initial.length === 6) connect(initial);
  else input.focus();
})();
