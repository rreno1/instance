<?php $title = 'Your cart'; $current = '/cart'; require __DIR__ . '/../components/layout.php'; ?>
<header class="page-heading stack">
  <h1 id="cart-title" tabindex="-1">Your cart</h1>
  <p class="muted">Check your items and choose how to receive your order.</p>
</header>
<p id="cart-message" class="message" tabindex="-1" role="status" hidden></p>
<div class="market-layout checkout-layout">
  <section class="panel stack cart-tile" aria-labelledby="items-title">
    <header class="row"><h2 id="items-title">Items</h2><span class="pill cart-count" id="cart-count"></span></header>
    <div id="cart" aria-busy="true"><p class="muted">Loading your cart…</p></div>
  </section>
  <section class="panel stack cart-tile" id="checkout-gate" aria-labelledby="checkout-gate-title" hidden>
    <h2 id="checkout-gate-title">Checkout</h2>
    <p class="muted"></p>
    <a class="button" href="/auth/login?next=cart">Sign in to check out</a>
  </section>
  <form id="checkout" class="panel stack cart-tile" aria-labelledby="checkout-title" hidden>
    <h2 id="checkout-title">Checkout</h2>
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
</div>
<dialog id="order-review" class="order-dialog" aria-labelledby="review-title">
  <div class="stack">
    <header class="row"><h2 id="review-title">Review your order</h2><button id="close-review" class="button secondary" aria-label="Close order review" type="button">×</button></header>
    <div id="review-details" class="stack"></div>
    <p id="review-message" class="message" role="status" hidden></p>
    <div class="review-actions"><button id="edit-order" class="button secondary" type="button">Edit order</button><button id="confirm-order" class="button" type="button">Place order</button></div>
  </div>
