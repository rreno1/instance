import {apiUrl} from './url';

export class ApiError extends Error {
  constructor(message:string, readonly status:number,readonly code?:string) {super(message);}
}
let unauthorized:((token:string)=>void)|undefined;
export function onUnauthorized(callback:((token:string)=>void)|undefined){unauthorized=callback;}
export async function request<T>(path:string, token?:string, method='GET', body?:unknown):Promise<T> {
  const abort = new AbortController();
  const multipart=body instanceof FormData;
  const timer = setTimeout(()=>abort.abort(), multipart?90000:20000);
  try {
    const response = await fetch(apiUrl(path).toString(), {method,signal:abort.signal,headers:{
      Accept:'application/json', ...(token ? {Authorization:'Bearer '+token}:{}),
      ...(body === undefined || multipart ? {} : {'Content-Type':'application/json'}),
    },...(body === undefined ? {} : {body:multipart?body:JSON.stringify(body)})});
    if(response.status===204) return undefined as T;
    const data = await response.json().catch(()=>null);
    if (!response.ok) {
      if(response.status===401&&token)unauthorized?.(token);
      const first = data?.errors ? Object.values(data.errors)[0] : null;
      throw new ApiError(Array.isArray(first) && typeof first[0]==='string' ? first[0] : typeof data?.message==='string' && response.status<500 ? data.message : 'Request failed. Please try again.',response.status,typeof data?.code==='string'?data.code:undefined);
    }
    if (!data) throw new Error('The server response was incomplete. Please retry.');
    return data as T;
  } finally {clearTimeout(timer);}
}
export const message = (e:unknown) => e instanceof ApiError ? e.message : 'Could not reach the server. Please try again.';
