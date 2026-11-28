// Senarai produk: tapisan kategori/status dihantar serta-merta; carian dengan Enter.
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('filterForm');
  if (!form) return;
  form.querySelectorAll('[data-autosubmit]').forEach((input) => {
    input.addEventListener('change', () => form.requestSubmit());
  });
});
