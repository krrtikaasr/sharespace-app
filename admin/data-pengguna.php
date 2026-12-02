<?php
/* ============================================================
   data-pengguna.php  -  detail satu pengguna (admin)
   Dibuka dari tombol "Lihat" di kelola-pengguna.php?id=...
   ============================================================ */
require_once 'admin-layout.php';

$id_pengguna = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$konfirmasi  = isset($_GET['konfirmasi']) && $_GET['konfirmasi'] == '1';
$ok          = $_GET['ok'] ?? '';
$url_detail  = 'data-pengguna.php?id=' . $id_pengguna;

/* ---------- Deteksi kolom tabel users ---------- */
$punya_status = kolom_tabel_ada($conn, 'users', 'status');
$punya_role   = kolom_tabel_ada($conn, 'users', 'role');
$punya_lokasi = kolom_tabel_ada($conn, 'users', 'lokasi');
$punya_alamat = kolom_tabel_ada($conn, 'users', 'alamat');

/* ---------- Proses blokir / buka blokir ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $id_pengguna > 0) {
    $aksi = $_POST['aksi'];

    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        http_response_code(400);
        die("Permintaan tidak valid.");
    }

    if (in_array($aksi, ['blokir', 'buka'], true)) {
        if ($punya_status) {
            $status_baru = ($aksi === 'blokir') ? 'diblokir' : 'aktif';
            $syarat_role = $punya_role ? " AND COALESCE(role, 'user') <> 'admin'" : "";
            jalankan($conn, "UPDATE users SET status = ? WHERE id = ?{$syarat_role}", "si", $status_baru, $id_pengguna);
        }
        header("Location: data-pengguna.php?" . http_build_query(['id' => $id_pengguna, 'ok' => $aksi]));
        exit;
    }
}

/* ---------- Ambil data pengguna ---------- */
$kandidat_lokasi = [];
if ($punya_lokasi) $kandidat_lokasi[] = "NULLIF(u.lokasi, '')";
if ($punya_alamat) $kandidat_lokasi[] = "NULLIF(u.alamat, '')";
$select_lokasi = !empty($kandidat_lokasi)
    ? "COALESCE(" . implode(', ', $kandidat_lokasi) . ", '-')"
    : "'-'";

$select_status = $punya_status ? "LOWER(COALESCE(u.status, 'aktif'))" : "'aktif'";
$syarat_role   = $punya_role ? " AND COALESCE(u.role, 'user') <> 'admin'" : "";

$u = null;
if ($id_pengguna > 0) {
    $u = ambil_satu(
        $conn,
        "SELECT u.id, u.nama, u.email,
                {$select_lokasi} AS lokasi,
                u.created_at,
                {$select_status} AS status,
                (SELECT COUNT(*) FROM items i WHERE i.user_id = u.id)          AS donasi,
                (SELECT COUNT(*) FROM permintaan p WHERE p.id_penerima = u.id) AS permintaan
         FROM users u
         WHERE u.id = ?{$syarat_role}",
        "i", $id_pengguna
    );
}

if (!$u) {
    http_response_code(404);
}

$pesan_ok = [
    'blokir' => 'Pengguna berhasil diblokir.',
    'buka'   => 'Blokir pengguna berhasil dibuka.',
];

