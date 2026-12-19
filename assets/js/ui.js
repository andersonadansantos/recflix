/* Componentes e utilidades de interface */
const ICONS = {
  play: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.14v13.72L19 12z"/></svg>',
  pause: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 5h4v14H6zM14 5h4v14h-4z"/></svg>',
  plus: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
  check: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M4 12.5l5 5L20 6.5"/></svg>',
  info: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.6"/></svg>',
  alert: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M12 3.4L2.6 20h18.8L12 3.4z"/><path d="M12 9.4v4.8M12 17.4v.6"/></svg>',
  trash: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M4 7h16M9 7V4.5h6V7M6.5 7l1 13h9l1-13M10 11v5M14 11v5"/></svg>',
  chevronLeft: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>',
  chevronRight: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>',
  chevronDown: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>',
  search: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.6-3.6"/></svg>',
  close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>',
  volume: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9z"/><path d="M16 8.5a5 5 0 010 7M18.5 6a8 8 0 010 12" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>',
  mute: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9z"/><path d="M16 9l5 6M21 9l-5 6" fill="none" stroke="currentColor" stroke-width="1.9"/></svg>',
  fullscreen: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>',
  exitFullscreen: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg>',
  settings: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.9l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.9-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1A1.7 1.7 0 009 19.4a1.7 1.7 0 00-1.9.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.9 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1A1.7 1.7 0 004.6 9a1.7 1.7 0 00-.3-1.9l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.9.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.9-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.9v.1a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/></svg>',
  next: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 5l10 7-10 7zM18 5h2v14h-2z"/></svg>',
  prev: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18 5L8 12l10 7zM4 5h2v14H4z"/></svg>',
  back: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>',
  list: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/></svg>',
  film: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 4v16M17 4v16M3 9h18M3 15h18"/></svg>',
  tv: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M8 2.5L12 6l4-3.5"/></svg>',
  home: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/></svg>',
  series: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 3.5L12 7l4-3.5"/></svg>',
  user: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/></svg>',
  logout: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M14 4h5v16h-5M10 8l-4 4 4 4M6 12h9"/></svg>',
  spinner: '<span class="spinner sm" aria-hidden="true"></span>',
  star: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z"/></svg>',
  cast: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M3 18.5a2.5 2.5 0 012.5 2.5M3 14.5A6.5 6.5 0 019.5 21M3 10.5A10.5 10.5 0 0113.5 21"/><path d="M3 6.5V5a2 2 0 012-2h14a2 2 0 012 2v14a2 2 0 01-2 2h-7"/></svg>',
  thumbUp: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 10v10H4V10h3zM7 10l4-6c1.2 0 2 .8 2 2v3h5.5c1 0 1.7.9 1.5 1.9l-1.2 6.2c-.2.9-.9 1.4-1.8 1.4H7"/></svg>',
  thumbDown: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 14V4h3v10h-3zM17 14l-4 6c-1.2 0-2-.8-2-2v-3H5.5c-1 0-1.7-.9-1.5-1.9l1.2-6.2C5.4 6 6.1 5.5 7 5.5h10"/></svg>',
};

function el(tag, attrs = {}, ...children) {
  const node = document.createElement(tag);
  for (const [key, value] of Object.entries(attrs || {})) {
    if (value === null || value === undefined || value === false) continue;
    if (key === 'class') node.className = value;
    else if (key === 'text') node.textContent = value;
    else if (key === 'html') node.innerHTML = value;
    else if (key === 'dataset') Object.assign(node.dataset, value);
    else if (key.startsWith('on') && typeof value === 'function') node.addEventListener(key.slice(2), value);
    else if (key === 'value') node.value = value;
    else if (key === 'checked' || key === 'disabled' || key === 'selected') node[key] = !!value;
    else node.setAttribute(key, value);
  }
  for (const child of children.flat(4)) {
    if (child === null || child === undefined || child === false) continue;
    node.append(child instanceof Node ? child : document.createTextNode(String(child)));
  }
  return node;
}

function clear(node) {
  while (node.firstChild) node.removeChild(node.firstChild);
  return node;
}

