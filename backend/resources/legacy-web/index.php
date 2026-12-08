<?php $title = 'Shop local'; $current = '/'; require __DIR__ . '/components/layout.php'; ?>
<header class="market-intro" aria-labelledby="market-title">
  <div class="market-intro-copy">
    <h1 id="market-title">Shop local.</h1>
    <p>Order from neighborhood stores for pickup or store delivery.</p>
  </div>
  <div class="market-orbit" aria-hidden="true"><div class="market-emblem">t.</div></div>
</header>
<div class="market-layout" id="market">
  <section class="panel market-catalog" aria-labelledby="shop-title">
    <header class="section-title"><h2 id="shop-title">Explore the market</h2><span id="result-count" class="muted" role="status"></span></header>
    <div class="market-tools">
      <label class="search-box"><span class="visually-hidden">Search products or stores</span><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10.8" cy="10.8" r="6.2"/><path d="m15.4 15.4 4.3 4.3"/></svg><input id="search" type="search" maxlength="80" placeholder="Search products or stores"></label>
      <div class="market-filters" aria-label="Filter by fulfillment" role="group">
        <button class="filter" type="button" data-filter="all" aria-pressed="true">All stores</button>
        <button class="filter" type="button" data-filter="pickup" aria-pressed="false">Pickup</button>
        <button class="filter" type="button" data-filter="delivery" aria-pressed="false">Store delivery</button>
      </div>
    </div>
    <p id="cart-message" class="message" role="status" tabindex="-1" hidden></p>
    <div id="catalog" class="stack" tabindex="-1" aria-busy="true"><p class="market-empty">Loading the market…</p></div>
    <nav id="catalog-pages" class="row" aria-label="More products" hidden>
      <button class="button secondary" id="catalog-prev" type="button">Previous products</button>
      <button class="button secondary" id="catalog-next" type="button">Next products</button>
    </nav>
  </section>
  <aside class="panel stack market-cart" id="cart-area" aria-labelledby="cart-title">
    <header class="row"><h2 id="cart-title">Your cart</h2><span class="pill cart-count" id="cart-count">0 items</span></header>
    <div id="cart-preview"><p class="muted">Loading your cart…</p></div>
    <p id="cart-preview-total" class="row total-row" hidden><span>Subtotal</span><strong id="cart-preview-amount"></strong></p>
    <a class="button" href="/cart">View cart</a>
  </aside>
