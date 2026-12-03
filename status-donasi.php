<?php
date_default_timezone_set('Asia/Makassar');
require_once __DIR__ . '/includes/auth.php';
wajib_login();

if (!function_exists('e')) {
    function e($teks) {
        return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('current_user_id')) {
    function current_user_id() {
        return (int) ($_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? $_SESSION['id_user'] ?? 0);
    }
}

$userId   = current_user_id();
$username = $_SESSION['user']['nama'] ?? $_SESSION['nama'] ?? 'Pengguna';

$kata     = preg_split('/\s+/', trim($username));
$initials = count($kata) > 1
    ? strtoupper(substr($kata[0], 0, 1) . substr(end($kata), 0, 1))
    : strtoupper(substr($kata[0] ?? 'U', 0, 2));

$tab        = (isset($_GET['tab']) && $_GET['tab'] === 'permintaan') ? 'permintaan' : 'donasi';
$successMsg = null;
$errors     = [];

if (isset($_GET['edited']) && $_GET['edited'] === '1') {
    $successMsg = 'Data donasi berhasil diperbarui!';
} elseif (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
    $successMsg = 'Barang donasi berhasil dihapus.';
}

$getColumns = function ($table) use (&$db, &$conn) {
    $cols = [];
    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->query("SHOW COLUMNS FROM `{$table}`");
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $cols[] = $r['Field'];
        }
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}`");
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) $cols[] = $r['Field'];
            mysqli_free_result($res);
        }
    }
    return $cols;
};

$tableExists = function ($table) use (&$db, &$conn) {
    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->prepare("SHOW TABLES LIKE :tbl");
        $stmt->execute([':tbl' => $table]);
        return (bool) $stmt->fetchColumn();
    }
    if (isset($conn) && $conn instanceof mysqli) {
        $esc = mysqli_real_escape_string($conn, $table);
        $res = mysqli_query($conn, "SHOW TABLES LIKE '{$esc}'");
        $ok  = $res && mysqli_num_rows($res) > 0;
        if ($res) mysqli_free_result($res);
        return $ok;
    }
    return false;
};

$resolveEnumValue = function ($table, $column, array $candidates, $fallbackDefault) use (&$db, &$conn) {
    $colInfo = null;
    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        $colInfo = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        $colInfo = $res ? mysqli_fetch_assoc($res) : null;
        if ($res) mysqli_free_result($res);
    }
    if (!$colInfo || empty($colInfo['Type'])) return $fallbackDefault;
    $type = (string) $colInfo['Type'];
    if (stripos($type, 'enum(') !== 0) return $candidates[0] ?? $fallbackDefault;
    preg_match_all("/'([^']+)'/", $type, $matches);
    $allowed = $matches[1] ?? [];
    foreach ($candidates as $cand) {
        foreach ($allowed as $opt) {
            if (strcasecmp($cand, $opt) === 0) return $opt;
        }
    }
    return $colInfo['Default'] ?? ($allowed[0] ?? $fallbackDefault);
};

// Proses Edit / Hapus Donasi langsung dari status-donasi.php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $userId > 0) {
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'edit_donation') {
        $itemId     = (int) ($_POST['item_id'] ?? 0);
        $namaBarang = trim((string) ($_POST['nama_barang'] ?? ''));
        $kategori   = trim((string) ($_POST['kategori'] ?? 'Lainnya'));
        $jumlah     = max(1, (int) ($_POST['jumlah'] ?? 1));
        $kondisi    = trim((string) ($_POST['kondisi'] ?? 'Bagus'));
        $lokasi     = trim((string) ($_POST['lokasi'] ?? ''));
        $deskripsi  = trim((string) ($_POST['deskripsi'] ?? ''));
        $statusReq  = strtolower(trim((string) ($_POST['status'] ?? 'tersedia')));

        if ($itemId <= 0 || $namaBarang === '') {
            $errors[] = 'Nama barang wajib diisi.';
        } else {
            try {
                $itemCols   = $getColumns('items');
                $statusSafe = $statusReq === 'habis'
                    ? $resolveEnumValue('items', 'status', ['habis', 'selesai', 'tersedia'], 'habis')
                    : $resolveEnumValue('items', 'status', ['tersedia', 'Tersedia'], 'tersedia');

                $fieldMap = [
                    'nama_barang' => $namaBarang,
                    'kategori'    => $kategori,
                    'jumlah'      => $jumlah,
                    'kondisi'     => $kondisi,
                    'lokasi'      => $lokasi,
                    'deskripsi'   => $deskripsi,
                    'status'      => $statusSafe,
                ];

                $setClauses = [];
                $vals       = [];
                $types      = '';
                foreach ($fieldMap as $col => $val) {
                    if (in_array($col, $itemCols, true)) {
                        $setClauses[] = "`{$col}` = ?";
                        $vals[]       = $val;
                        $types       .= is_int($val) ? 'i' : 's';
                    }
                }

                if (!empty($setClauses)) {
                    $vals[] = $itemId;
                    $vals[] = $userId;
                    $types .= 'ii';
                    $sqlUpd = "UPDATE items SET " . implode(', ', $setClauses) . " WHERE id = ? AND user_id = ?";
                    if (isset($db) && $db instanceof PDO) {
                        $db->prepare($sqlUpd)->execute($vals);
                    } elseif (isset($conn) && $conn instanceof mysqli) {
                        $stU = mysqli_prepare($conn, $sqlUpd);
                        mysqli_stmt_bind_param($stU, $types, ...$vals);
                        mysqli_stmt_execute($stU);
                        mysqli_stmt_close($stU);
                    }
                }

                if ($tableExists('donations')) {
                    $donCols   = $getColumns('donations');
                    $donStatus = $statusReq === 'habis'
                        ? $resolveEnumValue('donations', 'status', ['selesai', 'habis', 'tersedia'], 'selesai')
                        : $resolveEnumValue('donations', 'status', ['tersedia', 'Tersedia'], 'tersedia');
                    $fieldMap['status'] = $donStatus;

                    $dSet   = [];
                    $dVals  = [];
                    $dTypes = '';
                    foreach ($fieldMap as $col => $val) {
                        if (in_array($col, $donCols, true)) {
                            $dSet[]   = "`{$col}` = ?";
                            $dVals[]  = $val;
                            $dTypes  .= is_int($val) ? 'i' : 's';
                        }
                    }
                    if (!empty($dSet)) {
                        $dVals[] = $itemId;
                        $dVals[] = $userId;
                        $dTypes .= 'ii';
                        $sqlDon  = "UPDATE donations SET " . implode(', ', $dSet) . " WHERE id = ? AND user_id = ?";
                        if (isset($db) && $db instanceof PDO) {
                            $db->prepare($sqlDon)->execute($dVals);
                        } elseif (isset($conn) && $conn instanceof mysqli) {
                            $stD = mysqli_prepare($conn, $sqlDon);
                            mysqli_stmt_bind_param($stD, $dTypes, ...$dVals);
                            mysqli_stmt_execute($stD);
                            mysqli_stmt_close($stD);
                        }
                    }
                }

                header('Location: status-donasi.php?tab=donasi&edited=1');
                exit;
            } catch (Throwable $ex) {
                $errors[] = 'Gagal memperbarui donasi: ' . $ex->getMessage();
            }
        }
    } elseif ($action === 'delete_donation') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        if ($itemId > 0) {
            try {
                if (isset($db) && $db instanceof PDO) {
                    $db->prepare("DELETE FROM permintaan WHERE id_barang = ?")->execute([$itemId]);
                    if ($tableExists('requests')) {
                        $db->prepare("DELETE FROM requests WHERE donation_id = ?")->execute([$itemId]);
                    }
                    $db->prepare("DELETE FROM items WHERE id = ? AND user_id = ?")->execute([$itemId, $userId]);
                    if ($tableExists('donations')) {
                        $db->prepare("DELETE FROM donations WHERE id = ? AND user_id = ?")->execute([$itemId, $userId]);
                    }
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $s1 = mysqli_prepare($conn, "DELETE FROM permintaan WHERE id_barang = ?");
                    mysqli_stmt_bind_param($s1, "i", $itemId);
                    mysqli_stmt_execute($s1);
                    mysqli_stmt_close($s1);

                    if ($tableExists('requests')) {
                        $s2 = mysqli_prepare($conn, "DELETE FROM requests WHERE donation_id = ?");
                        mysqli_stmt_bind_param($s2, "i", $itemId);
                        mysqli_stmt_execute($s2);
                        mysqli_stmt_close($s2);
                    }

                    $s3 = mysqli_prepare($conn, "DELETE FROM items WHERE id = ? AND user_id = ?");
                    mysqli_stmt_bind_param($s3, "ii", $itemId, $userId);
                    mysqli_stmt_execute($s3);
                    mysqli_stmt_close($s3);

                    if ($tableExists('donations')) {
                        $s4 = mysqli_prepare($conn, "DELETE FROM donations WHERE id = ? AND user_id = ?");
                        mysqli_stmt_bind_param($s4, "ii", $itemId, $userId);
                        mysqli_stmt_execute($s4);
                        mysqli_stmt_close($s4);
                    }
                }

                header('Location: status-donasi.php?tab=donasi&deleted=1');
                exit;
            } catch (Throwable $ex) {
                $errors[] = 'Gagal menghapus donasi: ' . $ex->getMessage();
            }
        }
    }
}

$myDonations = [];
$myRequests  = [];
$dbError     = null;
$unreadNotif = 0;

try {
    if (isset($db) && $db instanceof PDO) {
        $stN = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND dibaca = 0");
        $stN->execute([$userId]);
        $unreadNotif = (int) $stN->fetchColumn();

        $stmtD = $db->prepare("
            SELECT i.*,
                   (SELECT COUNT(*) FROM permintaan p WHERE p.id_barang = i.id AND LOWER(p.status_verifikasi) IN ('pending', 'menunggu')) AS pending_count,
                   (SELECT COUNT(*) FROM permintaan p WHERE p.id_barang = i.id) AS total_pemohon
            FROM items i
            WHERE i.user_id = ?
            ORDER BY i.created_at DESC, i.id DESC
        ");
        $stmtD->execute([$userId]);
        $myDonations = $stmtD->fetchAll(PDO::FETCH_ASSOC);

        $stmtR = $db->prepare("
            SELECT p.id_permintaan, p.status_verifikasi, p.tanggal_pengajuan, p.catatan,
                   i.id AS item_id, i.nama_barang, i.kategori, i.lokasi,
                   u.nama AS nama_pemberi
            FROM permintaan p
            JOIN items i ON p.id_barang = i.id
            LEFT JOIN users u ON i.user_id = u.id
            WHERE p.id_penerima = ?
            ORDER BY p.tanggal_pengajuan DESC, p.id_permintaan DESC
        ");
        $stmtR->execute([$userId]);
        $myRequests = $stmtR->fetchAll(PDO::FETCH_ASSOC);

    } elseif (isset($conn) && $conn instanceof mysqli) {
        $stN = $conn->prepare("SELECT COUNT(*) AS cnt FROM notifications WHERE user_id = ? AND dibaca = 0");
        if ($stN) {
            $stN->bind_param("i", $userId);
            $stN->execute();
            $unreadNotif = (int) ($stN->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stN->close();
        }

        $stmtD = $conn->prepare("
            SELECT i.*,
                   (SELECT COUNT(*) FROM permintaan p WHERE p.id_barang = i.id AND LOWER(p.status_verifikasi) IN ('pending', 'menunggu')) AS pending_count,
                   (SELECT COUNT(*) FROM permintaan p WHERE p.id_barang = i.id) AS total_pemohon
            FROM items i
            WHERE i.user_id = ?
            ORDER BY i.created_at DESC, i.id DESC
        ");
        $stmtD->bind_param("i", $userId);
        $stmtD->execute();
        $resD = $stmtD->get_result();
        while ($row = $resD->fetch_assoc()) $myDonations[] = $row;
        $stmtD->close();

        $stmtR = $conn->prepare("
            SELECT p.id_permintaan, p.status_verifikasi, p.tanggal_pengajuan, p.catatan,
                   i.id AS item_id, i.nama_barang, i.kategori, i.lokasi,
                   u.nama AS nama_pemberi
            FROM permintaan p
            JOIN items i ON p.id_barang = i.id
            LEFT JOIN users u ON i.user_id = u.id
            WHERE p.id_penerima = ?
            ORDER BY p.tanggal_pengajuan DESC, p.id_permintaan DESC
        ");
        $stmtR->bind_param("i", $userId);
        $stmtR->execute();
        $resR = $stmtR->get_result();
        while ($row = $resR->fetch_assoc()) $myRequests[] = $row;
        $stmtR->close();
    }
} catch (Throwable $ex) {
    $dbError = $ex->getMessage();
}

$statusBadge = [
    'tersedia'      => 'bg-emerald-50 text-emerald-700',
    'habis'         => 'bg-slate-100 text-slate-600',
    'selesai'       => 'bg-slate-100 text-slate-600',
    'pending'       => 'bg-amber-50 text-amber-700',
    'menunggu'      => 'bg-amber-50 text-amber-700',
    'disetujui'     => 'bg-emerald-50 text-emerald-700',
    'diterima'      => 'bg-emerald-50 text-emerald-700',
    'sudah diambil' => 'bg-blue-50 text-[#2554E8]',
    'ditolak'       => 'bg-rose-50 text-rose-700',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ShareSpace - Status &amp; Riwayat Aktivitas</title>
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
                <a href="notifikasi.php" class="relative w-10 h-10 rounded-full border border-slate-200 bg-white flex items-center justify-center text-slate-700 hover:bg-slate-50 transition-colors" aria-label="Notifikasi">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                    </svg>
                    <?php if ($unreadNotif > 0): ?>
                        <span class="absolute top-2 right-2.5 w-2 h-2 rounded-full bg-[#2554E8] ring-2 ring-white"></span>
                    <?php endif; ?>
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
    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-24 md:pb-12 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-[28px] lg:text-[32px] font-bold text-slate-900 tracking-tight">
                    Aktivitas Saya
                </h1>
                <p class="text-[13px] lg:text-sm text-slate-500 mt-1">
                    Pantau barang yang kamu bagikan, verifikasi pemohon masuk, dan lihat riwayat permintaanmu.
                </p>
            </div>
            <a href="bagikan.php" class="self-start sm:self-auto px-4 py-2.5 rounded-xl bg-[#2554E8] hover:bg-blue-700 text-white text-xs font-semibold transition-colors">
                + Bagikan Barang
            </a>
        </div>

        <?php if ($dbError !== null): ?>
            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                Info database: <?= e($dbError) ?>
            </div>
        <?php endif; ?>

        <?php if ($successMsg !== null): ?>
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800">
                <?= e($successMsg) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800 space-y-1">
                <?php foreach ($errors as $err): ?>
                    <p><?= e($err) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Tab Switcher -->
        <div class="flex items-center gap-2">
            <a href="status-donasi.php?tab=donasi" class="px-4 py-2.5 rounded-xl text-xs font-semibold transition-colors <?= $tab === 'donasi' ? 'bg-[#2554E8] text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                Donasi Saya (<?= count($myDonations) ?>)
            </a>
            <a href="status-donasi.php?tab=permintaan" class="px-4 py-2.5 rounded-xl text-xs font-semibold transition-colors <?= $tab === 'permintaan' ? 'bg-[#2554E8] text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>">
                Permintaan Saya (<?= count($myRequests) ?>)
            </a>
        </div>

        <?php if ($tab === 'donasi'): ?>
            <?php if (empty($myDonations)): ?>
                <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center">
                    <p class="text-sm font-semibold text-slate-800">Kamu belum membagikan barang apa pun.</p>
                    <p class="text-xs text-slate-500 mt-1">Mulai bagikan barang layak pakai untuk membantu warga sekitar.</p>
                    <a href="bagikan.php" class="inline-block mt-4 px-4 py-2 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors">
                        Bagikan Barang Sekarang
                    </a>
                </div>
            <?php else: ?>
                <section class="bg-white rounded-2xl border border-slate-200/80 overflow-x-auto shadow-2xs">
                    <table class="w-full text-left min-w-[650px]">
                        <thead>
                            <tr class="text-xs text-slate-500 border-b border-slate-100">
                                <th class="font-semibold px-5 py-3.5">Barang</th>
                                <th class="font-semibold px-4 py-3.5">Kategori</th>
                                <th class="font-semibold px-4 py-3.5">Lokasi</th>
                                <th class="font-semibold px-4 py-3.5">Status</th>
                                <th class="font-semibold px-5 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myDonations as $item):
                                $stKey        = strtolower((string) ($item['status'] ?? 'tersedia'));
                                $badgeClass   = $statusBadge[$stKey] ?? 'bg-slate-100 text-slate-700';
                                $pendingCount = (int) ($item['pending_count'] ?? 0);
                            ?>
                                <tr class="border-t border-slate-100 text-xs">
                                    <td class="px-5 py-3.5 font-semibold text-slate-900">
                                        <?= e($item['nama_barang']) ?>
                                        <span class="block text-[11px] font-normal text-slate-400">Jumlah: <?= (int) $item['jumlah'] ?></span>
                                    </td>
                                    <td class="px-4 py-3.5 text-slate-600"><?= e($item['kategori'] ?: '-') ?></td>
                                    <td class="px-4 py-3.5 text-slate-600"><?= e($item['lokasi'] ?: '-') ?></td>
                                    <td class="px-4 py-3.5">
                                        <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-semibold <?= $badgeClass ?>">
                                            <?= e(ucfirst($item['status'] ?: 'Tersedia')) ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <div class="inline-flex items-center justify-end gap-2">
                                            <a href="status-verifikasi.php?id=<?= (int) $item['id'] ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#2554E8] text-white font-semibold hover:bg-blue-700 transition-colors">
                                                Verifikasi
                                                <?php if ($pendingCount > 0): ?>
                                                    <span class="px-1.5 py-0.2 rounded-full bg-white text-[#2554E8] text-[10px]">
                                                        <?= $pendingCount ?>
                                                    </span>
                                                <?php endif; ?>
                                            </a>
                                            <button
                                                type="button"
                                                onclick='openEditDonasiModal(<?= json_encode([
                                                    "id"          => (int) $item["id"],
                                                    "nama_barang" => (string) ($item["nama_barang"] ?? ""),
                                                    "kategori"    => (string) ($item["kategori"] ?? "Lainnya"),
                                                    "jumlah"      => (int) ($item["jumlah"] ?? 1),
                                                    "kondisi"     => (string) ($item["kondisi"] ?? "Bagus"),
                                                    "lokasi"      => (string) ($item["lokasi"] ?? ""),
                                                    "deskripsi"   => (string) ($item["deskripsi"] ?? ""),
                                                    "status"      => strtolower(trim((string) ($item["status"] ?? "tersedia"))) === "habis" ? "habis" : "tersedia",
                                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                                class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#EEF2FF] text-[#2554E8] font-semibold hover:bg-blue-100 transition-colors cursor-pointer"
                                            >
                                                Edit Donasi
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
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
                    <table class="w-full text-left min-w-[650px]">
                        <thead>
                            <tr class="text-xs text-slate-500 border-b border-slate-100">
                                <th class="font-semibold px-5 py-3.5">Barang</th>
                                <th class="font-semibold px-4 py-3.5">Kategori</th>
                                <th class="font-semibold px-4 py-3.5">Lokasi</th>
                                <th class="font-semibold px-4 py-3.5">Tanggal</th>
                                <th class="font-semibold px-4 py-3.5">Status</th>
                                <th class="font-semibold px-5 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myRequests as $req):
                                $stRaw    = (string) ($req['status_verifikasi'] ?? 'Pending');
                                $stKey    = strtolower($stRaw);
                                $isSetuju = (strpos($stKey, 'setuju') !== false || strpos($stKey, 'terima') !== false);
                                $isAmbil  = (strpos($stKey, 'ambil') !== false || strpos($stKey, 'selesai') !== false);

                                $badgeClass = $statusBadge[$stKey] ?? 'bg-slate-100 text-slate-700';
                                if ($isAmbil) {
                                    $badgeClass = 'bg-blue-50 text-[#2554E8]';
                                }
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
                                    <td class="px-4 py-3.5">
                                        <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-semibold <?= $badgeClass ?>">
                                            <?= e($stRaw) ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <?php if ($isSetuju): ?>
                                            <form method="POST" action="profil.php" class="inline" onsubmit="return confirm('Konfirmasi bahwa barang ini sudah kamu ambil?');">
                                                <input type="hidden" name="action" value="sudah_diambil">
                                                <input type="hidden" name="id_permintaan" value="<?= (int) $req['id_permintaan'] ?>">
                                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#059669] hover:bg-[#047857] text-white text-[11px] font-semibold transition-colors cursor-pointer">
                                                    Tandai Sudah Diambil
                                                </button>
                                            </form>
                                        <?php elseif ($isAmbil): ?>
                                            <span class="text-[11px] font-semibold text-[#2554E8]">Selesai</span>
                                        <?php else: ?>
                                            <span class="text-[11px] text-slate-400">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <!-- Bottom Navigation Bar (Mobile) -->
    <nav class="md:hidden fixed bottom-0 inset-x-0 z-30 bg-white border-t border-slate-200/90 px-2 py-2" aria-label="Navigasi bawah">
        <div class="grid grid-cols-5 items-center text-center">
            <a href="beranda.php" class="flex flex-col items-center gap-1 py-1 text-slate-500 hover:text-slate-900">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 9.75L12 3l9 6.75V20a1 1 0 01-1 1h-5v-6H9v6H4a1 1 0 01-1-1V9.75z"/>
                </svg>
                <span class="text-[11px] font-medium">Beranda</span>
            </a>

            <a href="jelajahi.php" class="flex flex-col items-center gap-1 py-1 text-slate-500 hover:text-slate-900">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="9"/>
                    <polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/>
                </svg>
                <span class="text-[11px] font-medium">Jelajahi</span>
            </a>

            <a href="bagikan.php" class="flex flex-col items-center gap-1 py-1 text-slate-500 hover:text-slate-900">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="9"/>
                    <path stroke-linecap="round" d="M12 8v8M8 12h8"/>
                </svg>
                <span class="text-[11px] font-medium">Bagikan</span>
            </a>

            <a href="status-donasi.php" class="flex flex-col items-center gap-1 py-1 text-[#2554E8]">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <rect x="4" y="4" width="16" height="12" rx="2"/>
                    <path stroke-linecap="round" d="M2 20h20"/>
                </svg>
                <span class="text-[11px] font-semibold">Aktivitas</span>
            </a>

            <a href="profil.php" class="flex flex-col items-center gap-1 py-1 text-slate-500 hover:text-slate-900">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/>
                    <circle cx="12" cy="7" r="4"/>
                </svg>
                <span class="text-[11px] font-medium">Profil</span>
            </a>
        </div>
    </nav>

    <!-- MODAL EDIT DONASI -->
    <div id="editDonasiModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4">
        <div class="bg-white w-full max-w-lg rounded-2xl border border-slate-200 p-6 shadow-xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-slate-900">Edit Barang Donasi</h3>
                <button type="button" onclick="closeModal('editDonasiModal')" class="text-slate-400 hover:text-slate-600 text-lg leading-none cursor-pointer">&times;</button>
            </div>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="action" value="edit_donation">
                <input type="hidden" name="item_id" id="edit_item_id" value="">

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Barang</label>
                    <input type="text" name="nama_barang" id="edit_nama_barang" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#2554E8]">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori</label>
                        <select name="kategori" id="edit_kategori" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs bg-white focus:outline-none focus:border-[#2554E8]">
                            <option value="Makanan">Makanan</option>
                            <option value="Pakaian">Pakaian</option>
                            <option value="Buku">Buku</option>
                            <option value="Elektronik">Elektronik</option>
                            <option value="Perabotan">Perabotan</option>
                            <option value="Lainnya">Lainnya</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Jumlah (Unit)</label>
                        <input type="number" name="jumlah" id="edit_jumlah" min="1" value="1" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#2554E8]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kondisi</label>
                        <input type="text" name="kondisi" id="edit_kondisi" placeholder="Contoh: Bagus / Layak pakai" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#2554E8]">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Status Ketersediaan</label>
                        <select name="status" id="edit_status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs bg-white focus:outline-none focus:border-[#2554E8]">
                            <option value="tersedia">Tersedia</option>
                            <option value="habis">Habis / Selesai</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi Pengambilan</label>
                    <input type="text" name="lokasi" id="edit_lokasi" placeholder="Contoh: Denpasar / Kuta Selatan" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#2554E8]">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Deskripsi</label>
                    <textarea name="deskripsi" id="edit_deskripsi" rows="3" placeholder="Detail kondisi atau catatan pengambilan..." class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#2554E8]"></textarea>
                </div>

                <div class="flex items-center justify-between gap-2 pt-3 border-t border-slate-100">
                    <button type="button" onclick="hapusDonasiIni()" class="px-3.5 py-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-semibold cursor-pointer">
                        Hapus Donasi
                    </button>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="closeModal('editDonasiModal')" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 cursor-pointer">Simpan Perubahan</button>
                    </div>
                </div>
            </form>

            <form id="deleteDonasiForm" method="POST" class="hidden">
                <input type="hidden" name="action" value="delete_donation">
                <input type="hidden" name="item_id" id="delete_item_id" value="">
            </form>
        </div>
    </div>

    <script>
        function openModal(id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.classList.remove('hidden');
            el.classList.add('flex');
        }

        function closeModal(id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.classList.add('hidden');
            el.classList.remove('flex');
        }

        function openEditDonasiModal(data) {
            document.getElementById('edit_item_id').value     = data.id || '';
            document.getElementById('delete_item_id').value   = data.id || '';
            document.getElementById('edit_nama_barang').value = data.nama_barang || '';
            document.getElementById('edit_jumlah').value      = data.jumlah || 1;
            document.getElementById('edit_kondisi').value     = data.kondisi || '';
            document.getElementById('edit_lokasi').value      = data.lokasi || '';
            document.getElementById('edit_deskripsi').value   = data.deskripsi || '';
            document.getElementById('edit_status').value      = data.status || 'tersedia';

            const katSelect = document.getElementById('edit_kategori');
            let found = false;
            for (let i = 0; i < katSelect.options.length; i++) {
                if (katSelect.options[i].value.toLowerCase() === (data.kategori || '').toLowerCase()) {
                    katSelect.selectedIndex = i;
                    found = true;
                    break;
                }
            }
            if (!found) katSelect.value = 'Lainnya';

            openModal('editDonasiModal');
        }

        function hapusDonasiIni() {
            if (confirm('Yakin ingin menghapus barang donasi ini secara permanen?')) {
                document.getElementById('deleteDonasiForm').submit();
            }
        }

        document.getElementById('editDonasiModal')?.addEventListener('click', (e) => {
            if (e.target.id === 'editDonasiModal') closeModal('editDonasiModal');
        });
    </script>
</body>
</html>