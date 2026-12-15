/* Sistema de descoberta e conexao com TVs e dispositivos compativeis.
   Usa a API de Cast do Chrome (google cast sender) para listar/conectar,
   com fallback para Remote Playback, Presentation API e tutorial. */
const CastTV = (() => {
  const CAST_SRC = 'https://www.gstatic.com/cv/js/sender/v1/cast_sender.js?loadCastFramework=1';
  const RECENT_KEY = 'recflix_cast_recent';
  const MAX_RECENT = 8;

  const state = {
    detecting: false,
    castState: 'UNKNOWN', // NO_DEVICES_AVAILABLE | NOT_CONNECTED | CONNECTING | CONNECTED | UNAVAILABLE | INSECURE
    session: null,
    deviceName: null,
    remoteAvailable: false,
    recent: [],
  };

  let listenersAttached = false;
  let modalOpen = false;
  let containerRef = null;

  /* ---------- Helpers de video ---------- */
  function currentVideo() {
    const list = Array.from(document.querySelectorAll('video'));
    return list.find((v) => !v.paused && !v.ended) || list[0] || null;
  }

  /* ---------- Cast SDK ---------- */
  function isInsecureOrigin() {
    const host = location.hostname;
    const local = host === 'localhost' || host === '127.0.0.1' || host === '::1';
    return !local && !window.isSecureContext;
  }

  function castReady() {
    return !!(window.cast && window.cast.framework && window.chrome && window.chrome.cast);
  }

  function loadCastSdk() {
    return new Promise((resolve) => {
      const existing = document.getElementById('cast-sender');
      if (existing) {
        existing.addEventListener('load', () => resolve(true), { once: true });
        existing.addEventListener('error', () => resolve(false), { once: true });
        if (existing.dataset.done === '1') resolve(true);
        return;
      }
      const script = document.createElement('script');
      script.id = 'cast-sender';
      script.src = CAST_SRC;
      script.async = true;
      script.addEventListener('load', () => { script.dataset.done = '1'; resolve(true); }, { once: true });
      script.addEventListener('error', () => resolve(false), { once: true });
      document.head.appendChild(script);
    });
  }

  function waitCastReady(ms) {
    if (castReady()) return Promise.resolve(true);
    return new Promise((resolve) => {
      const start = Date.now();
      const tick = () => {
        if (castReady()) return resolve(true);
        if (Date.now() - start > ms) return resolve(false);
        setTimeout(tick, 200);
      };
      tick();
    });
  }

  function currentDeviceName() {
    const s = state.session || (castReady() ? cast.framework.CastContext.getInstance().getCurrentSession() : null);
    if (!s) return null;
    try {
      if (typeof s.getCastDevice === 'function') {
        const d = s.getCastDevice();
        if (d && d.friendlyName) return d.friendlyName;
      }
    } catch (e) { /* ignore */ }
    return s.deviceFriendlyName || s.receiverFriendlyName || null;
  }

  function ensureListeners(ctx) {
    if (listenersAttached) return;
    listenersAttached = true;
    const update = () => {
      try { state.castState = ctx.getCastState(); } catch (e) { /* ignore */ }
      state.session = ctx.getCurrentSession();
      const name = currentDeviceName();
      if (name) { state.deviceName = name; addRecent(name); }
      else if (state.castState !== 'CONNECTED') state.deviceName = null;
      renderIfOpen();
    };
    try {
      ctx.addEventListener(cast.framework.CastContextEventType.CAST_STATE_CHANGED, update);
      ctx.addEventListener(cast.framework.CastContextEventType.SESSION_STATE_CHANGED, update);
    } catch (e) { /* ignore */ }
  }

  function initCastContext() {
    if (!castReady()) return null;
    const ctx = cast.framework.CastContext.getInstance();
    try {
      ctx.setOptions({
        receiverApplicationId: chrome.cast.media.DEFAULT_MEDIA_RECEIVER_APP_ID,
        autoJoinPolicy: chrome.cast.AutoJoinPolicy.ORIGIN_SCOPED,
        androidReceiverCompatible: true,
      });
    } catch (e) { /* ignore */ }
    ensureListeners(ctx);
    return ctx;
  }

  /* ---------- Dispositivos recentes ---------- */
  function loadRecent() {
    try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]') || []; } catch (e) { return []; }
  }
  function saveRecent(list) {
    try { localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, MAX_RECENT))); } catch (e) { /* ignore */ }
  }
  function addRecent(name) {
    if (!name) return;
    const list = loadRecent().filter((n) => n !== name);
    list.unshift(name);
    saveRecent(list);
    state.recent = list;
  }
  function removeRecent(name) {
    const list = loadRecent().filter((n) => n !== name);
    saveRecent(list);
    state.recent = list;
    renderIfOpen();
  }
  function clearRecent() {
    saveRecent([]);
    state.recent = [];
    renderIfOpen();
  }

  /* ---------- Conectar / desconectar ---------- */
  async function connect() {
    if (isInsecureOrigin()) {
      state.castState = 'INSECURE';
      renderIfOpen();
      return null;
    }
    if (!castReady()) {
      const ok = await loadCastSdk();
      if (!ok || !(await waitCastReady(5000))) {
        state.castState = 'UNAVAILABLE';
        renderIfOpen();
        return null;
      }
    }
    const ctx = initCastContext();
    if (!ctx) {
      state.castState = 'UNAVAILABLE';
      renderIfOpen();
      return null;
    }
    state.castState = ctx.getCastState();
    renderIfOpen();
    try {
      await ctx.requestSession();
    } catch (err) {
      // cancelamento do usuario nao e erro
      if (err && err !== 'cancel' && !(err && err.code === 'cancel')) {
        try { toast('Nao foi possivel conectar ao dispositivo.', 'error'); } catch (e) { /* ignore */ }
      }
      renderIfOpen();
      return null;
    }
    const session = ctx.getCurrentSession();
    state.session = session;
    try { state.castState = ctx.getCastState(); } catch (e) { /* ignore */ }
    const name = currentDeviceName();
    if (name) { state.deviceName = name; addRecent(name); }
    renderIfOpen();
    try { toast('Conectado. Transmitindo para a TV.'); } catch (e) { /* ignore */ }
    return session;
  }

  function disconnect() {
    const ctx = castReady() ? cast.framework.CastContext.getInstance() : null;
    const session = state.session || (ctx ? ctx.getCurrentSession() : null);
    if (session) {
      try { session.endSession(true); } catch (e) { /* ignore */ }
    } else if (ctx) {
      try { ctx.endCurrentSession(true); } catch (e) { /* ignore */ }
    }
    state.session = null;
    state.deviceName = null;
    try { if (ctx) state.castState = ctx.getCastState(); } catch (e) { /* ignore */ }
    renderIfOpen();
    try { toast('Transmissao encerrada.', 'info'); } catch (e) { /* ignore */ }
  }

  function currentSession() {
    if (state.session) return state.session;
    if (!castReady()) return null;
    try { return cast.framework.CastContext.getInstance().getCurrentSession(); } catch (e) { return null; }
  }

  /* ---------- Fallbacks ---------- */
  async function viaRemotePlayback() {
    const video = currentVideo();
    if (!video || !video.remote || typeof video.remote.prompt !== 'function') return 'none';
    try {
      await video.remote.prompt();
      return 'ok';
    } catch (err) {
      const name = (err && err.name) || '';
      if (name === 'AbortError') return 'cancel';
      return 'none';
    }
  }

  async function viaPresentation() {
    if (!navigator.presentation || typeof window.PresentationRequest !== 'function') return 'none';
    try {
      const request = new PresentationRequest([location.href]);
      navigator.presentation.defaultRequest = request;
      await request.start();
      return 'ok';
    } catch (err) {
      const name = (err && err.name) || '';
      if (name === 'AbortError') return 'cancel';
      return 'none';
    }
  }

  function showHelp() {
    if (typeof modal !== 'function' || typeof el !== 'function') {
      if (typeof toast === 'function') toast('Use o espelhamento do seu celular.', 'info');
      return;
    }
    const isIOS = /iphone|ipad|ipod/i.test(navigator.userAgent || '')
      || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const steps = {
      android: [
        'Puxe a barra de notificacoes de cima para baixo.',
        'Toque em "Smart View", "Transmitir" ou "Espelhar tela".',
        'Escolha a sua TV na lista.',
      ],
      ios: [
        'Abra o Centro de Controle (deslize do canto superior direito).',
        'Toque em "Espelhamento de Tela".',
        'Escolha a sua TV na lista.',
      ],
    };
    const list = el('ol', { class: 'tv-help-steps' });
    const fill = (key) => list.replaceChildren(...steps[key].map((t) => el('li', { text: t })));
    const bAndroid = el('button', { type: 'button', text: 'Android' });
    const bIOS = el('button', { type: 'button', text: 'iPhone / iPad' });
    const tabs = el('div', { class: 'gate-tabs' }, bAndroid, bIOS);
    const set = (key) => {
      bAndroid.classList.toggle('active', key === 'android');
      bIOS.classList.toggle('active', key === 'ios');
      fill(key);
    };
    bAndroid.addEventListener('click', () => set('android'));
    bIOS.addEventListener('click', () => set('ios'));
    set(isIOS ? 'ios' : 'android');
    modal({
      title: 'Espelhar na TV',
      text: 'O navegador nao abriu o espelhamento sozinho. Faca pelo proprio celular:',
      body: el('div', {}, tabs, list),
      actions: [{ label: 'Fechar', variant: 'btn-primary' }],
    });
  }

  /* ---------- Render do modal ---------- */
  function renderIfOpen() {
    if (!modalOpen || !containerRef) return;
    renderContainer(containerRef);
  }

  function renderContainer(c) {
    if (!c) return;
    clear(c);
    state.recent = loadRecent();

    // Introducao
    c.appendChild(el('p', { class: 'cast-intro', text: 'Encontre TVs e dispositivos compativeis na mesma rede Wi-Fi e transmita o conteudo.' }));

    // Status do Cast (Chrome)
    const statusCard = el('div', { class: 'cast-status-card' });
    if (isInsecureOrigin()) {
      statusCard.appendChild(el('div', { class: 'cast-status-row warn' },
        el('strong', { text: 'Chromecast bloqueado' }),
        el('span', { text: 'O Chrome bloqueia o Chromecast em paginas abertas por http. Abra o site em https:// ou em http://localhost.' })));
    } else if (state.detecting) {
      statusCard.appendChild(el('div', { class: 'cast-status-row' },
        el('span', { html: '<span class="spinner sm" aria-hidden="true"></span>' }),
        el('span', { text: 'Procurando dispositivos compativeis...' })));
    } else if (state.castState === 'CONNECTED' || state.deviceName) {
      statusCard.appendChild(el('div', { class: 'cast-status-row ok' },
        el('strong', { text: 'Conectado' }),
        el('span', { text: state.deviceName || 'Dispositivo conectado' })));
    } else if (state.castState === 'NO_DEVICES_AVAILABLE') {
      statusCard.appendChild(el('div', { class: 'cast-status-row warn' },
        el('strong', { text: 'Nenhum dispositivo encontrado' }),
        el('span', { text: 'Confira se a TV esta ligada e na mesma rede Wi-Fi. O Chrome lista dispositivos Chromecast compativeis.' })));
    } else if (state.castState === 'UNAVAILABLE') {
      statusCard.appendChild(el('div', { class: 'cast-status-row warn' },
        el('strong', { text: 'Cast indisponivel' }),
        el('span', { text: 'Atualize o Chrome e confira a conexao.' })));
    } else {
      statusCard.appendChild(el('div', { class: 'cast-status-row' },
        el('strong', { text: 'Pronto para buscar' }),
        el('span', { text: 'Toque em "Buscar dispositivos" para abrir a lista do Chrome.' })));
    }
    c.appendChild(statusCard);

    // Acoes principais
    const actions = el('div', { class: 'cast-actions' });
    const connectBtn = el('button', {
      class: 'btn btn-primary btn-block',
      type: 'button',
      text: state.castState === 'CONNECTED' ? 'Conectar a outro dispositivo' : 'Buscar dispositivos',
      onclick: async () => {
        connectBtn.disabled = true;
        connectBtn.textContent = 'Abrindo...';
        await connect();
        connectBtn.disabled = false;
        connectBtn.textContent = state.castState === 'CONNECTED' ? 'Conectar a outro dispositivo' : 'Buscar dispositivos';
      },
    });
    actions.appendChild(connectBtn);
    if (state.castState === 'CONNECTED' || state.deviceName) {
      const discBtn = el('button', {
        class: 'btn btn-ghost btn-block',
        type: 'button',
        text: 'Encerrar transmissao',
        onclick: () => disconnect(),
      });
      actions.appendChild(discBtn);
    }
    c.appendChild(actions);

    // Dispositivos recentes
    if (state.recent.length) {
      c.appendChild(el('h4', { class: 'cast-section-title', text: 'Usados recentemente' }));
      const recentList = el('ul', { class: 'cast-device-list' });
      state.recent.forEach((name) => {
        const item = el('li', { class: 'cast-device-item' },
          el('span', { class: 'cast-device-name', text: name }),
          el('button', {
            class: 'btn btn-ghost btn-sm',
            type: 'button',
            text: 'Conectar',
            onclick: async () => { await connect(); },
          }),
          el('button', {
            class: 'cast-remove',
            type: 'button',
            'aria-label': 'Remover',
            text: '×',
            onclick: () => removeRecent(name),
          }),
        );
        recentList.appendChild(item);
      });
      c.appendChild(recentList);
      const clearBtn = el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Limpar historico', onclick: () => clearRecent() });
      c.appendChild(clearBtn);
    }

    // Remote Playback
    c.appendChild(el('h4', { class: 'cast-section-title', text: 'Reproducao remota (navegador)' }));
    const rpRow = el('div', { class: 'cast-row' });
    if (state.remoteAvailable) {
      rpRow.appendChild(el('span', { text: 'Dispositivos de reproducao remota disponiveis neste navegador.' }));
      const rpBtn = el('button', { class: 'btn btn-outline btn-sm', type: 'button', text: 'Abrir seletor', onclick: async () => {
        const r = await viaRemotePlayback();
        if (r === 'none') toast('Nenhum dispositivo de reproducao remota disponivel.', 'info');
      } });
      rpRow.appendChild(rpBtn);
    } else {
      rpRow.appendChild(el('span', { text: 'Nenhum alvo de reproducao remota detectado pelo navegador.' }));
    }
    c.appendChild(rpRow);

    // Presentation API (Android)
    c.appendChild(el('h4', { class: 'cast-section-title', text: 'Espelhamento de tela' }));
    const presRow = el('div', { class: 'cast-row' });
    const presBtn = el('button', { class: 'btn btn-outline btn-sm', type: 'button', text: 'Tentar espelhamento (Android)', onclick: async () => {
      const r = await viaPresentation();
      if (r === 'none') toast('Espelhamento automatico nao disponivel neste navegador.', 'info');
    } });
    presRow.appendChild(presBtn);
    c.appendChild(presRow);

    // Tutorial
    c.appendChild(el('details', { class: 'cast-tutorial' },
      el('summary', { text: 'Como espelhar pelo celular (Android e iPhone)' }),
    ));
    // build tutorial content lazily
    const details = c.lastChild;
    const isIOS = /iphone|ipad|ipod/i.test(navigator.userAgent || '')
      || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const steps = {
      android: ['Puxe a barra de notificacoes de cima para baixo.', 'Toque em "Smart View", "Transmitir" ou "Espelhar tela".', 'Escolha a sua TV na lista.'],
      ios: ['Abra o Centro de Controle (deslize do canto superior direito).', 'Toque em "Espelhamento de Tela".', 'Escolha a sua TV na lista.'],
    };
    const list = el('ol', { class: 'tv-help-steps' });
    const fill = (key) => list.replaceChildren(...steps[key].map((t) => el('li', { text: t })));
    const bA = el('button', { type: 'button', text: 'Android' });
    const bI = el('button', { type: 'button', text: 'iPhone / iPad' });
    const tabs = el('div', { class: 'gate-tabs' }, bA, bI);
    const set = (key) => { bA.classList.toggle('active', key === 'android'); bI.classList.toggle('active', key === 'ios'); fill(key); };
    bA.addEventListener('click', () => set('android'));
    bI.addEventListener('click', () => set('ios'));
    set(isIOS ? 'ios' : 'android');
    const body = el('div', { style: 'margin-top:8px' }, tabs, list);
    details.appendChild(body);

    // Requisitos
    c.appendChild(el('p', { class: 'cast-req', text: 'Requisitos: Chrome atualizado, TV e computador/celular na mesma rede Wi-Fi, e site aberto em HTTPS (ou localhost).' }));
  }

  /* ---------- Bootstrap de deteccao ---------- */
  async function bootstrapDetection() {
    state.detecting = true;
    renderIfOpen();
    // Remote playback availability
    const video = currentVideo();
    if (video && video.remote && typeof video.remote.watchAvailability === 'function') {
      try {
        video.remote.watchAvailability((available) => {
          state.remoteAvailable = !!available;
          renderIfOpen();
        });
      } catch (e) { /* ignore */ }
    }
    if (isInsecureOrigin()) {
      state.castState = 'INSECURE';
      state.detecting = false;
      renderIfOpen();
      return;
    }
    const ok = await loadCastSdk();
    if (!ok || !(await waitCastReady(4000))) {
      state.castState = 'UNAVAILABLE';
      state.detecting = false;
      renderIfOpen();
      return;
    }
    const ctx = initCastContext();
    if (!ctx) {
      state.castState = 'UNAVAILABLE';
      state.detecting = false;
      renderIfOpen();
      return;
    }
    try { state.castState = ctx.getCastState(); } catch (e) { state.castState = 'UNKNOWN'; }
    state.session = ctx.getCurrentSession();
    const name = currentDeviceName();
    if (name) { state.deviceName = name; addRecent(name); }
    state.detecting = false;
    renderIfOpen();
  }

  /* ---------- API publica ---------- */
  async function open() {
    state.recent = loadRecent();
    state.remoteAvailable = false;
    state.detecting = false;
    modalOpen = true;
    const container = el('div', { class: 'cast-discover' });
    containerRef = container;
    renderContainer(container);
    const m = modal({
      title: 'Transmitir para a TV',
      body: container,
      actions: [{ label: 'Fechar', variant: 'btn-ghost' }],
      onClose: () => { modalOpen = false; containerRef = null; },
    });
    // bootstrap detection after modal shown
    setTimeout(() => { bootstrapDetection(); }, 50);
  }

  return {
    open,
    connect,
    disconnect,
    currentSession,
    isInsecureOrigin,
    castReady,
    loadCastSdk,
    waitCastReady,
    viaRemotePlayback,
    viaPresentation,
    showHelp,
  };
})();
