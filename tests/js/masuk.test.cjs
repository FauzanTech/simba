/*
 * Uji perilaku layar Barang Masuk (public/js/masuk.js) di DOM simulasi, tanpa peramban.
 * Cakupan: Jumlah nota yang diikuti Jumlah terima, selisih, Keterangan wajib, baris pulihan.
 * Jalankan dari folder proyek:  npm install --no-save jsdom   lalu   node tests/js/masuk.test.cjs
 */
const { JSDOM } = require('jsdom');
const fs = require('fs');
const assert = require('assert');

const KODE = fs.readFileSync(require('path').join(__dirname, '..', '..', 'public', 'js', 'masuk.js'), 'utf8');
const HTML = `<!doctype html><body><form id="form-masuk"><input id="cari"><ul id="hasil" hidden></ul>
<table><tbody id="baris-bst"></tbody><tfoot><tr id="baris-kosong"></tr></tfoot></table>
<span id="info-baris"></span><b id="total-nilai"></b><button id="tombol-simpan" type="submit">Terbitkan</button></form></body>`;
const BARANG = { id: 1, kode: '1010301001000001', nama: 'Kertas HVS A4 70 gr', satuan: 'Rim', stok: 0, aktif: true,
  opsi: [{ nama: 'Rim', faktor: 1 }, { nama: 'Box', faktor: 5 }] };
const tunggu = (ms) => new Promise((r) => setTimeout(r, ms));

