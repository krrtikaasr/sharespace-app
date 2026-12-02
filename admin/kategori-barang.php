<?php
/* ============================================================
   kategori-barang.php  -  manajemen kategori barang (admin)
   Terhubung ke database melalui admin-layout.php
   ============================================================ */
require_once 'admin-layout.php';

const MAKS_NAMA      = 60;   // panjang maksimal nama kategori
const MAKS_DESKRIPSI = 255;  // panjang maksimal deskripsi

/* ---------- Deteksi kolom relasi kategori pada tabel items ---------- */
$punya_kategori_id = kolom_tabel_ada($conn, 'items', 'kategori_id');
$punya_kategori    = kolom_tabel_ada($conn, 'items', 'kategori');

function url_kat($halaman, $tambah = []) {
    return 'kategori-barang.php?' . http_build_query(array_merge(['hal' => $halaman], $tambah));
}

/* ---------- Akses data kategori ---------- */
function kat_total($conn) {
    return (int) ambil_satu($conn, "SELECT COUNT(*) AS n FROM kategori")['n'];
}

function kat_halaman($conn, $offset, $batas, $punya_kategori_id, $punya_kategori) {
    if ($punya_kategori_id) {
        $sub_jumlah = "(SELECT COUNT(*) FROM items i WHERE i.kategori_id = k.id)";
    } elseif ($punya_kategori) {
        $sub_jumlah = "(SELECT COUNT(*) FROM items i WHERE LOWER(TRIM(i.kategori)) = LOWER(TRIM(k.nama)))";
    } else {
        $sub_jumlah = "0";
    }

    return ambil_semua(
        $conn,
        "SELECT k.id, k.nama, COALESCE(k.deskripsi, '') AS deskripsi,
                {$sub_jumlah} AS jumlah
         FROM kategori k
         ORDER BY k.id ASC
         LIMIT ? OFFSET ?",
        "ii", $batas, $offset
    );
}

function kat_cari($conn, $id, $punya_kategori_id, $punya_kategori) {
    if ($punya_kategori_id) {
        $sub_jumlah = "(SELECT COUNT(*) FROM items i WHERE i.kategori_id = kategori.id)";
    } elseif ($punya_kategori) {
        $sub_jumlah = "(SELECT COUNT(*) FROM items i WHERE LOWER(TRIM(i.kategori)) = LOWER(TRIM(kategori.nama)))";
    } else {
        $sub_jumlah = "0";
    }

    return ambil_satu(
        $conn,
        "SELECT id, nama, COALESCE(deskripsi, '') AS deskripsi,
                {$sub_jumlah} AS jumlah
         FROM kategori WHERE id = ?",
        "i", $id
    );
}

function kat_nama_ada($conn, $nama, $kecuali_id = 0) {
    return (bool) ambil_satu(
        $conn,
        "SELECT id FROM kategori WHERE LOWER(TRIM(nama)) = LOWER(TRIM(?)) AND id <> ?",
        "si", $nama, $kecuali_id
    );
}

function kat_tambah($conn, $nama, $deskripsi) {
    jalankan($conn, "INSERT INTO kategori (nama, deskripsi) VALUES (?, ?)", "ss", $nama, $deskripsi);
}

function kat_ubah($conn, $id, $nama, $deskripsi, $nama_lama, $punya_kategori) {
    jalankan($conn, "UPDATE kategori SET nama = ?, deskripsi = ? WHERE id = ?", "ssi", $nama, $deskripsi, $id);
    // Jika items menyimpan nama kategori dalam bentuk teks, ikut perbarui agar relasinya tidak putus
    if ($punya_kategori && mb_strtolower(trim($nama_lama)) !== mb_strtolower(trim($nama))) {
        jalankan($conn, "UPDATE items SET kategori = ? WHERE LOWER(TRIM(kategori)) = LOWER(TRIM(?))", "ss", $nama, $nama_lama);
    }
}

function kat_jumlah_barang($conn, $kat, $punya_kategori_id, $punya_kategori) {
    if ($punya_kategori_id) {
        return (int) ambil_satu($conn, "SELECT COUNT(*) AS n FROM items WHERE kategori_id = ?", "i", $kat['id'])['n'];
    } elseif ($punya_kategori) {
        return (int) ambil_satu($conn, "SELECT COUNT(*) AS n FROM items WHERE LOWER(TRIM(kategori)) = LOWER(TRIM(?))", "s", $kat['nama'])['n'];
    }
    return 0;
}

