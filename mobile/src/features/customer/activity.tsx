import React,{useCallback,useEffect,useRef,useState} from 'react';
import {ActivityIndicator,Alert,BackHandler,Image,KeyboardAvoidingView,Platform,Pressable,RefreshControl,ScrollView,StyleSheet,Text,TextInput,View} from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import {apiUrl} from '../../core/api/url';
import {request,message} from '../../core/api/request';
import {formatMoney} from '../../core/format/money';
import {colors as c} from '../../core/theme/colors';

type Order={id:number;shop_name:string;status:string;method:'pickup'|'delivery';total_cents:number;subtotal_cents:number;delivery_fee_cents:number;pickup_address:string|null;payment_preference:'cash'|'e_wallet';wallet_payment_status:string|null;wallet_reference:string|null;can_report_payment:boolean;has_review:boolean;can_review:boolean;delivery_address:string|null;items:{menu_item_id:number;item_name:string;quantity:number;unit_price_cents:number}[]};
type Thread={order_id:number;shop_name:string;unread_count:number};
type ChatMessage={id:number;body:string;mine:boolean;is_notice:boolean;created_at:string};
type ChatPage={messages:ChatMessage[];next_before:number|null;can_send:boolean};
const active=new Set(['placed','accepted','preparing','ready_for_pickup','out_for_delivery']);
const statuses:Record<string,string>={placed:'Awaiting acceptance',accepted:'Accepted',preparing:'Preparing',ready_for_pickup:'Ready for pickup',out_for_delivery:'Out for delivery',completed:'Completed',rejected:'Rejected'};
const paymentLabels:Record<string,string>={unpaid:'Awaiting payment',reported:'Awaiting store verification',paid:'Payment confirmed',not_found:'Transfer not matched'};
const status=(o:Order)=>statuses[o.status]??o.status.replace(/_/g,' ');
const base64=(bytes:Uint8Array)=>{const chars='ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';let value='';for(let i=0;i<bytes.length;i+=3){const a=bytes[i],b=bytes[i+1]??0,d=bytes[i+2]??0;const n=(a<<16)|(b<<8)|d;value+=chars[(n>>>18)&63]+chars[(n>>>12)&63]+(i+1<bytes.length?chars[(n>>>6)&63]:'=')+(i+2<bytes.length?chars[n&63]:'=');}return value;};
function Button({label,onPress,disabled=false}:{label:string;onPress:()=>void;disabled?:boolean}){return <Pressable accessibilityRole="button" accessibilityState={{disabled}} disabled={disabled} onPress={onPress} style={[s.button,disabled&&s.disabled]}><Text style={s.buttonText}>{label}</Text></Pressable>;}
function Link({label,onPress,disabled=false}:{label:string;onPress:()=>void;disabled?:boolean}){return <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={[s.linkButton,disabled&&s.disabled]}><Text style={s.link}>{label}</Text></Pressable>;}
function Header({title,back}:{title:string;back?:()=>void}){return <View style={s.header}>{back&&<Pressable accessibilityRole="button" accessibilityLabel="Back" onPress={back} style={s.iconButton}><Ionicons name="arrow-back" size={23} color={c.text}/></Pressable>}<Text style={s.heading}>{title}</Text></View>;}
function ErrorText({value}:{value:string}){return value?<Text accessibilityRole="alert" style={s.muted}>{value}</Text>:null;}
function Amount({label,value,strong=false}:{label:string;value:number;strong?:boolean}){return <View style={s.between}><Text style={strong?s.title:s.muted}>{label}</Text><Text style={strong?s.heading:s.title}>{formatMoney(value)}</Text></View>;}

