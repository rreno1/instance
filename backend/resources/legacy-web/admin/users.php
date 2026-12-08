<?php $title = 'Users'; $current = '/admin/users'; require __DIR__ . '/../components/layout.php'; require __DIR__ . '/navigation.php'; ?>
<header class="mt-5"><h1>Users</h1><p class="muted">Find accounts and check their role and verification status.</p></header>
<form id="users-search" class="row"><label>Search users <input name="q" type="search" maxlength="80"></label><button class="button">Search</button></form>
<section id="admin-users" class="stack" aria-live="polite"><p>Loading users…</p></section>
<nav class="row" aria-label="User list pages"><button id="users-prev" class="button secondary" disabled>Previous</button><button id="users-next" class="button secondary" disabled>Next</button></nav>
<script<?= $nonceAttr ?>>
const usersList = document.querySelector('#admin-users'), usersForm = document.querySelector('#users-search');
const usersPrev = document.querySelector('#users-prev'), usersNext = document.querySelector('#users-next');
let usersPage = 1;
async function loadUsers() {
  usersPrev.disabled = usersNext.disabled = true;
  try {
    const params = new URLSearchParams({ page: usersPage, q: new FormData(usersForm).get('q') || '' });
    const response = await fetch('/api/v1/admin/users?' + params, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error();
    const result = await response.json();
    usersList.innerHTML = result.data.length ? result.data.map((person) => `<article class="panel"><h2>${safe(person.name)}</h2><p>${safe(person.email)}</p><p class="muted">${safe(person.is_admin ? 'Admin' : person.role)} · ${person.email_verified_at ? 'Email verified' : 'Not verified'}</p></article>`).join('') : '<p class="muted">No matching users.</p>';
    usersPrev.disabled = usersPage <= 1;
    usersNext.disabled = usersPage >= result.last_page;
  } catch {
    usersList.textContent = 'Could not load users.';
  }
}
usersForm.addEventListener('submit', (event) => { event.preventDefault(); usersPage = 1; loadUsers(); });
usersPrev.addEventListener('click', () => { usersPage -= 1; loadUsers(); });
usersNext.addEventListener('click', () => { usersPage += 1; loadUsers(); });
loadUsers();
</script>
<?php require __DIR__ . '/../components/footer.php'; ?>
