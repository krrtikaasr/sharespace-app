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

$itemId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$from   = trim((string) ($_GET['from'] ?? ''));

$backUrl = 'jelajahi.php';
if ($from === 'beranda') {
    $backUrl = 'beranda.php';
} elseif ($from === 'aktivitas') {
    $backUrl = 'status-donasi.php';
}

$barang        = null;
$sumberTabel   = 'items';
$jumlahRequest = 0;
$dbError       = null;

if ($itemId > 0) {
    try {
        if (isset($db) && $db instanceof PDO) {
            // 1. Cari di tabel items (utama)
            $stmt = $db->prepare("
                SELECT i.id, i.user_id, i.nama_barang, i.kategori, i.jumlah, i.lokasi, i.kondisi,
                       i.deskripsi, i.foto, i.status, i.created_at, u.nama AS nama_pemberi
                FROM items i
                LEFT JOIN users u ON u.id = i.user_id
                WHERE i.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $itemId]);
            $barang = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

            // 2. Fallback ke tabel donations jika tidak ditemukan di items
            if (!$barang) {
                $stmt2 = $db->prepare("
                    SELECT d.id, d.user_id, d.nama_barang, d.kategori, d.jumlah, d.lokasi, d.kondisi,
                           d.deskripsi, d.foto, d.status, d.created_at, u.nama AS nama_pemberi
                    FROM donations d
                    LEFT JOIN users u ON u.id = d.user_id
                    WHERE d.id = :id
                    LIMIT 1
                ");
                $stmt2->execute([':id' => $itemId]);
                $barang = $stmt2->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($barang) {
                    $sumberTabel = 'donations';
                }
            }

            if ($barang && (int) $barang['user_id'] === $userId) {
                try {
                    $stReq = $db->prepare("SELECT COUNT(*) FROM requests WHERE donation_id = :id AND status = 'menunggu'");
                    $stReq->execute([':id' => $itemId]);
                    $jumlahRequest = (int) $stReq->fetchColumn();
                } catch (Throwable $ignore) {}
            }
        } elseif (isset($conn) && $conn instanceof mysqli) {
            $stmt = mysqli_prepare($conn, "
                SELECT i.id, i.user_id, i.nama_barang, i.kategori, i.jumlah, i.lokasi, i.kondisi,
                       i.deskripsi, i.foto, i.status, i.created_at, u.nama AS nama_pemberi
                FROM items i
                LEFT JOIN users u ON u.id = i.user_id
                WHERE i.id = ?
                LIMIT 1
            ");
            mysqli_stmt_bind_param($stmt, "i", $itemId);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $barang = mysqli_fetch_assoc($res) ?: null;
            mysqli_stmt_close($stmt);
        }
    } catch (Throwable $ex) {
        $dbError = $ex->getMessage();
    }
}

$fotoPath = 'assets/roti-gandum.png';
if ($barang && !empty($barang['foto'])) {
    $rawFoto = trim((string) $barang['foto']);
    if (preg_match('#^https?://#i', $rawFoto)) {
        $fotoPath = $rawFoto;
    } elseif (file_exists(__DIR__ . '/' . ltrim($rawFoto, '/'))) {
        $fotoPath = ltrim($rawFoto, '/');
    } elseif (file_exists(__DIR__ . '/uploads/' . basename($rawFoto))) {
        $fotoPath = 'uploads/' . basename($rawFoto);
    } elseif (file_exists(__DIR__ . '/assets/uploads/' . basename($rawFoto))) {
        $fotoPath = 'assets/uploads/' . basename($rawFoto);
    }
}

$isOwner = $barang && ((int) ($barang['user_id'] ?? 0) === $userId);
if ($isOwner && $from === '') {
    $backUrl = 'status-donasi.php';
}

$namaPemberi = trim((string) ($barang['nama_pemberi'] ?? ''));
if ($namaPemberi === '') {
    $namaPemberi = 'Pengguna ShareSpace';
}
$kataPemberi     = preg_split('/\s+/', $namaPemberi);
$inisialPemberi  = count($kataPemberi) > 1
    ? strtoupper(substr($kataPemberi[0], 0, 1) . substr(end($kataPemberi), 0, 1))
    : strtoupper(substr($kataPemberi[0] ?? 'P', 0, 2));

$tanggalPosting = '-';
if ($barang && !empty($barang['created_at'])) {
    $ts = strtotime((string) $barang['created_at']);
    if ($ts) {
        $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $tanggalPosting = date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ShareSpace - <?= $barang ? e($barang['nama_barang']) : 'Detail Barang' ?></title>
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

            <nav class="hidden md:flex items-center gap-1" aria-label="Navigasi utama">
                <a href="beranda.php" class="px-3.5 py-2 rounded-xl text-sm font-medium <?= $from === 'beranda' ? 'bg-[#EEF2FF] text-[#2554E8] font-semibold' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' ?> transition-colors">Beranda</a>
                <a href="jelajahi.php" class="px-3.5 py-2 rounded-xl text-sm font-medium <?= ($from !== 'beranda' && !$isOwner) ? 'bg-[#EEF2FF] text-[#2554E8] font-semibold' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' ?> transition-colors">Jelajahi</a>
                <a href="bagikan.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Bagikan</a>
                <a href="status-donasi.php" class="px-3.5 py-2 rounded-xl text-sm font-medium <?= $isOwner ? 'bg-[#EEF2FF] text-[#2554E8] font-semibold' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' ?> transition-colors">Aktivitas</a>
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

    <main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-28 md:pb-12">
        <div class="mb-5">
            <a href="<?= e($backUrl) ?>" class="inline-flex items-center gap-2 text-xs sm:text-sm font-semibold text-slate-600 hover:text-[#2554E8] transition-colors">
                <span class="w-8 h-8 rounded-full bg-white border border-slate-200 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7"/>
                    </svg>
                </span>
                Kembali
            </a>
        </div>

        <?php if ($dbError !== null): ?>
            <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                Info database: <?= e($dbError) ?>
            </div>
        <?php endif; ?>

        <?php if (!$barang): ?>
            <div class="bg-white rounded-3xl border border-slate-200 p-10 text-center">
                <p class="text-base font-bold text-slate-800">Data barang tidak ditemukan.</p>
                <p class="text-xs text-slate-500 mt-1">Barang mungkin sudah tidak tersedia atau tautan tidak valid.</p>
                <a href="jelajahi.php" class="inline-block mt-5 px-5 py-2.5 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors">
                    Jelajahi Barang Lain
                </a>
            </div>
        <?php else: ?>
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <div class="grid grid-cols-1 md:grid-cols-12">
                    <!-- Foto Barang -->
                    <div class="md:col-span-6 bg-slate-100 aspect-[4/3] md:aspect-auto md:min-h-[360px] overflow-hidden">
                        <img
                            src="<?= e($fotoPath) ?>"
                            alt="<?= e($barang['nama_barang']) ?>"
                            class="w-full h-full object-cover"
                        >
                    </div>

                    <!-- Informasi Barang -->
                    <div class="md:col-span-6 p-5 sm:p-7 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-3">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-600">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    <?= e(ucfirst((string) ($barang['status'] ?: 'Tersedia'))) ?>
                                </span>
                                <span class="text-xs font-semibold text-[#2554E8] bg-[#EEF2FF] px-3 py-1 rounded-full">
                                    Gratis · <?= max(1, (int) ($barang['jumlah'] ?? 1)) ?> unit
                                </span>
                            </div>

                            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 leading-snug">
                                <?= e($barang['nama_barang']) ?>
                            </h1>

                            <!-- Pemberi Barang -->
                            <div class="mt-4 pt-4 border-t border-slate-100 flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full bg-amber-100 text-amber-700 text-xs font-bold flex items-center justify-center shrink-0">
                                    <?= e($inisialPemberi) ?>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-[11px] text-slate-400">Dibagikan oleh</p>
                                    <p class="text-sm font-semibold text-slate-800 truncate"><?= e($namaPemberi) ?></p>
                                </div>
                            </div>

                            <!-- Grid Spesifikasi -->
                            <div class="grid grid-cols-2 gap-2.5 mt-5">
                                <div class="rounded-2xl border border-slate-100 bg-slate-50/70 p-3">
                                    <p class="text-[11px] text-slate-400">Kategori</p>
                                    <p class="text-xs font-semibold text-slate-800 mt-0.5"><?= e($barang['kategori'] ?: 'Lainnya') ?></p>
                                </div>
                                <div class="rounded-2xl border border-slate-100 bg-slate-50/70 p-3">
                                    <p class="text-[11px] text-slate-400">Kondisi</p>
                                    <p class="text-xs font-semibold text-slate-800 mt-0.5"><?= e($barang['kondisi'] ?: 'Baik') ?></p>
                                </div>
                                <div class="rounded-2xl border border-slate-100 bg-slate-50/70 p-3">
                                    <p class="text-[11px] text-slate-400">Lokasi</p>
                                    <p class="text-xs font-semibold text-slate-800 mt-0.5 truncate"><?= e($barang['lokasi'] ?: 'Jimbaran') ?></p>
                                </div>
                                <div class="rounded-2xl border border-slate-100 bg-slate-50/70 p-3">
                                    <p class="text-[11px] text-slate-400">Diposting</p>
                                    <p class="text-xs font-semibold text-slate-800 mt-0.5"><?= e($tanggalPosting) ?></p>
                                </div>
                            </div>

                            <!-- Deskripsi -->
                            <div class="mt-5">
                                <h2 class="text-xs font-bold uppercase tracking-wide text-slate-400 mb-1.5">Deskripsi Barang</h2>
                                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                                    <?= !empty($barang['deskripsi']) ? nl2br(e($barang['deskripsi'])) : 'Tidak ada deskripsi tambahan dari pemberi barang.' ?>
                                </p>
                            </div>
                        </div>

                        <!-- Tombol Aksi -->
                        <div class="mt-6 pt-5 border-t border-slate-100">
                            <?php if ($isOwner): ?>
                                <div class="rounded-2xl border border-slate-200 p-3.5 flex items-center justify-between gap-3">
                                    <div>
                                        <p class="text-xs font-semibold text-slate-800">Permintaan masuk</p>
                                        <p class="text-[11px] text-slate-500 mt-0.5">
                                            <?= $jumlahRequest > 0 ? $jumlahRequest . ' orang tertarik dengan barang ini' : 'Belum ada permintaan masuk' ?>
                                        </p>
                                    </div>
                                    <a href="status-donasi.php" class="px-4 py-2 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors shrink-0">
                                        Kelola
                                    </a>
                                </div>
                            <?php else: ?>
                                <a href="ajukan-permintaan.php?id=<?= (int) $barang['id'] ?>"
                                   class="w-full py-3.5 px-5 rounded-2xl bg-[#2554E8] hover:bg-blue-700 active:scale-[0.99] text-white text-sm font-semibold flex items-center justify-center gap-2 shadow-sm transition-all">
                                    <span>Ajukan Permintaan</span>
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-7-7 7 7-7 7"/>
                                    </svg>
                                </a>
                                <p class="text-center text-[11px] text-slate-400 mt-2">
                                    Berbagi, bukan berbelanja. Barang ini 100% gratis.
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <nav class="md:hidden fixed bottom-0 inset-x-0 bg-white border-t border-slate-100 px-3 py-2 flex items-center justify-around z-30">
        <a href="beranda.php" class="flex flex-col items-center gap-1 <?= $from === 'beranda' ? 'text-[#2554E8]' : 'text-slate-400 hover:text-slate-600' ?> py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
            </svg>
            <span class="text-[10px] font-medium">Beranda</span>
        </a>

        <a href="jelajahi.php" class="flex flex-col items-center gap-1 <?= ($from !== 'beranda' && !$isOwner) ? 'text-[#2554E8]' : 'text-slate-400 hover:text-slate-600' ?> py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.5 9.5l-2 5-5 2 2-5 5-2z"/>
            </svg>
            <span class="text-[10px] font-semibold">Jelajahi</span>
        </a>

        <a href="bagikan.php" class="flex flex-col items-center gap-1 text-slate-400 hover:text-slate-600 py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v8m-4-4h8"/>
            </svg>
            <span class="text-[10px] font-medium">Bagikan</span>
        </a>

        <a href="status-donasi.php" class="flex flex-col items-center gap-1 <?= $isOwner ? 'text-[#2554E8]' : 'text-slate-400 hover:text-slate-600' ?> py-1 px-2">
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