</div>
<?php require __DIR__ . '/components/cart-state.php'; ?>
<script<?= $nonceAttr ?>>
const catalog = document.querySelector('#catalog');
const search = document.querySelector('#search');
const cartNotice = document.querySelector('#cart-message');
const cartPreview = document.querySelector('#cart-preview');
const previewTotal = document.querySelector('#cart-preview-total');
const demoItems = new Map([['Chicken Adobo Bowl', 'adobo'], ['Pancit Canton', 'pancit'], ['Turon', 'turon'], ['Calamansi Cooler', 'calamansi']]);
let filter = 'all';
let currentCursor = 0;
let nextCursor = null;
let pageTrail = [];
let fetchController;
let searchTimer;
const pages = document.querySelector('#catalog-pages');
const prevPage = document.querySelector('#catalog-prev');
const nextPage = document.querySelector('#catalog-next');
function renderCatalog() {
  const matches = shops;
  const active = Boolean(search.value.trim()) || filter !== 'all';
  const count = matches.reduce((sum, shop) => sum + shop.items.length, 0);
  document.querySelector('#result-count').textContent = count + (count === 1 ? ' product on this page' : ' products on this page');
  catalog.innerHTML = matches.length ? matches.map((shop) => {
    const isDemo = shop.name === 'Tabo Demo Kitchen' && shop.description?.startsWith('A fictional pickup-only store');
    return `<article class="market-store">
      ${shop.cover_image_url ? '<img class="store-cover" loading="lazy" src="' + safe(shop.cover_image_url) + '" alt="">' : ''}
      <header class="market-store-header">
        ${shop.profile_image_url ? '<img class="store-profile" loading="lazy" src="' + safe(shop.profile_image_url) + '" alt="">' : '<div class="shop-monogram" aria-hidden="true">' + safe(shop.name.slice(0, 1)) + '</div>'}
        <div><h3>${safe(shop.name)}${isDemo ? ' <span class="pill">Demo</span>' : ''}</h3><p class="muted">${safe(shop.description)}</p></div>
      </header>
      <div class="store-badges">
        ${shop.offers_pickup ? '<span class="pill">Pickup</span>' : ''}${shop.offers_delivery ? '<span class="pill">Store delivery</span>' : ''}
        ${shop.supports_wallet ? '<span class="pill">Cash or QR</span>' : '<span class="pill">Cash</span>'}
      </div>
      <ul class="product-grid">${shop.items.map((item) => {
        const media = isDemo && demoItems.get(item.name);
        return `<li class="product-card">
          ${media ? `<div class="demo-product ${media}" aria-hidden="true"></div>` : ''}
          <div class="product-copy"><h4>${safe(item.name)}</h4><p class="muted">${safe(item.description)}</p>
          <div class="product-bottom"><strong class="price">${money(item.price_cents)}</strong>
          <button type="button" class="button quick-add" data-add="${safe(item.id)}" data-shop="${safe(shop.id)}"
            aria-label="Add ${safe(item.name)}" >Add <span aria-hidden="true">+</span></button></div></div>
        </li>`; }).join('')}</ul>
    </article>`; }).join('') : `<div class="market-empty stack"><strong>${active ? 'No matching products' : 'The market is quiet for now'}</strong>
        <p>${active ? 'Try another search or choose a different fulfillment option.' : 'New products will appear as stores open.'}</p>
        ${active ? '<div><button class="button secondary" type="button" data-reset>Clear search and filters</button></div>' : ''}</div>`;
  pages.hidden = !pageTrail.length && nextCursor === null;
  prevPage.disabled = !pageTrail.length;
  nextPage.disabled = nextCursor === null;
  catalog.setAttribute('aria-busy', 'false');
}
async function loadCatalog(after = 0, trail = [], focus = false) {
  clearTimeout(searchTimer);
  fetchController?.abort();
  const controller = new AbortController();
  fetchController = controller;
  const p = new URLSearchParams({after: String(after), q: search.value.trim(), mode: filter});
  catalog.setAttribute('aria-busy', 'true');
  prevPage.disabled = nextPage.disabled = true;
  try {
    const response = await fetch('/api/v1/catalog?' + p, {signal: controller.signal, headers: {Accept: 'application/json'}});
    if (!response.ok) throw new Error('Catalog unavailable.');
    const payload = await response.json();
    if (controller !== fetchController) return;
    if (!Array.isArray(payload.shops)) throw new Error('Catalog unavailable.');
    shops = payload.shops;
    pageTrail = trail;
    currentCursor = after;
    nextCursor = payload.next_after === null ? null : Number(payload.next_after);
    renderCatalog();
    if (focus) catalog.focus();
  } catch (err) {
    if (controller !== fetchController || err.name === 'AbortError') return;
    shops = [];
    pages.hidden = true;
    document.querySelector('#result-count').textContent = '';
    catalog.innerHTML = '<div class="market-empty stack"><p>Could not load products.</p><div><button class="button secondary" data-retry type="button">Try again</button></div></div>';
    catalog.setAttribute('aria-busy', 'false');
  }
}
function renderCart() {
  showCartCount();
  previewTotal.hidden = !cart.size;
  if (!cart.size) {
    cartPreview.textContent = 'No items in your cart yet.';
    return;
  }
  cartPreview.innerHTML = `<p class="muted">${safe(chosenShop()?.name)}</p><ul class="list">
    ${[...cart.values()].map((line) => `<li class="row"><span>${line.quantity} × ${safe(line.name)}</span><span>${money(line.price * line.quantity)}</span></li>`).join('')}
    </ul>`;
  document.querySelector('#cart-preview-amount').textContent = money(cartSubtotal());
}
search.addEventListener('input', () => {
  clearTimeout(searchTimer);
  fetchController?.abort();
  catalog.setAttribute('aria-busy', 'true');
  prevPage.disabled = nextPage.disabled = true;
  searchTimer = setTimeout(() => loadCatalog(), 275);
});
prevPage.addEventListener('click', () => { if (pageTrail.length) loadCatalog(pageTrail.at(-1), pageTrail.slice(0, -1), true); });
nextPage.addEventListener('click', () => { if (nextCursor !== null) loadCatalog(nextCursor, [...pageTrail, currentCursor], true); });
const filterButtons = [...document.querySelectorAll('[data-filter]')];
function selectFilter(next) {
  filter = next;
  filterButtons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.filter === next)));
  loadCatalog();
}
filterButtons.forEach((button) => button.addEventListener('click', () => selectFilter(button.dataset.filter)));
catalog.addEventListener('click', (event) => {
  if (event.target.closest('[data-retry]')) { loadCatalog(); return; }
  if (event.target.closest('[data-reset]')) {
    search.value = '';
    selectFilter('all');
    search.focus();
    return;
  }
  const button = event.target.closest('[data-add]');
  if (!button) return;
  if (!cartReady) { notify('Your cart is still loading. Try again shortly.'); return; }
  if (cart.size && shopId !== button.dataset.shop) {
    notify('Your cart has items from another store. View your cart to remove them before shopping here.');
    cartNotice.focus();
    return;
  }
  const shop = shops.find((item) => String(item.id) === button.dataset.shop);
  const item = shop?.items.find((entry) => String(entry.id) === button.dataset.add);
  if (!item) return;
  const old = cart.get(button.dataset.add)?.quantity ?? 0;
  if (old >= 25 || (!old && cart.size >= 25)) { notify('A cart can hold up to 25 different items and 25 of each.'); return; }
  shopId = button.dataset.shop;
  cartShop = shop;
  cart.set(button.dataset.add, { name: item.name, quantity: old + 1, price: Number(item.price_cents) });
  if (!saveCart()) {
    if (old) cart.get(button.dataset.add).quantity = old;
    else cart.delete(button.dataset.add);
    if (!cart.size) { shopId = null; cartShop = null; }
    notify('Enable browser storage to keep items in your cart.');
    return;
  }
  notify(`${item.name} added to your cart.`);
  renderCart();
});
function refreshCart() {
  loadCartCatalog().then(renderCart).catch(() => {
    cartPreview.textContent = 'Could not load your cart. Reload to try again.';
  });
}
window.addEventListener('pageshow', (event) => { if (event.persisted) refreshCart(); });
refreshCart();
loadCatalog();
</script>
<?php require __DIR__ . '/components/footer.php'; ?>
