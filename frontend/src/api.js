// Small helper around fetch() for talking to the Laravel API.
// It adds the JWT token to every request and refreshes it when it expires.

const BASE_URL = import.meta.env.VITE_API_URL || '/api';

export function getToken() {
  return localStorage.getItem('token');
}

export function setToken(token) {
  if (token) {
    localStorage.setItem('token', token);
  } else {
    localStorage.removeItem('token');
  }
}

function send(path, options) {
  const headers = {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  };

  const token = getToken();
  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }

  return fetch(BASE_URL + path, {
    method: options.method || 'GET',
    headers,
    body: options.body ? JSON.stringify(options.body) : undefined,
  });
}

// If several requests fail at the same time, only refresh once and let
// them all wait for the same result.
let refreshing = null;

function refreshToken() {
  if (!refreshing) {
    refreshing = send('/auth/refresh', { method: 'POST' })
      .then(async (res) => {
        if (!res.ok) return false;
        const data = await res.json();
        setToken(data.access_token);
        return true;
      })
      .catch(() => false)
      .finally(() => {
        refreshing = null;
      });
  }
  return refreshing;
}

// Usage: await api('/tasks')  or  await api('/tasks', { method: 'POST', body: {...} })
// Throws an Error with .status and .errors (field errors from Laravel) when it fails.
export async function api(path, options = {}) {
  const isAuthCall = ['/auth/login', '/auth/register', '/auth/refresh'].includes(path);

  let res = await send(path, options);

  // Token expired? Get a new one and try the same request again.
  if (res.status === 401 && !isAuthCall && getToken()) {
    const ok = await refreshToken();
    if (ok) {
      res = await send(path, options);
    }
  }

  // Still not logged in: clear the token and go to the login page
  if (res.status === 401 && !isAuthCall) {
    setToken(null);
    if (window.location.pathname !== '/login') {
      window.location.href = '/login';
    }
  }

  // 204 No Content (e.g. after delete) has no body
  if (res.status === 204) {
    return null;
  }

  const data = await res.json().catch(() => ({}));

  if (!res.ok) {
    const error = new Error(data.message || 'Something went wrong.');
    error.status = res.status;
    error.errors = data.errors || {};
    throw error;
  }

  return data;
}
