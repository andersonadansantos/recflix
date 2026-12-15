/* Espelhar na TV: pede o espelhamento nativo do celular (iOS ou Android). */
const CastTV = (() => {
  /** Detecta o sistema do aparelho que esta usando o site. */
  function detectPlatform() {
    const ua = navigator.userAgent || '';
    const touchMac = /Macintosh/.test(ua) && (navigator.maxTouchPoints || 0) > 1;
    if (/iPhone|iPad|iPod/.test(ua) || touchMac) return 'ios';
    if (/Android/i.test(ua)) return 'android';
    return 'desktop';
  }

  const STEPS = {
    ios: {
      name: 'iPhone / iPad',
      icon: 'phone',
      steps: [
        'Conecte o iPhone ou iPad na mesma rede Wi-Fi da TV.',
        'Abra o Centro de Controle: deslize o dedo do canto superior direito da tela para baixo.',
        'Toque em "Espelhamento de Tela" (icone de duas telas).',
        'Escolha a sua TV na lista (AirPlay).',
        'Volte ao RECFLIX e toque em assistir. A tela do celular aparece na TV.',
      ],
      tip: 'Nao aparece a TV? Confira se ela aceita AirPlay e se esta na mesma rede Wi-Fi.',
    },
    android: {
      name: 'Android',
      icon: 'phone',
      steps: [
        'Conecte o celular na mesma rede Wi-Fi da TV.',
        'Abra as Configuracoes rapidas: deslize o dedo de cima para baixo duas vezes.',
        'Toque em "Transmitir", "Smart View", "Espelhar tela" ou "Cast".',
        'Escolha a sua TV na lista.',
        'Volte ao RECFLIX e toque em assistir. A tela do celular aparece na TV.',
      ],
      tip: 'O nome do botao muda conforme a marca. Se nao existir, a TV pode nao aceitar espelhamento.',
    },
  };

  function stepList(steps) {
    const list = el('ol', { class: 'mirror-steps' });
    steps.forEach((text) => list.appendChild(el('li', { text })));
    return list;
  }

  function open() {
    const platform = detectPlatform();
    const body = el('div', { class: 'cast-modal' });

    body.appendChild(el('p', {
      class: 'cast-lead',
      text: 'O RECFLIX usa o espelhamento do proprio celular. Abra o site no celular e espelhe a tela para a TV.',
    }));

    const tabs = el('div', { class: 'mirror-tabs', role: 'tablist' });
    const panel = el('section', { class: 'cast-section' });

    const order = platform === 'android' ? ['android', 'ios'] : ['ios', 'android'];
    let current = platform === 'android' ? 'android' : 'ios';

    function render() {
      const data = STEPS[current];
      clear(panel);
      panel.append(
        el('div', { class: 'cast-sec-head' },
          el('span', { class: 'cast-sec-title', html: `${ICONS.tv}<span>${data.name}</span>` }),
          el('span', { class: 'cast-pill', text: 'Passo a passo' }),
        ),
        stepList(data.steps),
        el('p', { class: 'cast-hint', text: data.tip }),
      );
      Array.from(tabs.children).forEach((btn) => {
        const on = btn.dataset.platform === current;
        btn.classList.toggle('active', on);
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
      });
    }

    order.forEach((key) => {
      tabs.appendChild(el('button', {
        class: 'mirror-tab',
        type: 'button',
        role: 'tab',
        'data-platform': key,
        text: STEPS[key].name,
        onclick: () => { current = key; render(); },
      }));
    });

    body.append(tabs, panel);

    if (platform === 'desktop') {
      body.appendChild(el('p', {
        class: 'cast-status warn',
        text: 'Voce esta no computador. O espelhamento nativo funciona no celular. Abra o RECFLIX no celular para espelhar.',
      }));
    }

    const link = location.href;
    const copyBtn = el('button', { class: 'btn btn-light btn-block', type: 'button', text: 'Copiar link do site' });
    copyBtn.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(link);
        toast('Link copiado. Abra no celular e espelhe a tela.');
      } catch (e) {
        toast('Nao foi possivel copiar. Abra o site direto no celular.', 'error');
      }
    });
    body.appendChild(copyBtn);

    render();

    modal({
      title: 'Espelhar na TV',
      body,
      wide: true,
      actions: [
        { label: 'Espelhar por codigo', variant: 'btn-ghost', onClick: () => { location.href = 'tv.php'; return false; } },
        { label: 'Fechar', variant: 'btn-light' },
      ],
    });
  }

  return { open };
})();
