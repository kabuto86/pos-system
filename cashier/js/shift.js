// Buka syif & kira laci semasa tutup. Angka sebenar dikira semula di pelayan.
document.addEventListener('DOMContentLoaded', () => {
  const errorBox = document.getElementById('shiftError');

  const openForm = document.getElementById('openForm');
  if (openForm) {
    openForm.querySelectorAll('[data-float]').forEach((btn) => {
      btn.addEventListener('click', () => { openForm.opening_float.value = btn.dataset.float; });
    });
    openForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      KP.hideAlert(errorBox);
      const res = await KP.post('../api/shift/open.php', { opening_float: openForm.opening_float.value.trim() });
      if (res.ok) {
        window.location.href = 'index.php';
      } else {
        KP.showAlert(errorBox, (res.fields && Object.values(res.fields)[0]) || res.error);
      }
    });
  }

  const closeForm = document.getElementById('closeForm');
  if (!closeForm) return;

  const expected = Number(closeForm.dataset.expected);
  const toCents = (v) => Math.round((Number(String(v).replace(',', '.')) || 0) * 100);
  let counted = 0;

  function recalc() {
    counted = 0;
    closeForm.querySelectorAll('.kp-denom').forEach((row) => {
      const input = row.querySelector('input');
      const cents = input.dataset.denom !== undefined
        ? (parseInt(input.value, 10) || 0) * Number(input.dataset.denom) * 100
        : toCents(input.value);
      row.querySelector('[data-line]').textContent = (cents / 100).toFixed(2);
      counted += cents;
    });
    const diff = counted - Math.round(expected * 100);
    document.getElementById('countedTotal').textContent = (counted / 100).toFixed(2);
    document.getElementById('varianceAmount').textContent = 'RM ' + (Math.abs(diff) / 100).toFixed(2);
    document.getElementById('varianceLabel').textContent =
      diff < 0 ? closeForm.dataset.short : diff > 0 ? closeForm.dataset.over : closeForm.dataset.match;
  }

  closeForm.addEventListener('input', recalc);
  recalc();

  closeForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    KP.hideAlert(errorBox);
    const res = await KP.post('../api/shift/close.php', {
      shift_id: Number(closeForm.dataset.shiftId),
      closing_cash: (counted / 100).toFixed(2),
      note: closeForm.note.value,
    });
    if (res.ok) {
      window.location.href = 'shift.php';
    } else {
      KP.showAlert(errorBox, res.error);
    }
  });
});
