import { browser } from '$app/environment';
import type { Referral } from './types';

export function useReferral() {
  const [loading, setLoading] = $state(false);
  const [error, setError] = $state('');

  async function request(method, path, body) {
    setLoading(true);
    setError('');
    try {
      const headers = { 'Content-Type': 'application/json' };
      if (auth.token) {
        headers['Authorization'] = 'Bearer ' + auth.token;
      }
      const response = await fetch(PUBLIC_API_URL + path, {
        method,
        headers,
        body: body ? JSON.stringify(body) : undefined,
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) {
        if (response.status === 401) {
          auth.clear();
          if (browser) {
            goto('/login');
          }
        }
        throw { status: response.status, ...data };
      }
      return data;
    } finally {
      setLoading(false);
    }
  }

  const api = {
    get: (path) => request('GET', path),
    post: (path, body) => request('POST', path, body),
    patch: (path, body) => request('PATCH', path, body),
    delete: (path) => request('DELETE', path),
  };

  return {
    loading,
    error,
    api,
  };
}
