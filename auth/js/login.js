// Log masuk e-mel -> api/auth/login.php. Pelayan tentukan ke mana selepas itu.
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('loginForm');
  const alertBox = document.getElementById('loginError');
  const password = document.getElementById('password');

  document.getElementById('togglePassword').addEventListener('click', (ev) => {
    password.type = password.type === 'password' ? 'text' : 'password';
    ev.currentTarget.querySelector('i').classList.toggle('fa-eye-slash');
  });

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    KP.hideAlert(alertBox);
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    const res = await KP.post('../api/auth/login.php', {
      email: form.email.value,
      password: form.password.value,
    });
    button.disabled = false;
    if (res.ok) {
      window.location.href = res.data.redirect;
      return;
    }
    KP.showAlert(alertBox, res.error);
    password.value = '';
    password.focus();
  });
});
