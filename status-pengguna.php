<?php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

if (!function_exists('label_tanggal')) {
    function label_tanggal(string $dt): string {
        $hari = date('Y-m-d', strtotime($dt));
        if ($hari === date('Y-m-d')) return 'Hari ini';
        if ($hari === date('Y-m-d', strtotime('-1 day'))) return 'Kemarin';
        return date('d M Y', strtotime($dt));
    }
}

$userId     = current_user_id();
$permintaan = [];   // barang yang SAYA minta dari pemilik lain
$riwayat    = [];   // riwayat aktivitas (dari tabel notifications)
$dbError    = null;

if ($pdo && $userId) {
    try {
        $stmt = $pdo->prepare(
            "SELECT r.id, r.donation_id, r.status AS status_req, r.jarak_km, r.created_at,
                    d.nama_barang, d.jumlah, d.foto,
                    u.id AS id_pemilik, u.nama AS nama_pemilik
               FROM requests r
               JOIN donations d ON d.id = r.donation_id
               JOIN users u     ON u.id = d.user_id
              WHERE r.requester_id = ? ORDER BY r.created_at DESC"
        );
        $stmt->execute([$userId]);
        $permintaan = $stmt->fetchAll();
    } catch (Throwable $ex) {
        $dbError = $ex->getMessage();
    }
    try {
        $stmt = $pdo->prepare('SELECT id, judul, deskripsi, link, dibaca, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 40');
        $stmt->execute([$userId]);
        $riwayat = $stmt->fetchAll();
    } catch (Throwable $ex) { /* tabel notifications belum dibuat */ }
} elseif (!$pdo) {
    $dbError = 'Database belum terhubung. Cek config/database.php.';
}

$nReq      = count($permintaan);
$nPending  = count(array_filter($permintaan, fn($r) => $r['status_req'] === 'menunggu'));
$nVerified = count(array_filter($permintaan, fn($r) => $r['status_req'] === 'diterima'));
$nDitolak  = count(array_filter($permintaan, fn($r) => $r['status_req'] === 'ditolak'));
$nRiwayat  = count($riwayat);

$tabAwal  = (($_GET['tab'] ?? '') === 'riwayat') ? 'riwayat' : 'permintaan';
$aktifReq = ($tabAwal === 'permintaan');

$judulHalaman = 'Status & Riwayat';
$subjudul     = 'Pantau permintaan barang yang kamu ajukan';
$navAktif     = 'aktivitas';
$peranAktif   = 'peminta';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/switch_peran.php';

$chipAktif = 'bg-[#2563EB] text-white border-[#2563EB]';
$chipNon   = 'bg-white text-slate-600 border-slate-200';
?>

<?php if ($dbError): ?>
    <div class="mb-4 p-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700">Database bermasalah: <?= e($dbError) ?></div>
<?php endif; ?>
<?php if (isset($_GET['batal'])): ?>
    <div class="mb-4 p-3 rounded-xl bg-[#D1FAE5] text-[#059669] text-xs lg:text-sm font-semibold">Permintaan berhasil dibatalkan.</div>
<?php endif; ?>

<!-- Tab pil beranimasi (HP) -->
<div class="lg:hidden relative flex p-1 rounded-full border border-slate-400 bg-white mb-5" role="tablist">
    <span id="pillIndikator" class="absolute top-1 bottom-1 left-1 w-[calc(50%-4px)] bg-[#2563EB] rounded-full transition-transform duration-300 ease-out"
          style="transform: translateX(<?= $aktifReq ? '0' : '100%' ?>)"></span>
    <button type="button" data-tab="permintaan" class="tab-m relative z-10 flex-1 py-2.5 rounded-full text-xs font-medium transition-colors duration-300 <?= $aktifReq ? 'text-white' : 'text-slate-900' ?>">Permintaan Saya</button>
    <button type="button" data-tab="riwayat" class="tab-m relative z-10 flex-1 py-2.5 rounded-full text-xs font-medium transition-colors duration-300 <?= $aktifReq ? 'text-slate-900' : 'text-white' ?>">Riwayat</button>
</div>

