/* Transmitir para TV (Cast): Google Cast tem prioridade; DLNA e a alternativa. */
const CastTV = (() => {
  const CAST_SRC = 'https://www.gstatic.com/cv/js/sender/v1/cast_sender.js?loadCastFramework=1';
  const DLNA_AGENT = 'http://127.0.0.1:3210';

  /** Baixa um script externo uma unica vez. */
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

  function castReady() {
    return !!(window.cast && window.cast.framework && window.chrome && window.chrome.cast);
  }

  function castEnvironmentOk() {
    const host = location.hostname;
    const local = host === 'localhost' || host === '127.0.0.1' || host === '::1';
    return local || window.isSecureContext;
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

  async function ensureCastLoaded() {
    if (castReady()) return true;
    let loaded = false;
    try { loaded = await loadScriptOnce('cast-sender', CAST_SRC); } catch (e) { loaded = false; }
    if (!loaded) return false;
    return waitCastReady(3500);
  }

  function mediaType(url) {
    if (/\.mp4($|\?)/i.test(url)) return 'video/mp4';
    if (/\.webm($|\?)/i.test(url)) return 'video/webm';
    return 'application/x-mpegurl';
  }

  function castContext() {
    const ctx = cast.framework.CastContext.getInstance();
    try {
      ctx.setOptions({
        receiverApplicationId: chrome.cast.media.DEFAULT_MEDIA_RECEIVER_APP_ID,
        autoJoinPolicy: chrome.cast.AutoJoinPolicy.ORIGIN_SCOPED,
        androidReceiverCompatible: true,
      });
    } catch (e) { /* opcoes ja definidas */ }
    return ctx;
  }

  function activeCastSession() {
    if (!castReady()) return null;
    try { return castContext().getCurrentSession(); } catch (e) { return null; }
  }

  function castSessionName(session) {
    try { return session.getSessionObj().receiver.friendlyName || 'Chromecast'; } catch (e) { return 'Chromecast'; }
  }

  /** Pede a URL de reproducao do conteudo escolhido (mesma API do player). */
  async function resolveMedia(item) {
    let episodeId = null;
    if (item.type === 'series') {
      if (item.history && item.history.episode_id) {
        episodeId = item.history.episode_id;
      } else {
        const full = await API.get('item', { id: item.id });
        const first = full.seasons && full.seasons[0] && full.seasons[0].episodes && full.seasons[0].episodes[0];
        if (!first) throw new Error('Esta serie nao tem episodios disponiveis.');
        episodeId = first.id;
      }
    }
    const data = await API.get('play', { content_id: item.id, episode_id: episodeId || '' });
    return {
      url: data.url,
      name: data.name || item.name,
      subtitle: data.subtitle || '',
      poster: data.poster || item.poster || '',
      live: !!data.is_live,
      resume: Number(data.resume) || 0,
    };
  }

  async function castToGoogleCast(session, media) {
    const info = new chrome.cast.media.MediaInfo(media.url, mediaType(media.url));
    info.streamType = media.live ? chrome.cast.media.StreamType.LIVE : chrome.cast.media.StreamType.BUFFERED;
    const metadata = new chrome.cast.media.GenericMediaMetadata();
    metadata.title = media.name;
    if (media.subtitle) metadata.subtitle = media.subtitle;
    if (media.poster) metadata.images = [new chrome.cast.Image(media.poster)];
    info.metadata = metadata;
    const request = new chrome.cast.media.LoadRequest(info);
    request.autoplay = true;
    if (!media.live && media.resume > 5) request.currentTime = media.resume;
    await session.loadMedia(request);
  }

  /* ---------- DLNA pelo agente local (mesma rede da TV) ---------- */
  async function dlnaRequest(path, options = {}, timeoutMs = 9000) {
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), timeoutMs);
    try {
      const init = { method: options.method || 'GET', signal: ctrl.signal, headers: { Accept: 'application/json' } };
      if (options.body) {
        init.headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify(options.body);
      }
      const res = await fetch(DLNA_AGENT + path, init);
      let json = null;
      try { json = await res.json(); } catch (e) { /* resposta invalida */ }
      if (!json || json.ok !== true) {
        throw new Error((json && json.error) || `O agente DLNA respondeu HTTP ${res.status}.`);
      }
      return json;
    } finally {
      clearTimeout(timer);
    }
  }

  function setStatus(node, text, kind) {
    if (!node || !node.isConnected) return;
    node.textContent = text || '';
    node.className = 'cast-status' + (kind ? ` ${kind}` : '');
  }

  function open(options = {}) {
    const items = Array.isArray(options.items) ? options.items : [];
    const body = el('div', { class: 'cast-modal' });

    const select = el('select', { class: 'cast-select', id: 'cast-content', 'aria-label': 'Conteudo para transmitir' });
    items.forEach((item) => {
      const suffix = item.type === 'series' ? ' (serie)' : item.type === 'live' ? ' (ao vivo)' : '';
      select.appendChild(el('option', { value: String(item.id), text: `${item.name}${suffix}` }));
    });
    const selectedItem = () => items.find((i) => String(i.id) === String(select.value)) || null;

    body.append(
      el('p', { class: 'cast-lead', text: 'Escolha o conteudo e o dispositivo. O Google Cast e usado primeiro; o DLNA fica como alternativa.' }),
      el('div', { class: 'cast-field' },
        el('label', { class: 'cast-label', for: 'cast-content', text: 'Conteudo' }),
        select,
      ),
    );

    /* ----- Google Cast (prioridade) ----- */
    const googleBtn = el('button', { class: 'btn btn-primary btn-block', type: 'button', disabled: true, text: 'Google Cast' });
    const googleStatus = el('p', { class: 'cast-status', text: 'Verificando Google Cast...' });
    body.appendChild(el('section', { class: 'cast-section' },
      el('div', { class: 'cast-sec-head' },
        el('span', { class: 'cast-sec-title', html: `${ICONS.cast}<span>Google Cast</span>` }),
        el('span', { class: 'cast-pill', text: 'Prioridade' }),
      ),
      el('p', { class: 'cast-hint', text: 'Chromecast, Google TV e TVs compativeis na mesma rede Wi-Fi.' }),
      googleBtn,
      googleStatus,
    ));

    let googleBusy = false;
    const googleLabel = () => (activeCastSession() ? 'Transmitir para o Chromecast conectado' : 'Conectar (Google Cast)');

    if (!castEnvironmentOk()) {
      googleBtn.textContent = 'Google Cast indisponivel';
      setStatus(googleStatus, 'Google Cast exige o Chrome com HTTPS (ou localhost) e a TV na mesma rede. Use o DLNA abaixo como alternativa.', 'warn');
    } else {
      ensureCastLoaded().then((ok) => {
        if (!googleBtn.isConnected) return;
        if (!ok) {
          googleBtn.textContent = 'Google Cast indisponivel';
          setStatus(googleStatus, 'O navegador nao liberou o Google Cast. Use o Chrome atualizado ou tente o DLNA abaixo.', 'warn');
          return;
        }
        const session = activeCastSession();
        googleBtn.disabled = false;
        googleBtn.textContent = googleLabel();
        if (session) {
          setStatus(googleStatus, `Conectado a ${castSessionName(session)}. Escolha o conteudo e toque no botao.`, 'ok');
        } else {
          setStatus(googleStatus, 'Pronto para conectar. A TV precisa estar na mesma rede Wi-Fi.');
        }
      });
    }

    googleBtn.addEventListener('click', async () => {
      if (googleBusy) return;
      const item = selectedItem();
      if (!item) { setStatus(googleStatus, 'Escolha um conteudo para transmitir.', 'error'); return; }
      googleBusy = true;
      loadingButton(googleBtn, true, 'Conectando...');
      try {
        let session = activeCastSession();
        if (!session) {
          try {
            await castContext().requestSession();
          } catch (err) {
            const reason = typeof err === 'string' ? err : (err && err.code) || '';
            if (reason === 'cancel' || reason === 'canceled') {
              setStatus(googleStatus, 'Conexao cancelada.', '');
              return;
            }
            throw new Error('Nao foi possivel conectar ao Chromecast. Confira se a TV esta na mesma rede.');
          }
          session = activeCastSession();
        }
        if (!session) throw new Error('Nao foi possivel conectar ao Chromecast.');
        const media = await resolveMedia(item);
        await castToGoogleCast(session, media);
        setStatus(googleStatus, `Transmitindo "${media.name}" para ${castSessionName(session)}.`, 'ok');
        toast(`Transmitindo "${media.name}" para a TV.`);
      } catch (err) {
        const message = (err && err.message) || 'Falha ao transmitir.';
        setStatus(googleStatus, message, 'error');
        toast(message, 'error');
      } finally {
        googleBusy = false;
        loadingButton(googleBtn, false);
        googleBtn.textContent = googleLabel();
      }
    });

    /* ----- DLNA (alternativa) ----- */
    const dlnaList = el('div', { class: 'cast-devices' });
    const dlnaStatus = el('p', { class: 'cast-status', text: 'Alternativa para TVs com DLNA/UPnP na mesma rede.' });
    const dlnaBtn = el('button', { class: 'btn btn-light btn-block', type: 'button', text: 'Procurar TVs (DLNA)' });
    body.appendChild(el('section', { class: 'cast-section' },
      el('div', { class: 'cast-sec-head' },
        el('span', { class: 'cast-sec-title', html: `${ICONS.tv}<span>DLNA</span>` }),
        el('span', { class: 'cast-pill alt', text: 'Alternativa' }),
      ),
      el('p', { class: 'cast-hint', text: 'TVs, receivers e TV boxes com DLNA. Usa um agente local na mesma rede da TV.' }),
      dlnaBtn,
      dlnaList,
      dlnaStatus,
    ));

    let dlnaBusy = false;

    async function dlnaSend(device) {
      if (dlnaBusy) return;
      const item = selectedItem();
      if (!item) { setStatus(dlnaStatus, 'Escolha um conteudo para transmitir.', 'error'); return; }
      dlnaBusy = true;
      setStatus(dlnaStatus, `Enviando para ${device.name || 'TV'}...`);
      try {
        const media = await resolveMedia(item);
        await dlnaRequest('/cast', {
          method: 'POST',
          body: {
            deviceId: device.id,
            url: media.url,
            title: media.name,
            subtitle: media.subtitle,
            live: media.live,
            position: media.resume || 0,
          },
        }, 20000);
        setStatus(dlnaStatus, `"${media.name}" enviado para ${device.name || 'TV'}.`, 'ok');
        toast(`Transmitindo "${media.name}" para ${device.name || 'TV'}.`);
      } catch (err) {
        const offline = err && (err.name === 'AbortError' || err.name === 'TypeError');
        setStatus(dlnaStatus, offline
          ? `A TV ${device.name || ''} nao respondeu. Confira a rede e tente novamente.`.replace(/\s+/g, ' ')
          : ((err && err.message) || 'Falha ao enviar para a TV.'), 'error');
      } finally {
        dlnaBusy = false;
      }
    }

    dlnaBtn.addEventListener('click', async () => {
      if (dlnaBusy) return;
      dlnaBusy = true;
      clear(dlnaList);
      loadingButton(dlnaBtn, true, 'Procurando TVs...');
      setStatus(dlnaStatus, 'Procurando TVs DLNA na mesma rede...');
      try {
        const res = await dlnaRequest('/devices', {}, 8000);
        const devices = Array.isArray(res.devices) ? res.devices : [];
        if (!devices.length) {
          setStatus(dlnaStatus, 'Nenhuma TV DLNA encontrada. Confira se a TV esta ligada e na mesma rede Wi-Fi/roteador.');
        } else {
          setStatus(dlnaStatus, `${devices.length} TV${devices.length > 1 ? 's' : ''} encontrada${devices.length > 1 ? 's' : ''}. Toque em uma para transmitir o conteudo escolhido.`, 'ok');
          devices.forEach((device) => dlnaList.appendChild(el('button', {
            class: 'cast-device',
            type: 'button',
            onclick: () => dlnaSend(device),
          },
            el('span', { class: 'cast-device-icon', html: ICONS.tv }),
            el('span', { class: 'cast-device-txt' },
              el('strong', { text: device.name || 'TV DLNA' }),
              el('small', { text: [device.model, device.address].filter(Boolean).join(' · ') || 'DLNA' }),
            ),
          )));
        }
      } catch (err) {
        const offline = err && (err.name === 'AbortError' || err.name === 'TypeError');
        setStatus(dlnaStatus, offline
          ? 'Agente DLNA nao encontrado neste computador. No PC ligado a mesma rede da TV, inicie o agente local (tools/dlna-local.cmd) e tente de novo.'
          : ((err && err.message) || 'Falha ao procurar TVs DLNA.'), 'error');
      } finally {
        dlnaBusy = false;
        loadingButton(dlnaBtn, false);
      }
    });

    modal({
      title: 'Transmitir para TV',
      body,
      wide: true,
      actions: [
        { label: 'Espelhar por codigo', variant: 'btn-ghost', onClick: () => { location.href = 'tv.php'; return false; } },
        { label: 'Fechar', variant: 'btn-light' },
      ],
    });
  }

  return { open, resolveMedia };
})();
