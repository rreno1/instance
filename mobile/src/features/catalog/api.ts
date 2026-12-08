import { apiUrl } from '../../core/api/url';
import type { CatalogPage } from './types';

export async function getCatalog(query: string, after: number | null, signal: AbortSignal): Promise<CatalogPage> {
  const url = apiUrl('/api/v1/catalog');
  if (query.trim()) url.searchParams.set('q', query.trim().slice(0, 80));
  if (after !== null) url.searchParams.set('after', String(after));
  const response = await fetch(url.toString(), {signal, headers: {Accept: 'application/json'}});
  if (!response.ok) throw new Error('Could not load the market. Please try again.');
  const page = await response.json() as CatalogPage;
  if (!page || !Array.isArray(page.shops) || page.shops.some(shop => !shop || !Array.isArray(shop.items)) ||
      (page.next_after !== null && (!Number.isSafeInteger(page.next_after) || page.next_after <= (after ?? 0)))) {
    throw new Error('Could not read the market response.');
  }
  return page;
}
