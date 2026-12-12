import {useCallback,useEffect,useRef,useState} from 'react';
import * as SecureStore from 'expo-secure-store';
import * as Crypto from 'expo-crypto';
import AsyncStorage from '@react-native-async-storage/async-storage';
import {apiUrl} from '../../core/api/url';
import {ApiError,onUnauthorized,request} from '../../core/api/request';
import type {Basket,Pending,Profile,Session,User} from './types';

type Journal={pending:Pending;basket:Basket};
type Manifest={id:string;count:number};
const options={keychainAccessible:SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY};
async function prefix(){return 'tabo.v1.'+(await Crypto.digestStringAsync(Crypto.CryptoDigestAlgorithm.SHA256,apiUrl('/api/v1/session').origin)).slice(0,32);}
async function readManifest(key:string):Promise<Manifest|null>{
  const raw=await SecureStore.getItemAsync(key,options);
  if(!raw)return null;
  const m=JSON.parse(raw) as Manifest;
  if(!/^[0-9a-f-]{36}$/.test(m.id)||!Number.isInteger(m.count)||m.count<1||m.count>160)throw Error('Invalid order recovery record');
  return m;
}
async function readJournal(key:string):Promise<Journal|null>{
  const m=await readManifest(key);if(!m)return null;
  let raw='';
  for(let i=0;i<m.count;i++){const chunk=await SecureStore.getItemAsync(key+'.'+m.id+'.'+i,options);if(chunk===null)throw Error('Incomplete order recovery record');raw+=chunk;}
  const data=JSON.parse(raw) as Journal;
  if(!data.pending?.input?.request_id||!data.basket?.lines?.length||data.pending.input.shop_id!==data.basket.shop.id)throw Error('Invalid order recovery record');
  return data;
}
async function clearJournal(key:string){
  const m=await readManifest(key);if(!m)return;
  // Remove the manifest only after the server result is definitive.
  await SecureStore.deleteItemAsync(key,options);
  for(let i=0;i<m.count;i++)await SecureStore.deleteItemAsync(key+'.'+m.id+'.'+i,options).catch(()=>{});
}
async function writeJournal(key:string,data:Journal){
  if(await readManifest(key))throw Error('An order is already awaiting recovery');
  // Keep each native secure-store value small even with multibyte addresses.
  const chars=Array.from(JSON.stringify(data));const count=Math.ceil(chars.length/350);
  if(count<1||count>160)throw Error('Order recovery record is too large');
  const id=Crypto.randomUUID();let written=0;
  try{
    for(let i=0;i<count;i++){await SecureStore.setItemAsync(key+'.'+id+'.'+i,chars.slice(i*350,(i+1)*350).join(''),options);written++;}
    await SecureStore.setItemAsync(key,JSON.stringify({id,count}),options);
  }catch(e){for(let i=0;i<written;i++)await SecureStore.deleteItemAsync(key+'.'+id+'.'+i,options).catch(()=>{});throw e;}
}
function publicBasket(basket:Basket|null):Basket|null{
  return basket?{shop:{...basket.shop,items:[],description:null},lines:basket.lines.map(line=>({...line,product:{...line.product,description:null}}))}:null;
}
export function useCustomerState(){
  const [basket,setBasket]=useState<Basket|null>(null),[session,setSessionValue]=useState<Session|null>(null),[pending,setPending]=useState<Pending|null>(null),[ready,setReady]=useState(false),[storageError,setStorageError]=useState(''),[attempt,setAttempt]=useState(0);
  const key=useRef(''),token=useRef<string|null>(null),basketRef=useRef<Basket|null>(null),pendingRef=useRef<Pending|null>(null),queue=useRef<Promise<unknown>>(Promise.resolve()),authQueue=useRef<Promise<unknown>>(Promise.resolve());
  basketRef.current=basket;pendingRef.current=pending;
  const saveCart=useCallback((value:Basket|null)=>{
    const storageKey=key.current+'.cart';
    const task=queue.current.catch(()=>{}).then(()=>value?AsyncStorage.setItem(storageKey,JSON.stringify(publicBasket(value))):AsyncStorage.removeItem(storageKey));
    queue.current=task;return task;
  },[]);
  useEffect(()=>{
    let active=true;setReady(false);setStorageError('');
    async function restore(){
      try{
        const k=await prefix();key.current=k;
        const [journal,raw,storedToken]=await Promise.all([readJournal(k+'.pending'),AsyncStorage.getItem(k+'.cart'),SecureStore.getItemAsync(k+'.token',options)]);
        const saved=journal?.basket??(raw?JSON.parse(raw) as Basket:null);
        let current:Session|null=null;
        if(storedToken){
          try{
            const result=await request<{user:User|null}>('/api/v1/session',storedToken);
            if(result.user&&['customer','store','admin'].includes(result.user.role)&&result.user.email_verified){
              const data=result.user.role==='customer'?await request<{profile:Profile|null}>('/api/v1/customer/profile',storedToken):{profile:null};
              current={user:result.user,token:storedToken,profile:data.profile};
            }else await SecureStore.deleteItemAsync(k+'.token',options);
          }catch(e){if(e instanceof ApiError&&e.status===401)await SecureStore.deleteItemAsync(k+'.token',options);else throw e;}
        }
        if(!active)return;
        token.current=current?.token??null;setSessionValue(current);setBasket(saved);setPending(journal?.pending??null);setReady(true);
      }catch{if(active)setStorageError('Could not restore your account or cart. Check your connection and try again. Your saved data has not been discarded.');}
    }
    void restore();return()=>{active=false;};
  },[attempt]);
  const changeStoredToken=useCallback((value:string|null)=>{
    const storageKey=key.current+'.token';
    const task=authQueue.current.catch(()=>{}).then(()=>value?SecureStore.setItemAsync(storageKey,value,options):SecureStore.deleteItemAsync(storageKey,options));
    authQueue.current=task;return task;
  },[]);
  useEffect(()=>{
    onUnauthorized(expired=>{if(token.current!==expired)return;token.current=null;setSessionValue(null);void changeStoredToken(null).catch(()=>{setStorageError('Could not clear an expired session. Try again.');setReady(false);});});
    return()=>onUnauthorized(undefined);
  },[changeStoredToken]);
  useEffect(()=>{if(ready&&!pending)void saveCart(basket).catch(()=>{setStorageError('Could not save your cart on this device. Try again before continuing.');setReady(false);});},[basket,pending,ready,saveCart]);
  async function setSession(next:Session){
    if(token.current!==next.token)await changeStoredToken(next.token);
    token.current=next.token;setSessionValue(next);
  }
  async function signOut(){
    const previous=token.current;
    // Local credentials are removed even when network revocation fails; report that error.
    let failure:unknown;
    try{if(previous)await request('/api/v1/auth/logout',previous,'POST');}catch(e){if(!(e instanceof ApiError&&e.status===401))failure=e;}
    await changeStoredToken(null);
    token.current=null;setSessionValue(null);
    if(!pendingRef.current){await saveCart(null);setBasket(null);}
    if(failure)throw Error('Signed out on this device; server revocation could not be confirmed.');
  }
  async function persistPending(next:Pending|null){
    if(next){
      const current=basketRef.current;if(pendingRef.current||!current||current.shop.id!==next.input.shop_id)throw Error('Cart changed before submission');
      const snapshot=publicBasket(current)!;
      await writeJournal(key.current+'.pending',{pending:next,basket:snapshot});
      pendingRef.current=next;setPending(next);
    }else{
      await clearJournal(key.current+'.pending');pendingRef.current=null;setPending(null);
    }
  }
  async function finishOrder(){
    // Clear the ordinary cart first. Until the journal is cleared, restoration can
    // still safely retry the same server-idempotent request after a process crash.
    await saveCart(null);
    await clearJournal(key.current+'.pending');pendingRef.current=null;setPending(null);setBasket(null);
  }
  return {basket,setBasket,session,setSession,pending,persistPending,finishOrder,ready,storageError,retry:()=>setAttempt(n=>n+1),signOut};
}