layout_awal('Data Pengguna', 'pengguna');
?>

            <a href="kelola-pengguna.php" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-blue-600">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
                Kembali ke Kelola Pengguna
            </a>

            <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mt-4">Data Pengguna</h1>

            <?php if (isset($pesan_ok[$ok])): ?>
                <div class="mt-5 bg-green-50 text-green-700 text-sm rounded-xl px-4 py-3">
                    <?= e($pesan_ok[$ok]); ?>
                </div>
            <?php endif; ?>

            <?php if (!$u): ?>
                <div class="mt-6 bg-white rounded-2xl border border-slate-200 px-6 py-10 text-center text-sm text-slate-500">
                    Data pengguna tidak ditemukan.
                </div>
            <?php else:
                $diblokir = ($u['status'] === 'diblokir');
            ?>
                <!-- Identitas -->
                <div class="flex items-center gap-6 mt-8">
                    <span class="w-24 h-24 sm:w-28 sm:h-28 rounded-full border border-slate-300 bg-white text-sm text-slate-500 flex items-center justify-center shrink-0">
                        <?= e(inisial($u['nama'])); ?>
                    </span>
                    <div class="min-w-0">
                        <p class="text-2xl sm:text-3xl font-bold text-slate-900 truncate"><?= e($u['nama']); ?></p>
                        <p class="text-lg sm:text-2xl text-slate-500 mt-1 truncate"><?= e($u['email'] ?? '-'); ?></p>
                    </div>
                </div>

                <!-- Detail -->
                <div class="bg-white rounded-2xl border border-slate-200 mt-10 text-sm">
                    <div class="flex px-6 py-4">
                        <span class="w-44 font-bold text-slate-800">Bergabung pada</span>
                        <span class="text-slate-700">: <?= e(tgl_panjang($u['created_at'])); ?></span>
                    </div>
                    <div class="flex px-6 py-4 border-t border-slate-100">
                        <span class="w-44 font-bold text-slate-800">Lokasi</span>
                        <span class="text-slate-700">: <?= e($u['lokasi'] ?? '-'); ?></span>
                    </div>
                    <div class="flex px-6 py-4 border-t border-slate-100">
                        <span class="w-44 font-bold text-slate-800">Status</span>
                        <span class="text-slate-700">: <?= $diblokir ? 'Tidak Aktif' : 'Aktif'; ?></span>
                    </div>
                </div>

                <!-- Statistik -->
                <div class="flex flex-wrap gap-6 mt-8">
                    <div class="bg-white rounded-2xl border border-slate-200 px-6 py-5 flex items-center gap-4 min-w-[190px]">
                        <span class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><?= $ikon['donasi']; ?></svg>
                        </span>
                        <div>
                            <p class="text-2xl font-bold leading-7 text-slate-900"><?= number_format((int) $u['donasi'], 0, ',', '.'); ?></p>
                            <p class="text-xs text-slate-500 mt-0.5">Total donasi</p>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 px-6 py-5 flex items-center gap-4 min-w-[190px]">
                        <span class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><?= $ikon['permintaan']; ?></svg>
                        </span>
                        <div>
                            <p class="text-2xl font-bold leading-7 text-slate-900"><?= number_format((int) $u['permintaan'], 0, ',', '.'); ?></p>
                            <p class="text-xs text-slate-500 mt-0.5">Total permintaan</p>
                        </div>
                    </div>
                </div>

                <!-- Tombol blokir / konfirmasi -->
                <div class="mt-12">
                    <?php if ($konfirmasi): ?>
                        <form method="POST" action="<?= e($url_detail); ?>"
                              class="flex items-center justify-between gap-4 px-5 py-3 border <?= $diblokir ? 'bg-green-100 border-green-400 text-green-900' : 'bg-red-200 border-red-400 text-red-950'; ?>">
                            <input type="hidden" name="id" value="<?= (int) $u['id']; ?>">
                            <input type="hidden" name="csrf" value="<?= e($csrf); ?>">
                            <p class="text-sm font-semibold">
                                Anda yakin <?= $diblokir ? 'membuka blokir' : 'melakukan blokir'; ?> untuk <?= e($u['nama']); ?> (<?= e($u['email'] ?? '-'); ?>)?
                            </p>
                            <div class="flex items-center gap-4 shrink-0">
                                <button type="submit" name="aksi" value="<?= $diblokir ? 'buka' : 'blokir'; ?>" title="Ya, lanjutkan" class="text-slate-800 hover:text-green-700">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>
                                </button>
                                <a href="<?= e($url_detail); ?>" title="Batal" class="text-slate-800 hover:text-red-700">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                </a>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="flex justify-end">
                            <a href="<?= e($url_detail . '&konfirmasi=1'); ?>"
                               class="px-9 py-2.5 rounded-lg border border-slate-300 bg-white text-sm text-slate-500 hover:text-white <?= $diblokir ? 'hover:bg-blue-600 hover:border-blue-600' : 'hover:bg-red-500 hover:border-red-500'; ?>">
                                <?= $diblokir ? 'Buka blokir' : 'Blokir'; ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

<?php layout_akhir(); ?>