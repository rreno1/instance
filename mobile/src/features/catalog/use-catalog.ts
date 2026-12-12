import { useCallback, useEffect, useRef, useState } from 'react';
import { getCatalog } from './api';
import type { Shop } from './types';

type PageState = { rows: Shop[]; cursor: number | null; loading: boolean; error: string };
const initial: PageState = { rows: [], cursor: null, loading: true, error: '' };

export function useCatalog(shopId?: number) {
  const [query, setQuery] = useState('');
  const [state, setState] = useState<PageState>(initial);
  const [retryCount, setRetryCount] = useState(0);
  const request = useRef<AbortController | null>(null);
  const currentQuery = useRef('');
  const failedCursor = useRef<number | null>(null);
  const busy = useRef(true);

  const load = useCallback(async (search: string, after: number | null) => {
    request.current?.abort();
    const controller = new AbortController();
    request.current = controller;
    busy.current = true;
    setState(previous => ({...previous, loading: true, error: ''}));
    try {
      const page = await getCatalog(search, after, controller.signal, shopId);
      if (controller.signal.aborted || currentQuery.current !== search) return;
      const next = page.shops;
      setState(previous => ({
        rows: after === null ? next : mergeShops(previous.rows, next),
        cursor: page.next_after, loading: false, error: '',
      }));
    } catch (error) {
      if (!controller.signal.aborted && currentQuery.current === search) {
        failedCursor.current = after;
        setState(previous => ({...previous, loading: false, error: error instanceof Error ? error.message : 'Unable to load market.'}));
      }
    } finally {
      if (request.current === controller && !controller.signal.aborted) busy.current = false;
    }
  }, [shopId]);

  const changeQuery = useCallback((value: string) => {
    if (currentQuery.current === value) return;
    currentQuery.current = value;
    busy.current = true;
    request.current?.abort();
    setState(initial);
    setQuery(value);
    // Also handles a rapid edit back to the previously rendered query.
    setRetryCount(count => count + 1);
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => { void load(query, null); }, query ? 250 : 0);
    return () => { clearTimeout(timer); request.current?.abort(); };
  }, [query, retryCount, load]);

  const loadMore = () => {
    if (!busy.current && state.cursor !== null && !state.error) void load(query, state.cursor);
  };
  const retry = () => {
    if (!busy.current && state.error) void load(query, failedCursor.current);
  };
  return { query, changeQuery, ...state, loadMore, retry };
}

function mergeShops(previous: Shop[], next: Shop[]): Shop[] {
  const merged = new Map(previous.map(shop => [shop.id, shop]));
  for (const shop of next) {
    const existing = merged.get(shop.id);
    merged.set(shop.id, existing ? {...shop, items: [...new Map([...existing.items, ...shop.items].map(item => [item.id, item])).values()]} : shop);
  }
  return [...merged.values()];
}
