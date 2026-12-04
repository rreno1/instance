<?php $title = 'Store application'; $current = '/store/application'; require __DIR__ . '/../components/layout.php'; ?>
<section class="panel auth-panel stack" aria-labelledby="store-application-title">
  <header>
    <p class="eyebrow">Store account</p>
    <h1 id="store-application-title">Store application</h1>
    <p class="muted">Check your review status and see what to do next.</p>
  </header>
  <p id="store-application-message" class="message" role="status">Loading your application…</p>
  <div id="store-application-detail" class="stack" hidden>
    <p id="store-application-state"><span class="pill"></span></p>
    <h2 id="store-application-name"></h2>
    <p id="store-application-description" class="muted"></p>
    <p id="store-application-reason" class="message" hidden></p>
    <a id="store-application-next" class="button" hidden></a>
  </div>
  <button id="store-application-retry" type="button" class="button secondary" hidden>Retry</button>
</section>
<script<?= $nonceAttr ?>>
(() => {
  const message = document.querySelector('#store-application-message');
  const detail = document.querySelector('#store-application-detail');
  const reason = document.querySelector('#store-application-reason');
  const retry = document.querySelector('#store-application-retry');
  const next = document.querySelector('#store-application-next');
  const states = {
    pending: ['Under review', 'Your application is with the review team. You can return here to check its status.'],
    approved: ['Approved', 'Your store is approved. Finish your storefront setup before opening for orders.'],
    rejected: ['Not approved', 'Your application was not approved. Contact Tabo support if you need help with the decision.'],
    suspended: ['Suspended', 'Your storefront is suspended and cannot take orders. Contact Tabo support for next steps.'],
  };
  async function loadApplication() {
    retry.hidden = true;
    detail.hidden = true;
    message.hidden = false;
    message.textContent = 'Loading your application…';
    try {
      const response = await fetch('/api/v1/store/application', {
        credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store',
      });
      if (response.status === 401) { location.replace('/auth/login'); return; }
      if (response.status === 403 || response.status === 404) {
        message.textContent = 'No store application is available for this account. Sign in with the account used to register your store.';
        return;
      }
      if (!response.ok) throw new Error();
      const { shop } = await response.json();
      if (!shop || !Object.hasOwn(states, shop.status)) throw new Error();
      const [label, description] = states[shop.status];
      document.querySelector('#store-application-state .pill').textContent = label;
      document.querySelector('#store-application-name').textContent = shop.name || 'Your store';
      document.querySelector('#store-application-description').textContent = shop.status === 'approved' && shop.onboarded_at
        ? 'Your storefront setup is complete. Manage your shop and orders in the seller workspace.'
        : description;
      reason.textContent = shop.decision_reason ? 'Review note: ' + shop.decision_reason : '';
      reason.hidden = !reason.textContent;
      next.hidden = shop.status !== 'approved';
      if (!next.hidden) {
        next.href = shop.onboarded_at ? '/seller/orders' : '/store/onboarding';
        next.textContent = shop.onboarded_at ? 'Open seller workspace' : 'Set up storefront';
      } else {
        next.removeAttribute('href');
      }
      message.hidden = true;
      detail.hidden = false;
    } catch {
      message.textContent = 'Could not load your application. Try again.';
      retry.hidden = false;
    }
  }
  retry.addEventListener('click', loadApplication);
  sessionReady.then(() => {
    if (!sessionLoaded) { message.textContent = 'Could not load your account. Reload the page and try again.'; return; }
    if (!sessionUser) { location.replace('/auth/login'); return; }
    if (sessionUser.email_verified === false) { location.replace('/auth/verify-email'); return; }
    loadApplication();
  });
})();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