function toast(message, type = 'success', timeout = 4200) {
  const root = document.getElementById('toasts');
  if (!root) return;
  const item = el('div', { class: `toast ${type}`, role: 'status', text: message });
  root.appendChild(item);
  setTimeout(() => {
    item.style.opacity = '0';
    item.style.transform = 'translateY(10px)';
    item.style.transition = 'opacity .25s, transform .25s';
    setTimeout(() => item.remove(), 300);
  }, timeout);
}

function avatarColor(color) {
  return ['red', 'blue', 'green', 'purple', 'gold', 'teal', 'pink', 'slate'].includes(color) ? color : 'slate';
}

/* Estilos DiceBear com licenca CC0 1.0 (mesma lista de app/Avatars.php). */
const AVATAR_STYLES = [
  ['blobs', 'Blobs'], ['cameo', 'Cameo'], ['clay', 'Clay'], ['constellation', 'Constellation'],
  ['critters', 'Critters'], ['cutouts', 'Cutouts'], ['disco', 'Disco'], ['gaze', 'Gaze'],
  ['glass', 'Glass'], ['identicon', 'Identicon'], ['initial-face', 'Initial Face'], ['initials', 'Initials'],
  ['landscape', 'Landscape'], ['line-face', 'Line Face'], ['loops', 'Loops'], ['lorelei-neutral', 'Lorelei Neutral'],
  ['lorelei', 'Lorelei'], ['marbles', 'Marbles'], ['moods', 'Moods'], ['notionists-neutral', 'Notionists Neutral'],
  ['notionists', 'Notionists'], ['open-peeps', 'Open Peeps'], ['patchwork', 'Patchwork'], ['pixel-art-neutral', 'Pixel Art Neutral'],
  ['pixel-art', 'Pixel Art'], ['pixelbot', 'Pixelbot'], ['planets', 'Planets'], ['rings', 'Rings'],
  ['shadows', 'Shadows'], ['shape-grid', 'Shape Grid'], ['shapes', 'Shapes'], ['slice', 'Slice'],
  ['sprouts', 'Sprouts'], ['squircles', 'Squircles'], ['stack', 'Stack'], ['stripes', 'Stripes'],
  ['thumbs', 'Thumbs'], ['triangles', 'Triangles'], ['voxel-art', 'Voxel Art'], ['voxel-bot', 'Voxel Bot'],
  ['waves', 'Waves'], ['weave', 'Weave'],
];

function parseDiceAvatar(value) {
  const m = /^db:([a-z0-9-]+):([A-Za-z0-9_-]{1,12})$/.exec(String(value || ''));
  if (!m || !AVATAR_STYLES.some(([slug]) => slug === m[1])) return null;
  return { style: m[1], seed: m[2] };
}

function diceAvatarUrl(style, seed) {
  return `avatar.php?style=${encodeURIComponent(style)}&seed=${encodeURIComponent(seed)}`;
}

function diceAvatarValue(style, seed) {
  return `db:${style}:${seed}`;
}

function randomAvatarSeed() {
  const chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
  let out = '';
  try {
    const buf = new Uint8Array(8);
    crypto.getRandomValues(buf);
    for (const b of buf) out += chars[b % chars.length];
  } catch (e) {
    for (let i = 0; i < 8; i++) out += chars[Math.floor(Math.random() * chars.length)];
  }
  return out;
}

function avatarNode(name, color, size = '') {
  const initial = (name || '?').trim().charAt(0).toUpperCase() || '?';
  const dice = parseDiceAvatar(color);
  if (dice) {
    const img = el('img', { src: diceAvatarUrl(dice.style, dice.seed), alt: '', loading: 'lazy', decoding: 'async' });
    const span = el('span', { class: `avatar avatar-img ${size}`.trim(), 'aria-hidden': 'true' }, img);
    img.addEventListener('error', () => {
      span.className = `avatar ${avatarColor('slate')} ${size}`.trim();
      span.textContent = initial;
    });
    return span;
  }
  return el('span', { class: `avatar ${avatarColor(color)} ${size}`.trim(), 'aria-hidden': 'true', text: initial });
}

function posterFallback(name) {
  return el('div', { class: 'poster-fallback', text: name || 'Sem imagem' });
}

