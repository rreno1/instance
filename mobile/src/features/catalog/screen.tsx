import React from 'react';
import {ActivityIndicator,FlatList,Pressable,StyleSheet,Text,TextInput,View} from 'react-native';
import { useCatalog } from './use-catalog';
import { colors } from '../../core/theme/colors';
import { formatMoney } from '../../core/format/money';

export function CatalogScreen() {
  const {query, changeQuery, rows, cursor, loading, error, loadMore, retry} = useCatalog();
  return <View style={styles.root}>
    <FlatList data={rows} keyExtractor={item=>String(item.id)}
      contentContainerStyle={styles.content}
      keyboardShouldPersistTaps="handled"
      ListHeaderComponent={<View style={styles.heading}><Text style={styles.brand}>tabo.</Text><Text style={styles.title}>Discover local food</Text></View>}
      renderItem={({item})=><View style={styles.item}><Text style={styles.shop}>{item.shopName}</Text><Text style={styles.name}>{item.name}</Text>{!!item.description&&<Text style={styles.muted}>{item.description}</Text>}<Text style={styles.price}>{formatMoney(item.price_cents)}</Text></View>}
      ListEmptyComponent={!loading&&!error?<Text style={styles.muted}>No items found.</Text>:null}
      ListFooterComponent={<View style={styles.footer}>{loading&&<ActivityIndicator accessibilityLabel="Loading market" color={colors.brand}/>}{!!error&&<><Text accessibilityRole="alert" style={styles.muted}>{error}</Text><Pressable accessibilityRole="button" style={styles.button} onPress={retry}><Text style={styles.buttonText}>Try again</Text></Pressable></>}{!loading&&!error&&cursor!==null&&<Pressable accessibilityRole="button" style={styles.button} onPress={loadMore}><Text style={styles.buttonText}>Load more</Text></Pressable>}</View>}/>
    <View style={styles.bottom}><TextInput accessibilityLabel="Search shops and dishes" placeholder="Search shops and dishes" value={query} onChangeText={changeQuery} maxLength={80} returnKeyType="search" style={styles.search}/></View>
  </View>;
}
const styles=StyleSheet.create({
 root:{flex:1},content:{padding:16,gap:12},heading:{gap:12,paddingVertical:12},
 brand:{fontSize:24,fontWeight:'800',color:colors.brand},title:{fontSize:30,fontWeight:'800',color:colors.text},
 item:{backgroundColor:colors.surface,padding:16,borderRadius:16,gap:5,borderWidth:1,borderColor:colors.line},
 shop:{fontSize:13,color:colors.muted},name:{fontSize:18,fontWeight:'700',color:colors.text},
 muted:{fontSize:15,color:colors.muted},price:{fontSize:18,fontWeight:'800',color:colors.brand,marginTop:4},
 footer:{gap:12,paddingVertical:12},button:{minHeight:48,backgroundColor:colors.brand,borderRadius:12,justifyContent:'center',alignItems:'center'},buttonText:{color:colors.surface,fontWeight:'700',fontSize:16},
 bottom:{padding:12,backgroundColor:colors.background,borderTopWidth:1,borderColor:colors.line},
 search:{minHeight:52,paddingHorizontal:16,borderRadius:16,borderColor:colors.inputBorder,borderWidth:1,backgroundColor:colors.surface,fontSize:16,color:colors.text}
});
