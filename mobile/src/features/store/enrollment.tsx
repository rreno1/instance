import React,{useRef,useState} from 'react';
import {Alert,KeyboardAvoidingView,Platform,Pressable,ScrollView,StyleSheet,Switch,Text,TextInput,View} from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import * as DocumentPicker from 'expo-document-picker';
import {apiUrl} from '../../core/api/url';
import {ApiError,request,message} from '../../core/api/request';
import {colors as c} from '../../core/theme/colors';

type Asset=DocumentPicker.DocumentPickerAsset;
type Application={name:string;description:string|null;contact_phone:string|null;pickup_address:string|null;offers_pickup:boolean|number;offers_delivery:boolean|number;delivery_fee_cents:number};
const imageTypes=['image/jpeg','image/png','image/webp'];
const proofTypes=['application/pdf','image/jpeg','image/png'];
const qrTypes=['image/jpeg','image/png'];
const mimeByExtension:Record<string,string>={pdf:'application/pdf',jpg:'image/jpeg',jpeg:'image/jpeg',png:'image/png',webp:'image/webp'};
function assetType(asset:Asset){return mimeByExtension[asset.name.split('.').pop()?.toLowerCase()??'']??asset.mimeType??'';}
async function choose(types:string[],limit:number):Promise<Asset|null>{
 const result=await DocumentPicker.getDocumentAsync({type:types,multiple:false,copyToCacheDirectory:false});
 if(result.canceled)return null;
 const asset=result.assets[0];
 if(!asset||!types.includes(assetType(asset)))throw Error('Choose a supported file format.');
 if(asset.size!==undefined&&(asset.size<=0||asset.size>limit*1024*1024))throw Error('Choose a file no larger than '+limit+' MB.');
 return asset;
}
function appendFile(form:FormData,key:string,asset:Asset){form.append(key,{uri:asset.uri,name:asset.name,type:assetType(asset)} as unknown as Blob);}
function invitationToken(raw:string){
 let url:URL;
 try{url=new URL(raw.trim());}catch{throw Error('Paste the complete invitation link.');}
 if(url.protocol!=='https:'||url.origin!==apiUrl('/api/v1/session').origin||url.username||url.password||url.pathname!=='/store/register')throw Error('Use an invitation from your Tabo server.');
 const token=new URLSearchParams(url.hash.slice(1)).get('token');
 if(!token||!(/^[0-9a-f]{64}$/).test(token))throw Error('The invitation is incomplete.');
 return token;
}
const pesos=(v:string)=>/^\d+(?:\.\d{1,2})?$/.test(v.trim())?Math.round(Number(v)*100):NaN;
function Field({label,value,onChange,secret=false,email=false,phone=false,numeric=false,multiline=false,max=500,disabled=false}:{label:string;value:string;onChange:(v:string)=>void;secret?:boolean;email?:boolean;phone?:boolean;numeric?:boolean;multiline?:boolean;max?:number;disabled?:boolean}){
 return <View style={s.group}><Text style={s.label}>{label}</Text><TextInput accessibilityLabel={label} value={value} onChangeText={onChange} style={[s.input,multiline&&s.multiline]} editable={!disabled} secureTextEntry={secret} keyboardType={email?'email-address':phone?'phone-pad':numeric?'decimal-pad':'default'} autoCapitalize={secret||email?'none':'sentences'} autoCorrect={!secret&&!email} multiline={multiline} maxLength={max}/></View>;
}
function Button({label,onPress,disabled=false,secondary=false}:{label:string;onPress:()=>void;disabled?:boolean;secondary?:boolean}){return <Pressable accessibilityRole="button" accessibilityState={{disabled}} disabled={disabled} onPress={onPress} style={[s.button,secondary&&s.secondary,disabled&&s.disabled]}><Text style={secondary?s.link:s.buttonText}>{label}</Text></Pressable>;}
function Toggle({label,value,onChange,disabled=false}:{label:string;value:boolean;onChange:(v:boolean)=>void;disabled?:boolean}){return <View style={s.row}><Text style={[s.label,s.fill]}>{label}</Text><Switch accessibilityLabel={label} value={value} onValueChange={onChange} disabled={disabled} trackColor={{true:c.brand,false:'#d8d8d8'}} thumbColor="#fff"/></View>;}
function FileField({label,asset,onSelect,disabled,help}:{label:string;asset:Asset|null;onSelect:()=>void;disabled:boolean;help:string}){return <View style={s.group}><Text style={s.label}>{label}</Text><Pressable accessibilityRole="button" accessibilityLabel={'Choose '+label} onPress={onSelect} disabled={disabled} style={s.file}><Ionicons name={asset?'document-outline':'cloud-upload-outline'} size={24} color={c.brand}/><View style={s.fill}><Text style={s.link} numberOfLines={2}>{asset?.name??'Choose file'}</Text><Text style={s.muted}>{help}</Text></View></Pressable></View>;}
function ErrorText({error}:{error:string}){return error?<Text accessibilityRole="alert" style={s.muted}>{error}</Text>:null;}
function Frame({children}:{children:React.ReactNode}){return <KeyboardAvoidingView style={s.fill} behavior={Platform.OS==='ios'?'padding':undefined}><ScrollView style={s.fill} contentContainerStyle={s.content} keyboardShouldPersistTaps="handled">{children}</ScrollView></KeyboardAvoidingView>;}
export function StoreRegistration({onSubmitted,onBack}:{onSubmitted:(email:string,verificationSent:boolean)=>void;onBack:()=>void}){
 const [step,setStep]=useState(1),[link,setLink]=useState(''),[name,setName]=useState(''),[email,setEmail]=useState(''),[store,setStore]=useState(''),[password,setPassword]=useState(''),[confirmation,setConfirmation]=useState(''),[proof,setProof]=useState<Asset|null>(null),[busy,setBusy]=useState(false),[picking,setPicking]=useState(false),[error,setError]=useState('');
 const gate=useRef(false),pickerGate=useRef(false);
 function next(){setError('');try{invitationToken(link);setStep(2);}catch(e){setError(e instanceof Error?e.message:'Invalid invitation.');}}
 async function pick(){if(pickerGate.current||gate.current)return;pickerGate.current=true;setPicking(true);setError('');try{const asset=await choose(proofTypes,5);if(asset)setProof(asset);}catch(e){setError(e instanceof Error?e.message:'Could not select proof.');}finally{pickerGate.current=false;setPicking(false);}}
 async function submit(){
  if(gate.current||pickerGate.current||!proof)return;
  gate.current=true;setBusy(true);setError('');
  try{
   let token:string;try{token=invitationToken(link);}catch(e){setError(e instanceof Error?e.message:'Invalid invitation.');return;}
   const form=new FormData();
   Object.entries({token,email:email.trim(),name:name.trim(),store_name:store.trim(),password,password_confirmation:confirmation}).forEach(([key,value])=>form.append(key,value));
   appendFile(form,'business_document',proof);
   const result=await request<{email:string;verification_sent:boolean}>('/api/v1/store-registration',undefined,'POST',form);
   setLink('');setPassword('');setConfirmation('');setProof(null);
   onSubmitted(result.email,result.verification_sent);
  }catch(e){setError(e instanceof ApiError?e.message:'Submission not confirmed. Check your email or try signing in before submitting again.');}
  finally{gate.current=false;setBusy(false);}
 }
 const valid=!!name.trim()&&!!email.trim()&&password.length>=15&&password===confirmation;
 return <Frame><Text style={s.heading}>Register your store</Text><View style={s.progress}>{[1,2].map(n=><View key={n} style={[s.progressSegment,n<=step&&s.progressActive]}/>)}</View>
 {step===1?<><Text style={s.muted}>Use the private invitation from a Tabo administrator.</Text><Field label="Invitation link" value={link} onChange={setLink} secret max={2048}/><Field label="Owner name" value={name} onChange={setName} max={120}/><Field label="Invited email" value={email} onChange={setEmail} email max={254}/><Field label="Password" value={password} onChange={setPassword} secret max={128}/><Text style={s.muted}>Use at least 15 characters.</Text><Field label="Confirm password" value={confirmation} onChange={setConfirmation} secret max={128}/><ErrorText error={error}/><Button label="Continue" disabled={!valid||!link.trim()} onPress={next}/><Button label="Back to sign in" secondary onPress={onBack}/></>:<>
 <Field label="Store name" value={store} onChange={setStore} max={120} disabled={busy||picking}/><FileField label="Business document" asset={proof} help="PDF, JPG or PNG · up to 5 MB" disabled={busy||picking} onSelect={()=>void pick()}/><Text style={s.muted}>Your email must be verified before an administrator can review your application.</Text><ErrorText error={error}/><Button label={busy?'Submitting…':'Submit application'} disabled={busy||picking||!store.trim()||!proof||!valid} onPress={()=>void submit()}/><Button label="Back" secondary disabled={busy||picking} onPress={()=>{setStep(1);setError('');}}/></>}
 </Frame>;
}
export function StoreOnboarding({application,token,onDone,onSignOut}:{application:Application;token:string;onDone:()=>void;onSignOut:()=>void}){
 const [step,setStep]=useState(1),[name,setName]=useState(application.name),[description,setDescription]=useState(application.description??''),[phone,setPhone]=useState(application.contact_phone??''),[pickup,setPickup]=useState(!!application.offers_pickup),[delivery,setDelivery]=useState(!!application.offers_delivery),[address,setAddress]=useState(application.pickup_address??''),[fee,setFee]=useState((Number(application.delivery_fee_cents||0)/100).toFixed(2)),[profile,setProfile]=useState<Asset|null>(null),[cover,setCover]=useState<Asset|null>(null),[qr,setQr]=useState<Asset|null>(null),[confirmed,setConfirmed]=useState(false),[busy,setBusy]=useState(false),[picking,setPicking]=useState(false),[error,setError]=useState('');
 const gate=useRef(false),pickerGate=useRef(false);
 const cents=delivery?pesos(fee):0;
 const valid=!!name.trim()&&!!description.trim()&&/^\+?[\d\s().-]{7,30}$/.test(phone.trim())&&phone.replace(/\D/g,'').length>=7&&(pickup||delivery)&&(!pickup||!!address.trim())&&Number.isSafeInteger(cents)&&cents>=0&&cents<=1000000;
 async function pick(kind:'profile'|'cover'|'qr'){if(pickerGate.current||gate.current)return;pickerGate.current=true;setPicking(true);setError('');try{const asset=await choose(kind==='qr'?qrTypes:imageTypes,kind==='qr'?2:5);if(asset){if(kind==='profile')setProfile(asset);else if(kind==='cover')setCover(asset);else{setQr(asset);setConfirmed(false);}}}catch(e){setError(e instanceof Error?e.message:'Could not select image.');}finally{pickerGate.current=false;setPicking(false);}}
 async function finish(){
  if(gate.current||pickerGate.current||!valid||!profile||!cover||(qr&&!confirmed))return;
  gate.current=true;setBusy(true);setError('');
  try{
   const form=new FormData();
   Object.entries({name:name.trim(),description:description.trim(),contact_phone:phone.trim(),pickup_address:pickup?address.trim():'',offers_pickup:pickup?'1':'0',offers_delivery:delivery?'1':'0',delivery_fee_cents:String(cents)}).forEach(([key,value])=>form.append(key,value));
   appendFile(form,'profile_image',profile);appendFile(form,'cover_image',cover);
   if(qr){appendFile(form,'wallet_qr',qr);form.append('wallet_owner_confirmed','1');}
   await request('/api/v1/store/onboarding',token,'POST',form);
   setProfile(null);setCover(null);setQr(null);onDone();
  }catch(e){setError(e instanceof ApiError?e.message:'Setup could not be confirmed. Refresh your store status before retrying.');}
  finally{gate.current=false;setBusy(false);}
 }
 const disabled=busy||picking;
 return <Frame><Text style={s.heading}>Set up your store</Text><Text style={s.status}>Application approved</Text><View style={s.progress}>{[1,2].map(n=><View key={n} style={[s.progressSegment,n<=step&&s.progressActive]}/>)}</View>
 {step===1?<><Field label="Store name" value={name} onChange={setName} max={120}/><Field label="Description" value={description} onChange={setDescription} max={1000} multiline/><Field label="Contact number" value={phone} onChange={setPhone} phone max={30}/><View style={s.divider}/><Toggle label="Pickup" value={pickup} onChange={setPickup}/>{pickup&&<Field label="Pickup address" value={address} onChange={setAddress}/>}<Toggle label="Delivery by store" value={delivery} onChange={setDelivery}/>{delivery&&<Field label="Delivery fee (₱)" value={fee} onChange={setFee} numeric max={12}/>}<Button label="Continue" disabled={!valid} onPress={()=>{setStep(2);setError('');}}/><Button label="Sign out" secondary onPress={onSignOut}/></>:<>
 <FileField label="Profile image" asset={profile} help="JPG, PNG or WebP · up to 5 MB" disabled={disabled} onSelect={()=>void pick('profile')}/><FileField label="Cover image" asset={cover} help="JPG, PNG or WebP · up to 5 MB" disabled={disabled} onSelect={()=>void pick('cover')}/><View style={s.divider}/><Text style={s.label}>Payment</Text><Text style={s.muted}>Cash is always available. Add a reusable Philippine wallet QR if you accept e-wallet payments.</Text><FileField label="Wallet QR (optional)" asset={qr} help="JPG or PNG · up to 2 MB" disabled={disabled} onSelect={()=>void pick('qr')}/>{qr&&<><Toggle label="This QR belongs to my store" value={confirmed} onChange={setConfirmed} disabled={disabled}/><Button label="Remove QR" secondary disabled={disabled} onPress={()=>{setQr(null);setConfirmed(false);}}/></>}<ErrorText error={error}/><Button label={busy?'Saving…':'Finish setup'} disabled={disabled||!profile||!cover||(!!qr&&!confirmed)||!valid} onPress={()=>Alert.alert('Finish setup?','Your store will remain closed until you choose to open it.',[{text:'Cancel',style:'cancel'},{text:'Finish setup',onPress:()=>void finish()}])}/><Button label="Back" secondary disabled={disabled} onPress={()=>{setStep(1);setError('');}}/><Button label="Refresh store status" secondary disabled={disabled} onPress={onDone}/></>}
 </Frame>;
}
const s=StyleSheet.create({fill:{flex:1},content:{padding:20,gap:16},heading:{fontSize:24,fontWeight:'700',color:c.text,letterSpacing:-.5},label:{fontSize:15,fontWeight:'500',color:c.text},muted:{fontSize:14,color:c.muted,lineHeight:21},status:{fontSize:14,color:c.brand},group:{gap:7},input:{minHeight:50,borderWidth:1,borderColor:c.inputBorder,borderRadius:10,padding:12,fontSize:16,color:c.text},multiline:{minHeight:90,textAlignVertical:'top'},row:{flexDirection:'row',alignItems:'center',gap:12},file:{flexDirection:'row',alignItems:'center',gap:12,borderWidth:1,borderColor:c.line,borderRadius:12,padding:14,minHeight:64},button:{minHeight:52,borderRadius:12,backgroundColor:c.brand,alignItems:'center',justifyContent:'center',padding:12},secondary:{backgroundColor:c.background},buttonText:{fontSize:15,fontWeight:'600',color:'#fff'},link:{fontSize:15,color:c.brand},disabled:{opacity:.45},divider:{height:StyleSheet.hairlineWidth,backgroundColor:c.line},progress:{flexDirection:'row',gap:6},progressSegment:{height:4,flex:1,borderRadius:2,backgroundColor:c.line},progressActive:{backgroundColor:c.brand}});
