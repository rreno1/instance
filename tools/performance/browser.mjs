import assert from 'node:assert/strict';
const {chromium} = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = new URL(process.argv[2] || 'http://127.0.0.1:8112');
assert.equal(base.protocol,'http:');
assert.equal(base.hostname,'127.0.0.1');
const browser=await chromium.launch({headless:true, executablePath:process.env.CHROMIUM_PATH || undefined, args:['--no-sandbox']});
try{
  for(const width of [390,1440]){
    const ctx=await browser.newContext({viewport:{width,height:860}});
    const page=await ctx.newPage(), errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await page.goto(base.href);
    await page.locator('#catalog [data-add]').first().waitFor();
    assert.equal(await page.locator('#catalog [data-add]').count(),30);
    const first=await page.locator('#catalog [data-add]').first().getAttribute('data-add');
    await page.getByRole('button',{name:'Next products'}).click();
    await page.waitForFunction(id=>document.querySelector('#catalog [data-add]')?.dataset.add!==id,first);
    assert.equal(await page.locator('#catalog [data-add]').count(),30);
    await page.getByRole('button',{name:'Previous products'}).click();
    await page.waitForFunction(id=>document.querySelector('#catalog [data-add]')?.dataset.add===id,first);
    await page.getByRole('button',{name:'Next products'}).click();
    await page.waitForFunction(id=>document.querySelector('#catalog [data-add]')?.dataset.add!==id,first);
    const target=page.locator('#catalog [data-add]').first();
    const product=await target.locator('xpath=ancestor::li//h4').innerText();
    await target.click();
    await page.getByRole('status').filter({hasText:/added to your cart/}).waitFor();
    await page.getByRole('searchbox',{name:'Search products or stores'}).fill('featured');
    await page.waitForFunction(()=>Array.from(document.querySelectorAll('#catalog h4')).length>0&&Array.from(document.querySelectorAll('#catalog h4')).every(el=>el.innerText.includes('Featured')));
    await page.getByRole('button',{name:'Store delivery',exact:true}).click();
    await page.waitForFunction(()=>!!document.querySelector('#catalog [data-add]')&&document.querySelector('#catalog')?.getAttribute('aria-busy')==='false');
    const getCart=page.waitForResponse(r=>r.url().includes('/api/v1/catalog/cart?') && r.ok());
    await page.goto(new URL('/cart',base).href);
    const res=await getCart, j=await res.json();
    assert.equal(j.shops[0].items.length,1);
    assert.equal(j.shops[0].items[0].name,product);
    await page.getByRole('heading',{name:'Items',exact:true}).waitFor();
    await page.getByText(product,{exact:true}).waitFor();
    assert.equal(await page.locator('#cart-count').innerText(),'1 item');
    assert.deepEqual(errors,[]);
    console.log(`PASS ${width}px: bounded product pages, search, filters and cart restoration across pages`);
    await ctx.close();
  }
}finally{await browser.close();}
