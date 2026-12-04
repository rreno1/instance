<?php $title = 'Finish setting up your account'; $current = '/onboarding'; require __DIR__ . '/../components/layout.php'; ?>
<section class="panel auth-panel stack" aria-labelledby="onboarding-title">
  <header>
    <p class="eyebrow">Customer setup</p>
    <h1 id="onboarding-title">Set up your profile</h1>
    <p class="muted">Save your contact and checkout preferences once. You can still review the details when placing an order.</p>
  </header>
  <p id="onboarding-message" class="message" role="status" hidden></p>
  <form id="onboarding-form" class="stack" method="post" hidden>
    <label>Full name <input name="name" autocomplete="name" maxlength="100" required></label>
    <label>Contact phone <input name="phone" type="tel" autocomplete="tel" maxlength="32" required></label>
    <label>Address <textarea name="address" autocomplete="street-address" maxlength="500"></textarea></label>
    <label>Checkout payment preference
      <select name="payment_preference" required>
        <option value="">Choose a preference</option>
        <option value="cash">Cash</option>
        <option value="e_wallet">E-wallet</option>
      </select>
    </label>
    <p class="muted">This only saves your preference. No payment details are collected and you won’t be charged.</p>
    <button type="submit" class="button">Complete setup</button>
  </form>
</section>
<script<?= $nonceAttr ?>>
const setupForm = document.querySelector('#onboarding-form');
const setupMessage = document.querySelector('#onboarding-message');
function showSetupMessage(text) { setupMessage.textContent = text; setupMessage.hidden = !text; }
sessionReady.then(() => {
  if (!sessionLoaded) { showSetupMessage('Could not load your account. Reload and try again.'); return; }
  if (!sessionUser) { location.replace('/auth/login'); return; }
  if (!sessionUser.email_verified) { location.replace('/auth/verify-email'); return; }
  if (sessionUser.onboarding_complete || sessionUser.role !== 'customer') {
    location.replace('/');
    return;
  }
  setupForm.elements.name.value = sessionUser.name ?? '';
  setupForm.hidden = false;
});
setupForm.addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = setupForm.querySelector('button');
  if (button.disabled || setupForm.hidden) return;
  button.disabled = true;
  showSetupMessage('');
  try {
    const payload = Object.fromEntries(new FormData(setupForm));
    for (const key of ['name', 'phone', 'address']) payload[key] = payload[key].trim();
    const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/customer/profile', {
      method: 'PUT', credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(payload),
    });
    if (!response.ok) {
      const data = await response.json().catch(() => ({}));
      const validation = response.status === 422 ? Object.values(data.errors ?? {}).flat()[0] : null;
      showSetupMessage(validation || 'Could not save your profile. Please try again.');
      return;
    }
    location.replace('/');
  } catch {
    showSetupMessage('Could not save your profile. Please try again.');
  } finally {
    button.disabled = false;
  }
});
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
