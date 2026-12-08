<nav class="row" aria-label="Admin sections">
<?php foreach (['/admin' => 'Dashboard', '/admin/stores' => 'Stores', '/admin/users' => 'Users', '/admin/audit' => 'Audit log'] as $path => $label): ?>
  <a class="button secondary" href="<?= $path ?>"<?= $current === $path ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach; ?>
</nav>