function Wallet({order,token,onChanged}:{order:Order;token:string;onChanged:()=>void}){
  const [qr,setQr]=useState(''),[loading,setLoading]=useState(false),[reference,setReference]=useState(''),[error,setError]=useState(''),[busy,setBusy]=useState(false);
  const gate=useRef(false);
  useEffect(()=>{setQr('');setReference('');setError('');},[order.id,order.wallet_payment_status]);
  useEffect(()=>{if(!order.can_report_payment)setQr('');},[order.can_report_payment]);
  async function loadQr(){
    if(gate.current)return;gate.current=true;setLoading(true);setError('');
    const abort=new AbortController(),timer=setTimeout(()=>abort.abort(),20000);
    try{
      const res=await fetch(apiUrl('/api/v1/orders/'+order.id+'/payment-qr').toString(),{signal:abort.signal,headers:{Authorization:'Bearer '+token,Accept:'image/png'}});
      if(!res.ok||!res.headers.get('content-type')?.startsWith('image/png'))throw Error('QR unavailable');
      const buffer=await res.arrayBuffer();if(buffer.byteLength>2*1024*1024||buffer.byteLength<8)throw Error('Invalid QR');
      setQr('data:image/png;base64,'+base64(new Uint8Array(buffer)));
    }catch{setError('Could not load the payment QR. Refresh your order and try again.');}finally{clearTimeout(timer);setLoading(false);gate.current=false;}
  }
  async function report(){
    if(gate.current)return;gate.current=true;setBusy(true);setError('');
    try{await request('/api/v1/orders/'+order.id+'/payment-report',token,'POST',{reference:reference.trim()});setQr('');setReference('');onChanged();}catch(e){setError(message(e));onChanged();}finally{setBusy(false);gate.current=false;}
  }
  return <View style={s.section}>
    <Text style={s.title}>Payment</Text><Text style={s.muted}>{paymentLabels[order.wallet_payment_status??'']??'Wait for the store to accept your order.'}</Text>
    {order.wallet_reference&&<Text style={s.muted}>Reference: {order.wallet_reference}</Text>}
    {order.wallet_payment_status==='not_found'&&<Text style={s.muted}>Check your original transfer. Do not send another payment.</Text>}
    {order.can_report_payment&&<>
      <Text style={s.muted}>{order.wallet_payment_status==='not_found'?'Report the corrected reference from your original transfer of '+formatMoney(order.total_cents)+'. Do not transfer again.':'Transfer exactly '+formatMoney(order.total_cents)+' to the store using your wallet app. Tabo does not process the transfer.'}</Text>
      {order.wallet_payment_status==='not_found'?null:qr?<Image source={{uri:qr}} style={s.qr} resizeMode="contain" accessibilityLabel="Store payment QR code"/>:<Button label={loading?'Loading QR…':'Show payment QR'} disabled={loading||busy} onPress={()=>void loadQr()}/>}
      <TextInput accessibilityLabel="Wallet transaction reference" placeholder="Transaction reference" placeholderTextColor={c.muted} autoCapitalize="characters" autoCorrect={false} maxLength={64} value={reference} onChangeText={setReference} style={s.input}/>
      <Button label={busy?'Reporting…':'Report payment'} disabled={busy||loading||!(/^[A-Z0-9-]{5,64}$/i.test(reference.trim())&&reference.trim().replace(/-/g,'').length>=5)} onPress={()=>Alert.alert('Confirm payment report','Have you already transferred the exact amount to the store? This does not send money.',[{text:'Cancel',style:'cancel'},{text:'Report',onPress:()=>void report()}])}/>
    </>}
    <ErrorText value={error}/>
  </View>;
}
function Review({order,token,onChanged}:{order:Order;token:string;onChanged:()=>void}){
  const [rating,setRating]=useState(0),[comment,setComment]=useState(''),[busy,setBusy]=useState(false),[error,setError]=useState('');const gate=useRef(false);
  async function submit(){if(gate.current||!rating)return;gate.current=true;setBusy(true);setError('');try{await request('/api/v1/orders/'+order.id+'/review',token,'POST',{rating,comment:comment.trim()||null});onChanged();}catch(e){setError(message(e));onChanged();}finally{setBusy(false);gate.current=false;}}
  return <View style={s.section}><Text style={s.title}>Review your order</Text><View style={s.row}>{[1,2,3,4,5].map(n=><Pressable key={n} accessibilityRole="radio" accessibilityLabel={n+' stars'} accessibilityState={{selected:rating===n}} onPress={()=>setRating(n)} style={s.iconButton}><Ionicons name={n<=rating?'star':'star-outline'} color={c.brand} size={24}/></Pressable>)}</View>
    <TextInput accessibilityLabel="Review comment" placeholder="Comment (optional)" placeholderTextColor={c.muted} style={[s.input,s.multiline]} value={comment} onChangeText={setComment} maxLength={1000} multiline/>
    <Button label={busy?'Submitting…':'Submit review'} disabled={!rating||busy} onPress={()=>Alert.alert('Submit review?','You can leave one review per completed order.',[{text:'Cancel',style:'cancel'},{text:'Submit',onPress:()=>void submit()}])}/><ErrorText value={error}/>
  </View>;
}
function OrderDetail({order,token,back,onChat,onChanged,loading,error}:{order:Order;token:string;back:()=>void;onChat:()=>void;onChanged:()=>void;loading:boolean;error:string}){
  return <View style={s.fill}><Header title={'Order #'+order.id} back={back}/><ScrollView contentContainerStyle={s.content} refreshControl={<RefreshControl refreshing={loading} onRefresh={onChanged} tintColor={c.brand}/>}>
    <Text style={s.heading}>{order.shop_name}</Text><Text style={s.status}>{status(order)}</Text><Text style={s.muted}>{order.method==='pickup'?'Pickup':'Delivery'}</Text>
    {order.method==='pickup'&&order.pickup_address&&<Text style={s.muted}>{order.pickup_address}</Text>}
    {order.method==='delivery'&&order.delivery_address&&<Text style={s.muted}>{order.delivery_address}</Text>}
    <View style={s.divider}/>{order.items.map(item=><View style={s.between} key={item.menu_item_id}><Text style={[s.title,s.fill]}>{item.quantity} × {item.item_name}</Text><Text style={s.title}>{formatMoney(item.quantity*item.unit_price_cents)}</Text></View>)}
    <View style={s.divider}/><Amount label="Subtotal" value={order.subtotal_cents}/><Amount label="Delivery fee" value={order.delivery_fee_cents}/><Amount label="Total" value={order.total_cents} strong/>
    <View style={s.divider}/>{order.payment_preference==='e_wallet'?<Wallet key={order.id} order={order} token={token} onChanged={onChanged}/>:<View style={s.section}><Text style={s.title}>Payment</Text><Text style={s.muted}>Cash</Text></View>}
    <View style={s.divider}/><Button label="Message store" onPress={onChat}/>
    {order.can_review&&!order.has_review&&<Review key={order.id} order={order} token={token} onChanged={onChanged}/>}
    {order.has_review&&<Text style={s.muted}>Review submitted.</Text>}
    <ErrorText value={error}/>
  </ScrollView></View>;
}

