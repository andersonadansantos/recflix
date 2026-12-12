/* Cliente da API RECFLIX */
class APIError extends Error {
  constructor(message, status = 0, code = 'error') {
    super(message);
    this.name = 'APIError';
    this.status = status;
    this.code = code;
  }
}

const API = (() => {
  let csrf = '';
  const base = 'api.php';

  function setCsrf(token) {
    csrf = token || '';
  }

  async function request(action, options = {}) {
    const { method = 'GET', params = null, data = null, keepalive = false } = options;
    let url = `${base}?action=${encodeURIComponent(action)}`;
    if (params) {
      for (const [key, value] of Object.entries(params)) {
        if (value === undefined || value === null || value === '') continue;
        url += `&${encodeURIComponent(key)}=${encodeURIComponent(value)}`;
      }
    }
    const init = {
      method,
      credentials: 'same-origin',
      keepalive,
      headers: { Accept: 'application/json' },
    };
    if (method === 'POST') {
      init.headers['Content-Type'] = 'application/json';
      init.headers['X-CSRF-Token'] = csrf;
      init.body = JSON.stringify(data || {});
    }
    let response;
    try {
      response = await fetch(url, init);
    } catch (e) {
      throw new APIError('Sem conexao com o servidor. Verifique sua rede.', 0, 'network');
    }
    let json = null;
    try {
      json = await response.json();
    } catch (e) {
      throw new APIError(`Resposta invalida do servidor (HTTP ${response.status}).`, response.status, 'invalid');
    }
    if (!json || json.ok !== true) {
      const err = (json && json.error) || {};
      const error = new APIError(err.message || `Erro (HTTP ${response.status}).`, response.status, err.code || 'error');
      if (response.status === 401) window.dispatchEvent(new CustomEvent('auth:expired'));
      if (err.code === 'profile_required') window.dispatchEvent(new CustomEvent('profile:required'));
      if (response.status === 419) window.dispatchEvent(new CustomEvent('auth:expired'));
      throw error;
    }
    return json.data;
  }

  return {
    setCsrf,
    get: (action, params) => request(action, { params }),
    post: (action, data, opts = {}) => request(action, { method: 'POST', data, ...opts }),
    saveProgress: (payload) => {
      // Envio sem bloquear a reproducao.
      request('progress', { method: 'POST', data: payload }).catch(() => {});
    },
  };
})();
