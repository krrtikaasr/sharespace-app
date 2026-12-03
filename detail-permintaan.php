<?php
session_start();
require_once __DIR__ . '/config/pdo.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$userId = current_user_id();
$id     = (int)($_GET['id'] ?? $_POST['request_id'] ?? 0);

/* ---------- Batalkan permintaan (hanya yang masih menunggu) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'batal') {
    if (!$userId) { header('Location: masuk.php'); exit; }
    csrf_check();
    if ($pdo) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT r.id, d.nama_barang, d.user_id AS id_pemilik
                   FROM requests r JOIN donations d ON d.id = r.donation_id
                  WHERE r.id = ? AND r.requester_id = ? AND r.status = 'menunggu' FOR UPDATE"
            );
            $stmt->execute([$id, $userId]);
            $req = $stmt->fetch();
            if ($req) {
                // Hapus agar peminta bisa mengajukan lagi nanti (satu orang satu permintaan per barang)
                $pdo->prepare('DELETE FROM requests WHERE id = ?')->execute([$id]);
                $nm = $pdo->prepare('SELECT nama FROM users WHERE id = ?');
                $nm->execute([$userId]);
                tambah_notifikasi($pdo, (int)$req['id_pemilik'], ($nm->fetchColumn() ?: 'Seseorang') . ' membatalkan permintaan ' . $req['nama_barang'], null, 'status-donasi.php');
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($ex->getMessage());
        }
    }
    header('Location: status-pengguna.php?batal=1');
    exit;
}

/* ---------- Data tampilan ---------- */
$r = null; $dbError = null;
if ($pdo && $userId && $id) {
    try {
        $stmt = $pdo->prepare(
            "SELECT r.id, r.donation_id, r.status AS status_req, r.jarak_km, r.pesan, r.created_at,
                    d.nama_barang, d.jumlah, d.foto, d.status AS status_donasi,
                    u.id AS id_pemilik, u.nama AS nama_pemilik
               FROM requests r
               JOIN donations d ON d.id = r.donation_id
               JOIN users u     ON u.id = d.user_id
              WHERE r.id = ? AND r.requester_id = ?"
        );
        $stmt->execute([$id, $userId]);
        $r = $stmt->fetch() ?: null;
    } catch (Throwable $ex) { $dbError = $ex->getMessage(); }
}

$st = $r['status_req'] ?? 'menunggu';
// Langkah stepper: 1 diajukan, 2 verifikasi pemilik, 3 penjemputan
$langkah2 = $st === 'diterima' ? 'selesai' : ($st === 'ditolak' ? 'gagal' : 'berjalan');
$langkah3 = $st === 'diterima' ? 'berjalan' : 'menunggu';

$judulHalaman = 'Detail Permintaan';
$subjudul     = 'Aktivitas  ›  Sebagai Peminta  ›  ' . ($r['nama_barang'] ?? 'Detail');
$kembaliHref  = 'status-pengguna.php';
$navAktif     = 'aktivitas';
include __DIR__ . '/includes/header.php';
?>

<?php if ($dbError): ?>
    <div class="mb-4 p-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700">Database bermasalah: <?= e($dbError) ?></div>
<?php endif; ?>

<?php if (!$r): ?>
    <p class="text-xs text-slate-400 text-center py-16">Permintaan tidak ditemukan.</p>