function kat_hapus($conn, $id) {
    jalankan($conn, "DELETE FROM kategori WHERE id = ?", "i", $id);
}

/* ---------- Parameter halaman ---------- */
$halaman_ini   = max(1, (int) ($_GET['hal'] ?? 1));
$id_edit       = (int) ($_GET['edit'] ?? 0);
$ok            = $_GET['ok'] ?? '';
$gagal         = $_GET['gagal'] ?? '';
$gagal_n       = (int) ($_GET['n'] ?? 0);
$konfirmasi_id = (int) ($_GET['hapus'] ?? 0);
$error         = [];
$input         = ['nama' => '', 'deskripsi' => ''];

/* ---------- Proses tambah / ubah / hapus ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {
    $aksi = $_POST['aksi'];
    $id   = (int) ($_POST['id'] ?? 0);

    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        http_response_code(400);
        die("Permintaan tidak valid.");
    }

    // Hapus (hanya jika tidak ada barang yang memakai kategori ini)
    if ($aksi === 'hapus' && $id > 0) {
        $kat = kat_cari($conn, $id, $punya_kategori_id, $punya_kategori);
        if ($kat) {
            $dipakai = kat_jumlah_barang($conn, $kat, $punya_kategori_id, $punya_kategori);
            if ($dipakai > 0) {
                header("Location: " . url_kat($halaman_ini, ['gagal' => 'dipakai', 'n' => $dipakai]));
                exit;
            }
            kat_hapus($conn, $id);
        }
        header("Location: " . url_kat($halaman_ini, ['ok' => 'hapus']));
        exit;
    }

    // Tambah / ubah
    if (in_array($aksi, ['tambah', 'ubah'], true)) {
        $input['nama']      = trim($_POST['nama'] ?? '');
        $input['deskripsi'] = trim($_POST['deskripsi'] ?? '');
        $kat_lama           = ($aksi === 'ubah') ? kat_cari($conn, $id, $punya_kategori_id, $punya_kategori) : null;

        if ($input['nama'] === '') {
            $error[] = "Nama kategori wajib diisi.";
        } elseif (mb_strlen($input['nama']) > MAKS_NAMA) {
            $error[] = "Nama kategori maksimal " . MAKS_NAMA . " karakter.";
        } elseif (kat_nama_ada($conn, $input['nama'], $aksi === 'ubah' ? $id : 0)) {
            $error[] = "Nama kategori sudah dipakai.";
        }
        if (mb_strlen($input['deskripsi']) > MAKS_DESKRIPSI) {
            $error[] = "Deskripsi maksimal " . MAKS_DESKRIPSI . " karakter.";
        }
        if ($aksi === 'ubah' && !$kat_lama) {
            $error[] = "Kategori tidak ditemukan.";
        }

        if (empty($error)) {
            if ($aksi === 'tambah') {
                kat_tambah($conn, $input['nama'], $input['deskripsi']);
                $halaman_akhir = max(1, (int) ceil(kat_total($conn) / PER_HALAMAN));
                header("Location: " . url_kat($halaman_akhir, ['ok' => 'tambah']));
            } else {
                kat_ubah($conn, $id, $input['nama'], $input['deskripsi'], $kat_lama['nama'], $punya_kategori);
                header("Location: " . url_kat($halaman_ini, ['ok' => 'ubah']));
            }
            exit;
        }

        if ($aksi === 'ubah') {
            $id_edit = $id;
        }
    }
}

/* ---------- Mode form: tambah atau edit ---------- */
$kat_edit  = $id_edit > 0 ? kat_cari($conn, $id_edit, $punya_kategori_id, $punya_kategori) : null;
$mode_edit = ($kat_edit !== null);
if ($mode_edit && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $input = ['nama' => $kat_edit['nama'], 'deskripsi' => $kat_edit['deskripsi']];
}

/* ---------- Ambil data tabel ---------- */
$total         = kat_total($conn);
$total_halaman = max(1, (int) ceil($total / PER_HALAMAN));
$halaman_ini   = min($halaman_ini, $total_halaman);
$offset        = ($halaman_ini - 1) * PER_HALAMAN;
$kategori      = kat_halaman($conn, $offset, PER_HALAMAN, $punya_kategori_id, $punya_kategori);

/* ---------- Tampilan ---------- */
$pesan_ok = [
    'tambah' => 'Kategori berhasil ditambahkan.',
    'ubah'   => 'Kategori berhasil diperbarui.',
    'hapus'  => 'Kategori berhasil dihapus.',
];

