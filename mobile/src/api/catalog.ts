export type Product = {id:number;shop_id:number;name:string;description:string|null;price_cents:number};
export type Shop = {id:number;name:string;description:string|null;offers_pickup:boolean;offers_delivery:boolean;items:Product[]};
export type CatalogPage = {shops:Shop[];next_after:number|null};

export async function getCatalog(query:string, after:number|null, signal:AbortSignal):Promise<CatalogPage> {
  const origin = process.env.EXPO_PUBLIC_API_ORIGIN?.trim();
  if (!origin) throw new Error('The Tabo server has not been configured.');
  const base = new URL(origin);
  if (base.protocol !== 'https:' || base.username || base.password || base.pathname !== '/' || base.search || base.hash) {
    throw new Error('Configure a valid HTTPS server origin.');
  }
  const url = new URL('/api/v1/catalog',base);
  if(query.trim()) url.searchParams.set('q',query.trim().slice(0,80));
  if(after!==null) url.searchParams.set('after',String(after));
  const response = await fetch(url.toString(),{signal,headers:{Accept:'application/json'}});
  if(!response.ok) throw new Error('Could not load the market. Please try again.');
  const page:CatalogPage = await response.json();
  if(!Array.isArray(page.shops) || (page.next_after !== null && (!Number.isSafeInteger(page.next_after) || page.next_after <= (after ?? 0)))) {
    throw new Error('Could not read the market response.');
  }
  return page;
}
