import React,{useCallback,useEffect,useMemo,useRef,useState} from 'react';
import {ActivityIndicator,Alert,BackHandler,FlatList,Image,Pressable,RefreshControl,ScrollView,StyleSheet,Switch,Text,TextInput,View} from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import * as DocumentPicker from 'expo-document-picker';
import {apiUrl} from '../../core/api/url';
import {ApiError,request,message} from '../../core/api/request';
import {formatMoney} from '../../core/format/money';
import {colors as c} from '../../core/theme/colors';
import type {Session} from '../customer/types';
import {Conversation} from '../customer/activity';
import {StoreOnboarding} from './enrollment';

type Tab='Orders'|'Menu'|'Messages'|'Store';
type IconName=React.ComponentProps<typeof Ionicons>['name'];
type Shop={id:number;name:string;description:string|null;status:string;offers_pickup:boolean|number;offers_delivery:boolean|number;delivery_fee_cents:number;is_open:boolean|number;pickup_address:string|null;contact_phone:string|null;has_wallet_qr?:boolean;onboarded_at?:string|null;cover_image_url?:string|null;decision_reason?:string|null};
type Product={id:number;name:string;description:string|null;price_cents:number;is_available:boolean|number};
type Order={id:number;status:string;method:'pickup'|'delivery';phone:string;delivery_address:string|null;pickup_address:string|null;note:string|null;subtotal_cents:number;delivery_fee_cents:number;total_cents:number;payment_preference:'cash'|'e_wallet';wallet_payment_status:string|null;wallet_reference:string|null;wallet_report_version:number;next_statuses:string[];items:{menu_item_id:number;item_name:string;quantity:number;unit_price_cents:number}[]};
type Thread={order_id:number;shop_name:string;unread_count:number};
type Review={id:number;order_id:number;rating:number;comment:string|null;created_at:string};
type Page='order'|'payment'|'product'|'info'|'fulfillment'|'wallet'|'reviews'|'account';
type Settings={name:string;description:string|null;offers_pickup:boolean;pickup_address:string|null;offers_delivery:boolean;delivery_fee_cents:number;is_open:boolean};
const tabs:{name:Tab;icon:IconName}[]=[{name:'Orders',icon:'receipt-outline'},{name:'Menu',icon:'restaurant-outline'},{name:'Messages',icon:'chatbubble-outline'},{name:'Store',icon:'storefront-outline'}];
const active=new Set(['accepted','preparing','ready_for_pickup','out_for_delivery']);
const statuses:Record<string,string>={placed:'New order',accepted:'Accepted',preparing:'Preparing',ready_for_pickup:'Ready for pickup',out_for_delivery:'Out for delivery',completed:'Completed',rejected:'Rejected'};
const actions:Record<string,string>={accepted:'Accept',rejected:'Reject',preparing:'Start preparing',ready_for_pickup:'Ready for pickup',out_for_delivery:'Out for delivery',completed:'Complete order'};
const payments:Record<string,string>={unpaid:'Awaiting payment',reported:'Payment reported',paid:'Payment confirmed',not_found:'Transfer not found'};
const settings=(shop:Shop):Settings=>({name:shop.name,description:shop.description,offers_pickup:!!shop.offers_pickup,pickup_address:shop.pickup_address,offers_delivery:!!shop.offers_delivery,delivery_fee_cents:Number(shop.delivery_fee_cents),is_open:!!shop.is_open});
const pesos=(value:string)=>/^\d+(?:\.\d{1,2})?$/.test(value.trim())?Math.round(Number(value)*100):NaN;
const itemBody=(item:Product)=>({name:item.name,description:item.description,price_cents:Number(item.price_cents),is_available:!!item.is_available});
function Button({label,onPress,disabled=false,secondary=false}:{label:string;onPress:()=>void;disabled?:boolean;secondary?:boolean}){
 return <Pressable accessibilityRole="button" accessibilityState={{disabled}} disabled={disabled} onPress={onPress} style={[s.button,secondary&&s.secondary,disabled&&s.disabled]}><Text style={secondary?s.link:s.buttonText}>{label}</Text></Pressable>;
}
function Link({label,onPress,disabled=false}:{label:string;onPress:()=>void;disabled?:boolean}){return <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={[s.linkButton,disabled&&s.disabled]}><Text style={s.link}>{label}</Text></Pressable>;}
function IconButton({name,label,onPress,disabled=false}:{name:IconName;label:string;onPress:()=>void;disabled?:boolean}){return <Pressable accessibilityRole="button" accessibilityLabel={label} disabled={disabled} onPress={onPress} style={[s.iconButton,disabled&&s.disabled]}><Ionicons name={name} color={c.brand} size={24}/></Pressable>;}
function Header({title,back,right}:{title:string;back?:()=>void;right?:React.ReactNode}){return <View style={s.header}>{back&&<IconButton name="arrow-back" label="Back" onPress={back}/>}<Text style={[s.heading,s.fill]}>{title}</Text>{right}</View>;}
function ErrorText({error}:{error:string}){return error?<Text accessibilityRole="alert" style={s.muted}>{error}</Text>:null;}
function Field({label,value,onChange,maxLength=1000,numeric=false,multiline=false}:{label:string;value:string;onChange:(v:string)=>void;maxLength?:number;numeric?:boolean;multiline?:boolean}){return <View style={s.small}><Text style={s.label}>{label}</Text><TextInput accessibilityLabel={label} style={[s.input,multiline&&s.multiline]} value={value} onChangeText={onChange} keyboardType={numeric?'decimal-pad':'default'} maxLength={maxLength} multiline={multiline}/></View>;}
function Toggle({label,value,onChange,disabled=false}:{label:string;value:boolean;onChange:(b:boolean)=>void;disabled?:boolean}){return <View style={s.between}><Text style={s.label}>{label}</Text><Switch accessibilityLabel={label} value={value} disabled={disabled} onValueChange={onChange} trackColor={{false:'#d8d8d8',true:c.brand}} thumbColor="#ffffff"/></View>;}
function Thumb(){return <View style={s.thumb}><Ionicons name="restaurant-outline" color="#829287" size={25}/></View>;}
function Amount({label,value,strong=false}:{label:string;value:number;strong?:boolean}){return <View style={s.between}><Text style={strong?s.title:s.muted}>{label}</Text><Text style={strong?s.heading:s.title}>{formatMoney(value)}</Text></View>;}
function RowLink({icon,label,onPress}:{icon:IconName;label:string;onPress:()=>void}){return <Pressable accessibilityRole="button" onPress={onPress} style={s.rowLink}><Ionicons name={icon} color={c.brand} size={22}/><Text style={[s.title,s.fill]}>{label}</Text><Ionicons name="chevron-forward" color={c.muted} size={18}/></Pressable>;}
function confirm(title:string,body:string,onPress:()=>void,destructive=false){Alert.alert(title,body,[{text:'Cancel',style:'cancel'},{text:title,style:destructive?'destructive':'default',onPress}]);}

