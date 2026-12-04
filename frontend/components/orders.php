<?php
$seller = $seller ?? false;
$title = $seller ? 'Seller orders' : 'My orders';
$current = $seller ? '/seller/orders' : '/orders';
require __DIR__ . '/layout.php';
?>
<header class="mb-6"><h1><?= $title ?></h1><p class="muted"><?= $seller ? 'Review orders and update fulfillment.' : 'Review your orders and check their status.' ?></p></header>
<?php if ($seller): ?><p><a class="button secondary" href="/seller/shop">Manage shop and menu</a></p><?php endif; ?>
<section id="orders" class="stack" aria-live="polite"><p>Loading orders…</p></section>
<script<?= $nonceAttr ?>>
const orders = document.querySelector('#orders');
const sellerMode = <?= $seller ? 'true' : 'false' ?>;
const endpoint = sellerMode ? '/api/v1/seller/orders' : '/api/v1/orders';
async function loadOrders() {
  try {
    const response = await fetch(endpoint, { headers: { Accept: 'application/json' } });
    if (response.status === 401) { orders.textContent = 'Sign in to view orders.'; return; }
    if (response.status === 403) { orders.textContent = 'Seller access is required.'; return; }
    if (!response.ok) throw new Error();
    const result = await response.json();
    if (!Array.isArray(result.orders)) throw new Error();
    orders.innerHTML = result.orders.length ? result.orders.map((order) => `<article class="panel stack">
      <header class="row"><div><h2>${safe(order.shop_name || 'Order')}</h2>
        <span class="muted">#${safe(String(order.id).slice(0, 8))} · ${safe(statusText(order.method))}</span></div>
        <span class="pill">${safe(statusText(order.status))}</span></header>
      <ul class="list">${(order.items ?? []).map((item) => `<li class="row">
        <span>${safe(item.quantity)} × ${safe(item.item_name)}</span><span>${money(item.unit_price_cents * item.quantity)}</span>
      </li>`).join('')}</ul>
      ${sellerMode ? `<div><p>Contact: ${safe(order.phone || 'Not provided')}</p>
        ${order.method === 'delivery' ? `<p>Delivery: ${safe(order.delivery_address || 'Not provided')}</p>` : ''}
        ${order.note ? `<p>Note: ${safe(order.note)}</p>` : ''}</div>` : ''}
      ${order.method === 'pickup' && order.pickup_address ? '<p>Pickup address: ' + safe(order.pickup_address) + '</p>' : ''}
      <p class="muted">Pay the store directly · ${order.payment_preference === 'e_wallet' ? 'E-wallet preferred' : 'Cash preferred'}</p>
      <p><a class="button secondary" href="/messages?order=${encodeURIComponent(order.id)}">Messages</a></p>
      ${!sellerMode && order.status === 'completed' && !order.has_review ? `<form class="stack" data-review="${safe(order.id)}">
        <label>Rating <select name="rating" required><option value="">Select rating</option><option value="5">5</option><option value="4">4</option><option value="3">3</option><option value="2">2</option><option value="1">1</option></select></label>
        <label>Comment <textarea name="comment" maxlength="1000"></textarea></label><button class="button">Submit review</button>
        <p class="message" role="status" hidden></p></form>` : ''}
      <p class="row"><span>Total</span><strong class="price">${money(order.total_cents)}</strong></p>
      ${sellerMode && order.next_statuses?.length ? `<form class="row" data-order="${safe(order.id)}">
        <label>Next status <select name="status">${order.next_statuses.map((status) => `<option value="${safe(status)}">${safe(statusText(status))}</option>`).join('')}</select></label>
        <button type="submit" class="button">Update status</button>
        <p class="message" role="status" hidden></p></form>` : ''}
    </article>`).join('') : '<p class="panel muted">No orders yet.</p>';
  } catch {
    orders.textContent = 'Could not load orders. Reload to try again.';
  }
}
orders.addEventListener('submit', async (event) => {
  const form = event.target;
  if (!sellerMode || !form.matches('form[data-order]')) return;
  event.preventDefault();
  const button = form.querySelector('button');
  if (button.disabled) return;
  const message = form.querySelector('[role=status]');
  button.disabled = true;
  message.hidden = true;
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch(endpoint + '/' + encodeURIComponent(form.dataset.order) + '/status', {
      method: 'PATCH', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ status: form.elements.status.value }),
    });
    if (!response.ok) throw new Error();
    await loadOrders();
  } catch {
    message.textContent = 'Could not update the order. Reload to check its status before trying again.';
    message.hidden = false;
  } finally {
    button.disabled = false;
  }
});
orders.addEventListener('submit', async (event) => {
  const form = event.target;
  if (sellerMode || !form.matches('form[data-review]')) return;
  event.preventDefault();
  const button = form.querySelector('button');
  if (button.disabled) return;
  button.disabled = true;
  const message = form.querySelector('[role=status]');
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/orders/' + encodeURIComponent(form.dataset.review) + '/review', {
      method: 'POST', credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ rating: Number(form.elements.rating.value), comment: form.elements.comment.value.trim() || null }),
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message);
    await loadOrders();
  } catch (error) {
    message.textContent = error.message || 'Could not save the review.';
    message.hidden = false;
    button.disabled = false;
  }
});
loadOrders();
</script>
<?php require __DIR__ . '/footer.php'; ?>
