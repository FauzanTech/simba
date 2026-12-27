(function () {
  // PRD: transaksi bertanggal mundur boleh, tetapi diberi peringatan (dan terhitung terlambat pada laporan Ketepatan pencatatan).
  document.querySelectorAll('input[type=date][name=tanggal][data-hari-ini]').forEach(function (inp) {
    var kotak = document.createElement('div');
    kotak.className = 'alert alert-peringatan';
    kotak.hidden = true;
    kotak.setAttribute('role', 'status');
    kotak.textContent = 'Tanggal ini bukan hari ini. Transaksi akan dicatat mundur dan dihitung terlambat pada laporan Ketepatan pencatatan.';
    (inp.closest('label') || inp).insertAdjacentElement('afterend', kotak);
    var cek = function () { kotak.hidden = inp.value === '' || inp.value === inp.dataset.hariIni; };
    inp.addEventListener('input', cek);
    inp.addEventListener('change', cek);
    cek();
  });
})();
