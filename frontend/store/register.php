<?php $title = 'Register your store'; $current = '/store/register'; require __DIR__ . '/../components/layout.php'; ?>
<section class="panel auth-panel stack" aria-labelledby="store-register-title">
  <header>
    <h1 id="store-register-title">Register your store</h1>
    <p class="muted">Create your store account and submit your business document for review.</p>
  </header>
  <p id="store-register-message" class="message" role="status">Checking your invitation…</p>
  <form id="store-register-form" class="stack" method="post" enctype="multipart/form-data" data-mail-ready="<?= ($taboAuthMailReady ?? false) ? 'true' : 'false' ?>" hidden>
    <label>Full name <input name="name" autocomplete="name" maxlength="120" required></label>
    <label>Store name <input name="store_name" autocomplete="organization" maxlength="120" required></label>
    <label>Invited email address <input name="email" type="email" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" required></label>
    <div class="stack password-field">
      <label for="store-password">Password</label>
      <div class="password-input"><input id="store-password" name="password" type="password" autocomplete="new-password" minlength="15" maxlength="128" required aria-describedby="store-password-help">
      <button class="auth-reveal" type="button" aria-controls="store-password" aria-label="Show password">Show</button></div>
      <p class="muted auth-hint" id="store-password-help">Use at least 15 characters.</p>
    </div>
    <label>Business document
      <input name="business_document" type="file" accept="application/pdf,image/jpeg,image/png" required aria-describedby="store-register-document-help">
    </label>
    <p class="muted" id="store-register-document-help">Upload one PDF, JPEG, or PNG (up to 5 MB). This file is for application review and is not part of your public storefront.</p>
    <button type="submit" class="button">Submit application</button>
  </form>
  <?php require __DIR__ . '/../components/inline-verification.php'; ?>
  <div class="auth-links" id="store-register-links"><a href="/auth/login">Sign in</a></div>
</section>
<?php require __DIR__ . '/../components/auth-api.php'; ?>
<script<?= $nonceAttr ?>>
(() => {
  const form = document.querySelector('#store-register-form');
  const message = document.querySelector('#store-register-message');
  const token = new URLSearchParams(location.hash.slice(1)).get('token')?.trim() || '';
  const button = form.querySelector('[type=submit]');
  const reveal = form.querySelector('.auth-reveal');
  reveal.addEventListener('click', () => {
    const input = form.elements.password;
    const showing = input.type === 'password';
    input.type = showing ? 'text' : 'password';
    reveal.textContent = showing ? 'Hide' : 'Show';
    reveal.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
  });
  const show = (text) => { message.textContent = text; message.hidden = !text; };
  if (location.hash) history.replaceState(null, '', location.pathname);
  if (!token) {
    show('Open the invitation link you received to register your store.');
    return;
  }
  sessionReady.then(() => {
    if (!sessionLoaded) { show('Could not check your session. Reopen the invitation link and try again.'); return; }
    if (signedIn) {
      show('Sign out of your current account, then reopen your invitation link to register.');
      return;
    }
    if (form.dataset.mailReady !== 'true') {
      show('Store signup is paused in this preview because verification emails aren’t sent here.');
      return;
    }
    form.hidden = false;
    show('');
  });
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (form.hidden || button.disabled) return;
    const fields = form.elements;
    if (fields.business_document.files[0]?.size > 5 * 1024 * 1024) {
      show('Choose a business document that is 5 MB or smaller.');
      fields.business_document.focus();
      return;
    }
    button.disabled = true;
    show('');
    const payload = new FormData(form);
    payload.set('token', token);
    for (const key of ['email', 'name', 'store_name']) payload.set(key, String(payload.get(key)).trim());
    try {
      const csrf = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
      if (!csrf.ok) throw new Error();
      const { token: csrfToken } = await csrf.json();
      const response = await fetch('/api/v1/store-registration', {
        method: 'POST', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: payload,
      });
      if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        const fieldMessage = response.status === 422 ? Object.values(data.errors ?? {}).flat()[0] : null;
        const fallback = response.status === 419 ? 'Your session expired. Reopen your invitation link and try again.'
          : response.status === 429 ? 'Too many attempts. Try again shortly.'
          : response.status === 413 ? 'The upload is too large. Choose a smaller document.'
          : response.status === 503 ? 'Email verification is unavailable right now.'
          : 'Could not submit your application. Check that the invitation is valid and try again.';
        show(fieldMessage || fallback);
        return;
      }
      const data = await response.json().catch(() => ({}));
      form.reset();
      form.hidden = true;
      document.querySelector('#store-register-title').parentElement.hidden = true;
      document.querySelector('#store-register-links').hidden = true;
      startInlineVerification(String(payload.get('email')), data.verification_sent === false
        ? 'Application submitted. Request a new code to verify your email.'
        : 'Application submitted. Enter the code sent to your invited email address.');
    } catch {
      show('Could not submit your application. Check your connection and try again.');
    } finally {
      button.disabled = false;
    }
  });
})();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
