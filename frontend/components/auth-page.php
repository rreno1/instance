<?php
$settings = match ($authMode) {
    'login' => ['Sign in', 'Sign in to place orders or manage your shop.', 'Sign in'],
    'register' => ['Create an account', 'Use your email address to create a Tabo account.', 'Create account'],
    'verify-email' => ['Verify your email', 'Enter the six-digit code sent to your email address.', 'Verify email'],
    'forgot-password' => ['Forgot your password?', 'Request a secure link to reset your password.', 'Send reset link'],
    'reset-password' => ['Reset your password', 'Choose a new password using the link from your email.', 'Reset password'],
};
[$title, $description, $action] = $settings;
$current = '';
$needsCode = $authMode === 'verify-email';
$mailReady = $taboAuthMailReady ?? false;
$requiresMail = in_array($authMode, ['register', 'forgot-password'], true);
$needsPassword = in_array($authMode, ['login', 'register', 'reset-password'], true);
$needsConfirm = in_array($authMode, ['register', 'reset-password'], true);
require __DIR__ . '/layout.php';
?>
<section class="panel auth-panel stack" aria-labelledby="auth-title">
  <header>
    <p class="eyebrow">Your Tabo account</p>
    <h1 id="auth-title"><?= $title ?></h1>
    <p class="muted"><?= $description ?></p>
  </header>
  <p class="message" id="auth-message" role="status" aria-live="polite" hidden></p>
  <?php if (!$mailReady && $requiresMail): ?>
    <p class="message">Email delivery is not available right now. Please try again later.</p>
  <?php endif; ?>
  <form id="auth-form" method="post" class="stack" data-mode="<?= $authMode ?>"<?= !$mailReady && $requiresMail ? ' hidden' : '' ?>>
    <?php if ($authMode === 'reset-password'): ?><input type="hidden" name="token"><?php endif; ?>
    <?php if ($authMode === 'register'): ?>
      <label>Full name <input name="name" autocomplete="name" maxlength="100" required></label>
    <?php endif; ?>
    <label>Email address <input type="email" name="email" autocomplete="email" maxlength="254" required></label>
    <?php if ($needsCode): ?>
      <label>Verification code <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
    <?php endif; ?>
    <?php if ($needsPassword): ?>
      <label><?= $authMode === 'reset-password' ? 'New password' : 'Password' ?>
        <input type="password" name="password" autocomplete="<?= $authMode === 'login' ? 'current-password' : 'new-password' ?>"<?= $needsConfirm ? ' minlength="8"' : '' ?> maxlength="128" required>
      </label>
    <?php endif; ?>
    <?php if ($needsConfirm): ?>
      <label>Confirm password <input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="128" required></label>
    <?php endif; ?>
    <button type="submit" class="button"><?= $action ?></button>
    <?php if ($authMode === 'verify-email'): ?>
      <button id="resend-code" type="button" class="button secondary"<?= !$mailReady ? ' disabled' : '' ?>>Send a new code</button>
      <?php if (!$mailReady): ?><p class="muted">Sending a new code is not available right now.</p><?php endif; ?>
    <?php endif; ?>
  </form>
  <div class="auth-links">
    <?php if ($authMode === 'login'): ?>
      <a href="/auth/register">Create an account</a>
      <a href="/auth/forgot-password">Forgot password?</a>
      <a href="/auth/verify-email">Verify email</a>
    <?php else: ?>
      <a href="/auth/login">Back to sign in</a>
    <?php endif; ?>
  </div>
