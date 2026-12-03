<?php
require_once __DIR__ . '/config/pdo.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$userId   = current_user_id();
$donasiId = (int) ($_GET['id'] ?? $_POST['donasi_id'] ?? 0);

// Pastikan variabel koneksi PDO tersedia ($pdo atau $db)
$pdoConn = ($pdo ?? null) instanceof PDO ? $pdo : (($db ?? null) instanceof PDO ? $db : null);

/* ---------- Proses Tolak / Terima (dipanggil lewat fetch POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $aksi      = $_POST['aksi'] ?? '';
    $requestId = (int) ($_POST['request_id'] ?? 0);
    $sumber    = $_POST['sumber'] ?? 'permintaan';
    $ok        = false;

    $tokenOk = hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '');
    if ($pdoConn && $userId && $tokenOk && in_array($aksi, ['tolak', 'terima'], true)) {
        try {
            $pdoConn->beginTransaction();

            $stmt = $pdoConn->prepare('SELECT id, nama_barang FROM items WHERE id = ? AND user_id = ?');
            $stmt->execute([$donasiId, $userId]);
            $don = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$don) {
                $stmt = $pdoConn->prepare('SELECT id, nama_barang FROM donations WHERE id = ? AND user_id = ?');
                $stmt->execute([$donasiId, $userId]);
                $don = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            if ($don) {
                $requesterId = 0;

                if ($sumber === 'requests') {
                    $stmt = $pdoConn->prepare("SELECT requester_id FROM requests WHERE id = ? AND donation_id = ? FOR UPDATE");
                    $stmt->execute([$requestId, $donasiId]);
                    $requesterId = (int) $stmt->fetchColumn();

                    if ($requesterId > 0) {
                        $statusReq = $aksi === 'tolak' ? 'ditolak' : 'diterima';
                        $pdoConn->prepare('UPDATE requests SET status = ? WHERE id = ?')->execute([$statusReq, $requestId]);
                    }
                } else {
                    $stmt = $pdoConn->prepare("SELECT id_penerima FROM permintaan WHERE id_permintaan = ? AND id_barang = ? FOR UPDATE");
                    $stmt->execute([$requestId, $donasiId]);
                    $requesterId = (int) $stmt->fetchColumn();
                }

                if ($requesterId > 0) {
                    // Perbarui tabel utama (permintaan & items)
                    $statusPermintaan = $aksi === 'tolak' ? 'Ditolak' : 'Disetujui';
                    $pdoConn->prepare("UPDATE permintaan SET status_verifikasi = ? WHERE id_barang = ? AND id_penerima = ?")
                            ->execute([$statusPermintaan, $donasiId, $requesterId]);

                    // Sinkronkan juga ke tabel requests jika ada
                    $statusReq = $aksi === 'tolak' ? 'ditolak' : 'diterima';
                    $pdoConn->prepare("UPDATE requests SET status = ? WHERE donation_id = ? AND requester_id = ?")
                            ->execute([$statusReq, $donasiId, $requesterId]);

                    if ($aksi === 'terima') {
                        $pdoConn->prepare("UPDATE donations SET status = 'atur_jadwal' WHERE id = ?")->execute([$donasiId]);
                        $pdoConn->prepare("UPDATE items SET status = 'habis' WHERE id = ?")->execute([$donasiId]);
                    }

                    tambah_notifikasi(
                        $pdoConn,
                        $requesterId,
                        'Permintaan ' . $don['nama_barang'] . ($aksi === 'terima' ? ' disetujui!' : ' ditolak'),
                        $aksi === 'terima' ? 'Pemilik menyetujui permintaanmu. Silakan lanjutkan pengambilan.' : 'Permintaanmu belum dapat disetujui.',
                        'status-donasi.php?tab=permintaan'
                    );

                    $pdoConn->commit();
                    $ok = true;
                } else {
                    $pdoConn->rollBack();
                }
            } else {
                $pdoConn->rollBack();
            }
        } catch (Throwable $ex) {
            if ($pdoConn->inTransaction()) $pdoConn->rollBack();
            error_log($ex->getMessage());
        }
    }

    echo json_encode([
        'ok'       => $ok,
        'redirect' => 'status-donasi.php?tab=donasi',
    ]);
    exit;
}

/* ---------- Data tampilan ---------- */
$donasi        = null;
$pemohon       = [];
$daftarSamping = [];
$dbError       = null;

