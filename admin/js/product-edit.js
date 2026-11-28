// Borang tambah / sunting produk: simpan melalui api/admin/product-save.php,
// ralat medan (barcode berulang dsb.) dipapar pada medan masing-masing,
// gambar dimuat naik berasingan (multipart) — untuk produk baharu, selepas simpan.
document.addEventListener('DOMContentLoaded', () => {
  const T = KPAdmin.text();
  const form = document.getElementById('productForm');
  const errorBox = document.getElementById('formError');
  const saveBtn = document.getElementById('saveBtn');
  const fileInput = document.getElementById('pImage');
  const preview = document.getElementById('imagePreview');
  const removeBtn = document.getElementById('removeImage');
  const dropzone = document.getElementById('dropzone');
  const imageError = form.querySelector('[data-error-for="image"]');
  const MAX = 2 * 1024 * 1024;
  const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
  let productId = form.dataset.id ? Number(form.dataset.id) : null;
  let pendingFile = null;
  const f = (n) => form.elements.namedItem(n);

  // Untung seunit (paparan sahaja; pelayan tidak menyimpannya)
  const price = document.getElementById('pPrice');
  const cost = document.getElementById('pCost');
  const profit = document.getElementById('profit');
  function updateProfit() {
    const p = Number(price.value), c = Number(cost.value);
    if (!price.value || !cost.value || Number.isNaN(p) || Number.isNaN(c) || p <= 0) { profit.textContent = '—'; return; }
    profit.textContent = KPAdmin.fmt(T.profit, { amount: KPAdmin.money(p - c), percent: ((p - c) / p * 100).toFixed(1) });
  }
  price.addEventListener('input', () => {
    updateProfit();
    form.querySelectorAll('[data-outlet-field="price_override"]').forEach((i) => { i.placeholder = price.value; });
  });
  cost.addEventListener('input', updateProfit);
  updateProfit();

  function payload() {
    const data = {
      id: productId,
      name: f('name').value,
      icon: f('icon').value,
      category_id: f('category_id').value,
      unit: f('unit').value,
      barcode: f('barcode').value,
      sku: f('sku').value,
      price: f('price').value,
      cost_price: f('cost_price').value,
      is_tax_exempt: f('is_tax_exempt').checked,
      is_active: f('is_active').checked,
      outlets: [],
    };
    form.querySelectorAll('tr[data-outlet]').forEach((tr) => {
      const row = { outlet_id: Number(tr.dataset.outlet) };
      tr.querySelectorAll('[data-outlet-field]').forEach((i) => {
        row[i.dataset.outletField] = i.type === 'checkbox' ? i.checked : i.value;
      });
      data.outlets.push(row);
    });
    return data;
  }

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    KPAdmin.clearErrors(form);
    KP.hideAlert(errorBox);
    saveBtn.disabled = true;
    const res = await KP.post('../api/admin/product-save.php', payload());
    if (!res.ok) {
      saveBtn.disabled = false;
      KP.showAlert(errorBox, res.error);
      KPAdmin.showErrors(form, res.fields);
      errorBox.scrollIntoView({ block: 'nearest' });
      return;
    }
    productId = res.data.id;
    if (pendingFile) {
      const up = await uploadImage(pendingFile);
      if (!up) { saveBtn.disabled = false; return; }
    }
    window.location.href = 'product-edit.php?id=' + productId + '&saved=1';
  });

  // ---- gambar ----
  function showPreview(src) {
    preview.replaceChildren();
    const img = document.createElement('img');
    img.src = src; img.alt = '';
    preview.append(img);
  }

  function imageProblem(file) {
    if (!TYPES.includes(file.type)) return T.badType;
    if (file.size > MAX) return T.tooLarge;
    return null;
  }

  async function uploadImage(file) {
    const fd = new FormData();
    fd.append('id', productId);
    fd.append('image', file);
    const res = await KPAdmin.upload('../api/admin/product-image.php', fd);
    if (!res.ok) {
      imageError.textContent = (res.fields && res.fields.image) || res.error;
      imageError.classList.remove('d-none');
      return false;
    }
    showPreview(res.data.image_url + '?v=' + Date.now());
    removeBtn.classList.remove('d-none');
    return true;
  }

  async function pick(file) {
    imageError.classList.add('d-none');
    const problem = imageProblem(file); // semakan awal; pelayan tetap mengesahkan dengan finfo
    if (problem) {
      imageError.textContent = problem;
      imageError.classList.remove('d-none');
      return;
    }
    if (!productId) {
      pendingFile = file;
      showPreview(URL.createObjectURL(file));
      const note = document.getElementById('imagePending');
      if (note) note.classList.remove('d-none');
      return;
    }
    await uploadImage(file);
  }

  fileInput.addEventListener('change', () => {
    if (fileInput.files[0]) pick(fileInput.files[0]);
    fileInput.value = '';
  });
  ['dragenter', 'dragover'].forEach((t) => dropzone.addEventListener(t, (ev) => {
    ev.preventDefault();
    dropzone.classList.add('kp-dropzone-over');
  }));
  ['dragleave', 'drop'].forEach((t) => dropzone.addEventListener(t, (ev) => {
    ev.preventDefault();
    dropzone.classList.remove('kp-dropzone-over');
  }));
  dropzone.addEventListener('drop', (ev) => {
    const file = ev.dataTransfer.files[0];
    if (file) pick(file);
  });

  removeBtn.addEventListener('click', async () => {
    if (!productId) return;
    const res = await KP.post('../api/admin/product-image.php', { id: productId, remove: 1 });
    if (!res.ok) { KP.showAlert(errorBox, res.error); return; }
    const icon = f('icon').value.trim();
    preview.replaceChildren();
    if (icon) {
      const span = document.createElement('span');
      span.textContent = icon;
      preview.append(span);
    } else {
      showPreview(preview.dataset.default);
    }
    removeBtn.classList.add('d-none');
  });

  // ---- arkib ----
  const archiveBtn = document.getElementById('archiveBtn');
  if (archiveBtn) {
    archiveBtn.addEventListener('click', async () => {
      if (!window.confirm(archiveBtn.dataset.confirm)) return;
      const res = await KP.post('../api/admin/product-archive.php', { id: productId });
      if (!res.ok) { KP.showAlert(errorBox, res.error); return; }
      window.location.href = 'product-edit.php?id=' + productId + '&saved=1';
    });
  }
});
