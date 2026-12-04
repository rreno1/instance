<?php $title = 'Shop reviews'; $current = '/admin'; require __DIR__ . '/../components/layout.php'; ?>
<header><h1>Shop reviews</h1><p class="muted">Review seller shops before they appear in the marketplace.</p></header>
<section id="shops" class="stack" aria-live="polite"><p>Loading shops…</p></section>
<script<?= $nonceAttr ?>>
const shopList = document.querySelector('#shops');
async function loadShops() {
  try {
    const response = await fetch('/api/v1/admin/shops', { headers: { Accept: 'application/json' } });
    if ([401, 403].includes(response.status)) { shopList.textContent = 'Administrator access is required.'; return; }
    if (!response.ok) throw new Error();
    const result = await response.json();
    if (!Array.isArray(result.shops)) throw new Error();
    shopList.innerHTML = result.shops.length ? result.shops.map((shop) => `<article class="panel">
      <div class="row"><h2>${safe(shop.name)}</h2><span class="pill">${safe(statusText(shop.status))}</span></div>
      <p>${safe(shop.description)}</p>
      ${shop.status === 'pending' ? `<form data-shop="${safe(shop.id)}" class="row">
        <button name="status" value="approved" class="button">Approve</button>
        <button name="status" value="rejected" class="button secondary">Reject</button>
        <p class="message" role="status" hidden></p>
      </form>` : ''}
    </article>`).join('') : '<p class="panel muted">No shops yet.</p>';
  } catch {
    shopList.textContent = 'Could not load the review list. Reload to try again.';
  }
}
shopList.addEventListener('submit', async (event) => {
  const form = event.target;
  if (!form.matches('form[data-shop]') || !event.submitter) return;
  event.preventDefault();
  const status = event.submitter.value;
  if (!window.confirm(status === 'approved' ? 'Approve this shop?' : 'Reject this shop?')) return;
  for (const button of form.querySelectorAll('button')) button.disabled = true;
  const message = form.querySelector('[role=status]');
  message.hidden = true;
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/admin/shops/' + encodeURIComponent(form.dataset.shop) + '/status', {
      method: 'PATCH', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ status }),
    });
    if (!response.ok) throw new Error();
    await loadShops();
  } catch {
    message.textContent = 'Could not update this shop. Reload to check before trying again.';
    message.hidden = false;
  } finally {
    for (const button of form.querySelectorAll('button')) button.disabled = false;
  }
});
loadShops();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
