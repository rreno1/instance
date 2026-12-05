<?php $title = 'Set up your storefront'; $current = '/store/onboarding'; require __DIR__ . '/../components/layout.php'; ?>
<section class="panel auth-panel stack" aria-labelledby="store-onboarding-title">
  <header>
    <p class="eyebrow">Approved store</p>
    <h1 id="store-onboarding-title">Set up your storefront</h1>
    <p class="muted">Add your shop details and choose how customers can receive orders. Saving this form does not open the shop.</p>
  </header>
  <p id="store-onboarding-message" class="message" role="status">Loading your storefront…</p>
  <form id="store-onboarding-form" class="stack" method="post" enctype="multipart/form-data" hidden>
    <label>Store name <input name="name" autocomplete="organization" maxlength="120" required></label>
    <label>Description <textarea name="description" maxlength="1000" required></textarea></label>
    <label>Contact phone <input name="contact_phone" type="tel" autocomplete="tel" maxlength="30" required></label>
    <fieldset class="stack">
      <legend>Fulfillment options</legend>
      <label class="choice"><input name="offers_pickup" type="checkbox"> Customer pickup</label>
      <label class="choice"><input name="offers_delivery" type="checkbox"> Shop-managed delivery</label>
      <label id="store-onboarding-address" hidden>
        Pickup address <textarea name="pickup_address" autocomplete="street-address" maxlength="500"></textarea>
      </label>
      <label id="store-onboarding-fee" hidden>
        Delivery fee (PHP) <input name="delivery_fee" inputmode="decimal" maxlength="8" placeholder="0.00">
      </label>
    </fieldset>
    <label>Profile image
      <input name="profile_image" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="store-image-help">
    </label>
    <label>Cover image
      <input name="cover_image" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="store-image-help">
    </label>
    <p id="store-image-help" class="muted">Use JPEG, PNG, or WebP images at most 5 MB each. These images are part of your public storefront.</p>
    <fieldset class="stack">
      <legend>Payment</legend>
      <p class="muted">Cash is always available. To also take wallet payments, upload your reusable receive-money QR with no amount set.</p>
      <label>Wallet QR (optional) <input name="wallet_qr" type="file" accept="image/jpeg,image/png"></label>
      <label class="choice"><input type="checkbox" name="wallet_owner_confirmed" value="1"> This QR belongs to my store’s receiving account.</label>
    </fieldset>
    <button type="submit" class="button">Save storefront</button>
  </form>
  <div class="auth-links"><a href="/store/application">Back to application</a></div>
</section>
<script<?= $nonceAttr ?>>
(() => {
  const form = document.querySelector('#store-onboarding-form');
  const message = document.querySelector('#store-onboarding-message');
  const button = form.querySelector('button');
  const fields = form.elements;
  const pickupAddress = document.querySelector('#store-onboarding-address');
  const deliveryFee = document.querySelector('#store-onboarding-fee');
  const show = (text) => { message.textContent = text; message.hidden = !text; };
  function updateFulfillment() {
    const pickup = fields.offers_pickup.checked;
    const delivery = fields.offers_delivery.checked;
    pickupAddress.hidden = !pickup;
    fields.pickup_address.disabled = !pickup;
    fields.pickup_address.required = pickup;
    deliveryFee.hidden = !delivery;
    fields.delivery_fee.disabled = !delivery;
    fields.delivery_fee.required = delivery;
  }
  fields.wallet_qr.addEventListener('change', () => { fields.wallet_owner_confirmed.required = fields.wallet_qr.files.length > 0; });
  fields.offers_pickup.addEventListener('change', updateFulfillment);
  fields.offers_delivery.addEventListener('change', updateFulfillment);
  sessionReady.then(async () => {
    if (!sessionLoaded) { show('Could not load your account. Reload the page and try again.'); return; }
    if (!sessionUser) { location.replace('/auth/login'); return; }
    if (sessionUser.email_verified === false) { location.replace('/auth/verify-email'); return; }
    try {
      const response = await fetch('/api/v1/store/application', {
        credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store',
      });
      if (response.status === 401) { location.replace('/auth/login'); return; }
      if (response.status === 403 || response.status === 404) {
        show('An approved store application is required before storefront setup.');
        return;
      }
      if (!response.ok) throw new Error();
      const { shop } = await response.json();
      if (shop?.status !== 'approved') {
        show('An approved store application is required before storefront setup.');
        return;
      }
      if (shop.onboarded_at) { location.replace('/store/application'); return; }
      for (const key of ['name', 'description', 'contact_phone', 'pickup_address']) fields[key].value = shop[key] ?? '';
      fields.offers_pickup.checked = shop.offers_pickup === true;
      fields.offers_delivery.checked = shop.offers_delivery === true;
      fields.delivery_fee.value = (Number(shop.delivery_fee_cents || 0) / 100).toFixed(2);
      fields.profile_image.required = true;
      fields.cover_image.required = true;
      updateFulfillment();
      form.hidden = false;
      show('');
    } catch {
      show('Could not load your storefront. Reload the page and try again.');
    }
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (form.hidden || button.disabled) return;
    const pickup = fields.offers_pickup.checked;
    const delivery = fields.offers_delivery.checked;
    if (!pickup && !delivery) {
      show('Choose pickup, delivery, or both.');
      fields.offers_pickup.focus();
      return;
    }
    let cents = 0;
    if (delivery) {
      const fee = fields.delivery_fee.value.trim();
      if (!/^\d{1,5}(?:\.\d{1,2})?$/.test(fee)) {
        show('Enter a valid delivery fee with up to two decimal places.');
        fields.delivery_fee.focus();
        return;
      }
      const [whole, fraction = ''] = fee.split('.');
      cents = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
      if (cents > 1000000) {
        show('Enter a delivery fee no greater than ₱10,000.');
        fields.delivery_fee.focus();
        return;
      }
    }
    for (const key of ['profile_image', 'cover_image']) {
      if (fields[key].files[0]?.size > 5 * 1024 * 1024) {
        show('Choose images that are 5 MB or smaller.');
        fields[key].focus();
        return;
      }
    }
    button.disabled = true;
    show('');
    try {
      const payload = new FormData(form);
      for (const key of ['name', 'description', 'contact_phone', 'pickup_address']) {
        payload.set(key, String(payload.get(key) ?? '').trim());
      }
      for (const key of ['profile_image', 'cover_image']) {
        if (!fields[key].files.length) payload.delete(key);
      }
      if (!fields.wallet_qr.files.length) payload.delete('wallet_qr');
      payload.delete('delivery_fee');
      payload.set('offers_pickup', pickup ? '1' : '0');
      payload.set('offers_delivery', delivery ? '1' : '0');
      payload.set('delivery_fee_cents', String(cents));
      const csrf = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
      if (!csrf.ok) throw new Error();
      const { token } = await csrf.json();
      const response = await fetch('/api/v1/store/onboarding', {
        method: 'POST', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
        body: payload,
      });
      if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        const fieldMessage = response.status === 422 ? Object.values(data.errors ?? {}).flat()[0] : null;
        const fallback = response.status === 419 ? 'Your session expired. Reload and try again.'
          : response.status === 413 ? 'The upload is too large. Choose smaller images.'
          : response.status === 403 ? 'Storefront setup is only available for approved stores.'
          : 'Could not save your storefront. Please try again.';
        show(fieldMessage || fallback);
        return;
      }
      location.replace('/seller/orders');
    } catch {
      show('Could not save your storefront. Check your connection and try again.');
    } finally {
      button.disabled = false;
    }
  });
})();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
