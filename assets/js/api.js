/**
 * Wrapper fetch API dengan injeksi otomatis CSRF token dan penanganan error seragam.
 */
const Api = (() => {
  let csrfToken = (window.__MIMI_BOOT__ && window.__MIMI_BOOT__.csrf_token) || '';

  function setCsrf(token) {
    if (token) csrfToken = token;
  }

  async function request(url, opts = {}) {
    const method = (opts.method || 'GET').toUpperCase();
    const headers = Object.assign({}, opts.headers || {});
    let body = opts.body;

    try {
      const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
      if (tz) headers['X-Timezone'] = tz;
    } catch {}

    if (body && !(body instanceof FormData) && typeof body === 'object') {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }

    if (method !== 'GET' && method !== 'HEAD' && csrfToken) {
      headers['X-CSRF-Token'] = csrfToken;
    }

    const res = await fetch(url, {
      method,
      headers,
      body,
      credentials: 'same-origin',
    });

    let data = {};
    const text = await res.text();
    try {
      data = text ? JSON.parse(text) : {};
    } catch {
      throw new Error('Respons server tidak valid.');
    }

    if (data.csrf_token) {
      csrfToken = data.csrf_token;
    }

    if (!res.ok || data.ok === false) {
      const err = new Error(data.error || `Permintaan gagal (${res.status})`);
      err.status = res.status;
      throw err;
    }

    return data;
  }

  return {
    setCsrf,
    get: (url) => request(url, { method: 'GET' }),
    post: (url, body) => request(url, { method: 'POST', body }),
  };
})();
