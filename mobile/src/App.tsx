import React, {useEffect, useState} from 'react';
import { ActivityIndicator, AppState, Pressable, StatusBar, StyleSheet, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { CatalogScreen } from './features/catalog/screen';
import { colors } from './core/theme/colors';
import {clearDocumentCache} from './features/admin/document';
export default function App() {
  const [ready,setReady]=useState(false),[failed,setFailed]=useState(false),[foreground,setForeground]=useState(AppState.currentState==='active'||AppState.currentState===null);
  function clean(){try{clearDocumentCache();setFailed(false);setReady(true);}catch{setFailed(true);}}
  useEffect(()=>{clean();const sub=AppState.addEventListener('change',state=>setForeground(state==='active'));return()=>sub.remove();},[]);
  return <SafeAreaProvider><SafeAreaView style={styles.root} edges={['top','bottom','left','right']}>
    <StatusBar barStyle="dark-content" backgroundColor={colors.background}/>
    {ready?<CatalogScreen/>:<View style={styles.center}>{failed?<><Text style={{color:colors.text}}>Could not clear temporary private documents.</Text><Pressable accessibilityRole="button" onPress={clean}><Text style={{color:colors.brand,padding:16}}>Try again</Text></Pressable></>:<ActivityIndicator color={colors.brand}/>}</View>}
    {!foreground&&<View accessible={false} style={styles.privacy}/>}
  </SafeAreaView></SafeAreaProvider>;
}
const styles = StyleSheet.create({root:{flex:1,backgroundColor:colors.background},center:{flex:1,alignItems:'center',justifyContent:'center',padding:20},privacy:{...StyleSheet.absoluteFillObject,backgroundColor:colors.background,zIndex:100,elevation:100}});
