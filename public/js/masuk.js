/* Layar Barang Masuk: cari barang -> pilih -> jumlah, satuan, harga -> terbitkan BST. Tanpa pustaka luar. */
(function () {
  'use strict';

  var cfg = window.SIMBA_MASUK || {};
  var maks = cfg.maks || 30;
  var cari = document.getElementById('cari');
  var hasil = document.getElementById('hasil');
  var tbody = document.getElementById('baris-bst');
  var kosong = document.getElementById('baris-kosong');
  var info = document.getElementById('info-baris');
  var totalEl = document.getElementById('total-nilai');
  var form = document.getElementById('form-masuk');
  var tombolSimpan = document.getElementById('tombol-simpan');
  if (!cari || !tbody || !form) { return; }

  var dipilih = {};     // id barang -> <tr>
  var indeks = 0;       // nomor unik untuk nama field baris[N]
  var daftar = [];      // hasil pencarian terakhir
  var aktif = -1;       // hasil yang sedang disorot
  var penunda = null;
  var permintaanKe = 0;

  function el(tag, kelas, teks) {
    var e = document.createElement(tag);
    if (kelas) { e.className = kelas; }
    if (teks !== undefined && teks !== null) { e.textContent = teks; }
    return e;
  }
  function angka(n) { return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 2 }); }

  function hitungTotal() {
    var total = 0;
    var baris = tbody.children;
    for (var i = 0; i < baris.length; i++) { total += baris[i]._nilai || 0; }
    totalEl.textContent = angka(total);
  }

  function perbarui() {
    var baris = tbody.children;
    for (var i = 0; i < baris.length; i++) { baris[i].querySelector('.no').textContent = String(i + 1); }
    info.textContent = String(baris.length);
    kosong.hidden = baris.length > 0;
    hitungTotal();
  }

  function faktorDipilih(sel) {
    var o = sel.options[sel.selectedIndex];
    return o ? parseInt(o.getAttribute('data-faktor'), 10) || 1 : 1;
  }

  // Hitung ulang satu baris: nilai (jumlah x harga) dan pratinjau konversi ke satuan terkecil.
  function hitungBaris(tr, item, inpNota, inpJml, sel, inpHarga, selNilai, konv, ket, notif) {
    var jml = parseInt(inpJml.value, 10);
    var nota = parseInt(inpNota.value, 10);
    var faktor = faktorDipilih(sel);
    var harga = parseFloat(inpHarga.value);
    var pesan = '';
    if (isNaN(jml) || jml < 1) { pesan = 'Jumlah minimal 1.'; }
    inpJml.setCustomValidity(pesan);
    inpJml.classList.toggle('salah', pesan !== '');

    var pesanNota = (inpNota.value !== '' && (isNaN(nota) || nota < 1)) ? 'Jumlah nota minimal 1.' : '';
    inpNota.setCustomValidity(pesanNota);
    inpNota.classList.toggle('salah', pesanNota !== '');

    // FR-32: jumlah terima beda dari nota -> selisih ditampilkan dan Keterangan wajib diisi.
    var beda = !isNaN(nota) && nota >= 1 && !isNaN(jml) && jml >= 1 && nota !== jml;
    notif.textContent = beda
      ? 'Selisih ' + (jml > nota ? '+' : '\u2212') + angka(Math.abs(jml - nota)) + ' ' + sel.value + ' dari nota. Tulis penyebabnya di Keterangan.'
      : '';
    ket.required = beda;
    ket.classList.toggle('salah', beda && ket.value.trim() === '');

    if (!isNaN(jml) && jml >= 1) {
      var terkecil = jml * faktor;
      konv.textContent = (faktor > 1 ? angka(jml) + ' ' + sel.value + ' x ' + faktor + ' = ' + angka(terkecil) + ' ' + item.satuan + ' · ' : '')
        + 'stok ' + angka(item.stok) + ' → ' + angka(item.stok + terkecil) + ' ' + item.satuan;
    } else {
      konv.textContent = '';
    }

    var nilai = (!isNaN(jml) && jml >= 1 && !isNaN(harga) && harga >= 0) ? Math.round(jml * harga * 100) / 100 : 0;
    tr._nilai = nilai;
    selNilai.textContent = (!isNaN(harga) && harga >= 0 && nilai > 0) ? angka(nilai) : '';
    hitungTotal();
  }

  function tambah(item, awal) {
    awal = awal || {};
    if (dipilih[item.id]) {
      var lama = dipilih[item.id].querySelector('input.nota');
      lama.focus(); lama.select();
      return;
    }
    if (Object.keys(dipilih).length >= maks) {
      alert('Satu BST maksimal ' + maks + ' baris. Terbitkan BST ini dulu, lalu buat BST berikutnya.');
      return;
    }
    var i = indeks++;
    var tr = el('tr');
    tr._nilai = 0;

    tr.appendChild(el('td', 'no', ''));

    var tdNama = el('td');
    tdNama.appendChild(document.createTextNode(item.nama));
    if (item.aktif === false) {
      tdNama.appendChild(document.createTextNode(' '));
      tdNama.appendChild(el('span', 'badge badge-warn', 'nonaktif: diaktifkan lagi'));
    }
    tdNama.appendChild(el('div', 'muted kecil', item.kode));
    var konv = el('div', 'muted kecil', '');
    tdNama.appendChild(konv);
    var notif = el('div', 'kecil', '');
    notif.style.color = 'var(--merah)';
    tdNama.appendChild(notif);
    var hid = el('input'); hid.type = 'hidden'; hid.name = 'baris[' + i + '][barang_id]'; hid.value = String(item.id);
    tdNama.appendChild(hid);
    tr.appendChild(tdNama);

    var tdNota = el('td', 'c');
    var inpNota = el('input', 'nota');
    inpNota.type = 'number'; inpNota.name = 'baris[' + i + '][jumlah_nota]'; inpNota.min = '1'; inpNota.step = '1';
    inpNota.value = awal.jumlah_nota ? String(awal.jumlah_nota) : ''; inpNota.style.width = '90px';
    inpNota.placeholder = 'sesuai nota';
    inpNota.setAttribute('inputmode', 'numeric');
    tdNota.appendChild(inpNota);
    tr.appendChild(tdNota);

    var tdJml = el('td', 'c');
    var inpJml = el('input', 'jml');
    inpJml.type = 'number'; inpJml.name = 'baris[' + i + '][jumlah]'; inpJml.min = '1'; inpJml.step = '1';
    inpJml.value = String(awal.jumlah || 1); inpJml.required = true; inpJml.style.width = '90px';
    inpJml.setAttribute('inputmode', 'numeric');
    tdJml.appendChild(inpJml);
    tr.appendChild(tdJml);

    var tdSat = el('td');
    var sel = el('select');
    sel.name = 'baris[' + i + '][satuan]';
    (item.opsi || [{ nama: item.satuan, faktor: 1 }]).forEach(function (o) {
      var op = el('option', null, o.nama + (o.faktor > 1 ? ' (= ' + o.faktor + ' ' + item.satuan + ')' : ''));
      op.value = o.nama; op.setAttribute('data-faktor', String(o.faktor));
      if (awal.satuan_pilih && awal.satuan_pilih.toLowerCase() === o.nama.toLowerCase()) { op.selected = true; }
      sel.appendChild(op);
    });
    tdSat.appendChild(sel);
    tr.appendChild(tdSat);

    var tdHarga = el('td', 'r');
    var inpHarga = el('input');
    inpHarga.type = 'number'; inpHarga.name = 'baris[' + i + '][harga_satuan]'; inpHarga.min = '0'; inpHarga.step = 'any';
    inpHarga.value = awal.harga || ''; inpHarga.style.width = '120px'; inpHarga.style.textAlign = 'right';
    inpHarga.placeholder = 'opsional';
    tdHarga.appendChild(inpHarga);
    tr.appendChild(tdHarga);

    var tdNilai = el('td', 'r', '');
    tr.appendChild(tdNilai);

    var tdKet = el('td');
    var ket = el('input');
    ket.type = 'text'; ket.name = 'baris[' + i + '][keterangan]'; ket.maxLength = 255; ket.value = awal.keterangan || '';
    tdKet.appendChild(ket);
    tr.appendChild(tdKet);

    var tdHapus = el('td');
    var hapus = el('button', 'btn btn-danger btn-kecil', 'Hapus');
    hapus.type = 'button';
    hapus.addEventListener('click', function () { delete dipilih[item.id]; tr.remove(); perbarui(); cari.focus(); });
    tdHapus.appendChild(hapus);
    tr.appendChild(tdHapus);

    var terimaSentuh = !!awal.jumlah; // baris pulihan/salinan: jangan timpa jumlah terima yang sudah ada
    var hit = function () { hitungBaris(tr, item, inpNota, inpJml, sel, inpHarga, tdNilai, konv, ket, notif); };
    inpNota.addEventListener('input', function () {
      var n = parseInt(inpNota.value, 10);
      if (!terimaSentuh && !isNaN(n) && n >= 1) { inpJml.value = String(n); }
      hit();
    });
    inpJml.addEventListener('input', function () { terimaSentuh = true; hit(); });
    inpHarga.addEventListener('input', hit);
    [inpNota, inpJml, inpHarga].forEach(function (x) {
      x.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); cari.focus(); } });
    });
    sel.addEventListener('change', hit);
    ket.addEventListener('input', hit);
    ket.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); cari.focus(); } });

    tbody.appendChild(tr);
    dipilih[item.id] = tr;
    hit();
    perbarui();
    inpNota.focus(); inpNota.select();
  }

  function pertama() { return daftar.length ? 0 : -1; }

  function tampilkan() {
    hasil.innerHTML = '';
    if (!daftar.length) { hasil.hidden = true; return; }
    daftar.forEach(function (item, idx) {
      var li = el('li', idx === aktif ? 'sorot' : '');
      var kiri = el('span', 'nama', item.nama);
      kiri.appendChild(el('span', 'meta', '  ' + item.kode + (item.aktif ? '' : ' · nonaktif')));
      li.appendChild(kiri);
      li.appendChild(el('span', 'meta', 'stok ' + angka(item.stok) + ' ' + item.satuan));
      li.addEventListener('mousedown', function (e) { e.preventDefault(); pilih(idx); });
      hasil.appendChild(li);
    });
    hasil.hidden = false;
  }

  function pilih(idx) {
    var item = daftar[idx];
    if (!item) { return; }
    cari.value = ''; daftar = []; aktif = -1; hasil.hidden = true;
    tambah(item);
  }

  function cariKe(q) {
    var ke = ++permintaanKe;
    fetch(cfg.urlCari + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
      .then(function (data) {
        if (ke !== permintaanKe) { return; }
        daftar = data; aktif = pertama(); tampilkan();
        if (!daftar.length) {
          hasil.innerHTML = '';
          hasil.appendChild(el('li', 'kosong', 'Tidak ada barang yang cocok dengan "' + q + '". Tambahkan lewat tautan "barang belum ada".'));
          hasil.hidden = false;
        }
      })
      .catch(function () {
        if (ke !== permintaanKe) { return; }
        daftar = []; hasil.innerHTML = '';
        hasil.appendChild(el('li', 'kosong', 'Gagal memuat hasil. Muat ulang halaman lalu coba lagi.'));
        hasil.hidden = false;
      });
  }

  cari.addEventListener('input', function () {
    var q = cari.value.trim();
    clearTimeout(penunda);
    if (q.length < 2) { daftar = []; hasil.hidden = true; return; }
    penunda = setTimeout(function () { cariKe(q); }, 180);
  });

  cari.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (!daftar.length) { return; }
      e.preventDefault();
      var n = daftar.length;
      aktif = (aktif + (e.key === 'ArrowDown' ? 1 : -1) + n) % n;
      tampilkan();
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (aktif >= 0) { pilih(aktif); }
    } else if (e.key === 'Escape') {
      daftar = []; hasil.hidden = true;
    }
  });
  cari.addEventListener('blur', function () { setTimeout(function () { hasil.hidden = true; }, 120); });
  cari.addEventListener('focus', function () { if (daftar.length) { hasil.hidden = false; } });

  form.addEventListener('submit', function (e) {
    if (!tbody.children.length) {
      e.preventDefault();
      alert('Pilih minimal satu barang dulu.');
      cari.focus();
      return;
    }
    if (tombolSimpan) { tombolSimpan.disabled = true; tombolSimpan.textContent = 'Menyimpan...'; }
  });

  (cfg.awal || []).forEach(function (a) {
    tambah({ id: a.id, kode: a.kode, nama: a.nama, satuan: a.satuan, stok: a.stok || 0, aktif: a.aktif, opsi: a.opsi }, a);
  });
  perbarui();
  cari.focus();
})();
