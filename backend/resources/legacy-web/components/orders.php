<?php
$seller = $seller ?? false;
$title = $seller ? 'Seller orders' : 'My orders';
$current = $seller ? '/seller/orders' : '/orders';
require __DIR__ . '/layout.php';
?>
<header class="mb-6"><h1><?= $title ?></h1><p class="muted"><?= $seller ? 'Review orders and update fulfillment.' : 'Review your orders and check their status.' ?></p></header>
<?php if ($seller): ?><p><a class="button secondary" href="/seller/shop">Manage shop and menu</a></p><?php endif; ?>
<section id="orders" class="stack order-list" aria-live="polite"><p>Loading orders…</p></section>
<script<?= $nonceAttr ?>>
const orders = document.querySelector('#orders');
const sellerMode = <?= $seller ? 'true' : 'false' ?>;
const endpoint = sellerMode ? '/api/v1/seller/orders' : '/api/v1/orders';
const actionLabels = {accepted:'Accept order', rejected:'Reject order', preparing:'Start preparing', ready_for_pickup:'Ready for pickup', out_for_delivery:'Out for delivery', completed:'Complete order'};
function paymentBlock(order) {
  const state = order.wallet_payment_status;
  if (!state) return order.payment_preference === 'e_wallet'
    ? '<p class="muted">Legacy wallet order · Payment not tracked in Tabo</p>'
    : '<p class="muted">Pay the store directly · Cash</p>';
  const labels = { unpaid: 'Not paid', reported: 'Awaiting store confirmation', not_found: 'Transfer not found', paid: 'Paid' };
  const route = '/api/v1/orders/' + encodeURIComponent(order.id) + '/payment-qr';
  const note = state === 'not_found' ? '<p>Check your reference or message the store. Do not send another payment.</p>' : '';
  return `<section class="stack payment-panel" aria-label="Payment">
    <p><strong>E-wallet · ${safe(labels[state])}</strong></p>
    ${order.wallet_reference ? `<p class="muted">Reference: ${safe(order.wallet_reference)}</p>` : ''}
    ${!sellerMode && state === 'unpaid' && order.status === 'placed' ? '<p class="muted">The QR appears here after the store accepts your order. Don’t pay yet.</p>' : ''}
    ${!sellerMode && order.status === 'accepted' && state === 'unpaid' && !order.can_report_payment ? '<p>Payment is unavailable. Do not send money.</p>' : ''}
    ${!sellerMode && order.can_report_payment ? `<p>Send exactly <strong>${money(order.total_cents)}</strong> to ${safe(order.shop_name)}. Check the recipient in your wallet app before sending.</p>
      <img src="${route}" class="w-48 max-w-full h-auto" width="192" height="192" alt="Store’s receive-money QR">
      <p><a href="${route}" download="tabo-payment-qr.png">Save QR to scan from your wallet app</a></p>` : ''}
    ${!sellerMode ? note : ''}
    ${!sellerMode && order.can_report_payment ? `<form class="stack" data-report="${safe(order.id)}">
      <label>Transaction reference <input name="reference" required minlength="5" maxlength="64" pattern="[A-Za-z0-9\\-]+" autocomplete="off"></label>
      <div><button type="submit" class="button">I’ve paid</button></div>
      <p class="message" role="status" hidden></p></form>` : ''}
    ${sellerMode && state === 'reported' ? `<form class="stack" data-decision="${safe(order.id)}" data-version="${safe(order.wallet_report_version)}">
      <p>Check that <strong>${money(order.total_cents)}</strong> with this reference actually arrived in your wallet.</p>
      <div class="row"><button type="submit" name="decision" value="confirm" class="button">Confirm payment</button>
      <button type="submit" name="decision" value="not-found" class="button secondary">Transfer not found</button></div>
      <p class="message" role="status" hidden></p></form>` : ''}
    </section>`;
}
function orderProgress(order) {
  const stages = [['placed', 'Placed'], ['accepted','Accepted'], ['preparing','Preparing'],
    order.method === 'delivery' ? ['out_for_delivery','Out for delivery'] : ['ready_for_pickup','Ready for pickup'],
    ['completed','Completed']];
  const active = stages.findIndex(([code]) => code === order.status);
  if (active < 0) return '';
  return `<ol class="order-progress" aria-label="Order progress">${stages.map(([, label], index) =>
    `<li${index === active ? ' aria-current="step"' : ''}>${index < active ? '<span aria-hidden="true">✓ </span>' : ''}${label}</li>`).join('')}</ol>`;
}
async function loadOrders() {
  try {
    const response = await fetch(endpoint, { headers: { Accept: 'application/json' } });
    if (response.status === 401) { orders.textContent = 'Sign in to view orders.'; return; }
    if (response.status === 403) { orders.textContent = 'Seller access is required.'; return; }
    if (!response.ok) throw new Error();
    const result = await response.json();
    if (!Array.isArray(result.orders)) throw new Error();
    orders.innerHTML = result.orders.length ? result.orders.map((order) => `<article class="panel stack" id="order-${safe(order.id)}">
      <header class="row"><div><h2>${safe(order.shop_name || 'Order')}</h2>
        <span class="muted">#${safe(String(order.id).slice(0, 8))} · ${safe(statusText(order.method))}</span></div>
        <span class="pill">${safe(statusText(order.status))}</span></header>
      ${orderProgress(order)}
      <ul class="list">${(order.items ?? []).map((item) => `<li class="row">
        <span>${safe(item.quantity)} × ${safe(item.item_name)}</span><span>${money(item.unit_price_cents * item.quantity)}</span>
      </li>`).join('')}</ul>
      ${sellerMode ? `<div><p>Contact: ${safe(order.phone || 'Not provided')}</p>
        ${order.method === 'delivery' ? `<p>Delivery: ${safe(order.delivery_address || 'Not provided')}</p>` : ''}
        ${order.note ? `<p>Note: ${safe(order.note)}</p>` : ''}</div>` : ''}
      ${order.method === 'pickup' && order.pickup_address ? '<p>Pickup address: ' + safe(order.pickup_address) + '</p>' : ''}
      ${paymentBlock(order)}
      <p><a class="button secondary" href="/messages?order=${encodeURIComponent(order.id)}">Messages</a></p>
      ${!sellerMode && order.status === 'completed' && !order.has_review ? `<form class="stack" data-review="${safe(order.id)}">
        <label>Rating <select name="rating" required><option value="">Select rating</option><option value="5">5</option><option value="4">4</option><option value="3">3</option><option value="2">2</option><option value="1">1</option></select></label>
        <label>Comment <textarea name="comment" maxlength="1000"></textarea></label><button class="button">Submit review</button>
        <p class="message" role="status" hidden></p></form>` : ''}
      <p class="row"><span>Total</span><strong class="price">${money(order.total_cents)}</strong></p>
      ${sellerMode && order.next_statuses?.length ? `<form class="row" data-order="${safe(order.id)}">
        ${order.next_statuses.map((status) => `<button type="submit" name="status" value="${safe(status)}" class="button${status === 'rejected' ? ' secondary' : ''}">${safe(actionLabels[status] || statusText(status))}</button>`).join('')}
        <p class="message" role="status" hidden></p></form>` : ''}
    </article>`).join('') : '<div class="panel stack"><strong>No orders yet</strong><p class="muted">When an order is placed, it will appear here.</p>' + (sellerMode ? '' : '<div><a class="button secondary" href="/">Browse the market</a></div>') + '</div>';
    if (location.hash.startsWith('#order-')) document.getElementById(location.hash.slice(1))?.scrollIntoView({ block: 'nearest' });
  } catch {
    orders.textContent = 'Could not load orders. Reload to try again.';
  }
}
orders.addEventListener('submit', async (event) => {
  const form = event.target;
  if (!sellerMode || !form.matches('form[data-order]')) return;
  event.preventDefault();
  const status = event.submitter?.value;
  const buttons = [...form.querySelectorAll('button')];
  if (!Object.hasOwn(actionLabels, status) || buttons.some(button => button.disabled)) return;
  if (status === 'rejected' && !window.confirm('Reject this order?')) return;
  const message = form.querySelector('[role=status]');
  buttons.forEach(button => { button.disabled = true; });
  message.hidden = true;
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch(endpoint + '/' + encodeURIComponent(form.dataset.order) + '/status', {
      method: 'PATCH', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ status }),
    });
    if (!response.ok) throw new Error();
    await loadOrders();
  } catch {
    message.textContent = 'Could not update the order. Reload to check its status before trying again.';
    message.hidden = false;
  } finally {
    buttons.forEach(button => { button.disabled = false; });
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
orders.addEventListener('submit', async (event) => {
  const form = event.target;
  if (!form.matches('form[data-report], form[data-decision]')) return;
  event.preventDefault();
  const buttons = [...form.querySelectorAll('button')];
  if (buttons.some((button) => button.disabled)) return;
  const report = form.hasAttribute('data-report');
  const confirmed = event.submitter?.value === 'confirm';
  if (!report && confirmed && !window.confirm('Confirm that the amount and reference match the transfer in your wallet?')) return;
  const id = report ? form.dataset.report : form.dataset.decision;
  const message = form.querySelector('[role=status]');
  buttons.forEach((button) => { button.disabled = true; });
  message.hidden = true;
  try {
    const csrf = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!csrf.ok) throw new Error();
    const { token } = await csrf.json();
    const response = await fetch(endpoint + '/' + encodeURIComponent(id) + (report ? '/payment-report' : '/payment'), {
      method: report ? 'POST' : 'PATCH',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(report ? { reference: form.elements.reference.value.trim() }
        : { confirmed, version: Number(form.dataset.version) }),
    });
    if (!response.ok) {
      const problem = await response.json().catch(() => ({}));
      throw new Error(Object.values(problem.errors || {}).flat()[0] || problem.message || 'Could not save payment status.');
    }
    await loadOrders();
  } catch (error) {
    message.textContent = error.message || 'Could not save payment status. Reload to check before trying again.';
    message.hidden = false;
  } finally {
    buttons.forEach((button) => { button.disabled = false; });
  }
});
loadOrders();
</script>
<?php require __DIR__ . '/footer.php'; ?>