function mulai(awal) {
  const dom = new JSDOM(HTML, { runScripts: 'outside-only', pretendToBeVisual: true });
  const w = dom.window;
  w.SIMBA_MASUK = { urlCari: '/cari', maks: 30, awal: awal || [] };
  w.fetch = async () => ({ ok: true, json: async () => [BARANG] });
  w.alert = () => {};
  w.eval(KODE);
  return w;
}
function ketik(w, el, nilai) { el.value = String(nilai); el.dispatchEvent(new w.Event('input', { bubbles: true })); }
async function pilihBarang(w) {
  const cari = w.document.getElementById('cari');
  ketik(w, cari, 'kertas');
  await tunggu(300);
  cari.dispatchEvent(new w.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
}
function baris(w) {
  const tr = w.document.querySelector('#baris-bst tr');
  return {
    tr, w,
    nota: tr.querySelector('input.nota'), jml: tr.querySelector('input.jml'),
    ket: tr.querySelector('input[name$="[keterangan]"]'), sel: tr.querySelector('select'),
    notif: tr.querySelector('td div[style*="color"]'),
  };
}
let lulus = 0;
async function kasus(nama, fn) { await fn(); lulus++; console.log('  ok  ' + nama); }

(async () => {
  await kasus('baris baru: fokus ke Jumlah nota, terima 1, nama field benar', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    assert.strictEqual(w.document.activeElement, b.nota, 'fokus awal harus di Jumlah nota');
    assert.strictEqual(b.nota.name, 'baris[0][jumlah_nota]');
    assert.strictEqual(b.jml.name, 'baris[0][jumlah]');
    assert.strictEqual(b.nota.value, ''); assert.strictEqual(b.jml.value, '1');
    assert.strictEqual(b.ket.required, false);
  });

  await kasus('mengetik nota: terima mengikuti, tidak ada selisih, keterangan tidak wajib', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    ketik(w, b.nota, 10);
    assert.strictEqual(b.jml.value, '10'); assert.strictEqual(b.notif.textContent, ''); assert.strictEqual(b.ket.required, false);
  });

  await kasus('terima diubah beda dari nota: selisih tampil dan keterangan wajib', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    ketik(w, b.nota, 10); ketik(w, b.jml, 9);
    assert.match(b.notif.textContent, /Selisih \u22121 Rim dari nota/);
    assert.strictEqual(b.ket.required, true); assert.ok(b.ket.classList.contains('salah'), 'kotak keterangan ditandai kosong');
    ketik(w, b.ket, 'rusak 1 box');
    assert.ok(!b.ket.classList.contains('salah')); assert.strictEqual(b.ket.required, true);
    assert.strictEqual(b.tr.closest('form').checkValidity(), true, 'formulir boleh dikirim setelah keterangan diisi');
  });

  await kasus('keterangan kosong menahan pengiriman formulir (validasi peramban)', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    ketik(w, b.nota, 10); ketik(w, b.jml, 9);
    assert.strictEqual(b.tr.closest('form').checkValidity(), false);
  });

  await kasus('setelah terima disentuh, mengubah nota tidak menimpa terima', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    ketik(w, b.nota, 10); ketik(w, b.jml, 9); ketik(w, b.nota, 12);
    assert.strictEqual(b.jml.value, '9'); assert.match(b.notif.textContent, /Selisih \u22123/);
    ketik(w, b.nota, 9); assert.strictEqual(b.notif.textContent, ''); assert.strictEqual(b.ket.required, false);
  });

  await kasus('lebih kirim memakai tanda +', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    ketik(w, b.nota, 10); ketik(w, b.jml, 12);
    assert.match(b.notif.textContent, /Selisih \+2 Rim/);
  });

  await kasus('nota dikosongkan: tidak ada selisih, perilaku lama (hanya terima) tetap jalan', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    ketik(w, b.jml, 4);
    assert.strictEqual(b.nota.value, ''); assert.strictEqual(b.notif.textContent, ''); assert.strictEqual(b.ket.required, false);
    ketik(w, b.nota, 10); ketik(w, b.nota, '');
    assert.strictEqual(b.ket.required, false);
  });

  await kasus('nota 0 atau negatif ditolak peramban', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    ketik(w, b.nota, 0);
    assert.strictEqual(b.nota.validity.customError, true); assert.match(b.nota.validationMessage, /minimal 1/);
    ketik(w, b.nota, 5); assert.strictEqual(b.nota.validity.customError, false);
  });

  await kasus('mengganti satuan memperbarui kalimat selisih', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    ketik(w, b.nota, 10); ketik(w, b.jml, 9);
    b.sel.value = 'Box'; b.sel.dispatchEvent(new w.Event('change', { bubbles: true }));
    assert.match(b.notif.textContent, /Selisih \u22121 Box/);
    assert.match(b.tr.textContent, /9 Box x 5 = 45 Rim/);
  });

  await kasus('Enter di Jumlah nota mengembalikan fokus ke pencarian', async () => {
    const w = mulai(); await pilihBarang(w); const b = baris(w);
    b.nota.dispatchEvent(new w.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
    assert.strictEqual(w.document.activeElement, w.document.getElementById('cari'));
  });

  await kasus('baris pulihan (formulir ditolak/salin): terima tidak ditimpa saat nota diubah', async () => {
    const w = mulai([{ ...BARANG, jumlah: 9, jumlah_nota: 10, satuan_pilih: 'Box', keterangan: 'rusak', harga: null }]);
    const b = baris(w);
    assert.strictEqual(b.nota.value, '10'); assert.strictEqual(b.jml.value, '9'); assert.strictEqual(b.sel.value, 'Box');
    assert.match(b.notif.textContent, /Selisih \u22121 Box/); assert.strictEqual(b.ket.required, true); assert.strictEqual(b.ket.value, 'rusak');
    ketik(w, b.nota, 11);
    assert.strictEqual(b.jml.value, '9', 'jumlah terima yang tersimpan tidak boleh ditimpa');
  });

  await kasus('baris pulihan tanpa nota (data lama): kolom nota kosong, tanpa selisih', async () => {
    const w = mulai([{ ...BARANG, jumlah: 4, jumlah_nota: null, satuan_pilih: 'Rim', keterangan: '', harga: null }]);
    const b = baris(w);
    assert.strictEqual(b.nota.value, ''); assert.strictEqual(b.jml.value, '4'); assert.strictEqual(b.notif.textContent, ''); assert.strictEqual(b.ket.required, false);
  });

  console.log('\nJS: ' + lulus + ' skenario lulus');
})().catch((e) => { console.error('\nGAGAL:', e.message); process.exit(1); });
