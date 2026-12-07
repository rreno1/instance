import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {pathToFileURL} from 'node:url';

const base = new URL(process.argv[2]);
assert(base.protocol === 'http:' && base.hostname === '127.0.0.1' && !base.username && !base.password);
const password = (await readFile(process.argv[3], 'utf8')).trim();
assert(/^[0-9a-f]{32}$/.test(password));
const {chromium} = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const browser = await chromium.launch({executablePath:process.env.CHROMIUM_PATH, args:['--no-sandbox']});
try {
  for (const width of [390,1440]) {
    const page = await browser.newPage({viewport:{width,height:844}});
    await page.goto(new URL('/auth/login',base).href);
    await page.locator('input[name=email]').fill('fixture-000002@example.test');
    await page.locator('input[name=password]').fill(password);
    await Promise.all([page.waitForURL('**/seller/orders'),page.getByRole('button',{name:'Sign in',exact:true}).click()]);
    await page.goto(new URL('/messages',base).href);
    const rows = page.locator('#message-threads button');
    const first = page.locator('#message-threads [data-order="360000"]');
    await first.waitFor();
    assert.equal(await rows.count(),30);
    await page.getByRole('button',{name:'Older conversations'}).click();
    await first.waitFor({state:'detached'});
    assert.equal(await rows.count(),30);
    await page.getByRole('button',{name:'Newer conversations'}).click();
    await first.waitFor();
    await first.click();
    await page.getByText('Synthetic order message 1 for order 360000.',{exact:true}).waitFor();
    await page.getByRole('button',{name:'Older conversations'}).click();
    await first.waitFor({state:'detached'});
    await page.getByRole('button',{name:'Refresh',exact:true}).click();
    await first.waitFor();
    assert.equal(await rows.count(),30);
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    console.log(JSON.stringify({width,smoke:'pass'}));
    await page.close();
  }
} finally {await browser.close();}