export function Conversation({thread,token,back}:{thread:Thread;token:string;back:()=>void}){
  const [rows,setRows]=useState<ChatMessage[]>([]),[cursor,setCursor]=useState<number|null>(null),[canSend,setCanSend]=useState(false),[draft,setDraft]=useState(''),[error,setError]=useState(''),[loading,setLoading]=useState(false),[sending,setSending]=useState(false);
  const alive=useRef(true),gate=useRef(false),sendGate=useRef(false),scroll=useRef<ScrollView>(null);
  const path='/api/v1/orders/'+thread.order_id+'/messages';
  const load=useCallback(async(before?:number)=>{
    if(gate.current)return;gate.current=true;setLoading(true);setError('');
    try{const result=await request<ChatPage>(path+(before?'?before='+before:''),token);if(!alive.current)return;
      setRows(previous=>[...new Map([...(before?result.messages:previous),...(before?previous:result.messages)].map(m=>[m.id,m])).values()].sort((a,b)=>a.id-b.id));
      if(before||rows.length===0)setCursor(result.next_before);
      else if(result.messages.length&&rows.length&&result.messages[0].id>rows[rows.length-1].id){setRows(result.messages);setCursor(result.next_before);}
      setCanSend(result.can_send);
      if(!before){const last=result.messages[result.messages.length-1];if(last)await request(path+'/read',token,'POST',{through_id:last.id});scroll.current?.scrollToEnd({animated:false});}
    }catch(e){if(alive.current)setError(message(e));}finally{gate.current=false;if(alive.current)setLoading(false);}
  },[path,token,rows.length]);
  useEffect(()=>{alive.current=true;void load();return()=>{alive.current=false;};},[path,token]);
  async function send(){if(sendGate.current||!canSend||!draft.trim())return;sendGate.current=true;setSending(true);setError('');const body=draft.trim();try{const result=await request<{message:ChatMessage}>(path,token,'POST',{body});if(!alive.current)return;setRows(previous=>[...new Map([...previous,result.message].map(m=>[m.id,m])).values()].sort((a,b)=>a.id-b.id));setDraft('');scroll.current?.scrollToEnd({animated:true});}catch(e){if(alive.current){setError('Message not confirmed. Refresh before sending again. '+message(e));}}finally{sendGate.current=false;if(alive.current)setSending(false);}}
  return <KeyboardAvoidingView style={s.fill} behavior={Platform.OS==='ios'?'padding':undefined}>
    <Header title={thread.shop_name} back={back}/><Text style={[s.muted,s.subtitle]}>Order #{thread.order_id}</Text>
    <ScrollView ref={scroll} style={s.fill} contentContainerStyle={s.content} refreshControl={<RefreshControl refreshing={loading} onRefresh={()=>void load()} tintColor={c.brand}/>}>
      {cursor!==null&&<Link label="Load earlier messages" disabled={loading} onPress={()=>void load(cursor)}/>}
      {!loading&&!rows.length&&<Text style={s.muted}>No messages yet.</Text>}
      {rows.map(m=><View key={m.id} style={[s.bubble,m.is_notice?s.notice:m.mine?s.mine:s.theirs]}><Text style={m.mine&&!m.is_notice?s.bubbleMine:s.bubbleText}>{m.body}</Text></View>)}
      <ErrorText value={error}/>{error&&<Link label="Refresh conversation" onPress={()=>void load()} disabled={loading}/>}
    </ScrollView>
    {canSend?<View style={s.composer}><TextInput accessibilityLabel="Message" placeholder="Message" placeholderTextColor={c.muted} style={[s.input,s.fill]} maxLength={2000} multiline value={draft} onChangeText={setDraft} editable={!sending}/><Pressable accessibilityRole="button" accessibilityLabel="Send message" disabled={sending||!draft.trim()} onPress={()=>void send()} style={[s.iconButton,(!draft.trim()||sending)&&s.disabled]}><Ionicons name="send" size={22} color={c.brand}/></Pressable></View>:!loading&&<Text style={[s.muted,s.subtitle]}>This conversation is read only.</Text>}
  </KeyboardAvoidingView>;
}