<?php else: ?>
<div class="lg:grid lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-8 lg:items-start">

    <div class="min-w-0 space-y-4 lg:space-y-6">
        <!-- Kartu barang + status -->
        <div class="bg-white border border-slate-300 lg:border-slate-200 rounded-[20px] lg:rounded-3xl overflow-hidden">
            <div class="p-3 lg:p-7 flex items-center gap-3.5 lg:gap-5 border-b border-slate-200">
                <?= foto_atau_placeholder($r['foto'], $r['nama_barang'], 'w-[62px] h-[62px] lg:w-24 lg:h-24 rounded-xl lg:rounded-2xl shrink-0') ?>
                <div class="min-w-0">
                    <h2 class="font-bold text-sm lg:text-2xl lg:font-extrabold truncate"><?= e($r['nama_barang']) ?></h2>
                    <p class="text-[11px] lg:text-sm text-slate-400 lg:text-slate-500 mt-0.5 lg:mt-1"><?= (int)$r['jumlah'] ?> unit • diajukan <?= e(waktu_relatif($r['created_at'])) ?></p>
                    <div class="mt-1.5 lg:mt-2.5"><?= badge_permintaan($st) ?></div>
                </div>
            </div>

            <!-- Stepper -->
            <?php
            $langkah = [['Diajukan', 'selesai'], ['Verifikasi pemilik', $langkah2], ['Penjemputan', $langkah3]];
            ?>
            <div class="grid grid-cols-3 px-3 lg:px-7 pt-6 text-center text-[11px] lg:text-[13px]">
                <?php foreach ($langkah as $i => [$nama, $status]): ?>
                    <div class="relative">
                        <?php if ($i < 2): ?>
                            <span class="absolute top-4 left-1/2 w-full h-[3px] rounded <?= $status === 'selesai' && $langkah[$i + 1][1] !== 'menunggu' ? 'bg-[#059669]' : 'bg-slate-300' ?>"></span>
                        <?php endif; ?>
                        <?php if ($status === 'selesai'): ?>
                            <span class="relative z-10 mx-auto w-8 h-8 rounded-full bg-[#059669] text-white flex items-center justify-center"><?= icon('check', 'w-4 h-4') ?></span>
                            <p class="mt-2.5 font-semibold text-[#059669]"><?= e($nama) ?></p>
                        <?php elseif ($status === 'gagal'): ?>
                            <span class="relative z-10 mx-auto w-8 h-8 rounded-full bg-[#B91C1C] text-white flex items-center justify-center"><?= icon('x', 'w-4 h-4') ?></span>
                            <p class="mt-2.5 font-semibold text-[#B91C1C]">Ditolak</p>
                        <?php elseif ($status === 'berjalan'): ?>
                            <span class="relative z-10 mx-auto w-8 h-8 rounded-full bg-[#2563EB] ring-4 ring-blue-100 text-white font-bold text-sm flex items-center justify-center"><?= $i + 1 ?></span>
                            <p class="mt-2.5 font-bold text-[#2563EB]"><?= e($nama) ?></p>
                        <?php else: ?>
                            <span class="relative z-10 mx-auto w-8 h-8 rounded-full bg-white border-2 border-slate-300 text-slate-400 font-bold text-sm flex items-center justify-center"><?= $i + 1 ?></span>
                            <p class="mt-2.5 font-medium text-slate-400"><?= e($nama) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Keterangan status + aksi -->
            <div class="p-3.5 lg:p-7">
                <?php if ($st === 'menunggu'): ?>
                    <div class="p-4 rounded-2xl bg-[#FEF3C7] text-[#92400E] text-xs lg:text-sm leading-relaxed">
                        <p class="font-bold">Menunggu verifikasi pemilik</p>
                        <p class="mt-0.5">Pemilik sedang meninjau permintaanmu. Kamu akan mendapat notifikasi setelah ada keputusan.</p>
                    </div>
                    <button type="button" id="btnBatal" class="mt-4 w-full flex items-center justify-center gap-2 py-3 lg:py-3.5 rounded-xl lg:rounded-2xl bg-[#FECACA] text-[#B91C1C] text-sm lg:text-base font-semibold hover:bg-[#FCA5A5] active:scale-[0.98] transition">
                        <?= icon('x', 'w-4 h-4 lg:w-5 lg:h-5') ?> Batalkan Permintaan
                    </button>
                <?php elseif ($st === 'diterima'): ?>
                    <div class="p-4 rounded-2xl bg-[#D1FAE5] text-[#065F46] text-xs lg:text-sm leading-relaxed">
                        <p class="font-bold">Permintaanmu diterima!</p>
                        <p class="mt-0.5">Pemilik akan mengatur jadwal penjemputan. Cek notifikasi untuk informasi berikutnya.</p>
                    </div>
                <?php else: ?>
                    <div class="p-4 rounded-2xl bg-[#FEE2E2] text-[#991B1B] text-xs lg:text-sm leading-relaxed">
                        <p class="font-bold">Permintaan ditolak</p>
                        <p class="mt-0.5">Jangan menyerah, masih banyak barang lain yang bisa kamu minta.</p>
                    </div>
                    <a href="dashboard.php" class="mt-4 w-full flex items-center justify-center gap-2 py-3 lg:py-3.5 rounded-xl lg:rounded-2xl bg-[#2563EB] text-white text-sm lg:text-base font-semibold hover:bg-blue-700 transition">
                        <?= icon('compass', 'w-4 h-4 lg:w-5 lg:h-5') ?> Cari Barang Lain
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Pesan yang kukirim -->
        <?php if ($r['pesan']): ?>
            <div class="bg-white border border-slate-200 rounded-[20px] lg:rounded-3xl p-4 lg:p-6">
                <h3 class="font-bold text-sm lg:text-base mb-2">Pesan yang kamu kirim</h3>
                <p class="text-xs lg:text-sm text-slate-600 leading-relaxed"><?= nl2br(e($r['pesan'])) ?></p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Info pemilik -->
    <aside class="mt-4 lg:mt-0 space-y-4 lg:space-y-6">
        <div class="bg-white border border-slate-200 rounded-[20px] lg:rounded-3xl p-4 lg:p-6">
            <h3 class="font-bold text-sm lg:text-base mb-4">Pemilik barang</h3>
            <div class="flex items-center gap-3.5">
                <span class="w-12 h-12 rounded-full flex items-center justify-center text-sm font-bold <?= warna_avatar((int)$r['id_pemilik']) ?>"><?= e(inisial($r['nama_pemilik'])) ?></span>
                <div class="min-w-0">
                    <p class="font-bold text-sm lg:text-base truncate"><?= e($r['nama_pemilik']) ?></p>
                    <p class="text-xs text-slate-500 flex items-center gap-1 mt-0.5"><?= icon('map-pin', 'w-3.5 h-3.5') ?><?= e(format_jarak($r['jarak_km'])) ?> dari kamu</p>
                </div>
            </div>
        </div>
        <?php include __DIR__ . '/includes/banner.php'; ?>
    </aside>
