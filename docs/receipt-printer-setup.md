# Tetapan pencetak resit termal (Windows)

> Fasa 5. Lakukan **sekali bagi setiap kaunter**. Ini langkah pemasangan, bukan
> pepijat kod — kod sudah menghasilkan resit selebar kertas yang betul.
> Sufi perlu mengesahkan sekali dengan pencetak sebenar.

## Bagaimana resit dicetak

1. Juruwang tekan **Cetak resit** (skrin jualan) atau **Cetak semula** (sejarah).
2. `cashier/js/print.js` memuat `print/receipt.php?id=…` dalam iframe tersembunyi,
   kemudian memanggil dialog cetak pelayar. Skrin POS tidak berkelip.
3. Halaman cetak dijana oleh pelayan dari pangkalan data dan memuatkan **satu**
   fail CSS sahaja ikut tetapan `paper_width` kedai:
   - `58` → `css/receipt-58mm.css` (lebar 58mm, 9pt monospace)
   - `80` → `css/receipt-80mm.css` (lebar 80mm, 10pt monospace)
   - nilai lain → 58
   Tindihan kedai dibaca dahulu, kemudian lalai vendor. Sebelum UI tetapan
   (Fasa 13) siap, nilai datang dari seed: semua kedai 58, KEDAI02 Kajang 80.
4. Cetakan pertama ialah resit asal. **Setiap cetakan seterusnya bertanda SALINAN**
   (atas dan bawah) dengan nota "Dicetak semula … oleh …" — dikira oleh pelayan,
   dan direkod dalam `activity_logs` (`receipt.reprint`).

## Langkah 1 — saiz kertas dalam Printer Properties

Chrome **mengabaikan** `@page { size: 58mm auto }` (diuji: PDF jatuh ke saiz
Letter) kerana ketinggian `auto` tidak sah dalam spesifikasi CSS. Jadi saiz
kertas mesti datang dari pemacu pencetak:

1. **Settings → Bluetooth & devices → Printers & scanners** → pilih pencetak resit.
2. **Printing preferences** (atau Printer properties → Preferences).
3. Saiz kertas: **58mm** (atau **80mm**) — mesti sama dengan `paper_width` kedai.
   Pada sesetengah pemacu namanya "Roll Paper 58 x 297mm" atau "80(72.1) x 3276mm".
4. Jika ada pilihan **Paper feed / Cut: Document end** (bukan Page end), pilih
   itu — gulungan berhenti di hujung resit, tiada kertas kosong panjang.

## Langkah 2 — dialog cetak Chrome

Kali pertama mencetak dari kaunter itu:

1. Destination: pencetak resit.
2. **More settings → Margins: None**. Lalai "Default" menambah ~10mm di tepi.
3. Nyahtanda **Headers and footers** (tajuk halaman & URL tidak dicetak).
4. Scale: **Default** (100). Jangan "Fit to page width".

Chrome mengingati pilihan ini untuk pencetak yang sama.

## Langkah 3 — mesin kaunter sebenar: tanpa dialog

Buat pintasan Chrome khas untuk kaunter dengan:

```
"C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk-printing --app=https://alamat-kedaipos/cashier/login.php
```

`--kiosk-printing` terus mencetak ke **pencetak lalai Windows** tanpa dialog,
jadi tetapkan pencetak resit sebagai pencetak lalai, dan lakukan Langkah 1
dahulu. Margin dialog (Langkah 2) tidak terpakai dalam mod ini — `margin: 0`
dalam CSS digunakan.

## Semakan selepas pemasangan

- [ ] Resit keluar selebar kertas, teks tidak terpotong di tepi kanan.
- [ ] Variasi panjang (cth. Nasi Lemak + 4 pilihan) **membalut** ke baris baharu.
- [ ] Tiada kotak hitam — emoji dibuang daripada resit bercetak (skrin kekal papar emoji).
- [ ] Baris **JUMLAH** tebal dan hitam pekat.
- [ ] Tekan Cetak kali kedua → resit kedua bertanda **SALINAN**.
- [ ] Kertas berhenti selepas resit, tiada kertas kosong panjang.

## Masalah biasa

| Gejala | Punca | Penyelesaian |
|---|---|---|
| Resit kecil di sudut kertas besar / kertas keluar panjang | Pemacu andaikan A4/Letter | Langkah 1 |
| Ruang putih ~10mm di kiri & kanan | Margin dialog "Default" | Langkah 2: Margins None |
| URL & tarikh dicetak di atas/bawah | Headers and footers | Langkah 2 |
| Kotak hitam pada nama produk | Emoji pada pemacu murah | Sudah dibuang oleh sistem; jika masih ada, laporkan |
| Resit 80mm pada kertas 58mm (terpotong) | `paper_width` kedai tidak sepadan | Betulkan tetapan kedai (Fasa 13) atau tukar saiz kertas |
