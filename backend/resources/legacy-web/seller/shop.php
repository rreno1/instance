<?php $title = 'Manage shop'; $current = '/seller/orders'; require __DIR__ . '/../components/layout.php'; ?>
<header class="mb-6"><p><a href="/seller/orders">Back to seller orders</a></p><h1>Manage shop and menu</h1><p class="muted">Update your shop details and decide what customers can order.</p></header>
<p id="manage-message" class="message" role="status" hidden></p>
<div id="manage" class="columns" hidden>
  <form id="shop-form" class="panel stack">
    <h2>Shop details</h2>
    <p id="shop-status" class="muted"></p>
    <label>Name <input name="name" maxlength="100" required></label>
    <label>Description <textarea name="description" maxlength="1000"></textarea></label>
    <label>Pickup address <textarea name="pickup_address" maxlength="500"></textarea></label>
    <label class="choice"><input name="offers_pickup" type="checkbox"> Offer pickup</label>
    <label class="choice"><input name="offers_delivery" type="checkbox"> Offer delivery</label>
    <label>Delivery fee (₱) <input name="fee" type="number" min="0" step=".01" required></label>
    <label class="choice"><input name="is_open" type="checkbox"> Accept new orders</label>
    <button type="submit" class="button">Save shop</button>
  </form>
  <form id="wallet-form" class="panel stack">
    <h2>Wallet payments</h2>
    <p id="wallet-status" class="muted"></p>
    <a id="current-wallet" href="/api/v1/seller/shop/wallet-qr" target="_blank" rel="noopener" hidden>View current QR</a>
    <label>Receive-money QR <input name="wallet_qr" type="file" accept="image/jpeg,image/png" required></label>
    <label class="choice"><input type="checkbox" name="wallet_owner_confirmed" value="1" required> This QR belongs to my store’s receiving account.</label>
    <p class="muted">Use a reusable QR with no amount set. A replacement applies to new orders only.</p>
    <button type="submit" class="button">Save QR</button>
    <p class="message" role="status" hidden></p>
  </form>
  <section class="panel stack">
    <h2>Menu items</h2>
    <ul id="items" class="list"></ul>
    <form id="item-form" class="stack">
      <h3 id="item-heading">Add an item</h3>
      <label>Name <input name="name" maxlength="100" required></label>
      <label>Description <textarea name="description" maxlength="1000"></textarea></label>
      <label>Price (₱) <input name="price" type="number" min=".01" step=".01" required></label>
      <label class="choice"><input name="is_available" type="checkbox" checked> Available to order</label>
      <div class="row">
        <button type="submit" class="button">Save item</button>
        <button type="button" class="button secondary" id="cancel-edit" hidden>Cancel edit</button>
      </div>
    </form>
  </section>
