<?php $title = 'Browse local shops'; $current = '/'; require __DIR__ . '/components/layout.php'; ?>
<header class="mb-6"><p class="eyebrow">Local food and goods</p><h1>Order from nearby shops</h1><p class="muted">Choose a shop for pickup or shop delivery.</p></header>
<?php if (($taboSession['role'] ?? null) === null): ?>
<p class="muted mb-4">Want to register a store? Contact the Tabo administrator to request an invitation.</p>
<?php endif; ?>
<div class="columns">
  <section class="panel stack" aria-labelledby="shop-title">
    <h2 id="shop-title">Shops and menu</h2>
    <label>Search shops and items <input id="search" type="search" placeholder="Try a dish or shop name"></label>
    <div id="catalog" aria-live="polite"><p>Loading shops…</p></div>
  </section>
  <section class="panel stack" aria-labelledby="cart-title">
    <h2 id="cart-title">Your cart</h2>
    <div id="cart" aria-live="polite"></div>
    <form id="checkout" class="stack" hidden>
      <label>Fulfillment <select id="method" name="method" required></select></label>
      <label>Contact phone <input name="phone" type="tel" autocomplete="tel" maxlength="32" required></label>
      <label id="address-field" hidden>Delivery address <textarea name="delivery_address" autocomplete="street-address" maxlength="500"></textarea></label>
      <label>Payment method <select id="pay-method" name="payment_method" required></select></label>
      <p id="payment-help" class="muted"></p>
      <label>Note (optional) <textarea name="note" maxlength="500"></textarea></label>
      <button id="place" class="button" type="submit">Place order</button>
      <p id="checkout-hint" class="muted">Review the total before placing your order.</p>
    </form>
    <p id="cart-message" class="message" role="status" hidden></p>
  </section>
</div>
<script<?= $nonceAttr ?>>
const cartStorageKey = 'tabo.checkout-cart.v1';
const cart = new Map();
let shops = [];
let shopId = null;
let pending = false;
let lastRequest = null;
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
  const matches = shops.map((shop) => ({
    ...shop, items: shop.name.toLocaleLowerCase().includes(query) ? shop.items :
      shop.items.filter((item) => (item.name + ' ' + (item.description ?? '')).toLocaleLowerCase().includes(query)),
  })).filter((shop) => shop.items.length);
  catalog.innerHTML = matches.length ? matches.map((shop) => `
    <article class="panel">
      ${shop.cover_image_url ? '<img class="store-cover" loading="lazy" src="' + safe(shop.cover_image_url) + '" alt="">' : ''}
      <div class="row">${shop.profile_image_url ? '<img class="store-profile" loading="lazy" src="' + safe(shop.profile_image_url) + '" alt="">' : ''}
      <h3>${safe(shop.name)}</h3></div>
      <p class="muted">${safe(shop.description)}</p>
      <p class="muted">${shop.offers_pickup ? 'Pickup' : ''}${shop.offers_pickup && shop.offers_delivery ? ' · ' : ''}${shop.offers_delivery ? 'Shop delivery' : ''}</p>
      <ul class="list">${shop.items.map((item) => `
        <li class="row"><div><strong>${safe(item.name)}</strong><div class="muted">${safe(item.description)}</div></div>
          <div class="cart-actions"><span class="price">${money(item.price_cents)}</span>
          <button type="button" class="button secondary" data-add="${safe(item.id)}" data-shop="${safe(shop.id)}"
            aria-label="Add ${safe(item.name)}" ${pending ? 'disabled' : ''}>Add</button></div></li>
      `).join('')}</ul>
    </article>`).join('') : '<p class="muted">No shops or items match your search.</p>';
}
function renderCart() {
  const shop = chosenShop();
  form.hidden = cart.size === 0;
  if (cart.size === 0) {
    cartView.innerHTML = '<p class="muted">Add an item to get started.</p>';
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
  const subtotal = [...cart.values()].reduce((sum, line) => sum + line.price * line.quantity, 0);
  const fee = delivery ? Number(shop?.delivery_fee_cents ?? 0) : 0;
  cartView.innerHTML = `<p class="muted">${safe(shop?.name)}</p><ul class="list">
  ${[...cart.entries()].map(([id, line]) => `<li class="row">
    <div><strong>${safe(line.name)}</strong><div class="muted">${money(line.price * line.quantity)}</div></div>
    <div class="cart-actions"><button type="button" class="button secondary" data-qty="${safe(id)}" data-step="-1" aria-label="Remove one ${safe(line.name)}" ${pending ? 'disabled' : ''}>−</button>
      <span>${line.quantity}</span>
      <button type="button" class="button secondary" data-qty="${safe(id)}" data-step="1" aria-label="Add one ${safe(line.name)}" ${pending || line.quantity >= 25 ? 'disabled' : ''}>+</button></div>
  </li>`).join('')}</ul>
  ${delivery ? `<p class="row"><span>Delivery</span><strong>${money(fee)}</strong></p>` : ''}
  <p class="row"><span>Estimated total</span><strong class="price">${money(subtotal + fee)}</strong></p>`;
  placeButton.disabled = pending || !shop || !methodField.value;
  placeButton.textContent = pending ? 'Placing order…' : 'Place order';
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
catalog.addEventListener('click', (event) => {
  const button = event.target.closest('[data-add]');
  if (!button || pending) return;
  if (cart.size && shopId !== button.dataset.shop) {
    notify('Your cart is from another shop. Remove those items before starting a new order.');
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
  notify('');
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
  const key = JSON.stringify(payload);
  if (lastRequest?.key !== key) lastRequest = { key, id: crypto.randomUUID() };
  pending = true;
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
      throw new Error(response.status === 422 ? details.message || 'Check your order details and try again.' : 'The order could not be confirmed. Try again without changing the details.');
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
    notify(error.message || 'Could not confirm the order. Please try again.');
  } finally {
    pending = false;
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
