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

function redirectNotifikasi($link)
{
    if (empty($link)) {
        header("Location: notifikasi.php");
        exit;
    }

    $parsed = parse_url($link);

    if (
        isset($parsed['scheme']) ||
        isset($parsed['host']) ||
        strpos($link, '//') === 0
    ) {
        header("Location: notifikasi.php");
        exit;
    }

    header("Location: " . $link);
    exit;
}

/* ---------- Tandai satu notifikasi sudah dibaca ---------- */
if (isset($_GET['baca'])) {
    $notificationId = (int) $_GET['baca'];

    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->prepare("SELECT link FROM notifications WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$notificationId, $userId]);
        $notification = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($notification) {
            $db->prepare("UPDATE notifications SET dibaca = 1 WHERE id = ? AND user_id = ?")
               ->execute([$notificationId, $userId]);
            redirectNotifikasi($notification['link']);
        }
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $stmt = $conn->prepare("SELECT link FROM notifications WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->bind_param("ii", $notificationId, $userId);
        $stmt->execute();
        $notification = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($notification) {
            $stmt = $conn->prepare("UPDATE notifications SET dibaca = 1 WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $notificationId, $userId);
            $stmt->execute();
            $stmt->close();
            redirectNotifikasi($notification['link']);
        }
    }

    header("Location: notifikasi.php");
    exit;
}

/* ---------- Tandai semua notifikasi sudah dibaca ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tandai_semua'])) {
    if (isset($db) && $db instanceof PDO) {
        $db->prepare("UPDATE notifications SET dibaca = 1 WHERE user_id = ? AND dibaca = 0")
           ->execute([$userId]);
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $stmt = $conn->prepare("UPDATE notifications SET dibaca = 1 WHERE user_id = ? AND dibaca = 0");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: notifikasi.php");
    exit;
}

/* ---------- Ambil data notifikasi ---------- */
$notifications = [];
$errorDatabase = false;

try {
    $sql = "
        SELECT id, user_id, judul, deskripsi, link, dibaca, created_at
        FROM notifications
        WHERE user_id = ?
        ORDER BY created_at DESC, id DESC
    ";

    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->prepare($sql);
        $stmt->execute([$userId]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $notifications[] = $row;
            }
            $stmt->close();
        } else {
            $errorDatabase = true;
        }
    } else {
        $errorDatabase = true;
    }
} catch (Throwable $ex) {
    $errorDatabase = true;
}

$unreadCount = 0;
foreach ($notifications as $notification) {
    if ((int) $notification['dibaca'] === 0) {
        $unreadCount++;
    }
}

function getNotificationIcon($judul)
{
    $judul = strtolower((string) $judul);

    if (strpos($judul, 'selamat datang') !== false || strpos($judul, 'akun') !== false) {
        return [
            'path' => 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z'
        ];
    }

    if (
        strpos($judul, 'disetujui') !== false ||
        strpos($judul, 'diterima') !== false ||
        strpos($judul, 'berhasil') !== false ||
        strpos($judul, 'sukses') !== false
    ) {
        return [
            'path' => 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z'
        ];
    }

    if (
        strpos($judul, 'terkirim') !== false ||
        strpos($judul, 'mengajukan') !== false ||
        strpos($judul, 'permintaan') !== false
    ) {
        return [
            'path' => 'M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5'
        ];
    }

    return [
        'path' => 'M21 11.25v8.25a1.5 1.5 0 01-1.5 1.5H5.25a1.5 1.5 0 01-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 109.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1114.625 7.5H12m0 0V21m-8.625-9.75h18c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125h-18c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z'
    ];
}

