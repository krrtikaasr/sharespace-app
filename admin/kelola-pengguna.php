<?php
/* ============================================================
   kelola-pengguna.php  -  daftar pengguna (admin)
   Terhubung ke database melalui admin-layout.php
   ============================================================ */
require_once 'admin-layout.php';

function url_daftar($filter, $halaman,$tambah = []) {
    return 'kelola-pengguna.php?' . http_build_query(array_merge(['status' => $filter, 'hal' => $halaman],$tambah));
}

/* ---------- Parameter halaman ---------- */
$filter =$_GET['status'] ?? 'semua';
if (!in_array($filter, ['semua', 'aktif', 'diblokir'], true)) {$filter = 'semua';
}
$halaman_ini   = max(1, (int) ($_GET['hal'] ?? 1));
$konfirmasi_id = (int) ($_GET['konfirmasi'] ?? 0);
$ok            =$_GET['ok'] ?? '';

/* ---------- Deteksi kolom tabel users ---------- */
$punya_status = kolom_tabel_ada($conn, 'users', 'status');
$punya_role   = kolom_tabel_ada($conn, 'users', 'role');
$punya_lokasi = kolom_tabel_ada($conn, 'users', 'lokasi');
$punya_alamat = kolom_tabel_ada($conn, 'users', 'alamat');

/* ---------- Proses blokir / buka blokir ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {
    $aksi =$_POST['aksi'];
    $id   = (int) ($_POST['id'] ?? 0);

    if (!hash_equals($csrf,$_POST['csrf'] ?? '')) {
        http_response_code(400);
        die("Permintaan tidak valid.");
    }

    if (in_array($aksi, ['blokir', 'buka'], true) &&$id > 0) {
        if ($punya_status) {
            $status_baru = ($aksi === 'blokir') ? 'diblokir' : 'aktif';
            $syarat_role =$punya_role ? " AND COALESCE(role, 'user') <> 'admin'" : "";
            jalankan($conn, "UPDATE users SET status = ? WHERE id = ?{$syarat_role}", "si", $status_baru,$id);
        }
        header("Location: " . url_daftar($filter, $halaman_ini, ['ok' =>$aksi]));
        exit;
    }
}

/* ---------- Susun query dinamis sesuai kolom database ---------- */
$kandidat_lokasi = [];
if ($punya_lokasi)$kandidat_lokasi[] = "NULLIF(u.lokasi, '')";
if ($punya_alamat)$kandidat_lokasi[] = "NULLIF(u.alamat, '')";
$select_lokasi = !empty($kandidat_lokasi)
    ? "COALESCE(" . implode(', ', $kandidat_lokasi) . ", '-')"
    : "'-'";

$select_status =$punya_status ? "LOWER(COALESCE(u.status, 'aktif'))" : "'aktif'";

$where =$punya_role ? "COALESCE(u.role, 'user') <> 'admin'" : "1=1";
$types = '';$param = [];

if ($filter !== 'semua') {
    if ($punya_status) {$where .= " AND LOWER(COALESCE(u.status, 'aktif')) = ?";
        $types .= 's';
        $param[] =$filter;
    } elseif ($filter === 'diblokir') {$where .= " AND 1=0";
    }
}

$total = (int) ambil_satu($conn, "SELECT COUNT(*) AS n FROM users u WHERE $where", $types, ...$param)['n'];

$total_halaman = max(1, (int) ceil($total / PER_HALAMAN));$halaman_ini   = min($halaman_ini,$total_halaman);
$offset        = ($halaman_ini - 1) * PER_HALAMAN;
$batas         = PER_HALAMAN;

$pengguna = ambil_semua($conn,
    "SELECT u.id,
            u.nama,
            u.email,
            {$select_lokasi} AS lokasi,
            u.created_at,
            {$select_status} AS status,
            (SELECT COUNT(*) FROM items i WHERE i.user_id = u.id) AS donasi,
            (SELECT COUNT(*) FROM permintaan p WHERE p.id_penerima = u.id) AS permintaan
     FROM users u
     WHERE $where
     ORDER BY u.created_at DESC, u.id DESC
     LIMIT ? OFFSET ?",
    $types . 'ii', ...array_merge($param, [$batas,$offset])
);

