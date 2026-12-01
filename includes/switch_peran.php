<?php
/** Pilihan peran: "Sebagai Pemilik" (status-donasi.php) atau "Sebagai Peminta" (status-pengguna.php).
 *  Isi $peranAktif = 'pemilik' | 'peminta' sebelum include (default: pemilik). */
$peranAktif = $peranAktif ?? 'pemilik';
?>
<div class="flex justify-end mb-4 lg:mb-5">
    <div class="inline-flex p-1 rounded-full bg-white border border-slate-200 text-xs lg:text-[13px] font-semibold">
        <a href="status-donasi.php" class="px-4 py-1.5 rounded-full transition <?= $peranAktif === 'pemilik' ? 'bg-[#2563EB] text-white' : 'text-slate-500 hover:text-slate-800' ?>">Sebagai Pemilik</a>
        <a href="status-pengguna.php" class="px-4 py-1.5 rounded-full transition <?= $peranAktif === 'peminta' ? 'bg-[#2563EB] text-white' : 'text-slate-500 hover:text-slate-800' ?>">Sebagai Peminta</a>
    </div>
</div>