</dialog>
<?php require __DIR__ . '/../components/cart-state.php'; ?>
<script<?= $nonceAttr ?>>
let pending = false;
let lastRequest = null;
let reviewPayload = null;
const retryStorageKey = () => 'tabo.checkout-retry.v1.' + sessionUser.id;
async function requestFor(payload) {
  const { expected_total_cents, ...identity } = payload;
  const canonical = JSON.stringify({...identity, items: [...identity.items].sort((a,b) => Number(a.id) - Number(b.id))});
  const hash = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(canonical));
  const key = [...new Uint8Array(hash)].map(byte => byte.toString(16).padStart(2,'0')).join('');
  if (lastRequest?.key === key) return lastRequest;
  try {
    const saved = JSON.parse(sessionStorage.getItem(retryStorageKey()));
    if (saved?.key === key && typeof saved.id === 'string' && /^[0-9a-f-]{36}$/i.test(saved.id)) {
      return lastRequest = saved;
    }
  } catch {}
  lastRequest = {key, id: crypto.randomUUID()};
  try { sessionStorage.setItem(retryStorageKey(), JSON.stringify(lastRequest)); } catch {}
  return lastRequest;
}
let paymentPreference = 'cash';
let paymentSelected = false;
const form = document.querySelector('#checkout');
const methodField = document.querySelector('#method');
const payMethod = document.querySelector('#pay-method');
const cartView = document.querySelector('#cart');
const placeButton = document.querySelector('#place');
const review = document.querySelector('#order-review');
const reviewMessage = document.querySelector('#review-message');
const confirmOrder = document.querySelector('#confirm-order');
function renderCart() {
  const shop = chosenShop();
  showCartCount();
  const gate = document.querySelector('#checkout-gate');
  gate.hidden = !cart.size || !sessionLoaded || sessionUser?.role === 'customer';
  gate.querySelector('a').hidden = signedIn;
  gate.querySelector('p').textContent = signedIn ? 'Use a customer account to check out.' : 'Sign in to finish your order.';
  form.hidden = !cart.size || !sessionLoaded || sessionUser?.role !== 'customer';
  if (cart.size === 0) {
    cartView.innerHTML = '<div class="cart-empty"><span aria-hidden="true">＋</span><strong>Your cart is empty</strong><p class="muted">Add something from the market to start an order.</p><a class="button secondary" href="/">Browse the market</a></div>';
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
  const subtotal = cartSubtotal();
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
  placeButton.disabled = pending || !cartReady || !shop || !methodField.value;
  placeButton.textContent = 'Review order';
}
sessionReady.then(async () => {
  if (cartReady) renderCart();
  if (sessionUser?.role !== 'customer' || !sessionUser.onboarding_complete) return;
  try {
    const response = await fetch('/api/v1/customer/profile', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) return;
    const { profile } = await response.json();
    if (!profile) return;
    if (!form.elements.phone.value) form.elements.phone.value = profile.phone || '';
    if (!form.elements.delivery_address.value) form.elements.delivery_address.value = profile.address || '';
    paymentPreference = profile.payment_preference === 'e_wallet' ? 'e_wallet' : 'cash';
    if (!pending && cartReady) renderCart();
  } catch { /* The user can still enter their contact details manually. */ }
});
cartView.addEventListener('click', (event) => {
  const button = event.target.closest('[data-qty]');
  if (!button || pending) return;
  const line = cart.get(button.dataset.qty);
  if (!line) return;
  line.quantity = Math.min(25, line.quantity + Number(button.dataset.step));
  if (line.quantity <= 0) cart.delete(button.dataset.qty);
  if (!cart.size) { shopId = null; cartShop = null; }
  saveCart();
  notify('');
  renderCart();
  const replacement = [...cartView.querySelectorAll('[data-qty]')].find((item) => item.dataset.qty === button.dataset.qty && item.dataset.step === button.dataset.step && !item.disabled);
  (replacement ?? document.querySelector('#cart-title')).focus();
});
methodField.addEventListener('change', renderCart);
payMethod.addEventListener('change', () => { paymentSelected = true; renderCart(); });
form.addEventListener('submit', async (event) => {
  event.preventDefault();
  if (pending || !cartReady || !cart.size || !chosenShop()) return;
  await sessionReady;
  if (pending || !cartReady || !cart.size || !chosenShop()) return;
  if (!sessionLoaded) { notify('Could not check your sign-in. Please reload and try again.'); return; }
  if (!signedIn) { notify('Sign in to place your order.'); document.querySelector('#sign-in').focus(); return; }
  if (sessionUser?.email_verified === false) { notify('Sign out, then sign in to finish verifying your email before ordering.'); document.querySelector('#sign-out').focus(); return; }
  if (sessionUser?.role !== 'customer') { notify('Use a customer account to place an order.'); return; }
  const payload = { shop_id: shopId, method: methodField.value, payment_method: payMethod.value,
    items: [...cart.entries()].map(([id, line]) => ({ id, quantity: line.quantity })),
    phone: form.elements.phone.value.trim(),
    delivery_address: methodField.value === 'delivery' ? form.elements.delivery_address.value.trim() : null,
    note: form.elements.note.value.trim() || null,
  };
  const subtotal = cartSubtotal();
  const fee = payload.method === 'delivery' ? Number(chosenShop()?.delivery_fee_cents || 0) : 0;
  reviewPayload = {...payload, expected_total_cents: subtotal + fee};
  confirmOrder.disabled = false;
  document.querySelector('#review-details').innerHTML = `<p><strong>${safe(chosenShop()?.name)}</strong></p>
    <ul class="list">${[...cart.values()].map((line) => `<li class="row"><span>${line.quantity} × ${safe(line.name)}</span><span>${money(line.price * line.quantity)}</span></li>`).join('')}</ul>
    <p class="row"><span>Fulfillment</span><strong>${payload.method === 'delivery' ? 'Store delivery' : 'Pickup'}</strong></p>
    ${payload.delivery_address ? '<p class="muted">' + safe(payload.delivery_address) + '</p>' : ''}
    <p class="row"><span>Contact phone</span><strong>${safe(payload.phone)}</strong></p>
    <p class="row"><span>Payment</span><strong>${payload.payment_method === 'e_wallet' ? 'E-wallet (QR)' : 'Cash'}</strong></p>
    ${payload.note ? '<p class="muted">Note: ' + safe(payload.note) + '</p>' : ''}
    ${payload.method === 'delivery' ? `<p class="row"><span>Delivery fee</span><strong>${money(fee)}</strong></p>` : ''}
    <p class="row total-row"><span>Estimated total</span><strong>${money(subtotal + fee)}</strong></p>`;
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
  pending = true;
  confirmOrder.disabled = true;
  confirmOrder.textContent = 'Placing order…';
  reviewMessage.hidden = true;
  notify('');
  form.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = true; });
  renderCart();
  try {
    const request = await requestFor(payload);
    const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error('Could not start checkout. Please try again.');
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/orders', {
      method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ ...payload, request_id: request.id }),
    });
    if (!response.ok) {
      const details = await response.json().catch(() => ({}));
      if (response.status === 422 && details.errors?.expected_total_cents) {
        reviewPayload = null;
        await refreshCart();
        throw new Error('The total changed. Close this review and check the updated cart before ordering.');
      }
      throw new Error([422,409].includes(response.status) ? Object.values(details.errors || {}).flat()[0] || details.message || 'Check your order details and try again.' : 'The order could not be confirmed. Try again without changing the details.');
    }
    const result = await response.json();
    if (!result.id) throw new Error('Could not confirm the order. Try again without changing the details.');
    cart.clear();
    shopId = null;
    cartShop = null;
    lastRequest = null;
    try { sessionStorage.removeItem(retryStorageKey()); } catch {}
    saveCart();
    form.reset();
    window.location.assign('/orders#order-' + encodeURIComponent(result.id));
  } catch (error) {
    reviewMessage.textContent = error.message || 'Could not confirm the order. Please try again.';
    reviewMessage.hidden = false;
  } finally {
    pending = false;
    confirmOrder.disabled = reviewPayload === null;
    confirmOrder.textContent = 'Place order';
    form.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = false; });
    renderCart();
  }
});
function refreshCart() {
  cartView.setAttribute('aria-busy', 'true');
  return loadCartCatalog().then(() => {
  renderCart();
  cartView.setAttribute('aria-busy', 'false');
}).catch(() => {
  cartView.textContent = 'Could not load your cart. Reload the page to try again.';
  cartView.setAttribute('aria-busy', 'false');
  });
}
window.addEventListener('pageshow', (event) => { if (event.persisted && !pending) refreshCart(); });
refreshCart();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
