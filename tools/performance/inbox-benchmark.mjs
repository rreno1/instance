import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {performance} from 'node:perf_hooks';

const [address, variant, loginFile] = process.argv.slice(2);
const base = new URL(address ?? 'http://127.0.0.1:8112');
assert.equal(base.protocol, 'http:');
assert.equal(base.hostname, '127.0.0.1', 'Only for a local isolated fixture, not public or staging traffic');
assert(!base.username && !base.password);
assert(['baseline', 'optimized'].includes(variant));
const password = (await readFile(loginFile, 'utf8')).trim();
assert(/^[0-9a-f]{32}$/.test(password), 'Use a randomly generated fixture-only password.');

async function request(path, options = {}) {
  const headers = {accept:'application/json', ...options.headers};
  if (options.body) headers['content-type'] = 'application/json';
  const begin = performance.now();
  const response = await fetch(new URL(path, base), {
    method:options.body ? 'POST' : 'GET', headers, redirect:'manual',
    signal:AbortSignal.timeout(15000), body:options.body && JSON.stringify(options.body),
  });
  const data = await response.text();
  return {elapsed:performance.now()-begin,status:response.status,bytes:Buffer.byteLength(data),data,headers:response.headers};
}
function absorb(jar, res) {
  for(const raw of res.headers.getSetCookie()){
    const part=raw.split(';',1)[0], sep=part.indexOf('=');
    if(sep>0)jar.set(part.slice(0,sep),part.slice(sep+1));
  }
}
async function login(id, role) {
  const mail = `fixture-${String(id).padStart(6,'0')}@example.test`;
  const jar = new Map();
  const cookie = () => [...jar].map(([k,v])=>k+'='+v).join('; ');
  let r = await request('/api/v1/csrf-token');
  assert.equal(r.status,200);absorb(jar,r);
  r = await request('/api/v1/auth/login',{body:{email:mail,password},headers:{cookie:cookie(),'x-csrf-token':JSON.parse(r.data).token}});
  assert.equal(r.status,200);assert.equal(JSON.parse(r.data).user.role,role);absorb(jar,r);
  r = await request('/api/v1/csrf-token',{headers:{cookie:cookie()}});
  assert.equal(r.status,200);absorb(jar,r);
  return {cookie:cookie(),'x-csrf-token':JSON.parse(r.data).token};
}
function quantile(a,p){ const x=[...a].sort((a,b)=>a-b);return x[Math.ceil(x.length*p)-1];}
async function stage(label,c,n,fn){
  let cursor=0; const results=[];const t=performance.now();
  await Promise.all(Array.from({length:c},async()=>{
    while(cursor<n){
      const i=cursor++;
      try{results.push(await fn(i));}catch(e){results.push({status:0,elapsed:15000,bytes:0});}
    }
  }));
  const ok=results.filter(x=>x.status>=200&&x.status<300);
  const counts=Object.fromEntries([...new Set(results.map(x=>x.status))].map(s=>[s,results.filter(x=>x.status===s).length]));
  const dt=(performance.now()-t)/1000;
  const p=(q)=>ok.length?Number(quantile(ok.map(x=>x.elapsed),q).toFixed(2)):null;
  console.log(JSON.stringify({variant,label,concurrency:c,requests:n,success:ok.length,statuses:counts,
    rps:Number((ok.length/dt).toFixed(2)),p50_ms:p(.50),p95_ms:p(.95),p99_ms:p(.99),
    median_bytes:ok.length?quantile(ok.map(x=>x.bytes),.50):null}));
  return results;
}
const seller = await login(2, 'store');
const customer = await login(3602, 'customer');
const inbox = '/api/v1/messages';
const read = (path = inbox, headers = seller) => request(path, {headers});
const sample = await read();
assert.equal(sample.status, 200);
const first = JSON.parse(sample.data);
const ids = first.threads.slice(0,30).map(t=>t.order_id);
assert.equal(ids.length,30);
assert.equal(ids[0],360000);
assert(first.threads.slice(0,30).every(t=>t.unread_count===2));
if (variant === 'optimized') {
  assert.equal(first.threads.length,30);
  assert(first.next_before);
  const next = await read(inbox+'?before='+first.next_before);
  assert.equal(next.status,200);
  const nextThreads = JSON.parse(next.data).threads;
  assert.equal(nextThreads.length,30);
  assert(nextThreads.every(t=>!ids.includes(t.order_id)&&t.last_message_id<first.next_before));
}
const thread = '/api/v1/orders/360000/messages';
const detail = await read(thread);
assert.equal(detail.status,200);
assert.equal(JSON.parse(detail.data).messages.length,3);
const forbidden = await read('/api/v1/orders/359995/messages',customer);
assert.equal(forbidden.status,404);
console.log(JSON.stringify({variant,first_ids:ids,next_cursor:first.next_before??null,threads:first.threads.length}));
const results = [
  ...await stage('seller-inbox-serial',1,8,()=>read()),
  ...await stage('seller-inbox-burst',16,32,()=>read()),
  ...await stage('seller-thread',8,16,()=>read(thread)),
];
assert(results.every(r=>r.status===200));
