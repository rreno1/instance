import React, {useEffect, useRef, useState} from 'react';
import {ActivityIndicator, Alert, BackHandler, FlatList, Image, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View, useWindowDimensions} from 'react-native';
import {Ionicons} from '@expo/vector-icons';
import * as Crypto from 'expo-crypto';
import {apiUrl} from '../../core/api/url';
import {formatMoney} from '../../core/format/money';
import {colors as c} from '../../core/theme/colors';
import {useCatalog} from './use-catalog';
import type {Product, Shop} from './types';

type IconName = React.ComponentProps<typeof Ionicons>['name'];
type Tab = 'Explore' | 'Orders' | 'Messages' | 'Account';
type Line = {product:Product;quantity:number};
type Basket = {shop:Shop;lines:Line[]};
type Payment = 'cash'|'e_wallet';
type Method = 'pickup'|'delivery';
type User = {id:number;name:string;email:string;role:string;onboarding_complete:boolean};
type Profile = {name:string;phone:string;address:string|null;payment_preference:Payment};
type Session = {user:User;token:string;profile:Profile|null};
type OrderInput = {shop_id:number;items:{id:number;quantity:number}[];method:Method;payment_method:Payment;phone:string;delivery_address?:string;expected_total_cents:number;request_id:string};
type Pending = {input:OrderInput;userId:number};
class ApiError extends Error {
  constructor(message:string, readonly status:number) {super(message);}
}
async function request<T>(path:string, token?:string, method='GET', body?:unknown):Promise<T> {
  const abort = new AbortController();
  const timer = setTimeout(()=>abort.abort(), 20000);
  try {
    const response = await fetch(apiUrl(path).toString(), {method,signal:abort.signal,headers:{
      Accept:'application/json', ...(token ? {Authorization:'Bearer '+token}:{}),
      ...(body === undefined ? {} : {'Content-Type':'application/json'}),
    },...(body === undefined ? {} : {body:JSON.stringify(body)})});
    const data = await response.json().catch(()=>null);
    if (!response.ok) {
      const first = data?.errors ? Object.values(data.errors)[0] : null;
      throw new ApiError(Array.isArray(first) && typeof first[0]==='string' ? first[0] : typeof data?.message==='string' && response.status<500 ? data.message : 'Request failed. Please try again.',response.status);
    }
    if (!data) throw new Error('The server response was incomplete. Please retry.');
    return data as T;
  } finally {clearTimeout(timer);}
}
const message = (e:unknown) => e instanceof ApiError ? e.message : 'Could not reach the server. Please try again.';
const subtotal = (basket:Basket|null) => basket?.lines.reduce((n,l)=>n+l.product.price_cents*l.quantity,0) ?? 0;
const count = (basket:Basket|null) => basket?.lines.reduce((n,l)=>n+l.quantity,0) ?? 0;
const fulfillment = (shop:Shop) => [shop.offers_pickup?'Pickup':null,shop.offers_delivery?'Delivery':null].filter(Boolean).join(' & ');
const tabs:{name:Tab;icon:IconName}[] = [{name:'Explore',icon:'compass-outline'},{name:'Orders',icon:'receipt-outline'},{name:'Messages',icon:'chatbubble-outline'},{name:'Account',icon:'person-outline'}];
function Icon({name,size=22,color=c.brand}:{name:IconName;size?:number;color?:string}) {
  return <Ionicons name={name} size={size} color={color}/>;
}
function IconButton({name,label,onPress,disabled=false}:{name:IconName;label:string;onPress:()=>void;disabled?:boolean}) {
  return <Pressable accessibilityRole="button" accessibilityLabel={label} accessibilityState={{disabled}} disabled={disabled} onPress={onPress} style={[s.iconButton,disabled&&s.disabled]}><Icon name={name} color={name==='arrow-back'||name==='bag-outline'?c.text:c.brand}/></Pressable>;
}
function Primary({label,onPress,disabled=false}:{label:string;onPress:()=>void;disabled?:boolean}) {
  return <Pressable accessibilityRole="button" accessibilityState={{disabled}} disabled={disabled} onPress={onPress} style={[s.primary,disabled&&s.disabled]}><Text style={s.primaryText}>{label}</Text></Pressable>;
}
function Picture({path,cover=false,icon='restaurant-outline'}:{path?:string|null;cover?:boolean;icon?:IconName}) {
  const [failed,setFailed]=useState(false);
  useEffect(()=>setFailed(false),[path]);
  let uri:string|undefined;
  try {if(path?.startsWith('/api/v1/store-images/')) uri=apiUrl(path).toString();} catch {}
  return <View style={cover?s.cover:s.thumb}><Icon name={icon} size={cover?32:25} color="#829287"/>{uri&&!failed&&<Image source={{uri}} onError={()=>setFailed(true)} style={StyleSheet.absoluteFillObject} resizeMode="cover" accessible={false}/>}</View>;
}
function Search({value,onChange}:{value:string;onChange:(v:string)=>void}) {
  return <View style={s.search}><Icon name="search-outline" color={c.muted} size={20}/><TextInput accessibilityLabel="Search stores or food" placeholder="Search stores or food" placeholderTextColor={c.muted} style={s.searchInput} value={value} onChangeText={onChange} maxLength={80} returnKeyType="search"/></View>;
}
function Feedback({loading,error,retry,more,loadMore}:{loading:boolean;error:string;retry:()=>void;more:boolean;loadMore:()=>void}) {
  return <View style={s.feedback}>{loading&&<ActivityIndicator color={c.brand}/>}
    {!!error&&<><Text accessibilityRole="alert" style={s.muted}>{error}</Text><Primary label="Try again" onPress={retry}/></>}
    {!loading&&!error&&more&&<Pressable onPress={loadMore} style={s.linkButton}><Text style={s.link}>Load more</Text></Pressable>}
  </View>;
}
function Explore({openStore,openCart,items}:{openStore:(shop:Shop)=>void;openCart:()=>void;items:number}) {
  const catalog=useCatalog();
  const {width}=useWindowDimensions();
  const bannerWidth=Math.min(320,Math.max(220,width-76));
  return <View style={s.fill}>
    <View style={s.header}><Text style={s.brand}>tabo.</Text><IconButton name="bag-outline" label={'Cart, '+items+' items'} onPress={openCart}/></View>
    <FlatList style={s.fill} data={catalog.rows} keyExtractor={shop=>String(shop.id)} contentContainerStyle={s.list} keyboardShouldPersistTaps="handled"
      ListHeaderComponent={<View style={s.section}>{!catalog.query.trim()&&<ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={s.banners}>
        <View style={[s.banner,{width:bannerWidth}]}><View style={s.fill}><Text style={s.bannerTitle}>Shop local. Eat local.</Text><Text style={s.muted}>Your neighborhood favorites.</Text></View><Icon name="bag-handle-outline" size={46}/></View>
        {catalog.rows.slice(0,4).map(shop=><Pressable key={shop.id} accessibilityRole="button" accessibilityLabel={'Open featured store '+shop.name} onPress={()=>openStore(shop)} style={[s.banner,{width:bannerWidth}]}><View style={s.fill}><Text style={s.muted}>Featured store</Text><Text style={s.bannerTitle} numberOfLines={2}>{shop.name}</Text><Text style={s.link}>View store</Text></View><Picture path={shop.profile_image_url} icon="storefront-outline"/></Pressable>)}
      </ScrollView>}<Text style={s.heading}>Explore</Text></View>}
      renderItem={({item:shop})=><Pressable accessibilityRole="button" accessibilityLabel={'Open '+shop.name} onPress={()=>openStore(shop)} style={s.item}>
        <Picture path={shop.profile_image_url} icon="storefront-outline"/><View style={s.fill}><Text style={s.itemTitle}>{shop.name}</Text>{!!shop.description&&<Text numberOfLines={1} style={s.muted}>{shop.description}</Text>}<Text style={s.open}>Open</Text></View><Icon name="chevron-forward" color={c.muted} size={18}/>
      </Pressable>}
      ListEmptyComponent={!catalog.loading&&!catalog.error?<Text style={s.muted}>No available stores found.</Text>:null}
      ListFooterComponent={<Feedback loading={catalog.loading} error={catalog.error} retry={catalog.retry} more={catalog.cursor!==null} loadMore={catalog.loadMore}/>}/>
    <View style={s.bottom}><Search value={catalog.query} onChange={catalog.changeQuery}/></View>
  </View>;
}
function Quantity({quantity,onChange,name,disabled=false}:{quantity:number;onChange:(n:number)=>void;name:string;disabled?:boolean}) {
  return <View style={s.row}>{quantity>0&&<><IconButton name="remove" label={'Remove one '+name} onPress={()=>onChange(quantity-1)} disabled={disabled}/><Text style={s.quantity}>{quantity}</Text></>}<IconButton name="add" label={'Add one '+name} onPress={()=>onChange(quantity+1)} disabled={disabled||quantity>=25}/></View>;
}
function StoreMenu({shop,basket,change,back,openCart,locked}:{shop:Shop;basket:Basket|null;change:(shop:Shop,p:Product,n:number)=>void;back:()=>void;openCart:()=>void;locked:boolean}) {
  const catalog=useCatalog(shop.id);
  const current=catalog.rows.find(x=>x.id===shop.id);
  const shown=current??shop;
  const lines=basket?.shop.id===shop.id?basket.lines:[];
  return <View style={s.fill}>
    <View style={s.header}><IconButton name="arrow-back" label="Back to explore" onPress={back}/><IconButton name="bag-outline" label="Cart" onPress={openCart}/></View>
    <FlatList style={s.fill} data={current?.items??[]} keyExtractor={p=>String(p.id)} contentContainerStyle={s.list}
      ListHeaderComponent={<View style={s.section}><Picture path={shown.cover_image_url} cover icon="storefront-outline"/><Text style={s.heading}>{shown.name}</Text>{!!shown.description&&<Text style={s.muted}>{shown.description}</Text>}<Text style={s.open}>{current?'Open':catalog.loading?'Checking availability…':'Unavailable'} · {fulfillment(shown)}</Text><View style={s.divider}/><Text style={s.heading}>Menu</Text></View>}
      renderItem={({item:p})=><View style={s.item}><Picture/><View style={s.fill}><Text style={s.itemTitle}>{p.name}</Text>{!!p.description&&<Text style={s.muted}>{p.description}</Text>}<Text style={s.price}>{formatMoney(p.price_cents)}</Text></View><Quantity name={p.name} quantity={lines.find(l=>l.product.id===p.id)?.quantity??0} onChange={n=>change(shown,p,n)} disabled={locked}/></View>}
      ListEmptyComponent={!catalog.loading&&!catalog.error?<Text style={s.muted}>No available products at this store.</Text>:null}
      ListFooterComponent={<Feedback loading={catalog.loading} error={catalog.error} retry={catalog.retry} more={catalog.cursor!==null} loadMore={catalog.loadMore}/>}/>
    {basket&&<View style={s.bottom}><Pressable accessibilityRole="button" onPress={openCart} style={[s.primary,s.cartBar]}><Icon name="bag-outline" color="#fff"/><Text style={[s.primaryText,s.fill]}>View cart · {count(basket)} {count(basket)===1?'item':'items'}</Text><Text style={s.primaryText}>{formatMoney(subtotal(basket))}</Text></Pressable></View>}
  </View>;
}
function Field({label,value,onChange,placeholder,secret=false,phone=false,email=false}:{label:string;value:string;onChange:(v:string)=>void;placeholder?:string;secret?:boolean;phone?:boolean;email?:boolean}) {
  return <View style={s.sectionSmall}><Text style={s.label}>{label}</Text><TextInput accessibilityLabel={label} style={s.input} value={value} onChangeText={onChange} placeholder={placeholder} placeholderTextColor={c.muted} secureTextEntry={secret} keyboardType={phone?'phone-pad':email?'email-address':'default'} autoCapitalize={email||secret?'none':'sentences'} autoCorrect={!email&&!secret}/></View>;
}
function Choice({label,icon,selected,onPress,disabled=false}:{label:string;icon:IconName;selected:boolean;onPress:()=>void;disabled?:boolean}) {
  return <Pressable accessibilityRole="radio" accessibilityState={{selected,disabled}} disabled={disabled} onPress={onPress} style={[s.choice,selected&&s.selected,disabled&&s.disabled]}><Icon name={icon} color={selected?c.brand:c.muted}/><Text style={selected?s.link:s.label}>{label}</Text></Pressable>;
}
function Cart({basket,change,back,more,session,signIn,updateSession,onSuccess,replaceBasket,pending,setPending,busy,setBusy}:{basket:Basket|null;change:(shop:Shop,p:Product,n:number)=>void;back:()=>void;more:(shop:Shop)=>void;session:Session|null;signIn:()=>void;updateSession:(s:Session)=>void;onSuccess:()=>void;replaceBasket:(b:Basket|null)=>void;pending:Pending|null;setPending:(p:Pending|null)=>void;busy:boolean;setBusy:(b:boolean)=>void}) {
  const [method,setMethod]=useState<Method>(basket?.shop.offers_pickup?'pickup':'delivery');
  const [payment,setPayment]=useState<Payment>('cash');
  const [phone,setPhone]=useState(session?.profile?.phone??'');
  const [address,setAddress]=useState(session?.profile?.address??'');
  const [error,setError]=useState('');
  const gate=useRef(false);
  const locked=busy||!!pending;
  const displayedMethod=pending?.input.method??method, displayedPayment=pending?.input.payment_method??payment;
  const fee=displayedMethod==='delivery'?(basket?.shop.delivery_fee_cents??0):0;
  const total=subtotal(basket)+fee;
  async function place() {
    if(!basket||gate.current||!basket.lines.length)return;
    if(!session){signIn();return;}
    if(!pending&&payment==='e_wallet'){setError('Wallet payment reporting is not available in this preview. Choose cash.');return;}
    if(pending&&pending.userId!==session.user.id){setError('Sign in with the account that submitted this order before retrying.');return;}
    if(!pending&&(phone.replace(/\D/g,'').length<7||(method==='delivery'&&address.trim().length<8))){setError('Enter a valid contact number and delivery address if required.');return;}
    gate.current=true;setBusy(true);setError('');
    let submission=pending;
    try {
      if(!submission){
        const url=apiUrl('/api/v1/catalog/cart');
        url.searchParams.set('shop_id',String(basket.shop.id));
        basket.lines.forEach(l=>url.searchParams.append('items[]',String(l.product.id)));
        const fresh=await request<{shops:Shop[]}>(url.pathname+url.search);
        const shop=fresh.shops.find(x=>x.id===basket.shop.id);
        const lines=basket.lines.flatMap(l=>{const p=shop?.items.find(x=>x.id===l.product.id);return p?[{product:p,quantity:l.quantity}]:[];});
        const changed=!shop||lines.length!==basket.lines.length||lines.some((l,i)=>l.product.price_cents!==basket.lines[i].product.price_cents)||shop.delivery_fee_cents!==basket.shop.delivery_fee_cents||shop.offers_pickup!==basket.shop.offers_pickup||shop.offers_delivery!==basket.shop.offers_delivery||shop.supports_wallet!==basket.shop.supports_wallet;
        if(changed){replaceBasket(shop&&lines.length?{shop,lines}:null);if(shop){setMethod(shop.offers_pickup?'pickup':'delivery');if(!shop.supports_wallet)setPayment('cash');}setError('Store availability or prices changed. Review your updated cart.');return;}
        if(!session.profile){
          const result=await request<{profile:Profile}>('/api/v1/customer/profile',session.token,'PUT',{name:session.user.name,phone:phone.trim(),address:address.trim()||null,payment_preference:payment});
          updateSession({...session,profile:result.profile});
        }
        submission={userId:session.user.id,input:{shop_id:basket.shop.id,items:basket.lines.map(l=>({id:l.product.id,quantity:l.quantity})),method,payment_method:payment,phone:phone.trim(),...(method==='delivery'?{delivery_address:address.trim()}:{}),expected_total_cents:total,request_id:Crypto.randomUUID()}};
        setPending(submission);
      }
      await request('/api/v1/orders',session.token,'POST',submission.input);
      setPending(null);onSuccess();
    }catch(e){
      if(e instanceof ApiError&&[400,403,404,409,422].includes(e.status)){if(!pending)setPending(null);}
      if(e instanceof ApiError&&e.status===401){setError('Your session expired. Sign in again and retry the same order.');return;}
      setError(submission&&(!(e instanceof ApiError)||e.status>=500||e.status===429||!!pending)?'Order outcome is not confirmed. Retry the same order without changing your cart. '+message(e):message(e));
    }finally{gate.current=false;setBusy(false);}
  }
  return <KeyboardAvoidingView behavior={Platform.OS==='ios'?'padding':undefined} style={s.fill}>
    <View style={[s.header,s.headerLeft]}><IconButton name="arrow-back" label="Back" onPress={back} disabled={busy}/><Text style={s.heading}>Cart</Text></View>
    <ScrollView style={s.fill} contentContainerStyle={s.list} keyboardShouldPersistTaps="handled">
      {!basket?<><Text style={s.muted}>Your cart is empty.</Text>{!!error&&<Text style={s.muted}>{error}</Text>}<Primary label="Explore stores" onPress={back}/></>:<>
        <Text style={s.heading}>{basket.shop.name}</Text>
        {basket.lines.map(l=><View key={l.product.id} style={s.item}><Picture/><View style={s.fill}><Text style={s.itemTitle}>{l.product.name}</Text><Text style={s.price}>{formatMoney(l.product.price_cents)}</Text></View><Quantity name={l.product.name} quantity={l.quantity} onChange={n=>change(basket.shop,l.product,n)} disabled={locked}/></View>)}
        {!locked&&<Pressable onPress={()=>more(basket.shop)} style={s.linkButton}><Text style={s.link}>+ Add more items</Text></Pressable>}
        <View style={s.divider}/><Text style={s.label}>Fulfillment</Text>
        <View style={s.row}><Choice label="Pickup" icon="bag-handle-outline" selected={displayedMethod==='pickup'} disabled={locked||!basket.shop.offers_pickup} onPress={()=>setMethod('pickup')}/><Choice label="Delivery" icon="bicycle-outline" selected={displayedMethod==='delivery'} disabled={locked||!basket.shop.offers_delivery} onPress={()=>setMethod('delivery')}/></View>
        <Text style={s.label}>Payment method</Text>
        <View style={s.row}><Choice label="Cash" icon="cash-outline" selected={displayedPayment==='cash'} disabled={locked} onPress={()=>setPayment('cash')}/>{basket.shop.supports_wallet&&<Choice label="E-wallet" icon="wallet-outline" selected={displayedPayment==='e_wallet'} disabled={locked} onPress={()=>setPayment('e_wallet')}/>}</View>
        {displayedPayment==='e_wallet'&&<Text style={s.muted}>Wallet payment reporting is not available in this preview. Choose cash to place your order.</Text>}
        {session&&!pending&&<><Field label="Contact number" value={phone} onChange={setPhone} phone placeholder="09…"/>{method==='delivery'&&<Field label="Delivery address" value={address} onChange={setAddress}/>}</>}
        <View style={s.divider}/><View style={s.between}><Text style={s.muted}>Subtotal</Text><Text style={s.price}>{formatMoney(subtotal(basket))}</Text></View>
        {displayedMethod==='delivery'&&<View style={s.between}><Text style={s.muted}>Delivery fee</Text><Text style={s.price}>{formatMoney(fee)}</Text></View>}
        <View style={s.between}><Text style={s.label}>Total</Text><Text style={s.heading}>{formatMoney(pending?.input.expected_total_cents??total)}</Text></View>
        {!!error&&<Text accessibilityRole="alert" style={s.muted}>{error}</Text>}
        {pending&&session&&<Pressable onPress={signIn} disabled={busy} style={s.linkButton}><Text style={s.link}>Account / sign in again</Text></Pressable>}
      </>}
    </ScrollView>
    {basket&&<View style={s.bottom}><Primary disabled={busy||(!pending&&payment==='e_wallet')} label={busy?'Checking order…':!session?'Sign in to place order':pending?'Retry same order':'Place order'} onPress={()=>void place()}/></View>}
  </KeyboardAvoidingView>;
}
function Account({session,onSession,onDone}:{session:Session|null;onSession:(s:Session|null)=>void;onDone:()=>void}) {
  const [email,setEmail]=useState(''),[password,setPassword]=useState(''),[error,setError]=useState(''),[busy,setBusy]=useState(false);
  const gate=useRef(false);
  async function login(){
    if(gate.current)return;
    gate.current=true;setBusy(true);setError('');
    try{
      const result=await request<{user:User;token:string}>('/api/v1/auth/login',undefined,'POST',{email,password});
      setPassword('');
      if(result.user.role!=='customer'){await request('/api/v1/auth/logout',result.token,'POST').catch(()=>{});throw new ApiError('Use a customer account for this workspace.',403);}
      const data=await request<{profile:Profile|null}>('/api/v1/customer/profile',result.token);
      onSession({user:result.user,token:result.token,profile:data.profile});onDone();
    }catch(e){setError(message(e));}finally{setBusy(false);gate.current=false;}
  }
  async function logout(){
    if(!session||gate.current)return;
    gate.current=true;setBusy(true);setError('');
    try{await request('/api/v1/auth/logout',session.token,'POST');onSession(null);}catch(e){if(e instanceof ApiError&&e.status===401)onSession(null);else setError(message(e));}finally{setBusy(false);gate.current=false;}
  }
  return <ScrollView style={s.fill} contentContainerStyle={s.list} keyboardShouldPersistTaps="handled">
    <Text style={s.heading}>Account</Text>
    {session?<><Text style={s.itemTitle}>{session.user.name}</Text><Text style={s.muted}>{session.user.email}</Text><Primary label="Sign out" disabled={busy} onPress={()=>void logout()}/></>:<>
      <Text style={s.muted}>Sign in with your verified customer account.</Text>
      <Field label="Email" value={email} onChange={setEmail} email/><Field label="Password" value={password} onChange={setPassword} secret/>
      <Primary label={busy?'Signing in…':'Sign in'} disabled={busy||!email.trim()||!password} onPress={()=>void login()}/>
    </>}
    {!!error&&<Text accessibilityRole="alert" style={s.muted}>{error}</Text>}
  </ScrollView>;
}
type OrderSummary={id:number;shop_name:string;status:string;total_cents:number};
type Thread={order_id:number;shop_name:string;unread_count:number};
function ActivityTab({tab,session,onSignIn}:{tab:'Orders'|'Messages';session:Session|null;onSignIn:()=>void}) {
  const [orders,setOrders]=useState<OrderSummary[]>([]),[threads,setThreads]=useState<Thread[]>([]),[error,setError]=useState(''),[loading,setLoading]=useState(false),[retry,setRetry]=useState(0);
  useEffect(()=>{
    let active=true;setOrders([]);setThreads([]);setError('');
    if(!session)return;
    setLoading(true);
    const task=tab==='Orders'?request<{orders:OrderSummary[]}>('/api/v1/orders',session.token).then(r=>{if(active)setOrders(r.orders);}):request<{threads:Thread[]}>('/api/v1/messages',session.token).then(r=>{if(active)setThreads(r.threads);});
    void task.catch(e=>{if(active)setError(message(e));}).finally(()=>{if(active)setLoading(false);});
    return()=>{active=false;};
  },[tab,session,retry]);
  return <ScrollView style={s.fill} contentContainerStyle={s.list}><Text style={s.heading}>{tab}</Text>
    {!session?<><Text style={s.muted}>Sign in to view your {tab.toLowerCase()}.</Text><Primary label="Sign in" onPress={onSignIn}/></>:<>
      {loading&&<ActivityIndicator color={c.brand}/>}
      {!!error&&<><Text accessibilityRole="alert" style={s.muted}>{error}</Text><Primary label="Retry" onPress={()=>setRetry(n=>n+1)}/></>}
      {!loading&&!error&&(tab==='Orders'?orders.length===0:threads.length===0)&&<Text style={s.muted}>No {tab.toLowerCase()} yet.</Text>}
      {tab==='Orders'?orders.map(o=><View key={o.id} style={s.sectionSmall}><View style={s.between}><Text style={s.itemTitle}>{o.shop_name}</Text><Text style={s.price}>{formatMoney(o.total_cents)}</Text></View><Text style={s.muted}>#{o.id} · {o.status.replace(/_/g,' ')}</Text><View style={s.divider}/></View>):threads.map(t=><View key={t.order_id} style={s.sectionSmall}><Text style={s.itemTitle}>{t.shop_name}</Text><Text style={s.muted}>Order #{t.order_id} · {t.unread_count} unread</Text><View style={s.divider}/></View>)}
      {tab==='Messages'&&threads.length>0&&<Text style={s.muted}>Conversation view is not available in this preview yet.</Text>}
    </>}
  </ScrollView>;
}
export function CatalogScreen() {
  const [tab,setTab]=useState<Tab>('Explore'),[shop,setShop]=useState<Shop|null>(null),[cart,setCart]=useState(false),[basket,setBasket]=useState<Basket|null>(null),[session,setSession]=useState<Session|null>(null),[returnCart,setReturnCart]=useState(false),[pending,setPending]=useState<Pending|null>(null),[busy,setBusy]=useState(false);
  function back(){if(busy)return;if(cart){setCart(false);return;}if(shop){setShop(null);return;}setTab('Explore');}
  useEffect(()=>{const sub=BackHandler.addEventListener('hardwareBackPress',()=>{if(cart||shop||tab!=='Explore'){back();return true;}return false;});return()=>sub.remove();},[cart,shop,tab,busy]);
  function openStore(value:Shop){setShop(value);setCart(false);setTab('Explore');}
  function signIn(){setReturnCart(cart);setCart(false);setShop(null);setTab('Account');}
  function change(owner:Shop,product:Product,quantity:number){
    if(busy||pending||product.shop_id!==owner.id||quantity<0||quantity>25)return;
    if(basket&&basket.shop.id!==owner.id){
      if(quantity===0)return;
      Alert.alert('Start a new cart?','Your cart can contain products from only one store.',[{text:'Cancel',style:'cancel'},{text:'Replace cart',style:'destructive',onPress:()=>setBasket({shop:owner,lines:[{product,quantity:1}]})}]);return;
    }
    setBasket(previous=>{
      const lines=previous?.lines??[];
      if(!lines.some(l=>l.product.id===product.id)&&lines.length>=25)return previous;
      const next=lines.some(l=>l.product.id===product.id)?lines.map(l=>l.product.id===product.id?{product,quantity}:l):[...lines,{product,quantity}];
      const remaining=next.filter(l=>l.quantity>0);
      return remaining.length?{shop:owner,lines:remaining}:null;
    });
  }
  if(cart)return <Cart basket={basket} change={change} back={back} more={openStore} session={session} signIn={signIn} updateSession={setSession} onSuccess={()=>{setBasket(null);setCart(false);setShop(null);setTab('Orders');Alert.alert('Order placed','Your store will review the order.');}} replaceBasket={setBasket} pending={pending} setPending={setPending} busy={busy} setBusy={setBusy}/>;
  if(shop&&tab==='Explore')return <StoreMenu key={shop.id} shop={shop} basket={basket} change={change} back={back} openCart={()=>setCart(true)} locked={busy||!!pending}/>;
  return <View style={s.fill}>
    {tab==='Explore'?<Explore openStore={openStore} openCart={()=>setCart(true)} items={count(basket)}/>:tab==='Account'?<Account session={session} onSession={setSession} onDone={()=>{if(returnCart){setReturnCart(false);setCart(true);}else setTab('Account');}}/>:<ActivityTab key={tab} tab={tab} session={session} onSignIn={()=>setTab('Account')}/>}
    <View style={s.nav}>{tabs.map(t=><Pressable key={t.name} accessibilityRole="tab" accessibilityState={{selected:tab===t.name}} onPress={()=>{setTab(t.name);setShop(null);setReturnCart(false);}} style={s.navItem}><Icon name={t.icon} color={tab===t.name?c.brand:c.muted}/><Text style={[s.navText,{color:tab===t.name?c.brand:c.muted}]}>{t.name}</Text></Pressable>)}</View>
  </View>;
}
const s=StyleSheet.create({
  fill:{flex:1}, row:{flexDirection:'row',alignItems:'center',gap:6}, between:{flexDirection:'row',alignItems:'center',justifyContent:'space-between',gap:12},
  header:{paddingHorizontal:16,paddingTop:6,paddingBottom:8,flexDirection:'row',alignItems:'center',justifyContent:'space-between',gap:8},headerLeft:{justifyContent:'flex-start'},
  brand:{fontSize:30,fontWeight:'800',color:c.brand,letterSpacing:-1},heading:{fontSize:24,fontWeight:'700',color:c.text,letterSpacing:-.5},itemTitle:{fontSize:16,fontWeight:'600',color:c.text},muted:{fontSize:13,color:c.muted,lineHeight:19},open:{fontSize:12,color:c.brand,marginTop:3},price:{fontSize:16,fontWeight:'500',color:c.text,marginTop:3},label:{fontSize:15,fontWeight:'600',color:c.text},link:{fontSize:14,color:c.brand,fontWeight:'500'},linkButton:{minHeight:48,justifyContent:'center',alignSelf:'flex-start'},quantity:{fontSize:15,color:c.text},
  list:{paddingHorizontal:20,paddingTop:10,paddingBottom:20,gap:18},section:{gap:14},sectionSmall:{gap:7},banners:{gap:10,paddingRight:4},banner:{minHeight:116,padding:14,backgroundColor:c.soft,borderRadius:12,flexDirection:'row',alignItems:'center',gap:12},bannerTitle:{fontSize:21,fontWeight:'700',color:c.brand,marginBottom:5},item:{flexDirection:'row',alignItems:'center',gap:12,minHeight:72},thumb:{width:62,height:62,borderRadius:10,backgroundColor:c.soft,alignItems:'center',justifyContent:'center',overflow:'hidden'},cover:{height:116,borderRadius:12,backgroundColor:c.soft,alignItems:'center',justifyContent:'center',overflow:'hidden'},
  iconButton:{minWidth:48,minHeight:48,alignItems:'center',justifyContent:'center'},primary:{minHeight:52,borderRadius:12,backgroundColor:c.brand,alignItems:'center',justifyContent:'center',paddingHorizontal:16,paddingVertical:10},primaryText:{color:'#fff',fontSize:15,fontWeight:'600'},cartBar:{flexDirection:'row',gap:10},disabled:{opacity:.45},
  bottom:{paddingHorizontal:20,paddingVertical:12,backgroundColor:c.background},search:{flexDirection:'row',alignItems:'center',gap:9,minHeight:48,paddingHorizontal:16,borderRadius:28,backgroundColor:c.search},searchInput:{flex:1,minHeight:48,fontSize:15,color:c.text},nav:{flexDirection:'row',paddingHorizontal:10,paddingTop:5,paddingBottom:4,borderTopWidth:StyleSheet.hairlineWidth,borderTopColor:c.line},navItem:{flex:1,minHeight:56,alignItems:'center',justifyContent:'center',gap:4},navText:{fontSize:11},divider:{height:StyleSheet.hairlineWidth,backgroundColor:c.line,marginVertical:4},feedback:{gap:10,paddingVertical:10},choice:{flex:1,borderWidth:1,borderColor:c.line,borderRadius:12,minHeight:68,padding:8,alignItems:'center',justifyContent:'center',gap:6},selected:{borderColor:c.brand,backgroundColor:c.soft},input:{minHeight:50,borderWidth:1,borderColor:c.inputBorder,borderRadius:10,paddingHorizontal:12,paddingVertical:10,color:c.text,fontSize:16},
});
