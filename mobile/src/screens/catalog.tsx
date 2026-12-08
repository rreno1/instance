import React, {useEffect,useRef,useState} from 'react';
import {ActivityIndicator,FlatList,Pressable,StyleSheet,Text,TextInput,View} from 'react-native';
import {getCatalog,Product} from '../api/catalog';

type Row = Product & {shopName:string};
const pesos = new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'});
export function CatalogScreen() {
  const [query,setQuery] = useState('');
  const [rows,setRows] = useState<Row[]>([]);
  const [cursor,setCursor] = useState<number|null>(null);
  const [loading,setLoading] = useState(true);
  const [error,setError] = useState('');
  const [retry,setRetry] = useState(0);
  const request = useRef<AbortController|null>(null);
  const busy = useRef(false);

  async function load(search:string,after:number|null) {
    if(busy.current && after!==null) return;
    request.current?.abort();
    const controller = new AbortController();
    request.current = controller;
    busy.current = true;
    setLoading(true);
    setError('');
    try {
      const result = await getCatalog(search,after,controller.signal);
      if(controller.signal.aborted) return;
      const next = result.shops.flatMap(shop=>shop.items.map(item=>({...item,shopName:shop.name})));
      setRows(previous=>after===null?next:[...new Map([...previous,...next].map(item=>[item.id,item])).values()]);
      setCursor(result.next_after);
    } catch(e) {
      if(!controller.signal.aborted) setError(e instanceof Error?e.message:'Unable to load market.');
    } finally {
      if(request.current===controller && !controller.signal.aborted) {
        busy.current=false;
        setLoading(false);
      }
    }
  }
  useEffect(()=>{
    setRows([]);setCursor(null);setError('');setLoading(true);
    const timer=setTimeout(()=>{void load(query,null)},250);
    return ()=>{clearTimeout(timer);request.current?.abort();busy.current=false};
  },[query,retry]);
  return <View style={styles.root}>
    <FlatList data={rows} keyExtractor={item=>String(item.id)}
      contentContainerStyle={styles.content}
      keyboardShouldPersistTaps="handled"
      ListHeaderComponent={<View style={styles.heading}><Text style={styles.brand}>tabo.</Text><Text style={styles.title}>Discover local food</Text></View>}
      renderItem={({item})=><View style={styles.item}><Text style={styles.shop}>{item.shopName}</Text><Text style={styles.name}>{item.name}</Text>{!!item.description&&<Text style={styles.muted}>{item.description}</Text>}<Text style={styles.price}>{pesos.format(item.price_cents/100)}</Text></View>}
      ListEmptyComponent={!loading&&!error?<Text style={styles.muted}>No items found.</Text>:null}
      ListFooterComponent={<View style={styles.footer}>{loading&&<ActivityIndicator accessibilityLabel="Loading market" color="#16513b"/>}{!!error&&<><Text accessibilityRole="alert" style={styles.muted}>{error}</Text><Pressable accessibilityRole="button" style={styles.button} onPress={()=>setRetry(x=>x+1)}><Text style={styles.buttonText}>Try again</Text></Pressable></>}{!loading&&!error&&cursor!==null&&<Pressable accessibilityRole="button" style={styles.button} onPress={()=>void load(query,cursor)}><Text style={styles.buttonText}>Load more</Text></Pressable>}</View>}/>
    <View style={styles.bottom}><TextInput accessibilityLabel="Search shops and dishes" placeholder="Search shops and dishes" value={query} onChangeText={setQuery} maxLength={80} returnKeyType="search" style={styles.search}/></View>
  </View>;
}
const styles=StyleSheet.create({
 root:{flex:1},content:{padding:16,gap:12},heading:{gap:12,paddingVertical:12},
 brand:{fontSize:24,fontWeight:'800',color:'#16513b'},title:{fontSize:30,fontWeight:'800',color:'#142b20'},
 item:{backgroundColor:'#fff',padding:16,borderRadius:16,gap:5,borderWidth:1,borderColor:'#dce5da'},
 shop:{fontSize:13,color:'#52675a'},name:{fontSize:18,fontWeight:'700',color:'#142b20'},
 muted:{fontSize:15,color:'#52675a'},price:{fontSize:18,fontWeight:'800',color:'#16513b',marginTop:4},
 footer:{gap:12,paddingVertical:12},button:{minHeight:48,backgroundColor:'#16513b',borderRadius:12,justifyContent:'center',alignItems:'center'},buttonText:{color:'#fff',fontWeight:'700',fontSize:16},
 bottom:{padding:12,backgroundColor:'#f5f7f2',borderTopWidth:1,borderColor:'#dce5da'},
 search:{minHeight:52,paddingHorizontal:16,borderRadius:16,borderColor:'#cad9cd',borderWidth:1,backgroundColor:'#fff',fontSize:16,color:'#142b20'}
});
