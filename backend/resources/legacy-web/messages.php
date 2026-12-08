<?php $title = 'Messages'; $current = '/messages'; require __DIR__ . '/components/layout.php'; ?>
<header class="mb-6"><h1>Messages</h1><p class="muted">Private conversations with the other party on your orders.</p></header>
<div class="columns">
  <section class="panel stack" aria-labelledby="inbox-heading">
    <header class="row"><h2 id="inbox-heading">Inbox</h2><button id="refresh-inbox" class="button secondary">Refresh</button></header>
    <p id="unread-total" class="muted" role="status"></p>
    <ul id="message-threads" class="list" aria-label="Order threads"></ul>
    <nav id="inbox-page-controls" class="row" aria-label="Inbox pages" hidden>
      <button id="newer-threads" class="button secondary" type="button">Newer conversations</button>
      <button id="older-threads" class="button secondary" type="button">Older conversations</button>
    </nav>
  </section>
  <section class="panel stack" aria-labelledby="thread-heading">
    <h2 id="thread-heading">Select an order</h2>
    <a id="open-order" hidden>Open order</a>
    <button id="older-messages" class="button secondary" type="button" hidden>Older messages</button>
    <ul id="thread-messages" class="list" aria-live="polite"></ul>
    <p id="thread-state" class="message" role="status" hidden></p>
    <form id="send-message" class="stack" hidden>
      <label>Message <textarea name="body" required maxlength="2000" rows="3"></textarea></label>
      <button class="button" type="submit">Send message</button>
    </form>
  </section>
