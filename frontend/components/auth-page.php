<?php
[$title, $description, $action] = match ($authMode) {
    'login' => ['Sign in', 'Place orders, check updates, or manage your store.', 'Sign in'],
    'register' => ['Create your account', 'Shop local with one Tabo account. We’ll email you a code to confirm your address.', 'Create account'],
    'verify-email' => ['Check your email', 'Enter the six-digit code we sent to your email address to finish setting up your account.', 'Verify email'],
    'forgot-password' => ['Reset your password', 'Enter the email you use for Tabo. We’ll send you a link if there’s an account.', 'Send reset link'],
    'reset-password' => ['Choose a new password', 'After saving it, sign in again with your new password.', 'Save new password'],
};
$current = '';
$needsCode = $authMode === 'verify-email';
$mailReady = $taboAuthMailReady ?? false;
$requiresMail = in_array($authMode, ['register', 'forgot-password'], true);
$needsPassword = in_array($authMode, ['login', 'register', 'reset-password'], true);
$isNewPassword = $authMode !== 'login';
require __DIR__ . '/layout.php';
?>
<div class="auth-layout">
  <aside class="auth-brand-pane" aria-label="About Tabo">
    <p class="hero-kicker"><span aria-hidden="true"></span> THE LOCAL MARKETPLACE</p>
    <div class="auth-brand-content"><span class="auth-monogram" aria-hidden="true">t.</span><p>Shop local.<br><em>Eat well.</em></p></div>
    <p>One account for orders, updates, and your neighborhood favorites.</p>
  </aside>
  <section class="panel auth-panel auth-card stack" aria-labelledby="auth-title">
    <header>
      <p class="eyebrow"><?= $needsCode ? 'Email verification' : 'Your Tabo account' ?></p>
      <h1 id="auth-title"><?= $title ?></h1>
      <p class="muted"><?= $description ?></p>
    </header>
    <p class="message auth-feedback" id="auth-message" role="status" tabindex="-1" hidden></p>
    <?php if (!$mailReady && $requiresMail): ?>
      <div class="auth-availability"><strong>Email is off in this preview.</strong><p>Use a demo account to sign in. New account emails and password reset links aren’t sent here.</p></div>
    <?php endif; ?>
    <form id="auth-form" method="post" class="stack" data-mode="<?= $authMode ?>"<?= !$mailReady && $requiresMail ? ' hidden' : '' ?>>
      <?php if ($authMode === 'reset-password'): ?><input type="hidden" name="token"><?php endif; ?>
      <?php if ($authMode === 'register'): ?>
        <label>Full name <input name="name" autocomplete="name" maxlength="120" required></label>
      <?php endif; ?>
      <label>Email address <input type="email" name="email" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="254" required<?= $authMode === 'reset-password' ? ' readonly' : '' ?>></label>
      <?php if ($needsCode): ?>
        <label>Verification code <input class="auth-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" placeholder="000000" aria-describedby="code-help" required></label>
        <p class="muted auth-hint" id="code-help">You can paste the code. It expires after 10 minutes.</p>
      <?php endif; ?>
      <?php if ($needsPassword): ?>
        <div class="stack password-field">
          <div class="row"><label for="auth-password"><?= $authMode === 'reset-password' ? 'New password' : 'Password' ?></label><?php if (!$isNewPassword): ?><a href="/auth/forgot-password">Forgot password?</a><?php endif; ?></div>
          <div class="password-input"><input id="auth-password" type="password" name="password" autocomplete="<?= $isNewPassword ? 'new-password' : 'current-password' ?>"<?= $isNewPassword ? ' minlength="15" aria-describedby="password-help"' : '' ?> maxlength="128" required>
          <button class="auth-reveal" type="button" aria-controls="auth-password" aria-label="Show password">Show</button></div>
          <?php if ($isNewPassword): ?><p class="muted auth-hint" id="password-help">Use at least 15 characters. A few unrelated words are easier to remember.</p><?php endif; ?>
        </div>
      <?php endif; ?>
      <button type="submit" class="button auth-primary"><?= $action ?></button>
      <?php if ($needsCode): ?>
        <button id="resend-code" type="button" class="button secondary"<?= !$mailReady ? ' disabled' : '' ?>>Send a new code</button>
        <?php if (!$mailReady): ?><p class="muted auth-hint">This preview does not send email.</p><?php endif; ?>
      <?php endif; ?>
    </form>
    <div class="auth-links auth-footer-links">
      <?php if ($authMode === 'login'): ?>
        <a href="/auth/register">Create an account</a>
        <a href="/auth/verify-email">Verify email</a>
      <?php else: ?>
        <a href="/auth/login">Back to sign in</a>
        <?php if ($authMode === 'reset-password'): ?><a href="/auth/forgot-password">Request a new link</a><?php endif; ?>
      <?php endif; ?>
    </div>
  </section>
