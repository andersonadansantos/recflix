/* Player de video com hls.js, retomada, proximo episodio e troca de canais */
const Player = (() => {
  const root = document.getElementById('player-root');
  let st = null;
  const HLS_SRC = 'https://cdn.jsdelivr.net/npm/hls.js@1.5.17/dist/hls.min.js';
  const CAST_SRC = 'https://www.gstatic.com/cv/js/sender/v1/cast_sender.js?loadCastFramework=1';

  /** Baixa um script externo uma unica vez, so quando ele e realmente usado. */
  function loadScriptOnce(id, src) {
    return new Promise((resolve) => {
      const existing = document.getElementById(id);
      if (existing) {
        existing.addEventListener('load', () => resolve(true), { once: true });
        existing.addEventListener('error', () => resolve(false), { once: true });
        if (existing.dataset.done === '1') resolve(true);
        return;
      }
      const script = document.createElement('script');
      script.id = id;
      script.src = src;
      script.async = true;
      script.addEventListener('load', () => { script.dataset.done = '1'; resolve(true); }, { once: true });
      script.addEventListener('error', () => resolve(false), { once: true });
      document.head.appendChild(script);
    });
  }

  function open(contentId, episodeId = null, opts = {}) {
    close(true);
    root.innerHTML = '';
    root.classList.remove('hidden');
    root.setAttribute('aria-hidden', 'false');
    document.body.classList.add('no-scroll');

    const loading = el('div', { class: 'player-error' }, el('div', { class: 'box' }, el('div', { class: 'spinner', style: 'margin:0 auto 14px' }), el('p', { text: 'Preparando reproducao...' })));
    root.appendChild(loading);

    API.get('play', { content_id: contentId, episode_id: episodeId || '' })
      .then(async (data) => {
        // hls.js pesa centenas de KB: baixa so quando o video precisa dele.
        const probe = document.createElement('video');
        const nativeHls = !!probe.canPlayType('application/vnd.apple.mpegurl');
        const isHls = /\.m3u8($|\?)/i.test(data.url || '');
        if (isHls && !nativeHls && !window.Hls) {
          await loadScriptOnce('hls-js', HLS_SRC);
        }
        loading.remove();
        build(data, opts);
      })
      .catch((err) => showFatal(err.message, () => open(contentId, episodeId, opts)));
  }

  function build(data, opts) {
    const isLive = !!data.is_live;
    const video = el('video', { playsinline: '', preload: 'metadata' });
    video.setAttribute('playsinline', '');
    root.appendChild(video);
    root.appendChild(el('div', { class: 'player-watermark', text: 'RECFLIX' }));

    const titleEl = el('div', { class: 'ptitle', text: data.name });
    const subEl = el('div', { class: 'psub', text: data.subtitle || (isLive ? 'Transmissao ao vivo' : '') });
    const top = el('div', { class: 'player-top' },
      el('button', { class: 'ctrl', type: 'button', 'aria-label': 'Fechar player', html: ICONS.back, onclick: () => close() }),
      el('div', {}, titleEl, subEl),
    );
    root.appendChild(top);

    const bigPlay = el('button', { class: 'big-play', type: 'button', 'aria-label': 'Reproduzir', html: ICONS.play, onclick: () => togglePlay() });
    const overlayCenter = el('div', { class: 'player-overlay-center' }, bigPlay);
    root.appendChild(overlayCenter);

    const buffer = el('div', { class: 'buffer' });
    const played = el('div', { class: 'played' });
    const knob = el('div', { class: 'knob' });
    const track = el('div', { class: 'track' }, buffer, played, knob);
    const timeline = el('div', { class: 'timeline', role: 'slider', tabindex: '0', 'aria-label': 'Barra de progresso', 'aria-valuemin': '0' }, track);
    if (isLive) timeline.classList.add('hidden');

    const playBtn = el('button', { class: 'ctrl big', type: 'button', 'aria-label': 'Reproduzir', html: ICONS.play });
    const prevBtn = el('button', { class: 'ctrl', type: 'button', 'aria-label': 'Canal anterior', html: ICONS.prev, title: 'Canal anterior' });
    const nextBtn = el('button', { class: 'ctrl', type: 'button', 'aria-label': 'Proximo', html: ICONS.next, title: 'Proximo episodio/canal' });
    const muteBtn = el('button', { class: 'ctrl', type: 'button', 'aria-label': 'Silenciar', html: ICONS.volume });
    const volume = el('input', { type: 'range', min: '0', max: '1', step: '0.01', value: '1', 'aria-label': 'Volume' });
    const timeEl = el('span', { class: 'time', text: isLive ? '' : '0:00' });
    const liveBadge = isLive ? el('span', { class: 'player-live' }, el('span', { class: 'dot' }), 'AO VIVO') : null;
    const settingsBtn = el('button', { class: 'ctrl', type: 'button', 'aria-label': 'Configuracoes', html: ICONS.settings });
    const castBtn = el('button', { class: 'ctrl cast-btn', type: 'button', 'aria-label': 'Transmitir para TV (Chromecast)', title: 'Transmitir para TV (Chromecast)', html: ICONS.cast });
    const mirrorBtn = el('button', { class: 'ctrl mirror-btn', type: 'button', 'aria-label': 'Espelhar para TV por codigo', title: 'Espelhar para qualquer TV', html: ICONS.tv });
    const fsBtn = el('button', { class: 'ctrl', type: 'button', 'aria-label': 'Tela cheia', html: ICONS.fullscreen });
    const settingsPanel = el('div', { class: 'psettings', role: 'menu' });

    const row = el('div', { class: 'controls-row' }, playBtn);
    if (isLive && opts.queue && opts.queue.length > 1) row.append(prevBtn, nextBtn);
    row.append(muteBtn, el('div', { class: 'volume-wrap' }, volume), timeEl);
    if (liveBadge) row.append(liveBadge);
    row.append(el('div', { class: 'ctrl-spacer' }), castBtn, mirrorBtn, settingsBtn, fsBtn);

    const controls = el('div', { class: 'player-controls' }, timeline, row);
    root.append(controls, settingsPanel);

    st = {
      data, video, hls: null, isLive, opts,
      ui: { top, controls, overlayCenter, bigPlay, playBtn, muteBtn, volume, timeEl, timeline, buffer, played, knob, settingsPanel, settingsBtn, fsBtn, castBtn, mirrorBtn, prevBtn, nextBtn, liveBadge },
      hideTimer: null, saveTimer: null, lastSaved: 0, nextTimer: null, countdownTimer: null,
      seeking: false, source: data.url, sources: (Array.isArray(data.sources) && data.sources.length ? data.sources : [data.url]), sourceIndex: 0, fatalShown: false,
      hasAd: !!(data.ads && data.ads.enabled && (data.ads.video_url || data.ads.image_url)), adShown: false, castSession: null,
      banner: (data.ads && data.ads.enabled && data.ads.adsterra_banner_code)
        ? { code: data.ads.adsterra_banner_code, timer: null, closeTimer: null, elapsed: 0, adBox: null }
        : null,
    };

    // Configuracoes do video
    video.volume = 1;
    const prefQuality = data.preferred_quality || 'auto';

    attachEvents(data, isLive);
    loadSource(data, prefQuality);
    startBannerSchedule();

    if (document.body.classList.contains('tv-mode')) {
      setTimeout(() => { if (st && st.ui.playBtn) st.ui.playBtn.focus(); }, 80);
    }

    requestAnimationFrame(() => {
      root.classList.add('idle');
      setTimeout(() => root.classList.remove('idle'), 2600);
    });
  }

  /* ---------- Banner do Adsterra dentro do player (a cada 30 min ativos) ---------- */
  const BANNER_INTERVAL_MS = 30 * 60 * 1000;
  const BANNER_CLOSE_DELAY_MS = 5000;

  /** Primeira exibicao ao abrir o player; depois repete a cada 30 min de video rodando. */
  function startBannerSchedule() {
    if (!st || !st.banner || st.banner.timer) return;
    showBanner();
    let last = Date.now();
    st.banner.timer = setInterval(() => {
      const now = Date.now();
      const delta = Math.min(now - last, 5000);
      last = now;
      if (!st || !st.banner) return;
      if (st.banner.adBox && st.banner.adBox.isConnected) return;
      if (st.video.paused || st.video.ended) return;
      st.banner.elapsed += delta;
      if (st.banner.elapsed >= BANNER_INTERVAL_MS) {
        st.banner.elapsed = 0;
        showBanner();
      }
    }, 1000);
  }

  function showBanner() {
    if (!st || !st.banner) return;
    const banner = st.banner;
    const adBody = el('div', { class: 'player-ad-body' });
    const adClose = el('button', { class: 'player-ad-close', type: 'button', 'aria-label': 'Fechar anuncio', html: '&times;' });
    const adBox = el('div', { class: 'player-ad', 'aria-label': 'Publicidade' },
      el('span', { class: 'player-ad-label', text: 'PUBLICIDADE' }), adBody, adClose);
    root.appendChild(adBox);
    banner.adBox = adBox;
    injectBanner(adBody, banner.code);
    // O botao de fechar so aparece depois do tempo minimo de exibicao.
    banner.closeTimer = setTimeout(() => {
      if (adBox.isConnected) adClose.classList.add('show');
    }, BANNER_CLOSE_DELAY_MS);
    adClose.addEventListener('click', () => {
      clearTimeout(banner.closeTimer);
      banner.closeTimer = null;
      banner.adBox = null;
      adBox.remove();
    });
  }

  /** Insere o codigo do banner e executa os scripts dentro do proprio bloco. */
  function injectBanner(container, code) {
    if (!container || !code) return;
    const tmp = document.createElement('div');
    tmp.innerHTML = code;
    const scripts = Array.from(tmp.querySelectorAll('script'));
    scripts.forEach((s) => s.remove());
    container.insertAdjacentHTML('beforeend', tmp.innerHTML);
    scripts.forEach((old) => {
      const s = document.createElement('script');
      Array.from(old.attributes).forEach((a) => s.setAttribute(a.name, a.value));
      s.text = old.text || '';
      container.appendChild(s);
    });
  }

  function loadSource(data, prefQuality) {
    const { video } = st;
    const url = st.source;
    const canNative = video.canPlayType('application/vnd.apple.mpegurl');
    const isHls = /\.m3u8($|\?)/i.test(url);

    if (isHls && window.Hls && Hls.isSupported()) {
      const hls = new Hls({ enableWorker: true, lowLatencyMode: false, backBufferLength: 90 });
      st.hls = hls;
      hls.loadSource(url);
      hls.attachMedia(video);
      hls.on(Hls.Events.MANIFEST_PARSED, () => {
        applyPreferredQuality(prefQuality);
        renderSettings();
        autoplay();
      });
      hls.on(Hls.Events.LEVEL_SWITCHED, () => {
        if (!st) return;
        if (st.hls.autoLevelEnabled) st.qualityLabel = 'Auto';
        renderSettings();
      });
      hls.on(Hls.Events.SUBTITLE_TRACKS_UPDATED, renderSettings);
      hls.on(Hls.Events.AUDIO_TRACKS_UPDATED, renderSettings);
      hls.on(Hls.Events.ERROR, (event, body) => {
        if (!body || !body.fatal) return;
        if (body.type === Hls.ErrorTypes.NETWORK_ERROR) {
          toast('Problema de rede na transmissao. Tentando reconectar...', 'error');
          setTimeout(() => { if (st && st.hls) st.hls.startLoad(); }, 1500);
        } else if (body.type === Hls.ErrorTypes.MEDIA_ERROR) {
          try { st.hls.recoverMediaError(); } catch (e) {
            if (!tryFailover()) showFatal('Nao foi possivel reproduzir este conteudo.', () => open(st.data.content_id, st.data.episode_id, st.opts));
          }
        } else {
          if (!tryFailover()) {
            showFatal('Este conteudo nao pode ser reproduzido. O link pode estar fora do ar ou exigir autenticacao.',
              () => open(st.data.content_id, st.data.episode_id, st.opts));
          }
        }
      });
      return;
    }

    // Reproducao nativa (Safari/iOS, MP4, etc.)
    video.src = url;
    video.addEventListener('loadedmetadata', () => autoplay(), { once: true });
    video.addEventListener('error', () => {
      if (!tryFailover()) showFatal('Navegador ou dispositivo nao suporta este formato, ou o link esta indisponivel.', () => open(st.data.content_id, st.data.episode_id, st.opts));
    }, { once: true });
  }

  function tryFailover() {
    if (!st) return false;
    const next = (st.sourceIndex || 0) + 1;
    if (next >= (st.sources || []).length) return false;
    if (st.hls) { try { st.hls.destroy(); } catch (e) { /* ignore */ } st.hls = null; }
    try { st.video.pause(); } catch (e) { /* ignore */ }
    st.sourceIndex = next;
    st.source = st.sources[next];
    st.fatalShown = false;
    root.querySelectorAll('.player-error').forEach((n) => n.remove());
    loadSource(st.data, st.data.preferred_quality || 'auto');
    toast('Tentando fonte alternativa...', 'info');
    return true;
  }

  function applyPreferredQuality(pref) {
    if (!st || !st.hls) return;
    const hls = st.hls;
    if (!pref || pref === 'auto') {
      hls.currentLevel = -1;
      return;
    }
    const target = parseInt(pref, 10);
    let best = -1;
    hls.levels.forEach((lvl, idx) => {
      if (lvl.height && lvl.height <= target + 40) best = idx;
    });
    if (best >= 0) hls.currentLevel = best;
  }

  function autoplay() {
    if (!st) return;
    if (st.hasAd && !st.adShown) {
      showAd();
      return;
    }
    const { video } = st;
    if (st.data.resume && st.data.resume > 5) {
      const setResume = () => {
        try {
          if (st.isLive) return;
          const dur = video.duration;
          if (Number.isFinite(dur) && dur > 0 && st.data.resume < dur - 10) {
            video.currentTime = st.data.resume;
            toast(`Retomando de ${formatTime(st.data.resume)}.`, 'info');
          }
        } catch (e) { /* ignore */ }
      };
      if (video.readyState >= 1) setResume(); else video.addEventListener('loadedmetadata', setResume, { once: true });
    }
    video.play().then(() => {
      updatePlayIcon(true);
    }).catch(() => {
      updatePlayIcon(false);
      st.ui.overlayCenter.style.display = 'grid';
    });
    startProgressSaver();
  }

  function togglePlay() {
    if (!st) return;
    showControls();
    const { video } = st;
    if (st.castSession) {
      const player = st.castSession.getRemotePlayer ? st.castSession.getRemotePlayer() : (cast.framework.CastContext.getInstance().getCurrentSession() || {}).getRemotePlayer?.();
      if (player) {
        const controller = new cast.framework.RemotePlayerController(player);
        controller.playOrPause();
        return;
      }
    }
    if (video.paused) {
      video.play().catch(() => toast('Toque para iniciar a reproducao.', 'info'));
    } else {
      video.pause();
    }
  }

  function updatePlayIcon(playing) {
    if (!st) return;
    st.ui.playBtn.innerHTML = playing ? ICONS.pause : ICONS.play;
    st.ui.playBtn.setAttribute('aria-label', playing ? 'Pausar' : 'Reproduzir');
    st.ui.overlayCenter.style.display = playing ? 'none' : 'grid';
  }

  function attachEvents(data, isLive) {
    const { video } = st;
    const ui = st.ui;

    video.addEventListener('play', () => updatePlayIcon(true));
    video.addEventListener('pause', () => {
      updatePlayIcon(false);
      saveProgress(true);
    });
    video.addEventListener('ended', () => {
      updatePlayIcon(false);
      saveProgress(true);
      if (!isLive) handleEnded();
    });
    video.addEventListener('timeupdate', () => {
      if (isLive) return;
      const dur = video.duration;
      if (!Number.isFinite(dur) || dur <= 0) return;
      const pct = (video.currentTime / dur) * 100;
      ui.played.style.width = `${pct}%`;
      ui.knob.style.left = `${pct}%`;
      ui.timeline.setAttribute('aria-valuemax', String(Math.floor(dur)));
      ui.timeline.setAttribute('aria-valuenow', String(Math.floor(video.currentTime)));
      ui.timeEl.textContent = `${formatTime(video.currentTime)} / ${formatTime(dur)}`;
      maybeShowNext(dur - video.currentTime);
    });
    video.addEventListener('progress', () => {
      try {
        if (!video.buffered.length) return;
        const end = video.buffered.end(video.buffered.length - 1);
        const dur = video.duration || 0;
        ui.buffer.style.width = dur ? `${(end / dur) * 100}%` : '0';
      } catch (e) { /* ignore */ }
    });
    video.addEventListener('volumechange', () => {
      ui.muteBtn.innerHTML = video.muted || video.volume === 0 ? ICONS.mute : ICONS.volume;
      ui.volume.value = String(video.muted ? 0 : video.volume);
    });
    video.addEventListener('waiting', () => { if (st) st.ui.playBtn.innerHTML = ICONS.spinner; });
    video.addEventListener('playing', () => updatePlayIcon(true));

    ui.playBtn.addEventListener('click', togglePlay);
    ui.bigPlay.addEventListener('click', togglePlay);
    ui.muteBtn.addEventListener('click', () => { video.muted = !video.muted; });
    ui.volume.addEventListener('input', () => {
      video.volume = Number(ui.volume.value);
      video.muted = video.volume === 0;
    });
    ui.fsBtn.addEventListener('click', toggleFullscreen);

    // Timeline: clique e arraste
    const seekFromEvent = (e) => {
      if (!st || st.isLive) return;
      const dur = video.duration;
      if (!Number.isFinite(dur) || dur <= 0) return;
      const rect = ui.timeline.getBoundingClientRect();
      const ratio = Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width));
      video.currentTime = ratio * dur;
    };
    ui.timeline.addEventListener('pointerdown', (e) => {
      st.seeking = true;
      ui.timeline.setPointerCapture(e.pointerId);
      seekFromEvent(e);
    });
    ui.timeline.addEventListener('pointermove', (e) => { if (st && st.seeking) seekFromEvent(e); });
    ui.timeline.addEventListener('pointerup', () => { if (st) st.seeking = false; });
    ui.timeline.addEventListener('keydown', (e) => {
      if (!st || st.isLive) return;
      if (e.key === 'ArrowRight') { video.currentTime = Math.min(video.duration || 0, video.currentTime + 10); e.preventDefault(); }
      if (e.key === 'ArrowLeft') { video.currentTime = Math.max(0, video.currentTime - 10); e.preventDefault(); }
    });

    // Proximo episodio
    const nextTarget = data.next_episode_id;
    ui.nextBtn.addEventListener('click', () => {
      if (isLive) {
        channelStep(1);
        return;
      }
      if (nextTarget) open(data.content_id, nextTarget, st.opts);
      else toast('Este e o ultimo episodio disponivel.', 'info');
    });

    if (isLive) {
      ui.prevBtn.addEventListener('click', () => channelStep(-1));
      if (!isLive) ui.nextBtn.classList.add('hidden');
    } else if (!nextTarget) {
      ui.nextBtn.classList.add('hidden');
    }

    ui.castBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      onCastClick();
    });
    ui.mirrorBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      openTvPair();
    });
    ui.settingsBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      ui.settingsPanel.classList.toggle('open');
      renderSettings();
    });
    document.addEventListener('click', closeSettingsOnOutside);
    document.addEventListener('keydown', onKeyDown);
    root.addEventListener('mousemove', showControls);
    root.addEventListener('touchstart', showControls, { passive: true });
    video.addEventListener('click', (e) => {
      showControls();
      if (e.target === video) togglePlay();
    });
    video.addEventListener('dblclick', toggleFullscreen);
    document.addEventListener('fullscreenchange', updateFullscreenIcon);
  }

  function channelStep(direction) {
    if (!st || !st.opts.queue || !st.opts.queue.length) return;
    const idx = (st.opts.index ?? 0) + direction;
    if (idx < 0 || idx >= st.opts.queue.length) {
      toast('Nao ha mais canais nesta lista.', 'info');
      return;
    }
    const next = st.opts.queue[idx];
    saveProgress(true);
    open(next.id, null, { ...st.opts, index: idx });
  }

  /* ---------- Anuncio antes da reproducao (plano gratuito) ---------- */
  function showAd() {
    if (!st || st.adShown || !st.data.ads) return;
    st.adShown = true;
    const ad = st.data.ads;
    showControls();
    const media = ad.video_url
      ? el('video', { class: 'ad-media', playsinline: '', autoplay: '', muted: '' })
      : el('img', { class: 'ad-media', src: ad.image_url, alt: 'Anuncio' });
    if (ad.video_url) media.src = ad.video_url;
    const skip = el('button', { class: 'btn btn-light btn-sm', type: 'button', text: 'Aguarde...', disabled: true });
    const foot = el('div', { class: 'ad-foot' }, el('span', { class: 'ad-badge', text: 'ANUNCIO' }), skip);
    const box = el('div', { class: 'ad-box' }, media, foot);
    if (ad.click_url) {
      foot.appendChild(el('a', { class: 'ad-link', href: ad.click_url, target: '_blank', rel: 'noopener nofollow', text: 'Saiba mais' }));
    }
    const overlay = el('div', { class: 'ad-overlay' }, box);
    root.appendChild(overlay);

    let remaining = Math.max(0, Number(ad.skip_after) || 0);
    let timer = null;
    const finish = () => {
      clearInterval(timer);
      overlay.remove();
      if (!st) return;
      st.hasAd = false;
      autoplay();
    };
    const unlock = () => {
      skip.disabled = false;
      skip.textContent = ad.video_url ? 'Pular anuncio' : 'Continuar';
    };
    const tick = () => {
      if (remaining <= 0) { unlock(); return; }
      skip.textContent = `Aguarde ${remaining}s`;
      remaining -= 1;
    };
    skip.addEventListener('click', finish);
    tick();
    timer = setInterval(tick, 1000);
    if (ad.video_url) {
      media.volume = 0.8;
      media.play().catch(() => {});
      media.addEventListener('ended', finish, { once: true });
      media.addEventListener('error', () => { window.setTimeout(finish, 1500); }, { once: true });
    }
  }

  /* ---------- Transmissao para TV (Google Cast) ---------- */
  function castReady() {
    return !!(window.cast && window.cast.framework && window.chrome && window.chrome.cast);
  }

  function castContentType(url) {
    if (/\.mp4($|\?)/i.test(url)) return 'video/mp4';
    if (/\.webm($|\?)/i.test(url)) return 'video/webm';
    return 'application/x-mpegurl';
  }

  function castInsecureOrigin() {
    const host = location.hostname;
    const local = host === 'localhost' || host === '127.0.0.1' || host === '::1';
    return !local && !window.isSecureContext;
  }

  /** O script do Cast carrega atrasado; espera a API aparecer. */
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

  function castHelp(reason) {
    const insecure = reason === 'insecure';
    const body = el('div', { class: 'tv-help' },
      el('p', { text: insecure
        ? 'O Chrome bloqueia o Chromecast em paginas abertas por http. Abra o site em https:// ou em http://localhost no computador para usar esta opcao.'
        : 'O navegador nao liberou o Chromecast. Atualize o Chrome e confira se a TV esta na mesma rede.' }),
      el('p', { text: 'Enquanto isso, use o espelhamento por codigo: funciona em TV de qualquer marca que tenha navegador.' }),
    );
    modal({
      title: 'Chromecast indisponivel',
      body,
      actions: [
        { label: 'Espelhar por codigo', variant: 'btn-primary', onClick: () => openTvPair() },
        { label: 'Fechar', variant: 'btn-ghost' },
      ],
    });
  }

  async function onCastClick() {
    if (!st) return;
    if (st.castSession) {
      try { st.castSession.endSession(true); } catch (e) { /* ignore */ }
      st.castSession = null;
      st.ui.castBtn.classList.remove('active');
      toast('Transmissao encerrada. Reproducao local retomada.', 'info');
      try { st.video.play(); } catch (e) { /* ignore */ }
      return;
    }
    if (castInsecureOrigin()) {
      castHelp('insecure');
      return;
    }
    if (!castReady()) {
      await loadScriptOnce('cast-sender', CAST_SRC);
    }
    if (!(await waitCastReady(4000))) {
      castHelp('missing');
      return;
    }
    const ctx = cast.framework.CastContext.getInstance();
    ctx.setOptions({
      receiverApplicationId: chrome.cast.media.DEFAULT_MEDIA_RECEIVER_APP_ID,
      autoJoinPolicy: chrome.cast.AutoJoinPolicy.ORIGIN_SCOPED,
      androidReceiverCompatible: true,
    });
    ctx.requestSession().then(() => {
      if (!st) return;
      st.castSession = ctx.getCurrentSession();
      st.ui.castBtn.classList.add('active');
      try { st.video.pause(); } catch (e) { /* ignore */ }
      loadCastMedia();
      toast('Conectado. Transmitindo para a TV.');
    }).catch((err) => {
      if (err && err !== 'cancel') toast('Nao foi possivel conectar ao dispositivo.', 'error');
    });
  }

  function loadCastMedia() {
    if (!st || !st.castSession) return;
    const url = st.source;
    const mediaInfo = new chrome.cast.media.MediaInfo(url, castContentType(url));
    mediaInfo.streamType = st.isLive ? chrome.cast.media.StreamType.LIVE : chrome.cast.media.StreamType.BUFFERED;
    const metadata = new chrome.cast.media.GenericMediaMetadata();
    metadata.title = st.data.name;
    if (st.data.subtitle) metadata.subtitle = st.data.subtitle;
    if (st.data.poster) metadata.images = [new chrome.cast.Image(st.data.poster)];
    mediaInfo.metadata = metadata;
    const request = new chrome.cast.media.LoadRequest(mediaInfo);
    request.autoplay = true;
    if (!st.isLive && st.data.resume > 5) request.currentTime = Number(st.data.resume);
    st.castSession.loadMedia(request).then(() => {}, () => toast('A TV nao conseguiu abrir este conteudo.', 'error'));
  }

  /* ---------- Espelhar pela TV (codigo de pareamento) ---------- */
  const TV_PAIR_KEY = 'recflix_tv_pair';

  function readTvPair() {
    try {
      const raw = localStorage.getItem(TV_PAIR_KEY);
      if (!raw) return null;
      const pair = JSON.parse(raw);
      if (!pair || !pair.code || !pair.token) return null;
      if (Date.now() - Number(pair.at || 0) > 100 * 60 * 1000) return null;
      return pair;
    } catch (e) { return null; }
  }

  function forgetTvPair() {
    try { localStorage.removeItem(TV_PAIR_KEY); } catch (e) { /* ignora */ }
  }

  async function tvPairSession() {
    const cached = readTvPair();
    if (cached) return cached;
    const res = await API.post('tv/create');
    const pair = { code: res.code, token: res.token, path: res.tv_url, at: Date.now() };
    try { localStorage.setItem(TV_PAIR_KEY, JSON.stringify(pair)); } catch (e) { /* ignora */ }
    return pair;
  }

  async function openTvPair() {
    if (!st) return;
    let pair;
    try {
      pair = await tvPairSession();
    } catch (err) {
      toast(err.message, 'error');
      return;
    }
    const tvUrl = location.origin + (pair.path || '/tv.php');
    const status = el('p', { class: 'tv-pair-status', text: 'Aguardando o envio.' });
    const body = el('div', { class: 'tv-pair' },
      el('p', { class: 'tv-pair-lead', text: 'Na TV, abra o navegador e acesse:' }),
      el('div', { class: 'tv-pair-url', text: tvUrl }),
      el('p', { class: 'tv-pair-lead', text: 'Depois digite o codigo:' }),
      el('div', { class: 'tv-pair-code', text: pair.code }),
      el('p', { class: 'tv-pair-hint', text: 'Funciona em TV de qualquer marca com navegador. O codigo vale por 2 horas.' }),
      status,
    );
    modal({
      title: 'Espelhar para a TV',
      body,
      actions: [
        {
          label: 'Enviar para a TV',
          variant: 'btn-primary',
          onClick: async () => {
            try {
              await API.post('tv/send', {
                code: pair.code,
                token: pair.token,
                url: st.source,
                name: st.data.name || 'RECFLIX',
                subtitle: st.data.subtitle || '',
                live: !!st.isLive,
                position: Math.floor(st.video.currentTime || 0),
              });
              status.textContent = 'Enviado. A TV deve comecar em instantes.';
              status.classList.add('ok');
              toast('Video enviado para a TV.');
            } catch (err) {
              status.textContent = err.message;
              status.classList.remove('ok');
              if (err.code === 'not_found') forgetTvPair();
            }
            return false;
          },
        },
        { label: 'Fechar', variant: 'btn-ghost' },
      ],
    });
  }

  function maybeShowNext(remaining) {
    if (!st || !st.data.next_episode_id || !st.data.autoplay) return;
    if (remaining > 18 || remaining <= 0) return;
    if (st.nextPanel) return;
    let count = 10;
    const bar = el('span', { style: 'width:0%' });
    const label = el('p', { text: `Proximo episodio em ${count}s` });
    const panel = el('div', { class: 'auto-next' },
      el('p', { text: 'A seguir' }),
      el('strong', { text: 'Proximo episodio' }),
      label,
      el('div', { class: 'bar' }, bar),
      el('div', { style: 'display:flex;gap:8px;margin-top:12px' },
        el('button', { class: 'btn btn-light btn-sm', type: 'button', text: 'Assistir agora', onclick: () => { clearNext(); open(st.data.content_id, st.data.next_episode_id, st.opts); } }),
        el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Cancelar', onclick: () => clearNext() }),
      ),
    );
    st.nextPanel = panel;
    root.appendChild(panel);
    st.countdownTimer = setInterval(() => {
      count -= 1;
      if (label.isConnected) label.textContent = `Proximo episodio em ${count}s`;
      if (bar.isConnected) bar.style.width = `${((10 - count) / 10) * 100}%`;
      if (count <= 0) {
        const nextId = st.data.next_episode_id;
        const contentId = st.data.content_id;
        const opts = st.opts;
        clearNext();
        open(contentId, nextId, opts);
      }
    }, 1000);
  }

  function clearNext() {
    if (!st) return;
    if (st.countdownTimer) clearInterval(st.countdownTimer);
    if (st.nextPanel) st.nextPanel.remove();
    st.nextPanel = null;
    st.countdownTimer = null;
  }

  function handleEnded() {
    if (!st) return;
    if (st.data.next_episode_id && st.data.autoplay) {
      open(st.data.content_id, st.data.next_episode_id, st.opts);
    } else {
      showControls();
      st.ui.overlayCenter.style.display = 'grid';
    }
  }

  function showControls() {
    if (!st) return;
    root.classList.remove('idle');
    clearTimeout(st.hideTimer);
    st.hideTimer = setTimeout(() => {
      if (st && st.video && !st.video.paused) root.classList.add('idle');
    }, 3200);
  }

  function closeSettingsOnOutside(e) {
    if (!st) return;
    if (st.ui.settingsPanel.contains(e.target) || st.ui.settingsBtn.contains(e.target)) return;
    st.ui.settingsPanel.classList.remove('open');
  }

  function renderSettings() {
    if (!st || !st.hls) return;
    const hls = st.hls;
    const panel = st.ui.settingsPanel;
    const open = panel.classList.contains('open');
    panel.innerHTML = '';
    const addGroup = (title, buttons) => {
      if (!buttons.length) return;
      const group = el('div', { class: 'group' }, el('h4', { text: title }));
      buttons.forEach((b) => group.appendChild(el('button', { type: 'button', class: b.on ? 'on' : '', text: b.label, onclick: b.onClick })));
      panel.appendChild(group);
    };
    if (hls.levels && hls.levels.length) {
      const q = [{ label: 'Automatico', on: hls.autoLevelEnabled, onClick: () => { hls.currentLevel = -1; renderSettings(); } }];
      hls.levels.forEach((lvl, i) => {
        q.push({ label: `${lvl.height ? lvl.height + 'p' : Math.round(lvl.bitrate / 1000) + ' kbps'}`, on: hls.currentLevel === i, onClick: () => { hls.currentLevel = i; renderSettings(); } });
      });
      addGroup('Qualidade', q);
    }
    if (hls.audioTracks && hls.audioTracks.length > 1) {
      addGroup('Audio', hls.audioTracks.map((t, i) => ({
        label: t.name || t.lang || `Faixa ${i + 1}`,
        on: hls.audioTrack === i,
        onClick: () => { hls.audioTrack = i; renderSettings(); },
      })));
    }
    if (hls.subtitleTracks && hls.subtitleTracks.length) {
      const subs = [{ label: 'Desligadas', on: hls.subtitleTrack === -1, onClick: () => { hls.subtitleDisplay = false; hls.subtitleTrack = -1; renderSettings(); } }];
      hls.subtitleTracks.forEach((t, i) => {
        subs.push({ label: t.name || t.lang || `Legenda ${i + 1}`, on: hls.subtitleTrack === i, onClick: () => { hls.subtitleDisplay = true; hls.subtitleTrack = i; renderSettings(); } });
      });
      addGroup('Legendas', subs);
    }
    if (!panel.childNodes.length) {
      panel.appendChild(el('div', { class: 'group' }, el('h4', { text: 'Video' }), el('button', { type: 'button', text: 'Reproducao padrao', onclick: () => panel.classList.remove('open') })));
    }
    if (open) panel.classList.add('open');
  }

  function toggleFullscreen() {
    if (!document.fullscreenElement) {
      (root.requestFullscreen || root.webkitRequestFullscreen || (() => {})).call(root);
    } else {
      (document.exitFullscreen || document.webkitExitFullscreen || (() => {})).call(document);
    }
  }

  function updateFullscreenIcon() {
    if (!st) return;
    st.ui.fsBtn.innerHTML = document.fullscreenElement ? ICONS.exitFullscreen : ICONS.fullscreen;
  }

  function startProgressSaver() {
    if (!st || st.isLive) return;
    clearInterval(st.saveTimer);
    st.saveTimer = setInterval(() => saveProgress(false), 10000);
  }

  function saveProgress(force) {
    if (!st || st.isLive) return;
    const { video, data } = st;
    const pos = Math.floor(video.currentTime || 0);
    const dur = Math.floor(video.duration || 0);
    if (!data.content_id || !Number.isFinite(pos) || pos < 1) return;
    if (!force && Math.abs(pos - st.lastSaved) < 5) return;
    st.lastSaved = pos;
    API.saveProgress({
      content_id: data.content_id,
      episode_id: data.episode_id || null,
      position: pos,
      duration: dur,
    });
  }

  function onKeyDown(e) {
    if (!st) return;
    const tag = (document.activeElement && document.activeElement.tagName) || '';
    if (tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA') return;
    const { video } = st;
    const tv = document.body.classList.contains('tv-mode');

    if (tv) {
      if (['GoBack', 'BrowserBack', 'Backspace', 'XF86Back'].includes(e.key)) {
        e.preventDefault();
        close();
        return;
      }
      if (e.key === 'Enter') {
        const active = document.activeElement;
        if (active && active.closest && active.closest('.player-controls, .player-top, .psettings, .auto-next, .ad-overlay')) return;
        e.preventDefault();
        togglePlay();
        return;
      }
      if (e.key === 'MediaPlayPause' || e.key === 'Play' || e.key === 'Pause') {
        e.preventDefault();
        togglePlay();
        return;
      }
      if (e.key === 'MediaTrackNext') {
        e.preventDefault();
        if (st.ui.nextBtn && !st.ui.nextBtn.classList.contains('hidden')) st.ui.nextBtn.click();
        return;
      }
      if (e.key === 'MediaTrackPrevious') {
        e.preventDefault();
        if (st.ui.prevBtn && !st.ui.prevBtn.classList.contains('hidden')) st.ui.prevBtn.click();
        return;
      }
      if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
        e.preventDefault();
        showControls();
        return;
      }
    }

    switch (e.key) {
      case ' ':
      case 'k':
        e.preventDefault(); togglePlay(); break;
      case 'ArrowRight':
        if (!st.isLive) { e.preventDefault(); video.currentTime = Math.min((video.duration || 0), video.currentTime + 10); showControls(); }
        break;
      case 'ArrowLeft':
        if (!st.isLive) { e.preventDefault(); video.currentTime = Math.max(0, video.currentTime - 10); showControls(); }
        break;
      case 'ArrowUp':
        e.preventDefault(); video.volume = Math.min(1, video.volume + 0.1); showControls(); break;
      case 'ArrowDown':
        e.preventDefault(); video.volume = Math.max(0, video.volume - 0.1); showControls(); break;
      case 'm':
        video.muted = !video.muted; break;
      case 'f':
        toggleFullscreen(); break;
      case 'Escape':
        if (!document.fullscreenElement) close(); break;
      case 'n':
        if (!st.isLive && st.data.next_episode_id) open(st.data.content_id, st.data.next_episode_id, st.opts);
        break;
      default:
        break;
    }
  }

  function showFatal(message, retry) {
    if (!st) {
      root.innerHTML = '';
      const box = el('div', { class: 'player-error' }, el('div', { class: 'box' },
        el('h3', { text: 'Nao foi possivel reproduzir' }),
        el('p', { text: message || 'Erro desconhecido.' }),
        el('div', { style: 'display:flex;gap:10px;justify-content:center;flex-wrap:wrap' },
          retry ? el('button', { class: 'btn btn-primary', type: 'button', text: 'Tentar novamente', onclick: retry }) : null,
          el('button', { class: 'btn btn-ghost', type: 'button', text: 'Fechar', onclick: () => close() }),
        ),
      ));
      root.appendChild(box);
      return;
    }
    if (st.fatalShown) return;
    st.fatalShown = true;
    st.video.pause();
    const box = el('div', { class: 'player-error' }, el('div', { class: 'box' },
      el('h3', { text: 'Falha na reproducao' }),
      el('p', { text: message }),
      el('div', { style: 'display:flex;gap:10px;justify-content:center;flex-wrap:wrap' },
        retry ? el('button', { class: 'btn btn-primary', type: 'button', text: 'Tentar novamente', onclick: () => { st.fatalShown = false; retry(); } }) : null,
        el('button', { class: 'btn btn-ghost', type: 'button', text: 'Fechar', onclick: () => close() }),
      ),
    ));
    box.addEventListener('click', (e) => e.stopPropagation());
    root.appendChild(box);
  }

  function close(silent) {
    if (!st) {
      if (!silent) {
        root.classList.add('hidden');
        root.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('no-scroll');
        root.innerHTML = '';
        if (typeof App !== 'undefined' && App.onPlayerClosed) App.onPlayerClosed();
      }
      return;
    }
    saveProgress(true);
    clearInterval(st.saveTimer);
    clearInterval(st.countdownTimer);
    if (st.banner) {
      clearInterval(st.banner.timer);
      clearTimeout(st.banner.closeTimer);
    }
    document.removeEventListener('keydown', onKeyDown);
    document.removeEventListener('click', closeSettingsOnOutside);
    document.removeEventListener('fullscreenchange', updateFullscreenIcon);
    if (st.castSession) { try { st.castSession.endSession(true); } catch (e) { /* ignore */ } }
    try { st.video.pause(); } catch (e) { /* ignore */ }
    if (st.hls) { try { st.hls.destroy(); } catch (e) { /* ignore */ } }
    try { st.video.removeAttribute('src'); st.video.load(); } catch (e) { /* ignore */ }
    st = null;
    root.innerHTML = '';
    if (document.fullscreenElement) {
      (document.exitFullscreen || document.webkitExitFullscreen || (() => {})).call(document);
    }
    root.classList.add('hidden');
    root.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('no-scroll');
    if (!silent && typeof App !== 'undefined' && App.onPlayerClosed) App.onPlayerClosed();
  }

  return { open, close };
})();
