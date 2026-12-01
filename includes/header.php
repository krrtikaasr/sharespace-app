<?php
/**
 * Layout bersama (responsive): sidebar + topbar di desktop, header + navbar bawah di HP.
 * Variabel yang bisa diisi halaman SEBELUM include file ini:
 *   $judulHalaman, $subjudul, $kembaliHref, $navAktif, $wajibLogin (default true)
 * Halaman wajib sudah punya: $pdo (dari config/pdo.php)
 */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

$userId       = $_SESSION['user_id'] ?? null;
$judulHalaman = $judulHalaman ?? 'Status & Riwayat';
$subjudul     = $subjudul ?? 'Pantau donasi dan permintaan barangmu';
$kembaliHref  = $kembaliHref ?? null;
$navAktif     = $navAktif ?? 'aktivitas';
$BASE         = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';

if (($wajibLogin ?? true) && !$userId) {
    header('Location: login.php');
    exit;
}

/* Menu navigasi: sesuaikan alamat file dengan punya kelompok */
/* Menu sidebar: disamakan dengan sidebar Jelajahi (ikon + urutan) */
$menuSidebar = [
    'beranda'   => ['Beranda',   'beranda.php',      '<path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>'],
    'jelajahi'  => ['Jelajahi',  'jelajahi.php',     '<circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M14.5 9.5l-2 5-5 2 2-5 5-2z"/>'],
    'bagikan'   => ['Bagikan',   'tambah-donasi.php','<circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v8m-4-4h8"/>'],
    'aktivitas' => ['Aktivitas', 'status-donasi.php','<path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>'],
    'profil'    => ['Profil',    'profil.php',       '<path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>'],
];

$namaUser = 'Kamu'; $fotoUser = null; $notifList = []; $notifBelum = 0;
if (!empty($pdo) && $userId) {
    try {
        $st = $pdo->prepare('SELECT nama, foto FROM users WHERE id = ?');
        $st->execute([$userId]);
        if ($u = $st->fetch()) { $namaUser = $u['nama']; $fotoUser = $u['foto'] ?? null; }
    } catch (Throwable $ex) { /* kolom foto mungkin belum ada */
        try {
            $st = $pdo->prepare('SELECT nama FROM users WHERE id = ?');
            $st->execute([$userId]);
            if ($u = $st->fetch()) { $namaUser = $u['nama']; }
        } catch (Throwable $ex2) {}
    }
    try {
        $st = $pdo->prepare('SELECT id, judul, deskripsi, link, dibaca, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 8');
        $st->execute([$userId]);
        $notifList = $st->fetchAll();
        $st = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND dibaca = 0');
        $st->execute([$userId]);
        $notifBelum = (int)$st->fetchColumn();
    } catch (Throwable $ex) { /* tabel notifications belum dibuat */ }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#2563EB">
    <meta name="mobile-web-app-capable" content="yes">
    <link rel="manifest" href="<?= e($BASE) ?>manifest.json">
    <link rel="apple-touch-icon" href="<?= e($BASE) ?>icons/icon-192.png">
    <title>ShareSpace - <?= e($judulHalaman) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; } html { -webkit-tap-highlight-color: transparent; }</style>
</head>
<body class="bg-slate-50 text-slate-900">

<!-- ===== Sidebar (desktop): disamakan dengan Jelajahi ===== -->
<aside id="sidebar" class="hidden lg:flex lg:flex-col fixed inset-y-0 left-0 w-[267px] z-30 bg-white border-r border-slate-200/70 px-6 pt-10 pb-8">
    <div>
        <a href="beranda.php" class="flex items-center gap-3">
            <div class="w-[52px] h-[52px] rounded-[14px] bg-[#2554E8] flex items-center justify-center shadow-xs shrink-0">
                <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                    <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" transform="translate(3.5, -1) scale(0.65)" />
                    <path d="M2 14.5l3.5 3.5" />
                    <path d="M4.5 17l3.5-3.5a2 2 0 0 1 2.8 0l1.2 1.2a2 2 0 0 0 2.8 0l3.7-3.7a1.8 1.8 0 0 1 2.5 2.5l-5.3 5.3a4 4 0 0 1-2.8 1.2H7.5" />
                    <path d="M9.5 15.5h3" />
                </svg>
            </div>
            <span class="text-[24px] font-bold text-slate-900 tracking-tight">ShareSpace</span>
        </a>

        <p class="mt-[78px] mb-2 px-2 text-sm tracking-wide text-slate-500">MENU</p>

        <nav class="flex flex-col gap-0.5">
            <?php foreach ($menuSidebar as $kunciMenu => [$labelMenu, $hrefMenu, $ikonMenu]): $aktifMenu = ($kunciMenu === $navAktif); ?>
                <a href="<?= e($hrefMenu) ?>" class="flex items-center gap-3 px-2 h-11 rounded-xl text-sm font-semibold transition-colors <?= $aktifMenu ? 'text-[#2554E8]' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-700' ?>">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="<?= $aktifMenu ? '2' : '1.8' ?>" viewBox="0 0 24 24"><?= $ikonMenu ?></svg>
                    <?= e($labelMenu) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>

    <a href="profil.php" class="mt-auto flex items-center gap-3 px-2">
        <?php if ($fotoUser): ?>
            <img src="<?= e($fotoUser) ?>" alt="" class="w-9 h-9 rounded-full object-cover" onerror="this.remove()">
        <?php else: ?>
            <span class="w-9 h-9 rounded-full bg-[#EEF2FF] text-[#2554E8] text-xs font-bold flex items-center justify-center"><?= e(inisial($namaUser)) ?></span>
        <?php endif; ?>
        <span class="text-sm font-semibold text-slate-900 truncate"><?= e($namaUser) ?></span>
    </a>
