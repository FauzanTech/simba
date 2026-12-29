/* Layar Barang Keluar: cari barang -> pilih -> isi jumlah -> terbitkan nota. Tanpa pustaka luar. */
(function () {
  'use strict';

  var cfg = window.SIMBA_KELUAR || {};
  var maks = cfg.maks || 15;
  var cari = document.getElementById('cari');
  var hasil = document.getElementById('hasil');
  var tbody = document.getElementById('baris-nota');
  var kosong = document.getElementById('baris-kosong');
  var info = document.getElementById('info-baris');
  var form = document.getElementById('form-keluar');
  var tombolSimpan = document.getElementById('tombol-simpan');
  var pegawai = document.getElementById('pegawai');
  var unit = document.getElementById('unit-kerja');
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
  function angka(n) { return Number(n).toLocaleString('id-ID'); }

  function perbarui() {
    var baris = tbody.children;
    for (var i = 0; i < baris.length; i++) {
      baris[i].querySelector('.no').textContent = String(i + 1);
    }
    info.textContent = String(baris.length);
    kosong.hidden = baris.length > 0;
  }

  function cek(inp, stok) {
    var v = parseInt(inp.value, 10);
    var pesan = '';
    if (isNaN(v) || v < 1) { pesan = 'Jumlah minimal 1.'; }
    else if (v > stok) { pesan = 'Melebihi stok (' + angka(stok) + ').'; }
    inp.setCustomValidity(pesan);
    inp.title = pesan;
    inp.classList.toggle('salah', pesan !== '');
  }

  function tambah(item, jumlah, ket) {
    if (dipilih[item.id]) {
      var lama = dipilih[item.id].querySelector('input.jml');
      lama.focus(); lama.select();
      return;
    }
    if (Object.keys(dipilih).length >= maks) {
      alert('Satu nota maksimal ' + maks + ' baris. Terbitkan nota ini dulu, lalu buat nota berikutnya.');
      return;
    }
    var i = indeks++;
    var tr = el('tr');

    tr.appendChild(el('td', 'no', ''));

    var tdNama = el('td', null, item.nama);
    var hid = el('input'); hid.type = 'hidden'; hid.name = 'baris[' + i + '][barang_id]'; hid.value = String(item.id);
    tdNama.appendChild(hid);
    tr.appendChild(tdNama);

    tr.appendChild(el('td', 'r', angka(item.stok)));

    var tdJml = el('td', 'c');
    var inp = el('input', 'jml');
    inp.type = 'number'; inp.name = 'baris[' + i + '][jumlah]'; inp.min = '1'; inp.max = String(item.stok);
    inp.step = '1'; inp.value = String(jumlah || 1); inp.required = true; inp.style.width = '90px';
    inp.setAttribute('inputmode', 'numeric');
    inp.addEventListener('input', function () { cek(inp, item.stok); });
    inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); cari.focus(); } });
    tdJml.appendChild(inp);
    tr.appendChild(tdJml);

    tr.appendChild(el('td', null, item.satuan));

    var tdKet = el('td');
    var k = el('input');
    k.type = 'text'; k.name = 'baris[' + i + '][keterangan]'; k.maxLength = 255; k.value = ket || '';
    k.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); cari.focus(); } });
    tdKet.appendChild(k);
    tr.appendChild(tdKet);

    var tdHapus = el('td');
    var hapus = el('button', 'btn btn-danger btn-kecil', 'Hapus');
    hapus.type = 'button';
    hapus.addEventListener('click', function () {
      delete dipilih[item.id];
      tr.remove();
      perbarui();
      cari.focus();
    });
    tdHapus.appendChild(hapus);
    tr.appendChild(tdHapus);

    tbody.appendChild(tr);
    dipilih[item.id] = tr;
    cek(inp, item.stok);
    perbarui();
    inp.focus(); inp.select();
  }

  function pertamaTersedia() {
    for (var i = 0; i < daftar.length; i++) { if (daftar[i].stok > 0) { return i; } }
    return -1;
  }

  function tampilkan() {
    hasil.innerHTML = '';
    if (!daftar.length) { hasil.hidden = true; return; }
    daftar.forEach(function (item, idx) {
      var kelas = (item.stok <= 0 ? 'kosong ' : '') + (idx === aktif ? 'sorot' : '');
      var li = el('li', kelas);
      li.appendChild(el('span', 'nama', item.nama));
      li.appendChild(el('span', 'meta', item.stok > 0 ? ('stok ' + angka(item.stok) + ' ' + item.satuan) : 'stok habis'));
      if (item.stok > 0) {
        li.addEventListener('mousedown', function (e) { e.preventDefault(); pilih(idx); });
      }
      hasil.appendChild(li);
    });
    hasil.hidden = false;
  }

  function pilih(idx) {
    var item = daftar[idx];
    if (!item || item.stok <= 0) { return; }
    cari.value = ''; daftar = []; aktif = -1; hasil.hidden = true;
    tambah(item, 1, '');
  }

  function cariKe(q) {
    var ke = ++permintaanKe;
    fetch(cfg.urlCari + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
      .then(function (data) {
        if (ke !== permintaanKe) { return; }
        daftar = data; aktif = pertamaTersedia(); tampilkan();
        if (!daftar.length) {
          hasil.innerHTML = '';
          hasil.appendChild(el('li', 'kosong', 'Tidak ada barang aktif yang cocok dengan "' + q + '".'));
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
      var arah = e.key === 'ArrowDown' ? 1 : -1;
      var n = daftar.length;
      var i = aktif;
      for (var langkah = 0; langkah < n; langkah++) {
        i = (i + arah + n) % n;
        if (daftar[i].stok > 0) { aktif = i; break; }
      }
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

  if (pegawai && unit) {
    pegawai.addEventListener('change', function () {
      var o = pegawai.options[pegawai.selectedIndex];
      unit.value = (o && o.getAttribute('data-unit')) || '';
    });
  }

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
    tambah({ id: a.id, nama: a.nama, satuan: a.satuan, stok: a.stok }, a.jumlah, a.keterangan);
  });
  perbarui();
  cari.focus();
})();
