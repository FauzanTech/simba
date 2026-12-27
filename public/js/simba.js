/* Mode gelap, menu samping yang bisa ditutup (desktop), dan tombol Menu (layar kecil). */
(function () {
  'use strict';

  var akar = document.documentElement;
  function simpan(kunci, nilai) { try { localStorage.setItem(kunci, nilai); } catch (e) { /* tetap berlaku di halaman ini */ } }
  function dengar(pemilih, fungsi) { document.querySelectorAll(pemilih).forEach(function (t) { t.addEventListener('click', fungsi); }); }

  // Mode gelap. Label menyebut mode yang akan dituju.
  function pasangTema(tema) {
    akar.dataset.tema = tema;
    var label = tema === 'gelap' ? 'Mode terang' : 'Mode gelap';
    document.querySelectorAll('.tombol-tema').forEach(function (t) {
      t.querySelector('.teks').textContent = label;
      t.title = label;
    });
  }
  pasangTema(akar.dataset.tema === 'gelap' ? 'gelap' : 'terang');
  dengar('.tombol-tema', function () {
    var baru = akar.dataset.tema === 'gelap' ? 'terang' : 'gelap';
    pasangTema(baru);
    simpan('simba-tema', baru);
  });

  // Menu samping pada desktop: terbuka penuh atau tinggal ikon.
  var lipat = document.querySelector('.tombol-lipat');
  function pasangMenu(keadaan) {
    akar.dataset.menu = keadaan;
    if (!lipat) { return; }
    var tutup = keadaan === 'tutup';
    lipat.title = tutup ? 'Buka menu samping' : 'Tutup menu samping';
    lipat.setAttribute('aria-label', lipat.title);
    lipat.setAttribute('aria-expanded', String(!tutup));
  }
  pasangMenu(akar.dataset.menu === 'tutup' ? 'tutup' : 'buka');
  dengar('.tombol-lipat', function () {
    var baru = akar.dataset.menu === 'tutup' ? 'buka' : 'tutup';
    pasangMenu(baru);
    simpan('simba-menu', baru);
  });

  // Tab lain ikut berubah.
  window.addEventListener('storage', function (e) {
    if (e.key === 'simba-tema' && (e.newValue === 'gelap' || e.newValue === 'terang')) { pasangTema(e.newValue); }
    if (e.key === 'simba-menu' && (e.newValue === 'buka' || e.newValue === 'tutup')) { pasangMenu(e.newValue); }
  });

  // Tombol Menu pada layar kecil.
  var side = document.getElementById('menu-samping');
  var tombol = side && side.querySelector('.tombol-menu');
  if (!tombol) { return; }
  function atur(buka) {
    side.classList.toggle('buka', buka);
    tombol.setAttribute('aria-expanded', String(buka));
  }
  tombol.addEventListener('click', function () { atur(!side.classList.contains('buka')); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && side.classList.contains('buka')) { atur(false); tombol.focus(); }
  });
})();
