// Pemilih kedai + daftar peranti. outlet_id disahkan di pelayan (ValidateOutletJob).
document.addEventListener('DOMContentLoaded', () => {
  const pageError = document.getElementById('pageError');

  document.querySelectorAll('[data-outlet-id]').forEach((link) => {
    link.addEventListener('click', async (ev) => {
      ev.preventDefault();
      const res = await KP.post('../api/auth/select-outlet.php', { outlet_id: Number(link.dataset.outletId) });
      if (res.ok) {
        window.location.href = res.data.redirect;
      } else {
        KP.showAlert(pageError, res.error);
      }
    });
  });

  const form = document.getElementById('deviceForm');
  const outletSelect = document.getElementById('deviceOutlet');
  const terminalSelect = document.getElementById('deviceTerminal');
  const newFields = document.getElementById('newDeviceFields');
  const deviceError = document.getElementById('deviceError');

  async function loadTerminals() {
    const res = await KP.get('../api/devices/list.php?outlet_id=' + encodeURIComponent(outletSelect.value));
    terminalSelect.replaceChildren(new Option(terminalSelect.dataset.newLabel, '0'));
    if (!res.ok) {
      KP.showAlert(deviceError, res.error);
      return;
    }
    res.data.forEach((t) => {
      const suffix = t.registered ? ' ' + terminalSelect.dataset.registeredLabel : '';
      terminalSelect.add(new Option(t.name + ' (' + t.code + ')' + suffix, t.id));
    });
    toggleNew();
  }

  function toggleNew() {
    newFields.classList.toggle('d-none', terminalSelect.value !== '0');
  }

  outletSelect.addEventListener('change', loadTerminals);
  terminalSelect.addEventListener('change', toggleNew);
  document.getElementById('deviceModal').addEventListener('show.bs.modal', loadTerminals);

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    KP.hideAlert(deviceError);
    const checked = form.querySelector('input[name="type"]:checked');
    const res = await KP.post('../api/devices/register.php', {
      outlet_id: Number(outletSelect.value),
      terminal_id: Number(terminalSelect.value),
      name: form.name.value,
      type: checked ? checked.value : 'cashier',
    });
    if (res.ok) {
      window.location.href = res.data.redirect;
    } else {
      KP.showAlert(deviceError, res.error);
    }
  });
});