</div>
<script<?= $nonceAttr ?>>
const shopForm = document.querySelector('#shop-form');
const itemForm = document.querySelector('#item-form');
const itemList = document.querySelector('#items');
const message = document.querySelector('#manage-message');
const cancel = document.querySelector('#cancel-edit');
let menu = [];
let editing = null;
let busy = false;
const cents = (amount) => Math.round(Number(amount) * 100);
function manageMessage(content) { message.textContent = content; message.hidden = !content; }
function resetItem() {
  itemForm.reset();
  editing = null;
  cancel.hidden = true;
  document.querySelector('#item-heading').textContent = 'Add an item';
}
function showWallet(enabled) {
  document.querySelector('#wallet-status').textContent = enabled ? 'Cash and wallet payments available.' : 'Cash only. Add a QR to accept wallet transfers.';
  document.querySelector('#current-wallet').hidden = !enabled;
}
const walletForm = document.querySelector('#wallet-form');
walletForm.addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = event.submitter;
  if (button.disabled) return;
  button.disabled = true;
  const status = walletForm.querySelector('[role=status]');
  status.hidden = true;
  try {
    const csrf = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!csrf.ok) throw new Error();
    const { token } = await csrf.json();
    const response = await fetch('/api/v1/seller/shop/wallet-qr', {
      method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: new FormData(walletForm),
    });
    const data = await response.json();
    if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || 'Could not save the wallet QR.');
    showWallet(data.has_wallet_qr);
    walletForm.reset();
    status.textContent = 'QR saved.';
  } catch (error) {
    status.textContent = error.message || 'Could not save the wallet QR.';
  } finally {
    status.hidden = false;
    button.disabled = false;
  }
});
function showShop(shop) {
  showWallet(Boolean(shop?.has_wallet_qr));
  shopForm.elements.name.value = shop?.name ?? '';
  shopForm.elements.description.value = shop?.description ?? '';
  shopForm.elements.pickup_address.value = shop?.pickup_address || '';
  shopForm.elements.offers_pickup.checked = shop ? Boolean(shop.offers_pickup) : true;
  shopForm.elements.offers_delivery.checked = Boolean(shop?.offers_delivery);
  shopForm.elements.is_open.checked = Boolean(shop?.is_open);
  shopForm.elements.fee.value = ((shop?.delivery_fee_cents ?? 0) / 100).toFixed(2);
  document.querySelector('#shop-status').textContent = shop?.status ? 'Review status: ' + statusText(shop.status) : 'Create your shop before adding menu items.';
}
function showMenu(items) {
  menu = items;
  itemList.innerHTML = menu.length ? menu.map((item) => `
  <li class="row"><div><strong>${safe(item.name)}</strong><p class="muted">${money(item.price_cents)} · ${item.is_available ? 'Available' : 'Unavailable'}</p></div>
  <button class="button secondary" type="button" data-edit="${safe(item.id)}" aria-label="Edit ${safe(item.name)}">Edit</button></li>`).join('') : '<li class="muted">No menu items yet.</li>';
}
async function loadShop() {
  const response = await fetch('/api/v1/seller/shop', { headers: { Accept: 'application/json' } });
  if ([401, 403].includes(response.status)) { manageMessage('Sign in with seller access to manage a shop.'); return; }
  if (!response.ok) throw new Error();
  const result = await response.json();
  if (!Array.isArray(result.items)) throw new Error();
  showShop(result.shop);
  showMenu(result.items);
  itemForm.hidden = !result.shop;
  document.querySelector('#manage').hidden = false;
}
itemList.addEventListener('click', (event) => {
  const button = event.target.closest('[data-edit]');
  if (!button || busy) return;
  const item = menu.find((entry) => String(entry.id) === button.dataset.edit);
  if (!item) return;
  editing = String(item.id);
  itemForm.elements.name.value = item.name;
  itemForm.elements.description.value = item.description ?? '';
  itemForm.elements.price.value = (item.price_cents / 100).toFixed(2);
  itemForm.elements.is_available.checked = Boolean(item.is_available);
  document.querySelector('#item-heading').textContent = 'Edit item';
  cancel.hidden = false;
  itemForm.elements.name.focus();
});
cancel.addEventListener('click', () => { resetItem(); itemForm.elements.name.focus(); });
shopForm.addEventListener('submit', async (event) => {
  event.preventDefault();
  if (busy) return;
  const pickup = shopForm.elements.offers_pickup.checked;
  const delivery = shopForm.elements.offers_delivery.checked;
  if (!pickup && !delivery) { manageMessage('Offer pickup, delivery, or both.'); return; }
  const payload = {
    name: shopForm.elements.name.value.trim(), description: shopForm.elements.description.value.trim() || null,
    offers_pickup: pickup, pickup_address: shopForm.elements.pickup_address.value.trim() || null,
    offers_delivery: delivery, delivery_fee_cents: delivery ? cents(shopForm.elements.fee.value) : 0,
    is_open: shopForm.elements.is_open.checked,
  };
  const button = event.submitter;
  button.disabled = true;
  busy = true;
  manageMessage('');
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/seller/shop', {
      method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(payload),
    });
    if (!response.ok) throw new Error();
    const {shop} = await response.json();
    showShop(shop);
    itemForm.hidden = !shop;
    manageMessage('Shop saved.');
  } catch {
    manageMessage('Could not save the shop. Check your details and try again.');
  } finally { busy = false; button.disabled = false; }
});
itemForm.addEventListener('submit', async (event) => {
  event.preventDefault();
  if (busy) return;
  const button = event.submitter;
  const payload = { name: itemForm.elements.name.value.trim(), description: itemForm.elements.description.value.trim() || null,
    price_cents: cents(itemForm.elements.price.value), is_available: itemForm.elements.is_available.checked };
  const selected = editing;
  busy = true;
  button.disabled = true;
  manageMessage('');
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/seller/menu' + (selected ? '/' + encodeURIComponent(selected) : ''), {
      method: selected ? 'PATCH' : 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(payload),
    });
    if (!response.ok) throw new Error();
    const {item} = await response.json();
    showMenu(selected ? menu.map((entry) => String(entry.id) === selected ? item : entry) : [...menu, item]);
    resetItem();
    manageMessage('Menu item saved.');
  } catch {
    manageMessage('Could not save this item. Check your details and try again.');
  } finally { busy = false; button.disabled = false; }
});
loadShop().catch(() => manageMessage('Could not load your shop. Reload to try again.'));
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