/* ---------- Tampilan ---------- */
$pil = [
    'semua'    => ['Semua',    'border-blue-500 bg-blue-50 text-blue-600'],
    'aktif'    => ['Aktif',    'border-green-500 bg-green-100 text-green-700'],
    'diblokir' => ['Diblokir', 'border-red-500 bg-red-100 text-red-600'],
];$pil_biasa = 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50';

$pesan_ok = [
    'blokir' => 'Pengguna berhasil diblokir.',
    'buka'   => 'Blokir pengguna berhasil dibuka.',
];

layout_awal('Kelola Pengguna', 'pengguna');
?>

            <!-- Judul -->
            <h1 class="text-3xl lg:text-4xl font-bold text-slate-900">Kelola Pengguna</h1>
            <p class="text-sm text-slate-500 mt-2">Atur data dan status akun pengguna disini.</p>

            <?php if (isset($pesan_ok[$ok])): ?>
                <div class="mt-5 bg-green-50 text-green-700 text-sm rounded-xl px-4 py-3">
                    <?= e($pesan_ok[$ok]); ?>
                </div>
            <?php endif; ?>

            <!-- Filter status -->
            <div class="flex flex-wrap gap-3 mt-6">
                <?php foreach ($pil as $kunci =>$info): ?>
                    <a href="<?= e(url_daftar($kunci, 1)); ?>"
                       class="px-6 py-1.5 rounded-full border text-sm font-medium <?= $filter ===$kunci ? $info[1] :$pil_biasa; ?>">
                        <?= e($info[0]); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Tabel pengguna -->
            <div class="bg-white rounded-2xl border border-slate-200 mt-6 overflow-x-auto">
                <table class="w-full text-left min-w-[860px]">
                    <thead>
                        <tr class="text-xs font-semibold text-slate-500">
                            <th class="px-5 py-4">Pengguna</th>
                            <th class="px-3 py-4">Lokasi</th>
                            <th class="px-3 py-4">Tanggal Bergabung</th>
                            <th class="px-3 py-4">Donasi</th>
                            <th class="px-3 py-4">Permintaan</th>
                            <th class="px-3 py-4">Status</th>
                            <th class="px-3 py-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($pengguna) === 0): ?>
                            <tr>
                                <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-400 border-t border-slate-100">Tidak ada pengguna untuk filter ini.</td>
                            </tr>
                        <?php endif; ?>

                        <?php foreach ($pengguna as $u):$diblokir          = (strtolower((string) $u['status']) === 'diblokir');$sedang_konfirmasi = ($konfirmasi_id === (int)$u['id']);
                        ?>
                            <tr id="d<?= (int) $u['id']; ?>" class="border-t border-slate-100">
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-3">
                                        <span class="w-9 h-9 rounded-full border border-slate-300 text-[10px] font-semibold text-slate-500 flex items-center justify-center shrink-0">
                                            <?= e(inisial($u['nama'])); ?>
                                        </span>
                                        <div>
                                            <p class="text-sm font-bold text-slate-800"><?= e($u['nama']); ?></p>
                                            <p class="text-xs text-slate-400"><?= e($u['email'] ?? '-'); ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-sm text-slate-700"><?= e($u['lokasi'] ?? '-'); ?></td>
                                <td class="px-3 py-3 text-sm text-slate-700 whitespace-nowrap"><?= e(tgl_panjang($u['created_at'])); ?></td>
                                <td class="px-3 py-3 text-sm text-slate-700"><?= number_format((int) $u['donasi'], 0, ',', '.'); ?></td>
                                <td class="px-3 py-3 text-sm text-slate-700"><?= number_format((int) $u['permintaan'], 0, ',', '.'); ?></td>
                                <td class="px-3 py-3">
                                    <?php if ($diblokir): ?>
                                        <span class="inline-block whitespace-nowrap px-3 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-600">Diblokir</span>
                                    <?php else: ?>
                                        <span class="inline-block whitespace-nowrap px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-600">Aktif</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2">
                                        <a href="data-pengguna.php?id=<?= (int) $u['id']; ?>"
                                           class="px-3 py-1 rounded-md border border-slate-300 text-xs text-slate-500 hover:bg-green-500 hover:border-green-500 hover:text-white">Lihat</a>
                                        <?php if ($diblokir): ?>
                                            <a href="<?= e(url_daftar($filter,$halaman_ini, ['konfirmasi' => $u['id']]) . '#d' . (int) $u['id']); ?>"
                                               class="px-3 py-1 rounded-md border text-xs hover:bg-green-500 hover:border-green-500 hover:text-white <?= $sedang_konfirmasi ? 'bg-green-500 border-green-500 text-white' : 'border-slate-300 text-slate-500'; ?>">Buka Blokir</a>
                                        <?php else: ?>
                                            <a href="<?= e(url_daftar($filter,$halaman_ini, ['konfirmasi' => $u['id']]) . '#d' . (int) $u['id']); ?>"
                                               class="px-3 py-1 rounded-md border text-xs hover:bg-red-500 hover:border-red-500 hover:text-white <?= $sedang_konfirmasi ? 'bg-red-500 border-red-500 text-white' : 'border-slate-300 text-slate-500'; ?>">Blokir</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>

                            <?php if ($sedang_konfirmasi): ?>
                                <tr>
                                    <td colspan="7" class="p-0">
                                        <form method="POST" action="<?= e(url_daftar($filter,$halaman_ini)); ?>"
                                              class="flex items-center justify-between gap-4 px-5 py-3 border-y <?= $diblokir ? 'bg-green-100 border-green-400 text-green-950' : 'bg-red-200 border-red-400 text-red-950'; ?>">
                                            <input type="hidden" name="id" value="<?= (int) $u['id']; ?>">
                                            <input type="hidden" name="csrf" value="<?= e($csrf); ?>">
                                            <p class="text-sm font-semibold">
                                                <?php if ($diblokir): ?>
                                                    Anda yakin akan membuka blokir pengguna <?= e($u['nama']); ?> (<?= e($u['email'] ?? '-'); ?>)?
                                                <?php else: ?>
                                                    Anda yakin akan memblokir pengguna <?= e($u['nama']); ?> (<?= e($u['email'] ?? '-'); ?>)?
                                                <?php endif; ?>
                                            </p>
                                            <div class="flex items-center gap-4 shrink-0">
                                                <button type="submit" name="aksi" value="<?= $diblokir ? 'buka' : 'blokir'; ?>" title="Ya, lanjutkan" aria-label="Ya, lanjutkan" class="text-slate-800 hover:text-green-700">
                                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                                                </button>
                                                <a href="<?= e(url_daftar($filter,$halaman_ini)); ?>" title="Batal" aria-label="Batal" class="text-slate-800 hover:text-red-700">
                                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                                </a>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="flex flex-wrap items-center justify-between gap-3 mt-4 px-1">
                <p class="text-xs font-semibold text-slate-500">Menampilkan <?= count($pengguna); ?> dari <?= number_format($total, 0, ',', '.'); ?></p>

                <div class="flex items-center gap-2 text-xs">
                    <?php if ($halaman_ini > 1): ?>
                        <a href="<?= e(url_daftar($filter,$halaman_ini - 1)); ?>" class="px-3 h-8 flex items-center rounded-md border border-slate-300 bg-white text-slate-600 hover:bg-slate-50">Sebelumnya</a>
                    <?php else: ?>
                        <span class="px-3 h-8 flex items-center rounded-md border border-slate-200 bg-white text-slate-300 cursor-not-allowed">Sebelumnya</span>
                    <?php endif; ?>

                    <?php foreach (daftar_halaman($halaman_ini, $total_halaman) as$n): ?>
                        <?php if ($n === '...'): ?>
                            <span class="min-w-[2rem] h-8 px-2 flex items-center justify-center rounded-md border border-slate-300 bg-white text-slate-500">...</span>
                        <?php else: ?>
                            <a href="<?= e(url_daftar($filter,$n)); ?>"
                               class="min-w-[2rem] h-8 px-2 flex items-center justify-center rounded-md border <?= $n ===$halaman_ini ? 'border-blue-500 bg-blue-50 text-blue-600 font-semibold' : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50'; ?>">
                                <?= $n; ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <?php if ($halaman_ini <$total_halaman): ?>
                        <a href="<?= e(url_daftar($filter,$halaman_ini + 1)); ?>" class="px-3 h-8 flex items-center rounded-md border border-slate-300 bg-white text-slate-600 hover:bg-slate-50">Selanjutnya</a>
                    <?php else: ?>
                        <span class="px-3 h-8 flex items-center rounded-md border border-slate-200 bg-white text-slate-300 cursor-not-allowed">Selanjutnya</span>
                    <?php endif; ?>
                </div>
            </div>

<?php layout_akhir(); ?>