</aside>


<div class="lg:pl-[248px] min-h-screen flex flex-col">

    <!-- ===== Topbar ===== -->
    <header class="sticky top-0 z-20 bg-white lg:bg-slate-50 border-b border-slate-200 lg:border-0" style="padding-top: env(safe-area-inset-top)">
        <div class="max-w-[1240px] mx-auto px-4 lg:px-10 h-14 lg:h-20 flex items-center gap-3">
            <?php if ($kembaliHref): ?>
                <a href="<?= e($kembaliHref) ?>" aria-label="Kembali" class="lg:hidden w-9 h-9 shrink-0 rounded-full border border-slate-200 flex items-center justify-center text-slate-700 hover:bg-slate-50">
                    <?= icon('arrow-left', 'w-4 h-4') ?>
                </a>
            <?php endif; ?>
            <div class="min-w-0 flex-1">
                <h1 class="font-bold text-base lg:text-[26px] lg:font-extrabold leading-tight truncate"><?= e($judulHalaman) ?></h1>
                <p class="hidden lg:block text-[13px] text-slate-500 mt-0.5 truncate"><?= e($subjudul) ?></p>
            </div>

            <label class="hidden lg:flex items-center gap-2 w-[244px] h-11 px-4 bg-white border border-slate-200 rounded-full text-slate-400 focus-within:border-[#2563EB] focus-within:text-[#2563EB] transition">
                <?= icon('search', 'w-[18px] h-[18px]') ?>
                <input id="cariBarang" type="search" placeholder="Cari barang..." autocomplete="off" class="w-full bg-transparent outline-none text-[13.5px] text-slate-900 placeholder:text-slate-400">
            </label>

            <!-- Notifikasi -->
            <div class="relative">
                <button id="btnNotif" type="button" aria-label="Notifikasi" class="relative w-10 h-10 lg:w-11 lg:h-11 rounded-full bg-white border border-slate-200 flex items-center justify-center text-slate-600 hover:bg-blue-50 hover:text-[#2563EB] transition">
                    <?= icon('bell', 'w-5 h-5') ?>
                    <?php if ($notifBelum > 0): ?><span id="dotNotif" class="absolute top-2 right-2.5 w-2.5 h-2.5 rounded-full bg-red-500 ring-2 ring-white"></span><?php endif; ?>
                </button>
                <div id="panelNotif" class="hidden absolute right-0 top-full mt-2 w-[380px] max-w-[calc(100vw-2rem)] bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden z-40">
                    <div class="flex items-center justify-between px-5 pt-4 pb-3 border-b border-slate-100">
                        <h2 class="font-extrabold text-base">Notifikasi</h2>
                        <button id="btnBacaSemua" type="button" class="text-xs font-semibold text-[#2563EB] hover:underline">Tandai semua dibaca</button>
                    </div>
                    <?php if (!$notifList): ?>
                        <p class="px-5 py-8 text-center text-xs text-slate-400">Belum ada notifikasi.</p>
                    <?php endif; ?>
                    <?php foreach ($notifList as $n): $tag = $n['link'] ? 'a' : 'div'; ?>
                        <<?= $tag ?> <?= $n['link'] ? 'href="' . e($n['link']) . '"' : '' ?> class="flex gap-3 px-5 py-3.5 border-b border-slate-50 hover:bg-slate-50 <?= $n['dibaca'] ? '' : 'bg-[#F5F9FF]' ?>">
                            <span class="w-10 h-10 shrink-0 rounded-full bg-blue-100 text-[#2563EB] flex items-center justify-center"><?= icon('msg', 'w-5 h-5') ?></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[13.5px] font-bold text-slate-900"><?= e($n['judul']) ?></span>
                                <?php if ($n['deskripsi']): ?><span class="block text-xs text-slate-500 mt-0.5"><?= e($n['deskripsi']) ?></span><?php endif; ?>
                                <span class="block text-[11px] text-slate-400 mt-0.5"><?= e(waktu_relatif($n['created_at'])) ?></span>
                            </span>
                            <?php if (!$n['dibaca']): ?><span data-notif-dot class="w-2 h-2 mt-2 rounded-full bg-[#2563EB] shrink-0"></span><?php endif; ?>
                        </<?= $tag ?>>
                    <?php endforeach; ?>
                </div>
            </div>

            <a href="profil.php" class="hidden lg:flex w-11 h-11 rounded-full bg-slate-300 text-white items-center justify-center overflow-hidden" aria-label="Profil">
                <?php if ($fotoUser): ?><img src="<?= e($fotoUser) ?>" alt="" class="w-full h-full object-cover" onerror="this.remove()"><?php else: ?><?= icon('user', 'w-5 h-5') ?><?php endif; ?>
            </a>
        </div>
    </header>

    <main class="flex-1 w-full max-w-[1240px] mx-auto px-4 lg:px-10 pt-4 lg:pt-2 pb-28 lg:pb-12">
