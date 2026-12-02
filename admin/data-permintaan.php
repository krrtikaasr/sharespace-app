<?php
/* ============================================================
   data-permintaan.php  -  detail satu permintaan (admin)
   Dibuka dari tombol "Lihat" di kelola-permintaan.php?id=...
   ============================================================ */
require_once 'admin-layout.php';

$id         = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$konfirmasi = isset($_GET['konfirmasi']);
$url_detail = 'data-permintaan.php?id=' . $id;

/* ---------- Deteksi kolom tabel permintaan, items, & users ---------- */
$kolom_pk      = kolom_tabel_ada($conn, 'permintaan', 'id_permintaan') ? 'id_permintaan' : 'id';
$kolom_fk_item = kolom_tabel_ada($conn, 'permintaan', 'id_barang') ? 'id_barang' : 'id_item';
$kolom_tgl     = kolom_tabel_ada($conn, 'permintaan', 'tanggal_pengajuan') ? 'tanggal_pengajuan' : 'created_at';
$kolom_status  = kolom_tabel_ada($conn, 'permintaan', 'status_verifikasi') ? 'status_verifikasi' : 'status';

$punya_kategori_id = kolom_tabel_ada($conn, 'items', 'kategori_id');
$punya_kategori    = kolom_tabel_ada($conn, 'items', 'kategori');
$punya_deskripsi   = kolom_tabel_ada($conn, 'items', 'deskripsi');
$punya_foto        = kolom_tabel_ada($conn, 'items', 'foto');
$punya_lokasi_item = kolom_tabel_ada($conn, 'items', 'lokasi');
$punya_lokasi_user = kolom_tabel_ada($conn, 'users', 'lokasi');
$punya_alamat_user = kolom_tabel_ada($conn, 'users', 'alamat');

/* ---------- Proses hapus permintaan ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus' && $id > 0) {
    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        http_response_code(400);
        die("Permintaan tidak valid.");
    }
    jalankan($conn, "DELETE FROM permintaan WHERE `{$kolom_pk}` = ?", "i", $id);
    header("Location: kelola-permintaan.php?ok=hapus");
    exit;
}

/* ---------- Susun ekspresi SELECT ---------- */
if ($punya_kategori_id && $punya_kategori) {
    $select_kategori = "COALESCE(k.nama, i.kategori, '-')";
    $join_kategori   = "LEFT JOIN kategori k ON k.id = i.kategori_id";
} elseif ($punya_kategori_id) {
    $select_kategori = "COALESCE(k.nama, '-')";
    $join_kategori   = "LEFT JOIN kategori k ON k.id = i.kategori_id";
} elseif ($punya_kategori) {
    $select_kategori = "COALESCE(i.kategori, '-')";
    $join_kategori   = "";
} else {
    $select_kategori = "'-'";
    $join_kategori   = "";
}

$kandidat_lokasi = [];
if ($punya_lokasi_item) $kandidat_lokasi[] = "NULLIF(i.lokasi, '')";
if ($punya_lokasi_user) $kandidat_lokasi[] = "NULLIF(ud.lokasi, '')";
if ($punya_alamat_user) $kandidat_lokasi[] = "NULLIF(ud.alamat, '')";
$select_lokasi = !empty($kandidat_lokasi)
    ? "COALESCE(" . implode(', ', $kandidat_lokasi) . ", '-')"
    : "'-'";

$select_deskripsi = $punya_deskripsi ? "COALESCE(i.deskripsi, '-')" : "'-'";
$select_foto      = $punya_foto ? "COALESCE(i.foto, '')" : "''";

$expr_status_norm = "CASE
    WHEN LOWER(COALESCE(p.`{$kolom_status}`, '')) IN ('disetujui', 'terverifikasi', 'diterima') THEN 'terverifikasi'
    WHEN LOWER(COALESCE(p.`{$kolom_status}`, '')) IN ('ditolak', 'batal', 'dibatalkan') THEN 'ditolak'
    ELSE 'menunggu'
END";

/* ---------- Ambil data permintaan ---------- */
$p = null;
if ($id > 0) {
    $p = ambil_satu(
        $conn,
        "SELECT p.`{$kolom_pk}` AS id,
                i.nama_barang AS nama,
                {$select_kategori} AS kategori,
                {$select_deskripsi} AS deskripsi,
                {$select_foto} AS foto,
                {$select_lokasi} AS lokasi,
                p.`{$kolom_tgl}` AS created_at,
                ({$expr_status_norm}) AS status,
                ud.nama AS donatur,
                up.nama AS peminta,
                up.email AS peminta_email
         FROM permintaan p
         JOIN items i       ON i.id = p.`{$kolom_fk_item}`
         {$join_kategori}
         LEFT JOIN users ud ON ud.id = i.user_id
         LEFT JOIN users up ON up.id = p.id_penerima
         WHERE p.`{$kolom_pk}` = ?",
        "i", $id
    );
}

if (!$p) {
    http_response_code(404);
}

$badge = [
    'menunggu'      => ['Menunggu Verifikasi', 'bg-amber-100 text-amber-700'],
    'terverifikasi' => ['Terverifikasi',       'bg-green-100 text-green-700'],
    'ditolak'       => ['Ditolak',             'bg-red-100 text-red-600'],
];

