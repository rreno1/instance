import React,{useCallback,useEffect,useRef,useState} from 'react';
import {ActivityIndicator,Alert,BackHandler,FlatList,Pressable,RefreshControl,ScrollView,Share,StyleSheet,Text,TextInput,View} from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import {request,message} from '../../core/api/request';
import {colors as c} from '../../core/theme/colors';
import type {Session} from '../customer/types';
import {PrivateDocument,clearDocumentCache} from './document';

type Page='home'|'applications'|'stores'|'users'|'invite'|'audit'|'settings'|'detail'|'document'|'user';
type Status='pending'|'approved'|'rejected'|'suspended';
type Shop={id:number;name:string;status:Status;created_at:string;onboarded_at:string|null;decision_reason:string|null;has_business_document:boolean;owner:{id:number;name:string;email:string;email_verified_at:string|null}};
type User={id:number;name:string;email:string;role:string;email_verified_at:string|null;is_admin:boolean};
type Audit={id:number;action:string;from_status:string|null;to_status:string|null;reason:string|null;created_at:string;actor_name:string|null;store_name:string|null};
type Dashboard={customers:number;orders:number;stores:Record<Status,number>};
type Pagination<T>={data:T[];current_page:number;last_page:number;total:number};
type IconName=React.ComponentProps<typeof Ionicons>['name'];
const labels:Record<Status,string>={pending:'Pending',approved:'Approved',rejected:'Rejected',suspended:'Suspended'};
const date=(value:string|null)=>value??'—';
function Button({label,onPress,disabled=false,secondary=false}:{label:string;onPress:()=>void;disabled?:boolean;secondary?:boolean}){
 return <Pressable accessibilityRole="button" accessibilityState={{disabled}} disabled={disabled} onPress={onPress} style={[s.button,secondary&&s.secondary,disabled&&s.disabled]}><Text style={secondary?s.link:s.buttonText}>{label}</Text></Pressable>;
}
function Header({title,back}:{title:string;back?:()=>void}){return <View style={s.header}>{back&&<Pressable accessibilityRole="button" accessibilityLabel="Back" onPress={back} style={s.iconButton}><Ionicons name="arrow-back" size={24} color={c.text}/></Pressable>}<Text style={s.heading}>{title}</Text></View>;}
function Row({label,icon,onPress,detail}:{label:string;icon:IconName;onPress:()=>void;detail?:string}){return <Pressable accessibilityRole="button" onPress={onPress} style={s.rowLink}><Ionicons name={icon} color={c.brand} size={22}/><View style={s.fill}><Text style={s.label}>{label}</Text>{detail&&<Text style={s.muted}>{detail}</Text>}</View><Ionicons name="chevron-forward" size={18} color={c.muted}/></Pressable>;}
function Info({label,value}:{label:string;value:string}){return <View style={s.group}><Text style={s.muted}>{label}</Text><Text selectable style={s.label}>{value}</Text></View>;}
function ErrorText({error}:{error:string}){return error?<Text accessibilityRole="alert" style={s.muted}>{error}</Text>:null;}
function Field({label,value,onChange,disabled=false,email=false,maxLength=500,multiline=false}:{label:string;value:string;onChange:(v:string)=>void;disabled?:boolean;email?:boolean;maxLength?:number;multiline?:boolean}){return <View style={s.group}><Text style={s.label}>{label}</Text><TextInput accessibilityLabel={label} value={value} onChangeText={onChange} editable={!disabled} keyboardType={email?'email-address':'default'} autoCapitalize={email?'none':'sentences'} autoCorrect={!email} maxLength={maxLength} multiline={multiline} style={[s.input,multiline&&s.multiline]}/></View>;}
function Invite({token,back}:{token:string;back:()=>void}){
 const [email,setEmail]=useState(''),[result,setResult]=useState<{url:string;expires_at:string}|null>(null),[busy,setBusy]=useState(false),[error,setError]=useState('');
 const gate=useRef(false),alive=useRef(true);
 useEffect(()=>{alive.current=true;return()=>{alive.current=false;};},[]);
 async function create(){
  if(gate.current)return;gate.current=true;setBusy(true);setError('');
  try{const r=await request<{url:string;expires_at:string}>('/api/v1/admin/store-invitations',token,'POST',{email:email.trim()});if(alive.current)setResult(r);}
  catch(e){if(alive.current)setError(message(e));}finally{gate.current=false;if(alive.current)setBusy(false);}
 }
 return <View style={s.fill}><Header title="Invite store" back={busy?undefined:back}/><ScrollView contentContainerStyle={s.content} keyboardShouldPersistTaps="handled">
 <Text style={s.muted}>Create a private, single-use invitation for a store owner's email address.</Text>
 {result?<><Info label="Invited email" value={email}/><Info label="Expires" value={date(result.expires_at)}/><Text style={s.muted}>Share this invitation only with the intended store owner. The link will not be saved here.</Text><Button label="Share invitation" onPress={()=>Alert.alert('Share private invitation?','Only send this link to the invited store owner.',[{text:'Cancel',style:'cancel'},{text:'Share',onPress:()=>void Share.share({message:result.url}).catch(()=>setError('Could not share the invitation.'))}])}/><Button label="Create another" secondary onPress={()=>{setResult(null);setEmail('');setError('');}}/></>:<><Field label="Store owner email" value={email} onChange={setEmail} email maxLength={254} disabled={busy}/><Button label={busy?'Creating…':'Create invitation'} disabled={busy||!email.trim()} onPress={()=>Alert.alert('Create invitation?','An invitation will be created for '+email.trim()+'.',[{text:'Cancel',style:'cancel'},{text:'Create',onPress:()=>void create()}])}/></>}
 <ErrorText error={error}/></ScrollView></View>;
}
function ShopDetail({shop,reviewed,busy,error,reason,setReason,onDocument,onDecision,back}:{shop:Shop;reviewed:boolean;busy:boolean;error:string;reason:string;setReason:(v:string)=>void;onDocument:()=>void;onDecision:(status:Status)=>void;back:()=>void}){
 const eligible=shop.status==='pending'&&!!shop.owner.email_verified_at&&shop.has_business_document;
 function decide(status:Status){
  const verb=status==='approved'?'Approve':status==='rejected'?'Reject':'Suspend';
  Alert.alert(verb+' store?',verb+' '+shop.name+'? This will change its application status.',[{text:'Cancel',style:'cancel'},{text:verb,style:status==='approved'?'default':'destructive',onPress:()=>onDecision(status)}]);
 }
 return <View style={s.fill}><Header title="Store details" back={busy?undefined:back}/><ScrollView contentContainerStyle={s.content} keyboardShouldPersistTaps="handled">
 <Text style={s.heading}>{shop.name}</Text><Text style={s.status}>{labels[shop.status]}</Text><View style={s.divider}/>
 <Info label="Owner" value={shop.owner.name}/><Info label="Email" value={shop.owner.email}/><Info label="Email verification" value={shop.owner.email_verified_at?'Verified':'Not verified'}/><Info label="Submitted" value={date(shop.created_at)}/><Info label="Onboarding" value={shop.onboarded_at?'Complete':'Not completed'}/>
 {shop.decision_reason&&<Info label="Decision reason" value={shop.decision_reason}/>}
 <View style={s.divider}/>{shop.has_business_document?<Row label="View business document" icon="document-text-outline" detail={reviewed?'Document opened':'Private document'} onPress={onDocument}/>:<Text style={s.muted}>No business document available.</Text>}
 {shop.status==='pending'&&!eligible&&<Text style={s.muted}>Review becomes available after email verification and document submission.</Text>}
 {eligible&&!reviewed&&<Text style={s.muted}>Open the business document before making a decision.</Text>}
 {(eligible||shop.status==='approved')&&<Field label="Decision reason (optional)" value={reason} onChange={setReason} disabled={busy} multiline/>}
 <ErrorText error={error}/>
 </ScrollView>{(eligible||shop.status==='approved')&&<View style={s.bottom}>{eligible?<><Button label="Approve store" disabled={busy||!reviewed} onPress={()=>decide('approved')}/><Button label="Reject application" secondary disabled={busy||!reviewed} onPress={()=>decide('rejected')}/></>:<Button label="Suspend store" secondary disabled={busy} onPress={()=>decide('suspended')}/>}</View>}</View>;
}
export function AdminWorkspace({session,onSignOut}:{session:Session;onSignOut:()=>Promise<void>}){
 const token=session.token;
 const [page,setPage]=useState<Page>('home'),[source,setSource]=useState<'applications'|'stores'>('applications'),[dashboard,setDashboard]=useState<Dashboard|null>(null),[shops,setShops]=useState<Shop[]>([]),[users,setUsers]=useState<User[]>([]),[events,setEvents]=useState<Audit[]>([]),[selected,setSelected]=useState<Shop|null>(null),[selectedUser,setSelectedUser]=useState<User|null>(null),[filter,setFilter]=useState<Status>('approved'),[search,setSearch]=useState(''),[query,setQuery]=useState(''),[next,setNext]=useState<number|null>(null),[loading,setLoading]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState(''),[reason,setReason]=useState(''),[reviewed,setReviewed]=useState(false);
 const generation=useRef(0),gate=useRef(false),mutation=useRef(false);
 useEffect(()=>{try{clearDocumentCache();}catch{}return()=>{try{clearDocumentCache();}catch{}};},[]);
 const load=useCallback(async(number=1)=>{
  if(gate.current&&number>1)return;
  if(!['home','applications','stores','users','audit'].includes(page))return;
  const version=++generation.current;gate.current=true;setLoading(true);setError('');
  if(number===1){setNext(null);if(page==='applications'||page==='stores')setShops([]);if(page==='users')setUsers([]);if(page==='audit')setEvents([]);}
  const current=()=>generation.current===version;
  try{
   if(page==='home'){const r=await request<Dashboard>('/api/v1/admin/dashboard',token);if(current())setDashboard(r);}
   else if(page==='applications'||page==='stores'){const r=await request<Pagination<Shop>>('/api/v1/admin/store-applications?status='+(page==='applications'?'pending':filter)+'&page='+number,token);if(current()){setShops(old=>number===1?r.data:[...new Map([...old,...r.data].map(x=>[x.id,x])).values()]);setNext(r.current_page<r.last_page?r.current_page+1:null);}}
   else if(page==='users'){const r=await request<Pagination<User>>('/api/v1/admin/users?q='+encodeURIComponent(query)+'&page='+number,token);if(current()){setUsers(old=>number===1?r.data:[...new Map([...old,...r.data].map(x=>[x.id,x])).values()]);setNext(r.current_page<r.last_page?r.current_page+1:null);}}
   else {const r=await request<Pagination<Audit>>('/api/v1/admin/audit?page='+number,token);if(current()){setEvents(old=>number===1?r.data:[...new Map([...old,...r.data].map(x=>[x.id,x])).values()]);setNext(r.current_page<r.last_page?r.current_page+1:null);}}
  }catch(e){if(current())setError(message(e));}finally{if(current()){gate.current=false;setLoading(false);}}
 },[page,filter,query,token]);
 useEffect(()=>{void load();return()=>{generation.current++;gate.current=false;};},[load]);
 function go(nextPage:Page){if(mutation.current)return;setError('');setPage(nextPage);}
 const closeDocument=useCallback(()=>setPage('detail'),[]);
 const back=useCallback(()=>{if(mutation.current)return;setError('');if(page==='document')setPage('detail');else if(page==='detail')setPage(source);else if(page==='user')setPage('users');else setPage('home');},[page,source]);
 useEffect(()=>{if(page==='home')return;const sub=BackHandler.addEventListener('hardwareBackPress',()=>{back();return true;});return()=>sub.remove();},[page,back]);
 function openShop(shop:Shop){setSource(page==='stores'?'stores':'applications');setSelected(shop);setReviewed(false);setReason('');go('detail');}
 async function decision(status:Status){
  if(!selected||mutation.current)return;
  mutation.current=true;setBusy(true);setError('');
  try{const r=await request<{shop:Shop}>('/api/v1/admin/store-applications/'+selected.id+'/status',token,'PATCH',{status,reason:reason.trim()||null});setSelected(r.shop);setReason('');Alert.alert('Store updated',labels[r.shop.status]);}
  catch(e){setError(message(e)+' Return to the list and refresh before retrying.');}
  finally{mutation.current=false;setBusy(false);}
 }
 function logout(){Alert.alert('Sign out?','Disconnect this administrator account from this device?',[{text:'Cancel',style:'cancel'},{text:'Sign out',style:'destructive',onPress:()=>void onSignOut().catch(e=>Alert.alert('Sign out',e instanceof Error?e.message:'Could not sign out.'))}]);}
 if(page==='document'&&selected)return <PrivateDocument id={selected.id} token={token} onBack={closeDocument} onViewed={()=>setReviewed(true)}/>;
 if(page==='detail'&&selected)return <ShopDetail shop={selected} reviewed={reviewed} busy={busy} error={error} reason={reason} setReason={setReason} onDocument={()=>go('document')} onDecision={status=>void decision(status)} back={back}/>;
 if(page==='invite')return <Invite token={token} back={back}/>;
 if(page==='user'&&selectedUser)return <View style={s.fill}><Header title="User details" back={back}/><ScrollView contentContainerStyle={s.content}><Info label="Name" value={selectedUser.name}/><Info label="Email" value={selectedUser.email}/><Info label="Role" value={selectedUser.is_admin?'Administrator':selectedUser.role}/><Info label="Email verification" value={selectedUser.email_verified_at?'Verified':'Not verified'}/><Text style={s.muted}>Account details are read-only.</Text></ScrollView></View>;
 if(page==='settings')return <View style={s.fill}><Header title="Settings" back={back}/><ScrollView contentContainerStyle={s.content}><Info label="Administrator" value={session.user.name}/><Info label="Email" value={session.user.email}/><Row label="Sign out" icon="log-out-outline" onPress={logout}/></ScrollView></View>;
 if(page==='home')return <View style={s.fill}><Header title="Overview"/><ScrollView contentContainerStyle={s.content} refreshControl={<RefreshControl refreshing={loading} onRefresh={()=>void load()} tintColor={c.brand}/>}>
 {dashboard?<View style={s.stats}>{[{name:'Customers',value:dashboard.customers},{name:'Approved stores',value:dashboard.stores.approved},{name:'Pending applications',value:dashboard.stores.pending},{name:'Suspended stores',value:dashboard.stores.suspended}].map(stat=><View key={stat.name} style={s.stat}><Text style={s.number}>{stat.value}</Text><Text style={s.muted}>{stat.name}</Text></View>)}</View>:loading?<ActivityIndicator color={c.brand}/>:null}
 <ErrorText error={error}/>{error&&<Button label="Try again" secondary onPress={()=>void load()}/>}<View style={s.divider}/>
 <Row label="Store applications" icon="clipboard-outline" onPress={()=>go('applications')}/><Row label="Manage stores" icon="storefront-outline" onPress={()=>go('stores')}/><Row label="Manage users" icon="people-outline" onPress={()=>go('users')}/><Row label="Invite store" icon="person-add-outline" onPress={()=>go('invite')}/><Row label="Audit log" icon="time-outline" onPress={()=>go('audit')}/><Row label="Settings" icon="settings-outline" onPress={()=>go('settings')}/>
 </ScrollView></View>;
 const footer=<View style={s.group}><ErrorText error={error}/>{error&&<Button label="Retry" secondary onPress={()=>void load()}/>} {next!==null&&<Button label="Load more" secondary disabled={loading} onPress={()=>void load(next)}/>}</View>;
 const empty=loading?<ActivityIndicator color={c.brand}/>:!error?<Text style={s.muted}>No results.</Text>:null;
 return <View style={s.fill}><Header title={page==='applications'?'Store applications':page==='stores'?'Manage stores':page==='users'?'Manage users':'Audit log'} back={back}/>
 {page==='stores'&&<View style={s.filters}>{(['approved','suspended','rejected'] as Status[]).map(status=><Pressable key={status} accessibilityRole="tab" accessibilityState={{selected:filter===status}} onPress={()=>setFilter(status)} style={s.filter}><Text style={filter===status?s.status:s.muted}>{labels[status]}</Text></Pressable>)}</View>}
 {page==='users'&&<View style={s.search}><TextInput accessibilityLabel="Search users" placeholder="Search name or email" placeholderTextColor={c.muted} value={search} onChangeText={setSearch} maxLength={80} onSubmitEditing={()=>setQuery(search.trim())} returnKeyType="search" style={[s.input,s.fill]}/><Pressable accessibilityRole="button" accessibilityLabel="Search" onPress={()=>setQuery(search.trim())} style={s.iconButton}><Ionicons name="search-outline" size={24} color={c.brand}/></Pressable></View>}
 {(page==='applications'||page==='stores')?<FlatList data={shops} keyExtractor={i=>String(i.id)} contentContainerStyle={s.content} refreshing={loading} onRefresh={()=>void load()} ListEmptyComponent={empty} ListFooterComponent={footer} renderItem={({item})=><Row label={item.name} icon="storefront-outline" detail={item.owner.email+' · '+labels[item.status]} onPress={()=>openShop(item)}/>}/>:page==='users'?<FlatList data={users} keyExtractor={i=>String(i.id)} contentContainerStyle={s.content} refreshing={loading} onRefresh={()=>void load()} ListEmptyComponent={empty} ListFooterComponent={footer} renderItem={({item})=><Row label={item.name} icon="person-outline" detail={item.email+' · '+(item.is_admin?'Admin':item.role)} onPress={()=>{setSelectedUser(item);go('user');}}/>}/>:<FlatList data={events} keyExtractor={i=>String(i.id)} contentContainerStyle={s.content} refreshing={loading} onRefresh={()=>void load()} ListEmptyComponent={empty} ListFooterComponent={footer} renderItem={({item})=><View style={s.audit}><Text style={s.title}>{item.action.replace(/_/g,' ')}</Text><Text style={s.label}>{item.store_name??'Store'} · {item.actor_name??'Unknown actor'}</Text><Text style={s.muted}>{item.from_status??'—'} → {item.to_status??'—'} · {date(item.created_at)}</Text>{item.reason&&<Text style={s.muted}>{item.reason}</Text>}</View>}/>}
 </View>;
}
const s=StyleSheet.create({fill:{flex:1},header:{paddingHorizontal:20,paddingVertical:12,flexDirection:'row',alignItems:'center',gap:8,minHeight:56},heading:{fontSize:24,fontWeight:'700',color:c.text,letterSpacing:-.5},content:{paddingHorizontal:20,paddingVertical:12,gap:12},title:{fontSize:16,fontWeight:'600',color:c.text},label:{fontSize:16,color:c.text},muted:{fontSize:13,color:c.muted,lineHeight:19},status:{fontSize:14,color:c.brand,fontWeight:'500'},group:{gap:6},divider:{height:StyleSheet.hairlineWidth,backgroundColor:c.line,marginVertical:8},rowLink:{flexDirection:'row',alignItems:'center',gap:12,minHeight:60,paddingVertical:12,borderBottomColor:c.line,borderBottomWidth:StyleSheet.hairlineWidth},iconButton:{minWidth:48,minHeight:48,alignItems:'center',justifyContent:'center'},stats:{flexDirection:'row',flexWrap:'wrap',rowGap:24,paddingVertical:12},stat:{width:'50%',paddingRight:10,gap:5},number:{fontSize:32,fontWeight:'700',color:c.text},button:{minHeight:52,borderRadius:12,backgroundColor:c.brand,padding:12,alignItems:'center',justifyContent:'center'},secondary:{backgroundColor:c.background},buttonText:{fontSize:15,fontWeight:'600',color:'#fff'},link:{fontSize:15,color:c.brand},disabled:{opacity:.45},input:{minHeight:50,borderWidth:1,borderColor:c.inputBorder,borderRadius:10,paddingHorizontal:12,paddingVertical:10,fontSize:16,color:c.text},multiline:{minHeight:90,textAlignVertical:'top'},bottom:{paddingHorizontal:20,paddingVertical:12,gap:8},filters:{flexDirection:'row',justifyContent:'space-between',paddingHorizontal:20,borderBottomColor:c.line,borderBottomWidth:StyleSheet.hairlineWidth},filter:{minHeight:48,justifyContent:'center'},search:{flexDirection:'row',alignItems:'center',paddingHorizontal:20,gap:8},audit:{gap:6,paddingVertical:12,borderBottomColor:c.line,borderBottomWidth:StyleSheet.hairlineWidth}});
