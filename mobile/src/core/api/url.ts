/** The API origin is public configuration, never a credential. */
export function apiUrl(path: string): URL {
  const origin = process.env.EXPO_PUBLIC_API_ORIGIN?.trim();
  if (!origin) throw new Error('The Tabo server has not been configured.');
  const base = new URL(origin);
  if (base.protocol !== 'https:' || base.username || base.password || base.pathname !== '/' || base.search || base.hash) {
    throw new Error('Configure a valid HTTPS server origin.');
  }
  if (!path.startsWith('/api/v1/') || path.startsWith('//')) {
    throw new Error('Invalid API endpoint.');
  }
  const url = new URL(path, base);
  if (url.origin !== base.origin || !url.pathname.startsWith('/api/v1/')) throw new Error('Invalid API endpoint.');
  return url;
}
