<?php
$title = $title ?? 'Marketplace';
$current = $current ?? '/';
$nonceAttr = isset($taboNonce) ? ' nonce="' . htmlspecialchars($taboNonce, ENT_QUOTES, 'UTF-8') . '"' : '';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="referrer" content="no-referrer">
  <meta name="theme-color" content="#16513b">
  <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> · tabo</title>
  <?php if (is_file(__DIR__ . "/../assets/tailwind-build.css")): ?><link rel="stylesheet" href="/assets/tailwind-build.css"><?php endif; ?>
  <link rel="stylesheet" href="/assets/tabo.css">
</head>
<body>
<a href="#main" class="skip">Skip to content</a>
<header class="topbar">
  <div class="shell header-inner">
    <a class="brand" href="/" aria-label="Tabo home">tabo<span>.</span></a>
    <nav aria-label="Main navigation">
      <?php
      $menu = match ($taboSession['role'] ?? null) {
        'admin' => ['/' => 'Browse', '/admin' => 'Admin'],
        'store' => !empty($taboSession['onboarding_complete']) && ($taboSession['store_status'] ?? null) === 'approved'
          ? ['/' => 'Browse', '/seller/orders' => 'Store', '/seller/reviews' => 'Reviews', '/messages' => 'Messages']
          : ['/' => 'Browse', '/store/application' => 'My store'],
        'customer' => ['/' => 'Browse', '/cart' => 'Cart', '/orders' => 'My orders', '/messages' => 'Messages'],
        default => ['/' => 'Browse', '/cart' => 'Cart'],
      };
      if (in_array($current, ['/', '/cart'], true) && !isset($menu['/cart'])) {
        $menu = array_slice($menu, 0, 1, true) + ['/cart' => 'Cart'] + $menu;
      }
      foreach ($menu as $path => $label): ?>
        <a href="<?= $path ?>"<?= $current === $path ? ' aria-current="page"' : '' ?>><?= $label ?><?php if ($path === '/cart'): ?><span id="nav-cart-count"></span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <a class="button secondary" href="/auth/login" id="sign-in">Sign in</a>
    <button class="button secondary" id="sign-out" type="button" hidden>Sign out</button>
  </div>
</header>
<main id="main" class="shell py-6">
<p id="session-message" class="message" role="status" hidden></p>
<script<?= $nonceAttr ?>>
const safe = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => (
  {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[character]
));
const pesoFormatter = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP'});
const money = (cents) => pesoFormatter.format(Number(cents) / 100);
const statusText = (status) => String(status ?? '').replaceAll('_', ' ');
let signedIn = false;
let sessionLoaded = false;
let sessionUser = null;
const taboBootstrapSession = <?= array_key_exists("taboSession", get_defined_vars())
  ? json_encode(['user' => $taboSession], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR)
  : 'undefined' ?>;
const sessionReady = (async () => {
  try {
    let user;
    if (taboBootstrapSession !== undefined) {
      ({ user } = taboBootstrapSession);
    } else {
      const response = await fetch('/api/v1/session', { headers: { Accept: 'application/json' } });
      if (!response.ok) return;
      ({ user } = await response.json());
    }
    sessionLoaded = true;
    sessionUser = user;
    signedIn = Boolean(user);
    document.querySelector('#sign-in').hidden = signedIn;
    document.querySelector('#sign-out').hidden = !signedIn;
    if (user?.role === 'customer' && user.email_verified && user.onboarding_complete === false && location.pathname !== '/onboarding') {
      location.replace(location.pathname === '/cart' ? '/onboarding?next=cart' : '/onboarding');
      return;
    }
    if (user?.is_admin && !document.querySelector('.header-inner nav a[href="/admin"]')) {
      const admin = document.createElement('a');
      admin.href = '/admin';
      admin.textContent = 'Admin';
      if (location.pathname === '/admin') admin.setAttribute('aria-current', 'page');
      document.querySelector('.header-inner nav').append(admin);
    }
  } catch {
    // Keep sign-in available when the session check is temporarily offline.
  }
})();
document.querySelector('#sign-out').addEventListener('click', async (event) => {
  const button = event.currentTarget;
  button.disabled = true;
  try {
    const tokenResponse = await fetch('/api/v1/csrf-token', { headers: { Accept: 'application/json' } });
    if (!tokenResponse.ok) throw new Error();
    const { token } = await tokenResponse.json();
    const response = await fetch('/api/v1/auth/logout', {
      method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
    });
    if (!response.ok) throw new Error();
    location.assign('/');
  } catch {
    const message = document.querySelector('#session-message');
    message.textContent = 'Could not sign out. Please try again.';
    message.hidden = false;
    button.disabled = false;
  }
});
</script>
