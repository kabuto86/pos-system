// Batal peranti dari jauh & buka kunci PIN kakitangan.
document.addEventListener('DOMContentLoaded', () => {
  const pageError = document.getElementById('pageError');

  async function act(url, data) {
    const res = await KP.post(url, data);
    if (res.ok) {
      window.location.reload();
    } else {
      KP.showAlert(pageError, res.error);
    }
  }

  document.querySelectorAll('[data-revoke]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (window.confirm(btn.dataset.confirm)) {
        act('../api/devices/revoke.php', { terminal_id: Number(btn.dataset.revoke) });
      }
    });
  });

  document.querySelectorAll('[data-unlock]').forEach((btn) => {
    btn.addEventListener('click', () => act('../api/staff/unlock.php', { user_id: Number(btn.dataset.unlock) }));
  });
});
