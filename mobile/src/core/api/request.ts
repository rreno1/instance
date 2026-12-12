import {apiUrl} from './url';

export class ApiError extends Error {
  constructor(message:string, readonly status:number) {super(message);}
}
export async function request<T>(path:string, token?:string, method='GET', body?:unknown):Promise<T> {
  const abort = new AbortController();
  const timer = setTimeout(()=>abort.abort(), 20000);
  try {
    const response = await fetch(apiUrl(path).toString(), {method,signal:abort.signal,headers:{
      Accept:'application/json', ...(token ? {Authorization:'Bearer '+token}:{}),
      ...(body === undefined ? {} : {'Content-Type':'application/json'}),
    },...(body === undefined ? {} : {body:JSON.stringify(body)})});
    if(response.status===204) return undefined as T;
    const data = await response.json().catch(()=>null);
    if (!response.ok) {
      const first = data?.errors ? Object.values(data.errors)[0] : null;
      throw new ApiError(Array.isArray(first) && typeof first[0]==='string' ? first[0] : typeof data?.message==='string' && response.status<500 ? data.message : 'Request failed. Please try again.',response.status);
    }
    if (!data) throw new Error('The server response was incomplete. Please retry.');
    return data as T;
  } finally {clearTimeout(timer);}
}
export const message = (e:unknown) => e instanceof ApiError ? e.message : 'Could not reach the server. Please try again.';
