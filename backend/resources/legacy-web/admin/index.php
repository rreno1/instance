<?php $title = 'Admin dashboard'; $current = '/admin'; require __DIR__ . '/../components/layout.php'; require __DIR__ . '/navigation.php'; ?>
<header class="mt-5"><h1>Admin dashboard</h1><p class="muted">The essentials for managing Tabo.</p></header>
<section id="admin-overview" class="grid gap-3 md:grid-cols-2" aria-live="polite"><p>Loading dashboard…</p></section>
<script<?= $nonceAttr ?>>
const overview = document.querySelector('#admin-overview');
(async () => {
  try {
    const response = await fetch('/api/v1/admin/dashboard', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error();
    const counts = await response.json();
    const cards = [['Customer accounts', counts.customers], ['Orders', counts.orders],
      ['Pending stores', counts.stores.pending], ['Approved stores', counts.stores.approved],
      ['Rejected stores', counts.stores.rejected], ['Suspended stores', counts.stores.suspended]];
    overview.innerHTML = cards.map(([label, count]) =>
      '<article class="panel"><h2>' + safe(label) + '</h2><p>' + safe(Number(count).toLocaleString('en-PH')) + '</p></article>'
    ).join('');
  } catch {
    overview.textContent = 'Could not load the dashboard.';
  }
})();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
