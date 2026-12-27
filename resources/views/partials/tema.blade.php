{{-- Dijalankan sebelum halaman digambar supaya tidak berkedip terang saat mode gelap atau menu tertutup sudah dipilih. --}}
<meta name="color-scheme" content="light dark">
<script>
(function (akar) {
    var tema = null, menu = null;
    try { tema = localStorage.getItem('simba-tema'); menu = localStorage.getItem('simba-menu'); } catch (e) { /* penyimpanan diblokir: pakai bawaan */ }
    if (tema !== 'gelap' && tema !== 'terang') { tema = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'gelap' : 'terang'; }
    akar.dataset.tema = tema;
    akar.dataset.menu = menu === 'tutup' ? 'tutup' : 'buka';
})(document.documentElement);
</script>
