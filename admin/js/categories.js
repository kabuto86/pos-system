// Kategori: tambah, sunting (nama + aktif), padam (kosong sahaja), togol aktif,
// susun dengan seret atau butang naik/turun (papan kekunci).
document.addEventListener('DOMContentLoaded', () => {
  const T = KPAdmin.text();
  const rows = document.getElementById('categoryRows');
  const pageError = document.getElementById('pageError');
  const editPanel = document.getElementById('editPanel');
  const editForm = document.getElementById('editForm');
  const catName = document.getElementById('catName');
  const catActive = document.getElementById('catActive');
  const deleteBtn = document.getElementById('deleteBtn');
  const deleteHelp = document.getElementById('deleteHelp');
  const newForm = document.getElementById('newForm');
  let editing = null;

  const fail = (res) => { KP.showAlert(pageError, res.error); return false; };
  const reload = () => window.location.reload();

  async function save(id, name, active, formEl) {
    if (formEl) KPAdmin.clearErrors(formEl);
    KP.hideAlert(pageError);
    const res = await KP.post('../api/admin/category-save.php', { id, name, is_active: active });
    if (!res.ok) {
      if (formEl && res.fields) KPAdmin.showErrors(formEl, res.fields); else fail(res);
      return false;
    }
    return true;
  }

  newForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (await save(null, document.getElementById('newName').value, true, newForm)) reload();
  });

  function openEdit(tr) {
    rows.querySelectorAll('.table-active').forEach((r) => r.classList.remove('table-active'));
    tr.classList.add('table-active');
    editing = tr;
    KPAdmin.clearErrors(editForm);
    catName.value = tr.dataset.name;
    catActive.checked = tr.dataset.active === '1';
    const count = Number(tr.dataset.count);
    deleteBtn.disabled = count > 0;
    deleteHelp.textContent = count > 0 ? KPAdmin.fmt(T.deleteBlocked, { count }) : T.deleteEmpty;
    editPanel.classList.remove('d-none');
    catName.focus();
  }

  rows.querySelectorAll('[data-edit]').forEach((btn) => btn.addEventListener('click', () => openEdit(btn.closest('tr'))));
  document.getElementById('cancelEdit').addEventListener('click', () => {
    editPanel.classList.add('d-none');
    if (editing) editing.classList.remove('table-active');
    editing = null;
  });
  editForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (editing && await save(Number(editing.dataset.category), catName.value, catActive.checked, editForm)) reload();
  });
  deleteBtn.addEventListener('click', async () => {
    if (!editing || !window.confirm(KPAdmin.fmt(T.deleteConfirm, { name: editing.dataset.name }))) return;
    const res = await KP.post('../api/admin/category-delete.php', { id: Number(editing.dataset.category) });
    if (res.ok) reload(); else fail(res);
  });

  rows.querySelectorAll('[data-toggle]').forEach((input) => input.addEventListener('change', async () => {
    const tr = input.closest('tr');
    if (await save(Number(tr.dataset.category), tr.dataset.name, input.checked)) reload();
    else input.checked = !input.checked;
  }));

  // ---- susunan ----
  async function persistOrder() {
    const ids = [...rows.querySelectorAll('tr[data-category]')].map((tr) => Number(tr.dataset.category));
    const res = await KP.post('../api/admin/category-reorder.php', { ids });
    if (!res.ok) { fail(res); setTimeout(reload, 1500); }
  }

  let dragged = null;
  rows.querySelectorAll('[data-handle]').forEach((handle) => {
    handle.addEventListener('dragstart', (ev) => {
      dragged = handle.closest('tr');
      dragged.classList.add('kp-sortable-ghost');
      ev.dataTransfer.effectAllowed = 'move';
      ev.dataTransfer.setData('text/plain', dragged.dataset.category);
    });
    handle.addEventListener('dragend', () => {
      if (dragged) dragged.classList.remove('kp-sortable-ghost');
      dragged = null;
      persistOrder();
    });
  });
  rows.addEventListener('dragover', (ev) => {
    if (!dragged) return;
    ev.preventDefault();
    const over = ev.target.closest('tr[data-category]');
    if (!over || over === dragged) return;
    const rect = over.getBoundingClientRect();
    over.parentNode.insertBefore(dragged, ev.clientY > rect.top + rect.height / 2 ? over.nextSibling : over);
  });
  rows.querySelectorAll('[data-move]').forEach((btn) => btn.addEventListener('click', () => {
    const tr = btn.closest('tr');
    const target = btn.dataset.move === '-1' ? tr.previousElementSibling : tr.nextElementSibling;
    if (!target) return;
    if (btn.dataset.move === '-1') target.before(tr); else target.after(tr);
    btn.focus();
    persistOrder();
  }));
});