</div>
<script<?= $nonceAttr ?>>
const authForm = document.querySelector('#auth-form');
const authMode = authForm.dataset.mode;
const authMessage = document.querySelector('#auth-message');
const authEmail = authForm.elements.email;
const resendButton = document.querySelector('#resend-code');
const authSubmit = authForm.querySelector('[type=submit]');
const submitLabel = authSubmit.textContent;
const reveal = authForm.querySelector('.auth-reveal');
const pendingLabel = {
  login: 'Signing in…', register: 'Creating account…', 'verify-email': 'Checking code…',
  'forgot-password': 'Requesting link…', 'reset-password': 'Saving password…',
};
let authBusy = false;
let resendUntil = 0;
function showAuthMessage(text, error = false) {
  authMessage.hidden = !text;
  authMessage.textContent = text;
  authMessage.classList.toggle('is-error', error);
  if (error && text) authMessage.focus();
}
reveal?.addEventListener('click', () => {
  const input = authForm.elements.password;
  const showing = input.type === 'password';
  input.type = showing ? 'text' : 'password';
  reveal.textContent = showing ? 'Hide' : 'Show';
  reveal.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
});
authForm.elements.code?.addEventListener('input', (event) => {
  event.target.value = event.target.value.replace(/[^0-9]/g, '').slice(0, 6);
});
const authStorage = {
  get(key) { try { return sessionStorage.getItem('tabo.' + key) || ''; } catch { return ''; } },
  set(key, value) { try { sessionStorage.setItem('tabo.' + key, value); } catch {} },
  remove(key) { try { sessionStorage.removeItem('tabo.' + key); } catch {} },
};
if (['verify-email', 'login'].includes(authMode) && !authEmail.value) authEmail.value = authStorage.get('verification-email');
if (authMode === 'verify-email') {
  const context = authStorage.get('verification-note');
  if (context) { showAuthMessage(context); authStorage.remove('verification-note'); }
}
if (authMode === 'login') {
  const flash = authStorage.get('auth-note');
  if (flash) { showAuthMessage(flash); authStorage.remove('auth-note'); }
}
if (authMode === 'reset-password') {
  const params = new URLSearchParams(location.hash ? location.hash.slice(1) : location.search);
  authEmail.value = params.get('email') || '';
  authForm.elements.token.value = params.get('token') || '';
  if (location.search || location.hash) history.replaceState(null, '', location.pathname);
  if (!authForm.elements.token.value || !authEmail.value) {
    authForm.hidden = true;
    showAuthMessage('Open the reset link from your email, or request a new one.');
  }
}
function redirectToVerify(message) {
  authStorage.set('verification-email', authEmail.value.trim());
  authStorage.set('verification-note', message);
  location.assign('/auth/verify-email');
}
function refreshResend() {
  if (!resendButton || resendButton.dataset.unavailable === 'true') return;
  const seconds = Math.max(0, Math.ceil((resendUntil - Date.now()) / 1000));
  resendButton.disabled = authBusy || seconds > 0;
  resendButton.textContent = seconds ? `Send a new code in ${seconds}s` : 'Send a new code';
}
if (resendButton) {
  if (resendButton.disabled) resendButton.dataset.unavailable = 'true';
  else {
    resendUntil = Number(authStorage.get('resend-until')) || 0;
    refreshResend();
    if (resendUntil > Date.now()) window.setTimeout(tickResend, 1000);
  }
}
function tickResend() {
  refreshResend();
  if (resendUntil > Date.now()) window.setTimeout(tickResend, 1000);
}
async function sendAuth(action, fields) {
  const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
  if (!tokenResponse.ok) throw new Error('Could not start this request. Reload and try again.');
  const { token } = await tokenResponse.json();
  const response = await fetch('/api/v1/auth/' + action, {
    method: 'POST', credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
    body: JSON.stringify(fields),
  });
  const data = await response.json().catch(() => ({}));
  if (action === 'login' && response.status === 403 && data.code === 'email_not_verified') return data;
  if (!response.ok) {
    const fieldMessage = response.status === 422 ? Object.values(data.errors ?? {}).flat()[0] : null;
    const fallback = response.status === 429 ? 'Too many attempts. Wait a moment and try again.'
      : response.status === 503 ? 'Email delivery is not available right now.'
      : response.status === 419 ? 'Your session expired. Reload and try again.'
      : 'Could not complete your request. Check your details and try again.';
    throw new Error(fieldMessage || fallback);
  }
  return data;
}
async function submitAuth(action, fields) {
  if (authBusy) return;
  authBusy = true;
  authForm.setAttribute('aria-busy', 'true');
  authSubmit.disabled = true;
  if (action !== 'resend-verification') authSubmit.textContent = pendingLabel[action] || submitLabel;
  refreshResend();
  showAuthMessage('');
  try {
    const data = await sendAuth(action, fields);
    if (action === 'register') {
      redirectToVerify('If this address is eligible, your verification code is on its way.');
    } else if (action === 'verify-email') {
      authStorage.set('verification-email', fields.email);
      authStorage.set('auth-note', 'Email verified. You can now sign in.');
      location.assign('/auth/login');
    } else if (action === 'login') {
      if (data.code === 'email_not_verified') {
        redirectToVerify('Your email still needs verification. Use the code from your inbox or request a new one.');
        return;
      }
      authStorage.remove('verification-email');
      const user = data.user;
      if (user?.role === 'admin') location.assign('/admin');
      else if (user?.role === 'store') location.assign(
        user.store_status === 'approved' && user.onboarding_complete ? '/seller/orders' : '/store/application',
      );
      else location.assign(user?.onboarding_complete === false ? '/onboarding' : '/');
    } else if (action === 'forgot-password') {
      showAuthMessage(data.message);
    } else if (action === 'resend-verification') {
      showAuthMessage(data.message);
      resendUntil = Date.now() + 60000;
      authStorage.set('resend-until', String(resendUntil));
      tickResend();
    } else if (action === 'reset-password') {
      authStorage.remove('verification-email');
      authStorage.set('auth-note', 'Password updated. Sign in with your new password.');
      location.assign('/auth/login');
    }
  } catch (error) {
    showAuthMessage(error.message || 'Could not complete your request. Try again.', true);
  } finally {
    authBusy = false;
    authForm.removeAttribute('aria-busy');
    authSubmit.disabled = false;
    authSubmit.textContent = submitLabel;
    refreshResend();
  }
}
authForm.addEventListener('submit', (event) => {
  event.preventDefault();
  if (authForm.hidden || authBusy) return;
  const fields = Object.fromEntries(new FormData(authForm));
  fields.email = fields.email.trim();
  submitAuth(authMode, fields);
});
resendButton?.addEventListener('click', () => {
  if (authEmail.reportValidity()) submitAuth('resend-verification', { email: authEmail.value.trim() });
});
</script>
<?php require __DIR__ . '/footer.php'; ?>
