import React from 'react';
import { StatusBar, StyleSheet } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { CatalogScreen } from './screens/catalog';
export default function App() {
  return <SafeAreaProvider><SafeAreaView style={styles.root} edges={['top','bottom','left','right']}>
    <StatusBar barStyle="dark-content" backgroundColor="#f5f7f2"/>
    <CatalogScreen/>
  </SafeAreaView></SafeAreaProvider>;
}
const styles = StyleSheet.create({root:{flex:1,backgroundColor:'#f5f7f2'}});
