/* RECFLIX - painel administrativo */
const AdminApp = (() => {
  const root = document.getElementById('admin-root');
  const state = { user: null, csrf: '', timer: null, section: 'dashboard', listsCache: [], serversCache: [], turnstileSiteKey: '0x4AAAAAAGrN45WED5EHQxEK', turnstileRequired: true };

  const NAV = [
    { group: 'Visao geral' },
    { id: 'dashboard', label: 'Dashboard', href: '#/dashboard', icon: ICONS.home },
    { group: 'Catalogo' },
    { id: 'movies', label: 'Filmes', href: '#/movies', icon: ICONS.film },
    { id: 'series', label: 'Series', href: '#/series', icon: ICONS.series },
    { id: 'live', label: 'Canais ao vivo', href: '#/live', icon: ICONS.tv },
    { id: 'categories', label: 'Categorias', href: '#/categories', icon: ICONS.list },
    { group: 'Fontes' },
    { id: 'lists', label: 'Fonte M3U', href: '#/lists', icon: ICONS.list },
    { id: 'servers', label: 'Servidores', href: '#/servers', icon: ICONS.list },
    { id: 'runs', label: 'Sincronizacoes', href: '#/runs', icon: ICONS.next },
    { id: 'duplicates', label: 'Duplicidades', href: '#/duplicates', icon: ICONS.check },
    { id: 'errors', label: 'Logs de erro', href: '#/errors', icon: ICONS.info },
    { group: 'Integracoes' },
    { id: 'tmdb', label: 'TMDB', href: '#/tmdb', icon: ICONS.star },
    { group: 'Monetizacao' },
    { id: 'plans', label: 'Planos', href: '#/plans', icon: ICONS.star },
    { id: 'subscriptions', label: 'Assinaturas', href: '#/subscriptions', icon: ICONS.user },
    { id: 'payments', label: 'Pagamentos', href: '#/payments', icon: ICONS.star, superOnly: true },
    { id: 'payment', label: 'Config. Pagamento', href: '#/payment', icon: ICONS.settings, superOnly: true },
    { id: 'googleplay', label: 'Google Play Billing', href: '#/googleplay', icon: ICONS.star, superOnly: true },
    { id: 'ads', label: 'Anuncios', href: '#/ads', icon: ICONS.cast, superOnly: true },
    { id: 'push', label: 'Notificacoes Push', href: '#/push', icon: ICONS.info },
    { group: 'Administracao' },
    { id: 'users', label: 'Usuarios', href: '#/users', icon: ICONS.user, superOnly: true },
    { id: 'privacy', label: 'Privacidade', href: '#/privacy', icon: ICONS.info, superOnly: true },
    { id: 'deletions', label: 'Exclusoes de conta', href: '#/deletions', icon: ICONS.close, superOnly: true },
    { id: 'reports', label: 'Erros reportados', href: '#/reports', icon: ICONS.alert },
    { id: 'email', label: 'E-mail', href: '#/email', icon: ICONS.info, superOnly: true },
    { id: 'settings', label: 'Configuracoes', href: '#/settings', icon: ICONS.settings, superOnly: true },
  ];

  const TYPE_LABEL = { movie: 'filmes', series: 'series', live: 'canais' };

  /* ---------- boot ---------- */
  async function boot() {
    try {
      const session = await API.get('auth/status');
      API.setCsrf(session.csrf);
      state.csrf = session.csrf;
      state.turnstileSiteKey = session.turnstile_site_key || state.turnstileSiteKey;
      state.turnstileRequired = session.turnstile_required !== false;
      if (!session.authenticated) {
        renderLogin();
        return;
      }
      if (session.user.role === 'user') {
        renderDenied();
        return;
      }
      state.user = session.user;
      buildLayout();
      window.addEventListener('hashchange', route);
      route();
    } catch (err) {
      root.innerHTML = '';
      root.append(el('div', { class: 'admin-login' }, el('div', { class: 'card-box' },
        el('div', { class: 'brand' }, el('span', { class: 'brand-logo' }, el('img', { src: 'assets/img/recflix-logo.webp?v=20261357', alt: 'RECFLIX', width: '824', height: '156' }))),
        el('p', { style: 'color:#b3b3b3;margin:10px 0 18px', text: err.message }),
        el('button', { class: 'btn btn-primary btn-block', text: 'Recarregar', onclick: () => location.reload() }),
      )));
    }
  }

  const TURNSTILE_FALLBACK_SITE_KEY = '0x4AAAAAAGrN45WED5EHQxEK';
  function turnstileSiteKey() { return state.turnstileSiteKey || TURNSTILE_FALLBACK_SITE_KEY; }
  function createTurnstileWidget() {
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

  function renderLogin() {
    root.innerHTML = '';
    const error = el('div', { class: 'form-error' });
    const email = el('input', { class: 'input', type: 'email', placeholder: 'E-mail do administrador', autocomplete: 'email' });
    const password = el('input', { class: 'input', type: 'password', placeholder: 'Senha', autocomplete: 'current-password' });
    const turnstileWrap = createTurnstileWidget();
    const submit = el('button', { class: 'btn btn-primary btn-block btn-lg', type: 'submit', text: 'Entrar no painel' });
    const form = el('form', { novalidate: '' },
      error,
      el('div', { class: 'field' }, el('label', { text: 'E-mail' }), email),
      el('div', { class: 'field' }, el('label', { text: 'Senha' }), password),
      turnstileWrap,
      submit,
    );
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      error.classList.remove('show');
      const token = turnstileToken(turnstileWrap);
      if (state.turnstileRequired && !token) {
        error.textContent = 'Complete a verificacao de seguranca.';
        error.classList.add('show');
        return;
      }
      loadingButton(submit, true, 'Entrando...');
      try {
        await API.post('auth/login', { email: email.value.trim(), password: password.value, turnstile_token: token });
        location.reload();
      } catch (err) {
        error.textContent = err.message;
        error.classList.add('show');
        resetTurnstile(turnstileWrap);
        loadingButton(submit, false);
      }
    });
    root.appendChild(el('div', { class: 'admin-login' }, el('div', { class: 'card-box' },
      el('div', { class: 'brand' }, el('span', { class: 'brand-logo' }, el('img', { src: 'assets/img/recflix-logo.webp?v=20261357', alt: 'RECFLIX', width: '824', height: '156' }))),
      el('p', { style: 'font-size:11px;letter-spacing:.2em;color:#8c8c8c;margin:6px 0 22px', text: 'PAINEL ADMINISTRATIVO' }),
      form,
      el('div', { style: 'display:flex;justify-content:space-between;margin-top:16px;font-size:12px' },
        el('a', { href: './', style: 'color:#cfcfcf', text: 'Ir para o site' }),
        el('span', { style: 'color:#777', text: 'Acesso restrito' }),
      ),
    )));
    email.focus();
  }

  function renderDenied() {
    root.innerHTML = '';
    root.appendChild(el('div', { class: 'admin-login' }, el('div', { class: 'card-box' },
      el('h1', { text: 'Acesso restrito' }),
      el('p', { class: 'sub', text: 'Sua conta nao tem permissao de administrador.' }),
      el('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' },
        el('a', { class: 'btn btn-ghost', href: './', text: 'Voltar ao site' }),
        el('button', { class: 'btn btn-primary', text: 'Sair', onclick: async () => { try { await API.post('auth/logout'); } catch (e) { /* ignore */ } location.href = './'; } }),
      ),
    )));
  }

  function buildLayout() {
    root.innerHTML = '';
    const sidebar = el('aside', { class: 'admin-sidebar' });
    sidebar.appendChild(el('a', { class: 'brand', href: '#/dashboard' },
      el('span', { class: 'brand-logo' }, el('img', { src: 'assets/img/recflix-logo.webp?v=20261357', alt: 'RECFLIX', width: '824', height: '156' })),
      el('small', { text: 'ADMIN' }),
    ));
    const nav = el('nav', { class: 'admin-nav', 'aria-label': 'Menu administrativo' });
    NAV.forEach((item) => {
      if (item.group) {
        nav.appendChild(el('div', { class: 'nav-group', text: item.group }));
        return;
      }
      if (item.superOnly && state.user.role !== 'superadmin') return;
      const link = el('a', { href: item.href, dataset: { section: item.id } }, el('span', { html: item.icon }), el('span', { text: item.label }));
      nav.appendChild(link);
    });
    sidebar.appendChild(nav);
    sidebar.appendChild(el('div', { class: 'admin-sidebar-foot' },
      el('div', { class: 'admin-user' },
        avatarNode(state.user.name, 'red'),
        el('div', { class: 'info' }, el('strong', { text: state.user.name }), el('small', { text: state.user.role })),
      ),
      el('a', { class: 'btn btn-ghost btn-sm', href: './', style: 'width:100%', text: 'Ver site' }),
      el('button', { class: 'btn btn-outline btn-sm', type: 'button', text: 'Sair', onclick: async () => { try { await API.post('auth/logout'); } catch (e) { /* ignore */ } location.href = './'; } }),
    ));
    const main = el('main', { class: 'admin-main', id: 'admin-main' });
    root.appendChild(el('div', { class: 'admin-layout' }, sidebar, main));
  }

  function route() {
    if (state.timer) clearInterval(state.timer);
    state.timer = null;
    const raw = (location.hash || '#/dashboard').replace(/^#\//, '');
    const [path, queryString] = raw.split('?');
    const parts = path.split('/');
    const query = new URLSearchParams(queryString || '');
    state.section = parts[0] || 'dashboard';
    document.querySelectorAll('.admin-nav a').forEach((a) => a.classList.toggle('active', a.dataset.section === state.section));
    const main = document.getElementById('admin-main');
    if (!main) return;

    const runners = {
      dashboard: renderDashboard,
      movies: () => renderContents('movie', main, query),
      series: () => renderContents('series', main, query),
      live: () => renderContents('live', main, query),
      categories: renderCategories,
      lists: renderLists,
      servers: renderServers,
      runs: renderRuns,
      duplicates: renderDuplicates,
      errors: renderErrors,
      tmdb: renderTmdb,
      plans: renderPlansAdmin,
      subscriptions: renderSubscriptions,
      payments: renderPayments,
      payment: renderPaymentConfig,
      googleplay: renderGooglePlayConfig,
      privacy: renderPrivacyConfig,
      deletions: renderDeletions,
      reports: renderReportedErrors,
      ads: renderAds,
      push: renderPushConfig,
      users: renderUsers,
      email: renderEmailConfig,
      settings: renderSettings,
      episodes: () => renderEpisodes(parseInt(parts[1], 10)),
    };
    const fn = runners[state.section] || renderDashboard;
    clear(main);
    main.appendChild(el('div', { class: 'admin-loading' }, el('span', { class: 'spinner sm' }), 'Carregando...'));
    Promise.resolve().then(() => fn(main)).catch((err) => {
      clear(main);
      main.append(header('Erro'), el('div', { class: 'admin-card' },
        el('p', { text: err.message }),
        el('button', { class: 'btn btn-primary', text: 'Tentar novamente', onclick: route })));
    });
  }

  function header(title, subtitle, actions = []) {
    return el('div', { class: 'admin-header' },
      el('div', {}, el('h1', { text: title }), subtitle ? el('p', { text: subtitle }) : null),
      el('div', { class: 'actions' }, ...actions),
    );
  }

  function btn(label, variant, onClick, title) {
    return el('button', { class: `btn ${variant || 'btn-ghost'} btn-sm`, type: 'button', text: label, title: title || label, onclick: onClick });
  }

  function badge(text, kind = 'mute') {
    return el('span', { class: `badge ${kind}`, text });
  }

  function statusBadge(status) {
    const map = { success: ['Concluida', 'ok'], error: ['Erro', 'err'], running: ['Em andamento', 'run'], queued: ['Na fila', 'warn'], never: ['Nunca', 'mute'], active: ['Ativo', 'ok'], hidden: ['Oculto', 'mute'], blocked: ['Bloqueado', 'err'], paused: ['Pausada', 'mute'], pending: ['Pendente', 'warn'], canceled: ['Cancelada', 'mute'], expired: ['Expirada', 'mute'] };
    const [label, kind] = map[status] || [status || '—', 'mute'];
    return badge(label, kind);
  }

  function humanDate(value) {
    if (!value) return '—';
    const normalized = String(value).replace(' ', 'T');
    const d = new Date(normalized);
    if (Number.isNaN(d.getTime())) return String(value);
    return d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
  }

  function table(headers, rows, emptyText = 'Nenhum registro encontrado.') {
    const wrap = el('div', { class: 'table-wrap' });
    const t = el('table', { class: 'admin-table' });
    const thead = el('thead');
    const trh = el('tr');
    headers.forEach((h) => trh.appendChild(el('th', { text: h })));
    thead.appendChild(trh);
    const tbody = el('tbody');
    if (!rows.length) {
      const tr = el('tr');
      tr.appendChild(el('td', { colspan: String(headers.length), class: 'table-empty', text: emptyText }));
      tbody.appendChild(tr);
    }
    rows.forEach((cells) => {
      const tr = el('tr');
      cells.forEach((cell) => {
        const td = el('td');
        if (cell && cell.nodeType) td.appendChild(cell);
        else if (cell && cell.cls) { td.className = cell.cls; td.appendChild(cell.content); }
        else td.textContent = cell === null || cell === undefined ? '—' : String(cell);
        tr.appendChild(td);
      });
      tbody.appendChild(tr);
    });
    t.append(thead, tbody);
    wrap.appendChild(t);
    return wrap;
  }

  function nameCell(name, sub, poster) {
    const frag = document.createDocumentFragment();
    if (poster) {
      const thumb = el('div', { class: 'thumb-mini' });
      thumb.appendChild(safeImage(poster, '', name));
      frag.appendChild(thumb);
    }
    const box = el('div', { class: 'name-cell', style: poster ? 'overflow:hidden' : '' }, el('strong', { text: name }), el('small', { text: sub || '' }));
    frag.appendChild(box);
    return frag;
  }

  function pager(pagination, onPage) {
    const pages = el('div', { class: 'pages' },
      el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Anterior', disabled: pagination.page <= 1, onclick: () => onPage(pagination.page - 1) }),
      el('span', { text: `Pagina ${pagination.page} de ${pagination.pages}` }),
      el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Proxima', disabled: pagination.page >= pagination.pages, onclick: () => onPage(pagination.page + 1) }),
    );
    return el('div', { class: 'pagination' }, el('span', { text: `${pagination.total} registro(s)` }), pages);
  }

  /* ---------- Dashboard ---------- */
  async function renderDashboard(main) {
    const data = await API.get('admin/dashboard');
    clear(main);
    const refresh = btn('Atualizar', 'btn-ghost', () => route());
    main.appendChild(header('Dashboard', 'Visao geral da plataforma e das sincronizacoes.', [
      el('a', { class: 'btn btn-ghost btn-sm', href: '#/lists', text: 'Gerenciar listas' }),
      refresh,
    ]));

    const c = data.counts;
    const stats = [
      ['Listas M3U', c.lists, `${c.lists_enabled} ativas`],
      ['Filmes', c.movies, 'no catalogo'],
      ['Series', c.series, 'no catalogo'],
      ['Episodios', c.episodes, 'vinculados'],
      ['Canais ao vivo', c.live, 'disponiveis'],
      ['Categorias', c.categories, `${c.hidden} itens ocultos`],
      ['Usuarios', c.users, `${c.profiles} perfis`],
      ['Listas com erro', c.lists_error, c.lists_error ? 'verifique os logs' : 'nenhum problema'],
    ];
    const grid = el('div', { class: 'stats-grid' });
    stats.forEach(([label, value, sub]) => {
      grid.appendChild(el('div', { class: 'stat-card' },
        el('div', { class: 'label', text: label }),
        el('div', { class: 'value', text: String(value) }),
        el('div', { class: 'sub', text: sub })));
    });
    main.appendChild(grid);

    const infoCard = el('div', { class: 'admin-card' },
      el('h2', { text: 'Status dos servicos' }),
      el('div', { class: 'service-list' },
        Object.values(data.services).map((s) => el('div', { class: 'service' },
          el('span', { class: `dot ${s.ok ? 'ok' : 'err'}` }),
          el('div', { class: 'grow' },
            el('strong', { text: s.label }),
            el('small', { text: s.last_tick ? `Ultima verificacao: ${humanDate(s.last_tick)}` : (s.ok ? 'Operacional' : 'Atencao necessaria') })),
          badge(s.ok ? 'OK' : 'Atencao', s.ok ? 'ok' : 'warn'),
        )),
        el('div', { class: 'service' },
          el('span', { class: 'dot ok' }),
          el('div', { class: 'grow' }, el('strong', { text: 'Ultima sincronizacao' }), el('small', { text: data.last_sync ? `${data.last_sync.list_name || 'Lista'} · ${humanDate(data.last_sync.finished_at || data.last_sync.started_at)}` : 'Nenhuma execucao registrada' })),
          statusBadge(data.last_sync ? data.last_sync.status : 'never'),
        ),
        data.running ? el('div', { class: 'service' },
          el('span', { class: 'dot' }),
          el('div', { class: 'grow' }, el('strong', { text: 'Sincronizacao em andamento' }), el('small', { text: humanDate(data.running.started_at) })),
          badge('Processando', 'run')) : null,
      ),
    );
    main.appendChild(infoCard);

    const recent = el('div', { class: 'admin-card flat' },
      el('div', { class: 'head' }, el('h2', { text: 'Sincronizacoes recentes' }), el('a', { href: '#/runs', class: 'btn btn-ghost btn-sm', text: 'Ver todas' })),
      table(['Lista', 'Modo', 'Inicio', 'Itens', 'Novos', 'Atualizados', 'Erros', 'Status'], data.recent_runs.map((r) => [
        r.list_name || '—',
        r.mode,
        humanDate(r.started_at),
        String(r.found),
        String(r.added),
        String(r.updated),
        String(r.errors),
        statusBadge(r.status),
      ]), 'Nenhuma sincronizacao executada ainda.'),
    );
    main.appendChild(recent);

    if (data.running) {
      state.timer = setInterval(() => {
        if (document.getElementById('admin-main')) route();
      }, 6000);
    }
  }

  /* ---------- Listas M3U (ate 50, ate 10 ativas) ---------- */
  async function renderLists(main) {
    const lists = await API.get('admin/lists/list');
    state.listsCache = lists;
    const activeCount = lists.filter((l) => Number(l.enabled) === 1).length;
    clear(main);
    main.appendChild(header('Listas M3U', 'Cadastre ate 50 listas. Ate 5 podem ficar ativas ao mesmo tempo; as demais ficam de standby para failover automatico.', [
      el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Exportar TXT', onclick: () => exportListToTxt(lists, 'listas-m3u.txt') }),
      el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Importar TXT', onclick: () => bulkUpload(false) }),
    ]));

    const addBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Adicionar lista M3U', disabled: lists.length >= 50 });
    addBtn.addEventListener('click', () => openListModal(null));
    main.appendChild(el('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px' },
      el('div', { class: 'form-help', text: `${lists.length} de 50 listas cadastradas · ${activeCount} de 10 ativas.` }),
      addBtn,
    ));

    const rows = lists.map((l) => {
      const toggleBtn = el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: Number(l.enabled) ? 'Desativar' : 'Ativar' });
      toggleBtn.addEventListener('click', async () => {
        if (!Number(l.enabled) && activeCount >= 10) {
          toast('Limite de 10 listas ativas atingido.', 'error');
          return;
        }
        await toggleList(l);
      });
      const actions = el('div', { style: 'display:flex;gap:6px;flex-wrap:wrap' },
        el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Editar', onclick: () => openListModal(l) }),
        el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Sincronizar', onclick: () => triggerSync(l.id) }),
        toggleBtn,
        el('button', { class: 'btn btn-danger btn-sm', type: 'button', text: 'Excluir', onclick: () => deleteList(l) }),
      );
      return [
        nameCell(l.name, l.url_display, null),
        String(l.priority),
        String(l.contents_count),
        `${l.active_sources} fontes`,
        l.interval_hours ? `${l.interval_hours}h` : 'Manual',
        humanDate(l.last_sync_at),
        l.last_status ? statusBadge(l.last_status) : statusBadge('never'),
        Number(l.enabled) ? badge('Ativa', 'ok') : badge('Standby', 'warn'),
        actions,
      ];
    });
    main.appendChild(table(
      ['Lista', 'Prioridade', 'Conteudos', 'Fontes ativas', 'Intervalo', 'Ultima atualizacao', 'Status', 'Situacao', 'Acoes'],
      rows,
      'Nenhuma lista cadastrada. Clique em "Adicionar lista M3U".'
    ));

    if (lists.some((l) => l.last_status === 'queued' || l.last_status === 'running')) {
      state.timer = setInterval(route, 5000);
    }
  }

  function openListModal(list) {
    const isNew = !list;
    const activeLists = state.listsCache.filter((l) => Number(l.enabled) === 1).length;
    const editingActive = !!(list && Number(list.enabled) === 1);
    const canActivate = editingActive || activeLists < 10;
    const name = el('input', { class: 'input', value: list ? list.name : '', placeholder: 'Ex.: Lista principal' });
    const url = el('input', { class: 'input', value: list ? list.url : '', placeholder: 'https://servidor.com/lista.m3u' });
    const priority = el('input', { class: 'input', type: 'number', min: '1', max: '999', value: list ? list.priority : 100 });
    const interval = el('select', { class: 'select' });
    [[0, 'Somente manual'], [1, 'A cada 1 hora'], [6, 'A cada 6 horas'], [12, 'A cada 12 horas'], [24, 'Diariamente']].forEach(([v, l]) => interval.appendChild(el('option', { value: v, text: l, selected: list ? Number(list.interval_hours) === v : v === 12 })));
    const enabled = el('input', { type: 'checkbox', checked: list ? !!Number(list.enabled) : canActivate });
    if (!canActivate) enabled.disabled = true;

    const body = el('div', {},
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'Nome da lista' }), name),
        el('div', { class: 'field full' }, el('label', { text: 'URL da lista M3U / M3U8' }), url,
          el('div', { class: 'form-help', text: 'Somente URLs http(s) publicas. Enderecos internos (localhost, 10.x, 192.168.x) sao bloqueados por seguranca.' })),
        el('div', { class: 'field' }, el('label', { text: 'Prioridade' }), priority, el('div', { class: 'form-help', text: 'Menor numero = fonte preferida em caso de duplicidade.' })),
        el('div', { class: 'field' }, el('label', { text: 'Atualizacao automatica' }), interval),
        el('div', { class: 'field full' }, el('label', { class: 'checkbox-line' }, enabled, 'Lista ativa'),
          !canActivate ? el('div', { class: 'form-help', text: 'Limite de 10 listas ativas atingido. Esta lista sera cadastrada como standby; ative-a desativando outra lista.' }) : null),
      ),
    );
    if (!isNew) {
      body.appendChild(el('div', { class: 'notice-box', style: 'margin-top:14px' },
        `Conteudos importados: ${list.contents_count}. Ultima atualizacao: ${humanDate(list.last_sync_at)}. ${list.last_error ? `Ultimo erro: ${list.last_error}` : ''}`));
    }
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: isNew ? 'Adicionar e processar' : 'Salvar alteracoes' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/lists/save', {
          id: list ? list.id : 0,
          name: name.value.trim(),
          url: url.value.trim(),
          priority: priority.value,
          interval_hours: interval.value,
          enabled: enabled.checked,
        });
        toast(res.message || 'Lista salva.');
        dlg.close();
        route();
        if (res.sync) startPolling();
      } catch (err) {
        toast(err.message, 'error');
      } finally {
        loadingButton(saveBtn, false);
      }
    });
    const dlg = modal({
      title: isNew ? 'Adicionar lista M3U' : 'Editar lista M3U',
      text: isNew ? 'O processamento comeca imediatamente apos salvar.' : '',
      body,
      actions: [
        { label: 'Cancelar', variant: 'btn-ghost' },
        { label: isNew ? 'Adicionar e processar' : 'Salvar', variant: 'btn-primary' },
      ],
    });
    // Botao real de salvar (substitui o de acao padrao)
    const actionRow = dlg.box.querySelector('.modal-actions');
    actionRow.replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      saveBtn,
    );
  }

  async function triggerSync(id) {
    try {
      const res = await API.post('admin/lists/sync', { id });
      toast(res.message, res.dispatched ? 'success' : 'info');
      startPolling();
      setTimeout(route, 1500);
    } catch (err) {
      toast(err.message, 'error');
    }
  }

  function startPolling() {
    if (state.timer) clearInterval(state.timer);
    let count = 0;
    state.timer = setInterval(async () => {
      count += 1;
      if (count > 40) { clearInterval(state.timer); state.timer = null; return; }
      if (!['lists', 'dashboard', 'runs'].includes(state.section)) return;
      try {
        const status = await API.get('admin/runs', { page: 1 });
        const active = status.items.some((r) => r.status === 'queued' || r.status === 'running');
        route();
        if (!active && count > 1) {
          clearInterval(state.timer);
          state.timer = null;
          toast('Sincronizacao concluida.');
        }
      } catch (e) { /* ignore */ }
    }, 4000);
  }

  async function toggleList(list) {
    try {
      await API.post('admin/lists/toggle', { id: list.id });
      toast(list.enabled ? 'Lista desativada.' : 'Lista ativada.');
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  async function deleteList(list) {
    const ok = await confirmDialog('Excluir lista', `Excluir "${list.name}"? Os conteudos ja importados e as configuracoes manuais serao mantidos.`, 'Excluir lista');
    if (!ok) return;
    try {
      const res = await API.post('admin/lists/delete', { id: list.id });
      toast(res.message);
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  /* ---------- Servidores de conteudo (ate 5) ---------- */
  async function renderServers(main) {
    const servers = await API.get('admin/servers/list');
    state.serversCache = servers;
    const activeCount = servers.filter((s) => Number(s.enabled) === 1).length;
    clear(main);
    main.appendChild(header('Servidores', 'Cadastre ate 5 servidores (links com porta 80) para puxar filmes e series para a plataforma.', [
      el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Exportar TXT', onclick: () => exportListToTxt(servers, 'servidores.txt') }),
      el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Importar TXT', onclick: () => bulkUpload(true) }),
      el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Sincronizar todos', disabled: activeCount === 0, onclick: async () => {
        try {
          const res = await API.post('admin/servers/sync-all', {});
          toast(res.message, 'success');
          startPolling();
          setTimeout(route, 1500);
        } catch (err) { toast(err.message, 'error'); }
      } }),
    ]));

    const addBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Adicionar servidor', disabled: servers.length >= 5 });
    addBtn.addEventListener('click', () => openServerModal(null));
    main.appendChild(el('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px' },
      el('div', { class: 'form-help', text: `${servers.length} de 5 servidores cadastrados · ${activeCount} de 5 ativos.` }),
      addBtn,
    ));

    const rows = servers.map((s) => {
      const toggleBtn = el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: Number(s.enabled) ? 'Desativar' : 'Ativar' });
      toggleBtn.addEventListener('click', async () => {
        if (!Number(s.enabled) && activeCount >= 5) {
          toast('Limite de 5 servidores ativos atingido.', 'error');
          return;
        }
        await toggleServer(s);
      });
      const actions = el('div', { style: 'display:flex;gap:6px;flex-wrap:wrap' },
        el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Editar', onclick: () => openServerModal(s) }),
        el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Sincronizar', onclick: () => triggerServerSync(s.id) }),
        toggleBtn,
        el('button', { class: 'btn btn-danger btn-sm', type: 'button', text: 'Excluir', onclick: () => deleteServer(s) }),
      );
      return [
        nameCell(s.name, s.url_display, null),
        String(s.priority),
        String(s.contents_count),
        `${s.active_sources} fontes`,
        s.interval_hours ? `${s.interval_hours}h` : 'Manual',
        humanDate(s.last_sync_at),
        s.last_status ? statusBadge(s.last_status) : statusBadge('never'),
        Number(s.enabled) ? badge('Ativo', 'ok') : badge('Standby', 'warn'),
        actions,
      ];
    });
    main.appendChild(table(
      ['Servidor', 'Prioridade', 'Conteudos', 'Fontes ativas', 'Intervalo', 'Ultima atualizacao', 'Status', 'Situacao', 'Acoes'],
      rows,
      'Nenhum servidor cadastrado. Clique em "Adicionar servidor".'
    ));

    if (servers.some((s) => s.last_status === 'queued' || s.last_status === 'running')) {
      state.timer = setInterval(route, 5000);
    }
  }

  function openServerModal(server) {
    const isNew = !server;
    const activeServers = state.serversCache.filter((s) => Number(s.enabled) === 1).length;
    const editingActive = !!(server && Number(server.enabled) === 1);
    const canActivate = editingActive || activeServers < 5;
    const name = el('input', { class: 'input', value: server ? server.name : '', placeholder: 'Ex.: Servidor principal' });
    const url = el('input', { class: 'input', value: server ? server.url : '', placeholder: 'http://servidor.com:80/lista.m3u' });
    const priority = el('input', { class: 'input', type: 'number', min: '1', max: '999', value: server ? server.priority : 100 });
    const interval = el('select', { class: 'select' });
    [[0, 'Somente manual'], [1, 'A cada 1 hora'], [6, 'A cada 6 horas'], [12, 'A cada 12 horas'], [24, 'Diariamente']].forEach(([v, l]) => interval.appendChild(el('option', { value: v, text: l, selected: server ? Number(server.interval_hours) === v : v === 12 })));
    const enabled = el('input', { type: 'checkbox', checked: server ? !!Number(server.enabled) : canActivate });
    if (!canActivate) enabled.disabled = true;

    const body = el('div', {},
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'Nome do servidor' }), name),
        el('div', { class: 'field full' }, el('label', { text: 'URL do servidor (porta 80)' }), url,
          el('div', { class: 'form-help', text: 'Informe um link http com porta 80 (ex.: http://servidor.com:80/lista.m3u). Enderecos internos (localhost, 10.x, 192.168.x) sao bloqueados por seguranca.' })),
        el('div', { class: 'field' }, el('label', { text: 'Prioridade' }), priority, el('div', { class: 'form-help', text: 'Menor numero = fonte preferida em caso de duplicidade.' })),
        el('div', { class: 'field' }, el('label', { text: 'Atualizacao automatica' }), interval),
        el('div', { class: 'field full' }, el('label', { class: 'checkbox-line' }, enabled, 'Servidor ativo'),
          !canActivate ? el('div', { class: 'form-help', text: 'Limite de 5 servidores ativos atingido. Sera cadastrado como standby; ative-o desativando outro servidor.' }) : null),
      ),
    );
    if (!isNew) {
      body.appendChild(el('div', { class: 'notice-box', style: 'margin-top:14px' },
        `Conteudos importados: ${server.contents_count}. Ultima atualizacao: ${humanDate(server.last_sync_at)}. ${server.last_error ? `Ultimo erro: ${server.last_error}` : ''}`));
    }
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: isNew ? 'Adicionar e processar' : 'Salvar alteracoes' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/servers/save', {
          id: server ? server.id : 0,
          name: name.value.trim(),
          url: url.value.trim(),
          priority: priority.value,
          interval_hours: interval.value,
          enabled: enabled.checked,
        });
        toast(res.message || 'Servidor salvo.');
        dlg.close();
        route();
        if (res.sync) startPolling();
      } catch (err) {
        toast(err.message, 'error');
      } finally {
        loadingButton(saveBtn, false);
      }
    });
    const dlg = modal({
      title: isNew ? 'Adicionar servidor' : 'Editar servidor',
      text: isNew ? 'O processamento comeca imediatamente apos salvar.' : '',
      body,
      actions: [
        { label: 'Cancelar', variant: 'btn-ghost' },
        { label: isNew ? 'Adicionar e processar' : 'Salvar', variant: 'btn-primary' },
      ],
    });
    const actionRow = dlg.box.querySelector('.modal-actions');
    actionRow.replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      saveBtn,
    );
  }

  async function triggerServerSync(id) {
    try {
      const res = await API.post('admin/servers/sync', { id });
      toast(res.message, res.dispatched ? 'success' : 'info');
      startPolling();
      setTimeout(route, 1500);
    } catch (err) {
      toast(err.message, 'error');
    }
  }

  async function toggleServer(server) {
    try {
      await API.post('admin/servers/toggle', { id: server.id });
      toast(server.enabled ? 'Servidor desativado.' : 'Servidor ativado.');
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  async function deleteServer(server) {
    const ok = await confirmDialog('Excluir servidor', `Excluir "${server.name}"? Os conteudos ja importados e as configuracoes manuais serao mantidos.`, 'Excluir servidor');
    if (!ok) return;
    try {
      const res = await API.post('admin/servers/delete', { id: server.id });
      toast(res.message);
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  function exportListToTxt(items, filename) {
    const lines = items.map((it) => `${it.name} | ${it.url}`).join('\n');
    const blob = new Blob([lines + (lines ? '\n' : '')], { type: 'text/plain;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(a.href);
    toast('Arquivo TXT gerado.');
  }

  function bulkUpload(isServer) {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = '.txt,text/plain';
    input.addEventListener('change', async () => {
      const file = input.files && input.files[0];
      if (!file) return;
      try {
        const text = await file.text();
        const endpoint = isServer ? 'admin/servers/bulk' : 'admin/lists/bulk';
        const res = await API.post(endpoint, { text });
        toast(res.message || 'Importacao concluida.', 'success');
        if (res.errors && res.errors.length) {
          console.warn(res.errors);
        }
        route();
      } catch (err) {
        toast(err.message, 'error');
      }
    });
    input.click();
  }

  /* ---------- Conteudos ---------- */
  async function renderContents(type, main, query) {
    const q = query.get('q') || '';
    const status = query.get('status') || '';
    const category = query.get('category') || '';
    const page = parseInt(query.get('page') || '1', 10) || 1;

    const res = await API.get('admin/contents', { type, q, status, category, page, per_page: 25 });
    const label = type === 'movie' ? 'Filmes' : type === 'series' ? 'Series' : 'Canais ao vivo';
    clear(main);

    const search = el('input', { class: 'input', type: 'search', placeholder: 'Buscar por nome...', value: q });
    const statusSel = el('select', { class: 'select' },
      el('option', { value: '', text: 'Todos os status' }),
      el('option', { value: 'active', text: 'Ativos', selected: status === 'active' }),
      el('option', { value: 'hidden', text: 'Ocultos', selected: status === 'hidden' }),
    );
    const catSel = el('select', { class: 'select' }, el('option', { value: '', text: 'Todas as categorias' }),
      ...res.categories.map((cat) => el('option', { value: cat.id, text: `${cat.name} (${cat.total})`, selected: String(category) === String(cat.id) })));
    const applyFilters = () => {
      const params = new URLSearchParams();
      if (search.value.trim()) params.set('q', search.value.trim());
      if (statusSel.value) params.set('status', statusSel.value);
      if (catSel.value) params.set('category', catSel.value);
      location.hash = `#/${type === 'movie' ? 'movies' : type === 'series' ? 'series' : 'live'}?${params.toString()}`;
    };
    search.addEventListener('keydown', (e) => { if (e.key === 'Enter') applyFilters(); });
    statusSel.addEventListener('change', applyFilters);
    catSel.addEventListener('change', applyFilters);

    main.appendChild(header(label, 'Gerencie os conteudos importados das listas.', [
      btn('Novo conteudo', 'btn-primary', () => openContentModal(null, type)),
    ]));
    main.appendChild(el('div', { class: 'admin-card flat' },
      el('div', { class: 'head' },
        el('div', { class: 'toolbar' }, search, statusSel, catSel, btn('Filtrar', 'btn-ghost', applyFilters)),
        el('span', { class: 'mono', text: `${res.pagination.total} item(ns)` }),
      ),
      table(
        ['Titulo', 'Categoria', 'Ano', 'Fontes', 'Status', 'Atualizado', 'Acoes'],
        res.items.map((item) => [
          nameCell(item.name, item.tvg_id || item.group_title || `ID ${item.id}`, item.poster),
          item.category_name || '—',
          item.year || '—',
          String(item.source_count),
          statusBadge(item.status),
          humanDate(item.updated_at),
          el('div', { class: 'row-actions' },
            btn('Editar', 'btn-ghost', () => openContentModal(item.id, type)),
            type === 'series' ? btn('Episodios', 'btn-outline', () => { location.hash = `#/episodes/${item.id}`; }) : null,
            btn(item.status === 'active' ? 'Ocultar' : 'Exibir', 'btn-outline', () => toggleContent(item)),
            btn('Excluir', 'btn-danger', () => deleteContent(item)),
          ),
        ]),
        'Nenhum conteudo deste tipo. Importe uma lista M3U ou crie um item manualmente.',
      ),
      pager(res.pagination, (p) => {
        const params = new URLSearchParams(location.hash.split('?')[1] || '');
        params.set('page', String(p));
        location.hash = `#/${type === 'movie' ? 'movies' : type === 'series' ? 'series' : 'live'}?${params.toString()}`;
      }),
    ));
  }

  async function openContentModal(id, type) {
    let content = null;
    let sources = [];
    let categories = [];
    try {
      if (id) {
        const res = await API.get('admin/content/get', { id });
        content = res.content;
        sources = res.sources;
        categories = await API.get('admin/categories/list', { type: content.type });
      } else {
        categories = await API.get('admin/categories/list', { type });
      }
    } catch (err) {
      toast(err.message, 'error');
      return;
    }

    const name = el('input', { class: 'input', value: content ? content.name : '', placeholder: 'Nome do conteudo' });
    const year = el('input', { class: 'input', type: 'number', min: '1880', max: '2100', value: content && content.year ? content.year : '' });
    const releaseDate = el('input', { class: 'input', type: 'date', value: content && content.release_date ? content.release_date : '' });
    const genre = el('input', { class: 'input', value: content && content.genre ? content.genre : '', placeholder: 'Ex.: Acao' });
    const age = el('input', { class: 'input', value: content && content.age_rating ? content.age_rating : '', placeholder: 'Ex.: 12, 14, L' });
    const catSel = el('select', { class: 'select' }, el('option', { value: '', text: 'Sem categoria' }),
      ...categories.map((cat) => el('option', { value: cat.id, text: cat.name, selected: content && String(content.category_id) === String(cat.id) })));
    const poster = el('input', { class: 'input', value: content && content.poster ? content.poster : '', placeholder: 'https://.../capa.jpg' });
    const backdrop = el('input', { class: 'input', value: content && content.backdrop ? content.backdrop : '', placeholder: 'https://.../fundo.jpg' });
    const description = el('textarea', { class: 'textarea', rows: '4', placeholder: 'Sinopse do conteudo' });
    if (content && content.description) description.value = content.description;
    const stream = el('input', { class: 'input', value: content && content.stream_url ? content.stream_url : '', placeholder: 'https://.../video.m3u8' });
    const status = el('select', { class: 'select' },
      el('option', { value: 'active', text: 'Ativo (visivel)', selected: !content || content.status === 'active' }),
      el('option', { value: 'hidden', text: 'Oculto', selected: content && content.status === 'hidden' }),
    );
    const featured = el('input', { type: 'checkbox', checked: content ? !!Number(content.featured) : false });

    const body = el('div', {},
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'Nome' }), name),
        el('div', { class: 'field' }, el('label', { text: 'Ano' }), year),
        el('div', { class: 'field' }, el('label', { text: 'Data de lancamento' }), releaseDate),
        el('div', { class: 'field' }, el('label', { text: 'Genero' }), genre),
        el('div', { class: 'field' }, el('label', { text: 'Classificacao' }), age),
        el('div', { class: 'field' }, el('label', { text: 'Categoria' }), catSel),
        el('div', { class: 'field full' }, el('label', { text: 'Capa (retrato)' }), poster),
        el('div', { class: 'field full' }, el('label', { text: 'Imagem de fundo' }), backdrop),
        el('div', { class: 'field full' }, el('label', { text: 'Sinopse' }), description),
        el('div', { class: 'field full' }, el('label', { text: 'URL de reproducao' }), stream),
        el('div', { class: 'field' }, el('label', { text: 'Status' }), status),
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, featured, 'Destacar no banner')),
      ),
      el('p', { class: 'form-help', style: 'margin-top:10px', text: 'Ao salvar, os campos ficam travados para edicao manual e a sincronizacao automatica nao os sobrescreve.' }),
    );

    if (sources.length) {
      const srcBox = el('div', { style: 'margin-top:16px' },
        el('div', { class: 'section-label', text: 'Fontes desta lista duplicadas' }),
        ...sources.map((s) => el('div', { class: 'dup-source' },
          el('span', { class: s.is_active ? 'badge ok' : 'badge mute', text: s.is_active ? 'Ativa' : 'Inativa' }),
          el('div', { class: 'grow' }, el('strong', { text: s.list_name }), el('div', { class: 'mono', text: s.stream_url })),
          el('span', { class: 'mono', text: `prioridade ${s.priority}` }),
          s.is_active ? null : btn('Usar esta fonte', 'btn-outline', async () => {
            try {
              const res = await API.post('admin/sources/activate', { source_id: s.id });
              toast(res.message);
              dlg.close();
              route();
            } catch (err) { toast(err.message, 'error'); }
          }),
        )),
      );
      body.appendChild(srcBox);
    }

    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar conteudo' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const payload = {
          id: content ? content.id : 0,
          type: content ? content.type : type,
          name: name.value.trim(),
          year: year.value,
          release_date: releaseDate.value,
          genre: genre.value.trim(),
          age_rating: age.value.trim(),
          category_id: catSel.value,
          poster: poster.value.trim(),
          backdrop: backdrop.value.trim(),
          description: description.value.trim(),
          stream_url: stream.value.trim(),
          status: status.value,
          featured: featured.checked,
        };
        const res = await API.post('admin/content/save', payload);
        toast(res.message);
        dlg.close();
        route();
      } catch (err) {
        toast(err.message, 'error');
      } finally {
        loadingButton(saveBtn, false);
      }
    });
    const dlg = modal({
      title: content ? `Editar: ${content.name}` : 'Novo conteudo',
      body,
      wide: true,
      actions: [{ label: 'Cancelar', variant: 'btn-ghost' }],
    });
    dlg.box.querySelector('.modal-actions').replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      saveBtn,
    );
  }

  async function toggleContent(item) {
    try {
      const res = await API.post('admin/content/toggle', { id: item.id });
      toast(res.status === 'active' ? 'Conteudo exibido.' : 'Conteudo ocultado.');
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  async function deleteContent(item) {
    const ok = await confirmDialog('Excluir conteudo', `Excluir "${item.name}"? Series removem tambem os episodios. Favoritos e historico deste item tambem serao removidos.`, 'Excluir');
    if (!ok) return;
    try {
      const res = await API.post('admin/content/delete', { id: item.id });
      toast(res.message);
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  /* ---------- Episodios ---------- */
  async function renderEpisodes(seriesId) {
    const main = document.getElementById('admin-main');
    const data = await API.get('admin/episodes', { series_id: seriesId });
    clear(main);
    main.appendChild(header(`Episodios: ${data.series.name}`, `${data.episodes.length} episodio(s) · ${data.series.season_count} temporada(s)`, [
      btn('Voltar', 'btn-ghost', () => { location.hash = '#/series'; }),
      btn('Novo episodio', 'btn-primary', () => openEpisodeModal(null, data.series.id)),
    ]));
    main.appendChild(el('div', { class: 'admin-card flat' },
      table(['Temporada', 'Episodio', 'Nome', 'Status', 'URL', 'Acoes'], data.episodes.map((ep) => [
        `T${ep.season}`,
        String(ep.episode),
        ep.name,
        statusBadge(ep.status),
        el('span', { class: 'mono', text: (ep.stream_url || '').slice(0, 46) + ((ep.stream_url || '').length > 46 ? '…' : '') }),
        el('div', { class: 'row-actions' },
          btn('Editar', 'btn-ghost', () => openEpisodeModal(ep, seriesId)),
          btn('Excluir', 'btn-danger', () => deleteEpisode(ep, seriesId)),
        ),
      ]), 'Nenhum episodio cadastrado para esta serie.'),
    ));
  }

  function openEpisodeModal(ep, seriesId) {
    const season = el('input', { class: 'input', type: 'number', min: '0', value: ep ? ep.season : 1 });
    const number = el('input', { class: 'input', type: 'number', min: '0', value: ep ? ep.episode : 1 });
    const name = el('input', { class: 'input', value: ep ? ep.name : '', placeholder: 'Nome do episodio' });
    const still = el('input', { class: 'input', value: ep && ep.still ? ep.still : '', placeholder: 'https://.../imagem.jpg' });
    const stream = el('input', { class: 'input', value: ep && ep.stream_url ? ep.stream_url : '', placeholder: 'https://.../episodio.m3u8' });
    const description = el('textarea', { class: 'textarea', rows: '3', placeholder: 'Descricao' });
    if (ep && ep.description) description.value = ep.description;
    const status = el('select', { class: 'select' },
      el('option', { value: 'active', text: 'Ativo', selected: !ep || ep.status === 'active' }),
      el('option', { value: 'hidden', text: 'Oculto', selected: ep && ep.status === 'hidden' }),
    );
    const body = el('div', { class: 'form-grid' },
      el('div', { class: 'field' }, el('label', { text: 'Temporada' }), season),
      el('div', { class: 'field' }, el('label', { text: 'Numero do episodio' }), number),
      el('div', { class: 'field full' }, el('label', { text: 'Nome' }), name),
      el('div', { class: 'field full' }, el('label', { text: 'URL de reproducao' }), stream),
      el('div', { class: 'field full' }, el('label', { text: 'Imagem' }), still),
      el('div', { class: 'field full' }, el('label', { text: 'Descricao' }), description),
      el('div', { class: 'field' }, el('label', { text: 'Status' }), status),
    );
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/episode/save', {
          id: ep ? ep.id : 0,
          series_id: seriesId,
          season: season.value,
          episode: number.value,
          name: name.value.trim(),
          still: still.value.trim(),
          stream_url: stream.value.trim(),
          description: description.value.trim(),
          status: status.value,
        });
        toast(res.message);
        dlg.close();
        route();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    const dlg = modal({ title: ep ? 'Editar episodio' : 'Novo episodio', body, wide: true, actions: [{ label: 'Cancelar', variant: 'btn-ghost' }] });
    dlg.box.querySelector('.modal-actions').replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      saveBtn,
    );
  }

  async function deleteEpisode(ep, seriesId) {
    const ok = await confirmDialog('Excluir episodio', `Excluir T${ep.season}E${ep.episode}?`, 'Excluir');
    if (!ok) return;
    try {
      await API.post('admin/episode/delete', { id: ep.id });
      toast('Episodio excluido.');
      renderEpisodes(seriesId);
    } catch (err) { toast(err.message, 'error'); }
  }

  /* ---------- Categorias ---------- */
  async function renderCategories(main) {
    const params = new URLSearchParams((location.hash.split('?')[1]) || '');
    const type = params.get('type') || 'movie';
    const rows = await API.get('admin/categories/list', { type });
    clear(main);
    main.appendChild(header('Categorias', 'Organize o catalogo por categorias. Categorias sao criadas automaticamente na importacao.', [
      btn('Nova categoria', 'btn-primary', () => openCategoryModal(null, type)),
    ]));
    const tabs = el('div', { class: 'toolbar', style: 'margin-bottom:14px' });
    [['movie', 'Filmes'], ['series', 'Series'], ['live', 'Canais ao vivo']].forEach(([v, l]) => {
      const b = el('button', { class: `btn ${type === v ? 'btn-light' : 'btn-ghost'} btn-sm`, type: 'button', text: l });
      b.addEventListener('click', () => { location.hash = `#/categories?type=${v}`; });
      tabs.appendChild(b);
    });
    main.appendChild(tabs);
    main.appendChild(el('div', { class: 'admin-card flat' },
      table(['Nome', 'Slug', 'Conteudos', 'Tipo', 'Ordem', 'Acoes'], rows.map((cat) => [
        cat.name,
        el('span', { class: 'mono', text: cat.slug }),
        String(cat.total),
        cat.type,
        String(cat.sort),
        el('div', { class: 'row-actions' },
          btn('Editar', 'btn-ghost', () => openCategoryModal(cat, type)),
          btn('Excluir', 'btn-danger', () => deleteCategory(cat)),
        ),
      ]), 'Nenhuma categoria deste tipo.'),
    ));
  }

  function openCategoryModal(cat, type) {
    const name = el('input', { class: 'input', value: cat ? cat.name : '', placeholder: 'Nome da categoria' });
    const sort = el('input', { class: 'input', type: 'number', value: cat ? cat.sort : 50 });
    const typeSel = el('select', { class: 'select' },
      el('option', { value: 'movie', text: 'Filmes', selected: !cat && type === 'movie' }),
      el('option', { value: 'series', text: 'Series', selected: (!cat && type === 'series') || (cat && cat.type === 'series') }),
      el('option', { value: 'live', text: 'Canais ao vivo', selected: (!cat && type === 'live') || (cat && cat.type === 'live') }),
    );
    const body = el('div', { class: 'form-grid' },
      el('div', { class: 'field full' }, el('label', { text: 'Nome' }), name),
      el('div', { class: 'field' }, el('label', { text: 'Tipo' }), typeSel),
      el('div', { class: 'field' }, el('label', { text: 'Ordem de exibicao' }), sort),
    );
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/category/save', { id: cat ? cat.id : 0, name: name.value.trim(), sort: sort.value, type: typeSel.value });
        toast(res.message);
        dlg.close();
        route();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    const dlg = modal({ title: cat ? 'Editar categoria' : 'Nova categoria', body, actions: [{ label: 'Cancelar', variant: 'btn-ghost' }] });
    dlg.box.querySelector('.modal-actions').replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      saveBtn,
    );
  }

  async function deleteCategory(cat) {
    const ok = await confirmDialog('Excluir categoria', `Excluir "${cat.name}"? Os ${cat.total} conteudos ficarao sem categoria.`, 'Excluir');
    if (!ok) return;
    try {
      const res = await API.post('admin/category/delete', { id: cat.id });
      toast(res.message);
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  /* ---------- Usuarios ---------- */
  async function renderUsers(main) {
    const q = new URLSearchParams((location.hash.split('?')[1]) || '').get('q') || '';
    const users = await API.get('admin/users/list', { q });
    clear(main);
    const search = el('input', { class: 'input', type: 'search', placeholder: 'Buscar usuario...', value: q });
    search.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') location.hash = `#/users?q=${encodeURIComponent(search.value.trim())}`;
    });
    main.appendChild(header('Usuarios', 'Contas, permissoes e bloqueios.', [
      btn('Novo usuario', 'btn-primary', () => openUserModal(null)),
    ]));
    main.appendChild(el('div', { class: 'admin-card flat' },
      el('div', { class: 'head' }, el('div', { class: 'toolbar' }, search, btn('Buscar', 'btn-ghost', () => { location.hash = `#/users?q=${encodeURIComponent(search.value.trim())}`; })), el('span', { class: 'mono', text: `${users.length} conta(s)` })),
      table(['Usuario', 'E-mail', 'Nivel', 'Status', 'Perfis', 'Ultimo acesso', 'Acoes'], users.map((u) => [
        nameCell(u.name, `ID ${u.id}`, null),
        u.email,
        u.role,
        statusBadge(u.status),
        String(u.profiles_count),
        humanDate(u.last_login_at),
        el('div', { class: 'row-actions' },
          btn('Editar', 'btn-ghost', () => openUserModal(u)),
          btn(u.status === 'active' ? 'Bloquear' : 'Desbloquear', 'btn-outline', () => toggleUser(u)),
          btn('Redefinir senha', 'btn-outline', () => openResetPasswordModal(u)),
          btn('Excluir', 'btn-danger', () => deleteUser(u)),
        ),
      ]), 'Nenhum usuario encontrado.'),
    ));
    main.appendChild(el('div', { class: 'notice-box' },
      el('strong', { text: 'Niveis de acesso: ' }),
      'superadministrador (acesso total, usuarios e configuracoes), administrador (conteudo, listas e sincronizacoes) e usuario (apenas a plataforma de streaming).'));
  }

  function openUserModal(user) {
    const isNew = !user;
    const name = el('input', { class: 'input', value: user ? user.name : '', placeholder: 'Nome completo' });
    const email = el('input', { class: 'input', type: 'email', value: user ? user.email : '', placeholder: 'email@exemplo.com' });
    const role = el('select', { class: 'select' },
      el('option', { value: 'user', text: 'Usuario', selected: user && user.role === 'user' }),
      el('option', { value: 'admin', text: 'Administrador', selected: user && user.role === 'admin' }),
      el('option', { value: 'superadmin', text: 'Superadministrador', selected: user && user.role === 'superadmin' }),
    );
    const password = el('input', { class: 'input', type: 'password', placeholder: 'Senha inicial (min. 8)', autocomplete: 'new-password' });
    const body = el('div', { class: 'form-grid' },
      el('div', { class: 'field full' }, el('label', { text: 'Nome' }), name),
      el('div', { class: 'field full' }, el('label', { text: 'E-mail' }), email),
      el('div', { class: 'field' }, el('label', { text: 'Nivel de acesso' }), role),
      !isNew ? null : el('div', { class: 'field' }, el('label', { text: 'Senha inicial' }), password),
    );
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: isNew ? 'Criar usuario' : 'Salvar' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/users/save', {
          id: user ? user.id : 0,
          name: name.value.trim(),
          email: email.value.trim(),
          role: role.value,
          password: password.value,
        });
        toast(res.message);
        dlg.close();
        route();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    const dlg = modal({ title: isNew ? 'Novo usuario' : `Editar: ${user.name}`, body, actions: [{ label: 'Cancelar', variant: 'btn-ghost' }] });
    dlg.box.querySelector('.modal-actions').replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      saveBtn,
    );
  }

  async function toggleUser(user) {
    try {
      const res = await API.post('admin/users/toggle', { id: user.id });
      toast(res.status === 'blocked' ? 'Conta bloqueada.' : 'Conta desbloqueada.');
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  function openResetPasswordModal(user) {
    const password = el('input', { class: 'input', type: 'password', placeholder: 'Nova senha (min. 8)', autocomplete: 'new-password' });
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Redefinir senha' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/users/reset-password', { id: user.id, password: password.value });
        toast(res.message);
        dlg.close();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    const dlg = modal({
      title: `Redefinir senha de ${user.name}`,
      text: 'Informe a nova senha ao usuario por um canal seguro.',
      body: el('div', { class: 'field' }, el('label', { text: 'Nova senha' }), password),
      actions: [{ label: 'Cancelar', variant: 'btn-ghost' }],
    });
    dlg.box.querySelector('.modal-actions').replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      saveBtn,
    );
  }

  async function deleteUser(user) {
    const ok = await confirmDialog('Excluir usuario', `Excluir "${user.name}"? Perfis, favoritos e historico serao removidos.`, 'Excluir');
    if (!ok) return;
    try {
      const res = await API.post('admin/users/delete', { id: user.id });
      toast(res.message);
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  /* ---------- Sincronizacoes ---------- */
  async function renderRuns(main) {
    const page = parseInt(new URLSearchParams((location.hash.split('?')[1]) || '').get('page') || '1', 10) || 1;
    const res = await API.get('admin/runs', { page });
    clear(main);
    main.appendChild(header('Sincronizacoes', 'Historico de processamento das listas.', [btn('Atualizar', 'btn-ghost', route)]));
    main.appendChild(el('div', { class: 'admin-card flat' },
      table(['ID', 'Lista', 'Modo', 'Inicio', 'Conclusao', 'Itens', 'Novos', 'Atualizados', 'Erros', 'Status', 'Detalhes'], res.items.map((r) => [
        String(r.id),
        r.list_name || '—',
        r.mode,
        humanDate(r.started_at),
        humanDate(r.finished_at),
        String(r.found),
        String(r.added),
        String(r.updated),
        String(r.errors),
        statusBadge(r.status),
        el('span', { class: 'mono', style: 'max-width:280px;display:inline-block', text: r.message || '—' }),
      ]), 'Nenhuma sincronizacao registrada.'),
      pager(res.pagination, (p) => { location.hash = `#/runs?page=${p}`; }),
    ));
    if (res.items.some((r) => r.status === 'running' || r.status === 'queued')) {
      state.timer = setInterval(route, 5000);
    }
  }

  async function renderErrors(main) {
    const errors = await API.get('admin/errors');
    clear(main);
    main.appendChild(header('Logs de erro', 'Falhas de processamento e eventos de seguranca.', [btn('Atualizar', 'btn-ghost', route)]));
    main.appendChild(el('div', { class: 'admin-card flat' },
      table(['Data', 'Nivel', 'Lista', 'Mensagem', 'Contexto'], errors.map((e) => [
        humanDate(e.created_at),
        badge(e.level, e.level === 'error' ? 'err' : e.level === 'warning' ? 'warn' : 'mute'),
        e.list_name || '—',
        el('span', { style: 'max-width:420px;display:inline-block', text: e.message }),
        el('span', { class: 'mono', text: (e.context || '').slice(0, 120) }),
      ]), 'Nenhum erro registrado.'),
    ));
  }

  async function renderReportedErrors(main) {
    const items = await API.get('admin/reports/list');
    clear(main);
    main.appendChild(header('Erros reportados', `${items.length} relato(s) enviados pelos usuarios.`, [btn('Atualizar', 'btn-ghost', route)]));
    if (!items.length) {
      main.appendChild(el('div', { class: 'admin-card' },
        el('p', { style: 'color:#b3b3b3;margin:0', text: 'Nenhum erro reportado ate o momento.' })));
      return;
    }
    const list = el('div', { class: 'report-list' });
    items.forEach((r) => {
      list.appendChild(el('article', { class: 'report-item' },
        el('div', { class: 'report-head' },
          el('div', { class: 'report-title' },
            badge('Erro', 'err'),
            el('strong', { text: r.title })),
          el('button', {
            class: 'btn btn-danger btn-sm icon-only',
            type: 'button',
            'aria-label': `Excluir relatorio: ${r.title}`,
            title: 'Excluir relatorio',
            html: ICONS.trash,
            onclick: () => deleteReportedError(r),
          })),
        el('p', { class: 'report-desc', text: r.description }),
        el('div', { class: 'report-meta' },
          el('span', {}, el('strong', { text: r.user_name || 'Usuario removido' }), r.user_email ? ` · ${r.user_email}` : ''),
          el('span', { text: `ID ${r.user_id || '—'}` }),
          el('span', { text: humanDate(r.created_at) })),
      ));
    });
    main.appendChild(el('div', { class: 'admin-card flat' }, list));
  }

  async function deleteReportedError(report) {
    const ok = await confirmDialog('Excluir relatorio', `Excluir permanentemente "${report.title}"?`, 'Excluir');
    if (!ok) return;
    try {
      const res = await API.post('admin/reports/delete', { id: report.id });
      toast(res.message || 'Relatorio excluido.');
      route();
    } catch (err) {
      toast(err.message, 'error');
    }
  }

  async function renderDuplicates(main) {
    const groups = await API.get('admin/duplicates');
    clear(main);
    main.appendChild(header('Duplicidades', 'Conteudos presentes em mais de uma lista. Escolha qual fonte sera usada.', [btn('Atualizar', 'btn-ghost', route)]));
    if (!groups.length) {
      main.appendChild(el('div', { class: 'admin-card' }, el('p', { style: 'color:#b3b3b3;margin:0', text: 'Nenhuma duplicidade detectada entre as listas.' })));
      return;
    }
    const wrap = el('div', {});
    groups.forEach((g) => {
      const item = el('div', { class: 'dup-item' },
        el('div', { class: 'dup-head' },
          el('strong', { text: g.name }),
          el('span', { class: 'badge mute', text: `${g.lists_count} listas` })),
        el('div', { class: 'mono', style: 'margin-bottom:8px', text: `${g.type} · ID ${g.id}` }),
        ...g.sources.map((s) => el('div', { class: 'dup-source' },
          el('span', { class: s.is_active ? 'badge ok' : 'badge mute', text: s.is_active ? 'Em uso' : 'Alternativa' }),
          el('div', { class: 'grow' }, el('strong', { text: s.list_name }), el('div', { class: 'mono', text: s.stream_url })),
          el('span', { class: 'mono', text: `prioridade ${s.priority}` }),
          s.is_active ? null : btn('Usar esta fonte', 'btn-outline', async () => {
            try {
              const res = await API.post('admin/sources/activate', { source_id: s.id });
              toast(res.message);
              route();
            } catch (err) { toast(err.message, 'error'); }
          }),
        )),
      );
      wrap.appendChild(item);
    });
    main.appendChild(wrap);
  }

  /* ---------- E-mail (SMTP e boas-vindas) ---------- */
  async function renderEmailConfig(main) {
    const d = await API.get('admin/email/config');
    clear(main);

    const enabled = el('input', { type: 'checkbox', checked: d.smtp_enabled === '1' });
    const host = el('input', { class: 'input', value: d.smtp_host || '', placeholder: 'smtp.seuprovedor.com' });
    const port = el('input', { class: 'input', type: 'number', min: '1', max: '65535', value: d.smtp_port || '587' });
    const secure = el('select', { class: 'select' }, ...[['tls', 'STARTTLS (porta 587)'], ['ssl', 'SSL direto (porta 465)'], ['none', 'Sem criptografia']].map(([v, l]) => el('option', { value: v, text: l, selected: (d.smtp_secure || 'tls') === v })));
    const user = el('input', { class: 'input', value: d.smtp_user || '', placeholder: 'usuario@seuprovedor.com', autocomplete: 'off' });
    const pass = el('input', { class: 'input', type: 'password', value: '', placeholder: d.has_password ? '•••••••• (senha salva)' : 'Senha do SMTP', autocomplete: 'new-password' });
    const fromEmail = el('input', { class: 'input', value: d.smtp_from_email || '', placeholder: 'contato@seudominio.com' });
    const fromName = el('input', { class: 'input', value: d.smtp_from_name || 'RECFLIX', placeholder: 'RECFLIX' });
    const siteUrl = el('input', { class: 'input', value: d.site_url || '', placeholder: d.login_url });

    const subject = el('input', { class: 'input', value: d.subject || '', placeholder: 'Bem-vindo ao RECFLIX' });
    const body = el('textarea', { class: 'input', rows: '16', spellcheck: 'false', style: 'font-family:ui-monospace,Consolas,monospace;font-size:12.5px;line-height:1.6;min-height:320px' });
    body.value = d.body || d.default_body || '';
    const preview = el('iframe', { style: 'width:100%;height:520px;border:1px solid #2a2a2a;border-radius:10px;background:#fff', sandbox: 'allow-popups allow-popups-to-escape-sandbox', title: 'Previa do e-mail' });

    const testTo = el('input', { class: 'input', value: d.smtp_from_email || '', placeholder: 'seu@email.com' });

    const loadPreview = async () => {
      try {
        const res = await API.post('admin/email/preview', { body: body.value });
        preview.srcdoc = res.html;
      } catch (err) { toast(err.message, 'error'); }
    };

    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar configuracao' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/email/config', {
          smtp_enabled: enabled.checked,
          smtp_host: host.value.trim(),
          smtp_port: port.value,
          smtp_secure: secure.value,
          smtp_user: user.value.trim(),
          smtp_pass: pass.value,
          smtp_from_email: fromEmail.value.trim(),
          smtp_from_name: fromName.value.trim(),
          site_url: siteUrl.value.trim(),
          subject: subject.value.trim(),
          body: body.value,
        });
        pass.value = '';
        toast(res.message);
        await loadPreview();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });

    const testBtn = el('button', { class: 'btn btn-ghost', type: 'button', text: 'Enviar teste' });
    testBtn.addEventListener('click', async () => {
      loadingButton(testBtn, true, 'Enviando...');
      try {
        const res = await API.post('admin/email/test', { to: testTo.value.trim() });
        toast(res.message);
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(testBtn, false); }
    });

    const resetBtn = btn('Restaurar padrao', 'btn-ghost', async () => {
      body.value = d.default_body || '';
      subject.value = 'Bem-vindo ao RECFLIX';
      await loadPreview();
      toast('Modelo padrao carregado. Clique em salvar.', 'info');
    });

    main.appendChild(header('E-mail', 'Servidor de envio e e-mail de boas-vindas do cadastro.', [resetBtn, saveBtn]));

    main.appendChild(el('div', { class: 'admin-card' },
      el('h2', { text: 'Servidor SMTP' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, enabled, 'Ativar envio de e-mail')),
        el('div', { class: 'field' }, el('label', { text: 'Servidor (host)' }), host),
        el('div', { class: 'field' }, el('label', { text: 'Porta' }), port),
        el('div', { class: 'field' }, el('label', { text: 'Seguranca' }), secure),
        el('div', { class: 'field' }, el('label', { text: 'Usuario' }), user),
        el('div', { class: 'field' }, el('label', { text: 'Senha' }), pass),
        el('div', { class: 'field' }, el('label', { text: 'E-mail do remetente' }), fromEmail),
        el('div', { class: 'field' }, el('label', { text: 'Nome do remetente' }), fromName),
      ),
      el('div', { class: 'form-help', style: 'margin-top:8px' }, 'A senha fica guardada no banco e nunca volta para a tela. Deixe o campo vazio para manter a senha atual.'),
      el('div', { class: 'divider' }),
      el('h2', { text: 'Endereco do site' }),
      el('div', { class: 'form-grid' }, el('div', { class: 'field' }, el('label', { text: 'URL publica (usada no link e na logo do e-mail)' }), siteUrl)),
      el('div', { class: 'form-help', style: 'margin-top:8px' }, 'Em branco, o sistema usa o endereco desta pagina. Link de login: ', el('code', { text: d.login_url })),
      el('div', { class: 'divider' }),
      el('h2', { text: 'Teste de envio' }),
      el('div', { class: 'form-grid' }, el('div', { class: 'field' }, el('label', { text: 'Enviar para' }), testTo)),
      el('div', { style: 'margin-top:12px' }, testBtn),
    ));

    main.appendChild(el('div', { class: 'admin-card' },
      el('h2', { text: 'E-mail de boas-vindas' }),
      el('p', { class: 'form-help', text: 'Enviado automaticamente quando alguem cria uma conta com senha. A faixa preta com a logo no topo e fixa; o texto abaixo e editavel.' }),
      el('div', { class: 'form-grid' }, el('div', { class: 'field' }, el('label', { text: 'Assunto' }), subject)),
      el('div', { class: 'field', style: 'margin-top:14px' },
        el('label', { text: 'Mensagem (HTML)' }),
        body,
      ),
      el('div', { class: 'form-help', style: 'margin-top:8px' },
        'Marcas disponiveis: ', el('code', { text: '{{nome}}' }), ', ', el('code', { text: '{{email}}' }), ', ', el('code', { text: '{{senha}}' }), ', ', el('code', { text: '{{link_login}}' }), ', ', el('code', { text: '{{site}}' }), '.'),
      el('div', { style: 'display:flex;gap:10px;margin-top:14px' }, btn('Atualizar previa', 'btn-ghost', loadPreview), saveBtn),
    ));

    main.appendChild(el('div', { class: 'admin-card flat' },
      el('h2', { text: 'Previa' }),
      preview,
    ));

    loadPreview();
  }

  /* ---------- Configuracoes ---------- */
  async function renderSettings(main) {
    const data = await API.get('admin/settings');
    const s = data.settings;
    clear(main);
    const siteName = el('input', { class: 'input', value: s.site_name || 'RECFLIX' });
    const kids = el('select', { class: 'select' }, ...[['L', 'Livre'], ['10', 'Ate 10 anos'], ['12', 'Ate 12 anos'], ['14', 'Ate 14 anos'], ['16', 'Ate 16 anos'], ['18', 'Ate 18 anos']].map(([v, l]) => el('option', { value: v, text: l, selected: String(s.kids_max_age) === v })));
    const autoSync = el('input', { type: 'checkbox', checked: s.auto_sync_enabled === '1' });
    const interval = el('select', { class: 'select' }, ...[1, 6, 12, 24].map((v) => el('option', { value: v, text: `A cada ${v} hora${v > 1 ? 's' : ''}`, selected: Number(s.default_interval_hours) === v })));
    const googleLogin = el('input', { type: 'checkbox', checked: s.google_login_enabled !== '0' });
    const googleClientId = el('input', { class: 'input', value: s.google_client_id || '', placeholder: '000000000000-xxxxxxxx.apps.googleusercontent.com' });
    const googleClientSecret = el('input', { class: 'input', type: 'password', value: '', autocomplete: 'new-password', placeholder: data.google_secret_set ? 'Configurado. Deixe vazio para manter.' : 'Client Secret do Google' });
    const facebookLogin = el('input', { type: 'checkbox', checked: s.facebook_login_enabled !== '0' });
    const facebookAppId = el('input', { class: 'input', value: s.facebook_app_id || '', placeholder: '1234567890123456' });
    const facebookSecret = el('input', { class: 'input', type: 'password', value: '', autocomplete: 'new-password', placeholder: data.facebook_secret_set ? 'Configurado. Deixe vazio para manter.' : 'App Secret do Facebook' });
    const facebookRedirect = el('input', { class: 'input', value: data.facebook_redirect_uri || '', readonly: '' });
    const traktEnabled = el('input', { type: 'checkbox', checked: s.trakt_enabled !== '0' });
    const traktClientId = el('input', { class: 'input', value: s.trakt_client_id || '', placeholder: 'Client ID da Trakt' });
    const traktCache = el('input', { class: 'input', type: 'number', min: '5', max: '1440', value: s.trakt_cache_minutes || '60' });
    const traktTest = el('button', { class: 'btn btn-outline', type: 'button', text: 'Testar Trakt' });
    traktTest.addEventListener('click', async () => {
      loadingButton(traktTest, true, 'Testando...');
      try {
        const res = await API.post('admin/trakt/test', { client_id: traktClientId.value.trim() });
        toast(res.message);
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(traktTest, false); }
    });
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar configuracoes' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const payload = {
          site_name: siteName.value.trim(),
          kids_max_age: kids.value,
          auto_sync_enabled: autoSync.checked,
          default_interval_hours: interval.value,
          google_login_enabled: googleLogin.checked,
          google_client_id: googleClientId.value.trim(),
          facebook_login_enabled: facebookLogin.checked,
          facebook_app_id: facebookAppId.value.trim(),
          trakt_enabled: traktEnabled.checked,
          trakt_client_id: traktClientId.value.trim(),
          trakt_cache_minutes: traktCache.value,
        };
        // Segredo vazio mantem o valor atual, sem apagar o que ja foi salvo.
        if (facebookSecret.value.trim() !== '') payload.facebook_app_secret = facebookSecret.value.trim();
        if (googleClientSecret.value.trim() !== '') payload.google_client_secret = googleClientSecret.value.trim();
        const res = await API.post('admin/settings', payload);
        toast(res.message);
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    main.appendChild(header('Configuracoes', 'Preferencias gerais e agendamento.'));
    main.appendChild(el('div', { class: 'admin-card' },
      el('h2', { text: 'Plataforma' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field' }, el('label', { text: 'Nome exibido' }), siteName),
        el('div', { class: 'field' }, el('label', { text: 'Classificacao maxima em perfis infantis' }), kids),
      ),
      el('div', { class: 'divider' }),
      el('h2', { text: 'Sincronizacao automatica' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, autoSync, 'Ativar verificacao automatica de listas')),
        el('div', { class: 'field' }, el('label', { text: 'Intervalo padrao para novas listas' }), interval),
      ),
      el('div', { class: 'divider' }),
      el('h2', { text: 'Login com Google' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, googleLogin, 'Ativar botao "Entrar com Google" no login e no cadastro')),
        el('div', { class: 'field' }, el('label', { text: 'Client ID do Google (OAuth 2.0 Web)' }), googleClientId),
        el('div', { class: 'field' }, el('label', { text: 'Client Secret do Google' }), googleClientSecret),
      ),
      el('div', { class: 'form-help', style: 'margin-top:8px' }, 'No Google Cloud Console, adicione tambem a URI de retorno em "URIs de redirecionamento autorizados": https://recflix.com.br/auth/google/callback. O Client Secret fica na pagina de credenciais do OAuth.'),
      el('div', { class: 'form-help', style: 'margin-top:8px' }, 'Crie o Client ID no Google Cloud Console em APIs e servicos > Credenciais > ID do cliente OAuth. Adicione a origem do site em "Origens JavaScript autorizadas".'),
      el('div', { class: 'divider' }),
      el('h2', { text: 'Login com Facebook' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, facebookLogin, 'Ativar botao "Continuar com Facebook" no login e no cadastro')),
        el('div', { class: 'field' }, el('label', { text: 'App ID do Facebook' }), facebookAppId),
        el('div', { class: 'field' }, el('label', { text: 'App Secret do Facebook' }), facebookSecret),
        el('div', { class: 'field' }, el('label', { text: 'URL de retorno (Redirect URI)' }), facebookRedirect),
      ),
      el('div', { class: 'form-help', style: 'margin-top:8px' }, 'Crie o app em developers.facebook.com > Meus apps. Ative o produto "Login do Facebook" e cole a URL de retorno acima em "URIs de redirecionamento do OAuth validos". Use HTTPS e coloque o app em modo Live para liberar o login do publico.'),
      el('div', { class: 'divider' }),
      el('h2', { text: 'Trakt — titulos em alta' }),
      el('p', { class: 'form-help', style: 'margin:-6px 0 14px', text: 'O banner Hero da pagina inicial mostra so os titulos em alta na Trakt que existem no seu catalogo, na ordem em alta, com no maximo 10 itens. Sem a Trakt, o Hero volta a usar os lancamentos do catalogo.' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, traktEnabled, 'Usar a lista em alta da Trakt no banner Hero')),
        el('div', { class: 'field' }, el('label', { text: 'Client ID da Trakt' }), traktClientId),
        el('div', { class: 'field' }, el('label', { text: 'Cache da lista em alta (minutos)' }), traktCache),
      ),
      el('div', { class: 'form-help', style: 'margin-top:8px' }, 'Crie a aplicacao em trakt.tv/oauth/applications e copie o Client ID. A API da Trakt e gratuita para uso nao comercial e nao pede usuario/senha. Sinopses vazias do catalogo sao completadas com o texto em portugues da Trakt.'),
      el('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;margin-top:14px' }, saveBtn, traktTest),
      el('div', { style: 'margin-top:12px' }, el('button', { class: 'btn btn-ghost', type: 'button', text: 'Limpar cache da Trakt', onclick: async () => {
        try { const res = await API.post('admin/trakt/refresh', {}); toast(res.message); } catch (err) { toast(err.message, 'error'); }
      } })),
      el('div', { class: 'notice-box', style: 'margin-top:18px' },
        el('strong', { text: 'Agendamento confiavel (Windows): ' }),
        'crie uma tarefa no Agendador de Tarefas apontando para ',
        el('code', { text: 'C:\\xampp\\php\\php.exe C:\\xampp\\htdocs\\recflix\\tools\\cron.php' }),
        '. Sem a tarefa, o sistema ainda verifica listas vencidas durante o uso do site.'),
    ));

    main.appendChild(el('div', { class: 'admin-card' },
      el('h2', { text: 'Informacoes tecnicas' }),
      el('div', { class: 'table-wrap' },
        table(['Item', 'Valor'], [
          ['Ambiente de e-mail', data.dev ? 'Desenvolvimento (link de recuperacao exibido na tela)' : 'Producao'],
          ['Limite de download de lista', '256 MB'],
          ['Protecao SSRF', 'Ativa (bloqueio de IPs privados e reservados)'],
          ['Senhas', 'Hash bcrypt com rehash automatico'],
          ['Sessoes', 'Cookie httpOnly + SameSite=Lax + token CSRF'],
          ['Cache do navegador', 'API com Cache-Control: no-store'],
        ]),
      ),
    ));
  }

  /* ---------- Planos ---------- */
  async function renderPlansAdmin(main) {
    const plans = await API.get('admin/plans/list');
    clear(main);
    main.appendChild(header('Planos', 'Configure precos, periodos, beneficios e regras de acesso.', [
      btn('Novo plano', 'btn-primary', () => openPlanModal(null)),
    ]));
    main.appendChild(el('div', { class: 'admin-card flat' },
      table(['Plano', 'Codigo', 'Preco', 'Periodo', 'Anuncios', 'Ativos', 'Pendentes', 'Status', 'Acoes'], plans.map((p) => [
        nameCell(p.name, p.description || '', null),
        el('span', { class: 'mono', text: p.code }),
        p.price > 0 ? `R$ ${Number(p.price).toFixed(2).replace('.', ',')}` : 'Gratis',
        p.period_label,
        Number(p.show_ads) ? badge('Com anuncios', 'warn') : badge('Sem anuncios', 'ok'),
        String(p.active_count),
        String(p.pending_count),
        Number(p.is_active) ? statusBadge('active') : statusBadge('hidden'),
        el('div', { class: 'row-actions' },
          btn('Editar', 'btn-ghost', () => openPlanModal(p)),
          p.code === 'free' ? null : btn('Excluir', 'btn-danger', () => deletePlan(p)),
        ),
      ]), 'Nenhum plano cadastrado.'),
    ));
  }

  function openPlanModal(plan) {
    const isNew = !plan;
    const name = el('input', { class: 'input', value: plan ? plan.name : '', placeholder: 'Ex.: Mensal' });
    const code = el('input', { class: 'input', value: plan ? plan.code : '', placeholder: 'Ex.: monthly', disabled: !isNew });
    const description = el('input', { class: 'input', value: plan && plan.description ? plan.description : '', placeholder: 'Descricao curta' });
    const price = el('input', { class: 'input', type: 'number', step: '0.01', min: '0', value: plan ? Number(plan.price).toFixed(2) : '0.00' });
    const period = el('input', { class: 'input', type: 'number', min: '0', value: plan ? plan.period_days : 30 });
    const sort = el('input', { class: 'input', type: 'number', min: '0', value: plan ? plan.sort : 50 });
    const benefits = el('textarea', { class: 'textarea', rows: '5', placeholder: 'Um beneficio por linha' });
    if (plan && plan.benefits) benefits.value = plan.benefits;
    const showAds = el('input', { type: 'checkbox', checked: plan ? !!Number(plan.show_ads) : false });
    const active = el('input', { type: 'checkbox', checked: plan ? !!Number(plan.is_active) : true });
    const body = el('div', { class: 'form-grid' },
      el('div', { class: 'field' }, el('label', { text: 'Nome' }), name),
      el('div', { class: 'field' }, el('label', { text: 'Codigo (unico)' }), code),
      el('div', { class: 'field full' }, el('label', { text: 'Descricao' }), description),
      el('div', { class: 'field' }, el('label', { text: 'Valor (R$)' }), price),
      el('div', { class: 'field' }, el('label', { text: 'Periodo de validade (dias)' }), period),
      el('div', { class: 'field full' }, el('label', { text: 'Beneficios e permissoes' }), benefits,
        el('div', { class: 'form-help', text: 'Um beneficio por linha. Aparece na pagina de planos do site.' })),
      el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, showAds, 'Exibir anuncios antes da reproducao')),
      el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, active, 'Plano ativo (visivel no site)')),
      el('div', { class: 'field' }, el('label', { text: 'Ordem de exibicao' }), sort),
    );
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar plano' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/plans/save', {
          id: plan ? plan.id : 0,
          name: name.value.trim(),
          code: code.value.trim(),
          description: description.value.trim(),
          price: price.value,
          period_days: period.value,
          benefits: benefits.value,
          show_ads: showAds.checked,
          is_active: active.checked,
          sort: sort.value,
        });
        toast(res.message);
        dlg.close();
        route();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    const dlg = modal({ title: isNew ? 'Novo plano' : `Editar: ${plan.name}`, body, wide: true, actions: [{ label: 'Cancelar', variant: 'btn-ghost' }] });
    dlg.box.querySelector('.modal-actions').replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      saveBtn,
    );
  }

  async function deletePlan(plan) {
    const ok = await confirmDialog('Excluir plano', `Excluir "${plan.name}"? Planos com assinaturas vinculadas nao podem ser excluidos.`, 'Excluir');
    if (!ok) return;
    try {
      const res = await API.post('admin/plans/delete', { id: plan.id });
      toast(res.message);
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  /* ---------- Assinaturas ---------- */
  async function renderSubscriptions(main) {
    const rows = await API.get('admin/subscriptions/list');
    const paid = rows.filter((r) => r.is_paid).length;
    const pending = rows.filter((r) => r.subscription_status === 'pending').length;
    clear(main);
    main.appendChild(header('Assinaturas', `${paid} assinante(s) pagos · ${pending} solicitacao(oes) pendente(s).`, [btn('Atualizar', 'btn-ghost', route)]));
    main.appendChild(el('div', { class: 'admin-card flat' },
      table(['Usuario', 'E-mail', 'Plano atual', 'Valor', 'Inicio', 'Validade', 'Status', 'Acoes'], rows.map((r) => [
        nameCell(r.name, `ID ${r.user_id}`, null),
        r.email,
        r.effective_plan,
        r.is_paid ? `R$ ${Number(r.price).toFixed(2).replace('.', ',')}` : '—',
        humanDate(r.started_at),
        humanDate(r.expires_at),
        r.subscription_status ? statusBadge(r.subscription_status === 'active' ? 'active' : r.subscription_status === 'pending' ? 'queued' : r.subscription_status) : badge('Gratuito', 'mute'),
        el('div', { class: 'row-actions' },
          r.subscription_id && r.subscription_status !== 'active'
            ? btn('Ativar', 'btn-primary', () => setSubscription(r.subscription_id, 'activate')) : null,
          r.subscription_id && r.subscription_status !== 'canceled'
            ? btn('Cancelar', 'btn-danger', () => setSubscription(r.subscription_id, 'cancel')) : null,
        ),
      ]), 'Nenhum usuario cadastrado.'),
    ));
    main.appendChild(el('div', { class: 'notice-box' },
      el('strong', { text: 'Ativacao manual: ' }),
      'o usuario solicita um plano no site e a assinatura fica pendente. Ao confirmar o pagamento, use "Ativar" para liberar o periodo de validade do plano.'));
  }

  async function setSubscription(id, action) {
    const label = action === 'activate' ? 'Ativar esta assinatura?' : 'Cancelar esta assinatura? O usuario volta ao plano gratuito.';
    const ok = await confirmDialog(action === 'activate' ? 'Ativar assinatura' : 'Cancelar assinatura', label, action === 'activate' ? 'Ativar' : 'Cancelar');
    if (!ok) return;
    try {
      const res = await API.post('admin/subscriptions/set', { id, action });
      toast(res.message);
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  /* ---------- Pagamentos ---------- */
  async function renderPayments(main) {
    const rows = await API.get('admin/payment/payments');
    clear(main);
    main.appendChild(header('Pagamentos', `${rows.length} registro(s).`, [btn('Atualizar', 'btn-ghost', route)]));
    main.appendChild(el('div', { class: 'admin-card flat' },
      table(['ID', 'Usuario', 'Plano', 'Valor', 'Status', 'Metodo', 'Criado', 'Processado'], rows.map((r) => [
        r.id,
        nameCell(r.user_name, r.user_email, null),
        r.plan_name,
        `R$ ${Number(r.amount).toFixed(2).replace('.', ',')}`,
        statusBadge(r.status === 'approved' ? 'active' : (r.status === 'pending' ? 'queued' : r.status)),
        r.payment_method || '—',
        humanDate(r.created_at),
        humanDate(r.processed_at),
      ]), 'Nenhum pagamento registrado.'),
    ));
  }

  /* ---------- Configuracao de pagamento ---------- */
  async function renderPaymentConfig(main) {
    const cfg = await API.get('admin/payment/config');
    clear(main);
    main.appendChild(header('Configuracoes de pagamento', 'Integracao com o Mercado Pago.'));
    const form = el('div', { class: 'admin-card' });
    const envSelect = el('select', { class: 'input' },
      el('option', { value: 'test', text: 'Teste (sandbox)' }),
      el('option', { value: 'production', text: 'Producao' }));
    envSelect.value = cfg.mp_environment || 'test';
    const accessToken = el('input', { class: 'input', type: 'password', placeholder: cfg.access_token_hint || 'Access Token' });
    const publicKey = el('input', { class: 'input', type: 'text', value: cfg.mp_public_key || '' });
    const clientId = el('input', { class: 'input', type: 'text', value: cfg.mp_client_id || '' });
    const clientSecret = el('input', { class: 'input', type: 'password', placeholder: cfg.client_secret_hint || 'Client Secret' });
    const webhookUrl = el('input', { class: 'input', type: 'text', value: cfg.mp_webhook_url || '' });
    const webhookSecret = el('input', { class: 'input', type: 'password', placeholder: cfg.mp_webhook_secret ? 'Configurado' : 'Segredo do webhook (opcional)' });
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar configuracoes' });
    const testBtn = el('button', { class: 'btn btn-ghost', type: 'button', text: 'Testar conexao' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        await API.post('admin/payment/config', {
          mp_access_token: accessToken.value.trim(),
          mp_public_key: publicKey.value.trim(),
          mp_client_id: clientId.value.trim(),
          mp_client_secret: clientSecret.value.trim(),
          mp_environment: envSelect.value,
          mp_webhook_url: webhookUrl.value.trim(),
          mp_webhook_secret: webhookSecret.value.trim(),
        });
        toast('Configuracao salva.');
        route();
      } catch (err) { toast(err.message, 'error'); loadingButton(saveBtn, false); }
    });
    testBtn.addEventListener('click', async () => {
      loadingButton(testBtn, true, 'Testando...');
      try {
        const res = await API.post('admin/payment/test', { token: accessToken.value.trim() });
        toast(res.message + (res.account ? ` (${res.account})` : ''));
      } catch (err) { toast(err.message, 'error'); }
      loadingButton(testBtn, false);
    });
    form.append(
      el('div', { class: 'field' }, el('label', { text: 'Ambiente' }), envSelect),
      el('div', { class: 'field' }, el('label', { text: 'Access Token' }), accessToken),
      el('div', { class: 'field' }, el('label', { text: 'Public Key' }), publicKey),
      el('div', { class: 'field' }, el('label', { text: 'Client ID (opcional)' }), clientId),
      el('div', { class: 'field' }, el('label', { text: 'Client Secret (opcional)' }), clientSecret),
      el('div', { class: 'field' }, el('label', { text: 'URL do Webhook' }), webhookUrl),
      el('div', { class: 'field' }, el('label', { text: 'Segredo do Webhook (opcional)' }), webhookSecret),
      el('div', { class: 'actions' }, saveBtn, testBtn),
      el('p', { class: 'muted', text: 'Status: ' + (cfg.configured ? 'configurado' : 'nao configurado') }),
    );
    main.appendChild(form);
  }

  /* ---------- Integracao TMDB ---------- */
  async function renderTmdb(main) {
    const [cfg, stats] = await Promise.all([
      API.get('admin/tmdb/config'),
      API.get('admin/tmdb/stats'),
    ]);
    clear(main);
    main.appendChild(header('TMDB + TVmaze', 'Metadados, capas, elenco, trailers e temporadas do catalogo.', [
      btn('Atualizar', 'btn-ghost', route),
      btn('Processar em lote', 'btn-primary', openTmdbBatch),
    ]));

    const token = el('input', { class: 'input', type: 'password', autocomplete: 'off', placeholder: cfg.configured ? `Configurado (${cfg.token_hint}). Deixe vazio para manter.` : 'API Key (v3) ou Read Access Token (v4)' });
    const enabled = el('input', { type: 'checkbox', checked: cfg.tmdb_enabled === '1' });
    const auto = el('input', { type: 'checkbox', checked: cfg.tmdb_auto_sync === '1' });
    const tvmaze = el('input', { type: 'checkbox', checked: cfg.tvmaze_enabled === '1' });
    const language = el('select', { class: 'select' }, ...[['pt-BR', 'Portugues (Brasil)'], ['en-US', 'Ingles (EUA)'], ['es-ES', 'Espanhol']].map(([v, l]) => el('option', { value: v, text: l, selected: cfg.tmdb_language === v })));
    const cacheDays = el('input', { class: 'input', type: 'number', min: '1', max: '365', value: cfg.tmdb_cache_days || '30' });
    const autoInterval = el('input', { class: 'input', type: 'number', min: '5', max: '1440', value: cfg.tmdb_auto_interval_minutes || '15' });

    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar integracao' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/tmdb/config', {
          token: token.value.trim(),
          tmdb_enabled: enabled.checked,
          tmdb_auto_sync: auto.checked,
          tvmaze_enabled: tvmaze.checked,
          language: language.value,
          cache_days: cacheDays.value,
          auto_interval_minutes: autoInterval.value,
        });
        toast(res.message);
        route();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    const testBtn = el('button', { class: 'btn btn-outline', type: 'button', text: 'Testar conexao' });
    testBtn.addEventListener('click', async () => {
      loadingButton(testBtn, true, 'Testando...');
      try {
        const res = await API.post('admin/tmdb/test', { token: token.value.trim() });
        toast(res.message);
        if (!cfg.configured && token.value.trim()) route();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(testBtn, false); }
    });

    const tvmazeBtn = el('button', { class: 'btn btn-outline', type: 'button', text: 'Testar TVmaze' });
    tvmazeBtn.addEventListener('click', async () => {
      loadingButton(tvmazeBtn, true, 'Testando...');
      try {
        const res = await API.post('admin/tmdb/tvmaze-test', {});
        toast(res.message);
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(tvmazeBtn, false); }
    });

    main.appendChild(el('div', { class: 'admin-card' },
      el('h2', { text: 'Conexao com a API' }),
      el('p', { class: 'form-help', style: 'margin:-6px 0 14px', text: 'As consultas saem do servidor. A credencial nao aparece no site nem no navegador do usuario.' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'API Key ou Read Access Token' }), token,
          el('div', { class: 'form-help', text: 'Obtenha em themoviedb.org → Configuracoes → API. Aceita a chave v3 ou o token v4 (Bearer).' })),
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, enabled, 'Integracao ativa')),
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, auto, 'Enriquecer automaticamente')),
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, tvmaze, 'Complementar com TVmaze')),
        el('div', { class: 'field' }, el('label', { text: 'Idioma dos metadados' }), language),
        el('div', { class: 'field' }, el('label', { text: 'Cache (dias)' }), cacheDays),
        el('div', { class: 'field' }, el('label', { text: 'Intervalo automatico (minutos)' }), autoInterval),
      ),
      el('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;margin-top:16px' }, saveBtn, testBtn, tvmazeBtn),
      el('p', { class: 'form-help', style: 'margin:12px 0 0', text: 'O TVmaze e publico e nao exige chave. Ele so preenche campos vazios deixados pelo TMDB e nunca sobrescreve a fonte principal.' }),
    ));

    main.appendChild(el('div', { class: 'tmdb-stats' },
      el('div', { class: 'tmdb-stat' }, el('span', { text: 'Identificados' }), el('strong', { text: String(stats.matched) })),
      el('div', { class: 'tmdb-stat' }, el('span', { text: 'Sem correspondencia' }), el('strong', { text: String(stats.unmatched) })),
      el('div', { class: 'tmdb-stat' }, el('span', { text: 'Complementados (TVmaze)' }), el('strong', { text: String(stats.tvmaze_complemented || 0) })),
      el('div', { class: 'tmdb-stat' }, el('span', { text: 'Erros registrados' }), el('strong', { text: String(stats.errors) })),
      el('div', { class: 'tmdb-stat' }, el('span', { text: 'Ultima atualizacao' }), el('strong', { text: stats.last_match ? humanDate(stats.last_match) : '—' })),
    ));

    const search = el('input', { class: 'input', type: 'search', placeholder: 'Filtrar por titulo', style: 'max-width:320px' });
    const panel = el('div', {});
    const tabs = el('div', { class: 'tmdb-tabs' });
    let active = 'matched';

    const load = async () => {
      panel.replaceChildren(el('div', { class: 'admin-loading' }, el('span', { class: 'spinner sm' }), 'Carregando...'));
      try {
        if (active === 'errors') {
          const rows = await API.get('admin/tmdb/errors');
          panel.replaceChildren(table(['Data', 'Conteudo', 'Mensagem'], rows.map((r) => [
            humanDate(r.created_at), r.content_name || `ID ${r.content_id || '—'}`, r.message,
          ]), 'Nenhum erro registrado.'));
          return;
        }
        const res = await API.get('admin/tmdb/items', { tab: active, q: search.value.trim(), per_page: 25 });
        if (active === 'unmatched') {
          panel.replaceChildren(table(['Conteudo', 'Tipo', 'Ano', 'Audiencia', 'Acoes'], res.items.map((r) => [
            el('strong', { text: r.name }),
            r.type === 'series' ? 'Serie' : 'Filme',
            r.year || '—',
            String(r.views_count || 0),
            el('div', { class: 'row-actions' },
              btn('Vincular', 'btn-primary', () => openTmdbMatch(r)),
              btn('Reprocessar', 'btn-ghost', () => enrichTmdb(r.content_id, false)),
            ),
          ]), 'Todos os titulos ja foram identificados.'));
          return;
        }
        panel.replaceChildren(table(['Capa', 'Conteudo', 'TMDB', 'Tipo', 'Confianca', 'Atualizado', 'Acoes'], res.items.map((r) => [
          r.poster_url ? el('img', { src: r.poster_url, alt: '', loading: 'lazy', style: 'width:38px;height:56px;object-fit:cover;border-radius:6px' }) : '—',
          el('strong', { text: r.content_name }),
          el('div', {}, el('div', { text: r.title }), el('span', { class: 'form-help', text: r.original_title || '' })),
          r.media_type === 'tv' ? 'Serie' : 'Filme',
          `${Math.round(Number(r.confidence) * 100)}%`,
          humanDate(r.updated_at),
          el('div', { class: 'row-actions' },
            btn('Reprocessar', 'btn-ghost', () => enrichTmdb(r.content_id, true)),
            btn('Corrigir', 'btn-ghost', () => openTmdbMatch({ content_id: r.content_id, name: r.content_name, type: r.content_type }, true)),
            btn('Remover', 'btn-danger', () => unmatchTmdb(r.content_id)),
          ),
        ]), 'Nenhum titulo identificado ainda. Use "Processar em lote".'));
      } catch (err) {
        panel.replaceChildren(el('div', { class: 'admin-card' }, el('p', { text: err.message })));
      }
    };

    [['matched', 'Identificados'], ['unmatched', 'Sem correspondencia'], ['errors', 'Erros']].forEach(([id, label]) => {
      const b = el('button', { class: `btn btn-sm ${active === id ? 'btn-primary' : 'btn-ghost'}`, type: 'button', text: label });
      b.addEventListener('click', () => {
        active = id;
        tabs.querySelectorAll('button').forEach((x) => { x.classList.remove('btn-primary'); x.classList.add('btn-ghost'); });
        b.classList.remove('btn-ghost');
        b.classList.add('btn-primary');
        load();
      });
      tabs.appendChild(b);
    });
    search.addEventListener('keydown', (e) => { if (e.key === 'Enter') load(); });

    main.appendChild(el('div', { class: 'admin-card flat' },
      el('div', { class: 'tmdb-toolbar' }, tabs, search, btn('Filtrar', 'btn-outline', load)),
      panel,
    ));
    await load();
  }

  function openTmdbBatch() {
    const limit = el('select', { class: 'select' }, ...[['5', '5 titulos'], ['10', '10 titulos'], ['20', '20 titulos']].map(([v, l]) => el('option', { value: v, text: l })));
    const run = el('button', { class: 'btn btn-primary', type: 'button', text: 'Processar agora' });
    const body = el('div', {},
      el('p', { class: 'form-help', style: 'margin-top:0', text: 'O processamento consulta o TMDB e grava os metadados. Pode levar alguns segundos por titulo.' }),
      el('div', { class: 'field' }, el('label', { text: 'Quantidade por execucao' }), limit),
    );
    const dlg = modal({ title: 'Processar titulos no TMDB', body, wide: false, actions: [{ label: 'Fechar', variant: 'btn-ghost' }] });
    run.addEventListener('click', async () => {
      loadingButton(run, true, 'Processando...');
      try {
        const res = await API.post('admin/tmdb/batch', { limit: limit.value });
        toast(res.message);
        dlg.close();
        route();
      } catch (err) {
        toast(err.message, 'error');
        loadingButton(run, false);
      }
    });
    dlg.box.querySelector('.modal-actions').replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      run,
    );
  }

  async function enrichTmdb(contentId, force) {
    try {
      const res = await API.post('admin/tmdb/enrich', { content_id: contentId, force: !!force });
      toast(res.message, res.status === 'matched' || res.status === 'skipped' ? 'success' : 'error');
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  async function unmatchTmdb(contentId) {
    const ok = await confirmDialog('Remover correspondencia', 'O vinculo com o TMDB sera apagado. Os dados do catalogo IPTV nao mudam.', 'Remover');
    if (!ok) return;
    try {
      const res = await API.post('admin/tmdb/unmatch', { content_id: contentId });
      toast(res.message);
      route();
    } catch (err) { toast(err.message, 'error'); }
  }

  function openTmdbMatch(content, correcting = false) {
    const input = el('input', { class: 'input', type: 'search', value: correcting ? '' : (content.name || ''), placeholder: 'Nome do filme ou serie' });
    const results = el('div', { class: 'tmdb-results' });
    const searchBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Buscar no TMDB' });
    const search = async () => {
      if (input.value.trim().length < 2) return;
      results.replaceChildren(el('div', { class: 'admin-loading' }, el('span', { class: 'spinner sm' }), 'Buscando...'));
      try {
        const rows = await API.get('admin/tmdb/search', { q: input.value.trim(), type: content.type === 'series' ? 'series' : 'movie' });
        results.replaceChildren();
        if (!rows.length) {
          results.appendChild(el('p', { class: 'form-help', text: 'Nenhum resultado encontrado.' }));
          return;
        }
        rows.forEach((r) => {
          const item = el('button', { class: 'tmdb-result', type: 'button' },
            r.poster_url ? el('img', { src: r.poster_url, alt: '', loading: 'lazy' }) : el('span', { class: 'cast-fallback', text: (r.title || '?').charAt(0) }),
            el('span', { class: 'txt' },
              el('strong', { text: r.title }),
              el('span', { text: [r.year, r.original_title].filter(Boolean).join(' · ') }),
            ),
          );
          item.addEventListener('click', async () => {
            item.disabled = true;
            try {
              const res = await API.post('admin/tmdb/match', { content_id: content.content_id, tmdb_id: r.tmdb_id, media_type: r.media_type });
              toast(res.message);
              dlg.close();
              route();
            } catch (err) { toast(err.message, 'error'); item.disabled = false; }
          });
          results.appendChild(item);
        });
      } catch (err) {
        results.replaceChildren(el('p', { class: 'form-error show', text: err.message }));
      }
    };
    searchBtn.addEventListener('click', search);
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); search(); } });
    const body = el('div', {},
      el('p', { class: 'form-help', style: 'margin-top:0', text: `Conteudo: ${content.name || ''}` }),
      el('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, input, searchBtn),
      results,
    );
    const dlg = modal({ title: 'Vincular ao TMDB', body, wide: true, actions: [{ label: 'Fechar', variant: 'btn-ghost' }] });
    setTimeout(search, 60);
  }

  /* ---------- Anuncios ---------- */
  async function renderAds(main) {
    const data = await API.get('admin/settings');
    const s = data.settings || {};
    let currentProvider = s.ads_provider || 'hilltopads';
    clear(main);
    main.appendChild(header('Anuncios', 'Anuncios exibidos para planos com anuncios (plano gratuito).'));

    const adsEnabled = el('input', { type: 'checkbox', checked: s.ads_enabled === '1' });

    // Adsterra
    const adsterraBannerCode = el('textarea', { class: 'textarea', rows: '4', value: s.adsterra_banner_code || '', placeholder: 'Cole aqui o codigo do banner do Adsterra' });
    const adsterraFooterCode = el('textarea', { class: 'textarea', rows: '4', value: s.adsterra_footer_code || '', placeholder: 'Cole aqui o codigo do banner horizontal do rodape' });
    const videoUrl = el('input', { class: 'input', value: s.ad_video_url || '', placeholder: 'https://.../anuncio.mp4' });
    const imageUrl = el('input', { class: 'input', value: s.ad_image_url || '', placeholder: 'https://.../banner.jpg' });
    const clickUrl = el('input', { class: 'input', value: s.ad_click_url || '', placeholder: 'https://.../campanha' });
    const skip = el('input', { class: 'input', type: 'number', min: '0', max: '120', value: s.ad_skip_seconds || '5' });

    // Google AdSense
    const adsenseClientId = el('input', { class: 'input', value: s.adsense_client_id || '', placeholder: 'ca-pub-...' });
    const adsenseAutoCode = el('textarea', { class: 'textarea', rows: '4', value: s.adsense_auto_code || '', placeholder: 'Cole aqui o codigo de anuncios automaticos do AdSense' });
    const adsenseBannerCode = el('textarea', { class: 'textarea', rows: '4', value: s.adsense_banner_code || '', placeholder: 'Cole aqui o codigo do banner do AdSense para o player' });
    const adsenseFooterCode = el('textarea', { class: 'textarea', rows: '4', value: s.adsense_footer_code || '', placeholder: 'Cole aqui o codigo do banner horizontal do rodape do AdSense' });
    const adsenseInArticleCode = el('textarea', { class: 'textarea', rows: '4', value: s.adsense_in_article_code || '', placeholder: 'Cole aqui o codigo de anuncio no artigo do AdSense' });

    // HilltopAds
    const hilltopadsBannerCode = el('textarea', { class: 'textarea', rows: '4', value: s.hilltopads_banner_code || '', placeholder: 'Cole aqui o codigo do banner do HilltopAds para o player' });
    const hilltopadsFooterCode = el('textarea', { class: 'textarea', rows: '4', value: s.hilltopads_footer_code || '', placeholder: 'Cole aqui o codigo do banner horizontal do rodape (HilltopAds)' });
    const hilltopadsMobileBannerCode = el('textarea', { class: 'textarea', rows: '4', value: s.hilltopads_mobile_banner_code || '', placeholder: 'Cole aqui o codigo do Multi Tag Banner somente mobile (HilltopAds)' });

    // Tabs
    const tabs = el('div', { class: 'toolbar', style: 'margin-bottom:14px' });
    const adsterraTab = el('button', { class: 'btn btn-light btn-sm', type: 'button', text: 'Adsterra' });
    const adsenseTab = el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Google AdSense' });
    const hilltopadsTab = el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'HilltopAds' });
    tabs.append(adsterraTab, adsenseTab, hilltopadsTab);
    main.appendChild(tabs);

    const adsterraActivateBtn = el('button', { class: `btn ${currentProvider === 'adsterra' ? 'btn-primary' : 'btn-outline'} btn-sm`, type: 'button', text: currentProvider === 'adsterra' ? 'Ativo: Adsterra' : 'Ativar Adsterra' });
    const adsterraPanel = el('div', { class: 'admin-card' });
    adsterraPanel.append(
      el('div', { style: 'display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:6px' },
        el('h2', { text: 'Banner dentro do player (Adsterra)', style: 'margin:0' }),
        adsterraActivateBtn,
      ),
      el('p', { class: 'form-help', style: 'margin:-4px 0 12px', text: 'O banner aparece somente dentro do player, no canto superior direito, para planos com anuncios (plano gratuito). Nenhum anuncio aparece na home ou na pagina do titulo.' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { class: 'checkbox-line' }, adsEnabled, 'Exibir anuncios para planos com anuncios (plano gratuito)')),
        el('div', { class: 'field full' }, el('label', { text: 'Codigo do banner do Adsterra' }), adsterraBannerCode,
          el('div', { class: 'form-help', text: 'Cole o codigo do banner gerado no painel do Adsterra.' })),
      ),
      el('div', { class: 'divider' }),
      el('h2', { text: 'Banner horizontal do rodape' }),
      el('p', { class: 'form-help', style: 'margin:-4px 0 12px', text: 'Aparece para planos com anuncios: no celular fica fixo acima do menu do rodape (use um banner pequeno, como 320x50) e no computador fica flutuante no rodape da tela (use um banner horizontal, como 468x60). Fica escondido no modo TV e dentro do player.' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'Codigo do banner do rodape (Adsterra)' }), adsterraFooterCode,
          el('div', { class: 'form-help', text: 'Cole o codigo do banner horizontal gerado no painel do Adsterra.' })),
      ),
      el('div', { class: 'divider' }),
      el('h2', { text: 'Anuncio antes da reproducao (opcional)' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'Video do anuncio (MP4)' }), videoUrl,
          el('div', { class: 'form-help', text: 'Toca antes do conteudo, dentro do player. Se vazio, a imagem do anuncio e exibida.' })),
        el('div', { class: 'field full' }, el('label', { text: 'Imagem do anuncio' }), imageUrl),
        el('div', { class: 'field' }, el('label', { text: 'Link do anuncio' }), clickUrl),
        el('div', { class: 'field' }, el('label', { text: 'Liberar botao pular apos (segundos)' }), skip),
      ),
    );

    const adsenseActivateBtn = el('button', { class: `btn ${currentProvider === 'adsense' ? 'btn-primary' : 'btn-outline'} btn-sm`, type: 'button', text: currentProvider === 'adsense' ? 'Ativo: Google AdSense' : 'Ativar Google AdSense' });
    const adsensePanel = el('div', { class: 'admin-card', style: 'display:none' });
    adsensePanel.append(
      el('div', { style: 'display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:6px' },
        el('h2', { text: 'Google AdSense', style: 'margin:0' }),
        adsenseActivateBtn,
      ),
      el('p', { class: 'form-help', style: 'margin:-4px 0 12px', text: 'Configure os banners do Google AdSense nos mesmos locais do Adsterra: dentro do player e no rodape. Se os dois estiverem preenchidos, o Adsterra tem prioridade na exibicao.' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'Client ID do AdSense' }), adsenseClientId,
          el('div', { class: 'form-help', text: 'Formato ca-pub-...' })),
        el('div', { class: 'field full' }, el('label', { text: 'Codigo de anuncios automaticos (opcional)' }), adsenseAutoCode),
        el('div', { class: 'field full' }, el('label', { text: 'Codigo do banner do AdSense para o player' }), adsenseBannerCode,
          el('div', { class: 'form-help', text: 'Cole o codigo do banner gerado no painel do AdSense.' })),
        el('div', { class: 'field full' }, el('label', { text: 'Codigo do banner do rodape (AdSense)' }), adsenseFooterCode,
          el('div', { class: 'form-help', text: 'Cole o codigo do banner horizontal do rodape gerado no painel do AdSense.' })),
        el('div', { class: 'field full' }, el('label', { text: 'Codigo de anuncio no artigo (opcional)' }), adsenseInArticleCode),
      ),
    );

    const hilltopadsActivateBtn = el('button', { class: `btn ${currentProvider === 'hilltopads' ? 'btn-primary' : 'btn-outline'} btn-sm`, type: 'button', text: currentProvider === 'hilltopads' ? 'Ativo: HilltopAds' : 'Ativar HilltopAds' });
    const hilltopadsPanel = el('div', { class: 'admin-card', style: 'display:none' });
    hilltopadsPanel.append(
      el('div', { style: 'display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:6px' },
        el('h2', { text: 'HilltopAds', style: 'margin:0' }),
        hilltopadsActivateBtn,
      ),
      el('p', { class: 'form-help', style: 'margin:-4px 0 12px', text: 'Configure os banners do HilltopAds nos mesmos locais: dentro do player e no rodape. Se preenchido, tem prioridade quando ativado.' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'Codigo do banner do HilltopAds para o player' }), hilltopadsBannerCode,
          el('div', { class: 'form-help', text: 'Cole o codigo do banner gerado no painel do HilltopAds.' })),
        el('div', { class: 'field full' }, el('label', { text: 'Codigo do banner do rodape (HilltopAds)' }), hilltopadsFooterCode,
          el('div', { class: 'form-help', text: 'Cole o codigo do banner horizontal do rodape gerado no painel do HilltopAds.' })),
        el('div', { class: 'field full' }, el('label', { text: 'Codigo do Multi Tag Banner somente mobile (celulares e tablets)' }), hilltopadsMobileBannerCode,
          el('div', { class: 'form-help', text: 'Cole o codigo do Multi Tag Banner somente mobile. Aparece apenas em celulares e tablets.' })),
      ),
    );

    main.append(adsterraPanel, adsensePanel, hilltopadsPanel);

    const showTab = (tab) => {
      adsterraPanel.style.display = tab === 'adsterra' ? '' : 'none';
      adsensePanel.style.display = tab === 'adsense' ? '' : 'none';
      hilltopadsPanel.style.display = tab === 'hilltopads' ? '' : 'none';
      adsterraTab.className = `btn ${tab === 'adsterra' ? 'btn-light' : 'btn-ghost'} btn-sm`;
      adsenseTab.className = `btn ${tab === 'adsense' ? 'btn-light' : 'btn-ghost'} btn-sm`;
      hilltopadsTab.className = `btn ${tab === 'hilltopads' ? 'btn-light' : 'btn-ghost'} btn-sm`;
    };
    adsterraTab.addEventListener('click', () => showTab('adsterra'));
    adsenseTab.addEventListener('click', () => showTab('adsense'));
    hilltopadsTab.addEventListener('click', () => showTab('hilltopads'));

    const updateProviderButtons = () => {
      adsterraActivateBtn.className = `btn ${currentProvider === 'adsterra' ? 'btn-primary' : 'btn-outline'} btn-sm`;
      adsterraActivateBtn.textContent = currentProvider === 'adsterra' ? 'Ativo: Adsterra' : 'Ativar Adsterra';
      adsenseActivateBtn.className = `btn ${currentProvider === 'adsense' ? 'btn-primary' : 'btn-outline'} btn-sm`;
      adsenseActivateBtn.textContent = currentProvider === 'adsense' ? 'Ativo: Google AdSense' : 'Ativar Google AdSense';
      hilltopadsActivateBtn.className = `btn ${currentProvider === 'hilltopads' ? 'btn-primary' : 'btn-outline'} btn-sm`;
      hilltopadsActivateBtn.textContent = currentProvider === 'hilltopads' ? 'Ativo: HilltopAds' : 'Ativar HilltopAds';
    };
    const activateProvider = async (provider) => {
      try {
        await API.post('admin/settings', { ads_provider: provider });
        currentProvider = provider;
        updateProviderButtons();
        toast(provider === 'adsense' ? 'Google AdSense ativado.' : provider === 'hilltopads' ? 'HilltopAds ativado.' : 'Adsterra ativado.');
      } catch (err) { toast(err.message, 'error'); }
    };
    adsterraActivateBtn.addEventListener('click', () => { if (currentProvider !== 'adsterra') activateProvider('adsterra'); });
    adsenseActivateBtn.addEventListener('click', () => { if (currentProvider !== 'adsense') activateProvider('adsense'); });
    hilltopadsActivateBtn.addEventListener('click', () => { if (currentProvider !== 'hilltopads') activateProvider('hilltopads'); });

    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar anuncios' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/settings', {
          ads_enabled: adsEnabled.checked,
          adsterra_banner_code: adsterraBannerCode.value.trim(),
          adsterra_footer_code: adsterraFooterCode.value.trim(),
          ad_video_url: videoUrl.value.trim(),
          ad_image_url: imageUrl.value.trim(),
          ad_click_url: clickUrl.value.trim(),
          ad_skip_seconds: skip.value,
          ads_provider: currentProvider,
          adsense_client_id: adsenseClientId.value.trim(),
          adsense_auto_code: adsenseAutoCode.value.trim(),
          adsense_banner_code: adsenseBannerCode.value.trim(),
          adsense_footer_code: adsenseFooterCode.value.trim(),
          adsense_in_article_code: adsenseInArticleCode.value.trim(),
          hilltopads_banner_code: hilltopadsBannerCode.value.trim(),
          hilltopads_footer_code: hilltopadsFooterCode.value.trim(),
          hilltopads_mobile_banner_code: hilltopadsMobileBannerCode.value.trim(),
        });
        toast(res.message);
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    main.appendChild(el('div', { style: 'margin-top:16px' }, saveBtn));
  }

  /* ---------- Notificacoes Push (FCM) ---------- */
  async function renderPushConfig(main) {
    const data = await API.get('admin/settings');
    const s = data.settings || {};
    const tokens = await API.get('admin/push/tokens');
    let pushUsers = [];
    try { pushUsers = await API.get('admin/push/users') || []; } catch (err) { /* endpoint ainda sem migracao */ }
    clear(main);
    main.appendChild(header('Notificacoes Push', 'Envio de notificacoes para o app Android (FCM).'));

    const enabled = el('input', { type: 'checkbox', checked: s.fcm_enabled === '1' });
    const projectId = el('input', { class: 'input', value: s.fcm_project_id || '', placeholder: 'recflix-52265' });
    const savedSa = s.fcm_service_account_json || '';
    const serviceAccount = el('textarea', { class: 'textarea', rows: '8', value: savedSa, placeholder: savedSa ? 'JSON salvo. Edite para substituir.' : 'Cole aqui o JSON da conta de servico do Firebase' });

    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar configuracao FCM' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const payload = {
          fcm_enabled: enabled.checked,
          fcm_project_id: projectId.value.trim(),
        };
        if (serviceAccount.value.trim() !== '') {
          payload.fcm_service_account_json = serviceAccount.value.trim();
        }
        const res = await API.post('admin/settings', payload);
        toast(res.message);
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });

    if (state.user && state.user.role === 'superadmin') {
      const cfgCard = el('div', { class: 'admin-card' });
      cfgCard.append(
        el('h2', { text: 'Configuracao do Firebase' }),
        el('div', { class: 'form-grid' },
          el('div', { class: 'field full' }, el('label', { class: 'checkbox-line' }, enabled, 'Ativar notificacoes push')),
          el('div', { class: 'field full' }, el('label', { text: 'Project ID do Firebase' }), projectId),
          el('div', { class: 'field full' }, el('label', { text: 'Conta de servico (JSON)' }), serviceAccount,
            el('div', { class: 'form-help', text: savedSa
              ? 'JSON ja gravado no servidor (' + savedSa.length + ' caracteres). Para trocar, cole um novo JSON e salve; para manter, nao altere este campo.'
              : 'Baixe em Firebase Console > Configuracoes do projeto > Contas de servico. O JSON fica salvo no servidor.' })),
        ),
        el('div', { style: 'margin-top:12px' }, saveBtn),
      );
      main.appendChild(cfgCard);
    } else {
      main.appendChild(el('div', { class: 'admin-card' },
        el('h2', { text: 'Configuracao do Firebase' }),
        el('p', { class: 'form-help', text: 'Somente o superadministrador pode salvar a conta de servico. Os cards abaixo permitem enviar notificacoes.' }),
      ));
    }

    const infoCard = el('div', { class: 'admin-card' });
    infoCard.append(
      el('h2', { text: 'Tokens registrados' }),
      el('p', { text: 'Total: ' + (tokens.count || 0) }),
      el('p', { class: 'form-help', text: 'Dispositivos Android que registraram token FCM.' }),
    );
    main.appendChild(infoCard);

    // Envio
    const titleInput = el('input', { class: 'input', placeholder: 'Titulo da notificacao' });
    const bodyInput = el('textarea', { class: 'textarea', rows: '3', placeholder: 'Texto da notificacao' });
    const linkInput = el('input', { class: 'input', placeholder: 'https://... ou #/home (opcional)' });
    const imageInput = el('input', { class: 'input', placeholder: 'https://... imagem (opcional)' });
    const sendBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Enviar para todos' });
    sendBtn.addEventListener('click', async () => {
      loadingButton(sendBtn, true, 'Enviando...');
      try {
        const res = await API.post('admin/push/send', {
          title: titleInput.value.trim(),
          body: bodyInput.value.trim(),
          link: linkInput.value.trim(),
          image: imageInput.value.trim(),
        });
        toast(`Enviado: ${res.sent || 0}, falhas: ${res.failed || 0}`);
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(sendBtn, false); }
    });

    const sendCard = el('div', { class: 'admin-card' });
    sendCard.append(
      el('h2', { text: 'Enviar notificacao' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'Titulo' }), titleInput),
        el('div', { class: 'field full' }, el('label', { text: 'Texto' }), bodyInput),
        el('div', { class: 'field' }, el('label', { text: 'Link (opcional)' }), linkInput),
        el('div', { class: 'field' }, el('label', { text: 'Imagem (opcional)' }), imageInput),
      ),
      el('div', { style: 'margin-top:12px' }, sendBtn),
    );
    main.appendChild(sendCard);

    // Envio para um unico usuario (apenas usuarios com dispositivo registrado).
    const userSelect = el('select', { class: 'select' },
      el('option', { value: '', text: 'Selecione um usuario com app instalado' }),
      ...pushUsers.map((u) => el('option', {
        value: u.id,
        text: `${u.name || u.email} (${u.devices || 0} disp.)`,
      })),
    );
    const sendUserBtn = el('button', { class: 'btn btn-outline', type: 'button', text: 'Enviar para usuario selecionado' });
    sendUserBtn.addEventListener('click', async () => {
      if (!userSelect.value) { toast('Selecione um usuario.', 'error'); return; }
      loadingButton(sendUserBtn, true, 'Enviando...');
      try {
        const res = await API.post('admin/push/send-user', {
          user_id: Number(userSelect.value),
          title: titleInput.value.trim(),
          body: bodyInput.value.trim(),
          link: linkInput.value.trim(),
          image: imageInput.value.trim(),
        });
        toast(`Enviado: ${res.sent || 0}, falhas: ${res.failed || 0}`);
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(sendUserBtn, false); }
    });

    const sendUserCard = el('div', { class: 'admin-card' });
    sendUserCard.append(
      el('h2', { text: 'Enviar para um usuario' }),
      el('p', { class: 'form-help', text: 'Use os mesmos titulo, texto, link e imagem acima. A lista mostra apenas usuarios que registraram um dispositivo Android.' }),
      el('div', { class: 'form-grid' },
        el('div', { class: 'field full' }, el('label', { text: 'Usuario' }), userSelect),
      ),
      el('div', { style: 'margin-top:12px' }, sendUserBtn),
    );
    main.appendChild(sendUserCard);
  }

  /* ---------- Privacidade ---------- */
  async function renderPrivacyConfig(main) {
    const cfg = await API.get('admin/privacy/config');
    clear(main);
    main.appendChild(header('Privacidade', 'Dados institucionais da Politica de Privacidade.'));
    const companyName = el('input', { class: 'input', value: cfg.privacy_company_name || '' });
    const appName = el('input', { class: 'input', value: cfg.privacy_app_name || 'RECFLIX' });
    const contactEmail = el('input', { class: 'input', type: 'email', value: cfg.privacy_contact_email || '' });
    const privacyEmail = el('input', { class: 'input', type: 'email', value: cfg.privacy_privacy_email || '' });
    const address = el('input', { class: 'input', value: cfg.privacy_address || '' });
    const publishedAt = el('input', { class: 'input', type: 'date', value: cfg.privacy_published_at || '' });
    const updatedAt = el('input', { class: 'input', type: 'date', value: cfg.privacy_updated_at || '' });
    const version = el('input', { class: 'input', value: cfg.privacy_version || '1.0' });
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        await API.post('admin/privacy/config', {
          privacy_company_name: companyName.value.trim(),
          privacy_app_name: appName.value.trim(),
          privacy_contact_email: contactEmail.value.trim(),
          privacy_privacy_email: privacyEmail.value.trim(),
          privacy_address: address.value.trim(),
          privacy_published_at: publishedAt.value,
          privacy_updated_at: updatedAt.value,
          privacy_version: version.value.trim(),
        });
        toast('Configuracoes de privacidade salvas.');
        route();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    main.appendChild(el('div', { class: 'admin-card' },
      el('div', { class: 'form-grid' },
        el('div', { class: 'field' }, el('label', { text: 'Nome empresarial / responsavel' }), companyName),
        el('div', { class: 'field' }, el('label', { text: 'Nome do aplicativo' }), appName),
        el('div', { class: 'field' }, el('label', { text: 'E-mail oficial de contato' }), contactEmail),
        el('div', { class: 'field' }, el('label', { text: 'Contato para privacidade' }), privacyEmail),
        el('div', { class: 'field full' }, el('label', { text: 'Endereco comercial' }), address),
        el('div', { class: 'field' }, el('label', { text: 'Data de publicacao' }), publishedAt),
        el('div', { class: 'field' }, el('label', { text: 'Data da ultima atualizacao' }), updatedAt),
        el('div', { class: 'field' }, el('label', { text: 'Versao da politica' }), version),
      ),
      el('div', { style: 'margin-top:16px' }, saveBtn),
      el('p', { class: 'form-help', style: 'margin-top:12px' }, 'A politica publica e exibida em /politica-de-privacidade e usa estes dados automaticamente.'),
    ));
  }

  /* ---------- Exclusoes de conta ---------- */
  async function renderDeletions(main) {
    const rows = await API.get('admin/deletions/list');
    clear(main);
    main.appendChild(header('Exclusoes de conta', 'Auditoria das solicitacoes de exclusao.'));
    main.appendChild(el('div', { class: 'admin-card flat' },
      table(['ID', 'Data', 'Status', 'Conclusao', 'Origem', 'Motivo', 'Retencao'], rows.map((r) => [
        String(r.id),
        humanDate(r.created_at),
        statusBadge(r.status === 'completed' ? 'active' : (r.status === 'failed' ? 'error' : 'queued')),
        humanDate(r.completed_at),
        r.request_source || '—',
        r.reason || '—',
        r.retention_notes || '—',
      ]), 'Nenhuma solicitacao registrada.'),
    ));
  }

  /* ---------- Google Play Billing ---------- */
  async function renderGooglePlayConfig(main) {
    const cfg = await API.get('admin/googleplay/config');
    const products = await API.get('admin/googleplay/products/list');
    clear(main);
    main.appendChild(header('Google Play Billing', 'Configuracao da integracao com a Google Play.'));
    const enabled = el('input', { type: 'checkbox', checked: cfg.gp_billing_enabled === '1' });
    const appName = el('input', { class: 'input', value: cfg.gp_app_name || 'RECFLIX' });
    const packageName = el('input', { class: 'input', value: cfg.gp_package_name || '' });
    const projectId = el('input', { class: 'input', value: cfg.gp_project_id || '' });
    const rtdnTopic = el('input', { class: 'input', value: cfg.gp_rtdn_topic || '' });
    const serviceAccount = el('textarea', { class: 'textarea', rows: '6', placeholder: cfg.gp_service_account_hint ? `Configurado (${cfg.gp_service_account_hint}). Cole novo JSON para substituir.` : 'Cole o JSON da conta de servico' });
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar' });
    const testBtn = el('button', { class: 'btn btn-ghost', type: 'button', text: 'Testar conexao' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        await API.post('admin/googleplay/config', {
          gp_billing_enabled: enabled.checked,
          gp_app_name: appName.value.trim(),
          gp_package_name: packageName.value.trim(),
          gp_project_id: projectId.value.trim(),
          gp_rtdn_topic: rtdnTopic.value.trim(),
          gp_service_account_json: serviceAccount.value.trim(),
        });
        toast('Configuracao salva.');
        route();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    testBtn.addEventListener('click', async () => {
      loadingButton(testBtn, true, 'Testando...');
      try {
        const res = await API.post('admin/googleplay/test', { service_account_json: serviceAccount.value.trim() });
        toast(res.message + (res.account ? ` (${res.account})` : ''));
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(testBtn, false); }
    });
    main.appendChild(el('div', { class: 'admin-card' },
      el('div', { class: 'form-grid' },
        el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, enabled, 'Ativar Google Play Billing')),
        el('div', { class: 'field' }, el('label', { text: 'Nome do aplicativo' }), appName),
        el('div', { class: 'field' }, el('label', { text: 'Package Name' }), packageName),
        el('div', { class: 'field' }, el('label', { text: 'Projeto Google Cloud' }), projectId),
        el('div', { class: 'field' }, el('label', { text: 'Topico RTDN (Pub/Sub)' }), rtdnTopic),
        el('div', { class: 'field full' }, el('label', { text: 'JSON da conta de servico' }), serviceAccount),
      ),
      el('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;margin-top:16px' }, saveBtn, testBtn),
      el('p', { class: 'form-help', style: 'margin-top:12px' }, 'Status: ' + (cfg.gp_status || 'not_configured') + (cfg.gp_last_communication ? ` · Ultima comunicacao: ${humanDate(cfg.gp_last_communication)}` : '')),
      cfg.gp_last_error ? el('p', { class: 'form-help', style: 'color:#ff8a8a' }, cfg.gp_last_error) : null,
    ));

    // Produtos
    const planOptions = await API.get('admin/plans/list');
    const prodWrap = el('div', { class: 'admin-card flat' },
      el('div', { class: 'head' }, el('h2', { text: 'Produtos e planos' }), el('button', { class: 'btn btn-primary btn-sm', type: 'button', text: 'Novo produto', onclick: () => openGooglePlayProductModal(null, planOptions) })),
      table(['Produto', 'Base Plan', 'Plano interno', 'Periodo', 'Preco ref.', 'Status', 'Acoes'], products.map((p) => [
        p.product_id,
        p.base_plan_id || '—',
        p.plan_name || '—',
        p.billing_period || '—',
        p.reference_price ? `R$ ${Number(p.reference_price).toFixed(2).replace('.', ',')}` : '—',
        Number(p.is_active) ? statusBadge('active') : statusBadge('hidden'),
        el('div', { class: 'row-actions' },
          el('button', { class: 'btn btn-ghost btn-sm', type: 'button', text: 'Editar', onclick: () => openGooglePlayProductModal(p, planOptions) }),
          el('button', { class: 'btn btn-danger btn-sm', type: 'button', text: 'Excluir', onclick: async () => {
            const ok = await confirmDialog('Excluir produto', 'Remover este produto Google?', 'Excluir');
            if (!ok) return;
            try { await API.post('admin/googleplay/products/delete', { id: p.id }); toast('Produto removido.'); route(); } catch (err) { toast(err.message, 'error'); }
          } }),
        ),
      ]), 'Nenhum produto cadastrado.'),
    );
    main.appendChild(prodWrap);

    main.appendChild(el('div', { class: 'notice-box' },
      el('strong', { text: 'RTDN: ' }),
      'Configure o endpoint ', el('code', { text: window.location.origin + '/recflix/api.php?action=webhook/googleplay' }), ' no Pub/Sub da Google Play.'));
  }

  function openGooglePlayProductModal(product, plans) {
    const productId = el('input', { class: 'input', value: product ? product.product_id : '' });
    const basePlanId = el('input', { class: 'input', value: product ? (product.base_plan_id || '') : '' });
    const offerId = el('input', { class: 'input', value: product ? (product.offer_id || '') : '' });
    const billingPeriod = el('input', { class: 'input', value: product ? (product.billing_period || '') : '' });
    const referencePrice = el('input', { class: 'input', type: 'number', step: '0.01', value: product && product.reference_price ? Number(product.reference_price).toFixed(2) : '' });
    const description = el('input', { class: 'input', value: product ? (product.description || '') : '' });
    const active = el('input', { type: 'checkbox', checked: product ? !!Number(product.is_active) : true });
    const sort = el('input', { class: 'input', type: 'number', value: product ? product.sort_order : 50 });
    const planSel = el('select', { class: 'select' }, el('option', { value: '', text: 'Sem plano' }),
      ...plans.map((p) => el('option', { value: p.id, text: `${p.name} (${p.code})`, selected: product && String(product.plan_id) === String(p.id) })));
    const body = el('div', { class: 'form-grid' },
      el('div', { class: 'field' }, el('label', { text: 'Product ID / Subscription ID' }), productId),
      el('div', { class: 'field' }, el('label', { text: 'Base Plan ID' }), basePlanId),
      el('div', { class: 'field' }, el('label', { text: 'Plano interno' }), planSel),
      el('div', { class: 'field' }, el('label', { text: 'Oferta' }), offerId),
      el('div', { class: 'field' }, el('label', { text: 'Periodo de cobranca' }), billingPeriod),
      el('div', { class: 'field' }, el('label', { text: 'Preco de referencia' }), referencePrice),
      el('div', { class: 'field full' }, el('label', { text: 'Descricao' }), description),
      el('div', { class: 'field' }, el('label', { class: 'checkbox-line' }, active, 'Ativo')),
      el('div', { class: 'field' }, el('label', { text: 'Ordem' }), sort),
    );
    const saveBtn = el('button', { class: 'btn btn-primary', type: 'button', text: 'Salvar' });
    saveBtn.addEventListener('click', async () => {
      loadingButton(saveBtn, true, 'Salvando...');
      try {
        const res = await API.post('admin/googleplay/products/save', {
          id: product ? product.id : 0,
          plan_id: planSel.value,
          product_id: productId.value.trim(),
          base_plan_id: basePlanId.value.trim(),
          offer_id: offerId.value.trim(),
          billing_period: billingPeriod.value.trim(),
          reference_price: referencePrice.value,
          description: description.value.trim(),
          is_active: active.checked,
          sort_order: sort.value,
        });
        toast(res.message);
        dlg.close();
        route();
      } catch (err) { toast(err.message, 'error'); } finally { loadingButton(saveBtn, false); }
    });
    const dlg = modal({ title: product ? 'Editar produto' : 'Novo produto Google Play', body, wide: true, actions: [{ label: 'Cancelar', variant: 'btn-ghost' }] });
    dlg.box.querySelector('.modal-actions').replaceChildren(
      el('button', { class: 'btn btn-ghost', type: 'button', text: 'Cancelar', onclick: () => dlg.close() }),
      saveBtn,
    );
  }

  return { boot };
})();

document.addEventListener('DOMContentLoaded', () => AdminApp.boot());
