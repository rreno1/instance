import React from 'react';
import { StatusBar, StyleSheet } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { CatalogScreen } from './features/catalog/screen';
import { colors } from './core/theme/colors';
export default function App() {
  return <SafeAreaProvider><SafeAreaView style={styles.root} edges={['top','bottom','left','right']}>
    <StatusBar barStyle="dark-content" backgroundColor={colors.background}/>
    <CatalogScreen/>
  </SafeAreaView></SafeAreaProvider>;
}
const styles = StyleSheet.create({root:{flex:1,backgroundColor:colors.background}});
