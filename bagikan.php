<?php
require_once __DIR__ . '/includes/auth.php';
wajib_login();

if (!function_exists('e')) {
    function e($teks) {
        return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('current_user_id')) {
    function current_user_id() {
        return (int) ($_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? 0);
    }
}

$userId   = current_user_id();
$username = $_SESSION['user']['nama'] ?? $_SESSION['nama'] ?? 'Pengguna';

$kata     = preg_split('/\s+/', trim($username));
$initials = count($kata) > 1
    ? strtoupper(substr($kata[0], 0, 1) . substr(end($kata), 0, 1))
    : strtoupper(substr($kata[0] ?? 'U', 0, 2));

$categories = ['Makanan', 'Pakaian', 'Elektronik', 'Alat Tulis', 'Furnitur', 'Lainnya'];

$namaBarang = trim((string) ($_POST['nama_barang'] ?? ''));
$kategori   = trim((string) ($_POST['kategori'] ?? 'Makanan'));
$jumlah     = max(1, (int) ($_POST['jumlah'] ?? 1));
$lokasi     = trim((string) ($_POST['lokasi'] ?? ''));
$kondisi    = trim((string) ($_POST['kondisi'] ?? ''));
$deskripsi  = trim((string) ($_POST['deskripsi'] ?? ''));

$errors     = [];
$successMsg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($namaBarang === '') {
        $errors[] = 'Nama barang wajib diisi.';
    }
    if (!in_array($kategori, $categories, true)) {
        $errors[] = 'Kategori barang tidak valid.';
    }
    if ($jumlah < 1) {
        $errors[] = 'Jumlah barang minimal 1.';
    }
    if ($lokasi === '') {
        $errors[] = 'Lokasi pengambilan/penyerahan wajib diisi.';
    }
    if ($kondisi === '') {
        $errors[] = 'Kondisi barang wajib diisi.';
    }

    $fotoFilename = null;
    if (isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Gagal mengunggah foto barang.';
        } else {
            $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo((string) $_FILES['foto']['name'], PATHINFO_EXTENSION));
            $maxSize = 3 * 1024 * 1024; // 3 MB

            if (!in_array($ext, $allowedExt, true)) {
                $errors[] = 'Format foto harus JPG, JPEG, PNG, atau WEBP.';
            } elseif ((int) $_FILES['foto']['size'] > $maxSize) {
                $errors[] = 'Ukuran foto maksimal 3 MB.';
            } else {
                $uploadDir = __DIR__ . '/uploads';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }

                $fotoFilename = 'donasi_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $destPath = $uploadDir . '/' . $fotoFilename;

                if (!move_uploaded_file((string) $_FILES['foto']['tmp_name'], $destPath)) {
                    $errors[] = 'Tidak dapat menyimpan file foto ke folder uploads.';
                    $fotoFilename = null;
                }
            }
        }
    }

    if (empty($errors)) {
        try {
            if (isset($db) && $db instanceof PDO) {
                $stmt = $db->prepare("
                    INSERT INTO items (user_id, nama_barang, kategori, kondisi, deskripsi, jumlah, lokasi, foto, status, created_at)
                    VALUES (:user_id, :nama_barang, :kategori, :kondisi, :deskripsi, :jumlah, :lokasi, :foto, 'tersedia', NOW())
                ");
                $stmt->execute([
                    ':user_id'     => $userId,
                    ':nama_barang' => $namaBarang,
                    ':kategori'    => $kategori,
                    ':kondisi'     => $kondisi,
                    ':deskripsi'   => $deskripsi !== '' ? $deskripsi : null,
                    ':jumlah'      => $jumlah,
                    ':lokasi'      => $lokasi,
                    ':foto'        => $fotoFilename,
                ]);
            } elseif (isset($conn) && $conn instanceof mysqli) {
                $stmt = mysqli_prepare($conn, "
                    INSERT INTO items (user_id, nama_barang, kategori, kondisi, deskripsi, jumlah, lokasi, foto, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'tersedia', NOW())
                ");
                $descParam = $deskripsi !== '' ? $deskripsi : null;
                mysqli_stmt_bind_param(
                    $stmt,
                    "issssiss",
                    $userId,
                    $namaBarang,
                    $kategori,
                    $kondisi,
                    $descParam,
                    $jumlah,
                    $lokasi,
                    $fotoFilename
                );
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            } else {
                throw new RuntimeException("Koneksi database (\$db / \$conn) tidak ditemukan di includes/auth.php.");
            }

            $successMsg = 'Barang berhasil dibagikan dan tersimpan ke tabel items.';
            $namaBarang = '';
            $kategori   = 'Makanan';
            $jumlah     = 1;
            $lokasi     = '';
            $kondisi    = '';
            $deskripsi  = '';
        } catch (Throwable $ex) {
            if ($fotoFilename !== null && file_exists(__DIR__ . '/uploads/' . $fotoFilename)) {
                unlink(__DIR__ . '/uploads/' . $fotoFilename);
            }
            $errors[] = 'Gagal menyimpan donasi: ' . $ex->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ShareSpace - Bagikan Barang</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
        }
    </style>
</head>
<body class="min-h-screen text-slate-800">

    <!-- Top Navigation Bar -->
    <header class="sticky top-0 z-30 bg-white border-b border-slate-200/80">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="beranda.php" class="flex items-center gap-2.5 shrink-0">
                <div class="w-9 h-9 rounded-xl bg-[#2554E8] flex items-center justify-center shadow-xs">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                        <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" transform="translate(3.5, -1) scale(0.65)" />
                        <path d="M2 14.5l3.5 3.5" />
                        <path d="M4.5 17l3.5-3.5a2 2 0 0 1 2.8 0l1.2 1.2a2 2 0 0 0 2.8 0l3.7-3.7a1.8 1.8 0 0 1 2.5 2.5l-5.3 5.3a4 4 0 0 1-2.8 1.2H7.5" />
                        <path d="M9.5 15.5h3" />
                    </svg>
                </div>
                <span class="text-[19px] font-bold text-slate-900 tracking-tight">ShareSpace</span>
            </a>

            <!-- Menu Desktop -->
            <nav class="hidden md:flex items-center gap-1" aria-label="Navigasi utama">
                <a href="beranda.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Beranda</a>
                <a href="jelajahi.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Jelajahi</a>
                <a href="bagikan.php" class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-[#EEF2FF] text-[#2554E8]">Bagikan</a>
                <a href="status-donasi.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Aktivitas</a>
                <a href="profil.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Profil</a>
            </nav>

            <div class="flex items-center gap-2.5 shrink-0">
                <a href="status-donasi.php" class="relative w-10 h-10 rounded-full border border-slate-200 bg-white flex items-center justify-center text-slate-700 hover:bg-slate-50 transition-colors" aria-label="Notifikasi">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                    </svg>
                    <span class="absolute top-2 right-2.5 w-2 h-2 rounded-full bg-[#2554E8] ring-2 ring-white"></span>
                </a>

                <a href="profil.php" class="w-10 h-10 rounded-full bg-[#EEF2FF] text-[#2554E8] text-xs font-bold flex items-center justify-center hover:bg-blue-100 transition-colors">
                    <?= e($initials) ?>
                </a>

                <a href="keluar.php" class="hidden sm:inline-flex px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition-colors">
                    Keluar
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-24 md:pb-12">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200/90 p-6 sm:p-8 shadow-2xs">
                <div class="mb-6">
                    <h1 class="text-[26px] lg:text-[30px] font-bold text-slate-900 tracking-tight">
                        Bagikan Barang
                    </h1>
                    <p class="text-[13px] lg:text-sm text-slate-500 mt-1">
                        Lengkapi detail barang layak pakai yang ingin kamu donasikan.
                    </p>
                </div>

                <?php if ($successMsg !== null): ?>
                    <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800 flex items-center justify-between gap-3">
                        <span><?= e($successMsg) ?></span>
                        <a href="status-donasi.php?tab=donasi" class="font-semibold underline whitespace-nowrap">
                            Lihat Donasi Saya
                        </a>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800 space-y-1">
                        <?php foreach ($errors as $err): ?>
                            <p><?= e($err) ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form action="bagikan.php" method="post" enctype="multipart/form-data" class="space-y-5">
                    <div>
                        <label for="nama_barang" class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Nama Barang <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="nama_barang"
                            name="nama_barang"
                            value="<?= e($namaBarang) ?>"
                            required
                            placeholder="Contoh: Buku Pemrograman Dasar, Lampu Belajar"
                            class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-800 focus:border-[#2554E8] focus:outline-none"
                        >
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="kategori" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Kategori <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="kategori"
                                name="kategori"
                                class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-800 focus:border-[#2554E8] focus:outline-none"
                            >
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= e($cat) ?>" <?= $kategori === $cat ? 'selected' : '' ?>>
                                        <?= e($cat) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="jumlah" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Jumlah <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="number"
                                id="jumlah"
                                name="jumlah"
                                min="1"
                                value="<?= (int) $jumlah ?>"
                                required
                                class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-800 focus:border-[#2554E8] focus:outline-none"
                            >
                        </div>

                        <div>
                            <label for="kondisi" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Kondisi Barang <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="kondisi"
                                name="kondisi"
                                value="<?= e($kondisi) ?>"
                                required
                                placeholder="Contoh: Layak pakai, Terawat"
                                class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-800 focus:border-[#2554E8] focus:outline-none"
                            >
                        </div>
                    </div>

                    <div>
                        <label for="lokasi" class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Lokasi / Area <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="lokasi"
                            name="lokasi"
                            value="<?= e($lokasi) ?>"
                            required
                            placeholder="Contoh: Jimbaran, Denpasar"
                            class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-800 focus:border-[#2554E8] focus:outline-none"
                        >
                    </div>

                    <div>
                        <label for="deskripsi" class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Deskripsi Tambahan
                        </label>
                        <textarea
                            id="deskripsi"
                            name="deskripsi"
                            rows="3"
                            placeholder="Jelaskan kelengkapan, ukuran, atau catatan pengambilan barang..."
                            class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-800 focus:border-[#2554E8] focus:outline-none"
                        ><?= e($deskripsi) ?></textarea>
                    </div>

                    <div>
                        <label for="foto" class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Foto Barang (JPG, PNG, WEBP · Maks. 3 MB)
                        </label>
                        <input
                            type="file"
                            id="foto"
                            name="foto"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            class="block w-full text-xs text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-[#EEF2FF] file:text-[#2554E8] hover:file:bg-blue-100"
                        >
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-3">
                        <a href="beranda.php" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                            Batal
                        </a>
                        <button
                            type="submit"
                            class="px-5 py-2.5 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors"
                        >
                            Publikasikan Donasi
                        </button>
                    </div>
                </form>
            </div>

            <!-- Panduan Singkat -->
            <aside class="lg:col-span-4 bg-[#F3F6FD] rounded-2xl p-6 space-y-4">
                <h2 class="text-[16px] font-bold text-slate-900">Catatan Sebelum Membagikan</h2>
                <ul class="space-y-2.5 text-xs text-slate-600 leading-relaxed list-disc pl-4">
                    <li>Pastikan barang dalam kondisi bersih dan layak pakai.</li>
                    <li>Cantumkan lokasi yang jelas agar proses koordinasi atau pengambilan lebih mudah.</li>
                    <li>Barang yang baru diunggah langsung berstatus <span class="font-semibold text-slate-800">Tersedia</span> dan muncul di daftar Jelajahi.</li>
                </ul>
            </aside>
        </div>
    </main>

    <!-- Bottom Navigation Bar (Mobile only) -->
    <nav class="md:hidden fixed bottom-0 inset-x-0 bg-white border-t border-slate-100 px-3 py-2 flex items-center justify-around z-30">
        <a href="beranda.php" class="flex flex-col items-center gap-1 text-slate-400 hover:text-slate-600 py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
            </svg>
            <span class="text-[10px] font-medium">Beranda</span>
        </a>

        <a href="jelajahi.php" class="flex flex-col items-center gap-1 text-slate-400 hover:text-slate-600 py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.5 9.5l-2 5-5 2 2-5 5-2z"/>
            </svg>
            <span class="text-[10px] font-medium">Jelajahi</span>
        </a>

        <a href="bagikan.php" class="flex flex-col items-center gap-1 text-[#2554E8] py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v8m-4-4h8"/>
            </svg>
            <span class="text-[10px] font-semibold">Bagikan</span>
        </a>

        <a href="status-donasi.php" class="flex flex-col items-center gap-1 text-slate-400 hover:text-slate-600 py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
            </svg>
            <span class="text-[10px] font-medium">Aktivitas</span>
        </a>

        <a href="profil.php" class="flex flex-col items-center gap-1 text-slate-400 hover:text-slate-600 py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
            <span class="text-[10px] font-medium">Profil</span>
        </a>
    </nav>
</body>
</html>