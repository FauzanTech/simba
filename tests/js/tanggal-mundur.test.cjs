/*
 * Uji skrip peringatan tanggal mundur (public/js/tanggal-mundur.js) di DOM simulasi.
 * Jalankan dari folder proyek:  npm install --no-save jsdom   lalu   node tests/js/tanggal-mundur.test.cjs
 */
const { JSDOM } = require('jsdom');
const fs = require('fs');
const path = require('path');
const assert = require('assert');

const KODE = fs.readFileSync(path.join(__dirname, '..', '..', 'public', 'js', 'tanggal-mundur.js'), 'utf8');
const HARI_INI = '2026-12-10';

function mulai(nilaiAwal) {
  const dom = new JSDOM(`<!doctype html><body><form>
    <label>Tanggal <input type="date" name="tanggal" value="${nilaiAwal}" data-hari-ini="${HARI_INI}" required></label>
    <input type="date" name="lain" value="2020-01-01"></form></body>`, { runScripts: 'outside-only' });
  dom.window.eval(KODE);
  return dom.window;
}
const kotak = (w) => w.document.querySelector('div.alert-peringatan');
const ubah = (w, nilai) => { const i = w.document.querySelector('[name=tanggal]'); i.value = nilai; i.dispatchEvent(new w.Event('input', { bubbles: true })); };

let lulus = 0;
function kasus(nama, fn) { fn(); lulus++; console.log('  ok  ' + nama); }

kasus('hari ini: peringatan tersembunyi', () => {
  assert.strictEqual(kotak(mulai(HARI_INI)).hidden, true);
});
kasus('tanggal lain saat dimuat (mis. formulir ditolak): peringatan langsung tampil', () => {
  const w = mulai('2026-12-07');
  assert.strictEqual(kotak(w).hidden, false);
  assert.match(kotak(w).textContent, /bukan hari ini/);
  assert.match(kotak(w).textContent, /Ketepatan pencatatan/);
});
kasus('mengubah tanggal menampilkan dan menyembunyikan peringatan', () => {
  const w = mulai(HARI_INI);
  ubah(w, '2026-12-01'); assert.strictEqual(kotak(w).hidden, false);
  ubah(w, HARI_INI); assert.strictEqual(kotak(w).hidden, true);
  ubah(w, ''); assert.strictEqual(kotak(w).hidden, true, 'kosong: tidak ada peringatan');
});
kasus('hanya isian tanggal ber-data-hari-ini yang diberi peringatan', () => {
  assert.strictEqual(mulai(HARI_INI).document.querySelectorAll('div.alert-peringatan').length, 1);
});
console.log('\nJS tanggal mundur: ' + lulus + ' skenario lulus');