</section>
<script<?= $nonceAttr ?>>
const authForm = document.querySelector('#auth-form');
const authMode = authForm.dataset.mode;
const authMessage = document.querySelector('#auth-message');
const authEmail = authForm.elements.email;
const resendButton = document.querySelector('#resend-code');
let authBusy = false;
function showAuthMessage(text) {
  authMessage.hidden = !text;
  authMessage.textContent = text;
}
if (authMode === 'verify-email' || authMode === 'login') {
  try {
    authEmail.value = sessionStorage.getItem('tabo.verification-email') || '';
  } catch {}
}
function rememberVerificationEmail() {
  try { sessionStorage.setItem('tabo.verification-email', authEmail.value.trim()); } catch {}
}
if (authMode === 'reset-password') {
  const params = new URLSearchParams(location.search);
  authEmail.value = params.get('email') || '';
  authForm.elements.token.value = params.get('token') || '';
  if (location.search) history.replaceState(null, '', location.pathname);
  if (!authForm.elements.token.value || !authEmail.value) {
    authForm.querySelector('button').disabled = true;
    showAuthMessage('Open the reset link from your email, or request a new one.');
  }
}
if (authMode === 'login' && new URLSearchParams(location.search).get('verified') === '1') {
  showAuthMessage('Email verified. You can now sign in.');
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
  if (!response.ok && response.status !== 403) {
    const fieldMessage = response.status === 422 ? Object.values(data.errors ?? {}).flat()[0] : null;
    const fallback = response.status === 429 ? 'Too many attempts. Try again shortly.'
      : response.status === 503 ? 'Email delivery is not available right now.'
      : response.status === 419 ? 'Your session expired. Reload the page and try again.'
      : 'Could not complete your request. Check the details and try again.';
    throw new Error(fieldMessage || (response.status < 500 ? data.message : null) || fallback);
  }
  return { response, data };
}
async function submitAuth(action, fields) {
  if (authBusy) return;
  authBusy = true;
  showAuthMessage('');
  const availableButtons = [...authForm.querySelectorAll('button:not(:disabled)')];
  availableButtons.forEach((button) => { button.disabled = true; });
  try {
    const { response, data } = await sendAuth(action, fields);
    if (action === 'login' && response.status === 403 && (data.code === 'email_not_verified' || data.code === 'email_unverified' || data.code === 'EMAIL_UNVERIFIED' || data.requires_verification)) {
      rememberVerificationEmail();
      location.assign('/auth/verify-email');
      return;
    }
    if (!response.ok) throw new Error(data.message || 'Could not complete your request.');
    if (action === 'register') {
      rememberVerificationEmail();
      location.assign('/auth/verify-email');
    } else if (action === 'verify-email') {
      location.assign('/auth/login?verified=1');
    } else if (action === 'login') {
      try { sessionStorage.removeItem('tabo.verification-email'); } catch {}
      const user = data.user;
      if (user?.role === 'admin') location.assign('/admin');
      else if (user?.role === 'store') location.assign(
        user.store_status === 'approved' && user.onboarding_complete ? '/seller/orders' : '/store/application',
      );
      else location.assign(user?.onboarding_complete === false ? '/onboarding' : '/');
    } else if (action === 'forgot-password') {
      showAuthMessage(data.message || 'If an account exists for this email, a reset link will be sent.');
    } else if (action === 'resend-verification') {
      showAuthMessage(data.message || 'If the account needs verification, a new code will be sent.');
    } else {
      location.assign(action === 'reset-password' ? '/auth/login' : '/');
    }
  } catch (error) {
    showAuthMessage(error.message || 'Could not complete your request. Try again.');
  } finally {
    authBusy = false;
    availableButtons.forEach((button) => { button.disabled = false; });
  }
}
authForm.addEventListener('submit', (event) => {
  event.preventDefault();
  if (authForm.hidden || authForm.querySelector('button').disabled) return;
  const fields = Object.fromEntries(new FormData(authForm));
  fields.email = fields.email.trim();
  if (fields.password_confirmation !== undefined && fields.password !== fields.password_confirmation) {
    showAuthMessage('The two passwords do not match.');
    authForm.elements.password_confirmation.focus();
    return;
  }
  submitAuth(authMode, fields);
});
resendButton?.addEventListener('click', () => {
  if (authEmail.reportValidity()) submitAuth('resend-verification', { email: authEmail.value.trim() });
});
</script>
<?php require __DIR__ . '/footer.php'; ?>
