<?php $title = 'Store reviews'; $current = '/seller/reviews'; require __DIR__ . '/../components/layout.php'; ?>
<header class="mb-6"><h1>Reviews</h1><p class="muted">Feedback from customers who completed an order with your store.</p></header>
<section id="store-reviews" class="stack" aria-live="polite"><p>Loading reviews…</p></section>
<script<?= $nonceAttr ?>>
const storeReviews = document.querySelector('#store-reviews');
(async () => {
  try {
    const response = await fetch('/api/v1/seller/reviews', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error();
    const { reviews } = await response.json();
    storeReviews.innerHTML = reviews.length ? reviews.map((review) => `<article class="panel">
      <h2>${safe(review.rating)} out of 5</h2><p>${safe(review.comment || 'No comment.')}</p>
      <p class="muted">Order ${safe(review.order_id)}</p></article>`).join('') : '<p class="panel muted">No reviews yet.</p>';
  } catch {
    storeReviews.textContent = 'Could not load your store reviews.';
  }
})();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
