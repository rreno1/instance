import React,{useEffect,useRef,useState} from 'react';
import {Alert,KeyboardAvoidingView,Platform,Pressable,ScrollView,StyleSheet,Text,TextInput,View} from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import {apiUrl} from '../../core/api/url';
import {ApiError,request,message} from '../../core/api/request';
import {colors as c} from '../../core/theme/colors';
import type {Payment,Profile,Session,User} from './types';
import {StoreRegistration} from '../store/enrollment';

type Mode='login'|'register'|'verify'|'forgot'|'reset';
function Field({label,value,onChange,secret=false,email=false,phone=false,code=false,placeholder,maxLength=500,editable=true}:{label:string;value:string;onChange:(v:string)=>void;secret?:boolean;email?:boolean;phone?:boolean;code?:boolean;placeholder?:string;maxLength?:number;editable?:boolean}){
 return <View style={s.field}><Text style={s.label}>{label}</Text><TextInput accessibilityLabel={label} style={s.input} value={value} onChangeText={onChange} placeholder={placeholder} placeholderTextColor={c.muted} secureTextEntry={secret} keyboardType={email?'email-address':phone?'phone-pad':code?'number-pad':'default'} autoCapitalize={secret||email||code?'none':'sentences'} autoCorrect={!secret&&!email&&!code} maxLength={maxLength} editable={editable}/></View>;
}
function Button({label,onPress,disabled=false}:{label:string;onPress:()=>void;disabled?:boolean}){return <Pressable accessibilityRole="button" accessibilityState={{disabled}} disabled={disabled} onPress={onPress} style={[s.button,disabled&&s.disabled]}><Text style={s.buttonText}>{label}</Text></Pressable>;}
function Link({label,onPress,disabled=false}:{label:string;onPress:()=>void;disabled?:boolean}){return <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={[s.linkButton,disabled&&s.disabled]}><Text style={s.link}>{label}</Text></Pressable>;}
export function parseRecovery(value:string):{email:string;token:string}{
  let url:URL;
  try{url=new URL(value.trim());}catch{throw new Error('Paste the complete password reset link from your email.');}
  const origin=apiUrl('/api/v1/session').origin;
  if(url.origin!==origin||url.protocol!=='https:'||url.username||url.password||url.pathname!=='/auth/reset-password')throw new Error('Use a password reset link from your Tabo server.');
  const params=url.hash?new URLSearchParams(url.hash.slice(1)):url.searchParams;
  const token=params.get('token'),email=params.get('email');
  if(!token||token.length>255||!email||email.length>254)throw new Error('This reset link is incomplete.');
  return {email,token};
}
function ProfileForm({session,onSession,onDone,onSignOut}:{session:Session;onSession:(s:Session)=>Promise<void>;onDone:()=>void;onSignOut:()=>Promise<void>}){
  const [name,setName]=useState(session.profile?.name??session.user.name),[phone,setPhone]=useState(session.profile?.phone??''),[address,setAddress]=useState(session.profile?.address??''),[payment,setPayment]=useState<Payment>(session.profile?.payment_preference??'cash'),[busy,setBusy]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState('');
  const gate=useRef(false);
  async function save(){if(gate.current)return;gate.current=true;setBusy(true);setError('');setNotice('');
    try{const r=await request<{profile:Profile}>('/api/v1/customer/profile',session.token,'PUT',{name:name.trim(),phone:phone.trim(),address:address.trim()||null,payment_preference:payment});
      await onSession({...session,user:{...session.user,onboarding_complete:true},profile:r.profile});setNotice('Profile saved.');onDone();
    }catch(e){setError(message(e));}finally{gate.current=false;setBusy(false);}
  }
  async function logout(){if(gate.current)return;gate.current=true;setBusy(true);try{await onSignOut();}catch(e){Alert.alert('Sign out',e instanceof Error?e.message:'Could not sign out.');}finally{gate.current=false;setBusy(false);}}
  return <>
    <Text style={s.heading}>{session.profile?'Account':'Complete your profile'}</Text><Text style={s.muted}>{session.user.email}</Text>
    <Field label="Name" value={name} onChange={setName} maxLength={120} editable={!busy}/>
    <Field label="Contact number" value={phone} onChange={setPhone} phone maxLength={30} editable={!busy}/>
    <Field label="Delivery address (optional)" value={address} onChange={setAddress} maxLength={500} editable={!busy}/>
    <Text style={s.label}>Preferred payment</Text><View style={s.row}>{(['cash','e_wallet'] as const).map(p=><Pressable key={p} accessibilityRole="radio" accessibilityState={{selected:payment===p,disabled:busy}} disabled={busy} style={[s.choice,payment===p&&s.selected]} onPress={()=>setPayment(p)}><Ionicons name={p==='cash'?'cash-outline':'wallet-outline'} color={c.brand} size={22}/><Text style={s.label}>{p==='cash'?'Cash':'E-wallet'}</Text></Pressable>)}</View>
    {error&&<Text accessibilityRole="alert" style={s.muted}>{error}</Text>}{notice&&<Text style={s.link}>{notice}</Text>}
    <Button label={busy?'Saving…':session.profile?'Save changes':'Continue'} disabled={busy||!name.trim()||phone.replace(/\D/g,'').length<7} onPress={()=>void save()}/>
    <View style={s.divider}/><Link label="Sign out" disabled={busy} onPress={()=>Alert.alert('Sign out?','Your account will be disconnected from this device.',[{text:'Cancel',style:'cancel'},{text:'Sign out',style:'destructive',onPress:()=>void logout()}])}/>
  </>;
}
export function CustomerAccount({session,onSession,onSignOut,onDone}:{session:Session|null;onSession:(s:Session)=>Promise<void>;onSignOut:()=>Promise<void>;onDone:()=>void}){
 const [mode,setMode]=useState<Mode>('login'),[name,setName]=useState(''),[email,setEmail]=useState(''),[password,setPassword]=useState(''),[confirm,setConfirm]=useState(''),[code,setCode]=useState(''),[resetLink,setResetLink]=useState(''),[error,setError]=useState(''),[notice,setNotice]=useState(''),[busy,setBusy]=useState(false);
 const gate=useRef(false);
 const [storeRegistration,setStoreRegistration]=useState(false);
 useEffect(()=>{if(session){setPassword('');setConfirm('');setResetLink('');setCode('');}},[session]);
 function switchMode(next:Mode){if(gate.current)return;setMode(next);setPassword('');setConfirm('');setResetLink('');setCode('');setError('');setNotice('');}
 async function action(kind:Mode|'resend'){
   if(gate.current)return;gate.current=true;setBusy(true);setError('');setNotice('');
   try{
     const mail=email.trim();
     if(kind==='login'){
       const r=await request<{user:User;token:string}>('/api/v1/auth/login',undefined,'POST',{email:mail,password});
       setPassword('');
       if(!['customer','store','admin'].includes(r.user.role)){await request('/api/v1/auth/logout',r.token,'POST').catch(()=>{});throw new ApiError('This account workspace is not available yet.',403);}
       try{const data=r.user.role==='customer'?await request<{profile:Profile|null}>('/api/v1/customer/profile',r.token):{profile:null};await onSession({user:r.user,token:r.token,profile:data.profile});if(data.profile||r.user.role!=='customer')onDone();}
       catch(e){await request('/api/v1/auth/logout',r.token,'POST').catch(()=>{});throw e;}
     }else if(kind==='register'){
       await request('/api/v1/auth/register',undefined,'POST',{name:name.trim(),email:mail,password,password_confirmation:confirm});
       setPassword('');setConfirm('');setMode('verify');setNotice('If this address is eligible, check your email for a six-digit code.');
     }else if(kind==='verify'){
       await request('/api/v1/auth/verify-email',undefined,'POST',{email:mail,code:code.trim()});
       setCode('');setMode('login');setNotice('Email verified. Sign in to continue.');
     }else if(kind==='resend'){
       await request('/api/v1/auth/resend-verification',undefined,'POST',{email:mail});setNotice('If an unverified account matches, a new code will be sent.');
     }else if(kind==='forgot'){
       await request('/api/v1/auth/forgot-password',undefined,'POST',{email:mail});setMode('reset');setNotice('If an account matches, check your email for the reset link.');
     }else{
       let recovery:{email:string;token:string};
       try{recovery=parseRecovery(resetLink);}catch(e){setError(e instanceof Error?e.message:'Invalid recovery link.');return;}
       await request('/api/v1/auth/reset-password',undefined,'POST',{...recovery,password,password_confirmation:confirm});
       setEmail(recovery.email);setResetLink('');setPassword('');setConfirm('');setMode('login');setNotice('Password updated. Sign in again.');
     }
   }catch(e){
     if(e instanceof ApiError&&e.code==='email_not_verified'){setMode('verify');setPassword('');setNotice('Verify your email before signing in.');}
     else setError(message(e));
   }finally{gate.current=false;setBusy(false);}
 }
 const heading={login:'Sign in',register:'Create account',verify:'Verify email',forgot:'Forgot password',reset:'Reset password'}[mode];
 const passwordMode=mode==='register'||mode==='reset';
 const disabled=busy||(mode!=='reset'&&!email.trim())||(mode==='register'&&!name.trim())||(mode==='login'&&!password)||(passwordMode&&(password.length<15||password!==confirm))||(mode==='verify'&&!/^\d{6}$/.test(code))||(mode==='reset'&&!resetLink.trim());
 if(!session&&storeRegistration)return <StoreRegistration onBack={()=>setStoreRegistration(false)} onSubmitted={(mail,sent)=>{setStoreRegistration(false);setEmail(mail);setMode('verify');setPassword('');setConfirm('');setCode('');setError('');setNotice(sent?'Check your email for a six-digit code.':'Your application was received. Use Resend code to verify your email.');}}/>;
 return <KeyboardAvoidingView style={s.fill} behavior={Platform.OS==='ios'?'padding':undefined}><ScrollView style={s.fill} contentContainerStyle={s.content} keyboardShouldPersistTaps="handled">
 {session?<ProfileForm key={session.user.id} session={session} onSession={onSession} onDone={onDone} onSignOut={onSignOut}/>:<>
   <Text style={s.heading}>{heading}</Text>
   {mode==='register'&&<Field label="Name" value={name} onChange={setName} maxLength={120} editable={!busy}/>}
   {mode!=='reset'&&<Field label="Email" value={email} onChange={setEmail} email maxLength={254} editable={!busy}/>}
   {mode==='reset'&&<Field label="Password reset link" value={resetLink} onChange={setResetLink} secret placeholder="Paste the complete link" maxLength={2048} editable={!busy}/>}
   {(mode==='login'||passwordMode)&&<Field label={mode==='reset'?'New password':'Password'} value={password} onChange={setPassword} secret maxLength={128} editable={!busy}/>}
   {passwordMode&&<><Text style={s.muted}>Use at least 15 characters.</Text><Field label="Confirm password" value={confirm} onChange={setConfirm} secret maxLength={128} editable={!busy}/></>}
   {mode==='verify'&&<Field label="Six-digit code" value={code} onChange={setCode} code maxLength={6} editable={!busy}/>}
   {error&&<Text accessibilityRole="alert" style={s.muted}>{error}</Text>}{notice&&<Text style={s.link}>{notice}</Text>}
   <Button label={busy?'Please wait…':mode==='forgot'?'Send reset link':heading} disabled={disabled} onPress={()=>void action(mode)}/>
   {mode==='login'?<><Link label="Create an account" disabled={busy} onPress={()=>switchMode('register')}/><Link label="Register an invited store" disabled={busy} onPress={()=>{switchMode('login');setStoreRegistration(true);}}/><Link label="Forgot password?" disabled={busy} onPress={()=>switchMode('forgot')}/><Link label="Verify email" disabled={busy} onPress={()=>switchMode('verify')}/></>:<>
     {mode==='verify'&&<Link label="Resend code" disabled={busy||!email.trim()} onPress={()=>void action('resend')}/>}
     {mode==='forgot'&&<Link label="I already have a reset link" disabled={busy} onPress={()=>switchMode('reset')}/>}
     <Link label="Back to sign in" disabled={busy} onPress={()=>switchMode('login')}/>
   </>}
 </>}
 </ScrollView></KeyboardAvoidingView>;
}
const s=StyleSheet.create({fill:{flex:1},content:{padding:20,gap:16},heading:{fontSize:24,fontWeight:'700',color:c.text,letterSpacing:-.5},label:{fontSize:15,fontWeight:'500',color:c.text},muted:{fontSize:14,color:c.muted,lineHeight:21},field:{gap:7},input:{minHeight:50,borderWidth:1,borderColor:c.inputBorder,borderRadius:10,paddingHorizontal:12,paddingVertical:10,color:c.text,fontSize:16},button:{minHeight:52,borderRadius:12,backgroundColor:c.brand,alignItems:'center',justifyContent:'center',padding:12},buttonText:{fontSize:15,fontWeight:'600',color:'#fff'},linkButton:{minHeight:48,justifyContent:'center'},link:{fontSize:15,color:c.brand},disabled:{opacity:.45},row:{flexDirection:'row',gap:10},choice:{flex:1,minHeight:68,borderWidth:1,borderColor:c.line,borderRadius:12,alignItems:'center',justifyContent:'center',gap:5},selected:{borderColor:c.brand,backgroundColor:c.soft},divider:{height:StyleSheet.hairlineWidth,backgroundColor:c.line}});
