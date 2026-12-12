import React,{useEffect,useState} from 'react';
import {ActivityIndicator,AppState,Image,Pressable,StyleSheet,Text,View} from 'react-native';
import {Directory,File,Paths} from 'expo-file-system';
import * as Crypto from 'expo-crypto';
import Pdf from 'react-native-pdf';
import {requestDocument,message} from '../../core/api/request';
import {colors as c} from '../../core/theme/colors';

const folder=()=>new Directory(Paths.cache,'tabo-private-admin-documents');
export function clearDocumentCache(){const dir=folder();if(dir.exists)dir.delete();}
function kind(bytes:Uint8Array):'pdf'|'png'|'jpg'{
 if(bytes[0]===37&&bytes[1]===80&&bytes[2]===68&&bytes[3]===70&&bytes[4]===45)return 'pdf';
 if(bytes[0]===137&&bytes[1]===80&&bytes[2]===78&&bytes[3]===71&&bytes[4]===13&&bytes[5]===10&&bytes[6]===26&&bytes[7]===10)return 'png';
 if(bytes[0]===255&&bytes[1]===216&&bytes[2]===255)return 'jpg';
 throw Error('Unsupported document type.');
}
export function PrivateDocument({id,token,onBack,onViewed}:{id:number;token:string;onBack:()=>void;onViewed:()=>void}){
 const [file,setFile]=useState<{uri:string;type:'pdf'|'png'|'jpg'}|null>(null),[error,setError]=useState(''),[attempt,setAttempt]=useState(0);
 useEffect(()=>{const sub=AppState.addEventListener('change',state=>{if(state!=='active')onBack();});return()=>sub.remove();},[onBack]);
 useEffect(()=>{
  let active=true;let saved:File|undefined;
  setFile(null);setError('');
  async function load(){try{
    const bytes=await requestDocument('/api/v1/admin/store-applications/'+id+'/document',token);
    if(!active)return;const type=kind(bytes);const dir=folder();dir.create({idempotent:true,intermediates:true});
    saved=new File(dir,Crypto.randomUUID()+'.'+type);saved.create({overwrite:false});saved.write(bytes);
    if(active)setFile({uri:saved.uri,type});
  }catch(e){if(active)setError(message(e));try{if(saved?.exists)saved.delete();}catch{}}}
  void load();
  return()=>{active=false;try{if(saved?.exists)saved.delete();}catch{}};
 },[id,token,attempt]);
 return <View style={s.fill}><View style={s.header}><Pressable accessibilityRole="button" onPress={onBack} style={s.back}><Text style={s.link}>Back</Text></Pressable><Text style={s.heading}>Business document</Text></View>
 {error?<View style={s.center}><Text accessibilityRole="alert" style={s.muted}>{error}</Text><Pressable onPress={()=>setAttempt(n=>n+1)} style={s.back}><Text style={s.link}>Try again</Text></Pressable></View>:!file?<ActivityIndicator style={s.fill} color={c.brand}/>:file.type==='pdf'?<Pdf source={{uri:file.uri,cache:false}} trustAllCerts={false} style={s.fill} onLoadComplete={()=>onViewed()} onError={()=>setError('Could not display this PDF.')} onPressLink={()=>{}}/>:<Image source={{uri:file.uri}} style={s.fill} resizeMode="contain" accessibilityLabel="Business document" onLoad={()=>onViewed()} onError={()=>setError('Could not display this image.')}/>}
 </View>;
}
const s=StyleSheet.create({fill:{flex:1,backgroundColor:'#fff'},header:{flexDirection:'row',alignItems:'center',paddingHorizontal:20,minHeight:56,gap:12},heading:{fontSize:20,fontWeight:'600',color:c.text},back:{minHeight:48,justifyContent:'center'},link:{fontSize:15,color:c.brand},center:{padding:20,gap:12},muted:{fontSize:14,color:c.muted}});
