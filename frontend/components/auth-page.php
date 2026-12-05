<?php
[$title, $description, $action] = match ($authMode) {
    'login' => ['Sign in', 'Place orders, check updates, or manage your store.', 'Sign in'],
    'register' => ['Create your account', 'Shop local with one Tabo account. We’ll email you a code to confirm your address.', 'Create account'],
    'forgot-password' => ['Reset your password', 'Enter the email you use for Tabo. We’ll send you a link if there’s an account.', 'Send reset link'],
    'reset-password' => ['Choose a new password', 'After saving it, sign in again with your new password.', 'Save new password'],
};
$current = '';
$mailReady = $taboAuthMailReady ?? false;
$supportsVerification = in_array($authMode, ['register', 'login'], true);
$requiresMail = in_array($authMode, ['register', 'forgot-password'], true);
$needsPassword = in_array($authMode, ['login', 'register', 'reset-password'], true);
$isNewPassword = $authMode !== 'login';
require __DIR__ . '/layout.php';
?>
<div class="auth-layout">
  <section class="panel auth-panel auth-card stack" aria-labelledby="auth-title">
    <header>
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
      <?php if ($needsPassword): ?>
        <div class="stack password-field">
          <div class="row"><label for="auth-password"><?= $authMode === 'reset-password' ? 'New password' : 'Password' ?></label><?php if (!$isNewPassword): ?><a href="/auth/forgot-password">Forgot password?</a><?php endif; ?></div>
          <div class="password-input"><input id="auth-password" type="password" name="password" autocomplete="<?= $isNewPassword ? 'new-password' : 'current-password' ?>"<?= $isNewPassword ? ' minlength="15" aria-describedby="password-help"' : '' ?> maxlength="128" required>
          <button class="auth-reveal" type="button" aria-controls="auth-password" aria-label="Show password">Show</button></div>
          <?php if ($isNewPassword): ?><p class="muted auth-hint" id="password-help">Use at least 15 characters. A few unrelated words are easier to remember.</p><?php endif; ?>
        </div>
      <?php endif; ?>
      <button type="submit" class="button auth-primary"><?= $action ?></button>
    </form>
    <?php if ($supportsVerification) require __DIR__ . '/inline-verification.php'; ?>
    <div class="auth-links auth-footer-links" id="auth-links">
      <?php if ($authMode === 'login'): ?>
        <a href="/auth/register">Create an account</a>
      <?php else: ?>
        <a href="/auth/login">Back to sign in</a>
        <?php if ($authMode === 'reset-password'): ?><a href="/auth/forgot-password">Request a new link</a><?php endif; ?>
      <?php endif; ?>
    </div>
  </section>
</div>
<?php require __DIR__ . '/auth-api.php'; ?>
<script<?= $nonceAttr ?>>
const authForm = document.querySelector('#auth-form');
const authMode = authForm.dataset.mode;
const authMessage = document.querySelector('#auth-message');
const authEmail = authForm.elements.email;
const authSubmit = authForm.querySelector('[type=submit]');
const submitLabel = authSubmit.textContent;
const reveal = authForm.querySelector('.auth-reveal');
const pendingLabel = {
  login: 'Signing in…', register: 'Creating account…',
  'forgot-password': 'Requesting link…', 'reset-password': 'Saving password…',
};
let authBusy = false;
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
const authStorage = {
  get(key) { try { return sessionStorage.getItem('tabo.' + key) || ''; } catch { return ''; } },
  set(key, value) { try { sessionStorage.setItem('tabo.' + key, value); } catch {} },
  remove(key) { try { sessionStorage.removeItem('tabo.' + key); } catch {} },
};
if (authMode === 'login') {
  const verifiedEmail = authStorage.get('verified-email');
  if (verifiedEmail && !authEmail.value) authEmail.value = verifiedEmail;
  authStorage.remove('verified-email');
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
function verifyInline(email, message) {
  authForm.reset();
  authForm.hidden = true;
  document.querySelector('#auth-links').hidden = true;
  document.querySelector('.auth-card > header').hidden = true;
  startInlineVerification(email, message);
}
async function submitAuth(action, fields) {
  if (authBusy) return;
  authBusy = true;
  authForm.setAttribute('aria-busy', 'true');
  authSubmit.disabled = true;
  authSubmit.textContent = pendingLabel[action] || submitLabel;
  showAuthMessage('');
  try {
    const data = await sendAuth(action, fields);
    if (action === 'register') {
      verifyInline(fields.email, 'If this address is eligible, your verification code is on its way.');
    } else if (action === 'login') {
      if (data.code === 'email_not_verified') {
        verifyInline(fields.email, 'Your email still needs verification. Use the code from your inbox or request a new one.');
        return;
      }
      const user = data.user;
      if (user?.role === 'admin') location.assign('/admin');
      else if (user?.role === 'store') location.assign(
        user.store_status === 'approved' && user.onboarding_complete ? '/seller/orders' : '/store/application',
      );
      else {
        const returnToCart = new URLSearchParams(location.search).get('next') === 'cart';
        location.assign(user?.onboarding_complete === false
          ? '/onboarding' + (returnToCart ? '?next=cart' : '')
          : (returnToCart ? '/cart' : '/'));
      }
    } else if (action === 'forgot-password') {
      showAuthMessage(data.message);
    } else if (action === 'reset-password') {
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
  }
}
authForm.addEventListener('submit', (event) => {
  event.preventDefault();
  if (authForm.hidden || authBusy) return;
  const fields = Object.fromEntries(new FormData(authForm));
  fields.email = fields.email.trim();
  submitAuth(authMode, fields);
});
</script>
<?php require __DIR__ . '/footer.php'; ?>
