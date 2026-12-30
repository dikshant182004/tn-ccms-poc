/* Shared jQuery AJAX client: holds access token in memory ONLY. */
window.CCMS_API = (function () {
  let accessToken = null;
  let csrfToken = null;

  function readCookie(name) {
    const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : null;
  }

  async function sha256Hex(text) {
    const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
    return Array.from(new Uint8Array(buf)).map((b) => b.toString(16).padStart(2, '0')).join('');
  }

  async function request(method, url, bodyObj) {
    const headers = { Accept: 'application/json' };
    let data = undefined;

    if (accessToken) {
      headers.Authorization = 'Bearer ' + accessToken;
    }
    const activeCsrf = csrfToken || readCookie('ccms_csrf');
    if (activeCsrf && (url.endsWith('/refresh') || url.endsWith('/logout'))) {
      headers['X-CSRF-Token'] = activeCsrf;
    }
    if (bodyObj !== undefined && ['POST', 'PUT', 'PATCH'].includes(method)) {
      data = JSON.stringify(bodyObj);
      headers['Content-Type'] = 'application/json';
      headers['X-Request-Checksum'] = await sha256Hex(data);
    }

    return $.ajax({ url, method, headers, data, processData: false, contentType: false });
  }

  return {
    setSession(token, csrf) {
      accessToken = token;
      csrfToken = csrf || csrfToken;
    },
    clearSession() {
      accessToken = null;
      csrfToken = null;
    },
    getToken() {
      return accessToken;
    },
    get(url) {
      return request('GET', url);
    },
    post(url, body) {
      return request('POST', url, body || {});
    },
    async refresh() {
      const res = await request('POST', '/api/auth/refresh', {});
      accessToken = res.access_token;
      csrfToken = res.csrf_token;
      return res;
    },
  };
})();
