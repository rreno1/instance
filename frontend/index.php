<?php $title = 'Shop local'; $current = '/'; require __DIR__ . '/components/layout.php'; ?>
<section class="market-hero" aria-labelledby="market-title">
  <div class="hero-copy">
    <p class="hero-kicker"><span aria-hidden="true"></span> THE LOCAL MARKETPLACE</p>
    <h1 id="market-title">Shop local.<br><em>Eat well.</em></h1>
    <p>Find favorites from local stores. Pick up your order or get it delivered by the shop.</p>
    <a class="button hero-cta" href="#market">Explore the market <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" width="16" height="16" stroke-width="2"><path d="M7 7l10 10M7 17h10V7" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
  </div>
  <div class="hero-art" aria-hidden="true">
    <div class="hero-art-top"><span>FRESH FINDS</span><span>01 / MARKET</span></div>
    <div class="hero-emblem"><span>t.</span></div>
    <div class="hero-art-bottom"><span>MADE LOCAL</span><span>PHILIPPINES</span></div>
  </div>
</section>
<div class="market-layout" id="market">
  <section class="stack market-catalog" aria-labelledby="shop-title">
    <header class="section-title"><div><p class="eyebrow">Discover</p><h2 id="shop-title">Explore the market</h2></div><span id="result-count" class="muted" role="status"></span></header>
    <div class="market-tools">
      <label class="search-box"><span class="visually-hidden">Search products or stores</span><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10.8" cy="10.8" r="6.2"/><path d="m15.4 15.4 4.3 4.3"/></svg><input id="search" type="search" placeholder="Search products or stores"></label>
      <div class="market-filters" aria-label="Filter by fulfillment" role="group">
        <button class="filter" type="button" data-filter="all" aria-pressed="true">All stores</button>
        <button class="filter" type="button" data-filter="pickup" aria-pressed="false">Pickup</button>
        <button class="filter" type="button" data-filter="delivery" aria-pressed="false">Store delivery</button>
      </div>
    </div>
    <div id="catalog" class="stack" aria-busy="true"><p class="market-empty">Loading the market…</p></div>
  </section>
  <aside class="panel stack market-cart" id="cart-area" aria-labelledby="cart-title">
    <header class="row"><h2 id="cart-title">Your cart</h2><span class="pill cart-count" id="cart-count">0 items</span></header>
    <div id="cart"></div>
    <p id="cart-message" class="message" tabindex="-1" role="status" hidden></p>
    <form id="checkout" class="stack" hidden>
      <fieldset class="checkout-group stack"><legend>Pickup or delivery</legend>
        <label>Fulfillment <select id="method" name="method" required></select></label>
        <label>Contact phone <input name="phone" type="tel" autocomplete="tel" maxlength="30" required></label>
        <label id="address-field" hidden>Delivery address <textarea name="delivery_address" autocomplete="street-address" maxlength="500" rows="2"></textarea></label>
      </fieldset>
      <fieldset class="checkout-group stack"><legend>Payment</legend>
        <label>Payment method <select id="pay-method" name="payment_method" required></select></label>
        <p id="payment-help" class="muted market-help"></p>
      </fieldset>
      <label>Note <span class="visually-hidden">(optional)</span><textarea name="note" maxlength="500" rows="2" placeholder="Optional instructions"></textarea></label>
      <div id="checkout-total" class="market-totals stack"></div>
      <button id="place" class="button" type="submit">Review order</button>
    </form>
  </aside>
</div>
<div class="mobile-cart" id="mobile-cart" hidden>
  <a class="button" id="cart-shortcut" href="#cart-area"><span>View cart <span id="mobile-count"></span></span><strong id="mobile-total"></strong></a>
</div>
<dialog id="order-review" class="order-dialog" aria-labelledby="review-title">
  <div class="stack">
    <header class="row"><div><p class="eyebrow">One last look</p><h2 id="review-title">Review your order</h2></div><button id="close-review" class="button secondary" aria-label="Close order review" type="button">×</button></header>
    <div id="review-details" class="stack"></div>
    <p id="review-message" class="message" role="status" hidden></p>
    <div class="review-actions"><button id="edit-order" class="button secondary" type="button">Edit order</button><button id="confirm-order" class="button" type="button">Place order</button></div>
  </div>
