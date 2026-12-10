<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#16513b">
<meta name="description" content="Discover local food and order directly from local stores with Tabo.">
<title>Tabo — Local food, made simple</title>
<link rel="stylesheet" href="/landing.css">
</head>
<body>
<main>
  <section class="hero" aria-labelledby="headline">
    <p class="brand">tabo.</p>
    <p class="eyebrow">LOCAL FOOD · SIMPLE ORDERING</p>
    <h1 id="headline">Your local favorites.<br>Closer than ever.</h1>
    <p class="intro">Discover local stores, order your favorites and choose pickup or delivery by the store.</p>
    @if ($handoff)
    <p class="release" role="status">This {{ $handoff === 'reset' ? 'password recovery' : 'store invitation' }} link is for the Tabo mobile app. Keep the complete link private. Open it in the app once that account flow is available.</p>
    @else
    <p class="release" role="status">The mobile application is in development. Download links will be available when released.</p>
    @endif
  </section>
  <section class="details" aria-labelledby="how">
    <h2 id="how">Local ordering, made simple.</h2>
    <div class="steps">
      <article><span>01</span><h3>Discover</h3><p>Find food from local stores.</p></article>
      <article><span>02</span><h3>Order</h3><p>Choose your items and pay the store directly.</p></article>
      <article><span>03</span><h3>Receive</h3><p>Pick up your order or choose store delivery when available.</p></article>
    </div>
  </section>
  <footer>Tabo · Supporting local stores.</footer>
</main>
</body>
</html>
