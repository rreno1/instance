<script<?= $nonceAttr ?>>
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
  if (action === 'login' && response.status === 403 && data.code === 'email_not_verified') return data;
  if (!response.ok) {
    const fieldMessage = response.status === 422 ? Object.values(data.errors ?? {}).flat()[0] : null;
    const fallback = response.status === 429 ? 'Too many attempts. Wait a moment and try again.'
      : response.status === 503 ? 'Email delivery is not available right now.'
      : response.status === 419 ? 'Your session expired. Reload and try again.'
      : 'Could not complete your request. Check your details and try again.';
    throw new Error(fieldMessage || fallback);
  }
  return data;
}
</script>
