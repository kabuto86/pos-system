// Pad PIN: tekan nama -> PIN 4 hingga 6 digit -> api/auth/pin-login.php.
document.addEventListener('DOMContentLoaded', () => {
  const pad = document.getElementById('pinpad');
  if (!pad) return;

  const nameEl = document.getElementById('pinName');
  const message = document.getElementById('pinMessage');
  const dots = Array.from(document.querySelectorAll('#pinDots .kp-pin-dot'));
  let pin = '';
  let userId = 0;

  function render() {
    dots.forEach((dot, i) => {
      dot.classList.toggle('kp-pin-dot-on', i < pin.length);
      dot.classList.toggle('d-none', i >= Math.max(4, pin.length));
    });
  }

  function pick(radio) {
    userId = Number(radio.value);
    nameEl.textContent = radio.dataset.name;
    pin = '';
    message.textContent = '';
    render();
  }

  document.querySelectorAll('input[name="staff"]').forEach((radio) => {
    radio.addEventListener('change', () => pick(radio));
  });

  async function submit() {
    if (!userId || pin.length < 4) return;
    const res = await KP.post('../api/auth/pin-login.php', { user_id: userId, pin: pin });
    if (res.ok) {
      window.location.href = res.data.redirect;
      return;
    }
    pin = '';
    render();
    message.textContent = res.error;
    if (res.status === 423) {
      window.setTimeout(() => window.location.reload(), 1500); // nama dipapar dikunci
    }
  }

  pad.addEventListener('click', (ev) => {
    const key = ev.target.closest('button');
    if (!key || !userId) return;
    if (key.dataset.digit !== undefined && pin.length < 6) pin += key.dataset.digit;
    if (key.hasAttribute('data-back')) pin = pin.slice(0, -1);
    render();
    if (key.hasAttribute('data-go')) submit();
  });

  document.addEventListener('keydown', (ev) => {
    if (!userId) return;
    if (/^\d$/.test(ev.key) && pin.length < 6) pin += ev.key;
    if (ev.key === 'Backspace') pin = pin.slice(0, -1);
    render();
    if (ev.key === 'Enter') submit();
  });
});
