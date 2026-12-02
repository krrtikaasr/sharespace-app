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

$categories = ['Semua', 'Makanan', 'Pakaian', 'Elektronik', 'Alat Tulis', 'Furnitur', 'Lainnya'];

$selectedCategory = trim((string) ($_GET['category'] ?? 'Semua'));
if (!in_array($selectedCategory, $categories, true)) {
    $selectedCategory = 'Semua';
}

$searchQuery = trim((string) ($_GET['q'] ?? ''));

$items   = [];
$dbError = null;

try {
    $sql = "
        SELECT id, nama_barang, kategori, jumlah, lokasi, kondisi, foto, status, created_at
        FROM items
        WHERE status = 'tersedia' AND user_id != :uid
    ";
    $params = [':uid' => $userId];

    if ($selectedCategory !== 'Semua') {
        $sql .= " AND kategori = :category";
        $params[':category'] = $selectedCategory;
    }

    if ($searchQuery !== '') {
        $sql .= " AND (nama_barang LIKE :q_nama OR lokasi LIKE :q_lokasi OR kondisi LIKE :q_kondisi)";
        $like = '%' . $searchQuery . '%';
        $params[':q_nama']    = $like;
        $params[':q_lokasi']  = $like;
        $params[':q_kondisi'] = $like;
    }

    $sql .= " ORDER BY created_at DESC, id DESC";

    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $mysqliSql = "
            SELECT id, nama_barang, kategori, jumlah, lokasi, kondisi, foto, status, created_at
            FROM items
            WHERE status = 'tersedia' AND user_id != ?
        ";
        $types        = "i";
        $mysqliParams = [$userId];

        if ($selectedCategory !== 'Semua') {
            $mysqliSql      .= " AND kategori = ?";
            $types          .= "s";
            $mysqliParams[]  = $selectedCategory;
        }

        if ($searchQuery !== '') {
            $mysqliSql      .= " AND (nama_barang LIKE ? OR lokasi LIKE ? OR kondisi LIKE ?)";
            $types          .= "sss";
            $like            = '%' . $searchQuery . '%';
            $mysqliParams[]  = $like;
            $mysqliParams[]  = $like;
            $mysqliParams[]  = $like;
        }

        $mysqliSql .= " ORDER BY created_at DESC, id DESC";

        $stmt = mysqli_prepare($conn, $mysqliSql);
        mysqli_stmt_bind_param($stmt, $types, ...$mysqliParams);
        mysqli_stmt_execute($stmt);
        $res  = mysqli_stmt_get_result($stmt);
        $rows = [];
        while ($row = mysqli_fetch_assoc($res)) {
            $rows[] = $row;
        }
        mysqli_stmt_close($stmt);
    } else {
        $rows    = [];
        $dbError = "Koneksi database (\$db / \$conn) tidak ditemukan di includes/auth.php.";
    }

    foreach ($rows as $r) {
        $rawFoto = trim((string) ($r['foto'] ?? ''));
        if ($rawFoto !== '' && preg_match('#^https?://#i', $rawFoto)) {
            $fotoPath = $rawFoto;
        } elseif ($rawFoto !== '' && file_exists(__DIR__ . '/' . ltrim($rawFoto, '/'))) {
            $fotoPath = ltrim($rawFoto, '/');
        } elseif ($rawFoto !== '' && file_exists(__DIR__ . '/uploads/' . basename($rawFoto))) {
            $fotoPath = 'uploads/' . basename($rawFoto);
        } elseif ($rawFoto !== '' && file_exists(__DIR__ . '/assets/uploads/' . basename($rawFoto))) {
            $fotoPath = 'assets/uploads/' . basename($rawFoto);
        } else {
            $fotoPath = 'assets/roti-gandum.png';
        }

        $items[] = [
            'id'        => (int) $r['id'],
            'title'     => $r['nama_barang'],
            'category'  => $r['kategori'] ?: 'Lainnya',
            'qty'       => max(1, (int) ($r['jumlah'] ?? 1)),
            'location'  => $r['lokasi'] ?: 'Jimbaran',
            'condition' => $r['kondisi'] ?: 'Baik',
            'status'    => ucfirst((string) ($r['status'] ?: 'Tersedia')),
            'image'     => $fotoPath,
        ];
    }
} catch (Throwable $ex) {
    $dbError = $ex->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ShareSpace - Jelajahi</title>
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
                <a href="beranda.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Beranda</a>
                <a href="jelajahi.php" class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-[#EEF2FF] text-[#2554E8]">Jelajahi</a>
                <a href="bagikan.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Bagikan</a>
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

    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-24 md:pb-12">
        <?php if ($dbError !== null): ?>
            <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                Info database: <?= e($dbError) ?>
            </div>
        <?php endif; ?>

        <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4 mb-6">
            <div>
                <h1 class="text-[28px] lg:text-[32px] font-bold text-slate-900 tracking-tight leading-tight">
                    Jelajahi Barang
                </h1>
                <p class="text-[13px] lg:text-sm text-slate-500 mt-1">
                    Temukan barang layak pakai yang dibagikan di sekitarmu.
                </p>
            </div>

            <form action="jelajahi.php" method="get" class="w-full lg:w-[420px] flex items-center gap-2 bg-white border border-slate-200 rounded-2xl px-4 py-2 shadow-2xs focus-within:border-[#2554E8]">
                <?php if ($selectedCategory !== 'Semua'): ?>
                    <input type="hidden" name="category" value="<?= e($selectedCategory) ?>">
                <?php endif; ?>
                <svg class="w-5 h-5 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 1010.5 18a7.5 7.5 0 006.15-3.35z" />
                </svg>
                <input
                    type="text"
                    name="q"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Cari nama barang, lokasi, atau kondisi..."
                    class="w-full text-[13px] text-slate-800 placeholder:text-slate-400 focus:outline-none"
                >
                <?php if ($searchQuery !== '' || $selectedCategory !== 'Semua'): ?>
                    <a href="jelajahi.php" class="text-xs font-medium text-slate-500 hover:text-slate-800 px-1.5">
                        Reset
                    </a>
                <?php endif; ?>
                <button type="submit" class="px-3 py-1.5 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors shrink-0">
                    Cari
                </button>
            </form>
        </div>

        <section class="flex items-center gap-2 overflow-x-auto pb-2 mb-6" aria-label="Filter kategori">
            <?php foreach ($categories as $cat):
                $isActive = ($cat === $selectedCategory);
                $url = 'jelajahi.php?category=' . urlencode($cat);
                if ($searchQuery !== '') {
                    $url .= '&q=' . urlencode($searchQuery);
                }
            ?>
                <a href="<?= e($url) ?>"
                   class="px-4 py-2 rounded-full text-xs font-semibold whitespace-nowrap transition-colors <?= $isActive ? 'bg-[#2554E8] text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'; ?>">
                    <?= e($cat) ?>
                </a>
            <?php endforeach; ?>
        </section>

        <div class="flex items-center justify-between mb-4">
            <p class="text-xs font-medium text-slate-500">
                Menampilkan <span class="font-semibold text-slate-800"><?= count($items) ?></span> barang tersedia
                <?php if ($selectedCategory !== 'Semua'): ?>
                    pada kategori <span class="font-semibold text-slate-800"><?= e($selectedCategory) ?></span>
                <?php endif; ?>
                <?php if ($searchQuery !== ''): ?>
                    untuk <span class="font-semibold text-slate-800">"<?= e($searchQuery) ?>"</span>
                <?php endif; ?>
            </p>
        </div>

        <?php if (empty($items)): ?>
            <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center">
                <p class="text-sm font-semibold text-slate-800">Barang tidak ditemukan.</p>
                <p class="text-xs text-slate-500 mt-1">Coba ganti kata kunci pencarian atau pilih kategori lain.</p>
                <a href="jelajahi.php" class="inline-block mt-4 px-4 py-2 rounded-xl bg-[#EEF2FF] text-[#2554E8] text-xs font-semibold hover:bg-blue-100 transition-colors">
                    Tampilkan Semua Barang
                </a>
            </div>
        <?php else: ?>
            <section class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                <?php foreach ($items as $item): ?>
                    <article class="group bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden flex flex-col hover:shadow-md hover:-translate-y-0.5 transition-all">
                        <a href="detail-barang.php?id=<?= (int) $item['id'] ?>&from=jelajahi" class="flex-1 flex flex-col">
                            <div class="relative aspect-[4/3] bg-slate-100 overflow-hidden">
                                <img 
                                    src="<?= e($item['image']) ?>" 
                                    alt="<?= e($item['title']) ?>" 
                                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                >
                            </div>

                            <div class="p-3.5 flex-1 flex flex-col justify-between">
                                <div>
                                    <h2 class="text-[14px] font-bold text-slate-900 line-clamp-1 group-hover:text-[#2554E8] transition-colors">
                                        <?= e($item['title']) ?>
                                    </h2>
                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                        <?= e($item['category']) ?> · <?= (int) $item['qty'] ?> unit
                                    </p>

                                    <div class="flex items-center gap-1 text-[11px] text-slate-500 mt-2">
                                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6-5.686-6-10a6 6 0 1112 0c0 4.314-6 10-6 10z"/>
                                            <circle cx="12" cy="11" r="2"/>
                                        </svg>
                                        <span class="truncate"><?= e($item['location']) ?></span>
                                    </div>

                                    <p class="text-[11px] text-slate-500 mt-0.5 truncate">
                                        <?= e($item['condition']) ?>
                                    </p>
                                </div>

                                <div class="mt-3">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-600">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        <?= e($item['status']) ?>
                                    </span>
                                </div>
                            </div>
                        </a>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>

    <nav class="md:hidden fixed bottom-0 inset-x-0 bg-white border-t border-slate-100 px-3 py-2 flex items-center justify-around z-30">
        <a href="beranda.php" class="flex flex-col items-center gap-1 text-slate-400 hover:text-slate-600 py-1 px-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
            </svg>
            <span class="text-[10px] font-medium">Beranda</span>
        </a>

        <a href="jelajahi.php" class="flex flex-col items-center gap-1 text-[#2554E8] py-1 px-2">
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