</div>
<script<?= $nonceAttr ?>>
const threads = document.querySelector('#message-threads');
const messageList = document.querySelector('#thread-messages');
const messageForm = document.querySelector('#send-message');
const olderMessages = document.querySelector('#older-messages');
const threadState = document.querySelector('#thread-state');
let activeOrder = null, oldestPage = null, generation = 0;
let inboxCursor = null, olderInbox = null, inboxTrail = [], inboxController;
const inboxControls = document.querySelector('#inbox-page-controls');
const olderThreads = document.querySelector('#older-threads');
const newerThreads = document.querySelector('#newer-threads');
const startingOrder = new URLSearchParams(location.search).get('order');
function status(message) {
  threadState.hidden = !message;
  threadState.textContent = message;
}
async function loadInbox(before = inboxCursor, trail = inboxTrail) {
  inboxController?.abort();
  const controller = new AbortController();
  inboxController = controller;
  threads.setAttribute('aria-busy', 'true');
  olderThreads.disabled = newerThreads.disabled = true;
  try {
    const url = '/api/v1/messages' + (before ? '?before=' + encodeURIComponent(before) : '');
    const response = await fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}, signal: controller.signal});
    if (!response.ok) throw new Error();
    const {threads: result, next_before: next} = await response.json();
    if (controller !== inboxController) return;
    inboxCursor = before;
    olderInbox = next;
    inboxTrail = trail;
    const unread = result.reduce((sum, thread) => sum + Number(thread.unread_count || 0), 0);
    document.querySelector('#unread-total').textContent = unread ? unread + ' unread on this page' : 'No unread messages on this page';
    threads.innerHTML = result.length ? result.map((thread) => `<li><button class="button secondary" type="button" data-order="${safe(thread.order_id)}">
      ${safe(thread.shop_name)} · Order ${safe(thread.order_id)}${Number(thread.unread_count) ? ' · ' + safe(thread.unread_count) + ' unread' : ''}</button></li>`).join('')
      : '<li class="muted">No conversations on this page.</li>';
  } catch (error) {
    if (controller !== inboxController || error.name === 'AbortError') return;
    threads.innerHTML = '<li>Could not load the inbox. Use Refresh to try again.</li>';
  } finally {
    if (controller === inboxController) {
      threads.setAttribute('aria-busy', 'false');
      inboxControls.hidden = !inboxTrail.length && !olderInbox;
      olderThreads.disabled = !olderInbox;
      newerThreads.disabled = inboxTrail.length === 0;
    }
  }
}
olderThreads.addEventListener('click', () => { if (olderInbox) loadInbox(olderInbox,[...inboxTrail,inboxCursor]); });
newerThreads.addEventListener('click', () => { if (inboxTrail.length) loadInbox(inboxTrail.at(-1),inboxTrail.slice(0,-1)); });
async function loadThread(order, before = null) {
  if (!/^\d+$/.test(order)) return;
  const nonce = ++generation;
  const seenInboxRequest = inboxController;
  const replacing = activeOrder !== order;
  activeOrder = order;
  if (replacing) {
    messageList.replaceChildren();
    messageForm.reset();
    messageForm.hidden = true;
  }
  document.querySelector('#thread-heading').textContent = 'Order ' + order;
  const orderLink = document.querySelector('#open-order');
  await sessionReady;
  if (nonce !== generation) return;
  orderLink.href = (sessionUser?.role === 'store' ? '/seller/orders' : '/orders') + '#order-' + encodeURIComponent(order);
  orderLink.hidden = false;
  status('');
  try {
    const response = await fetch('/api/v1/orders/' + order + '/messages' + (before ? '?before=' + encodeURIComponent(before) : ''), {
      credentials: 'same-origin', headers: { Accept: 'application/json' },
    });
    if (!response.ok) throw new Error();
    const data = await response.json();
    if (nonce !== generation) return;
    const rendered = data.messages.map((message) => `<li class="panel"><strong>${message.is_notice ? 'Tabo payment update' : (message.mine ? 'You' : 'Other party')}</strong>
      <p class="message-body">${safe(message.body)}</p><small class="muted">${safe(message.created_at)}</small></li>`).join('');
    if (before) messageList.insertAdjacentHTML('afterbegin', rendered);
    else messageList.innerHTML = rendered || '<li class="muted">No messages on this order yet.</li>';
    oldestPage = data.next_before;
    olderMessages.hidden = !oldestPage;
    messageForm.hidden = !data.can_send;
    if (!data.can_send) status('This conversation is read only.');
    if (!before && data.unread_count && data.messages.length) {
      const csrf = await fetch('/api/v1/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!csrf.ok || nonce !== generation) return;
      const { token } = await csrf.json();
      const read = await fetch('/api/v1/orders/' + order + '/messages/read', {
        method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ through_id: data.messages[data.messages.length - 1].id }),
      });
      if (read.ok && nonce === generation && seenInboxRequest === inboxController) await loadInbox();
    }
  } catch {
    if (nonce === generation) status('Could not load this conversation.');
  }
}
threads.addEventListener('click', (event) => {
  const button = event.target.closest('[data-order]');
  if (button) loadThread(button.dataset.order);
});
document.querySelector('#refresh-inbox').addEventListener('click', () => { loadInbox(null, []); if (activeOrder) loadThread(activeOrder); });
olderMessages.addEventListener('click', () => { if (activeOrder && oldestPage) loadThread(activeOrder, oldestPage); });
messageForm.addEventListener('submit', async (event) => {
  event.preventDefault();
  const order = activeOrder, button = messageForm.querySelector('button');
  const body = messageForm.elements.body.value.trim();
  if (!order || !body || button.disabled) return;
  button.disabled = true;
  try {
    const csrf = await fetch('/api/v1/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!csrf.ok) throw new Error();
    const { token } = await csrf.json();
    const response = await fetch('/api/v1/orders/' + order + '/messages', {
      method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ body }),
    });
    if (!response.ok) throw new Error();
    if (order === activeOrder) {
      messageForm.reset();
      await loadThread(order);
    }
    await loadInbox();
  } catch {
    if (order === activeOrder) status('The message could not be confirmed. Refresh before retrying.');
  } finally {
    button.disabled = false;
  }
});
loadInbox();
if (startingOrder) loadThread(startingOrder);
</script>
<?php require __DIR__ . '/components/footer.php'; ?>
