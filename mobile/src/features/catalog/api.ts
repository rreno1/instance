import { apiUrl } from '../../core/api/url';
import type { CatalogPage } from './types';

export async function getCatalog(query: string, after: number | null, signal: AbortSignal, shopId?: number): Promise<CatalogPage> {
  const url = apiUrl('/api/v1/catalog');
  if (shopId === undefined) url.searchParams.set('view', 'stores');
  else url.searchParams.set('shop_id', String(shopId));
  if (query.trim()) url.searchParams.set('q', query.trim().slice(0, 80));
  if (after !== null) url.searchParams.set('after', String(after));
  const controller=new AbortController();
  const cancel=()=>controller.abort();
  if(signal.aborted)cancel();else signal.addEventListener('abort',cancel,{once:true});
  const timer=setTimeout(cancel,20000);
  try {
  const response = await fetch(url.toString(), {signal:controller.signal, headers: {Accept: 'application/json'}});
  if (!response.ok) throw new Error('Could not load the market. Please try again.');
  const page = await response.json() as CatalogPage;
  if (!page || !Array.isArray(page.shops) || page.shops.some(shop => !shop || !Array.isArray(shop.items)) ||
      (page.next_after !== null && (!Number.isSafeInteger(page.next_after) || page.next_after <= (after ?? 0)))) {
    throw new Error('Could not read the market response.');
  }
  return page;
  } finally {clearTimeout(timer);signal.removeEventListener('abort',cancel);}
}