<!-- Tab garis bawah (desktop) -->
<div class="hidden lg:flex items-end gap-8 border-b border-slate-200 mb-7">
    <?php foreach ([['permintaan', 'Permintaan Saya', $nReq], ['riwayat', 'Riwayat', $nRiwayat]] as [$kode, $label, $jumlah]):
        $a = ($kode === $tabAwal); ?>
        <button type="button" data-tab="<?= $kode ?>" class="tab-d -mb-px pb-3 flex items-center gap-2 text-[15px] border-b-[3px] transition-colors <?= $a ? 'border-[#2563EB] text-[#2563EB] font-bold' : 'border-transparent text-slate-500 font-medium hover:text-slate-800' ?>">
            <?= e($label) ?>
            <span class="tab-badge min-w-[22px] h-[22px] px-1.5 rounded-full text-[11.5px] font-bold flex items-center justify-center <?= $a ? 'bg-blue-100 text-[#2563EB]' : 'bg-slate-100 text-slate-500' ?>"><?= (int)$jumlah ?></span>
        </button>
    <?php endforeach; ?>
</div>

<!-- Ringkasan (desktop, hanya untuk tab Permintaan Saya) -->
<div data-panel="permintaan" class="<?= $aktifReq ? '' : 'hidden' ?>">
    <div class="hidden lg:grid grid-cols-3 gap-6 mb-7">
        <?php foreach ([['Total Permintaan', $nReq, 'package', 'bg-blue-100 text-[#2563EB]'], ['Menunggu Verifikasi', $nPending, 'clock', 'bg-[#FEF3C7] text-[#D97706]'], ['Terverifikasi', $nVerified, 'check', 'bg-[#D1FAE5] text-[#059669]']] as [$lbl, $num, $ikon, $warna]): ?>
            <div class="bg-white border border-slate-200 rounded-3xl p-6 flex items-center gap-5 shadow-[0_3px_0_rgba(15,23,42,0.03)]">
                <span class="w-12 h-12 rounded-2xl flex items-center justify-center <?= $warna ?>"><?= icon($ikon, 'w-6 h-6') ?></span>
                <span>
                    <span class="block text-3xl font-extrabold leading-none"><?= (int)$num ?></span>
                    <span class="block text-[13px] text-slate-500 mt-2 font-medium"><?= e($lbl) ?></span>
                </span>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="lg:grid lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-8 lg:items-start">
    <div class="min-w-0">

        <!-- ===== Panel: Permintaan Saya ===== -->
        <section data-panel="permintaan" class="<?= $aktifReq ? '' : 'hidden' ?>">
            <div data-chips data-aktif="semua" class="flex items-center gap-2 mb-4 lg:mb-6 overflow-x-auto">
                <?php foreach ([['semua', 'Semua', $nReq], ['pending', 'Pending', $nPending], ['verified', 'Verified', $nVerified], ['ditolak', 'Ditolak', $nDitolak]] as $i => [$f, $lbl, $jml]): ?>
                    <button type="button" data-filter="<?= $f ?>" class="chip shrink-0 px-4 h-9 lg:h-10 rounded-full border text-[13px] font-semibold transition <?= $i === 0 ? $chipAktif : $chipNon ?>"><?= e($lbl) ?> <?= (int)$jml ?></button>
                <?php endforeach; ?>
                <span class="ml-auto hidden lg:inline text-[13px] font-medium text-slate-500">Urutkan: Terbaru</span>
            </div>

            <div class="lg:bg-white lg:border lg:border-slate-200 lg:rounded-3xl lg:overflow-hidden">
                <div class="hidden lg:grid grid-cols-[minmax(0,2fr)_minmax(0,1.6fr)_96px_112px_24px] gap-4 px-8 py-4 text-[11.5px] font-semibold tracking-wider text-slate-400">
                    <span>BARANG</span><span>PEMILIK</span><span>JARAK</span><span>STATUS</span><span></span>
                </div>
                <div class="space-y-3 lg:space-y-0">
                    <?php foreach ($permintaan as $r): ?>
                        <a href="detail-permintaan.php?id=<?= (int)$r['id'] ?>" data-item data-status="<?= kelompok_permintaan($r['status_req']) ?>"
                           data-cari="<?= e(mb_strtolower($r['nama_barang'] . ' ' . $r['nama_pemilik'])) ?>"
                           class="flex items-center gap-3.5 p-3 bg-white border border-slate-200 rounded-[20px] hover:border-blue-300 transition
                                  lg:grid lg:grid-cols-[minmax(0,2fr)_minmax(0,1.6fr)_96px_112px_24px] lg:gap-4 lg:items-center lg:px-8 lg:py-3.5 lg:rounded-none lg:border-0 lg:border-t lg:border-slate-100 lg:hover:bg-slate-50">
                            <div class="flex items-center gap-3.5 min-w-0">
                                <?= foto_atau_placeholder($r['foto'], $r['nama_barang'], 'w-[62px] h-[62px] rounded-xl shrink-0 lg:w-12 lg:h-12') ?>
                                <div class="min-w-0">
                                    <h3 class="font-bold text-sm lg:text-[15px] truncate"><?= e($r['nama_barang']) ?></h3>
                                    <p class="lg:hidden text-[11px] text-slate-400 mt-0.5 truncate"><?= e($r['nama_pemilik']) ?> • <?= e(format_jarak($r['jarak_km'])) ?> dari anda</p>
                                    <div class="lg:hidden mt-1.5"><?= badge_permintaan($r['status_req']) ?></div>
                                </div>
                            </div>
                            <div class="hidden lg:flex items-center gap-3 min-w-0">
                                <span class="w-8 h-8 rounded-full text-xs font-bold flex items-center justify-center shrink-0 <?= warna_avatar((int)$r['id_pemilik']) ?>"><?= e(inisial($r['nama_pemilik'])) ?></span>
                                <span class="text-sm font-medium text-slate-700 truncate"><?= e($r['nama_pemilik']) ?></span>
                            </div>
                            <div class="hidden lg:flex items-center gap-1.5 text-sm font-semibold text-slate-700"><?= icon('map-pin', 'w-4 h-4 text-slate-500') ?><?= e(format_jarak($r['jarak_km'])) ?></div>
                            <div class="hidden lg:block"><?= badge_permintaan($r['status_req']) ?></div>
                            <div class="hidden lg:block text-slate-300"><?= icon('chev-r', 'w-5 h-5') ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <p data-kosong class="<?= $permintaan ? 'hidden' : '' ?> text-xs text-slate-400 text-center py-10">Belum ada permintaan. Jelajahi barang dan ajukan permintaan pertamamu.</p>
        </section>

        <!-- ===== Panel: Riwayat ===== -->
        <section data-panel="riwayat" class="<?= $aktifReq ? 'hidden' : '' ?>">
            <div class="lg:bg-white lg:border lg:border-slate-200 lg:rounded-3xl lg:p-7">
                <?php $labelTerakhir = null; foreach ($riwayat as $n): $lb = label_tanggal($n['created_at']); ?>
                    <?php if ($lb !== $labelTerakhir): $labelTerakhir = $lb; ?>
                        <h3 data-judul-tanggal class="text-[11.5px] font-semibold tracking-wider text-slate-400 uppercase mt-5 first:mt-0 mb-3"><?= e($lb) ?></h3>
                    <?php endif; ?>
                    <?php $tag = $n['link'] ? 'a' : 'div'; ?>
                    <<?= $tag ?> <?= $n['link'] ? 'href="' . e($n['link']) . '"' : '' ?> data-item data-status="semua" data-cari="<?= e(mb_strtolower($n['judul'] . ' ' . ($n['deskripsi'] ?? ''))) ?>"
                        class="flex gap-3.5 p-3 lg:p-4 mb-2.5 bg-white lg:bg-slate-50 border border-slate-200 lg:border-transparent rounded-2xl hover:border-blue-300 transition">
                        <span class="w-10 h-10 shrink-0 rounded-full flex items-center justify-center <?= $n['dibaca'] ? 'bg-slate-100 text-slate-400' : 'bg-blue-100 text-[#2563EB]' ?>"><?= icon('msg', 'w-5 h-5') ?></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[13.5px] font-bold text-slate-900"><?= e($n['judul']) ?></span>
                            <?php if ($n['deskripsi']): ?><span class="block text-xs text-slate-500 mt-0.5"><?= e($n['deskripsi']) ?></span><?php endif; ?>
                            <span class="block text-[11px] text-slate-400 mt-1"><?= e(waktu_relatif($n['created_at'])) ?></span>
                        </span>
                        <?php if (!$n['dibaca']): ?><span class="w-2 h-2 mt-2 rounded-full bg-[#2563EB] shrink-0"></span><?php endif; ?>
                    </<?= $tag ?>>
                <?php endforeach; ?>
            </div>
            <p data-kosong class="<?= $riwayat ? 'hidden' : '' ?> text-xs text-slate-400 text-center py-10">Belum ada riwayat aktivitas.</p>
        </section>

        <div class="lg:hidden mt-5"><?php include __DIR__ . '/includes/banner.php'; ?></div>
    </div>

    <!-- Kolom kanan (desktop) -->
    <aside class="hidden lg:block space-y-6">
        <?php include __DIR__ . '/includes/banner.php'; ?>
        <div class="bg-white border border-slate-200 rounded-3xl p-6">
            <h3 class="font-bold text-base mb-4">Aktivitas Terbaru</h3>
            <?php if (!$notifList): ?><p class="text-xs text-slate-400 py-4">Belum ada aktivitas.</p><?php endif; ?>
            <?php foreach (array_slice($notifList, 0, 3) as $i => $n2): ?>
                <div class="flex gap-3 <?= $i < 2 ? 'pb-5' : '' ?> relative">
                    <?php if ($i < 2): ?><span class="absolute left-[5px] top-4 bottom-0 w-0.5 bg-slate-100"></span><?php endif; ?>
                    <span class="w-3 h-3 mt-1 rounded-full shrink-0 relative z-10 <?= $n2['dibaca'] ? 'bg-slate-300' : 'bg-[#2563EB]' ?>"></span>
                    <div class="min-w-0">
                        <p class="text-[13px] font-semibold text-slate-800"><?= e($n2['judul']) ?></p>
                        <p class="text-xs text-slate-400 mt-0.5"><?= e(waktu_relatif($n2['created_at'])) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </aside>
