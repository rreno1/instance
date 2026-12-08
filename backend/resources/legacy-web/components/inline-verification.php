<div id="inline-verification" class="stack" hidden>
  <header>
    <h1 id="inline-verification-title" tabindex="-1">Check your email</h1>
    <p class="muted" id="inline-verification-intro"></p>
  </header>
  <p class="message auth-feedback" id="inline-verification-feedback" role="status" tabindex="-1" hidden></p>
  <form class="stack" method="post" id="inline-verification-form">
    <label>Verification code
      <input class="auth-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" aria-describedby="inline-code-help" required>
    </label>
    <p class="muted auth-hint" id="inline-code-help">Enter the six-digit code for <strong id="inline-verification-email"></strong>. You can paste it. The code expires after 10 minutes.</p>
    <button type="submit" class="button auth-primary">Confirm email</button>
    <?php if ($taboAuthMailReady ?? false): ?>
      <button type="button" class="button secondary" id="inline-resend-code">Send a new code</button>
    <?php endif; ?>
  </form>
  <div class="auth-links auth-footer-links"><a href="/auth/login">Back to sign in</a></div>
</div>
<script<?= $nonceAttr ?>>
function startInlineVerification(email, intro) {
  const section = document.querySelector('#inline-verification');
  const form = document.querySelector('#inline-verification-form');
  const title = document.querySelector('#inline-verification-title');
  const feedback = document.querySelector('#inline-verification-feedback');
  const resend = document.querySelector('#inline-resend-code');
  const submit = form.querySelector('[type=submit]');
  let busy = false;
  let resendUntil = 0;

  document.querySelector('#inline-verification-intro').textContent = intro;
  document.querySelector('#inline-verification-email').textContent = email;
  section.closest('.auth-panel').setAttribute('aria-labelledby', title.id);
  section.hidden = false;
  title.focus();

  function show(text, isError = false) {
    feedback.textContent = text;
    feedback.classList.toggle('is-error', isError);
    feedback.hidden = !text;
    if (isError) feedback.focus();
  }

  function refreshResend() {
    if (!resend) return;
    const seconds = Math.max(0, Math.ceil((resendUntil - Date.now()) / 1000));
    resend.disabled = busy || seconds > 0;
    resend.textContent = seconds ? `Send a new code in ${seconds}s` : 'Send a new code';
  }

  function tickResend() {
    refreshResend();
    if (resendUntil > Date.now()) setTimeout(tickResend, 1000);
  }

  async function send(action, fields) {
    if (busy) return;
    busy = true;
    form.setAttribute('aria-busy', 'true');
    submit.disabled = true;
    refreshResend();
    show('');
    try {
      const data = await sendAuth(action, {email, ...fields});
      if (action === 'verify-email') {
        try {
          sessionStorage.setItem('tabo.verified-email', email);
          sessionStorage.setItem('tabo.auth-note', 'Email verified. You can now sign in.');
        } catch {}
        location.replace('/auth/login');
      } else {
        show(data.message);
        resendUntil = Date.now() + 60000;
        tickResend();
      }
    } catch (error) {
      show(error.message || 'Could not complete your request. Try again.', true);
    } finally {
      busy = false;
      form.removeAttribute('aria-busy');
      submit.disabled = false;
      refreshResend();
    }
  }

  form.elements.code.addEventListener('input', (event) => {
    event.target.value = event.target.value.replace(/[^0-9]/g, '').slice(0, 6);
  });
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    send('verify-email', {code: form.elements.code.value});
  });
  resend?.addEventListener('click', () => send('resend-verification', {}));
}
</script>