$url_form = url_kat($halaman_ini, $mode_edit ? ['edit' => $kat_edit['id']] : []);

layout_awal('Kategori Barang', 'kategori');
?>
            <style>#form, tr[id^="k"] { scroll-margin-top: 90px; }</style>

            <!-- Judul -->
            <h1 class="text-3xl lg:text-4xl font-bold text-slate-900">Kategori Barang</h1>
            <p class="text-sm text-slate-500 mt-2">Atur kategori barang yang akan digunakan oleh user</p>

            <?php if (isset($pesan_ok[$ok])): ?>
                <div class="mt-5 bg-green-50 text-green-700 text-sm rounded-xl px-4 py-3">
                    <?= e($pesan_ok[$ok]); ?>
                </div>
            <?php endif; ?>

            <?php if ($gagal === 'dipakai'): ?>
                <div class="mt-5 bg-red-50 text-red-700 text-sm rounded-xl px-4 py-3">
                    Kategori tidak bisa dihapus karena masih dipakai <?= $gagal_n; ?> barang.
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] gap-6 items-start mt-6">

                <!-- ============ TABEL KATEGORI ============ -->
                <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
                    <table class="w-full text-left min-w-[440px]">
                        <thead>
                            <tr class="text-xs font-semibold text-slate-500">
                                <th class="px-5 py-4">Nama Kategori</th>
                                <th class="px-3 py-4">Jumlah Barang</th>
                                <th class="px-3 py-4">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($kategori) === 0): ?>
                                <tr>
                                    <td colspan="3" class="px-5 py-10 text-center text-sm text-slate-400 border-t border-slate-100">Belum ada kategori.</td>
                                </tr>
                            <?php endif; ?>

                            <?php foreach ($kategori as $k):
                                $sedang_edit       = $mode_edit && (int) $kat_edit['id'] === (int) $k['id'];
                                $sedang_konfirmasi = ($konfirmasi_id === (int) $k['id']);
                            ?>
                                <tr id="k<?= (int) $k['id']; ?>" class="border-t border-slate-100 <?= $sedang_edit ? 'bg-blue-50/60' : ''; ?>">
                                    <td class="px-5 py-4 text-sm font-bold text-slate-800"><?= e($k['nama']); ?></td>
                                    <td class="px-3 py-4 text-sm text-slate-700"><?= number_format((int) $k['jumlah'], 0, ',', '.'); ?></td>
                                    <td class="px-3 py-4">
                                        <div class="flex items-center gap-2">
                                            <a href="<?= e(url_kat($halaman_ini, ['edit' => $k['id']]) . '#form'); ?>"
                                               class="px-3 py-1 rounded-md border border-slate-300 text-xs text-slate-500 hover:bg-blue-600 hover:border-blue-600 hover:text-white">Edit</a>
                                            <a href="<?= e(url_kat($halaman_ini, ['hapus' => $k['id']]) . '#k' . (int) $k['id']); ?>"
                                               class="px-3 py-1 rounded-md border border-slate-300 text-xs text-slate-500 hover:bg-red-500 hover:border-red-500 hover:text-white">Hapus</a>
                                        </div>
                                    </td>
                                </tr>

                                <?php if ($sedang_konfirmasi): ?>
                                    <tr>
                                        <td colspan="3" class="p-0">
                                            <form method="POST" action="<?= e(url_kat($halaman_ini)); ?>"
                                                  class="flex items-center justify-between gap-4 px-5 py-3 border-y bg-red-200 border-red-400 text-red-950">
                                                <input type="hidden" name="id" value="<?= (int) $k['id']; ?>">
                                                <input type="hidden" name="csrf" value="<?= e($csrf); ?>">
                                                <p class="text-sm font-semibold">Anda yakin menghapus kategori <?= e($k['nama']); ?>?</p>
                                                <div class="flex items-center gap-4 shrink-0">
                                                    <button type="submit" name="aksi" value="hapus" title="Ya, hapus" class="text-slate-800 hover:text-green-700">
                                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>
                                                    </button>
                                                    <a href="<?= e(url_kat($halaman_ini)); ?>" title="Batal" class="text-slate-800 hover:text-red-700">
                                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>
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

                <!-- ============ FORM TAMBAH / EDIT ============ -->
                <section id="form" class="bg-white rounded-2xl border border-slate-200 p-6">
                    <h2 class="text-base font-bold text-slate-900"><?= $mode_edit ? 'Edit Kategori' : 'Tambah Kategori'; ?></h2>

                    <?php if (!empty($error)): ?>
                        <div class="mt-3 bg-red-50 text-red-700 text-xs rounded-lg p-3 space-y-1">
                            <?php foreach ($error as $pesan): ?>
                                <p><?= e($pesan); ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e($url_form); ?>" class="mt-4">
                        <input type="hidden" name="csrf" value="<?= e($csrf); ?>">
                        <?php if ($mode_edit): ?>
                            <input type="hidden" name="id" value="<?= (int) $kat_edit['id']; ?>">
                        <?php endif; ?>

                        <label for="nama" class="block text-xs font-semibold text-slate-800 mb-1.5">Nama Kategori</label>
                        <input type="text" id="nama" name="nama" maxlength="<?= MAKS_NAMA; ?>" required
                               value="<?= e($input['nama']); ?>" placeholder="Masukkan nama kategori"
                               class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2.5 text-xs text-slate-700 placeholder:text-slate-400 focus:outline-none focus:border-blue-500">

                        <label for="deskripsi" class="block text-xs font-semibold text-slate-800 mt-4 mb-1.5">Deskripsi Kategori</label>
                        <textarea id="deskripsi" name="deskripsi" rows="5" maxlength="<?= MAKS_DESKRIPSI; ?>"
                                  placeholder="Masukkan penjelasan singkat tentang kategori"
                                  class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2.5 text-xs text-slate-700 placeholder:text-slate-400 focus:outline-none focus:border-blue-500"><?= e($input['deskripsi']); ?></textarea>

                        <?php if ($mode_edit): ?>
                            <button type="submit" name="aksi" value="ubah"
                                    class="w-full mt-5 py-3 rounded-lg bg-blue-600 text-white text-sm font-semibold hover:bg-blue-700">Edit Kategori</button>
                            <a href="<?= e(url_kat($halaman_ini)); ?>"
                               class="block w-full mt-3 py-3 rounded-lg border border-blue-500 bg-white text-center text-sm font-medium text-slate-700 hover:bg-blue-50">Batal</a>
                        <?php else: ?>
                            <button type="submit" name="aksi" value="tambah"
                                    class="w-full mt-5 py-3 rounded-lg bg-blue-600 text-white text-sm font-semibold hover:bg-blue-700">Tambah Kategori</button>
                        <?php endif; ?>
                    </form>
                </section>
            </div>

            <!-- Pagination -->
            <div class="flex flex-wrap items-center justify-between gap-3 mt-6 px-1">
                <p class="text-xs font-semibold text-slate-500">Menampilkan <?= count($kategori); ?> dari <?= number_format($total, 0, ',', '.'); ?></p>

                <div class="flex items-center gap-2 text-xs">
                    <?php if ($halaman_ini > 1): ?>
                        <a href="<?= e(url_kat($halaman_ini - 1)); ?>" class="px-3 h-8 flex items-center rounded-md border border-slate-300 bg-white text-slate-600 hover:bg-slate-50">Sebelumnya</a>
                    <?php else: ?>
                        <span class="px-3 h-8 flex items-center rounded-md border border-slate-200 bg-white text-slate-300 cursor-not-allowed">Sebelumnya</span>
                    <?php endif; ?>

                    <?php foreach (daftar_halaman($halaman_ini, $total_halaman) as $n): ?>
                        <?php if ($n === '...'): ?>
                            <span class="min-w-[2rem] h-8 px-2 flex items-center justify-center rounded-md border border-slate-300 bg-white text-slate-500">...</span>
                        <?php else: ?>
                            <a href="<?= e(url_kat($n)); ?>"
                               class="min-w-[2rem] h-8 px-2 flex items-center justify-center rounded-md border <?= $n === $halaman_ini ? 'border-blue-500 bg-blue-50 text-blue-600 font-semibold' : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50'; ?>">
                                <?= $n; ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <?php if ($halaman_ini < $total_halaman): ?>
                        <a href="<?= e(url_kat($halaman_ini + 1)); ?>" class="px-3 h-8 flex items-center rounded-md border border-slate-300 bg-white text-slate-600 hover:bg-slate-50">Selanjutnya</a>
                    <?php else: ?>
                        <span class="px-3 h-8 flex items-center rounded-md border border-slate-200 bg-white text-slate-300 cursor-not-allowed">Selanjutnya</span>
                    <?php endif; ?>
                </div>
            </div>

<?php layout_akhir(); ?>