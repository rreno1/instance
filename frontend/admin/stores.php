<?php $title = 'Manage stores'; $current = '/admin/stores'; require __DIR__ . '/../components/layout.php'; require __DIR__ . '/navigation.php'; ?>
<header class="mt-5"><h1>Stores</h1><p class="muted">Invite store owners, review their documents, and manage their status.</p></header>
<section class="panel stack">
  <h2>Create a store invitation</h2>
  <form id="store-invite" class="row">
    <label>Store owner’s email <input name="email" type="email" required maxlength="254"></label>
    <button class="button">Create invite link</button>
  </form>
  <p id="invite-result" class="message" role="status" hidden></p>
  <label id="invite-output" hidden>Share this privately with the owner <input id="invite-link" readonly></label>
</section>
<label>Status <select id="store-filter"><option value="">All stores</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option><option value="suspended">Suspended</option></select></label>
<section id="store-applications" class="stack" aria-live="polite"><p>Loading stores…</p></section>
<nav class="row" aria-label="Store pages"><button id="store-prev" class="button secondary" disabled>Previous</button><button id="store-next" class="button secondary" disabled>Next</button></nav>
<script<?= $nonceAttr ?>>
const storeList = document.querySelector('#store-applications'), storeFilter = document.querySelector('#store-filter');
const storePrev = document.querySelector('#store-prev'), storeNext = document.querySelector('#store-next');
let storePage = 1;
async function loadStoreApplications() {
  storePrev.disabled = storeNext.disabled = true;
  try {
    const query = new URLSearchParams({ page: storePage });
    if (storeFilter.value) query.set('status', storeFilter.value);
    const response = await fetch('/api/v1/admin/store-applications?' + query, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error();
    const result = await response.json();
    storeList.innerHTML = result.data.length ? result.data.map((store) => {
      const id = encodeURIComponent(store.id);
      const verified = Boolean(store.owner?.email_verified_at);
      const actions = store.status === 'pending'
        ? `<button name="status" value="approved" class="button" ${verified && store.has_business_document ? '' : 'disabled'}>Approve</button>
           <button name="status" value="rejected" class="button secondary">Reject</button>`
        : (store.status === 'approved' ? '<button name="status" value="suspended" class="button secondary">Suspend</button>' : '');
      return `<article class="panel stack"><header class="row"><h2>${safe(store.name)}</h2><span class="pill">${safe(statusText(store.status))}</span></header>
        <p>${safe(store.owner?.name)} · ${safe(store.owner?.email)} · ${verified ? 'Email verified' : 'Waiting for email verification'}</p>
        ${store.has_business_document ? `<p><a href="/api/v1/admin/store-applications/${id}/document">Download private business document</a></p>` : '<p class="muted">No document on file.</p>'}
        ${store.decision_reason ? '<p class="muted">' + safe(store.decision_reason) + '</p>' : ''}
        ${actions ? `<form class="stack" data-store="${id}"><label>Decision reason <textarea name="reason" maxlength="500" rows="2"></textarea></label>
          <div class="row">${actions}</div><p class="message" role="status" hidden></p></form>` : ''}</article>`;
    }).join('') : '<p class="muted">No matching stores.</p>';
    storePrev.disabled = storePage <= 1;
    storeNext.disabled = storePage >= result.last_page;
  } catch {
    storeList.textContent = 'Could not load store applications.';
  }
}
storeFilter.addEventListener('change', () => { storePage = 1; loadStoreApplications(); });
storePrev.addEventListener('click', () => { storePage -= 1; loadStoreApplications(); });
storeNext.addEventListener('click', () => { storePage += 1; loadStoreApplications(); });
const inviteForm = document.querySelector('#store-invite');
inviteForm.addEventListener('submit', async (event) => {
  event.preventDefault();
  const message = document.querySelector('#invite-result');
  const link = document.querySelector('#invite-link');
  const button = inviteForm.querySelector('button');
  button.disabled = true;
  link.value = '';
  document.querySelector('#invite-output').hidden = true;
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/admin/store-invitations', {
      method: 'POST', credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ email: inviteForm.elements.email.value.trim() }),
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.message);
    const url = new URL(result.url, location.origin);
    if (url.origin !== location.origin || url.pathname !== '/store/register') throw new Error();
    link.value = url.href;
    document.querySelector('#invite-output').hidden = false;
    link.focus();
    link.select();
    message.textContent = 'Invite created. It has not been sent.';
  } catch (error) {
    message.textContent = error.message || 'Could not create this invitation.';
  } finally {
    message.hidden = false;
    button.disabled = false;
  }
});
storeList.addEventListener('submit', async (event) => {
  const form = event.target;
  if (!form.matches('form[data-store]') || !event.submitter) return;
  event.preventDefault();
  const status = event.submitter.value;
  if (!confirm(status === 'suspended' ? 'Suspend this store and stop new orders?' : status === 'approved' ? 'Approve this store application?' : 'Reject this store application?')) return;
  const message = form.querySelector('[role=status]');
  event.submitter.disabled = true;
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/admin/store-applications/' + form.dataset.store + '/status', {
      method: 'PATCH', credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ status, reason: form.elements.reason.value.trim() || null }),
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.message);
    loadStoreApplications();
  } catch (error) {
    message.textContent = error.message || 'Could not update the store.';
    message.hidden = false;
    event.submitter.disabled = false;
  }
});
loadStoreApplications();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