</div>

<?php
$skripHalaman = <<<'JS'
<script>
(function () {
    var CHIP_AKTIF = ['bg-[#2563EB]', 'text-white', 'border-[#2563EB]'];
    var CHIP_NON   = ['bg-white', 'text-slate-600', 'border-slate-200'];
    var TAB_AKTIF  = ['border-[#2563EB]', 'text-[#2563EB]', 'font-bold'];
    var TAB_NON    = ['border-transparent', 'text-slate-500', 'font-medium'];
    var BADGE_AKTIF = ['bg-blue-100', 'text-[#2563EB]'];
    var BADGE_NON   = ['bg-slate-100', 'text-slate-500'];

    function setKelas(el, aktif, on, off) {
        on.forEach(function (c) { el.classList.toggle(c, aktif); });
        off.forEach(function (c) { el.classList.toggle(c, !aktif); });
    }

    function terapkanFilter(panel) {
        var chips = panel.querySelector('[data-chips]');
        var f = chips ? chips.getAttribute('data-aktif') : 'semua';
        var input = document.getElementById('cariBarang');
        var q = input ? input.value.trim().toLowerCase() : '';
        var tampil = 0;
        panel.querySelectorAll('[data-item]').forEach(function (el) {
            var ok = (f === 'semua' || el.dataset.status === f) && (q === '' || el.dataset.cari.indexOf(q) !== -1);
            el.style.display = ok ? '' : 'none';
            if (ok) tampil++;
        });
        var kosong = panel.querySelector('[data-kosong]');
        if (kosong) kosong.classList.toggle('hidden', tampil > 0);
    }

    function pilihTab(nama) {
        document.querySelectorAll('[data-panel]').forEach(function (el) { el.classList.toggle('hidden', el.dataset.panel !== nama); });
        var ind = document.getElementById('pillIndikator');
        if (ind) ind.style.transform = nama === 'permintaan' ? 'translateX(0)' : 'translateX(100%)';
        document.querySelectorAll('.tab-m').forEach(function (b) {
            var a = b.dataset.tab === nama;
            b.classList.toggle('text-white', a); b.classList.toggle('text-slate-900', !a);
        });
        document.querySelectorAll('.tab-d').forEach(function (b) {
            var a = b.dataset.tab === nama;
            setKelas(b, a, TAB_AKTIF, TAB_NON);
            setKelas(b.querySelector('.tab-badge'), a, BADGE_AKTIF, BADGE_NON);
        });
    }

    document.querySelectorAll('[data-tab]').forEach(function (b) {
        b.addEventListener('click', function () { pilihTab(b.dataset.tab); });
    });

    document.querySelectorAll('[data-chips]').forEach(function (c) {
        c.addEventListener('click', function (e) {
            var b = e.target.closest('[data-filter]');
            if (!b) return;
            c.setAttribute('data-aktif', b.dataset.filter);
            c.querySelectorAll('[data-filter]').forEach(function (x) { setKelas(x, x === b, CHIP_AKTIF, CHIP_NON); });
            terapkanFilter(c.closest('section'));
        });
    });

    var cari = document.getElementById('cariBarang');
    if (cari) cari.addEventListener('input', function () {
        document.querySelectorAll('section[data-panel]').forEach(terapkanFilter);
    });
})();
</script>
JS;
include __DIR__ . '/includes/footer.php';
