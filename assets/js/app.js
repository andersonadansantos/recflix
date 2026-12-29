/* RECFLIX - aplicacao do usuario final */
const App = (() => {
  function readTvPref() {
    try { return localStorage.getItem('recflix_tv'); } catch (e) { return null; }
  }

  /** Detecta TVs por UA, APIs do fabricante e caracteristicas do dispositivo. */
  function detectTvMode() {
    try {
      const ua = navigator.userAgent || '';
      if (/(smart-?tv|smarttv|tizen|web0s|webos|netcast|hbbtv|android\s*tv|googletv|google\s*tv|bravia|viera|aquos|hisense|roku|appletv|firetv|crkey|aft[bmst]|dlnatv|opera\s*tv|vidaa)/i.test(ua)) {
        return true;
      }
      if (window.tizen || window.webOS || window.webOSSystem || window.hbbtv || window.AndroidTV) {
        return true;
      }
      const platform = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || '';
      const big = Math.min(screen.width, screen.height) >= 720 && screen.width >= 1200;
      const noHover = window.matchMedia && matchMedia('(hover: none)').matches && matchMedia('(pointer: coarse)').matches;
      if (big && noHover && /tv|android/i.test(platform)) {
        return true;
      }
      // TV Full HD: tela grande (1920x1080 ou mais) sem mouse nem toque preciso.
      const noFinePointer = window.matchMedia ? !matchMedia('(any-pointer: fine)').matches : true;
      const fullHd = screen.width >= 1600 && screen.height >= 800;
      if (fullHd && noFinePointer) {
        return true;
      }
    } catch (e) { /* ambiente sem APIs de TV */ }
    return false;
  }

  const storedTv = readTvPref();
  const autoTv = storedTv === null && detectTvMode();

  const State = {
    user: null,
    profiles: [],
    profile: null,
    csrf: '',
    siteName: 'RECFLIX',
    dev: false,
    maxProfiles: 5,
    heroTimer: null,
    searchTimer: null,
    liveQueue: null,
    resetToken: null,
    profilesManage: false,
    tvMode: storedTv === '1' || autoTv,
    tvAuto: autoTv,
    lastFocusKey: null,
    lastEpisodeKey: null,
    plan: null,
    isPaid: false,
    showAds: true,
    pendingPlan: null,
    pendingAction: null,
    turnstileSiteKey: '0x4AAAAAAGrN45WED5EHQxEK',
    turnstileRequired: true,
    googleClientId: '',
    googleLogin: false,
    facebookLogin: false,
    facebookAppId: '',
    ads: null,
  };
  const app = document.getElementById('app');
  const bootScreen = document.getElementById('boot');

  function applySession(s) {
    State.user = s.authenticated ? s.user : null;
    State.profiles = s.profiles || [];
    State.profile = s.profile || null;
    State.csrf = s.csrf || '';
    State.siteName = s.site_name || 'RECFLIX';
    State.dev = !!s.dev;
    State.maxProfiles = s.max_profiles || 5;
    State.plan = s.plan || null;
    State.isPaid = !!s.is_paid;
    State.showAds = s.show_ads !== false;
    State.pendingPlan = s.pending_plan || null;
    State.turnstileSiteKey = s.turnstile_site_key || State.turnstileSiteKey;
    State.turnstileRequired = s.turnstile_required !== false;
    State.googleClientId = s.google_client_id || '';
    State.googleLogin = !!s.google_login && !!State.googleClientId;
    State.facebookLogin = !!s.facebook_login;
    State.facebookAppId = s.facebook_app_id || '';
    API.setCsrf(State.csrf);
    document.title = `${State.siteName} — Filmes, séries e TV ao vivo`;
    syncFooterAd();
  }

  /** App Android: avisa o nativo para reassociar o token FCM ao usuario logado. */
  function syncNativePushToken() {
    try {
      if (window.RecflixNative && typeof window.RecflixNative.syncPushToken === 'function') {
        window.RecflixNative.syncPushToken();
      }
    } catch (e) { /* navegador sem ponte nativa */ }
  }

  async function refreshSession() {
    const s = await API.get('auth/status');
    applySession(s);
    return s;
  }

  function go(path) {
    if (location.hash === `#${path}`) {
      route();
    } else {
      location.hash = `#${path}`;
    }
  }

  function cleanup() {
    if (State.heroTimer) clearInterval(State.heroTimer);
    State.heroTimer = null;
    State.liveQueue = null;
    closeProfileMenu();
    // Fecha qualquer modal aberto ao navegar (ex.: modal de login apos login social).
    const modalRoot = document.getElementById('modal-root');
    if (modalRoot) modalRoot.innerHTML = '';
    document.body.classList.toggle('tv-mode', State.tvMode);
  }

  /* ================= Boot e rotas ================= */
  const BRAND_SRC = 'assets/img/recflix-logo.webp?v=20261357';
  function brandLogo() {
    return el('span', { class: 'brand-logo' },
      el('img', { src: BRAND_SRC, alt: 'RECFLIX', width: '824', height: '156', decoding: 'async' }));
  }

  async function boot() {
    try {
      const params = new URLSearchParams(location.search);
      if (params.get('reset')) State.resetToken = params.get('reset');
      await refreshSession();
      loadFacebookSdk();
      await loadAds();
      // Aviso informativo de cookies: aparece uma vez por navegador.
      if (adConsent() === '') showConsentBar();
      document.body.classList.toggle('tv-mode', State.tvMode);
      app.classList.remove('hidden');
      const fbHandled = await handleFacebookReturn();
      const ggHandled = await handleGoogleReturn();
      if (!fbHandled && !ggHandled) await route();
      // Mantem o loader ate a primeira tela terminar de carregar.
      bootScreen.classList.add('hidden');
    } catch (err) {
      bootScreen.innerHTML = '';
      bootScreen.append(el('div', { class: 'brand' }, brandLogo()),
        el('p', { style: 'color:#b3b3b3;max-width:420px;text-align:center;line-height:1.6', text: 'Nao foi possivel conectar ao servidor. Verifique se o banco de dados esta ativo e recarregue a pagina.' }),
        el('button', { class: 'btn btn-primary', text: 'Tentar novamente', onclick: () => location.reload() }));
    }
  }

  /* ================= Consentimento de anuncios ================= */
  const CONSENT_KEY = 'recflix-ad-consent';

  function adConsent() {
    try { return localStorage.getItem(CONSENT_KEY) || ''; } catch (e) { return ''; }
  }

  function saveAdConsent(value) {
    try { localStorage.setItem(CONSENT_KEY, value); } catch (e) { /* ignora */ }
    const bar = document.querySelector('.consent-bar');
    if (bar) bar.remove();
  }

  function showConsentBar() {
    if (document.querySelector('.consent-bar')) return;
    const ok = el('button', { class: 'btn btn-primary', type: 'button', text: 'Entendi' });
    const bar = el('div', { class: 'consent-bar', role: 'dialog', 'aria-label': 'Aviso de cookies' },
      el('p', {}, 'Usamos cookies para manter sua sessao ativa e o site funcionando. Ao continuar navegando, voce concorda com esse uso. Detalhes na ',
        el('a', { href: 'politica-de-privacidade', text: 'Politica de Privacidade' }), '.'),
      el('div', { class: 'consent-actions' }, ok));
    ok.addEventListener('click', () => saveAdConsent('accepted'));
    document.body.appendChild(bar);
  }

  /* ================= Anuncios (Google AdSense) ================= */
  // Workaround: Adsterra nao serve anuncios para Android Chrome por User-Agent.
  // Sobrescreve navigator.userAgent para enganar o script do Adsterra.
  try {
    if (/Android/i.test(navigator.userAgent) && /Chrome/i.test(navigator.userAgent)) {
      const ua = navigator.userAgent.replace(/Android[^)]*\)/, 'iPhone; CPU iPhone OS 17_0 like Mac OS X)');
      Object.defineProperty(navigator, 'userAgent', { get: () => ua, configurable: true });
      Object.defineProperty(navigator, 'platform', { get: () => 'iPhone', configurable: true });
      Object.defineProperty(navigator, 'vendor', { get: () => 'Apple Computer, Inc.', configurable: true });
    }
  } catch (e) { /* ignora */ }
  async function loadAds() {
    try {
      const cfg = await API.get('ads/config');
      State.adsConfig = cfg && cfg.enabled ? cfg : null;
    } catch (e) {
      State.adsConfig = null;
    }
    State.ads = State.adsConfig;
    syncFooterAd();
  }

  /* ================= Banner horizontal do rodape ================= */
  const FOOTER_AD_ID = 'footer-ad';
  let footerAdInjected = false;
  let footerAdBlocked = false;
  let footerAdCurrentCode = '';

  function isAndroidChrome() {
    const ua = navigator.userAgent || '';
    return /Android/i.test(ua) && /Chrome/i.test(ua) && !/Edge|OPR|SamsungBrowser/i.test(ua);
  }

  function isMobileOrTablet() {
    return (window.innerWidth || document.documentElement.clientWidth || 0) <= 1024;
  }

  function footerAdCode(ignoreBlocked) {
    const cfg = State.adsConfig;
    if (!cfg || !cfg.enabled || !State.showAds) return '';
    const provider = String(cfg.provider || 'hilltopads');
    let code = '';
    if (isAndroidChrome() && provider === 'adsterra') {
      code = String(cfg.adsense_footer_code || '').trim();
    } else if (provider === 'adsense') {
      code = String(cfg.adsense_footer_code || '').trim();
    } else if (provider === 'hilltopads') {
      if (isMobileOrTablet() && String(cfg.hilltopads_mobile_banner_code || '').trim()) {
        code = String(cfg.hilltopads_mobile_banner_code || '').trim();
      } else {
        code = String(cfg.hilltopads_footer_code || '').trim();
      }
    } else {
      code = String(cfg.adsterra_footer_code || '').trim();
    }
    if (footerAdBlocked && !ignoreBlocked && footerAdCurrentCode && footerAdCurrentCode === code) return '';
    return code;
  }

  /** Confere se o anuncio ja recebeu conteudo (iframe do Adsterra ou ins do AdSense). */
  function footerAdHasAd(container) {
    if (!container) return false;
    const frame = container.querySelector('iframe');
    if (frame) {
      try {
        const doc = frame.contentDocument;
        if (!doc) return true;
        return !!(doc.querySelector('img, a, iframe, ins') || (doc.body && doc.body.textContent.trim()));
      } catch (e) {
        return true;
      }
    }
    const ins = container.querySelector('ins.adsbygoogle');
    if (ins) {
      // AdSense pode demorar para preencher; mantem o espaco enquanto o <ins> existir.
      return true;
    }
    return false;
  }

  /** Insere o codigo do banner e executa os scripts dentro do proprio bloco. */
  function injectFooterAd(container, code) {
    code = String(code || '');
    const tmp = document.createElement('div');
    tmp.innerHTML = code;
    const scripts = Array.from(tmp.querySelectorAll('script'));
    scripts.forEach((s) => s.remove());
    // Extrai o atOptions inline e define window.atOptions ANTES de injetar os scripts externos.
    scripts.forEach((s) => {
      const txt = s.textContent || '';
      const m = txt.match(/atOptions\s*=\s*(\{[\s\S]*?\})\s*;?/);
      if (m) {
        try { window.atOptions = (new Function('return ' + m[1]))(); } catch (e) { /* ignora */ }
      }
    });
    container.insertAdjacentHTML('beforeend', tmp.innerHTML);
    scripts.forEach((old) => {
      const s = document.createElement('script');
      Array.from(old.attributes).forEach((a) => s.setAttribute(a.name, a.value));
      s.text = (old.text || '').replace(/\batOptions\b/g, 'window.atOptions');
      s.async = false;
      container.appendChild(s);
    });
  }

  /** Reduz o banner se ele for mais largo que a tela (ex.: banner 468px no celular). */
  function fitFooterAd() {
    const slot = document.getElementById(FOOTER_AD_ID);
    if (!slot) return;
    const box = slot.querySelector('.footer-ad-box');
    if (!box) return;
    box.style.transform = '';
    box.style.marginBottom = '';
    const avail = Math.min(window.innerWidth - 16, slot.clientWidth - 8);
    const content = box.querySelector('.footer-ad-body');
    if (!content) return;
    const width = content.scrollWidth;
    if (width > avail && avail > 0) {
      const scale = avail / width;
      box.style.transform = `scale(${scale})`;
      box.style.transformOrigin = 'bottom center';
      box.style.marginBottom = `-${Math.ceil(content.scrollHeight * (1 - scale))}px`;
    }
  }

  function syncFooterAd() {
    if (typeof document === 'undefined' || !document.body) return;
    const intendedCode = footerAdCode(true);
    // Se o codigo mudou (ex.: troca de plataforma), limpa o bloqueio anterior.
    if (footerAdCurrentCode && footerAdCurrentCode !== intendedCode) {
      footerAdBlocked = false;
    }
    const code = footerAdCode();
    let slot = document.getElementById(FOOTER_AD_ID);
    if (!code) {
      if (slot) slot.remove();
      document.body.classList.remove('has-footer-ad');
      footerAdInjected = false;
      footerAdCurrentCode = '';
      return;
    }
    document.body.classList.add('has-footer-ad');
    // Se o codigo mudou, remove o slot antigo e reinjeta.
    if (slot && footerAdCurrentCode && footerAdCurrentCode !== code) {
      slot.remove();
      slot = null;
      footerAdInjected = false;
      footerAdCurrentCode = '';
    }
    if (slot && footerAdInjected) return;
    if (!slot) {
      const body = el('div', { class: 'footer-ad-body' });
      const closeBtn = el('button', { class: 'footer-ad-close', type: 'button', 'aria-label': 'Fechar anuncio', html: '&times;' });
      slot = el('div', { class: 'footer-ad', id: FOOTER_AD_ID, 'aria-label': 'Publicidade' },
        el('div', { class: 'footer-ad-box' },
          el('span', { class: 'footer-ad-label', text: 'Publicidade' }), body, closeBtn));
      document.body.appendChild(slot);
      closeBtn.addEventListener('click', () => {
        footerAdBlocked = true;
        footerAdCurrentCode = '';
        if (slot && slot.isConnected) slot.remove();
        document.body.classList.remove('has-footer-ad');
        footerAdInjected = false;
      });
    }
    if (footerAdInjected) return;
    footerAdInjected = true;
    footerAdCurrentCode = code;
    const body = slot.querySelector('.footer-ad-body');
    const start = () => {
      if (!document.body.contains(slot) || !footerAdCode()) return;
      injectFooterAd(body, code);
      fitFooterAd();
      setTimeout(fitFooterAd, 1200);
      // Botao de fechar aparece apos 10 segundos.
      const closeBtn = slot.querySelector('.footer-ad-close');
      if (closeBtn) {
        closeBtn.classList.remove('show');
        setTimeout(() => { if (slot.isConnected && closeBtn) closeBtn.classList.add('show'); }, 10000);
      }
      // Se o anuncio nao carregar (bloqueio ou falha de rede), esconde o espaco.
      setTimeout(() => {
        if (!slot.isConnected) return;
        if (footerAdHasAd(body)) return;
        // Tenta reinjetar uma vez antes de desistir (redes lentas no Android).
        if (!footerAdBlocked) {
          body.replaceChildren();
          injectFooterAd(body, code);
        }
        setTimeout(() => {
          if (!slot.isConnected) return;
          if (footerAdHasAd(body)) return;
          footerAdBlocked = true;
          footerAdCurrentCode = '';
          slot.remove();
          document.body.classList.remove('has-footer-ad');
          footerAdInjected = false;
        }, 10000);
      }, 12000);
    };
    // Em celulares Android a injecao atrasada pode nao disparar; injeta imediatamente.
    setTimeout(start, 0);
  }
  window.addEventListener('resize', fitFooterAd);

  /** Trata a volta do login com Google (?g=1, ?g_created=1, ?g_error=...). */
  async function handleGoogleReturn() {
    const params = new URLSearchParams(location.search);
    const error = params.get('g_error');
    const created = params.get('g_created') === '1';
    const done = params.has('g');
    if (!error && !created && !done) return false;
    history.replaceState(null, '', location.pathname + (location.hash || ''));
    if (error) {
      renderLogin(error);
      return true;
    }
    if (!State.user) {
      renderLogin();
      return true;
    }
    syncNativePushToken();
    if (!State.profile && State.profiles && State.profiles.length) {
      try { await API.post('profiles/select', { id: State.profiles[0].id }); await refreshSession(); } catch (e) { /* ignora */ }
    }
    let backTo = '';
    try {
      backTo = sessionStorage.getItem('recflix-google-back') || '';
      sessionStorage.removeItem('recflix-google-back');
    } catch (e) { backTo = ''; }
    const _mr1 = document.getElementById('modal-root'); if (_mr1) _mr1.innerHTML = '';
    toast(created ? 'Conta criada com o Google.' : 'Bem-vindo!');
    go(backTo && backTo.startsWith('#/') ? backTo.slice(1) : '/home');
    return true;
  }

  /** Trata a volta do login com Facebook (?fb=1, ?fb_created=1, ?fb_error=...). */
  async function handleFacebookReturn() {
    const params = new URLSearchParams(location.search);
    const error = params.get('fb_error');
    const created = params.get('fb_created') === '1';
    const done = params.has('fb');
    if (!error && !created && !done) return false;
    history.replaceState(null, '', location.pathname + (location.hash || ''));
    if (error) {
      renderLogin(error);
      return true;
    }
    if (!State.user) {
      renderLogin();
      return true;
    }
    syncNativePushToken();
    let backTo = '';
    try {
      backTo = sessionStorage.getItem(FB_BACK_KEY) || '';
      sessionStorage.removeItem(FB_BACK_KEY);
    } catch (e) { backTo = ''; }
    if (!State.profile && State.profiles && State.profiles.length) {
      try { await API.post('profiles/select', { id: State.profiles[0].id }); await refreshSession(); } catch (e) { /* ignora */ }
    }
    const _mr2 = document.getElementById('modal-root'); if (_mr2) _mr2.innerHTML = '';
    toast(created ? 'Conta criada com o Facebook.' : 'Bem-vindo!');
    go(backTo && backTo.startsWith('#/') ? backTo.slice(1) : '/home');
    return true;
  }

  async function route() {
    cleanup();
    const raw = (location.hash || '#/home').replace(/^#/, '');
    const [path, queryString] = raw.split('?');
    const query = new URLSearchParams(queryString || '');

    const publicPages = ['/', '', '/home', '/movies', '/series', '/animacao', '/live', '/search', '/title', '/plans'];
    if (!State.user) {
      if (State.resetToken) {
        return renderReset();
      }
      if (path === '/register') { return renderRegister(); }
      if (path === '/forgot') { return renderForgot(); }
      if (path === '/login') { return renderLogin(); }
      if (!publicPages.includes(path)) { return renderLogin(); }
    } else if (!State.profile && !publicPages.includes(path)) {
      return renderProfiles();
    }

    const parts = path.split('/').filter(Boolean);
    switch (parts[0]) {
      case 'movies': return renderBrowse('movie');
      case 'series': return renderBrowse('series');
      case 'animacao': return renderBrowse('movie', 'animation');
      case 'live': return renderBrowse('live');
      case 'search': return renderSearch(query.get('q') || '');
      case 'mylist': return renderMyList();
      case 'history': return renderHistory();
      case 'account': return renderAccount();
      case 'plans': return renderPlans();
      case 'title': return renderDetails(parts[1], parseInt(parts[2], 10));
      case 'profiles': return renderProfiles(true);
      default: return renderHome();
    }
  }

  window.addEventListener('hashchange', route);
  window.addEventListener('auth:expired', () => {
    State.user = null;
    State.profile = null;
    if (!location.hash.startsWith('#/forgot') && !State.resetToken) go('/login');
    else route();
  });
  window.addEventListener('profile:required', async () => {
    try { await refreshSession(); } catch (e) { /* ignore */ }
    renderProfiles();
  });
  window.addEventListener('scroll', () => {
    const bar = document.querySelector('.topbar');
    if (bar) bar.classList.toggle('scrolled', window.scrollY > 24);
  }, { passive: true });

  const TURNSTILE_FALLBACK_SITE_KEY = '0x4AAAAAAGrN45WED5EHQxEK';
  function turnstileSiteKey() { return State.turnstileSiteKey || TURNSTILE_FALLBACK_SITE_KEY; }

  /** O captcha so e baixado quando uma tela de login/cadastro abre. */
  function loadTurnstile() {
    if (window.turnstile || document.getElementById('turnstile-api')) return;
    const script = document.createElement('script');
    script.id = 'turnstile-api';
    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
    script.async = true;
    script.defer = true;
    document.head.appendChild(script);
  }

  function createTurnstileWidget() {
    loadTurnstile();
    const wrap = el('div', { class: 'turnstile-wrap', style: 'margin:12px 0;display:flex;justify-content:center;min-height:65px' });
    const render = () => {
      if (!window.turnstile || !wrap.isConnected) return false;
      try {
        const id = window.turnstile.render(wrap, {
          sitekey: turnstileSiteKey(),
          size: 'flexible',
          theme: 'auto',
          appearance: 'always',
          language: 'pt-br',
          callback: (token) => { wrap.dataset.token = token || ''; },
          'expired-callback': () => { delete wrap.dataset.token; },
          'error-callback': () => { delete wrap.dataset.token; },
        });
        wrap.dataset.widgetId = String(id);
        return true;
      } catch (e) { return false; }
    };
    if (!render()) {
      const timer = setInterval(() => { if (render()) clearInterval(timer); }, 250);
      setTimeout(() => clearInterval(timer), 10000);
    }
    return wrap;
  }
  function resetTurnstile(wrap) {
    if (!wrap) return;
    delete wrap.dataset.token;
    if (window.turnstile && wrap.dataset.widgetId) {
      try { window.turnstile.reset(wrap.dataset.widgetId); } catch (e) { /* ignore */ }
    }
  }
  function turnstileToken(wrap) { return wrap && wrap.dataset.token ? wrap.dataset.token : ''; }

  /* ================= Login com Google ================= */
  function loadGoogleScript() {
    return new Promise((resolve) => {
      if (window.google && window.google.accounts && window.google.accounts.id) { resolve(true); return; }
      let script = document.getElementById('gsi-client');
      if (!script) {
        script = document.createElement('script');
        script.id = 'gsi-client';
        script.src = 'https://accounts.google.com/gsi/client';
        script.async = true;
        script.defer = true;
        document.head.appendChild(script);
      }
      const done = () => resolve(!!(window.google && window.google.accounts && window.google.accounts.id));
      script.addEventListener('load', done);
      script.addEventListener('error', () => resolve(false));
      setTimeout(done, 8000);
    });
  }

  const GOOGLE_LOGO = '<svg viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>';

  function googleAuthBlock(error, mode) {
    const wrap = el('div', { class: 'google-auth', style: 'position:relative' });
    const label = mode === 'register' ? 'Cadastrar com o Google' : 'Continuar com o Google';
    const btn = el('button', { class: 'google-btn', type: 'button', 'aria-label': label },
      el('span', { class: 'google-btn-logo', html: GOOGLE_LOGO }),
      el('span', { class: 'google-btn-label', text: label }));
    const fail = (msg) => {
      if (!error) { toast(msg, 'error'); return; }
      error.textContent = msg;
      error.classList.add('show');
    };
    if (!State.googleLogin) {
      btn.addEventListener('click', () => fail('Login com Google nao configurado. Avise o administrador.'));
      wrap.appendChild(btn);
      return wrap;
    }
    wrap.appendChild(btn);
    btn.addEventListener('click', () => {
      btn.disabled = true;
      btn.classList.add('is-loading');
      try { sessionStorage.setItem('recflix-google-back', location.hash || '#/home'); } catch (e) { /* ignora */ }
      const base = location.pathname.replace(/index\.html$/i, '');
      location.href = base + 'auth/google/start?mode=' + (mode === 'register' ? 'register' : 'login');
    });
    return wrap;
  }

  /* cleaned */
  if (false) { /* noop */ }
  // (dead code removed)
  const _noop = 1;
  if (false) {
    const _disabled = async (response) => {
      if (!response || !response.credential) {
        fail('Nao foi possivel entrar com o Google. Tente novamente.');
        return;
      }
      try {
        const res = await API.post('auth/google', { credential: response.credential });
        await refreshSession();
        State.resetToken = null;
        if (!State.profile && State.profiles && State.profiles.length) {
          try { await API.post('profiles/select', { id: State.profiles[0].id }); await refreshSession(); } catch (e) { /* ignora */ }
        }
        const _mr = document.getElementById('modal-root'); if (_mr) _mr.innerHTML = '';
        if (res && res.created) toast('Conta criada com o Google.');
        go('/home');
      } catch (err) {
        fail(err.message);
      }
    };
    const init = async () => {
      const ok = await loadGoogleScript();
      const g = window.google && window.google.accounts && window.google.accounts.id;
      if (!ok || !g) { fail('Nao foi possivel carregar o login do Google. Verifique sua conexao.'); return; }
      try {
        g.initialize({ client_id: State.googleClientId, callback: handle, auto_select: false, cancel_on_tap_outside: true });
        g.renderButton(overlay, { type: 'standard', theme: 'outline', size: 'large', text: 'signin_with', shape: 'rectangular', width: 400 });
      } catch (e) { fail('Nao foi possivel iniciar o login do Google. Tente novamente.'); }
    };
    init();
    return wrap;
  }

  /* ================= Login com Facebook ================= */
  const FB_BACK_KEY = 'recflix-fb-back';
  const FB_LOGOUT_KEY = 'recflix-fb-logout';

  const FACEBOOK_LOGO = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#1877F2" d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.69 4.53-4.69 1.31 0 2.68.24 2.68.24v2.97h-1.51c-1.49 0-1.96.93-1.96 1.89v2.25h3.33l-.53 3.49h-2.8V24C19.61 23.1 24 18.1 24 12.07z"/></svg>';

  /** Carrega o SDK do Facebook (login e eventos). So roda com App ID configurado. */
  function loadFacebookSdk() {
    if (!State.facebookAppId || document.getElementById('facebook-jssdk')) return;
    window.fbAsyncInit = function () {
      // eslint-disable-next-line no-undef
      FB.init({
        appId: State.facebookAppId,
        cookie: true,
        xfbml: true,
        version: 'v19.0',
      });
      // eslint-disable-next-line no-undef
      FB.AppEvents.logPageView();
      fbLoginStatusCheck();
    };
    const js = document.createElement('script');
    js.id = 'facebook-jssdk';
    js.async = true;
    js.src = 'https://connect.facebook.net/en_US/sdk.js';
    const first = document.getElementsByTagName('script')[0];
    if (first && first.parentNode) first.parentNode.insertBefore(js, first);
    else document.head.appendChild(js);
  }

  /**
   * Verifica o status do login no Facebook (FB.getLoginStatus).
   * Se o navegador ja tem uma sessao conectada, faz o login no site com o token.
   */
  function fbLoginStatusCheck() {
    if (typeof FB === 'undefined' || !State.facebookAppId || State.user) return;
    try {
      if (sessionStorage.getItem(FB_LOGOUT_KEY) === '1') return;
    } catch (e) { /* ignora */ }
    // eslint-disable-next-line no-undef
    FB.getLoginStatus(function (response) {
      fbStatusCallback(response);
    });
  }

  function fbStatusCallback(response) {
    if (!response || response.status !== 'connected' || State.user) return;
    const auth = response.authResponse || {};
    if (!auth.accessToken) return;
    API.post('auth/facebook/token', { access_token: auth.accessToken })
      .then(async (res) => {
        await refreshSession();
        if (!State.profile && State.profiles && State.profiles.length) {
          try { await API.post('profiles/select', { id: State.profiles[0].id }); await refreshSession(); } catch (e) { /* ignora */ }
        }
        const _mr = document.getElementById('modal-root'); if (_mr) _mr.innerHTML = '';
        if (res && res.created) toast('Conta criada com o Facebook.');
        go('/home');
      })
      .catch(() => { /* sem login automatico */ });
  }

  /** Botao "Continuar com o Facebook". O login acontece no servidor (OAuth). */
  function facebookAuthBlock(error, mode) {
    const wrap = el('div', { class: 'fb-auth' });
    const label = mode === 'register' ? 'Cadastrar com o Facebook' : 'Continuar com o Facebook';
    const btn = el('button', { class: 'fb-btn', type: 'button', 'aria-label': label },
      el('span', { class: 'fb-btn-logo', html: FACEBOOK_LOGO }),
      el('span', { class: 'fb-btn-label', text: label }));
    btn.addEventListener('click', () => {
      if (!State.facebookLogin) {
        const message = 'Login com Facebook nao configurado. Avise o administrador.';
        if (!error) { toast(message, 'error'); return; }
        error.textContent = message;
        error.classList.add('show');
        return;
      }
      btn.disabled = true;
      btn.classList.add('is-loading');
      // Guarda a tela atual para voltar depois do login no Facebook.
      try {
        sessionStorage.setItem(FB_BACK_KEY, location.hash || '#/home');
        sessionStorage.removeItem(FB_LOGOUT_KEY);
      } catch (e) { /* ignora */ }
      const base = location.pathname.replace(/index\.html$/i, '');
      location.href = base + 'auth/facebook/start?mode=' + (mode === 'register' ? 'register' : 'login');
    });
    wrap.appendChild(btn);
    return wrap;
  }

  function authDivider() {
    return el('div', { style: 'display:flex;align-items:center;gap:12px;margin:0 0 14px;color:#8c8c8c;font-size:12px;text-transform:uppercase;letter-spacing:1px' },
      el('span', { style: 'flex:1;height:1px;background:#333' }),
      el('span', { text: 'ou' }),
      el('span', { style: 'flex:1;height:1px;background:#333' }),
    );
  }

  /* ================= Autenticacao ================= */
  function authShell(card, mode) {
    clear(app);
    const header = el('header', { class: 'auth-header' },
      el('a', { class: 'brand', href: '#/login' }, brandLogo()),
      el('div', { style: 'display:flex;align-items:center;gap:14px;font-size:13px;color:#b3b3b3' },
        mode === 'login'
          ? el('span', {}, 'Novo por aqui? ', el('a', { href: '#/register', style: 'color:#fff', text: 'Criar conta' }))
          : el('span', {}, 'Ja tem conta? ', el('a', { href: '#/login', style: 'color:#fff', text: 'Entrar' })),
        el('button', { class: 'tv-toggle', type: 'button', text: State.tvMode ? 'Sair do modo TV' : 'Modo TV', onclick: () => setTvMode(!State.tvMode) })),
    );
    const body = el('main', { class: 'auth-body' }, card);
    const note = el('p', { class: 'legal-note', style: 'text-align:center;padding:0 5vw 30px' },
      'Esta plataforma gerencia e reproduz apenas fontes autorizadas pelo administrador. Todos os direitos pertencem aos seus titulares.');
    app.append(el('div', { class: 'auth', style: 'min-height:100vh' }, header, body, note));
  }

  function formError() {
    return el('div', { class: 'form-error', role: 'alert' });
  }

  function field(label, input) {
    return el('div', { class: 'field' }, el('label', { for: input.id || '' , text: label }), input);
  }

  function renderLogin(initialMessage) {
    const error = formError();
    if (initialMessage) {
      error.textContent = initialMessage;
      error.classList.add('show');
    }
    const email = el('input', { class: 'input', id: 'login-email', type: 'email', required: '', autocomplete: 'email', placeholder: 'voce@email.com' });
    const password = el('input', { class: 'input', id: 'login-pass', type: 'password', required: '', autocomplete: 'current-password', placeholder: 'Sua senha' });
    const turnstileWrap = createTurnstileWidget();
    const submit = el('button', { class: 'btn btn-primary btn-block btn-lg', type: 'submit', text: 'Entrar' });
    const form = el('form', { novalidate: '' },
      error,
      field('E-mail', email),
      field('Senha', password),
      turnstileWrap,
      submit,
    );
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      error.classList.remove('show');
      if (!email.value.trim() || !password.value) {
        error.textContent = 'Preencha e-mail e senha.';
        error.classList.add('show');
        return;
      }
      const token = turnstileToken(turnstileWrap);
      if (State.turnstileRequired && !token) {
        error.textContent = 'Complete a verificacao de seguranca.';
        error.classList.add('show');
        return;
      }
      loadingButton(submit, true, 'Entrando...');
      try {
        await API.post('auth/login', { email: email.value.trim(), password: password.value, turnstile_token: token });
        await refreshSession();
        syncNativePushToken();
        State.resetToken = null;
        if (State.profile) go('/home'); else renderProfiles();
      } catch (err) {
        error.textContent = err.message;
        error.classList.add('show');
        resetTurnstile(turnstileWrap);
      } finally {
        loadingButton(submit, false);
      }
    });

    const card = el('div', { class: 'auth-card' },
      el('h1', { text: 'Entrar' }),
      el('p', { class: 'sub', text: 'Acesse seu catálogo, favoritos e canais ao vivo.' }),
      googleAuthBlock(error, 'login'),
      facebookAuthBlock(error, 'login'),
      authDivider(),
      form,
      el('div', { class: 'auth-links' },
        el('a', { href: '#/forgot', text: 'Esqueci minha senha' }),
        el('a', { href: '#/register', text: 'Criar uma conta' }),
        el('a', { href: '#/', text: '← Voltar para o site' }),
      ),
    );
    authShell(card, 'login');
  }

  function renderRegister() {
    const error = formError();
    const name = el('input', { class: 'input', id: 'reg-name', required: '', autocomplete: 'name', placeholder: 'Seu nome' });
    const email = el('input', { class: 'input', id: 'reg-email', type: 'email', required: '', autocomplete: 'email', placeholder: 'voce@email.com' });
    const password = el('input', { class: 'input', id: 'reg-pass', type: 'password', required: '', autocomplete: 'new-password', placeholder: 'Minimo de 8 caracteres' });
    const confirm = el('input', { class: 'input', id: 'reg-confirm', type: 'password', required: '', autocomplete: 'new-password', placeholder: 'Repita a senha' });
    const privacyCheck = el('input', { type: 'checkbox', id: 'reg-privacy' });
    const privacyLabel = el('label', { style: 'display:flex;align-items:flex-start;gap:10px;font-size:13px;color:#ccc;margin:6px 0 10px' }, privacyCheck, el('span', {}, 'Li e estou ciente da ', el('a', { href: 'politica-de-privacidade', target: '_blank', rel: 'noopener', text: 'Politica de Privacidade' }), ' do Recflix.'));
    const turnstileWrap = createTurnstileWidget();
    const submit = el('button', { class: 'btn btn-primary btn-block btn-lg', type: 'submit', text: 'Criar conta' });
    const privacyLinkBelow = el('div', { style: 'text-align:center;margin-top:10px;font-size:13px' }, el('a', { href: 'politica-de-privacidade', target: '_blank', rel: 'noopener', text: 'Politica de Privacidade', style: 'color:#fff' }));
    const form = el('form', { novalidate: '' }, error, field('Nome', name), field('E-mail', email), field('Senha', password), field('Confirmar senha', confirm), privacyLabel, turnstileWrap, submit, privacyLinkBelow);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      error.classList.remove('show');
      if (password.value !== confirm.value) {
        error.textContent = 'As senhas nao conferem.';
        error.classList.add('show');
        return;
      }
      if (!privacyCheck.checked) {
        error.textContent = 'E necessario aceitar a Politica de Privacidade.';
        error.classList.add('show');
        return;
      }
      const token = turnstileToken(turnstileWrap);
      if (State.turnstileRequired && !token) {
        error.textContent = 'Complete a verificacao de seguranca.';
        error.classList.add('show');
        return;
      }
      loadingButton(submit, true, 'Criando...');
      try {
        await API.post('auth/register', { name: name.value.trim(), email: email.value.trim(), password: password.value, privacy_accepted: true, privacy_version: '1.0', turnstile_token: token });
        await refreshSession();
        toast('Conta criada. Escolha um perfil.');
        renderProfiles();
      } catch (err) {
        error.textContent = err.message;
        error.classList.add('show');
        resetTurnstile(turnstileWrap);
      } finally {
        loadingButton(submit, false);
      }
    });
    const card = el('div', { class: 'auth-card' },
      el('h1', { text: 'Criar conta' }),
      el('p', { class: 'sub', text: 'Crie sua conta e seus perfis de streaming.' }),
      googleAuthBlock(error, 'register'),
      facebookAuthBlock(error, 'register'),
      authDivider(),
      form,
      el('div', { class: 'auth-links' },
        el('a', { href: '#/login', text: 'Voltar para o login' }),
        el('a', { href: '#/', text: '← Voltar para o site' }),
      ),
    );
    authShell(card, 'register');
  }

  function renderForgot() {
    const error = formError();
    const notice = el('div', { class: 'form-notice hidden' });
    const email = el('input', { class: 'input', id: 'forgot-email', type: 'email', required: '', placeholder: 'voce@email.com' });
    const submit = el('button', { class: 'btn btn-primary btn-block btn-lg', type: 'submit', text: 'Enviar instrucoes' });
    const form = el('form', { novalidate: '' }, error, notice, field('E-mail da conta', email), submit);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      error.classList.remove('show');
      loadingButton(submit, true, 'Enviando...');
      try {
        const res = await API.post('auth/forgot', { email: email.value.trim() });
        notice.innerHTML = '';
        notice.append(el('div', { text: res.message }));
        if (res.reset_link) {
          const link = el('a', { href: '#/login', text: 'Abrir link de redefinicao' });
          link.addEventListener('click', (ev) => {
            ev.preventDefault();
            State.resetToken = res.reset_link.split('reset=')[1];
            renderReset();
          });
          notice.append(el('div', { style: 'margin-top:8px' }, link));
          notice.append(el('div', { style: 'margin-top:6px;font-size:11px;opacity:.75', text: 'Modo desenvolvimento: o envio de e-mail nao esta configurado.' }));
        }
        notice.classList.remove('hidden');
      } catch (err) {
        error.textContent = err.message;
        error.classList.add('show');
      } finally {
        loadingButton(submit, false);
      }
    });
    authShell(el('div', { class: 'auth-card' },
      el('h1', { text: 'Recuperar senha' }),
      el('p', { class: 'sub', text: 'Informe o e-mail da conta para gerar um link de redefinicao.' }),
      form,
      el('div', { class: 'auth-links' }, el('a', { href: '#/login', text: 'Voltar para o login' })),
    ), 'login');
  }

  function renderReset() {
    const error = formError();
    const notice = el('div', { class: 'form-notice hidden' });
    const password = el('input', { class: 'input', type: 'password', required: '', placeholder: 'Nova senha (min. 8)' });
    const confirm = el('input', { class: 'input', type: 'password', required: '', placeholder: 'Repita a nova senha' });
    const submit = el('button', { class: 'btn btn-primary btn-block btn-lg', type: 'submit', text: 'Redefinir senha' });
    const form = el('form', { novalidate: '' }, error, notice, field('Nova senha', password), field('Confirmar senha', confirm), submit);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      error.classList.remove('show');
      if (password.value !== confirm.value) {
        error.textContent = 'As senhas nao conferem.';
        error.classList.add('show');
        return;
      }
      loadingButton(submit, true, 'Salvando...');
      try {
        const res = await API.post('auth/reset', { token: State.resetToken, password: password.value });
        notice.textContent = res.message;
        notice.classList.remove('hidden');
        State.resetToken = null;
        setTimeout(() => go('/login'), 1200);
      } catch (err) {
        error.textContent = err.message;
        error.classList.add('show');
      } finally {
        loadingButton(submit, false);
      }
    });
    authShell(el('div', { class: 'auth-card' },
      el('h1', { text: 'Nova senha' }),
      el('p', { class: 'sub', text: 'Defina uma nova senha para sua conta.' }),
      form,
      el('div', { class: 'auth-links' }, el('a', { href: '#/login', text: 'Voltar para o login' })),
    ), 'login');
  }

  /* ================= Perfis ================= */
  function renderProfiles(manage = false) {
    clear(app);
    const isManage = manage || State.profilesManage;
    const screen = el('div', { class: 'profiles-screen' });
    screen.append(el('a', { class: 'brand', href: '#/home', style: 'position:absolute;top:24px;left:5vw' }, brandLogo()));
    screen.append(el('h1', { text: isManage ? 'Gerenciar perfis' : 'Quem esta assistindo?' }));

    const grid = el('div', { class: 'profiles-grid' });
    State.profiles.forEach((p) => {
      const tile = el('button', { class: 'profile-tile', type: 'button' },
        avatarNode(p.name, p.avatar, 'xl'),
        el('span', { class: 'name', text: p.name }),
        Number(p.is_kids) ? el('span', { class: 'tag', text: 'INFANTIL' }) : null,
      );
      tile.addEventListener('click', async () => {
        if (isManage) {
          openProfileModal(p);
          return;
        }
        try {
          await API.post('profiles/select', { id: p.id });
          await refreshSession();
          const pending = State.pendingAction;
          State.pendingAction = null;
          if (State.profilesManage) State.profilesManage = false;
          go('/home');
          if (pending) setTimeout(pending, 80);
        } catch (err) {
          toast(err.message, 'error');
        }
      });
      if (isManage) {
        tile.appendChild(el('span', { style: 'font-size:11px;color:#8c8c8c', text: 'Editar' }));
      }
      grid.appendChild(tile);
    });
    if (isManage && State.profiles.length < State.maxProfiles) {
      const add = el('button', { class: 'profile-tile add', type: 'button' },
        el('span', { class: 'avatar xl', style: 'background:rgba(255,255,255,.06);border:1px dashed rgba(255,255,255,.35)', text: '+' }),
        el('span', { class: 'name', text: 'Adicionar perfil' }));
      add.addEventListener('click', () => openProfileModal(null));
      grid.appendChild(add);
    }
    screen.appendChild(grid);

    const actions = el('div', { class: 'profiles-actions' });
    if (State.user) {
      actions.appendChild(el('button', {
        class: 'btn btn-outline', type: 'button', text: isManage ? 'Concluir' : 'Gerenciar perfis',
        onclick: () => { State.profilesManage = !isManage; renderProfiles(!isManage); },
      }));
      if (State.profile) {
        actions.appendChild(el('button', { class: 'btn btn-ghost', type: 'button', text: 'Voltar ao catalogo', onclick: () => go('/home') }));
      }
      actions.appendChild(el('button', { class: 'btn btn-ghost', type: 'button', text: 'Sair da conta', onclick: logout }));
    } else {
      actions.appendChild(el('button', { class: 'btn btn-primary', type: 'button', text: 'Entrar', onclick: () => openAuthGate() }));
    }
    screen.appendChild(actions);
    app.appendChild(screen);
  }

  function openProfileModal(profile) {
    const isNew = !profile;
    const nameInput = el('input', { class: 'input', value: profile ? profile.name : '', maxlength: '60', placeholder: 'Nome do perfil' });
    const kids = el('input', { type: 'checkbox', checked: profile ? !!Number(profile.is_kids) : false });
    const maxAge = el('select', { class: 'select' }, ...[['10', 'Ate 10 anos'], ['12', 'Ate 12 anos'], ['14', 'Ate 14 anos'], ['16', 'Ate 16 anos'], ['18', 'Ate 18 anos'], ['L', 'Livre']].map(([v, l]) => el('option', { value: v, text: l, selected: profile && String(profile.max_age) === v })));
    const ageField = el('div', { class: 'field' }, el('label', { text: 'Faixa etaria maxima' }), maxAge);
    ageField.style.display = profile && Number(profile.is_kids) ? '' : 'none';
    kids.addEventListener('change', () => { ageField.style.display = kids.checked ? '' : 'none'; });

    const currentDice = profile ? parseDiceAvatar(profile.avatar) : null;
    let seed = currentDice ? currentDice.seed : randomAvatarSeed();
    let picked = currentDice ? profile.avatar : (profile ? profile.avatar : diceAvatarValue('thumbs', seed));
    let pickedDice = parseDiceAvatar(picked);
    const preview = el('span', { class: 'profile-avatar-preview' });
    const picker = el('div', { class: 'avatar-styles', role: 'list' });
    const styleButtons = [];
    function refreshAvatarPicker() {
      preview.replaceChildren(avatarNode('A', picked, 'lg'));
      styleButtons.forEach(({ btn, slug, img }) => {
        btn.classList.toggle('on', !!pickedDice && pickedDice.style === slug);
        const next = diceAvatarUrl(slug, seed);
        if (img.getAttribute('src') !== next) img.src = next;
      });
    }
    AVATAR_STYLES.forEach(([slug, label]) => {
      const img = el('img', { src: diceAvatarUrl(slug, seed), alt: '', loading: 'lazy', decoding: 'async' });
      const b = el('button', { type: 'button', class: 'avatar-style-btn', title: label, 'aria-label': label },
        el('span', { class: 'avatar-style-img' }, img),
        el('small', { text: label }),
      );
      b.addEventListener('click', () => {
        pickedDice = { style: slug, seed };
        picked = diceAvatarValue(slug, seed);
        refreshAvatarPicker();
      });
      styleButtons.push({ btn: b, slug, img });
      picker.appendChild(b);
    });
    const shuffleBtn = el('button', { type: 'button', class: 'btn btn-ghost btn-sm', text: 'Trocar variacao' });
    shuffleBtn.addEventListener('click', () => {
      seed = randomAvatarSeed();
      if (pickedDice) {
        pickedDice = { style: pickedDice.style, seed };
        picked = diceAvatarValue(pickedDice.style, seed);
      }
      refreshAvatarPicker();
    });
    refreshAvatarPicker();

    const body = el('div', {},
      field('Nome', nameInput),
      el('div', { class: 'field' },
        el('label', { text: 'Avatar' }),
        el('div', { class: 'avatar-pick-head' },
          preview,
          el('div', { class: 'avatar-pick-info' },
            el('small', { text: 'Escolha um estilo CC0 abaixo. A mudanca vale ao salvar o perfil.' }),
            shuffleBtn,
          ),
        ),
        picker,
      ),
      el('div', { class: 'field' }, el('label', { style: 'display:flex;align-items:center;gap:10px;text-transform:none;letter-spacing:0;font-size:13.5px;color:#ddd' }, kids, 'Perfil infantil (restricao por classificacao)')),
      ageField,
    );
    const actions = [];
    if (!isNew) {
      actions.push({
        label: 'Excluir', variant: 'btn-danger', onClick: async (e, close) => {
          const ok = await confirmDialog('Excluir perfil', `Excluir "${profile.name}"? O historico e a lista deste perfil serao removidos.`, 'Excluir');
          if (!ok) return false;
          try {
            await API.post('profiles/delete', { id: profile.id });
            await refreshSession();
            close();
            route();
          } catch (err) { toast(err.message, 'error'); }
          return false;
        },
      });
    }
    actions.push({ label: 'Cancelar', variant: 'btn-ghost' });
    actions.push({
      label: isNew ? 'Criar perfil' : 'Salvar', variant: 'btn-primary', onClick: async (e, close) => {
        e.preventDefault();
        if (!nameInput.value.trim()) { toast('Informe o nome do perfil.', 'error'); return false; }
        const payload = {
          name: nameInput.value.trim(),
          avatar: picked,
          is_kids: kids.checked,
          max_age: maxAge.value,
        };
        try {
          if (isNew) await API.post('profiles/create', payload);
          else await API.post('profiles/update', { ...payload, id: profile.id });
          await refreshSession();
          close();
          route();
          toast(isNew ? 'Perfil criado.' : 'Perfil atualizado.');
        } catch (err) { toast(err.message, 'error'); }
        return false;
      },
    });
    modal({ title: isNew ? 'Criar perfil' : 'Editar perfil', body, actions });
  }

  async function logout() {
    try { await API.post('auth/logout'); } catch (e) { /* ignore */ }
    // Impede o login automatico pelo Facebook logo depois de sair.
    try { sessionStorage.setItem(FB_LOGOUT_KEY, '1'); } catch (e) { /* ignora */ }
    State.user = null;
    State.profile = null;
    State.profiles = [];
    State.resetToken = null;
    State.plan = null;
    State.isPaid = false;
    go('/login');
    route();
  }

  /* ================= Modal de cadastro/login (gate de reproducao) ================= */
  function openAuthGate(afterAuth) {
    const error = formError();
    const email = el('input', { class: 'input', type: 'email', placeholder: 'voce@email.com', autocomplete: 'email' });
    const password = el('input', { class: 'input', type: 'password', placeholder: 'Sua senha', autocomplete: 'current-password' });
    const name = el('input', { class: 'input', placeholder: 'Seu nome', autocomplete: 'name' });
    const confirm = el('input', { class: 'input', type: 'password', placeholder: 'Repita a senha', autocomplete: 'new-password' });
    const nameField = el('div', { class: 'field hidden' }, el('label', { text: 'Nome' }), name);
    const confirmField = el('div', { class: 'field hidden' }, el('label', { text: 'Confirmar senha' }), confirm);
    const privacyCheck = el('input', { type: 'checkbox' });
    const privacyField = el('div', { class: 'field hidden' }, el('label', { style: 'display:flex;align-items:flex-start;gap:10px;font-size:13px' }, privacyCheck, el('span', {}, 'Li e estou ciente da ', el('a', { href: 'politica-de-privacidade', target: '_blank', rel: 'noopener', text: 'Politica de Privacidade' }), '.')));
    const turnstileWrap = createTurnstileWidget();
    const submit = el('button', { class: 'btn btn-primary btn-block btn-lg', type: 'submit', text: 'Entrar' });
    const form = el('form', { novalidate: '' }, error, field('E-mail', email), field('Senha', password), nameField, confirmField, privacyField, turnstileWrap, submit);

    const loginTab = el('button', { class: 'active', type: 'button', text: 'Entrar' });
    const registerTab = el('button', { type: 'button', text: 'Criar conta gratis' });
    const tabs = el('div', { class: 'gate-tabs' }, loginTab, registerTab);
    let mode = 'login';
    const setMode = (next) => {
      mode = next;
      const isLogin = mode === 'login';
      loginTab.classList.toggle('active', isLogin);
      registerTab.classList.toggle('active', !isLogin);
      nameField.classList.toggle('hidden', isLogin);
      confirmField.classList.toggle('hidden', isLogin);
      privacyField.classList.toggle('hidden', isLogin);
      submit.textContent = isLogin ? 'Entrar' : 'Criar conta';
      error.classList.remove('show');
    };
    loginTab.addEventListener('click', () => setMode('login'));
    registerTab.addEventListener('click', () => setMode('register'));

    let dlg;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      error.classList.remove('show');
      if (!email.value.trim() || !password.value) {
        error.textContent = 'Preencha e-mail e senha.';
        error.classList.add('show');
        return;
      }
      if (mode === 'register') {
        if (name.value.trim().length < 2) { error.textContent = 'Informe seu nome.'; error.classList.add('show'); return; }
        if (password.value !== confirm.value) { error.textContent = 'As senhas nao conferem.'; error.classList.add('show'); return; }
        if (!privacyCheck.checked) { error.textContent = 'E necessario aceitar a Politica de Privacidade.'; error.classList.add('show'); return; }
      }
      const token = turnstileToken(turnstileWrap);
      if (State.turnstileRequired && !token) {
        error.textContent = 'Complete a verificacao de seguranca.';
        error.classList.add('show');
        return;
      }
      loadingButton(submit, true, mode === 'login' ? 'Entrando...' : 'Criando...');
      try {
        if (mode === 'login') {
          await API.post('auth/login', { email: email.value.trim(), password: password.value, turnstile_token: token });
        } else {
          await API.post('auth/register', { name: name.value.trim(), email: email.value.trim(), password: password.value, privacy_accepted: true, privacy_version: '1.0', turnstile_token: token });
        }
        await refreshSession();
        syncNativePushToken();
        State.resetToken = null;
        dlg.close();
        if (!State.profile) {
          State.pendingAction = typeof afterAuth === 'function' ? afterAuth : null;
          toast('Conta pronta. Escolha um perfil para assistir.');
          if (location.hash === '#/profiles') route(); else go('/profiles');
        } else if (typeof afterAuth === 'function') {
          afterAuth();
        } else {
          toast('Bem-vindo!');
          route();
        }
      } catch (err) {
        error.textContent = err.message;
        error.classList.add('show');
        resetTurnstile(turnstileWrap);
      } finally {
        loadingButton(submit, false);
      }
    });

    const googleBlock = googleAuthBlock(error, 'login');
    const body = el('div', {},
      el('p', { class: 'gate-lead', text: 'Para assistir, entre na sua conta ou crie um cadastro gratis.' }),
      tabs,
      googleBlock,
      facebookAuthBlock(error, 'login'),
      authDivider(),
      form,
      el('div', { class: 'gate-note', text: 'O plano gratuito exibe um anuncio antes do conteudo. Assinantes assistem sem anuncios.' }),
    );
    const hadFocus = document.activeElement;
    dlg = modal({ title: 'Entre para assistir', body, actions: [{ label: 'Agora nao', variant: 'btn-ghost' }], onClose: () => hadFocus && hadFocus.focus && hadFocus.focus() });
    document.querySelector('.modal .gate-tabs button')?.focus();
  }

  function ensureCanPlay(after) {
    if (!State.user) {
      openAuthGate(after);
      return false;
    }
    if (!State.profile) {
      State.pendingAction = typeof after === 'function' ? after : null;
      toast('Escolha um perfil para continuar.', 'info');
      go('/profiles');
      return false;
    }
    return true;
  }

  /* ================= Planos ================= */
  function money(value) {
    return Number(value || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  }

  function highlightNoAds(text) {
    const frag = document.createDocumentFragment();
    const parts = String(text || '').split(/(sem an[uú]ncios)/gi);
    parts.forEach((part, i) => {
      if (!part) return;
      if (i % 2 === 1) frag.appendChild(el('span', { class: 'no-ads-highlight', text: part.toUpperCase() }));
      else frag.appendChild(document.createTextNode(part));
    });
    return frag;
  }

  async function renderPlans() {
    const page = el('main', { class: 'page', id: 'main' });
    page.appendChild(el('div', { class: 'page-top' },
      el('h1', { text: 'Planos e assinaturas' }),
      el('p', { text: 'Escolha o plano ideal. O gratuito exibe anuncios; os planos pagos nao exibem.' })));
    const slot = el('div', { class: 'plans-wrap' });
    page.appendChild(slot);
    mount('plans', page);
    slot.appendChild(el('div', { class: 'admin-loading' }, el('span', { class: 'spinner sm' }), 'Carregando planos...'));

    let plans = [];
    let status = null;
    try {
      [plans, status] = await Promise.all([API.get('plans/list'), API.get('subscription/status')]);
    } catch (err) {
      slot.replaceChildren(loadErrorView(err.message, renderPlans));
      return;
    }
    clear(slot);
    if (status && status.plan) {
      State.plan = status.plan;
      State.isPaid = !!status.is_paid;
    }

    if (status && status.pending && status.pending.plan_name) {
      slot.appendChild(el('div', { class: 'plan-pending' },
        el('strong', { text: 'Solicitacao em analise: ' }),
        `${status.pending.plan_name}. A assinatura sera liberada apos a confirmacao do pagamento.`));
    }

    const currentId = status && status.plan ? status.plan.id : null;
    const grid = el('div', { class: 'plans-grid' });
    plans.forEach((plan) => {
      const isCurrent = plan.id === currentId && (plan.price > 0 ? status.is_paid : !status.is_paid);
      const card = el('div', { class: `plan-card${isCurrent ? ' current' : ''}${plan.price === 0 ? ' free' : ''}` },
        el('div', { class: 'plan-head' },
          el('h2', { text: plan.name }),
          isCurrent ? el('span', { class: 'plan-tag', text: 'Plano atual' }) : null,
        ),
        el('div', { class: 'plan-price' },
          plan.price > 0 ? el('span', { class: 'amount', text: money(plan.price) }) : el('span', { class: 'amount', text: 'Gratis' }),
          el('span', { class: 'period', text: plan.period_label }),
        ),
        el('p', { class: 'plan-desc' }, highlightNoAds(plan.description || '')),
        el('ul', { class: 'plan-benefits' }, ...(plan.benefits || []).map((b) => el('li', {}, highlightNoAds(b)))),
        el('div', { class: 'plan-actions' }),
      );
      const actions = card.querySelector('.plan-actions');
      if (isCurrent) {
        actions.appendChild(el('button', { class: 'btn btn-outline btn-block', type: 'button', text: 'Plano atual', disabled: true }));
      } else if (!State.user) {
        actions.appendChild(el('button', {
          class: 'btn btn-primary btn-block', type: 'button', text: plan.price > 0 ? 'Entrar para assinar' : 'Criar conta gratis',
          onclick: () => openAuthGate(() => renderPlans()),
        }));
      } else {
        const b = el('button', { class: 'btn btn-primary btn-block', type: 'button', text: plan.price > 0 ? `Assinar ${plan.name}` : 'Usar plano gratuito' });
        b.addEventListener('click', async () => {
          loadingButton(b, true, 'Enviando...');
          try {
            if (plan.price > 0) {
              const res = await API.post('subscription/pix', { plan_id: plan.id });
              openPixModal(res, plan, b);
            } else {
              const res = await API.post('subscription/request', { plan_id: plan.id });
              toast(res.message);
              await refreshSession();
              renderPlans();
            }
          } catch (err) {
            toast(err.message, 'error');
            loadingButton(b, false);
          }
        });
        actions.appendChild(b);
      }
      grid.appendChild(card);
    });
    slot.appendChild(grid);
  }

  function openPixModal(res, plan, btn) {
    const body = el('div', { style: 'display:flex;flex-direction:column;gap:12px;align-items:center' });
    const imgSrc = res.qr_code_base64 ? ('data:image/png;base64,' + res.qr_code_base64) : '';
    if (imgSrc) {
      body.appendChild(el('img', { src: imgSrc, alt: 'QR Code Pix', style: 'width:220px;height:220px;border-radius:8px;background:#fff;padding:8px' }));
    }
    const codeInput = el('input', { class: 'input', type: 'text', value: res.qr_code || '', readonly: true, style: 'font-size:12px' });
    const copyBtn = el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Copiar codigo' });
    copyBtn.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(res.qr_code || '');
        toast('Codigo Pix copiado.', 'success');
      } catch (e) {
        toast('Nao foi possivel copiar. Copie manualmente.', 'error');
      }
    });
    body.appendChild(el('div', { style: 'display:flex;gap:8px;width:100%' }, codeInput, copyBtn));
    body.appendChild(el('p', { style: 'text-align:center;margin:0;font-size:12px;text-transform:uppercase;font-weight:600', text: 'RECFLIX - BY WD COMUNICACAO, AGENCIA DIGITAL LTDA.' }));
    body.appendChild(el('p', { style: 'text-align:center;margin:0', text: `Valor: ${money(res.amount || plan.price)} — ${plan.name}` }));
    const waitRow = el('div', { style: 'display:flex;align-items:center;gap:8px;justify-content:center;margin:4px 0' },
      el('span', { class: 'spinner sm' }),
      el('span', { style: 'font-size:13px;color:#b3b3b3', text: 'Aguardando pagamento...' }));
    body.appendChild(waitRow);
    body.appendChild(el('p', { class: 'form-help', style: 'text-align:center', text: 'Abra o app do seu banco, escolha Pix e escaneie o QR Code ou cole o codigo. A assinatura sera liberada apos a confirmacao.' }));

    let poll = null;
    const stopPoll = () => { if (poll) { clearInterval(poll); poll = null; } };
    const check = async () => {
      try {
        const st = await API.post('subscription/pix/status', { payment_id: res.payment_id });
        if (st && st.is_paid) {
          stopPoll();
          // Confirma o pagamento no modal com um check de pago.
          try {
            clear(body);
            body.style.alignItems = 'center';
            body.appendChild(el('div', { style: 'width:88px;height:88px;border-radius:50%;background:#1db954;display:flex;align-items:center;justify-content:center;margin:8px 0' },
              el('span', { style: 'color:#fff;font-size:48px;font-weight:700;line-height:1', text: '✓' })));
            body.appendChild(el('h3', { style: 'margin:0;text-align:center', text: 'Pagamento confirmado' }));
            body.appendChild(el('p', { style: 'text-align:center;margin:0;color:#b3b3b3', text: 'Sua assinatura foi ativada com sucesso.' }));
          } catch (e) { /* ignora */ }
          toast('Pagamento confirmado. Assinatura ativada!', 'success');
          if (st && st.plan) { State.plan = st.plan; State.isPaid = true; }
          if (btn) loadingButton(btn, false);
          await refreshSession();
          setTimeout(() => {
            try { close(); } catch (e) { /* ignora */ }
            go('/home');
          }, 1800);
        }
      } catch (e) { console.error('pix status check failed', e); }
    };
    poll = setInterval(check, 1000);

    const { close } = modal({
      title: 'Pagar com Pix',
      body,
      actions: [
        { label: 'Fechar', variant: 'btn-ghost', onClick: () => { stopPoll(); if (btn) loadingButton(btn, false); } },
      ],
      onClose: () => { stopPoll(); if (btn) loadingButton(btn, false); },
      wide: true,
    });
    if (btn) loadingButton(btn, false);
  }

  /* ================= Barra e paginas ================= */
  const NAV = [
    { id: 'home', label: 'Inicio', href: '#/home' },
    { id: 'movies', label: 'Filmes', href: '#/movies' },
    { id: 'series', label: 'Series', href: '#/series' },
    { id: 'animation', label: 'Animação', href: '#/animacao' },
    { id: 'live', label: 'Ao vivo', href: '#/live' },
    { id: 'tv', label: 'TV', href: '#', cast: true },
    { id: 'mylist', label: 'Minha lista', href: '#/mylist' },
    { id: 'plans', label: 'Planos', href: '#/plans' },
  ];

  /** Icone de TV da home: pede o espelhamento nativo do celular (iOS ou Android). */
  function openHomeCast() {
    if (typeof CastTV === 'undefined') return;
    if (!ensureCanPlay(() => openHomeCast())) return;
    CastTV.open();
  }

  function closeProfileMenu() {
    const menu = document.querySelector('.profile-menu');
    if (menu) menu.classList.remove('open');
  }

  function buildTopbar(active, searchValue = '') {
    const nav = el('nav', { class: 'main-nav', 'aria-label': 'Navegacao principal' });
    NAV.forEach((n) => nav.appendChild(el('a', {
      href: n.href,
      class: active === n.id ? 'active' : '',
      text: n.label,
      onclick: n.cast ? (e) => { e.preventDefault(); openHomeCast(); } : null,
    })));

    const input = el('input', { type: 'search', placeholder: 'Buscar filmes, series, canais', value: searchValue, 'aria-label': 'Pesquisar' });
    const searchForm = el('form', { class: 'search-box', role: 'search' },
      el('span', { html: ICONS.search }),
      input,
      el('button', { class: 'icon-btn close-search', type: 'button', 'aria-label': 'Fechar busca', html: ICONS.close }),
    );
    searchForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const q = input.value.trim();
      if (q.length < 2) { toast('Digite pelo menos 2 caracteres.', 'info'); return; }
      go(`/search?q=${encodeURIComponent(q)}`);
    });
    searchForm.addEventListener('click', () => {
      if (window.matchMedia('(max-width: 640px)').matches && !searchForm.classList.contains('open')) {
        searchForm.classList.add('open');
        input.focus();
      }
    });
    const closeSearch = searchForm.querySelector('.close-search');
    closeSearch.addEventListener('click', () => { searchForm.classList.remove('open'); input.value = ''; });

    let menu = null;
    if (State.profile) {
      menu = el('div', { class: 'profile-menu' });
      const btn = el('button', { class: 'profile-btn', type: 'button', 'aria-haspopup': 'true', 'aria-expanded': 'false' },
        avatarNode(State.profile.name, State.profile.avatar),
        el('span', { class: 'caret', html: ICONS.chevronDown }),
      );
      const dropdown = el('div', { class: 'dropdown', role: 'menu' });
      dropdown.append(
        el('div', { style: 'padding:8px 10px 10px;border-bottom:1px solid rgba(255,255,255,.1);margin-bottom:5px' },
          el('div', { style: 'font-weight:700;font-size:13.5px', text: State.profile.name }),
          el('small', { text: State.user.email }),
          el('small', { style: 'color:#e6b0b3', marginTop: '2px', text: State.plan ? `Plano: ${State.plan.name}` : '' })),
        el('button', { type: 'button', role: 'menuitem', onclick: () => { closeProfileMenu(); go('/profiles'); } }, el('span', { html: ICONS.user }), 'Trocar de perfil'),
        el('a', { href: '#/account', role: 'menuitem' }, el('span', { html: ICONS.settings }), 'Minha conta'),
        el('button', { type: 'button', role: 'menuitem', onclick: () => { closeProfileMenu(); setTvMode(!State.tvMode); } }, el('span', { html: ICONS.tv }), State.tvMode ? 'Desativar modo TV' : 'Ativar modo TV'),
        el('a', { href: '#/plans', role: 'menuitem' }, el('span', { html: ICONS.star }), 'Planos e assinatura'),
        el('button', { type: 'button', role: 'menuitem', onclick: () => { closeProfileMenu(); openReportErrorModal(); } }, el('span', { html: ICONS.alert }), 'Reportar erro'),
        State.user.role !== 'user'
          ? el('a', { href: 'admin', role: 'menuitem' }, el('span', { html: ICONS.list }), 'Painel administrativo')
          : null,
        el('div', { class: 'sep' }),
        el('button', { type: 'button', role: 'menuitem', onclick: () => { closeProfileMenu(); logout(); } }, el('span', { html: ICONS.logout }), 'Sair'),
      );
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        menu.classList.toggle('open');
        btn.setAttribute('aria-expanded', menu.classList.contains('open') ? 'true' : 'false');
      });
      document.addEventListener('click', closeProfileMenu);
      menu.append(btn, dropdown);
    }
    const accountArea = menu || el('button', { class: 'btn btn-primary btn-sm', type: 'button', text: 'Entrar', onclick: () => openAuthGate() });

    return el('header', { class: 'topbar' },
      el('a', { class: 'brand', href: '#/home' }, brandLogo()),
      nav,
      el('div', { class: 'topbar-right' },
        searchForm,
        accountArea,
      ),
    );
  }

  function buildBottomNav(active) {
    const nav = el('nav', { class: 'bottom-nav', 'aria-label': 'Navegacao' });
    const items = [
      { id: 'home', label: 'Inicio', href: '#/home', icon: ICONS.home },
      { id: 'movies', label: 'Filmes', href: '#/movies', icon: ICONS.film },
      { id: 'series', label: 'Series', href: '#/series', icon: ICONS.series },
      { id: 'animation', label: 'Animação', href: '#/animacao', icon: ICONS.star },
      { id: 'live', label: 'Ao vivo', href: '#/live', icon: ICONS.tv },
      { id: 'tv', label: 'TV', href: '#', icon: ICONS.cast, cast: true },
    ];
    items.forEach((i) => nav.appendChild(el('a', {
      href: i.href,
      class: active === i.id ? 'active' : '',
      onclick: i.cast ? (e) => { e.preventDefault(); openHomeCast(); } : null,
    }, el('span', { html: i.icon }), el('span', { text: i.label }))));
    return nav;
  }

  function buildFooter() {
    return el('footer', { class: 'footer' },
      el('span', { text: `${State.siteName} — plataforma de conteudos autorizados.` }),
      el('a', { href: '#/account', text: 'Minha conta' }),
      el('a', { href: '#/history', text: 'Historico' }),
      el('a', { href: 'sobre', text: 'Sobre' }),
      el('a', { href: 'termos', text: 'Termos' }),
      el('a', { href: 'contato', text: 'Contato' }),
      el('a', { href: 'politica-de-privacidade', text: 'Privacidade' }),
      el('a', { href: 'exclusao-de-dados', text: 'Excluir meus dados' }),
      el('button', { class: 'footer-tv', type: 'button', text: State.tvMode ? 'Sair do modo TV' : 'Modo TV', onclick: () => setTvMode(!State.tvMode) }),
      el('span', { style: 'margin-left:auto', text: 'Use apenas fontes com autorizacao de distribuicao.' }),
      el('span', { class: 'footer-dev' }, 'Desenvolvidor por: ', el('a', { href: 'https://www.agenciawd.com.br', target: '_blank', rel: 'noopener', 'aria-label': 'WD Soluções Digitais LTDA', title: 'WD Soluções Digitais LTDA' }, el('img', { src: 'assets/img/wd-logo.png?v=20261360', alt: 'WD Soluções Digitais LTDA', loading: 'lazy' }))),
    );
  }

  function mount(active, ...nodes) {
    clear(app);
    app.append(buildTopbar(active), ...nodes, buildBottomNav(active), buildFooter());
    window.scrollTo({ top: 0, behavior: 'auto' });
    if (State.tvMode) setTimeout(tvEnsureFocus, 350);
  }

  function loadErrorView(message, retry) {
    return el('div', { class: 'empty-state' },
      el('h2', { text: 'Nao foi possivel carregar' }),
      el('p', { text: message || 'Tente novamente.' }),
      el('button', { class: 'btn btn-primary', type: 'button', text: 'Tentar novamente', onclick: retry }),
    );
  }

  /* ================= Inicio ================= */
  async function renderHome() {
    const heroSlot = el('div', {});
    heroSlot.appendChild(el('div', { class: 'hero' }, el('div', { class: 'skel skel-hero', style: 'position:absolute;inset:0' })));
    const rowsSlot = el('div', { class: 'rows' });
    for (let i = 0; i < 3; i++) rowsSlot.appendChild(skeletonRow());
    const page = el('main', { class: 'page', id: 'main' }, heroSlot, rowsSlot);
    mount('home', page);

    let data;
    try {
      data = await API.get('home');
    } catch (err) {
      clear(heroSlot);
      heroSlot.appendChild(el('div', { style: 'padding-top:90px' }, loadErrorView(err.message, renderHome)));
      return;
    }
    clear(heroSlot);
    clear(rowsSlot);
    State.home = data;

    if (data.empty && data.rows.length === 0) {
      heroSlot.appendChild(el('div', { style: 'padding-top:calc(var(--header-h) + 30px)' },
        emptyState('Seu catalogo esta vazio',
          'Nenhum conteudo foi importado ainda. O administrador deve cadastrar uma lista M3U no painel administrativo para popula o catalogo.',
          'Depois da importacao, filmes, series e canais aparecem aqui automaticamente.',
          State.user && State.user.role !== 'user' ? el('a', { class: 'btn btn-primary', href: 'admin', text: 'Abrir painel administrativo' }) : null)));
      return;
    }

    const hero = el('div', { class: 'hero' });
    const bg = el('div', { class: 'hero-bg' });
    hero.appendChild(bg);
    const content = el('div', { class: 'hero-content' });
    hero.appendChild(content);
    heroSlot.appendChild(hero);
    heroSlot.appendChild(streamingLogosBlock());

    const slides = (data.hero.length ? data.hero : data.rows.flatMap((r) => r.items).filter((x) => x.type !== 'live')).slice(0, 10);
    let index = 0;
    const renderSlide = () => {
      const item = slides[index];
      if (!item) { hero.classList.add('hidden'); return; }
      clear(bg);
      const heroSrc = item.backdrop ? tmdbImage(item.backdrop, 'w1280') : item.poster;
      const media = safeImage(heroSrc, item.name, item.name, {
        srcset: item.backdrop ? `${tmdbImage(heroSrc, 'w780')} 780w, ${heroSrc} 1280w` : null,
        sizes: '100vw',
        fetchpriority: 'high',
      });
      bg.appendChild(media);
      const heroImg = media.querySelector('img');
      if (heroImg) {
        heroImg.loading = 'eager';
        heroImg.fetchPriority = 'high';
        if (!item.backdrop) heroImg.style.objectPosition = '50% 24%';
      }
      clear(content);
      content.append(
        el('span', { class: 'hero-kicker', text: item.trending ? 'Em alta agora' : (item.type === 'series' ? 'Serie em destaque' : 'Filme em destaque') }),
        el('h1', { text: item.name }),
        el('div', { class: 'hero-meta' },
          item.year ? el('span', { text: String(item.year) }) : null,
          item.genre ? el('span', { text: item.genre }) : null,
          item.type === 'series' && item.season_count ? el('span', { text: `${item.season_count} temporada${item.season_count > 1 ? 's' : ''}` }) : null,
          ageBadge(item.age_rating),
          el('span', { class: 'hero-votes' }, voteStatsNode(item)),
        ),
        el('p', { class: 'hero-desc', text: item.description || (item.genre ? `${item.name} — ${item.genre}.` : 'Disponivel no seu catalogo.') }),
        el('div', { class: 'hero-actions' },
          el('button', { class: 'btn btn-light btn-lg', type: 'button', html: `${ICONS.play}<span>Assistir</span>`, onclick: () => playItem(item) }),
          heroListButton(item),
          el('button', { class: 'btn btn-ghost btn-lg', type: 'button', html: `${ICONS.info}<span>Mais informacoes</span>`, onclick: () => go(`/title/${item.type}/${item.id}`) }),
        ),
        (() => {
          const holder = el('div', { class: 'hero-dots', style: 'margin-top:26px' });
          slides.forEach((_, i) => {
            const d = el('button', { type: 'button', tabindex: '-1', 'aria-label': `Destaque ${i + 1}`, class: i === index ? 'active' : '' });
            d.addEventListener('click', () => { index = i; renderSlide(); restartHeroTimer(); });
            holder.appendChild(d);
          });
          return holder;
        })(),
      );
    };
    let heroTimer = null;
    const restartHeroTimer = () => {
      clearInterval(heroTimer);
      if (slides.length > 1) {
        heroTimer = setInterval(() => {
          index = (index + 1) % slides.length;
          renderSlide();
        }, 9000);
        State.heroTimer = heroTimer;
      }
    };
    const goSlide = (dir) => {
      if (slides.length < 2) return;
      index = (index + dir + slides.length) % slides.length;
      renderSlide();
      restartHeroTimer();
    };
    let touchX = 0;
    let touchY = 0;
    hero.addEventListener('touchstart', (e) => {
      const t = e.changedTouches && e.changedTouches[0];
      if (!t) return;
      touchX = t.clientX;
      touchY = t.clientY;
    }, { passive: true });
    hero.addEventListener('touchend', (e) => {
      const t = e.changedTouches && e.changedTouches[0];
      if (!t) return;
      const dx = t.clientX - touchX;
      const dy = t.clientY - touchY;
      if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.3) {
        goSlide(dx < 0 ? 1 : -1);
      }
    }, { passive: true });

    renderSlide();
    restartHeroTimer();

    data.rows.forEach((row, i) => {
      // As primeiras linhas entram na hora; as demais so quando se aproximam
      // da area visivel, para a home abrir mais rapido.
      rowsSlot.appendChild(i < 2 ? createRow(row) : lazyRow(row));
    });
    rowsSlot.appendChild(seoHomeBlock());
  }

  function seoHomeBlock() {
    const faq = [
      ['O que é a RECFLIX?', 'A RECFLIX é uma plataforma de streaming que organiza filmes, séries, animações e canais ao vivo de listas M3U autorizadas pelo administrador.'],
      ['Quais conteúdos estão disponíveis na RECFLIX?', 'O catálogo inclui filmes, séries, animações e canais ao vivo. Cada categoria e cada título aparecem conforme a lista M3U cadastrada.'],
      ['De onde vêm as capas, sinopses e elencos?', 'As informações vêm do TMDB, fonte principal, e do TVmaze, que completa apenas campos ausentes. A lista M3U continua sendo a fonte de reprodução.'],
      ['A RECFLIX hospeda os vídeos?', 'Não. A plataforma reproduz os endereços de transmissão presentes na lista cadastrada pelo administrador.'],
      ['A RECFLIX funciona no celular e na TV?', 'Sim. A interface se adapta a celular, tablet, computador e telas grandes. O acesso depende do plano definido pelo administrador.'],
      ['Como encontro um filme ou uma série?', 'Use a busca pelo nome ou navegue pelas categorias e pelos rankings de mais assistidos da página inicial.'],
    ];
    return el('section', { class: 'seo-block', 'aria-labelledby': 'sobre-recflix' },
      el('h2', { id: 'sobre-recflix', text: 'Sobre a RECFLIX' }),
      el('p', { text: 'A RECFLIX é uma plataforma de streaming que organiza filmes, séries, animações e canais ao vivo de listas M3U autorizadas pelo administrador. O objetivo é reunir o catálogo em um só lugar, com busca, categorias, rankings de mais assistidos e histórico por perfil.' }),
      el('p', { text: 'As capas, sinopses e elencos vêm do TMDB, fonte principal, e do TVmaze, que completa apenas os campos ausentes. A reprodução usa os endereços da lista cadastrada. Assim, o catálogo continua disponível mesmo quando um serviço de metadados está fora do ar.' }),
      el('h2', { text: 'Perguntas frequentes' }),
      el('div', { class: 'seo-faq' }, faq.map(([question, answer]) => el('details', {},
        el('summary', { text: question }),
        el('p', { text: answer }),
      ))),
    );
  }

  function streamingLogosBlock() {
    const logos = [
      { src: 'assets/img/netflix.png', alt: 'Netflix' },
      { src: 'assets/img/Disney.png', alt: 'Disney+' },
      { src: 'assets/img/hbo.png', alt: 'HBO Max' },
      { src: 'assets/img/prime.png', alt: 'Prime Video' },
      { src: 'assets/img/crunchyroll.png', alt: 'Crunchyroll' },
      { src: 'assets/img/apple.png', alt: 'Apple TV+' },
      { src: 'assets/img/paramount.png', alt: 'Paramount+' },
      { src: 'assets/img/hulu.png', alt: 'Hulu' },
    ];
    const track = el('div', { class: 'streaming-logos' });
    logos.forEach((l) => track.appendChild(el('img', { src: l.src, alt: l.alt, loading: 'lazy', decoding: 'async' })));
    track.addEventListener('wheel', (e) => {
      if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) {
        e.preventDefault();
        track.scrollLeft += e.deltaY;
      }
    }, { passive: false });
    return track;
  }

  function heroListButton(item) {
    const label = item.in_list ? 'Minha lista' : 'Adicionar a minha lista';
    const btn = el('button', { class: 'btn btn-ghost btn-lg', type: 'button', html: `${item.in_list ? ICONS.check : ICONS.plus}<span>${label}</span>` });
    btn.addEventListener('click', async () => {
      if (!State.user) { openAuthGate(); return; }
      try {
        const res = await API.post('list/toggle', { content_id: item.id });
        item.in_list = res.in_list;
        btn.innerHTML = `${res.in_list ? ICONS.check : ICONS.plus}<span>${res.in_list ? 'Minha lista' : 'Adicionar a minha lista'}</span>`;
        toast(res.in_list ? 'Adicionado a minha lista.' : 'Removido da minha lista.', 'info');
      } catch (err) { toast(err.message, 'error'); }
    });
    return btn;
  }

  /* ================= Catalogo ================= */
  const TYPE_LABEL = { movie: 'Filmes', series: 'Series', animation: 'Animação', anime: 'Animes', dorama: 'Doramas', live: 'Canais ao vivo' };

  async function renderBrowse(type, kind = null) {
    const labelType = kind ? kind : type;
    const page = el('main', { class: 'page', id: 'main' });
    const top = el('div', { class: 'page-top' },
      el('h1', { text: TYPE_LABEL[labelType] }),
      el('p', { text: type === 'live' ? 'Canais de televisao ao vivo do seu catalogo.' : 'Explore todo o catalogo disponivel.' }),
    );
    const filterBar = el('div', { class: 'filter-bar' });
    const gridSlot = el('div', {});
    const moreSlot = el('div', { class: 'load-more-wrap' });
    page.append(top, filterBar, gridSlot, moreSlot);
    mount(kind === 'animation' ? 'animation' : type === 'movie' ? 'movies' : type === 'series' ? 'series' : 'live', page);
    gridSlot.appendChild(skeletonGrid(12));

    const state = { page: 1, items: [], category: 0, sort: 'recent', pages: 1, q: '' };
    let categories = [];

    const load = async (append) => {
      if (!append) gridSlot.replaceChildren(skeletonGrid(12));
      moreSlot.replaceChildren();
      try {
        const endpoint = kind === 'animation' ? 'animations' : kind === 'anime' ? 'animes' : kind === 'dorama' ? 'doramas' : (type === 'series' ? 'series' : type === 'movie' ? 'movies' : 'live');
        const res = await API.get(endpoint, {
          page: state.page,
          category: state.category,
          sort: state.sort,
          q: state.q,
          per_page: type === 'live' ? 60 : 24,
        });
        categories = res.categories || [];
        if (append) state.items = state.items.concat(res.items);
        else state.items = res.items;
        state.pages = res.pagination.pages;
        gridSlot.replaceChildren(renderList(state.items));
        if (type === 'live' && res.items.length) {
          State.liveQueue = res.items.map((i) => ({ id: i.id, name: i.name }));
        }
        if (!state.items.length) {
          gridSlot.replaceChildren(emptyState('Nada encontrado', 'Nao ha conteudos nesta categoria.', type === 'live' ? 'Cadastre uma lista com canais no painel administrativo.' : 'Tente outra categoria ou outro termo de busca.'));
        }
        if (state.page < state.pages) {
          moreSlot.appendChild(el('button', {
            class: 'btn btn-outline', type: 'button', text: 'Carregar mais',
            onclick: async (e) => {
              e.currentTarget.disabled = true;
              state.page += 1;
              await load(true);
            },
          }));
        }
        renderFilters();
      } catch (err) {
        gridSlot.replaceChildren(loadErrorView(err.message, () => load(false)));
      }
    };

    const renderList = (items) => createGrid(items, { live: type === 'live' });

    function renderFilters() {
      filterBar.replaceChildren();
      const chips = el('div', { class: 'chips' });
      const all = el('button', { class: `chip${state.category === 0 ? ' active' : ''}`, type: 'button', text: 'Todos' });
      all.addEventListener('click', () => { state.category = 0; state.page = 1; load(false); });
      chips.appendChild(all);
      categories.forEach((cat) => {
        const chip = el('button', { class: `chip${state.category === cat.id ? ' active' : ''}`, type: 'button', text: `${cat.name} (${cat.total})` });
        chip.addEventListener('click', () => { state.category = cat.id; state.page = 1; load(false); });
        chips.appendChild(chip);
      });
      const sort = el('select', { class: 'select', 'aria-label': 'Ordenar' });
      [['recent', 'Mais recentes'], ['az', 'A-Z'], ['year', 'Ano'], ['popular', 'Mais assistidos']].forEach(([v, l]) => sort.appendChild(el('option', { value: v, text: l, selected: state.sort === v })));
      sort.addEventListener('change', () => { state.sort = sort.value; state.page = 1; load(false); });
      filterBar.append(chips, sort);
    }

    await load(false);
  }

  /* ================= Detalhes / TMDB ================= */
  function openTrailer(video) {
    if (!video || !video.embed) return;
    const frame = el('iframe', {
      src: video.embed + '?autoplay=1&rel=0',
      title: video.name || 'Trailer',
      allow: 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture',
      allowfullscreen: 'true',
      style: 'width:100%;aspect-ratio:16/9;border:0;border-radius:10px;display:block',
    });
    modal({ title: video.name || 'Trailer oficial', body: frame, wide: true });
  }

  function openLightbox(url) {
    if (!url) return;
    const overlay = el('div', { class: 'tmdb-lightbox', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Imagem' },
      el('img', { src: url, alt: '' }),
      el('button', { class: 'tmdb-lightbox-close', type: 'button', 'aria-label': 'Fechar', html: ICONS.close }),
    );
    const close = () => overlay.remove();
    overlay.addEventListener('click', (e) => { if (e.target === overlay || e.target.closest('.tmdb-lightbox-close')) close(); });
    const onKey = (e) => { if (e.key === 'Escape') { close(); document.removeEventListener('keydown', onKey); } };
    document.addEventListener('keydown', onKey);
    document.getElementById('modal-root').appendChild(overlay);
  }

  function tmdbSections(tmdb) {
    const nodes = [];
    if (!tmdb) return nodes;

    if (tmdb.tagline) nodes.push(el('p', { class: 'tmdb-tagline', text: `“${tmdb.tagline}”` }));

    const facts = [
      ['Nota', tmdb.vote_average ? `${Number(tmdb.vote_average).toFixed(1)}/10` : null],
      ['Avaliacoes', tmdb.vote_count ? `${tmdb.vote_count}` : null],
      ['Duracao', tmdb.runtime ? `${tmdb.runtime} min${tmdb.media_type === 'tv' ? '/ep' : ''}` : null],
      ['Temporadas', tmdb.media_type === 'tv' ? `${tmdb.number_of_seasons || 0} temporada(s)` : null],
      ['Episodios', tmdb.media_type === 'tv' ? `${tmdb.number_of_episodes || 0} episodio(s)` : null],
      ['Lancamento', tmdb.release_date || null],
      ['Classificacao', tmdb.age_rating ? `${tmdb.age_rating} anos` : null],
      ['Idioma original', tmdb.original_language ? String(tmdb.original_language).toUpperCase() : null],
      ['Pais de origem', tmdb.countries && tmdb.countries.length ? tmdb.countries.join(', ') : null],
      ['Status', tmdb.status || null],
      ['Generos', tmdb.genres && tmdb.genres.length ? tmdb.genres.join(', ') : null],
      ['Complemento', tmdb.sources && tmdb.sources.tvmaze && tmdb.sources.tvmaze.matched ? 'TVmaze' : null],
    ].filter(([, value]) => value);
    if (facts.length) {
      nodes.push(el('div', { class: 'tmdb-facts' }, facts.map(([label, value]) => el('div', {},
        el('span', { text: label }),
        el('strong', { text: value }),
      ))));
    }

    if (tmdb.videos && tmdb.videos.length) {
      nodes.push(el('section', { class: 'tmdb-block' },
        el('h2', { class: 'section-title', text: 'Trailers e videos' }),
        el('div', { class: 'tmdb-videos' }, tmdb.videos.map((video) => el('button', {
          class: 'tmdb-video', type: 'button',
          onclick: () => openTrailer(video),
        },
          el('span', { class: 'play-icon', html: ICONS.play }),
          el('span', { class: 'txt' },
            el('strong', { text: video.name }),
            el('span', { text: video.type }),
          ),
        ))),
      ));
    }

    const cast = tmdb.credits && tmdb.credits.cast ? tmdb.credits.cast : [];
    if (cast.length) {
      nodes.push(el('section', { class: 'tmdb-block' },
        el('h2', { class: 'section-title', text: 'Elenco principal' }),
        el('div', { class: 'cast-grid' }, cast.map((person) => el('div', { class: 'cast-card' },
          person.profile_url
            ? el('img', { src: person.profile_url, alt: person.name, loading: 'lazy', decoding: 'async' })
            : el('span', { class: 'cast-fallback', text: (person.name || '?').charAt(0) }),
          el('div', { class: 'txt' },
            el('strong', { text: person.name }),
            person.character ? el('span', { text: person.character }) : null,
          ),
        ))),
      ));
    }

    const crew = (tmdb.credits && tmdb.credits.crew) || {};
    const groups = [
      ['Direcao', crew.director || []],
      ['Criacao', crew.creator || []],
      ['Roteiro', crew.writer || []],
      ['Producao', crew.producer || []],
    ].filter(([, list]) => list.length);
    if (groups.length || (crew.crew && crew.crew.length)) {
      const crewBlock = el('section', { class: 'tmdb-block' }, el('h2', { class: 'section-title', text: 'Producao e equipe' }));
      if (groups.length) {
        crewBlock.appendChild(el('div', { class: 'crew-grid' }, groups.map(([label, list]) => el('div', { class: 'crew-group' },
          el('span', { text: label }),
          el('strong', { text: list.join(', ') }),
        ))));
      }
      if (crew.crew && crew.crew.length) {
        crewBlock.appendChild(el('div', { class: 'crew-tags' }, crew.crew.map((member) => el('span', { class: 'crew-tag', text: `${member.name} · ${member.job}` }))));
      }
      nodes.push(crewBlock);
    }

    const images = tmdb.images || {};
    const gallery = [].concat(images.backdrops || [], images.posters || []).slice(0, 14);
    if (gallery.length) {
      nodes.push(el('section', { class: 'tmdb-block' },
        el('h2', { class: 'section-title', text: 'Galeria de imagens' }),
        el('div', { class: 'gallery-grid' }, gallery.map((image) => el('button', {
          class: 'gallery-item', type: 'button', 'aria-label': 'Ampliar imagem',
          onclick: () => openLightbox(image.url),
        }, el('img', { src: image.url, alt: '', loading: 'lazy', decoding: 'async' })))),
      ));
    }

    if (tmdb.media_type === 'tv' && tmdb.seasons && tmdb.seasons.length) {
      nodes.push(el('section', { class: 'tmdb-block' },
        el('h2', { class: 'section-title', text: 'Temporadas' }),
        el('div', { class: 'season-summary' }, tmdb.seasons.map((season) => el('div', { class: 'season-summary-item' },
          season.poster_url ? el('img', { src: season.poster_url, alt: season.name, loading: 'lazy' }) : null,
          el('div', { class: 'txt' },
            el('strong', { text: season.name }),
            el('span', { text: `${season.episode_count} episodio(s)${season.air_date ? ' · ' + season.air_date : ''}` }),
            season.overview ? el('p', { text: season.overview }) : null,
          ),
        ))),
      ));
    }

    if (tmdb.recommendations && tmdb.recommendations.length) {
      nodes.push(el('section', { class: 'tmdb-block' },
        el('h2', { class: 'section-title', text: 'Recomendados' }),
        el('div', { class: 'tmdb-rec-track' }, tmdb.recommendations.map((rec) => {
          const item = el('button', { class: 'tmdb-rec-card', type: 'button', 'aria-label': rec.title },
            el('span', { class: 'poster' }, rec.poster_url ? el('img', { src: rec.poster_url, alt: rec.title, loading: 'lazy' }) : null),
            el('span', { class: 'txt' },
              el('strong', { text: rec.title }),
              el('span', { text: [rec.year, rec.vote_average ? `★ ${Number(rec.vote_average).toFixed(1)}` : null].filter(Boolean).join(' · ') || (rec.media_type === 'tv' ? 'Serie' : 'Filme') }),
            ),
          );
          item.addEventListener('click', () => go(`/search?q=${encodeURIComponent(rec.title)}`));
          return item;
        })),
      ));
    }
    return nodes;
  }

  /* ================= Detalhes ================= */
  async function renderDetails(type, id) {
    const page = el('main', { class: 'page', id: 'main' });
    page.appendChild(el('div', { style: 'padding-top:100px' }, el('div', { class: 'grid' }, ...[1, 2, 3, 4, 5].map(() => el('div', { class: 'skel skel-card', style: 'width:100%' })))));
    mount('', page);

    let item;
    try {
      item = await API.get('item', { id });
    } catch (err) {
      page.replaceChildren(loadErrorView(err.message, () => renderDetails(type, id)));
      return;
    }

    clear(page);
    const tmdb = item.tmdb || null;
    const hero = el('section', { class: 'detail-hero' });
    const bg = el('div', { class: 'hero-bg' });
    bg.appendChild(safeImage(item.backdrop || item.poster, item.name, item.name));
    hero.appendChild(bg);
    const info = el('div', { class: 'detail-grid' });
    const poster = el('div', { class: 'detail-poster' });
    poster.appendChild(safeImage(item.poster, item.name, item.name));
    const text = el('div', { class: 'detail-info' });
    const genresText = item.genre || (tmdb && tmdb.genres ? tmdb.genres.join(', ') : '');
    text.append(
      el('h1', { text: item.name }),
      tmdb && tmdb.original_title && tmdb.original_title !== item.name ? el('p', { class: 'detail-original', text: tmdb.original_title }) : null,
      el('div', { class: 'detail-meta' },
        item.year ? el('span', { text: String(item.year) }) : null,
        item.type === 'series' ? el('span', { text: `${item.season_count} temporada${item.season_count === 1 ? '' : 's'} · ${item.episode_count} episodio${item.episode_count === 1 ? '' : 's'}` }) : null,
        item.type === 'live' ? el('span', { class: 'badge-live', text: 'AO VIVO' }) : null,
        genresText ? el('span', { text: genresText }) : null,
        ageBadge(item.age_rating || (tmdb && tmdb.age_rating)),
        tmdb && tmdb.vote_average ? el('span', { class: 'detail-rating', html: `${ICONS.star}<b>${Number(tmdb.vote_average).toFixed(1)}</b><small>(${tmdb.vote_count || 0})</small>` }) : null,
      ),
      el('p', { class: 'detail-desc', text: item.description || (tmdb && tmdb.overview) || 'Sinopse nao disponivel. Os dados vem da lista M3U e podem ser completados pelo administrador.' }),
      el('div', { class: 'detail-actions' },
        el('button', { class: 'btn btn-light btn-lg', type: 'button', html: `${ICONS.play}<span>${item.history && item.history.position > 10 ? 'Continuar assistindo' : item.type === 'live' ? 'Assistir ao vivo' : 'Assistir agora'}</span>`, onclick: () => playFromDetails(item) }),
        tmdb && tmdb.videos && tmdb.videos.length ? el('button', { class: 'btn btn-ghost btn-lg', type: 'button', html: `${ICONS.play}<span>Trailer</span>`, onclick: () => openTrailer(tmdb.videos[0]) }) : null,
        heroListButton(item),
        el('button', { class: 'btn btn-ghost', type: 'button', html: `${ICONS.back}<span>Voltar</span>`, onclick: () => history.length > 1 ? history.back() : go('/home') }),
      ),
      el('div', { class: 'detail-rating-box' },
        el('span', { class: 'rating-title', text: 'Você gostou?' }),
        createVoteControl(item, {
          before: () => {
            if (!State.user) { openAuthGate(); return false; }
            if (!State.profile) { State.pendingAction = () => route(); toast('Escolha um perfil para avaliar.', 'info'); go('/profiles'); return false; }
            return true;
          },
        }).node,
      ),
    );
    info.append(poster, text);
    hero.appendChild(info);
    page.appendChild(hero);
    const body = el('div', { class: 'detail-body' });
    if (tmdb) {
      tmdbSections(tmdb).forEach((node) => body.appendChild(node));
    }
    if (item.type === 'series' && item.seasons.length) {
      const preferredSeason = item.history && item.history.episode_id
        ? (item.seasons.find((s) => s.episodes.some((e) => e.id === item.history.episode_id)) || item.seasons[0]).season
        : item.seasons[0].season;
      const select = el('select', { class: 'select season-select', 'aria-label': 'Temporada' });
      item.seasons.forEach((s) => select.appendChild(el('option', { value: s.season, text: `Temporada ${s.season}`, selected: s.season === preferredSeason })));
            const listWrap = el('div', { class: 'episodes' });
      const renderSeason = (seasonNumber) => {
        const season = item.seasons.find((s) => s.season === Number(seasonNumber));
        const tmdbSeason = tmdb && Array.isArray(tmdb.seasons) ? tmdb.seasons.find((s) => Number(s.season) === Number(seasonNumber)) : null;
        const tmdbEpisodes = {};
        ((tmdbSeason && tmdbSeason.episodes) || []).forEach((e) => { tmdbEpisodes[e.episode] = e; });

        listWrap.replaceChildren();
        if (tmdbSeason && tmdbSeason.overview) {
          listWrap.appendChild(el('p', { class: 'tmdb-season-overview', text: tmdbSeason.overview }));
        }
        (season ? season.episodes : []).forEach((ep) => {
          const isCurrent = item.history && item.history.episode_id === ep.id;
          const tmdbEp = tmdbEpisodes[ep.episode] || {};
          const description = ep.description || tmdbEp.overview || (isCurrent ? 'Continue de onde parou' : `Temporada ${ep.season} · Episodio ${ep.episode}`);
          const btn = el('button', { class: 'episode', type: 'button', dataset: { episode: String(ep.id), content: String(item.id) } },
            el('span', { class: 'num', text: String(ep.episode) }),
            el('span', { class: 'thumb' }, safeImage(ep.still || tmdbEp.still_url || item.poster, '', item.name)),
            el('span', { class: 'txt' },
              el('strong', { text: ep.name || tmdbEp.name || `Episodio ${ep.episode}` }),
              el('span', { text: description }),
            ),
            el('span', { class: 'dur', text: isCurrent ? 'Continuar' : 'Assistir' }),
          );
          btn.addEventListener('click', () => {
            State.lastEpisodeKey = { content: item.id, episode: ep.id };
            if (ensureCanPlay(() => Player.open(item.id, ep.id))) Player.open(item.id, ep.id);
          });
          listWrap.appendChild(btn);
        });
        if (!listWrap.childNodes.length) listWrap.appendChild(el('p', { style: 'color:#8c8c8c', text: 'Nenhum episodio nesta temporada.' }));
      };
      select.addEventListener('change', () => renderSeason(select.value));
      body.append(el('div', { class: 'section-title' }, 'Episodios', select), listWrap);
      renderSeason(preferredSeason);
    } else if (item.type === 'live') {
      body.append(el('div', { class: 'section-title' }, 'Sobre o canal'),
        el('p', { style: 'color:#b3b3b3;max-width:700px', text: `Categoria: ${item.genre || 'Outros'}. Transmissao ao vivo. Use as teclas do controle remoto ou o menu do player para trocar de canal.` }));
    } else {
      body.append(el('div', { class: 'section-title' }, 'Sobre este titulo'),
        el('p', { style: 'color:#b3b3b3;max-width:700px', text: item.description || 'Sinopse nao disponivel.' }));
    }
    page.appendChild(body);
    window.scrollTo({ top: 0 });
  }

  function playFromDetails(item) {
    if (!ensureCanPlay(() => playFromDetails(item))) return;
    if (item.type === 'series') {
      const first = item.seasons.flatMap((s) => s.episodes)[0];
      if (!first) { toast('Esta serie nao tem episodios disponiveis.', 'error'); return; }
      Player.open(item.id, (item.history && item.history.episode_id) || first.id);
    } else {
      Player.open(item.id, null, item.type === 'live' && State.liveQueue ? { queue: State.liveQueue, index: Math.max(0, State.liveQueue.findIndex((c) => c.id === item.id)) } : {});
    }
  }

  /* ================= Minha lista / historico ================= */
  async function renderMyList() {
    const page = el('main', { class: 'page', id: 'main' });
    page.appendChild(el('div', { class: 'page-top' }, el('h1', { text: 'Minha lista' }), el('p', { text: 'Titulos salvos neste perfil.' })));
    const slot = el('div', {});
    page.append(slot);
    mount('mylist', page);
    slot.appendChild(skeletonGrid(10));
    try {
      const items = await API.get('list');
      if (!items.length) {
        slot.replaceChildren(emptyState('Sua lista esta vazia', 'Adicione filmes e series com o botao + nos cards para encontra-los aqui.', 'Cada perfil tem a propria lista.'));
        return;
      }
      slot.replaceChildren(createGrid(items));
    } catch (err) {
      slot.replaceChildren(loadErrorView(err.message, renderMyList));
    }
  }

  async function renderHistory() {
    const page = el('main', { class: 'page', id: 'main' });
    page.appendChild(el('div', { class: 'page-top' }, el('h1', { text: 'Historico' }), el('p', { text: 'Continue de onde parou.' })));
    const slot = el('div', {});
    page.appendChild(slot);
    mount('', page);
    slot.appendChild(skeletonGrid(10));
    try {
      const res = await API.get('history');
      if (!res.items.length) {
        slot.replaceChildren(emptyState('Nenhum historico ainda', 'Os titulos que voce assistir aparecem aqui.', ''));
        return;
      }
      const list = el('div', { class: 'episodes', style: 'padding:0 4vw 20px' });
      res.items.forEach((item) => {
        const row = el('div', { class: 'episode', style: 'grid-template-columns:96px 1fr auto' },
          el('div', { class: 'thumb', style: 'width:96px' }, safeImage(item.poster, item.name, item.name)),
          el('div', { class: 'txt' },
            el('strong', { text: item.name }),
            el('span', { text: `${item.watched_at || ''} · ${item.progress || 0}% assistido` }),
            (() => {
              const bar = el('div', { class: 'progress-bar', style: 'position:static;margin-top:8px;width:180px;max-width:100%' }, el('span', { style: `width:${item.progress || 0}%` }));
              return bar;
            })(),
          ),
          el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
            el('button', { class: 'btn btn-light btn-sm', type: 'button', text: 'Assistir', onclick: () => playItem(item) }),
            el('button', {
              class: 'btn btn-ghost btn-sm', type: 'button', text: 'Remover',
              onclick: async (e) => {
                e.currentTarget.disabled = true;
                try {
                  await API.post('history/remove', { content_id: item.id });
                  row.remove();
                  toast('Removido do historico.', 'info');
                } catch (err) { toast(err.message, 'error'); e.currentTarget.disabled = false; }
              },
            }),
          ),
        );
        list.appendChild(row);
      });
      slot.replaceChildren(list);
    } catch (err) {
      slot.replaceChildren(loadErrorView(err.message, renderHistory));
    }
  }

  /* ================= Busca ================= */
  async function renderSearch(initialQuery) {
    const page = el('main', { class: 'page', id: 'main' });
    page.appendChild(el('div', { class: 'page-top' },
      el('h1', { text: 'Pesquisa' }),
      el('p', { text: 'Busque por nome, genero e categoria.' })));
    const input = el('input', { class: 'input', type: 'search', placeholder: 'O que voce quer assistir?', value: initialQuery, style: 'max-width:520px' });
    page.appendChild(el('div', { class: 'filter-bar' }, el('div', { style: 'width:100%;max-width:520px' }, input)));
    const summary = el('div', { class: 'search-summary' });
    const slot = el('div', {});
    page.append(summary, slot);
    mount('', page);

    let term = initialQuery;
    const run = async (value) => {
      term = value.trim();
      if (term.length < 2) {
        summary.textContent = 'Digite pelo menos 2 caracteres.';
        slot.replaceChildren();
        return;
      }
      summary.textContent = 'Buscando...';
      slot.replaceChildren(skeletonGrid(8));
      try {
        const res = await API.get('search', { q: term });
        history.replaceState(null, '', `#/search?q=${encodeURIComponent(term)}`);
        summary.textContent = `${res.total} resultado${res.total === 1 ? '' : 's'} para "${term}"`;
        clear(slot);
        if (!res.total) {
          slot.appendChild(emptyState('Nenhum resultado', `Nao encontramos nada para "${term}".`, 'Tente outro nome ou genero.'));
          return;
        }
        [['Filmes', res.movies], ['Series', res.series], ['Canais ao vivo', res.live]].forEach(([label, items]) => {
          if (!items.length) return;
          const group = el('section', { class: 'search-group' },
            el('div', { class: 'row-head' }, el('h2', { class: 'row-title', text: label }), el('span', { class: 'results-count', text: `${items.length} resultado(s)` })),
            createGrid(items));
          slot.appendChild(group);
        });
      } catch (err) {
        summary.textContent = '';
        slot.replaceChildren(loadErrorView(err.message, () => run(term)));
      }
    };

    input.addEventListener('input', () => {
      clearTimeout(State.searchTimer);
      State.searchTimer = setTimeout(() => run(input.value), 420);
    });
    if (initialQuery) run(initialQuery);
    else { summary.textContent = 'Digite para pesquisar.'; input.focus(); }
  }

  /* ================= Conta ================= */
  async function renderAccount() {
    const page = el('main', { class: 'page', id: 'main' });
    page.appendChild(el('div', { class: 'page-top' }, el('h1', { text: 'Minha conta' }), el('p', { text: State.user.email })));
    const wrap = el('div', { class: 'account-wrap' });
    page.appendChild(wrap);
    mount('', page);

    wrap.appendChild(el('section', { class: 'panel' },
      el('h2', { text: 'Perfis' }),
      el('p', { class: 'muted', text: 'Cada perfil tem historico, favoritos e preferencias proprias.' }),
      (() => {
        const list = el('div', { class: 'profile-list' });
        State.profiles.forEach((p) => {
          list.appendChild(el('div', { class: 'profile-line' },
            avatarNode(p.name, p.avatar),
            el('div', { class: 'grow' },
              el('strong', {}, p.name, Number(p.is_kids) ? el('span', { class: 'kids-tag', style: 'margin-left:8px', text: 'INFANTIL' }) : null),
              el('small', { text: Number(p.id) === Number(State.profile.id) ? 'Perfil atual' : 'Perfil da conta' }),
            ),
            el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Editar', onclick: () => openProfileModal(p) }),
          ));
        });
        list.appendChild(el('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;margin-top:6px' },
          el('button', { class: 'btn btn-outline btn-sm', type: 'button', text: '+ Adicionar perfil', onclick: () => openProfileModal(null) }),
          el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Trocar de perfil', onclick: () => go('/profiles') }),
        ));
        return list;
      })(),
    ));

    const planInfo = el('div', { class: 'plan-current' }, el('span', { class: 'spinner sm' }));
    wrap.appendChild(el('section', { class: 'panel' },
      el('h2', { text: 'Assinatura' }),
      el('p', { class: 'muted', text: 'Plano atual, validade e solicitacoes.' }),
      planInfo,
    ));
    API.get('subscription/status').then((st) => {
      clear(planInfo);
      if (!st || !st.plan) {
        planInfo.appendChild(el('p', { text: 'Nenhum plano disponivel.' }));
        return;
      }
      planInfo.append(
        el('strong', { class: 'plan-name', text: st.plan.name }),
        el('small', { class: 'plan-sub', text: st.plan.price > 0 ? `${money(st.plan.price)} · ${st.plan.period_label}` : 'Com anuncios antes da reproducao' }),
        st.expires_at ? el('small', { class: 'plan-sub', text: `Valido ate ${new Date(String(st.expires_at).replace(' ', 'T')).toLocaleDateString('pt-BR')}` }) : null,
        st.pending ? el('small', { class: 'plan-sub pending', text: `Solicitacao pendente: ${st.pending.plan_name}` }) : null,
        el('div', { class: 'plan-actions', style: 'margin-top:10px' },
          el('a', { class: 'btn btn-primary btn-sm', href: '#/plans', text: 'Ver planos' }),
        ),
      );
    }).catch(() => { clear(planInfo); planInfo.appendChild(el('p', { text: 'Nao foi possivel carregar o plano.' })); });

    const currentPass = el('input', { class: 'input', type: 'password', autocomplete: 'current-password', placeholder: 'Senha atual' });
    const newPass = el('input', { class: 'input', type: 'password', autocomplete: 'new-password', placeholder: 'Nova senha (min. 8)' });
    const msg = el('div', { class: 'form-error' });
    const changeBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Alterar senha' });
    changeBtn.addEventListener('click', async () => {
      msg.classList.remove('show');
      loadingButton(changeBtn, true, 'Salvando...');
      try {
        await API.post('auth/change-password', { current_password: currentPass.value, new_password: newPass.value });
        currentPass.value = '';
        newPass.value = '';
        toast('Senha alterada com sucesso.');
      } catch (err) {
        msg.textContent = err.message;
        msg.classList.add('show');
      } finally {
        loadingButton(changeBtn, false);
      }
    });
    wrap.appendChild(el('section', { class: 'panel' },
      el('h2', { text: 'Seguranca' }),
      el('p', { class: 'muted', text: 'Sua senha e armazenada com hash seguro.' }),
      msg,
      el('div', { style: 'display:grid;gap:10px;max-width:420px' }, currentPass, newPass, el('div', {}, changeBtn)),
    ));

    wrap.appendChild(el('section', { class: 'panel' },
      el('h2', { text: 'Navegacao' }),
      el('p', { class: 'muted', text: 'Modo TV amplia os destaques de foco para uso com controle remoto e teclado.' }),
      el('label', { style: 'display:flex;align-items:center;gap:10px;font-size:14px' },
        (() => {
          const cb = el('input', { type: 'checkbox', checked: State.tvMode });
          cb.addEventListener('change', () => setTvMode(cb.checked));
          return cb;
        })(),
        'Ativar modo TV'),
    ));

    wrap.appendChild(el('section', { class: 'panel' },
      el('h2', { text: 'Conta e sessao' }),
      el('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' },
        el('button', { class: 'btn btn-outline', type: 'button', text: 'Sair da conta', onclick: logout }),
        el('a', { class: 'btn btn-ghost', href: '#/history', text: 'Ver historico' }),
        State.user.role !== 'user' ? el('a', { class: 'btn btn-ghost', href: 'admin', text: 'Painel administrativo' }) : null,
      ),
      el('div', { style: 'margin-top:16px;border-top:1px solid rgba(255,255,255,.08);padding-top:16px;display:flex;gap:10px;flex-wrap:wrap;align-items:center' },
        el('button', { class: 'btn btn-danger', type: 'button', text: 'Excluir minha conta', onclick: () => openDeleteAccountModal() }),
        el('a', { class: 'btn btn-ghost', href: 'exclusao-de-dados', text: 'Como excluir meus dados' }),
      ),
    ));
  }

  function openDeleteAccountModal() {
    const password = el('input', { class: 'input', type: 'password', placeholder: 'Sua senha', autocomplete: 'current-password' });
    const reason = el('textarea', { class: 'textarea', rows: '3', placeholder: 'Motivo (opcional)' });
    const body = el('div', {},
      el('p', { text: 'A exclusao da sua conta e permanente. Seus dados pessoais e informacoes associadas a conta serao removidos conforme nossa Politica de Privacidade. Essa acao podera resultar na perda do acesso a sua assinatura e ao historico da plataforma.' }),
      el('p', { class: 'form-help', style: 'margin-top:8px' }, 'A exclusao da conta Recflix nao cancela necessariamente uma assinatura cobrada pela Google Play ou pelo Mercado Pago. Cancele a assinatura no respectivo gateway, se aplicavel.'),
      el('div', { class: 'field', style: 'margin-top:12px' }, el('label', { text: 'Senha' }), password),
      el('div', { class: 'field' }, el('label', { text: 'Motivo (opcional)' }), reason),
    );
    const confirmBtn = el('button', { class: 'btn btn-danger', type: 'button', text: 'Confirmar exclusao' });
    confirmBtn.addEventListener('click', async () => {
      loadingButton(confirmBtn, true, 'Excluindo...');
      try {
        await API.post('auth/delete-account', { password: password.value, reason: reason.value.trim() });
        toast('Conta excluida com sucesso.');
        State.user = null;
        State.profile = null;
        go('/login');
        route();
      } catch (err) {
        toast(err.message, 'error');
        loadingButton(confirmBtn, false);
      }
    });
    const dlg = modal({
      title: 'Deseja realmente excluir sua conta?',
      body,
      actions: [
        { label: 'Cancelar', variant: 'btn-ghost' },
        { label: 'Confirmar exclusao', variant: 'btn-danger' },
      ],
    });
    dlg.box.querySelector('.modal-actions').replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      confirmBtn,
    );
  }

  /* ================= Acoes de conteudo ================= */
  function openReportErrorModal() {
    const title = el('input', { class: 'input', type: 'text', placeholder: 'Ex.: Filme não está reproduzindo', maxlength: '200', autocomplete: 'off', required: 'required' });
    const description = el('textarea', {
      class: 'textarea',
      rows: '5',
      maxlength: '5000',
      placeholder: 'Descreva o problema encontrado para que nossa equipe possa analisá-lo.',
      required: 'required',
    });
    const error = el('div', { class: 'form-error', role: 'alert' });
    const body = el('div', {},
      el('div', { class: 'field' }, el('label', { text: 'Título do erro' }), title),
      el('div', { class: 'field' }, el('label', { text: 'Descrição do erro' }), description),
      error,
    );
    modal({
      title: 'Reportar um erro',
      body,
      actions: [
        { label: 'Cancelar', variant: 'btn-ghost' },
        {
          label: 'Enviar relatório',
          variant: 'btn-primary',
          onClick: async (e) => {
            error.classList.remove('show');
            const t = title.value.trim();
            const d = description.value.trim();
            if (!t || !d) {
              error.textContent = 'Preencha o título e a descrição do erro.';
              error.classList.add('show');
              (!t ? title : description).focus();
              return false;
            }
            const button = e.currentTarget;
            loadingButton(button, true, 'Enviando...');
            try {
              await API.post('reports/create', { title: t, description: d });
              toast('Seu erro foi reportado com sucesso. Nossa equipe irá analisar o ocorrido.');
            } catch (err) {
              error.textContent = err.message || 'Não foi possível enviar o relatório. Tente novamente.';
              error.classList.add('show');
              loadingButton(button, false);
              return false;
            }
          },
        },
      ],
    });
  }

  /* ================= Acoes de conteudo ================= */
  function openItem(item) {
    State.lastFocusKey = { id: item.id, type: item.type };
    State.lastEpisodeKey = null;
    if (!State.user) {
      openAuthGate(() => go(`/title/${item.type}/${item.id}`));
      return;
    }
    if (item.type === 'live') {
      playItem(item);
    } else {
      go(`/title/${item.type}/${item.id}`);
    }
  }

  function playItem(item) {
    if (!ensureCanPlay(() => playItem(item))) return;
    if (item.type === 'series') {
      go(`/title/series/${item.id}`);
      return;
    }
    if (item.type === 'live') {
      const queue = State.liveQueue;
      const index = queue ? queue.findIndex((c) => c.id === item.id) : -1;
      Player.open(item.id, null, queue && index >= 0 ? { queue, index } : {});
    } else {
      Player.open(item.id, null);
    }
  }

  function onPlayerClosed() {
    const hash = location.hash || '#/home';
    if (hash === '#/home' || hash.startsWith('#/mylist') || hash.startsWith('#/history') || hash.startsWith('#/live')) {
      route();
    }
    if (State.tvMode) setTimeout(() => restoreTvFocus(), 300);
  }

  /* ================= Modo TV / controle remoto ================= */
  function setTvMode(on) {
    State.tvMode = !!on;
    try { localStorage.setItem('recflix_tv', State.tvMode ? '1' : '0'); } catch (e) { /* modo privado */ }
    document.body.classList.toggle('tv-mode', State.tvMode);
    document.querySelectorAll('.tv-toggle').forEach((btn) => { btn.textContent = State.tvMode ? 'Sair do modo TV' : 'Modo TV'; });
    toast(State.tvMode ? 'Modo TV ativado. Use as setas e OK do controle.' : 'Modo TV desativado.', 'info');
    if (State.tvMode) {
      setTimeout(() => { tvEnsureFocus(); focusFirst(); }, 120);
    }
  }

  function tvFocusables(scope = document) {
    const nodes = scope.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
    return Array.from(nodes).filter((node) => {
      if (node.closest('.hidden') || node.closest('[aria-hidden="true"]')) return false;
      if (node.closest('.card-actions, .hero-dots, .row-arrow, .skip-link')) return false;
      const rect = node.getBoundingClientRect();
      return rect.width > 1 && rect.height > 1;
    });
  }

  /** Move o foco pela posicao na tela, nao pela ordem do HTML. */
  function tvMoveFocus(direction, scope = document) {
    const list = tvFocusables(scope);
    if (!list.length) return false;
    const current = document.activeElement;
    if (!current || !list.includes(current)) {
      list[0].focus();
      return true;
    }
    const cr = current.getBoundingClientRect();
    const cx = cr.left + cr.width / 2;
    const cy = cr.top + cr.height / 2;
    let best = null;
    let bestScore = Infinity;
    list.forEach((node) => {
      if (node === current) return;
      const r = node.getBoundingClientRect();
      const dx = (r.left + r.width / 2) - cx;
      const dy = (r.top + r.height / 2) - cy;
      const primary = direction === 'left' ? -dx : direction === 'right' ? dx : direction === 'up' ? -dy : dy;
      if (primary < 6) return;
      const secondary = (direction === 'left' || direction === 'right') ? Math.abs(dy) : Math.abs(dx);
      const score = primary + secondary * 2.4;
      if (score < bestScore) {
        bestScore = score;
        best = node;
      }
    });
    if (best) {
      best.focus();
      return true;
    }
    return false;
  }

  function focusFirst() {
    const main = document.querySelector('#app main') || app;
    const preferred = main.querySelector('.row .card, .grid .card, .hero-actions .btn:not([disabled]), .auth-card input, .profiles-grid .profile-tile, .plan-card .btn:not([disabled]), .detail-actions .btn:not([disabled]), .panel .btn:not([disabled]), .panel input');
    const target = (preferred && !preferred.disabled && preferred.offsetWidth > 0) ? preferred : tvFocusables(main)[0];
    if (target) target.focus();
  }

  function restoreTvFocus(attempt = 0) {
    if (!State.tvMode) return;
    if (document.querySelector('.player:not(.hidden)')) return;
    if (document.getElementById('modal-root').childElementCount) return;
    if (State.lastEpisodeKey) {
      const episode = app.querySelector(`.episode[data-episode="${State.lastEpisodeKey.episode}"][data-content="${State.lastEpisodeKey.content}"]`);
      if (episode) { episode.focus(); return; }
    }
    if (State.lastFocusKey) {
      const card = app.querySelector(`.card[data-id="${State.lastFocusKey.id}"][data-type="${State.lastFocusKey.type}"]`);
      if (card) { card.focus(); return; }
    }
    if (attempt < 8) {
      setTimeout(() => restoreTvFocus(attempt + 1), 250);
      return;
    }
    focusFirst();
  }

  function tvEnsureFocus() {
    if (!State.tvMode) return;
    if (document.querySelector('.player:not(.hidden)')) return;
    if (document.getElementById('modal-root').childElementCount) return;
    const active = document.activeElement;
    if (active && active !== document.body && active.isConnected && app.contains(active)) return;
    if (State.lastEpisodeKey) {
      const episode = app.querySelector(`.episode[data-episode="${State.lastEpisodeKey.episode}"][data-content="${State.lastEpisodeKey.content}"]`);
      if (episode) { episode.focus(); return; }
    }
    if (State.lastFocusKey) {
      const card = app.querySelector(`.card[data-id="${State.lastFocusKey.id}"][data-type="${State.lastFocusKey.type}"]`);
      if (card) { card.focus(); return; }
    }
    focusFirst();
  }

  let tvFocusTimer = null;
  const tvObserver = new MutationObserver(() => {
    if (!State.tvMode) return;
    clearTimeout(tvFocusTimer);
    tvFocusTimer = setTimeout(tvEnsureFocus, 220);
  });
  tvObserver.observe(app, { childList: true, subtree: true });

  document.addEventListener('keydown', (e) => {
    if (!State.tvMode) return;
    if (document.querySelector('.player:not(.hidden)')) return;
    const modalBox = document.querySelector('.modal');
    const scope = modalBox || document;
    const tag = (document.activeElement && document.activeElement.tagName) || '';
    const backKeys = ['Escape', 'Backspace', 'GoBack', 'BrowserBack', 'XF86Back'];

    if (backKeys.includes(e.key)) {
      if (e.key === 'Backspace' && (tag === 'INPUT' || tag === 'TEXTAREA')) return;
      if (modalBox) {
        e.preventDefault();
        if (typeof modalBox.__close === 'function') modalBox.__close();
        return;
      }
      if (history.length > 1 && tag !== 'SELECT') {
        e.preventDefault();
        history.back();
      }
      return;
    }

    if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) {
      if (!document.activeElement || document.activeElement === document.body) {
        e.preventDefault();
        focusFirst();
        return;
      }
      if ((tag === 'INPUT' || tag === 'TEXTAREA') && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) return;
      if (tag === 'SELECT' && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) return;
      e.preventDefault();
      tvMoveFocus(e.key.slice(5).toLowerCase(), scope);
      return;
    }

    if ((e.key === 'Enter' || e.key === ' ') && document.activeElement === document.body) {
      e.preventDefault();
      focusFirst();
    }
  });

  return { boot, go, route, openItem, playItem, onPlayerClosed, state: State };
})();

document.addEventListener('DOMContentLoaded', () => App.boot());