function formatWaktu($tanggal)
{
    if (empty($tanggal)) {
        return '-';
    }

    try {
        $waktu    = new DateTime($tanggal);
        $sekarang = new DateTime();
        $selisih  = $sekarang->getTimestamp() - $waktu->getTimestamp();

        if ($selisih < 60) return 'Baru saja';
        if ($selisih < 3600) return floor($selisih / 60) . ' menit lalu';
        if ($selisih < 86400) return floor($selisih / 3600) . ' jam lalu';
        if ($selisih < 172800) return 'Kemarin, ' . $waktu->format('H.i');
        if ($selisih < 604800) return floor($selisih / 86400) . ' hari lalu';

        return $waktu->format('d/m/Y, H.i');
    } catch (Exception $e) {
        return '-';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifikasi - ShareSpace</title>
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

    <!-- Top Navigation Bar (Desktop & Mobile) -->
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
                <a href="status-donasi.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Aktivitas</a>
                <a href="profil.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Profil</a>
            </nav>

            <div class="flex items-center gap-2.5 shrink-0">
                <a href="notifikasi.php" class="relative w-10 h-10 rounded-full border border-blue-200 bg-[#EEF2FF] flex items-center justify-center text-[#2554E8] transition-colors" aria-label="Notifikasi">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                    </svg>
                    <?php if ($unreadCount > 0): ?>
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

    <!-- Main Content (Desktop & Mobile Responsive) -->
    <main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-24 md:pb-14">

        <!-- Header Halaman -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div>
                <div class="flex items-center gap-3">
                    <h1 class="text-[28px] lg:text-[32px] font-bold text-slate-900 tracking-tight">
                        Notifikasi
                    </h1>
                    <?php if ($unreadCount > 0): ?>
                        <span class="inline-flex items-center justify-center min-w-[26px] h-6 px-2.5 rounded-full bg-[#EEF2FF] text-xs font-bold text-[#2554E8]">
                            <?= $unreadCount ?> baru
                        </span>
                    <?php endif; ?>
                </div>
                <p class="text-[13px] lg:text-sm text-slate-500 mt-1">
                    Pembaruan permintaan barang, persetujuan, dan aktivitas akunmu.
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <?php if ($unreadCount > 0): ?>
                    <form method="POST">
                        <button type="submit" name="tandai_semua" value="1"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-[#2554E8] hover:bg-[#EEF2FF] transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2 13l4 4L14 8"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 15l2 2 9-10"/>
                            </svg>
                            Tandai semua dibaca
                        </button>
                    </form>
                <?php endif; ?>

                <a href="beranda.php"
                   class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                    Kembali ke Beranda
                </a>
            </div>
        </div>

        <!-- Kontainer Daftar Notifikasi -->
        <section aria-label="Daftar notifikasi">
            <?php if ($errorDatabase): ?>
                <div class="rounded-2xl bg-rose-50 border border-rose-200 p-5 text-xs sm:text-sm text-rose-700">
                    Terjadi kesalahan ketika mengambil data notifikasi. Silakan coba kembali.
                </div>

            <?php elseif (empty($notifications)): ?>
                <div class="bg-white rounded-3xl border border-slate-200/80 shadow-2xs py-20 px-6 text-center">
                    <div class="w-16 h-16 rounded-full bg-slate-100 flex items-center justify-center mx-auto mb-4">
                        <svg class="w-8 h-8 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.311 6.022c1.733.64 3.56 1.1 5.454 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/>
                        </svg>
                    </div>
                    <h2 class="text-base sm:text-lg font-bold text-slate-900">Belum ada notifikasi</h2>
                    <p class="mt-1.5 text-xs sm:text-sm text-slate-500 max-w-md mx-auto leading-relaxed">
                        Notifikasi aktivitas ShareSpace kamu akan muncul di sini saat ada permintaan masuk atau konfirmasi barang.
                    </p>
                    <a href="jelajahi.php" class="inline-block mt-6 px-5 py-2.5 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors">
                        Jelajahi Barang
                    </a>
                </div>

            <?php else: ?>
                <div class="bg-white rounded-3xl border border-slate-200/80 shadow-2xs divide-y divide-slate-100 overflow-hidden">
                    <?php foreach ($notifications as $n):
                        $isUnread = ((int) $n['dibaca'] === 0);
                        $icon     = getNotificationIcon($n['judul']);
                        $linkBaca = 'notifikasi.php?baca=' . (int) $n['id'];
                    ?>
                        <a href="<?= e($linkBaca) ?>"
                           class="group relative flex items-start gap-4 p-4 sm:p-5 transition-colors <?= $isUnread ? 'bg-[#F4F7FF] hover:bg-[#EBF1FF]' : 'bg-white hover:bg-slate-50' ?>">

                            <!-- Ikon -->
                            <div class="shrink-0 w-11 h-11 rounded-2xl flex items-center justify-center transition-colors <?= $isUnread ? 'bg-[#DBE7FE] text-[#2554E8]' : 'bg-slate-100 text-slate-500 group-hover:bg-slate-200/70' ?>">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="<?= e($icon['path']) ?>"/>
                                </svg>
                            </div>

                            <!-- Isi -->
                            <div class="min-w-0 flex-1 pr-4">
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1">
                                    <h2 class="text-sm sm:text-[15px] text-slate-900 <?= $isUnread ? 'font-bold' : 'font-semibold' ?>">
                                        <?= e($n['judul']) ?>
                                    </h2>
                                    <time class="shrink-0 text-[11px] font-medium <?= $isUnread ? 'text-[#2554E8]' : 'text-slate-400' ?>">
                                        <?= e(formatWaktu($n['created_at'])) ?>
                                    </time>
                                </div>

                                <?php if (!empty($n['deskripsi'])): ?>
                                    <p class="mt-1 text-xs sm:text-[13px] leading-relaxed text-slate-500">
                                        <?= e($n['deskripsi']) ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <!-- Titik Belum Dibaca -->
                            <?php if ($isUnread): ?>
                                <span class="shrink-0 mt-2 w-2.5 h-2.5 rounded-full bg-[#2554E8]" title="Belum dibaca"></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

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