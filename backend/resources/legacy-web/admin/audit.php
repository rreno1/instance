<?php $title = 'Audit log'; $current = '/admin/audit'; require __DIR__ . '/../components/layout.php'; require __DIR__ . '/navigation.php'; ?>
<header class="mt-5"><h1>Audit log</h1><p class="muted">See when a store application was submitted, approved, rejected, suspended, or onboarded.</p></header>
<section id="audit-log" class="stack" aria-live="polite"><p>Loading activity…</p></section>
<nav class="row" aria-label="Audit log pages"><button id="audit-prev" class="button secondary" disabled>Previous</button><button id="audit-next" class="button secondary" disabled>Next</button></nav>
<script<?= $nonceAttr ?>>
const auditList = document.querySelector('#audit-log'), auditPrev = document.querySelector('#audit-prev'), auditNext = document.querySelector('#audit-next');
let auditPage = 1;
async function loadAudit() {
  auditPrev.disabled = auditNext.disabled = true;
  try {
    const response = await fetch('/api/v1/admin/audit?page=' + auditPage, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error();
    const result = await response.json();
    auditList.innerHTML = result.data.length ? result.data.map((event) => `<article class="panel"><h2>${safe(statusText(event.action))} · ${safe(event.store_name || 'Store')}</h2><p>${safe(event.actor_name || 'System')} · ${safe(event.created_at)}</p>${event.reason ? '<p class="muted">' + safe(event.reason) + '</p>' : ''}</article>`).join('') : '<p class="muted">No administrative actions yet.</p>';
    auditPrev.disabled = auditPage <= 1;
    auditNext.disabled = auditPage >= result.last_page;
  } catch {
    auditList.textContent = 'Could not load the audit log.';
  }
}
auditPrev.addEventListener('click', () => { auditPage -= 1; loadAudit(); });
auditNext.addEventListener('click', () => { auditPage += 1; loadAudit(); });
loadAudit();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
