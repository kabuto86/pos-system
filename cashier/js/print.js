// Cetak resit melalui iframe tersembunyi (PROGRES.md Fasa 5).
//
// Halaman print/receipt.php dijana pelayan dari DB — resit asal dan cetakan
// semula sentiasa sama, lebar ikut paper_width kedai, tanpa Bootstrap. Skrin POS
// tidak berkelip, tiada tetingkap baharu, tiada masalah penyekat popup.
//
// Satu iframe dikongsi untuk semua cetakan; src baharu setiap kali (Cache-Control:
// no-store di pelayan) kerana setiap paparan dikira — cetakan kedua = SALINAN.
//
//   KPPrint.receipt(id, '..').then((ok) => { if (!ok) notify(teksRalat); });
const KPPrint = {
  frame: null,
  busy: false,

  getFrame() {
    if (!KPPrint.frame) {
      const f = document.createElement('iframe');
      f.id = 'printFrame';
      f.className = 'visually-hidden border-0';
      f.setAttribute('aria-hidden', 'true');
      f.tabIndex = -1;
      document.body.append(f);
      KPPrint.frame = f;
    }
    return KPPrint.frame;
  },

  // root: laluan ke akar projek dari halaman semasa ('..' untuk cashier/, admin/)
  receipt(id, root = '..') {
    if (KPPrint.busy) return Promise.resolve(false); // tekan dua kali = satu cetakan
    KPPrint.busy = true;
    const frame = KPPrint.getFrame();
    return new Promise((resolve) => {
      const done = (ok) => { KPPrint.busy = false; resolve(ok); };
      frame.onload = () => {
        const win = frame.contentWindow;
        const doc = frame.contentDocument;
        // Halaman ralat (401/403/404) tidak dicetak: hanya resit sebenar ada data-paper
        if (!doc || !doc.body || !doc.body.dataset.paper) { done(false); return; }
        try {
          win.focus();
          win.print();
          done(true);
        } catch (e) {
          done(false);
        }
      };
      frame.onerror = () => done(false);
      frame.src = root + '/print/receipt.php?id=' + encodeURIComponent(id) + '&t=' + Date.now();
    });
  },
};
