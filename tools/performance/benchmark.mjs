import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {randomUUID} from 'node:crypto';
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
const actor = {};
actor.admin = await login(1,'admin');
actor.seller = await login(2,'store');
actor.buyers = [];
for(let i=1202;i<1206;i++)actor.buyers.push(await login(i,'customer'));

const dashboard=await request('/api/v1/admin/dashboard',{headers:actor.admin});
assert.equal(dashboard.status,200);
assert.equal(JSON.parse(dashboard.data).customers,98799);
assert.equal(JSON.parse(dashboard.data).orders,120000);
const sample = await request('/api/v1/catalog');
assert.equal(sample.status,200);
const productCount=JSON.parse(sample.data).shops.reduce((n,s)=>n+s.items.length,0);
assert(variant==='optimized'?productCount===30:productCount>25000);
if(variant==='optimized')assert.equal(sample.headers.getSetCookie().length,0);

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
const generic = await stage('catalog-serial',1,8,()=>request('/api/v1/catalog'));
const busy = await stage('catalog-concurrent',8,16,()=>request('/api/v1/catalog'));
const spike = await stage('catalog-short-burst',24,24,()=>request('/api/v1/catalog'));
assert([...generic,...busy,...spike].every(x=>x.status===200));
for(const [name,path,auth] of [['buyer-orders','/api/v1/orders',actor.buyers[0]],
  ['seller-orders','/api/v1/seller/orders',actor.seller],['admin-exact-user','/api/v1/admin/users?q=fixture-100000%40example.test',actor.admin],
  ['admin-dashboard','/api/v1/admin/dashboard',actor.admin]]) {
  const list=await stage(name,4,8,()=>request(path,{headers:auth}));
  assert(list.every(x=>x.status===200));
}
if(variant==='optimized'){
  const searches=await stage('catalog-search',8,16,()=>request('/api/v1/catalog?q=featured&mode=delivery'));
  const lookups=await stage('cart-validation',8,16,()=>request('/api/v1/catalog/cart?shop_id=1&items%5B%5D=1&items%5B%5D=2'));
  assert(searches.every(x=>x.status===200&&JSON.parse(x.data).shops.length));
  assert(lookups.every(x=>x.status===200&&JSON.parse(x.data).shops[0].items.length===2));
}
const payloads=Array.from({length:8},()=>({
  shop_id:1,method:'pickup',payment_method:'cash',items:[{id:1,quantity:2}],
  phone:'09123456789',request_id:randomUUID(),
}));
const writes=await stage('cash-checkout',4,8,i=>request('/api/v1/orders',{headers:actor.buyers[i%4],body:payloads[i]}));
assert(writes.every(x=>x.status===201),'Expected every test order to commit');
assert(writes.every(x=>JSON.parse(x.data).total_cents===8850));
const repeat=await request('/api/v1/orders',{headers:actor.buyers[0],body:payloads[0]});
assert.equal(repeat.status,200);
assert(writes.some(x=>JSON.parse(x.data).id===JSON.parse(repeat.data).id));
const after=await request('/api/v1/admin/dashboard',{headers:actor.admin});
assert.equal(after.status,200);
assert.equal(JSON.parse(after.data).orders,120000+writes.filter(x=>x.status===201).length);
console.log(JSON.stringify({variant,database_accounts:98799+1200+1,products_on_first_catalog:productCount,initial_orders:120000,
  orders_written:writes.filter(x=>x.status===201).length,expected_hash_and_duplicate_behavior:writes.every(x=>x.status===201)}));
