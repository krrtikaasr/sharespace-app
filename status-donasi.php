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

$tab = trim((string) ($_GET['tab'] ?? 'donasi'));
if (!in_array($tab, ['donasi', 'permintaan'], true)) {
    $tab = 'donasi';
}

$myDonations = [];
$myRequests  = [];
$dbError     = null;

try {
    if (isset($db) && $db instanceof PDO) {
        $stmtDonasi = $db->prepare("
            SELECT id, nama_barang, kategori, jumlah, lokasi, kondisi, foto, status, created_at
            FROM items
            WHERE user_id = :uid
            ORDER BY created_at DESC, id DESC
        ");
        $stmtDonasi->execute([':uid' => $userId]);
        $myDonations = $stmtDonasi->fetchAll(PDO::FETCH_ASSOC);

        $stmtReq = $db->prepare("
            SELECT p.id_permintaan, p.status_verifikasi, p.tanggal_pengajuan,
                   i.id AS item_id, i.nama_barang, i.kategori, i.lokasi, i.foto
            FROM permintaan p
            JOIN items i ON p.id_barang = i.id
            WHERE p.id_penerima = :uid
            ORDER BY p.tanggal_pengajuan DESC, p.id_permintaan DESC
        ");
        $stmtReq->execute([':uid' => $userId]);
        $myRequests = $stmtReq->fetchAll(PDO::FETCH_ASSOC);
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $stmtDonasi = mysqli_prepare($conn, "
            SELECT id, nama_barang, kategori, jumlah, lokasi, kondisi, foto, status, created_at
            FROM items
            WHERE user_id = ?
            ORDER BY created_at DESC, id DESC
        ");
        mysqli_stmt_bind_param($stmtDonasi, "i", $userId);
        mysqli_stmt_execute($stmtDonasi);
        $resDonasi = mysqli_stmt_get_result($stmtDonasi);
        while ($row = mysqli_fetch_assoc($resDonasi)) {
            $myDonations[] = $row;
        }
        mysqli_stmt_close($stmtDonasi);

        $stmtReq = mysqli_prepare($conn, "
            SELECT p.id_permintaan, p.status_verifikasi, p.tanggal_pengajuan,
                   i.id AS item_id, i.nama_barang, i.kategori, i.lokasi, i.foto
            FROM permintaan p
            JOIN items i ON p.id_barang = i.id
            WHERE p.id_penerima = ?
            ORDER BY p.tanggal_pengajuan DESC, p.id_permintaan DESC
        ");
        mysqli_stmt_bind_param($stmtReq, "i", $userId);
        mysqli_stmt_execute($stmtReq);
        $resReq = mysqli_stmt_get_result($stmtReq);
        while ($row = mysqli_fetch_assoc($resReq)) {
            $myRequests[] = $row;
        }
        mysqli_stmt_close($stmtReq);
    } else {
        $dbError = "Koneksi database (\$db / \$conn) tidak ditemukan di includes/auth.php.";
    }
} catch (Throwable $ex) {
    $dbError = $ex->getMessage();
}

$statusBadge = [
    'tersedia'  => 'bg-emerald-50 text-emerald-700',
    'pending'   => 'bg-amber-50 text-amber-700',
    'menunggu'  => 'bg-amber-50 text-amber-700',
    'disetujui' => 'bg-blue-50 text-blue-700',
    'ditolak'   => 'bg-rose-50 text-rose-700',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ShareSpace - Aktivitas</title>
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

            <nav class="hidden md:flex items-center gap-1" aria-label="Navigasi utama">
                <a href="beranda.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Beranda</a>
                <a href="jelajahi.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Jelajahi</a>
                <a href="bagikan.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Bagikan</a>
                <a href="status-donasi.php" class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-[#EEF2FF] text-[#2554E8]">Aktivitas</a>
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
        <?php if ($dbError !== null): ?>
            <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                Info database: <?= e($dbError) ?>
            </div>
        <?php endif; ?>

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div>
                <h1 class="text-[28px] lg:text-[32px] font-bold text-slate-900 tracking-tight">
                    Aktivitas Saya
                </h1>
                <p class="text-[13px] lg:text-sm text-slate-500 mt-1">
                    Pantau barang yang kamu bagikan dan riwayat permintaan barang.
                </p>
            </div>

            <a href="bagikan.php" class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors shrink-0">
                + Bagikan Barang
            </a>
        </div>

        <!-- Tabs -->
        <div class="flex items-center gap-2 mb-6">
            <a href="status-donasi.php?tab=donasi"
               class="px-4 py-2.5 rounded-xl text-xs font-semibold transition-colors <?= $tab === 'donasi' ? 'bg-[#2554E8] text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'; ?>">
                Donasi Saya (<?= count($myDonations) ?>)
            </a>
            <a href="status-donasi.php?tab=permintaan"
               class="px-4 py-2.5 rounded-xl text-xs font-semibold transition-colors <?= $tab === 'permintaan' ? 'bg-[#2554E8] text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'; ?>">
                Permintaan Saya (<?= count($myRequests) ?>)
            </a>
        </div>

        <?php if ($tab === 'donasi'): ?>
            <?php if (empty($myDonations)): ?>
                <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center">
                    <p class="text-sm font-semibold text-slate-800">Kamu belum membagikan barang apa pun.</p>
                    <p class="text-xs text-slate-500 mt-1">Mulai donasikan barang layak pakai agar bermanfaat bagi orang lain.</p>
                    <a href="bagikan.php" class="inline-block mt-4 px-4 py-2 rounded-xl bg-[#EEF2FF] text-[#2554E8] text-xs font-semibold hover:bg-blue-100 transition-colors">
                        Bagikan Barang Sekarang
                    </a>
                </div>
            <?php else: ?>
                <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php foreach ($myDonations as $d):
                        $fotoPath = (!empty($d['foto']) && file_exists(__DIR__ . '/uploads/' . basename($d['foto'])))
                            ? 'uploads/' . basename($d['foto'])
                            : 'assets/roti-gandum.png';
                        $stLower = strtolower((string) ($d['status'] ?? 'tersedia'));
                        $badgeClass = $statusBadge[$stLower] ?? 'bg-slate-100 text-slate-700';
                    ?>
                        <article class="bg-white rounded-2xl border border-slate-200/80 p-4 flex items-center gap-4 shadow-2xs">
                            <img src="<?= e($fotoPath) ?>" alt="<?= e($d['nama_barang']) ?>" class="w-20 h-20 rounded-xl object-cover bg-slate-100 shrink-0">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <h2 class="text-sm font-bold text-slate-900 truncate"><?= e($d['nama_barang']) ?></h2>
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-semibold shrink-0 <?= $badgeClass ?>">
                                        <?= e(ucfirst((string) ($d['status'] ?: 'Tersedia'))) ?>
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    <?= e($d['kategori'] ?: 'Lainnya') ?> · <?= max(1, (int) ($d['jumlah'] ?? 1)) ?> unit
                                </p>
                                <p class="text-xs text-slate-500 mt-1 truncate">
                                    Lokasi: <?= e($d['lokasi'] ?: '-') ?> · Kondisi: <?= e($d['kondisi'] ?: '-') ?>
                                </p>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        <?php else: ?>
            <?php if (empty($myRequests)): ?>
                <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center">
                    <p class="text-sm font-semibold text-slate-800">Belum ada permintaan barang yang diajukan.</p>
                    <p class="text-xs text-slate-500 mt-1">Jelajahi barang tersedia untuk mengajukan permintaan.</p>
                    <a href="jelajahi.php" class="inline-block mt-4 px-4 py-2 rounded-xl bg-[#EEF2FF] text-[#2554E8] text-xs font-semibold hover:bg-blue-100 transition-colors">
                        Jelajahi Barang
                    </a>
                </div>
            <?php else: ?>
                <section class="bg-white rounded-2xl border border-slate-200/80 overflow-x-auto shadow-2xs">
                    <table class="w-full text-left min-w-[540px]">
                        <thead>
                            <tr class="text-xs text-slate-500 border-b border-slate-100">
                                <th class="font-semibold px-5 py-3.5">Barang</th>
                                <th class="font-semibold px-4 py-3.5">Kategori</th>
                                <th class="font-semibold px-4 py-3.5">Lokasi</th>
                                <th class="font-semibold px-4 py-3.5">Tanggal</th>
                                <th class="font-semibold px-5 py-3.5">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myRequests as $req):
                                $stRaw = (string) ($req['status_verifikasi'] ?? 'Pending');
                                $stKey = strtolower($stRaw);
                                $badgeClass = $statusBadge[$stKey] ?? 'bg-slate-100 text-slate-700';
                            ?>
                                <tr class="border-t border-slate-100 text-xs">
                                    <td class="px-5 py-3.5 font-semibold text-slate-900">
                                        <a href="ajukan-permintaan.php?id=<?= (int) $req['item_id'] ?>" class="hover:text-[#2554E8]">
                                            <?= e($req['nama_barang']) ?>
                                        </a>
                                    </td>
                                    <td class="px-4 py-3.5 text-slate-600"><?= e($req['kategori'] ?: '-') ?></td>
                                    <td class="px-4 py-3.5 text-slate-600"><?= e($req['lokasi'] ?: '-') ?></td>
                                    <td class="px-4 py-3.5 text-slate-500"><?= e($req['tanggal_pengajuan'] ?: '-') ?></td>
                                    <td class="px-5 py-3.5">
                                        <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-semibold <?= $badgeClass ?>">
                                            <?= e($stRaw) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php endif; ?>
        <?php endif; ?>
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

        <a href="bagikan.php" class="flex flex-col items-center gap-1 text-slate-400 hover:text-slate-600 py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v8m-4-4h8"/>
            </svg>
            <span class="text-[10px] font-medium">Bagikan</span>
        </a>

        <a href="status-donasi.php" class="flex flex-col items-center gap-1 text-[#2554E8] py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
            </svg>
            <span class="text-[10px] font-semibold">Aktivitas</span>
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