export function CustomerActivity({tab,token,onSignIn}:{tab:'Orders'|'Messages';token?:string;onSignIn:()=>void}){
  const [orders,setOrders]=useState<Order[]>([]),[threads,setThreads]=useState<Thread[]>([]),[cursor,setCursor]=useState<number|null>(null),[history,setHistory]=useState(false),[selected,setSelected]=useState<number|null>(null),[chat,setChat]=useState<Thread|null>(null),[loading,setLoading]=useState(false),[error,setError]=useState('');
  const alive=useRef(true),gate=useRef(false);
  const load=useCallback(async(before?:number)=>{
    if(!token||gate.current)return;gate.current=true;setLoading(true);setError('');
    try{
      if(tab==='Orders'){const data=await request<{orders:Order[]}>('/api/v1/orders',token);if(alive.current)setOrders(data.orders);}
      else{const data=await request<{threads:Thread[];next_before:number|null}>('/api/v1/messages'+(before?'?before='+before:''),token);if(alive.current){setThreads(previous=>before?[...new Map([...previous,...data.threads].map(t=>[t.order_id,t])).values()]:data.threads);setCursor(data.next_before);}}
    }catch(e){if(alive.current)setError(message(e));}finally{gate.current=false;if(alive.current)setLoading(false);}
  },[tab,token]);
  useEffect(()=>{alive.current=true;setOrders([]);setThreads([]);setSelected(null);setChat(null);void load();return()=>{alive.current=false;};},[load]);
  const back=useCallback(()=>{if(chat){setChat(null);void load();return;}setSelected(null);},[chat,load]);
  useEffect(()=>{if(!chat&&selected===null)return;const sub=BackHandler.addEventListener('hardwareBackPress',()=>{back();return true;});return()=>sub.remove();},[chat,selected,back]);
  if(!token)return <View style={s.fill}><Header title={tab}/><View style={s.content}><Text style={s.muted}>Sign in to view your {tab.toLowerCase()}.</Text><Button label="Sign in" onPress={onSignIn}/></View></View>;
  if(chat)return <Conversation key={chat.order_id} thread={chat} token={token} back={back}/>;
  const order=orders.find(o=>o.id===selected);
  if(order)return <OrderDetail order={order} token={token} back={back} onChat={()=>setChat({order_id:order.id,shop_name:order.shop_name,unread_count:0})} onChanged={()=>void load()} loading={loading} error={error}/>;
  const shown=orders.filter(o=>history?!active.has(o.status):active.has(o.status));
  return <View style={s.fill}><Header title={tab}/><ScrollView contentContainerStyle={s.content} refreshControl={<RefreshControl refreshing={loading} onRefresh={()=>void load()} tintColor={c.brand}/>}>
    {tab==='Orders'&&<View style={s.between}>{[false,true].map(h=><Pressable key={String(h)} accessibilityRole="tab" accessibilityState={{selected:history===h}} onPress={()=>setHistory(h)} style={s.linkButton}><Text style={history===h?s.status:s.muted}>{h?'History':'Active'}</Text></Pressable>)}</View>}
    {loading&&<ActivityIndicator color={c.brand}/>}<ErrorText value={error}/>{error&&<Link label="Try again" onPress={()=>void load()}/>}
    {tab==='Orders'?shown.map(o=><Pressable accessibilityRole="button" key={o.id} onPress={()=>setSelected(o.id)} style={s.listItem}><View style={s.fill}><Text style={s.title}>{o.shop_name}</Text><Text style={s.muted}>#{o.id} · {o.method==='pickup'?'Pickup':'Delivery'}</Text><Text style={s.status}>{status(o)}</Text>{o.wallet_payment_status&&<Text style={s.muted}>{paymentLabels[o.wallet_payment_status]}</Text>}</View><Text style={s.title}>{formatMoney(o.total_cents)}</Text><Ionicons name="chevron-forward" color={c.muted} size={18}/></Pressable>):threads.map(t=><Pressable accessibilityRole="button" key={t.order_id} onPress={()=>setChat(t)} style={s.listItem}><Ionicons name="chatbubble-outline" color={c.brand} size={24}/><View style={s.fill}><Text style={s.title}>{t.shop_name}</Text><Text style={s.muted}>Order #{t.order_id}</Text></View>{t.unread_count>0&&<Text style={s.status}>{t.unread_count} unread</Text>}<Ionicons name="chevron-forward" color={c.muted} size={18}/></Pressable>)}
    {!loading&&!error&&(tab==='Orders'?shown.length===0:threads.length===0)&&<Text style={s.muted}>{tab==='Messages'?'No messages yet. Open an order to message its store.':'No '+(history?'past':'active')+' orders.'}</Text>}
    {tab==='Messages'&&cursor!==null&&<Link label="Load more" disabled={loading} onPress={()=>void load(cursor)}/>}
  </ScrollView></View>;
}

const s=StyleSheet.create({
 fill:{flex:1},header:{paddingHorizontal:20,paddingVertical:12,flexDirection:'row',alignItems:'center',gap:8,minHeight:56},heading:{fontSize:24,fontWeight:'700',color:c.text,letterSpacing:-.5},title:{fontSize:16,fontWeight:'600',color:c.text},muted:{fontSize:14,color:c.muted,lineHeight:21},status:{fontSize:14,fontWeight:'600',color:c.brand},content:{paddingHorizontal:20,paddingVertical:12,gap:16},section:{gap:10},row:{flexDirection:'row',alignItems:'center',gap:4},between:{flexDirection:'row',alignItems:'center',justifyContent:'space-between',gap:12},divider:{height:StyleSheet.hairlineWidth,backgroundColor:c.line},listItem:{flexDirection:'row',alignItems:'center',gap:10,paddingVertical:12,borderBottomColor:c.line,borderBottomWidth:StyleSheet.hairlineWidth,minHeight:76},button:{minHeight:52,borderRadius:12,backgroundColor:c.brand,alignItems:'center',justifyContent:'center',padding:12},buttonText:{fontSize:15,fontWeight:'600',color:'#fff'},linkButton:{minHeight:48,justifyContent:'center'},link:{fontSize:15,color:c.brand},disabled:{opacity:.45},iconButton:{minWidth:48,minHeight:48,alignItems:'center',justifyContent:'center'},input:{minHeight:50,borderWidth:1,borderColor:c.inputBorder,borderRadius:12,padding:12,fontSize:16,color:c.text},multiline:{minHeight:90,textAlignVertical:'top'},qr:{width:220,height:220,alignSelf:'center'},subtitle:{paddingHorizontal:20,paddingBottom:12},bubble:{borderRadius:12,padding:12,maxWidth:'85%'},mine:{alignSelf:'flex-end',backgroundColor:c.brand},theirs:{alignSelf:'flex-start',backgroundColor:c.soft},notice:{alignSelf:'center',backgroundColor:c.search},bubbleMine:{fontSize:15,color:'#fff'},bubbleText:{fontSize:15,color:c.text},composer:{flexDirection:'row',alignItems:'center',padding:12,gap:4,borderTopColor:c.line,borderTopWidth:StyleSheet.hairlineWidth}
});
