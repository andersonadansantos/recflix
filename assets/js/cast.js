/* Espelhar na TV: ao clicar, tenta abrir direto a funcao de espelhamento do aparelho. */
const CastTV = (() => {
  function say(text, kind) {
    if (typeof toast === 'function') toast(text, kind);
  }

  /** Video que esta tocando agora (ou o primeiro da pagina). */
  function currentVideo() {
    const list = Array.from(document.querySelectorAll('video'));
    return list.find((v) => !v.paused && !v.ended) || list[0] || null;
  }

  /** 1) Player com Remote Playback: abre o seletor de TV do proprio navegador. */
  async function viaRemotePlayback() {
    const video = currentVideo();
    if (!video || !video.remote || typeof video.remote.prompt !== 'function') return false;
    try {
      await video.remote.prompt();
      return true;
    } catch (err) {
      const name = (err && err.name) || '';
      if (name === 'NotAllowedError' || name === 'AbortError') return true;
      return false;
    }
  }

  /** 2) Presentation API: no Chrome do Android abre o seletor de TV do sistema. */
  async function viaPresentation() {
    if (!navigator.presentation || typeof window.PresentationRequest !== 'function') return false;
    try {
      const request = new PresentationRequest([location.href]);
      navigator.presentation.defaultRequest = request;
      await request.start();
      return true;
    } catch (err) {
      const name = (err && err.name) || '';
      if (name === 'NotAllowedError' || name === 'AbortError') return true;
      return false;
    }
  }

  /** 3) Sem API no navegador: nao ha como abrir o espelhamento por codigo. */
  async function open() {
    if (await viaRemotePlayback()) return;
    if (await viaPresentation()) return;
    say('Este navegador nao abre o espelhamento. Use o espelhamento do seu celular.', 'info');
  }

  return { open };
})();