if ($pdoConn && $userId) {
    try {
        $stList = $pdoConn->prepare('SELECT id, nama_barang, jumlah, foto, status, created_at FROM items WHERE user_id = ? ORDER BY created_at DESC, id DESC');
        $stList->execute([$userId]);
        $daftarSamping = $stList->fetchAll(PDO::FETCH_ASSOC);

        if ($donasiId > 0) {
            $stmt = $pdoConn->prepare('SELECT id, nama_barang, jumlah, foto, status, created_at FROM items WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$donasiId, $userId]);
            $donasi = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

            if (!$donasi) {
                $stmt = $pdoConn->prepare('SELECT id, nama_barang, jumlah, foto, status, created_at FROM donations WHERE id = ? AND user_id = ? LIMIT 1');
                $stmt->execute([$donasiId, $userId]);
                $donasi = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            if ($donasi) {
                $stmt = $pdoConn->prepare(
                    "SELECT p.id_permintaan AS id, p.catatan AS pesan, u.id AS id_user, u.nama, 'permintaan' AS sumber
                       FROM permintaan p
                       JOIN users u ON u.id = p.id_penerima
                      WHERE p.id_barang = ? AND LOWER(p.status_verifikasi) IN ('pending', 'menunggu')
                      ORDER BY p.tanggal_pengajuan ASC"
                );
                $stmt->execute([$donasiId]);
                $pemohon = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($pemohon)) {
                    $stmt = $pdoConn->prepare(
                        "SELECT r.id, r.pesan, u.id AS id_user, u.nama, 'requests' AS sumber
                           FROM requests r
                           JOIN users u ON u.id = r.requester_id
                          WHERE r.donation_id = ? AND r.status = 'menunggu'
                          ORDER BY r.created_at ASC"
                    );
                    $stmt->execute([$donasiId]);
                    $pemohon = $stmt->fetchAll(PDO::FETCH_ASSOC);
                }
            }
        }
    } catch (Throwable $ex) {
        $dbError = $ex->getMessage();
    }
}

$judulHalaman = 'Status & Riwayat';
$subjudul     = 'Aktivitas  ›  Donasi Saya  ›  ' . ($donasi['nama_barang'] ?? 'Detail');
$kembaliHref  = 'status-donasi.php';
$navAktif     = 'aktivitas';
include __DIR__ . '/includes/header.php';
?>

<div id="toast" role="alert" class="fixed top-4 left-1/2 -translate-x-1/2 w-[calc(100%-2rem)] max-w-md z-50 bg-[#FECACA] text-[#B91C1C] rounded-2xl px-4 py-3 shadow-lg flex items-center gap-2.5 text-xs lg:text-sm font-semibold -translate-y-24 opacity-0 transition-all duration-300 pointer-events-none">
    <?= icon('x', 'w-4 h-4 shrink-0') ?><span>Anda menolak permintaan ini!</span>
</div>

<?php if ($dbError): ?>
    <div class="mb-4 p-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700">Database bermasalah: <?= e($dbError) ?></div>
<?php endif; ?>

<div class="lg:flex lg:gap-8 lg:items-start">

    <!-- Daftar Donasi Samping (Desktop) -->
    <?php if (!empty($daftarSamping)): ?>
        <aside class="hidden lg:block w-[320px] shrink-0 space-y-3">
            <div class="flex items-center justify-between px-1">
                <h3 class="text-sm font-bold text-slate-800">Donasi Saya</h3>
                <a href="status-donasi.php?tab=donasi" class="text-xs font-semibold text-[#2554E8] hover:underline">Lihat semua</a>
            </div>
            <div class="space-y-2.5">
                <?php foreach ($daftarSamping as $item):
                    $aktif = ((int) $item['id'] === $donasiId);
                ?>
                    <a href="status-verifikasi.php?id=<?= (int) $item['id'] ?>"
                       class="flex items-center gap-3 p-3 rounded-2xl border transition-all <?= $aktif ? 'bg-white border-[#2554E8] ring-1 ring-[#2554E8] shadow-xs' : 'bg-white border-slate-200 hover:border-slate-300' ?>">
                        <?= foto_atau_placeholder($item['foto'], $item['nama_barang'], 'w-12 h-12 rounded-xl shrink-0') ?>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-bold text-slate-900 truncate"><?= e($item['nama_barang']) ?></p>
                            <p class="text-[11px] text-slate-400 mt-0.5"><?= (int) $item['jumlah'] ?> unit</p>
                            <div class="mt-1"><?= badge_status($item['status']) ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </aside>
    <?php endif; ?>

    <!-- Konten Utama Verifikasi Pemohon -->
    <section class="flex-1 min-w-0">
        <?php if (!$donasi): ?>
            <div class="bg-white border border-slate-200 rounded-3xl p-8 text-center">
                <p class="text-sm font-bold text-slate-800">Data donasi tidak ditemukan.</p>
                <p class="text-xs text-slate-500 mt-1">Barang ini bukan milik akunmu atau sudah dihapus.</p>
                <a href="status-donasi.php?tab=donasi" class="inline-block mt-4 px-4 py-2 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition">
                    Kembali ke Donasi Saya
                </a>
            </div>
        <?php else: ?>
            <div class="bg-white border border-slate-200 rounded-3xl overflow-hidden shadow-2xs">
                <div class="p-4 lg:p-7 flex items-center gap-4 lg:gap-5 border-b border-slate-100">
                    <?= foto_atau_placeholder($donasi['foto'], $donasi['nama_barang'], 'w-16 h-16 lg:w-24 lg:h-24 rounded-2xl shrink-0') ?>
                    <div class="min-w-0">
                        <h2 class="font-bold text-base lg:text-2xl lg:font-extrabold text-slate-900 truncate"><?= e($donasi['nama_barang']) ?></h2>
                        <p class="text-xs lg:text-sm text-slate-500 mt-0.5 lg:mt-1"><?= (int) $donasi['jumlah'] ?> unit • <?= e(waktu_relatif($donasi['created_at'])) ?></p>
                        <div class="mt-2"><?= badge_status($donasi['status']) ?></div>
                    </div>
                </div>

                <div class="p-4 lg:p-7">
                    <div class="flex items-center justify-between mb-4 lg:mb-5">
                        <h3 class="font-bold text-sm lg:text-lg text-slate-900">Verifikasi Pemohon</h3>
                        <span class="inline-flex px-3 py-1 rounded-full bg-slate-100 text-xs font-semibold text-slate-600"><?= count($pemohon) ?> permintaan</span>
                    </div>

                    <?php if (!$pemohon): ?>
                        <div class="rounded-2xl bg-slate-50 border border-slate-100 py-10 px-4 text-center">
                            <p class="text-xs lg:text-sm font-medium text-slate-500">Belum ada permintaan menunggu untuk barang ini.</p>
                        </div>
                    <?php endif; ?>

                    <?php foreach ($pemohon as $pm): ?>
                        <div class="request-item mb-5 last:mb-0" data-request-id="<?= (int) $pm['id'] ?>" data-sumber="<?= e($pm['sumber']) ?>">
                            <div class="border border-slate-200 bg-slate-50/70 rounded-2xl p-4 lg:p-5">
                                <div class="flex gap-3.5 items-start">
                                    <div class="relative shrink-0">
                                        <span class="w-12 h-12 lg:w-14 lg:h-14 rounded-full flex items-center justify-center text-sm lg:text-base font-bold <?= warna_avatar((int) $pm['id_user']) ?>">
                                            <?= e(inisial($pm['nama'])) ?>
                                        </span>
                                        <span class="absolute -bottom-0.5 -right-0.5 w-5 h-5 rounded-full bg-[#2563EB] text-white flex items-center justify-center ring-2 ring-white">
                                            <?= icon('check', 'w-3 h-3') ?>
                                        </span>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="font-bold text-sm lg:text-base text-slate-900"><?= e($pm['nama']) ?></p>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-[#D1FAE5] text-[#059669] text-[11px] font-semibold">
                                                <?= icon('check-circle', 'w-3.5 h-3.5') ?> Terverifikasi
                                            </span>
                                        </div>
                                        <?php if (!empty($pm['pesan'])): ?>
                                            <p class="text-xs lg:text-sm text-slate-700 mt-2.5 bg-white border border-slate-200/80 rounded-xl px-3.5 py-2.5 leading-relaxed">
                                                <?= e($pm['pesan']) ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="flex gap-3 mt-4 pt-3 border-t border-slate-200/70">
                                    <button type="button" data-aksi="tolak" class="aksi-btn flex-1 flex items-center justify-center gap-2 py-2.5 rounded-xl bg-[#FECACA] text-[#B91C1C] text-xs lg:text-sm font-semibold hover:bg-[#FCA5A5] active:scale-95 transition disabled:opacity-60">
                                        <?= icon('x', 'w-4 h-4') ?> Tolak
                                    </button>
                                    <button type="button" data-aksi="terima" class="aksi-btn flex-1 flex items-center justify-center gap-2 py-2.5 rounded-xl bg-[#059669] text-white text-xs lg:text-sm font-semibold hover:bg-[#047857] active:scale-95 transition disabled:opacity-60">
                                        <?= icon('check', 'w-4 h-4') ?> Terima
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>

    </main>
</div>

<script>
(function () {
    var donasiId = <?= (int) $donasiId ?>;
    var csrf = <?= json_encode(csrf_token()) ?>;
    var toast = document.getElementById("toast");

    document.querySelectorAll(".aksi-btn").forEach(function (btn) {
        btn.addEventListener("click", function () {
            var item = btn.closest(".request-item");
            var aksi = btn.dataset.aksi;
            item.querySelectorAll(".aksi-btn").forEach(function (b) { b.disabled = true; });

            var data = new URLSearchParams({
                aksi: aksi,
                donasi_id: donasiId,
                request_id: item.dataset.requestId,
                sumber: item.dataset.sumber,
                csrf: csrf
            });

            fetch("status-verifikasi.php", { method: "POST", body: data })
                .then(function (r) { return r.json(); })
                .then(function (h) {
                    if (!h.ok) {
                        alert("Aksi gagal. Muat ulang halaman lalu coba lagi.");
                        item.querySelectorAll(".aksi-btn").forEach(function (b) { b.disabled = false; });
                        return;
                    }
                    if (aksi === "tolak") {
                        toast.classList.remove("-translate-y-24", "opacity-0");
                        setTimeout(function () { location.href = h.redirect; }, 1400);
                    } else {
                        location.href = h.redirect;
                    }
                })
                .catch(function () {
                    alert("Koneksi bermasalah. Coba lagi.");
                    item.querySelectorAll(".aksi-btn").forEach(function (b) { b.disabled = false; });
                });
        });
    });
})();
</script>
</body>
</html>