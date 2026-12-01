import axios from 'axios';

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL,
  headers: {
    Accept: 'application/json',
  },
  withCredentials: true,
});

export function getBackendOrigin(): string {
  const configured = import.meta.env.VITE_AUTH_REFRESH_ORIGIN as string | undefined
  if (configured) return configured.replace(/\/$/, '')

  try {
    const url = new URL(import.meta.env.VITE_API_URL)
    return `${url.protocol}//${url.host}`
  } catch {
    return window.location.origin
  }
}

export async function getPing(): Promise<unknown> {
  const response = await api.get('/ping');
  return response.data;
}