</dialog>
<script<?= $nonceAttr ?>>
const cartStorageKey = 'tabo.checkout-cart.v1';
const cart = new Map();
let shops = [];
let shopId = null;
let pending = false;
let lastRequest = null;
let filter = 'all';
let reviewPayload = null;
const form = document.querySelector('#checkout');
const methodField = document.querySelector('#method');
const payMethod = document.querySelector('#pay-method');
let paymentPreference = 'cash';
let paymentSelected = false;
const catalog = document.querySelector('#catalog');
const cartView = document.querySelector('#cart');
const cartMessage = document.querySelector('#cart-message');
const placeButton = document.querySelector('#place');
const search = document.querySelector('#search');
const review = document.querySelector('#order-review');
const reviewMessage = document.querySelector('#review-message');
const confirmOrder = document.querySelector('#confirm-order');
const cartShortcut = document.querySelector('#cart-shortcut');
document.body.classList.add('market-page');
const demoItems = new Map([['Chicken Adobo Bowl', 'adobo'], ['Pancit Canton', 'pancit'], ['Turon', 'turon'], ['Calamansi Cooler', 'calamansi']]);
const chosenShop = () => shops.find((shop) => String(shop.id) === shopId);
function notify(message) {
  cartMessage.textContent = message;
  cartMessage.hidden = !message;
}
function saveCart() {
  try {
    if (!cart.size) { sessionStorage.removeItem(cartStorageKey); return; }
    sessionStorage.setItem(cartStorageKey, JSON.stringify({
      shopId, items: [...cart].map(([id, line]) => ({ id, quantity: line.quantity })),
    }));
  } catch {
    // Checkout remains usable when this browser disables storage.
  }
}
function restoreCart() {
  try {
    const saved = JSON.parse(sessionStorage.getItem(cartStorageKey));
    if (!saved || typeof saved.shopId !== 'string' || !Array.isArray(saved.items)) return;
    const shop = shops.find((entry) => String(entry.id) === saved.shopId);
    if (!shop) { sessionStorage.removeItem(cartStorageKey); notify('Your saved shop is no longer available.'); return; }
    let unavailable = false;
    for (const line of saved.items.slice(0, 25)) {
      const item = shop.items.find((entry) => String(entry.id) === line?.id);
      if (!item || !Number.isInteger(line.quantity) || line.quantity < 1 || line.quantity > 25) {
        unavailable = true;
        continue;
      }
      cart.set(line.id, { name: item.name, quantity: line.quantity, price: Number(item.price_cents) });
    }
    shopId = cart.size ? saved.shopId : null;
    saveCart();
    if (unavailable) notify('Some saved items are no longer available. Review the updated cart before ordering.');
  } catch {
    // Treat malformed or unavailable storage as an empty cart.
  }
}
function renderCatalog() {
  const query = search.value.trim().toLocaleLowerCase();
  const terms = query.split(/\s+/).filter(Boolean);
  const matches = shops.filter((shop) => filter === 'all' || (filter === 'pickup' ? shop.offers_pickup : shop.offers_delivery))
    .map((shop) => ({ ...shop, items: shop.items.filter((item) => {
      const text = [shop.name, item.name, item.description].join(' ').toLocaleLowerCase();
      return terms.every((term) => text.includes(term));
    }) })).filter((shop) => shop.items.length);
  const count = matches.reduce((sum, shop) => sum + shop.items.length, 0);
  document.querySelector('#result-count').textContent = count ? count + (count === 1 ? ' product' : ' products') : '0 products';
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
            aria-label="Add ${safe(item.name)}" ${pending ? 'disabled' : ''}>Add <span aria-hidden="true">+</span></button></div></div>
        </li>`; }).join('')}</ul>
    </article>`; }).join('') : `<div class="market-empty stack"><strong>${shops.length ? 'No matching products' : 'The market is quiet for now'}</strong>
        <p>${shops.length ? 'Try another search or choose a different fulfillment option.' : 'New products will appear as stores open.'}</p>
        ${shops.length ? '<div><button class="button secondary" type="button" data-reset>Clear search and filters</button></div>' : ''}</div>`;
  catalog.setAttribute('aria-busy', 'false');
}
function renderCart() {
  const shop = chosenShop();
  const qty = [...cart.values()].reduce((sum, line) => sum + line.quantity, 0);
  const qtyCopy = qty + (qty === 1 ? ' item' : ' items');
  document.querySelector('#cart-count').textContent = qtyCopy;
  document.querySelector('#mobile-count').textContent = '· ' + qtyCopy;
  document.querySelector('#mobile-cart').hidden = !qty;
  document.body.classList.toggle('has-cart', Boolean(qty));
  form.hidden = cart.size === 0;
  if (cart.size === 0) {
    cartView.innerHTML = '<div class="cart-empty"><span aria-hidden="true">＋</span><strong>Your cart is empty</strong><p class="muted">Add something from the market to start an order.</p></div>';
    return;
  }
  const current = methodField.value;
  methodField.innerHTML = [
    shop?.offers_pickup ? '<option value="pickup">Pickup</option>' : '',
    shop?.offers_delivery ? '<option value="delivery">Shop delivery</option>' : '',
  ].join('');
  if ([...methodField.options].some((option) => option.value === current)) methodField.value = current;
  const pay = paymentSelected ? payMethod.value : paymentPreference;
  payMethod.innerHTML = '<option value="cash">Cash</option>' + (shop?.supports_wallet ? '<option value="e_wallet">E-wallet (QR)</option>' : '');
  payMethod.value = pay === 'e_wallet' && shop?.supports_wallet ? 'e_wallet' : 'cash';
  document.querySelector('#payment-help').textContent = payMethod.value === 'e_wallet'
    ? 'Pay directly to the store after it accepts your order. You’ll find the QR in My orders.'
    : 'Pay the store when you receive your order.';
  const delivery = methodField.value === 'delivery';
  document.querySelector('#address-field').hidden = !delivery;
  form.elements.delivery_address.required = delivery;
  form.elements.delivery_address.disabled = !delivery || pending;
  const subtotal = [...cart.values()].reduce((sum, line) => sum + line.price * line.quantity, 0);
  const fee = delivery ? Number(shop?.delivery_fee_cents ?? 0) : 0;
  cartView.innerHTML = `<p class="muted">${safe(shop?.name)}</p><ul class="list">
  ${[...cart.entries()].map(([id, line]) => `<li class="row">
    <div><strong>${safe(line.name)}</strong><div class="muted">${money(line.price * line.quantity)}</div></div>
    <div class="cart-actions"><button type="button" class="button secondary" data-qty="${safe(id)}" data-step="-1" aria-label="Remove one ${safe(line.name)}" ${pending ? 'disabled' : ''}>−</button>
      <span>${line.quantity}</span>
      <button type="button" class="button secondary" data-qty="${safe(id)}" data-step="1" aria-label="Add one ${safe(line.name)}" ${pending || line.quantity >= 25 ? 'disabled' : ''}>+</button></div>
  </li>`).join('')}</ul>
  `;
  document.querySelector('#checkout-total').innerHTML = `
    <p class="row"><span>Subtotal</span><span>${money(subtotal)}</span></p>
    ${delivery ? `<p class="row"><span>Store delivery</span><span>${money(fee)}</span></p>` : ''}
    <p class="row total-row"><span>Estimated total</span><strong class="price">${money(subtotal + fee)}</strong></p>`;
  document.querySelector('#mobile-total').textContent = money(subtotal + fee);
  placeButton.disabled = pending || !shop || !methodField.value;
  placeButton.textContent = 'Review order';
}
sessionReady.then(async () => {
  if (sessionUser?.role !== 'customer' || !sessionUser.onboarding_complete) return;
  try {
    const response = await fetch('/api/v1/customer/profile', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) return;
    const { profile } = await response.json();
    if (!profile) return;
    if (!form.elements.phone.value) form.elements.phone.value = profile.phone || '';
    if (!form.elements.delivery_address.value) form.elements.delivery_address.value = profile.address || '';
    paymentPreference = profile.payment_preference === 'e_wallet' ? 'e_wallet' : 'cash';
    if (!pending) renderCart();
  } catch { /* The user can still enter their contact details manually. */ }
});
search.addEventListener('input', renderCatalog);
const filterButtons = [...document.querySelectorAll('[data-filter]')];
function selectFilter(next) {
  filter = next;
  filterButtons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.filter === next)));
  renderCatalog();
}
filterButtons.forEach((button) => button.addEventListener('click', () => selectFilter(button.dataset.filter)));
cartShortcut.addEventListener('click', () => { document.querySelector('#cart-title').setAttribute('tabindex', '-1'); document.querySelector('#cart-title').focus({ preventScroll: true }); });
const cartHeader = document.querySelector('#cart-area');
if ('IntersectionObserver' in window) {
  new IntersectionObserver(([entry]) => {
    document.body.classList.toggle('cart-in-view', entry.isIntersecting);
  }, { threshold: 0 }).observe(cartHeader);
}
catalog.addEventListener('click', (event) => {
  if (event.target.closest('[data-reset]')) {
    search.value = '';
    selectFilter('all');
    search.focus();
    return;
  }
  const button = event.target.closest('[data-add]');
  if (!button || pending) return;
  if (cart.size && shopId !== button.dataset.shop) {
    notify('Your cart has items from another store. View your cart to remove them before shopping here.');
    document.querySelector('#cart-message').focus();
    return;
  }
  const shop = shops.find((item) => String(item.id) === button.dataset.shop);
  const item = shop?.items.find((entry) => String(entry.id) === button.dataset.add);
  if (!item) return;
  const old = cart.get(button.dataset.add)?.quantity ?? 0;
  if (old >= 25 || (!old && cart.size >= 25)) { notify('A cart can hold up to 25 different items and 25 of each.'); return; }
  shopId = button.dataset.shop;
  cart.set(button.dataset.add, { name: item.name, quantity: old + 1, price: Number(item.price_cents) });
  saveCart();
  notify(`${item.name} added to your cart.`);
  renderCart();
});
cartView.addEventListener('click', (event) => {
  const button = event.target.closest('[data-qty]');
  if (!button || pending) return;
  const line = cart.get(button.dataset.qty);
  if (!line) return;
  line.quantity = Math.min(25, line.quantity + Number(button.dataset.step));
  if (line.quantity <= 0) cart.delete(button.dataset.qty);
  if (!cart.size) shopId = null;
  saveCart();
  notify('');
  renderCart();
  const replacement = [...cartView.querySelectorAll('[data-qty]')].find((item) => item.dataset.qty === button.dataset.qty && item.dataset.step === button.dataset.step && !item.disabled);
  replacement?.focus();
});
methodField.addEventListener('change', renderCart);
payMethod.addEventListener('change', () => { paymentSelected = true; renderCart(); });
form.addEventListener('submit', async (event) => {
  event.preventDefault();
  if (pending || !cart.size || !chosenShop()) return;
  await sessionReady;
  if (pending || !cart.size || !chosenShop()) return;
  if (!sessionLoaded) { notify('Could not check your sign-in. Please reload and try again.'); return; }
  if (!signedIn) { notify('Sign in to place your order.'); document.querySelector('#sign-in').focus(); return; }
  if (sessionUser?.email_verified === false) { notify('Verify your email before placing an order.'); document.querySelector('#verify-link').focus(); return; }
  if (sessionUser?.role !== 'customer') { notify('Use a customer account to place an order.'); return; }
  const payload = { shop_id: shopId, method: methodField.value, payment_method: payMethod.value,
    items: [...cart.entries()].map(([id, line]) => ({ id, quantity: line.quantity })),
    phone: form.elements.phone.value.trim(),
    delivery_address: methodField.value === 'delivery' ? form.elements.delivery_address.value.trim() : null,
    note: form.elements.note.value.trim() || null,
  };
  const snackTotal = [...cart.values()].reduce((sum, line) => sum + line.price * line.quantity, 0);
  const fee = payload.method === 'delivery' ? Number(chosenShop()?.delivery_fee_cents || 0) : 0;
  reviewPayload = payload;
  document.querySelector('#review-details').innerHTML = `<p><strong>${safe(chosenShop()?.name)}</strong></p>
    <ul class="list">${[...cart.values()].map((line) => `<li class="row"><span>${line.quantity} × ${safe(line.name)}</span><span>${money(line.price * line.quantity)}</span></li>`).join('')}</ul>
    <p class="row"><span>Fulfillment</span><strong>${payload.method === 'delivery' ? 'Store delivery' : 'Pickup'}</strong></p>
    ${payload.delivery_address ? '<p class="muted">' + safe(payload.delivery_address) + '</p>' : ''}
    <p class="row"><span>Contact phone</span><strong>${safe(payload.phone)}</strong></p>
    <p class="row"><span>Payment</span><strong>${payload.payment_method === 'e_wallet' ? 'E-wallet (QR)' : 'Cash'}</strong></p>
    ${payload.note ? '<p class="muted">Note: ' + safe(payload.note) + '</p>' : ''}
    ${payload.method === 'delivery' ? `<p class="row"><span>Delivery fee</span><strong>${money(fee)}</strong></p>` : ''}
    <p class="row total-row"><span>Estimated total</span><strong>${money(snackTotal + fee)}</strong></p>`;
  reviewMessage.hidden = true;
  if (!review.open) review.showModal();
});
const closeReview = () => { if (!pending && review.open) review.close(); };
document.querySelector('#close-review').addEventListener('click', closeReview);
document.querySelector('#edit-order').addEventListener('click', closeReview);
review.addEventListener('cancel', (event) => { if (pending) event.preventDefault(); });
review.addEventListener('close', () => { reviewPayload = null; placeButton.focus(); });
confirmOrder.addEventListener('click', async () => {
  if (!reviewPayload || pending) return;
  const payload = reviewPayload;
  const key = JSON.stringify(payload);
  if (lastRequest?.key !== key) lastRequest = { key, id: crypto.randomUUID() };
  pending = true;
  confirmOrder.disabled = true;
  confirmOrder.textContent = 'Placing order…';
  reviewMessage.hidden = true;
  notify('');
  form.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = true; });
  renderCart();
  renderCatalog();
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error('Could not start checkout. Please try again.');
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/orders', {
      method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ ...payload, request_id: lastRequest.id }),
    });
    if (!response.ok) {
      const details = await response.json().catch(() => ({}));
      throw new Error([422,409].includes(response.status) ? Object.values(details.errors || {}).flat()[0] || details.message || 'Check your order details and try again.' : 'The order could not be confirmed. Try again without changing the details.');
    }
    const result = await response.json();
    if (!result.id) throw new Error('Could not confirm the order. Try again without changing the details.');
    cart.clear();
    shopId = null;
    lastRequest = null;
    saveCart();
    form.reset();
    window.location.assign('/orders#order-' + encodeURIComponent(result.id));
  } catch (error) {
    reviewMessage.textContent = error.message || 'Could not confirm the order. Please try again.';
    reviewMessage.hidden = false;
  } finally {
    pending = false;
    confirmOrder.disabled = false;
    confirmOrder.textContent = 'Place order';
    form.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = false; });
    renderCart();
    renderCatalog();
  }
});
renderCart();
(async () => {
  try {
    const response = await fetch('/api/v1/catalog', { headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error();
    const result = await response.json();
    if (!Array.isArray(result.shops)) throw new Error();
    shops = result.shops;
    restoreCart();
    renderCart();
    renderCatalog();
  } catch {
    catalog.textContent = 'Could not load shops. Reload the page to try again.';
  }
})();
</script>
<?php require __DIR__ . '/components/footer.php'; ?>