layout_awal('Permintaan', 'permintaan');
?>

            <a href="kelola-permintaan.php" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-blue-600">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
                Kembali ke Kelola Permintaan
            </a>

            <h1 class="text-3xl lg:text-4xl font-bold text-slate-900 mt-4">Permintaan</h1>

            <?php if (!$p): ?>
                <div class="mt-6 bg-white rounded-2xl border border-slate-200 px-6 py-10 text-center text-sm text-slate-500">
                    Data permintaan tidak ditemukan. Mungkin sudah dihapus.
                </div>
            <?php else:
                $b = $badge[$p['status']] ?? $badge['menunggu'];
            ?>
                <!-- Ringkasan barang -->
                <div class="flex flex-wrap items-center gap-6 sm:gap-8 mt-6">
                    <?php if (!empty($p['foto'])): ?>
                        <img src="<?= e(FOLDER_FOTO . $p['foto']); ?>" alt="Foto <?= e($p['nama']); ?>"
                             class="w-44 h-44 sm:w-52 sm:h-52 rounded-2xl object-cover shrink-0 bg-slate-200">
                    <?php else: ?>
                        <div class="w-44 h-44 sm:w-52 sm:h-52 rounded-2xl bg-blue-600 flex items-center justify-center shrink-0" role="img" aria-label="Foto belum tersedia">
                            <svg class="w-14 h-14 text-white/80" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M21 16l-5-5-9 9"/></svg>
                        </div>
                    <?php endif; ?>
                    <div>
                        <h2 class="text-2xl sm:text-3xl font-semibold text-slate-800"><?= e($p['nama']); ?></h2>
                        <p class="text-slate-500 mt-1"><?= e($p['kategori']); ?></p>
                    </div>
                </div>

                <!-- Rincian -->
                <dl class="bg-white rounded-2xl border border-slate-200 mt-7 divide-y divide-slate-100 shadow-sm">
                    <div class="grid grid-cols-[8rem_1fr] sm:grid-cols-[11rem_1fr] gap-4 px-6 py-4 text-sm">
                        <dt class="font-semibold text-slate-700">Donatur</dt>
                        <dd class="text-slate-600">: <?= e($p['donatur'] ?? '-'); ?></dd>
                    </div>
                    <div class="grid grid-cols-[8rem_1fr] sm:grid-cols-[11rem_1fr] gap-4 px-6 py-4 text-sm">
                        <dt class="font-semibold text-slate-700">Peminta</dt>
                        <dd class="text-slate-600">: <?= e($p['peminta'] ?? '-'); ?><?php if (!empty($p['peminta_email'])): ?> <span class="text-slate-400">(<?= e($p['peminta_email']); ?>)</span><?php endif; ?></dd>
                    </div>
                    <div class="grid grid-cols-[8rem_1fr] sm:grid-cols-[11rem_1fr] gap-4 px-6 py-4 text-sm">
                        <dt class="font-semibold text-slate-700">Diajukan pada</dt>
                        <dd class="text-slate-600">: <?= e(tgl_panjang($p['created_at'])); ?></dd>
                    </div>
                    <div class="grid grid-cols-[8rem_1fr] sm:grid-cols-[11rem_1fr] gap-4 px-6 py-4 text-sm">
                        <dt class="font-semibold text-slate-700">Lokasi</dt>
                        <dd class="text-slate-600">: <?= e($p['lokasi'] ?? '-'); ?></dd>
                    </div>
                    <div class="grid grid-cols-[8rem_1fr] sm:grid-cols-[11rem_1fr] gap-4 px-6 py-4 text-sm">
                        <dt class="font-semibold text-slate-700">Status</dt>
                        <dd class="text-slate-600">:
                            <span class="inline-block px-3 py-0.5 rounded-full text-xs font-semibold <?= $b[1]; ?>"><?= e($b[0]); ?></span>
                        </dd>
                    </div>
                    <div class="grid grid-cols-[8rem_1fr] sm:grid-cols-[11rem_1fr] gap-4 px-6 py-4 text-sm">
                        <dt class="font-semibold text-slate-700">Deskripsi</dt>
                        <dd class="text-slate-600">: <?= e($p['deskripsi'] ?? '-'); ?></dd>
                    </div>
                </dl>

                <!-- Tombol hapus -->
                <div class="flex justify-end mt-8">
                    <?php if ($konfirmasi): ?>
                        <span class="px-8 py-2 rounded-lg border border-red-400 bg-red-200 text-sm font-semibold text-red-700">Hapus</span>
                    <?php else: ?>
                        <a href="<?= e($url_detail . '&konfirmasi=1'); ?>"
                           class="px-8 py-2 rounded-lg border border-slate-300 bg-white text-sm font-medium text-slate-500 hover:bg-red-500 hover:border-red-500 hover:text-white">Hapus</a>
                    <?php endif; ?>
                </div>

                <!-- Konfirmasi hapus -->
                <?php if ($konfirmasi): ?>
                    <form method="POST" action="<?= e($url_detail); ?>"
                          class="flex items-center justify-between gap-4 mt-4 px-5 py-3 border bg-red-200 border-red-400 text-red-950">
                        <input type="hidden" name="id" value="<?= (int) $p['id']; ?>">
                        <input type="hidden" name="csrf" value="<?= e($csrf); ?>">
                        <p class="text-sm font-semibold">
                            Anda yakin akan menghapus data permintaan <?= e($p['nama']); ?> oleh <?= e($p['peminta'] ?? '-'); ?> (<?= e($p['peminta_email'] ?? '-'); ?>)?
                        </p>
                        <div class="flex items-center gap-4 shrink-0">
                            <button type="submit" name="aksi" value="hapus" title="Ya, hapus" aria-label="Ya, hapus" class="text-slate-800 hover:text-green-700">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                            </button>
                            <a href="<?= e($url_detail); ?>" title="Batal" aria-label="Batal" class="text-slate-800 hover:text-red-700">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                            </a>
                        </div>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

<?php layout_akhir(); ?>