</div>

<!-- Konfirmasi batal -->
<div id="modalBatal" class="fixed inset-0 z-50 hidden items-end lg:items-center justify-center">
    <div id="modalOverlay" class="absolute inset-0 bg-slate-900/40"></div>
    <form method="post" action="detail-permintaan.php" class="relative w-full max-w-sm bg-white rounded-t-3xl lg:rounded-3xl p-6">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="aksi" value="batal">
        <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
        <h3 class="font-bold text-base">Batalkan permintaan?</h3>
        <p class="text-sm text-slate-500 mt-1.5">Permintaan untuk <?= e($r['nama_barang']) ?> akan dihapus. Kamu bisa mengajukannya lagi nanti.</p>
        <div class="flex gap-3 mt-5">
            <button type="button" id="btnTutup" class="flex-1 py-3 rounded-xl bg-slate-100 text-slate-700 text-sm font-semibold hover:bg-slate-200 transition">Kembali</button>
            <button type="submit" class="flex-1 py-3 rounded-xl bg-[#B91C1C] text-white text-sm font-semibold hover:bg-red-800 transition">Ya, batalkan</button>
        </div>
    </form>
</div>
<?php endif; ?>

<?php
$skripHalaman = '<script>
(function () {
    var modal = document.getElementById("modalBatal");
    if (!modal) return;
    function buka() { modal.classList.remove("hidden"); modal.classList.add("flex"); }
    function tutup() { modal.classList.add("hidden"); modal.classList.remove("flex"); }
    var b = document.getElementById("btnBatal"); if (b) b.addEventListener("click", buka);
    document.getElementById("btnTutup").addEventListener("click", tutup);
    document.getElementById("modalOverlay").addEventListener("click", tutup);
})();
</script>';
include __DIR__ . '/includes/footer.php';