/* Troca o tamanho de uma imagem do TMDB (ex.: w342 -> w185). */
function tmdbImage(src, size) {
  return String(src || '').replace(/(image\.tmdb\.org\/t\/p\/)[^/]+\//, `$1${size}/`);
}

function safeImage(src, alt, name, opts = {}) {
  const wrap = el('span', { class: 'media-fill' });
  if (src) {
    const attrs = { src, alt: alt || '', loading: 'lazy', decoding: 'async' };
    // Cards usam w342; oferece w185 para telas pequenas e economiza dados.
    if (!opts.srcset && /image\.tmdb\.org\/t\/p\/w342\//.test(src)) {
      attrs.srcset = `${tmdbImage(src, 'w185')} 185w, ${src} 342w`;
      attrs.sizes = '(max-width: 640px) 32vw, 170px';
    }
    if (opts.srcset) { attrs.srcset = opts.srcset; attrs.sizes = opts.sizes || '100vw'; }
    if (opts.fetchpriority) attrs.fetchpriority = opts.fetchpriority;
    const img = el('img', attrs);
    img.addEventListener('error', () => {
      img.remove();
      wrap.appendChild(posterFallback(name));
    });
    wrap.appendChild(img);
  } else {
    wrap.appendChild(posterFallback(name));
  }
  return wrap;
}

function formatTime(seconds) {
  if (!Number.isFinite(seconds) || seconds < 0) seconds = 0;
  const s = Math.floor(seconds % 60);
  const m = Math.floor((seconds / 60) % 60);
  const h = Math.floor(seconds / 3600);
  return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}` : `${m}:${String(s).padStart(2, '0')}`;
}

function formatReleaseDate(value) {
  if (!value) return null;
  const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (!m) return String(value);
  return `${m[3]}/${m[2]}/${m[1]}`;
}
function metaLine(item) {
  const parts = [];
  if (item.year) parts.push(item.year);
  if (item.type === 'series' && item.season_count) parts.push(`${item.season_count} temporada${item.season_count > 1 ? 's' : ''}`);
  if (item.type === 'live') parts.push('Ao vivo');
  if (item.genre) parts.push(item.genre);
  if (item.platform) parts.push(item.platform);
  const rd = formatReleaseDate(item.release_date);
  if (rd) parts.push(`Estreia ${rd}`);
  return parts;
}

function ageBadge(rating) {
  if (!rating) return null;
  return el('span', { class: 'badge-age', title: 'Classificacao indicativa', text: rating });
}

/* ---------- Avaliacoes (like / deslike) ---------- */
function voteCounts(item) {
  const likes = Math.max(0, Number(item && item.likes_count) || 0);
  const dislikes = Math.max(0, Number(item && item.dislikes_count) || 0);
  const raw = Number(item && item.my_vote);
  return { likes, dislikes, myVote: raw === 1 ? 1 : raw === -1 ? -1 : 0 };
}

/** Apenas exibe as quantidades (usado nos cards e no Hero). */
function voteStatsNode(item) {
  const c = voteCounts(item);
  const stat = (dir, count, active) => el('span', {
    class: `vote-stat ${dir}${active ? ' active' : ''}`,
    title: `${count} ${dir === 'up' ? (count === 1 ? 'curtida' : 'curtidas') : (count === 1 ? 'nao curtida' : 'nao curtidas')}`,
    'aria-label': `${count} ${dir === 'up' ? 'curtidas' : 'nao curtidas'}`,
  },
    el('span', { class: 'vote-ico', html: dir === 'up' ? ICONS.thumbUp : ICONS.thumbDown }),
    el('span', { class: 'vote-num', text: String(count) }),
  );
  return el('span', { class: 'vote-stats' }, stat('up', c.likes, c.myVote === 1), stat('down', c.dislikes, c.myVote === -1));
}

/** Botoes de like e deslike com contagem, usados na descricao e no fim do video. */
function createVoteControl(item, options = {}) {
  const upCount = el('span', { class: 'vote-count' });
  const downCount = el('span', { class: 'vote-count' });
  const upBtn = el('button', { class: 'vote-btn up', type: 'button', 'aria-pressed': 'false' },
    el('span', { class: 'vote-ico', html: ICONS.thumbUp }), el('span', { class: 'vote-label', text: 'Gostei' }), upCount);
  const downBtn = el('button', { class: 'vote-btn down', type: 'button', 'aria-pressed': 'false' },
    el('span', { class: 'vote-ico', html: ICONS.thumbDown }), el('span', { class: 'vote-label', text: 'Não gostei' }), downCount);
  const wrap = el('div', { class: 'vote-control' }, upBtn, downBtn);
  let busy = false;

  const render = () => {
    const c = voteCounts(item);
    upCount.textContent = String(c.likes);
    downCount.textContent = String(c.dislikes);
    upBtn.classList.toggle('active', c.myVote === 1);
    downBtn.classList.toggle('active', c.myVote === -1);
    upBtn.setAttribute('aria-pressed', c.myVote === 1 ? 'true' : 'false');
    downBtn.setAttribute('aria-pressed', c.myVote === -1 ? 'true' : 'false');
    upBtn.title = c.myVote === 1 ? 'Remover gostei' : 'Gostei';
    downBtn.title = c.myVote === -1 ? 'Remover nao gostei' : 'Nao gostei';
  };

  const send = async (vote) => {
    if (busy) return;
    if (typeof options.before === 'function' && options.before() === false) return;
    busy = true;
    upBtn.disabled = true;
    downBtn.disabled = true;
    try {
      const res = await API.post('rate', { content_id: item.id, vote });
      item.likes_count = res.likes_count;
      item.dislikes_count = res.dislikes_count;
      item.my_vote = res.my_vote;
      render();
      toast(item.my_vote === 1 ? 'Você gostou.' : item.my_vote === -1 ? 'Você não gostou.' : 'Avaliação removida.', 'info');
      if (typeof options.onChange === 'function') options.onChange(item, res);
    } catch (err) {
      toast(err && err.message ? err.message : 'Não foi possível registrar sua avaliação.', 'error');
    } finally {
      busy = false;
      upBtn.disabled = false;
      downBtn.disabled = false;
    }
  };
  upBtn.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); send(1); });
  downBtn.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); send(-1); });
  render();
  return { node: wrap, render, upBtn, downBtn };
}

/* ---------- Card ---------- */
function createCard(item, options = {}) {
  const card = el('button', {
    class: `card${item.type === 'live' ? ' card-live' : ''}`,
    type: 'button',
    'aria-label': `${item.name}${item.year ? ` (${item.year})` : ''}`,
    dataset: { id: String(item.id), type: item.type },
  });
  const poster = el('div', { class: 'card-poster' });
  poster.appendChild(safeImage(item.poster, item.name, item.name));
  if (item.rating != null) {
    poster.appendChild(el('span', { class: 'card-rating', text: `★ ${Number(item.rating).toFixed(1)}` }));
  }
  const isLive = item.type === 'live';
  if (isLive) {
    poster.appendChild(el('span', { class: 'card-badge live', text: 'AO VIVO' }));
  } else {
    const overlay = el('div', { class: 'card-overlay' },
      el('span', { class: 'card-title-in', text: item.name }),
    );
    poster.appendChild(overlay);
  }
  if (options.showProgress && item.progress) {
    const bar = el('div', { class: 'progress-bar' }, el('span', { style: `width:${item.progress}%` }));
    poster.appendChild(bar);
  }

  const info = el('div', { class: 'card-info' });
  const meta = metaLine(item);
  if (meta.length) info.appendChild(el('div', { class: 'meta', text: meta.join(' · ') }));
  const actions = el('div', { class: 'card-actions' });
  const playBtn = el('button', {
    type: 'button', title: item.type === 'live' ? 'Assistir agora' : 'Assistir', 'aria-label': 'Assistir',
    html: ICONS.play,
    onclick: (e) => { e.stopPropagation(); App.playItem(item); },
  });
  const listBtn = el('button', {
    type: 'button',
    title: item.in_list ? 'Remover da minha lista' : 'Adicionar a minha lista',
    'aria-label': item.in_list ? 'Remover da minha lista' : 'Adicionar a minha lista',
    html: item.in_list ? ICONS.check : ICONS.plus,
    onclick: async (e) => {
      e.stopPropagation();
      try {
        const res = await API.post('list/toggle', { content_id: item.id });
        item.in_list = res.in_list;
        listBtn.innerHTML = res.in_list ? ICONS.check : ICONS.plus;
        toast(res.in_list ? 'Adicionado a minha lista.' : 'Removido da minha lista.', 'info');
      } catch (err) {
        toast(err.message, 'error');
      }
    },
  });
  actions.append(playBtn, listBtn);
  info.appendChild(actions);
  poster.appendChild(info);

  if (item.rank) {
    card.classList.add('card-top10');
    card.appendChild(el('span', { class: 'top10-rank', 'aria-hidden': 'true', text: String(item.rank) }));
  }
  card.appendChild(poster);
  if (isLive) {
    card.appendChild(el('div', { class: 'card-live-foot' },
      el('span', { class: 'card-live-title', text: item.name }),
    ));
  }
  card.appendChild(el('div', { class: 'card-votes' }, voteStatsNode(item)));
  card.addEventListener('click', () => App.openItem(item));
  card.addEventListener('focus', () => {
    card.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  });
  return card;
}

/* ---------- Carrossel ---------- */
function createRow(row) {
  const section = el('section', { class: 'row', dataset: { row: row.id } });
  const header = el('div', { class: 'row-head' }, el('h2', { class: 'row-title', text: row.title }));
  if (row.kind === 'mylist') {
    header.appendChild(el('a', { class: 'row-link', href: '#/mylist', text: 'Ver tudo' }));
  }
  const track = el('div', { class: 'row-track', role: 'list' });
  track.style.scrollSnapType = 'none';
  let displayItems = Array.isArray(row.items) ? row.items.slice() : [];
  if (row.id === 'new-releases-movies') {
    displayItems.sort((a, b) => {
      const da = /^\d{4}-\d{2}-\d{2}/.test(a && a.release_date) ? a.release_date : '';
      const db = /^\d{4}-\d{2}-\d{2}/.test(b && b.release_date) ? b.release_date : '';
      if (da && db && da !== db) return db.localeCompare(da);
      if (da && !db) return -1;
      if (!da && db) return 1;
      return (b && b.id || 0) - (a && a.id || 0);
    });
  }
  displayItems.forEach((item) => {
    const wrap = el('div', { role: 'listitem', style: 'display:contents' });
    wrap.appendChild(createCard(item, { showProgress: row.kind === 'continue' || row.kind === 'mylist' }));
    track.appendChild(wrap);
  });

  const left = el('button', { class: 'row-arrow left', type: 'button', 'aria-label': 'Voltar', html: ICONS.chevronLeft, disabled: true });
  const right = el('button', { class: 'row-arrow right', type: 'button', 'aria-label': 'Avancar', html: ICONS.chevronRight });
  const amount = () => Math.max(track.clientWidth * 0.82, 300);
  left.addEventListener('click', () => track.scrollBy({ left: -amount(), behavior: 'smooth' }));
  right.addEventListener('click', () => track.scrollBy({ left: amount(), behavior: 'smooth' }));
  const update = () => {
    left.disabled = track.scrollLeft < 8;
    right.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 8;
  };
  track.addEventListener('scroll', update, { passive: true });
  requestAnimationFrame(() => {
    // Alguns navegadores aplicam o padding como deslocamento inicial do scroll-snap.
    track.scrollLeft = 0;
    update();
  });

  const wrap = el('div', { class: 'row-wrap' }, track, left, right);
  section.append(header, wrap);
  return section;
}

/*
 * Linha sob demanda: monta o conteudo so quando ela chega perto da tela.
 * Isso reduz muito o HTML e as imagens carregadas na abertura da home.
 */
const rowObserver = ('IntersectionObserver' in window)
  ? new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        const holder = entry.target;
        rowObserver.unobserve(holder);
        const row = holder._rowData;
        if (row && holder.isConnected) holder.replaceWith(createRow(row));
      });
    }, { rootMargin: '400px 0px' })
  : null;

function lazyRow(row) {
  if (!rowObserver) return createRow(row);
  const track = el('div', { class: 'row-track row-lazy-track' });
  for (let i = 0; i < 7; i++) track.appendChild(el('div', { class: 'skel skel-card' }));
  const holder = el('section', { class: 'row row-lazy', dataset: { row: row.id } },
    el('div', { class: 'row-head' }, el('h2', { class: 'row-title', text: row.title })),
    track,
  );
  holder._rowData = row;
  rowObserver.observe(holder);
  return holder;
}

function createGrid(items, options = {}) {
  const grid = el('div', { class: `grid${options.live ? ' grid-live' : ''}`, role: 'list' });
  if (!items.length) return grid;
  items.forEach((item) => {
    const holder = el('div', { role: 'listitem', style: 'display:contents' });
    holder.appendChild(createCard(item));
    grid.appendChild(holder);
  });
  return grid;
}

function skeletonRow() {
  const wrap = el('div', { class: 'row' });
  wrap.appendChild(el('div', { class: 'row-head' }, el('div', { class: 'skel', style: 'width:180px;height:22px' })));
  const track = el('div', { class: 'row-track' });
  for (let i = 0; i < 8; i++) track.appendChild(el('div', { class: 'skel skel-card' }));
  wrap.appendChild(track);
  return wrap;
}

function skeletonGrid(count = 12) {
  const grid = el('div', { class: 'grid' });
  for (let i = 0; i < count; i++) grid.appendChild(el('div', { class: 'skel skel-card', style: 'width:100%' }));
  return grid;
}

function emptyState(title, text, hint, action) {
  const wrap = el('div', { class: 'empty-state' },
    el('span', { html: ICONS.film }),
    el('h2', { text: title }),
    el('p', { text }),
  );
  if (hint) wrap.appendChild(el('p', { class: 'hint', text: hint }));
  if (action) wrap.appendChild(action);
  return wrap;
}

/* ---------- Modais ---------- */
function modal({ title, text, body, actions, onClose, wide = false }) {
  const root = document.getElementById('modal-root');
  const previous = document.activeElement;
  const backdrop = el('div', { class: 'modal-backdrop', role: 'presentation' });
  const box = el('div', { class: 'modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': title || 'Dialogo', style: wide ? 'width:min(720px,100%)' : '' });
  box.appendChild(el('h3', { text: title || '' }));
  if (text) box.appendChild(el('p', { text }));
  if (body) box.appendChild(body);
  const actionRow = el('div', { class: 'modal-actions' });
  (actions || [{ label: 'Fechar', variant: 'btn-ghost' }]).forEach((a) => {
    actionRow.appendChild(el('button', {
      class: `btn ${a.variant || 'btn-primary'}`,
      type: 'button',
      text: a.label,
      onclick: async (e) => {
        if (a.onClick) {
          const result = await a.onClick(e, close);
          if (result === false) return;
        }
        close();
      },
    }));
  });
  box.appendChild(actionRow);
  backdrop.appendChild(box);
  backdrop.addEventListener('click', (e) => { if (e.target === backdrop) close(); });
  function onKey(e) {
    if (e.key === 'Escape') { e.preventDefault(); close(); }
    if (e.key === 'Tab') {
      const focusables = box.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
      if (!focusables.length) return;
      const first = focusables[0];
      const last = focusables[focusables.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  }
  function close() {
    document.removeEventListener('keydown', onKey);
    backdrop.remove();
    if (previous && previous.focus) previous.focus();
    if (onClose) onClose();
  }
  box.__close = close;
  document.addEventListener('keydown', onKey);
  root.appendChild(backdrop);
  const focusTarget = box.querySelector('input, select, textarea, button');
  if (focusTarget) setTimeout(() => focusTarget.focus(), 30);
  return { close, box };
}

function confirmDialog(title, text, confirmLabel = 'Confirmar') {
  return new Promise((resolve) => {
    let settled = false;
    const done = (value) => { if (!settled) { settled = true; resolve(value); } };
    modal({
      title,
      text,
      actions: [
        { label: 'Cancelar', variant: 'btn-ghost', onClick: () => done(false) },
        { label: confirmLabel, variant: 'btn-primary', onClick: () => done(true) },
      ],
      onClose: () => done(false),
    });
  });
}

function loadingButton(btn, loading, label) {
  if (loading) {
    btn.dataset.label = btn.textContent;
    btn.disabled = true;
    btn.textContent = '';
    btn.append(el('span', { html: ICONS.spinner }), document.createTextNode(label || 'Aguarde...'));
  } else {
    btn.disabled = false;
    btn.textContent = btn.dataset.label || 'Enviar';
  }
}
