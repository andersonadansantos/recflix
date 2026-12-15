/* Espelhar na TV: ao clicar, tenta abrir a funcao de espelhamento do aparelho.
   Se o navegador nao permitir, mostra um tutorial curto para Android e iOS. */
const CastTV = (() => {
  /** Video que esta tocando agora (ou o primeiro da pagina). */
  function currentVideo() {
    const list = Array.from(document.querySelectorAll('video'));
    return list.find((v) => !v.paused && !v.ended) || list[0] || null;
  }

  /** 1) Player com Remote Playback: abre o seletor de TV do proprio navegador. */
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

  /** 2) Presentation API: no Chrome do Android abre o seletor de TV do sistema. */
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

  /** Tutorial curto: Android e iOS. */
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
      text: 'O navegador nao abriu o espelhamento sozinho. Faca pelo propio celular:',
      body: el('div', {}, tabs, list),
      actions: [{ label: 'Fechar', variant: 'btn-primary' }],
    });
  }

  /** Clique no icone: tenta o espelhamento nativo; se nao houver, abre o tutorial. */
  async function open() {
    const a = await viaRemotePlayback();
    if (a === 'ok' || a === 'cancel') return;
    const b = await viaPresentation();
    if (b === 'ok' || b === 'cancel') return;
    showHelp();
  }

  return { open };
})();