function OrderActions({order,busy,onStatus,onPayment}:{order:Order;busy:boolean;onStatus:(status:string)=>void;onPayment:()=>void}){
 if(order.wallet_payment_status==='reported')return <Button label="Verify payment" onPress={onPayment} disabled={busy}/>;
 const available=order.next_statuses??[];
 if(!available.length)return order.status==='accepted'&&order.payment_preference==='e_wallet'?<Text style={s.muted}>Waiting for the customer's payment report.</Text>:null;
 return <View style={s.row}>{available.map(status=><View key={status} style={s.fill}><Button label={actions[status]??status} secondary={status==='rejected'} disabled={busy} onPress={()=>confirm(actions[status]??status,'Update order #'+order.id+'?',()=>onStatus(status),status==='rejected')}/></View>)}</View>;
}
function OrderDetail({order,back,busy,onStatus,onPayment,onChat,error}:{order:Order;back:()=>void;busy:boolean;onStatus:(status:string)=>void;onPayment:()=>void;onChat:()=>void;error:string}){
 return <View style={s.fill}><Header title={'Order #'+order.id} back={back}/><ScrollView contentContainerStyle={s.content}>
  <Text style={s.heading}>{statuses[order.status]??order.status}</Text><Text style={s.status}>{order.method==='pickup'?'Pickup':'Delivery'} · {order.payment_preference==='cash'?'Cash':'E-wallet'}</Text>
  <View style={s.divider}/><Text style={s.title}>Customer</Text><Text style={s.label}>{order.phone}</Text>{order.delivery_address&&<Text style={s.muted}>{order.delivery_address}</Text>}{order.pickup_address&&<Text style={s.muted}>Pickup: {order.pickup_address}</Text>}{order.note&&<Text style={s.muted}>Note: {order.note}</Text>}
  <View style={s.divider}/><Text style={s.title}>Items</Text>{order.items.map((item,i)=><View key={item.menu_item_id+':'+i} style={s.between}><Text style={[s.label,s.fill]}>{item.quantity} × {item.item_name}</Text><Text style={s.label}>{formatMoney(item.quantity*item.unit_price_cents)}</Text></View>)}
  <View style={s.divider}/><Amount label="Subtotal" value={order.subtotal_cents}/><Amount label="Delivery fee" value={order.delivery_fee_cents}/><Amount label="Total" value={order.total_cents} strong/>
  {order.wallet_payment_status&&<Text style={s.muted}>{payments[order.wallet_payment_status]??order.wallet_payment_status}</Text>}
  <RowLink icon="chatbubble-outline" label="Message customer" onPress={onChat}/><ErrorText error={error}/>
 </ScrollView><View style={s.bottom}><OrderActions order={order} busy={busy} onStatus={onStatus} onPayment={onPayment}/></View></View>;
}
function PaymentDetail({order,back,busy,decide,error}:{order:Order;back:()=>void;busy:boolean;decide:(confirmed:boolean)=>void;error:string}){
 const allowed=order.status==='accepted'&&order.wallet_payment_status==='reported'&&!!order.wallet_reference&&order.wallet_report_version>0;
 return <View style={s.fill}><Header title="Payment" back={back}/><ScrollView contentContainerStyle={s.content}><Text style={s.muted}>Order #{order.id}</Text><Text style={s.large}>{formatMoney(order.total_cents)}</Text><Text style={s.status}>{payments[order.wallet_payment_status??'']??'No report'}</Text><View style={s.divider}/><Text style={s.muted}>Payment method</Text><Text style={s.title}>E-wallet</Text><Text style={s.muted}>Transaction reference</Text><Text selectable style={s.title}>{order.wallet_reference??'—'}</Text><View style={s.notice}><Text style={s.muted}>Check the reference and exact amount in your wallet before confirming. Tabo does not transfer money.</Text></View><ErrorText error={error}/></ScrollView>
 {allowed&&<View style={s.bottom}><Button label="Confirm payment" disabled={busy} onPress={()=>confirm('Confirm payment','Have you verified this exact amount and reference in your wallet?',()=>decide(true))}/><Button label="Transfer not found" secondary disabled={busy} onPress={()=>confirm('Transfer not found','Mark the report as unmatched? The customer will be asked to check the original transfer.',()=>decide(false),true)}/></View>}</View>;
}
function ProductForm({product,back,busy,save,error}:{product:Product|null;back:()=>void;busy:boolean;save:(body:ReturnType<typeof itemBody>)=>void;error:string}){
 const [name,setName]=useState(product?.name??''),[description,setDescription]=useState(product?.description??''),[price,setPrice]=useState(product?(Number(product.price_cents)/100).toFixed(2):''),[available,setAvailable]=useState(product?!!product.is_available:true);
 const cents=pesos(price);
 return <View style={s.fill}><Header title={product?'Edit product':'Add product'} back={back}/><ScrollView contentContainerStyle={s.content} keyboardShouldPersistTaps="handled"><Field label="Product name" value={name} onChange={setName} maxLength={120}/><Field label="Description" value={description} onChange={setDescription} multiline/><Field label="Price (₱)" value={price} onChange={setPrice} numeric maxLength={12}/><Toggle label="Available" value={available} onChange={setAvailable} disabled={busy}/><ErrorText error={error}/></ScrollView><View style={s.bottom}><Button label="Save product" disabled={busy||!name.trim()||!Number.isSafeInteger(cents)||cents<1||cents>100000000} onPress={()=>save({name:name.trim(),description:description.trim()||null,price_cents:cents,is_available:available})}/></View></View>;
}
function SettingsForm({shop,kind,back,busy,save,error}:{shop:Shop;kind:'info'|'fulfillment';back:()=>void;busy:boolean;save:(v:Settings)=>void;error:string}){
 const [name,setName]=useState(shop.name),[description,setDescription]=useState(shop.description??''),[pickup,setPickup]=useState(!!shop.offers_pickup),[delivery,setDelivery]=useState(!!shop.offers_delivery),[address,setAddress]=useState(shop.pickup_address??''),[fee,setFee]=useState((Number(shop.delivery_fee_cents)/100).toFixed(2));
 const cents=delivery?pesos(fee):0;
 return <View style={s.fill}><Header title={kind==='info'?'Store information':'Pickup and delivery'} back={back}/><ScrollView contentContainerStyle={s.content} keyboardShouldPersistTaps="handled">
 {kind==='info'?<><Field label="Store name" value={name} onChange={setName} maxLength={120}/><Field label="Description" value={description} onChange={setDescription} multiline/>{shop.contact_phone&&<Text style={s.muted}>Contact: {shop.contact_phone}</Text>}</>:<><Toggle label="Pickup" value={pickup} onChange={setPickup} disabled={busy}/>{pickup&&<Field label="Pickup address" value={address} onChange={setAddress} maxLength={500}/>}<Toggle label="Delivery by store" value={delivery} onChange={setDelivery} disabled={busy}/>{delivery&&<Field label="Delivery fee (₱)" value={fee} onChange={setFee} numeric maxLength={12}/>}</>}
 <ErrorText error={error}/></ScrollView><View style={s.bottom}><Button label="Save changes" disabled={busy||!name.trim()||(!pickup&&!delivery)||(pickup&&!address.trim())||!Number.isSafeInteger(cents)||cents<0||cents>1000000} onPress={()=>save({...settings(shop),name:name.trim(),description:description.trim()||null,offers_pickup:pickup,pickup_address:address.trim()||null,offers_delivery:delivery,delivery_fee_cents:cents})}/></View></View>;
}
function WalletSettings({shop,token,back,onChanged}:{shop:Shop;token:string;back:()=>void;onChanged:()=>void}){
 const [file,setFile]=useState<DocumentPicker.DocumentPickerAsset|null>(null),[confirmed,setConfirmed]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState('');
 const gate=useRef(false);
 async function pick(){try{const r=await DocumentPicker.getDocumentAsync({type:['image/jpeg','image/png'],copyToCacheDirectory:false,multiple:false});if(r.canceled)return;const a=r.assets[0];if(a.size!==undefined&&a.size>2*1024*1024){setError('Choose a JPG or PNG under 2 MB.');return;}setFile(a);setConfirmed(false);setError('');setNotice('');}catch{setError('Could not select an image.');}}
 async function upload(){if(!file||!confirmed||gate.current)return;gate.current=true;setBusy(true);setError('');try{
 const form=new FormData();form.append('wallet_qr',{uri:file.uri,name:file.name,type:file.mimeType??(file.name.toLowerCase().endsWith('.png')?'image/png':'image/jpeg')} as unknown as Blob);form.append('wallet_owner_confirmed','1');
 await request('/api/v1/seller/shop/wallet-qr',token,'POST',form);setFile(null);setConfirmed(false);setNotice('Wallet QR saved.');onChanged();
 }catch(e){setError(message(e));}finally{setBusy(false);gate.current=false;}}
 return <View style={s.fill}><Header title="Payment settings" back={back}/><ScrollView contentContainerStyle={s.content}><Text style={s.title}>Cash</Text><Text style={s.muted}>Always available.</Text><View style={s.divider}/><Text style={s.title}>E-wallet QR</Text><Text style={s.muted}>{shop.has_wallet_qr?'A wallet QR is configured.':'No wallet QR configured.'}</Text><Text style={s.muted}>Upload a reusable Philippine receive-money QR without an amount or fee.</Text><Button label={file?'Choose another image':'Choose QR image'} secondary disabled={busy} onPress={()=>void pick()}/>{file&&<><Text style={s.label}>{file.name}</Text><Toggle label="This QR belongs to my store" value={confirmed} onChange={setConfirmed} disabled={busy}/><Button label="Save wallet QR" disabled={!confirmed||busy} onPress={()=>void upload()}/></>}<ErrorText error={error}/>{notice&&<Text style={s.status}>{notice}</Text>}</ScrollView></View>;
}
export function StoreWorkspace({session,onSignOut}:{session:Session;onSignOut:()=>Promise<void>}){
 const token=session.token;
 const [tab,setTab]=useState<Tab>('Orders'),[page,setPage]=useState<Page|null>(null),[shop,setShop]=useState<Shop|null>(null),[application,setApplication]=useState<Shop|null>(null),[items,setItems]=useState<Product[]>([]),[orders,setOrders]=useState<Order[]>([]),[threads,setThreads]=useState<Thread[]>([]),[cursor,setCursor]=useState<number|null>(null),[reviews,setReviews]=useState<Review[]>([]),[orderId,setOrderId]=useState<number|null>(null),[product,setProduct]=useState<Product|null>(null),[chat,setChat]=useState<Thread|null>(null),[filter,setFilter]=useState<'New'|'Active'|'History'>('New'),[query,setQuery]=useState(''),[loading,setLoading]=useState(true),[busy,setBusy]=useState(false),[error,setError]=useState(''),[initialized,setInitialized]=useState(false);
 const gate=useRef(false),alive=useRef(true),refreshQueued=useRef(false),latestLoad=useRef<((before?:number)=>Promise<void>)|null>(null);
 const reviewing=page==='reviews';
 const filteredItems=useMemo(()=>{const term=query.trim().toLowerCase();return term?items.filter(i=>(i.name+' '+(i.description??'')).toLowerCase().includes(term)):items;},[items,query]);
 const load=useCallback(async(before?:number)=>{
 if(gate.current){if(before===undefined)refreshQueued.current=true;return;}gate.current=true;setLoading(true);setError('');
 try{
 let r:{shop:Shop;items:Product[]};
 try{
   r=await request<{shop:Shop;items:Product[]}>('/api/v1/seller/shop?include_menu='+(tab==='Menu'?'1':'0'),token);
 }catch(e){
   if(!(e instanceof ApiError&&e.status===403))throw e;
   const a=await request<{shop:Shop}>('/api/v1/store/application',token);
   if(!alive.current)return;
   setApplication(a.shop);
   setShop(null);setOrders([]);setItems([]);setThreads([]);setReviews([]);setPage(null);setChat(null);setInitialized(true);
   return;
 }
 if(!alive.current)return;
 setApplication(null);setShop(r.shop);
 if(tab==='Menu')setItems(r.items);
 if(tab==='Orders'){const d=await request<{orders:Order[]}>('/api/v1/seller/orders',token);if(alive.current)setOrders(d.orders);}
 if(tab==='Messages'){const d=await request<{threads:Thread[];next_before:number|null}>('/api/v1/messages'+(before?'?before='+before:''),token);if(alive.current){setThreads(prev=>before?[...new Map([...prev,...d.threads].map(t=>[t.order_id,t])).values()]:d.threads);setCursor(d.next_before);}}
 if(reviewing){const d=await request<{reviews:Review[]}>('/api/v1/seller/reviews',token);if(alive.current)setReviews(d.reviews);}
 setInitialized(true);
 }catch(e){if(alive.current){if(e instanceof ApiError&&e.status===403){setShop(null);setOrders([]);setItems([]);setThreads([]);setReviews([]);setPage(null);setChat(null);setInitialized(false);}setError(message(e));}}
 finally{gate.current=false;if(alive.current){setLoading(false);if(refreshQueued.current){refreshQueued.current=false;void latestLoad.current?.();}}}
 },[token,tab,reviewing]);
 latestLoad.current=load;
 useEffect(()=>{alive.current=true;return()=>{alive.current=false;};},[]);
 useEffect(()=>{void load();},[load]);
 const back=useCallback(()=>{if(busy)return;if(chat){setChat(null);void load();return;}if(page==='payment'){setPage('order');return;}setPage(null);setError('');},[busy,chat,page,load]);
 useEffect(()=>{if(!page&&!chat)return;const sub=BackHandler.addEventListener('hardwareBackPress',()=>{back();return true;});return()=>sub.remove();},[page,chat,back]);
 async function mutate(path:string,method:string,body:unknown,done?:()=>void){
 if(gate.current||busy)return;gate.current=true;setBusy(true);setError('');
 try{await request(path,token,method,body);if(alive.current)done?.();}
 catch(e){if(alive.current)Alert.alert('Update not confirmed',message(e)+' Refresh to check the current status.');}
 finally{gate.current=false;if(alive.current){setBusy(false);refreshQueued.current=false;void latestLoad.current?.();}}
 }
 function selectOrder(o:Order,detail:Page='order'){setOrderId(o.id);setPage(detail);}
 function transition(o:Order,status:string){if(o.next_statuses?.includes(status))void mutate('/api/v1/seller/orders/'+o.id+'/status','PATCH',{status});}
 function verify(o:Order,confirmed:boolean){if(o.wallet_payment_status==='reported')void mutate('/api/v1/seller/orders/'+o.id+'/payment','PATCH',{confirmed,version:o.wallet_report_version},()=>setPage('order'));}
 function openChat(id:number){setChat({order_id:id,shop_name:'Customer',unread_count:0});}
 function logout(){confirm('Sign out','Disconnect this store account from this device?',()=>void onSignOut().catch(e=>Alert.alert('Sign out',e instanceof Error?e.message:'Unable to sign out.')),true);}
 function changeTab(next:Tab){if(busy||loading)return;setTab(next);setPage(null);setChat(null);setError('');}
 const selected=orders.find(o=>o.id===orderId);
 const refresh=<RefreshControl refreshing={loading} onRefresh={()=>void load()} tintColor={c.brand}/>;
 if(!shop&&application?.status==='approved'&&!application.onboarded_at)return <StoreOnboarding key={application.id} application={application} token={token} onDone={()=>void load()} onSignOut={logout}/>;
 if(!shop)return <View style={s.fill}><Header title="Store"/><ScrollView contentContainerStyle={s.content} refreshControl={refresh}>{loading&&<ActivityIndicator color={c.brand}/>}
 {application&&<><Text style={s.heading}>{application.name}</Text><Text style={s.status}>{application.status}</Text>{application.decision_reason&&<Text style={s.muted}>{application.decision_reason}</Text>}<Text style={s.muted}>{application.status==='approved'?'Your store is approved. Refresh to load the workspace.':application.status==='pending'?'Your application is awaiting administrator review.':'This store cannot operate in its current status.'}</Text></>}
 <ErrorText error={error}/><Button label="Refresh status" disabled={loading} onPress={()=>void load()}/><Link label="Sign out" onPress={logout}/></ScrollView></View>;
 if(chat)return <Conversation key={chat.order_id} thread={chat} token={token} back={back}/>;
 if(page==='order'&&selected)return <OrderDetail order={selected} back={back} busy={busy||loading} onStatus={v=>transition(selected,v)} onPayment={()=>setPage('payment')} onChat={()=>openChat(selected.id)} error={error}/>;
 if(page==='payment'&&selected)return <PaymentDetail order={selected} back={back} busy={busy||loading} decide={v=>verify(selected,v)} error={error}/>;
 if(page==='product')return <ProductForm key={product?.id??'new'} product={product} back={back} busy={busy||loading} error={error} save={body=>void mutate('/api/v1/seller/menu'+(product?'/'+product.id:''),product?'PATCH':'POST',body,()=>setPage(null))}/>;
 if(page==='info'||page==='fulfillment')return <SettingsForm key={page} kind={page} shop={shop} back={back} busy={busy||loading} error={error} save={body=>void mutate('/api/v1/seller/shop','PUT',body,()=>setPage(null))}/>;
 if(page==='wallet')return <WalletSettings shop={shop} token={token} back={back} onChanged={()=>void latestLoad.current?.()}/>;
 if(page==='reviews')return <View style={s.fill}><Header title="Customer reviews" back={back}/><ScrollView contentContainerStyle={s.content} refreshControl={refresh}>{reviews.map(r=><View key={r.id} style={s.section}><Text style={s.title}>Order #{r.order_id}</Text><Text style={s.status}>{'★'.repeat(r.rating)}{'☆'.repeat(5-r.rating)}</Text>{r.comment&&<Text style={s.label}>{r.comment}</Text>}<View style={s.divider}/></View>)}{!loading&&!reviews.length&&<Text style={s.muted}>No reviews yet.</Text>}<ErrorText error={error}/></ScrollView></View>;
 if(page==='account')return <View style={s.fill}><Header title="Account" back={back}/><View style={s.content}><Text style={s.title}>{session.user.name}</Text><Text style={s.muted}>{session.user.email}</Text><Link label="Sign out" onPress={logout}/></View></View>;
 const shown=orders.filter(o=>filter==='New'?o.status==='placed':filter==='Active'?active.has(o.status):o.status!=='placed'&&!active.has(o.status));
 return <View style={s.fill}>
 <Header title={tab} right={tab==='Orders'?<View style={s.row}><Text style={s.status}>{shop.is_open?'Open':'Closed'}</Text><Switch accessibilityLabel="Store open" value={!!shop.is_open} disabled={busy||loading} onValueChange={value=>confirm(value?'Open store':'Close store',value?'Allow customers to place orders?':'Stop accepting new orders?',()=>void mutate('/api/v1/seller/shop','PATCH',{is_open:value}))} trackColor={{true:c.brand,false:'#d8d8d8'}} thumbColor="#fff"/></View>:tab==='Menu'?<IconButton name="add" label="Add product" disabled={busy||loading} onPress={()=>{setProduct(null);setPage('product');}}/>:undefined}/>
 {tab==='Orders'&&<View style={s.filter}>{(['New','Active','History'] as const).map(t=><Pressable key={t} accessibilityRole="tab" accessibilityState={{selected:filter===t}} onPress={()=>setFilter(t)} style={s.linkButton}><Text style={filter===t?s.status:s.muted}>{t}{t==='New'?' ('+orders.filter(o=>o.status==='placed').length+')':''}</Text></Pressable>)}</View>}
 {tab==='Menu'?<FlatList style={s.fill} data={filteredItems} keyExtractor={i=>String(i.id)} contentContainerStyle={s.content} refreshControl={refresh} keyboardShouldPersistTaps="handled" initialNumToRender={10} maxToRenderPerBatch={8} windowSize={7}
 ListHeaderComponent={<>{loading&&<ActivityIndicator color={c.brand}/>}<ErrorText error={error}/>{error&&<Link label="Try again" disabled={loading} onPress={()=>void load()}/>}</>}
 ListEmptyComponent={!loading&&!error?<Text style={s.muted}>{items.length?'No matching products.':'Add your first product.'}</Text>:null}
 renderItem={({item:i})=><View key={i.id} style={s.row}><Pressable accessibilityRole="button" accessibilityLabel={'Edit '+i.name} onPress={()=>{setProduct(i);setPage('product');}} style={[s.row,s.fill]}><Thumb/><View style={s.fill}><Text style={s.title}>{i.name}</Text><Text style={s.label}>{formatMoney(i.price_cents)}</Text><Text style={i.is_available?s.status:s.muted}>{i.is_available?'Available':'Unavailable'}</Text></View></Pressable><Switch accessibilityLabel={i.name+' availability'} value={!!i.is_available} disabled={busy||loading} onValueChange={v=>void mutate('/api/v1/seller/menu/'+i.id,'PATCH',{is_available:v})} trackColor={{true:c.brand,false:'#d8d8d8'}} thumbColor="#fff"/></View>}/>:
 <ScrollView style={s.fill} contentContainerStyle={s.content} refreshControl={refresh}>
 {loading&&<ActivityIndicator color={c.brand}/>}<ErrorText error={error}/>{error&&<Link label="Try again" disabled={loading} onPress={()=>void load()}/>}
 {tab==='Orders'&&<>{filter==='New'&&orders.some(o=>o.wallet_payment_status==='reported')&&<RowLink icon="wallet-outline" label={'Payments to verify ('+orders.filter(o=>o.wallet_payment_status==='reported').length+')'} onPress={()=>setFilter('Active')}/>} {shown.map(o=><View key={o.id} style={s.section}><Pressable accessibilityRole="button" accessibilityLabel={'Order '+o.id} onPress={()=>selectOrder(o)} style={s.between}><Text style={s.title}>#{o.id}</Text><Text style={s.muted}>{o.method==='pickup'?'Pickup':'Delivery'}</Text><Ionicons name="chevron-forward" color={c.muted} size={18}/></Pressable>{o.items.map((i,n)=><Text key={i.menu_item_id+':'+n} style={s.label}>{i.quantity} × {i.item_name}</Text>)}<Text style={s.heading}>{formatMoney(o.total_cents)}</Text>{filter!=='New'&&<Text style={s.status}>{statuses[o.status]??o.status}</Text>}{o.wallet_payment_status&&<Text style={s.muted}>{payments[o.wallet_payment_status]}</Text>}<OrderActions order={o} busy={busy||loading} onStatus={v=>transition(o,v)} onPayment={()=>selectOrder(o,'payment')}/><View style={s.divider}/></View>)}{initialized&&!loading&&!shown.length&&<Text style={s.muted}>No {filter.toLowerCase()} orders.</Text>}</>}

 {tab==='Messages'&&<>{threads.map(t=><Pressable key={t.order_id} style={s.rowLink} onPress={()=>openChat(t.order_id)} accessibilityRole="button"><View style={s.avatar}><Ionicons name="person-outline" size={23} color="#829287"/></View><View style={s.fill}><Text style={s.title}>Order #{t.order_id}</Text><Text style={s.muted}>Customer conversation</Text></View>{t.unread_count>0&&<Text style={s.status}>{t.unread_count} unread</Text>}<Ionicons name="chevron-forward" size={18} color={c.muted}/></Pressable>)}{!loading&&!threads.length&&<Text style={s.muted}>No conversations yet.</Text>}{cursor!==null&&<Link label="Load more" disabled={loading} onPress={()=>void load(cursor)}/>}</>}
 {tab==='Store'&&<><View style={s.cover}><Ionicons name="storefront-outline" size={32} color="#829287"/>{shop.cover_image_url&&<Image source={{uri:apiUrl(shop.cover_image_url).toString()}} style={StyleSheet.absoluteFillObject} resizeMode="cover"/>}</View><Text style={s.heading}>{shop.name}</Text><Text style={s.status}>{shop.is_open?'Open':'Closed'} · Approved</Text><View style={s.divider}/><RowLink icon="storefront-outline" label="Store information" onPress={()=>setPage('info')}/><RowLink icon="bicycle-outline" label="Pickup and delivery" onPress={()=>setPage('fulfillment')}/><RowLink icon="wallet-outline" label="Payment settings" onPress={()=>setPage('wallet')}/><RowLink icon="star-outline" label="Customer reviews" onPress={()=>setPage('reviews')}/><RowLink icon="person-outline" label="Account" onPress={()=>setPage('account')}/><RowLink icon="log-out-outline" label="Sign out" onPress={logout}/></>}
 </ScrollView>}
 {tab==='Menu'&&<View style={s.bottom}><View style={s.search}><Ionicons name="search-outline" color={c.muted} size={20}/><TextInput accessibilityLabel="Search products" placeholder="Search products" placeholderTextColor={c.muted} style={[s.fill,s.searchInput]} value={query} onChangeText={setQuery}/></View></View>}
 <View style={s.nav}>{tabs.map(t=><Pressable key={t.name} accessibilityRole="tab" accessibilityState={{selected:tab===t.name}} onPress={()=>changeTab(t.name)} style={s.navItem}><Ionicons name={t.icon} color={tab===t.name?c.brand:c.muted} size={22}/><Text style={[s.navText,{color:tab===t.name?c.brand:c.muted}]}>{t.name}</Text></Pressable>)}</View>
 </View>;
}
const s=StyleSheet.create({
 fill:{flex:1},header:{paddingHorizontal:20,paddingVertical:12,flexDirection:'row',alignItems:'center',gap:8,minHeight:56},heading:{fontSize:24,fontWeight:'700',color:c.text,letterSpacing:-.5},large:{fontSize:34,fontWeight:'700',color:c.text},title:{fontSize:16,fontWeight:'600',color:c.text},label:{fontSize:15,color:c.text},muted:{fontSize:14,color:c.muted,lineHeight:21},status:{fontSize:14,fontWeight:'500',color:c.brand},content:{paddingHorizontal:20,paddingTop:12,paddingBottom:20,gap:16},section:{gap:12},small:{gap:8},row:{flexDirection:'row',alignItems:'center',gap:10},between:{flexDirection:'row',alignItems:'center',justifyContent:'space-between',gap:10},divider:{height:StyleSheet.hairlineWidth,backgroundColor:c.line,marginVertical:6},button:{minHeight:52,borderRadius:12,backgroundColor:c.brand,alignItems:'center',justifyContent:'center',padding:10},buttonText:{fontSize:15,fontWeight:'600',color:'#fff'},secondary:{backgroundColor:c.background},linkButton:{minHeight:48,justifyContent:'center'},link:{fontSize:15,color:c.brand},disabled:{opacity:.45},iconButton:{minWidth:48,minHeight:48,alignItems:'center',justifyContent:'center'},input:{minHeight:50,borderWidth:1,borderColor:c.inputBorder,borderRadius:10,padding:12,fontSize:16,color:c.text},multiline:{minHeight:90,textAlignVertical:'top'},notice:{backgroundColor:c.search,borderRadius:10,padding:12},bottom:{paddingHorizontal:20,paddingVertical:12,gap:8},thumb:{width:62,height:62,borderRadius:10,backgroundColor:c.soft,alignItems:'center',justifyContent:'center'},avatar:{width:44,height:44,borderRadius:22,backgroundColor:c.soft,alignItems:'center',justifyContent:'center'},cover:{height:110,backgroundColor:c.soft,borderRadius:12,overflow:'hidden',alignItems:'center',justifyContent:'center'},rowLink:{flexDirection:'row',alignItems:'center',gap:12,minHeight:54,borderBottomColor:c.line,borderBottomWidth:StyleSheet.hairlineWidth,paddingVertical:8},filter:{flexDirection:'row',justifyContent:'space-between',paddingHorizontal:20,borderBottomColor:c.line,borderBottomWidth:StyleSheet.hairlineWidth},search:{flexDirection:'row',alignItems:'center',gap:8,minHeight:48,paddingHorizontal:16,borderRadius:28,backgroundColor:c.search},searchInput:{fontSize:15,color:c.text,minHeight:48},nav:{flexDirection:'row',paddingHorizontal:10,paddingTop:5,paddingBottom:4,borderTopColor:c.line,borderTopWidth:StyleSheet.hairlineWidth},navItem:{flex:1,minHeight:56,alignItems:'center',justifyContent:'center',gap:4},navText:{fontSize:11}
});
