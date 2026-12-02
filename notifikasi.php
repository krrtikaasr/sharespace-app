
<?php
session_start();

date_default_timezone_set('Asia/Makassar');

// =====================================================
// 1. KONEKSI DATABASE
// =====================================================

require_once __DIR__ . '/config/database.php';

mysqli_set_charset($conn, 'utf8mb4');

// =====================================================
// 2. CEK SESSION PENGGUNA
// =====================================================

$userId = $_SESSION['user_id'] ?? $_SESSION['id_user'] ?? null;

if (!$userId) {
    die("Silakan login terlebih dahulu untuk melihat notifikasi.");
}

$userId = (int) $userId;

// =====================================================
// 3. FUNGSI REDIRECT KE LINK NOTIFIKASI
// =====================================================

function redirectNotifikasi($link)
{
    // Jika link kosong, kembali ke halaman notifikasi
    if (empty($link)) {
        header("Location: notifikasi.php");
        exit;
    }

    // Hanya izinkan URL relatif/lokal
    $parsed = parse_url($link);

    if (
        isset($parsed['scheme']) ||
        isset($parsed['host']) ||
        str_starts_with($link, '//')
    ) {
        header("Location: notifikasi.php");
        exit;
    }

    header("Location: " . $link);
    exit;
}

// =====================================================
// 4. TANDAI SATU NOTIFIKASI SEBAGAI SUDAH DIBACA
// =====================================================

if (isset($_GET['baca'])) {

    $notificationId = (int) $_GET['baca'];

    $stmt = $conn->prepare("
        SELECT link
        FROM notifications
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");

    $stmt->bind_param("ii", $notificationId, $userId);
    $stmt->execute();

    $result = $stmt->get_result();
    $notification = $result->fetch_assoc();

    $stmt->close();

    if ($notification) {

        // Perbarui status dibaca
        $stmt = $conn->prepare("
            UPDATE notifications
            SET dibaca = 1
            WHERE id = ? AND user_id = ?
        ");

        $stmt->bind_param("ii", $notificationId, $userId);
        $stmt->execute();
        $stmt->close();

        // Arahkan ke halaman tujuan
        redirectNotifikasi($notification['link']);
    }

    header("Location: notifikasi.php");
    exit;
}

// =====================================================
// 5. TANDAI SEMUA NOTIFIKASI SEBAGAI SUDAH DIBACA
// =====================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['tandai_semua'])
) {

    $stmt = $conn->prepare("
        UPDATE notifications
        SET dibaca = 1
        WHERE user_id = ? AND dibaca = 0
    ");

    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stmt->close();

    header("Location: notifikasi.php");
    exit;
}

// =====================================================
// 6. AMBIL DATA NOTIFIKASI DARI DATABASE
// =====================================================

$notifications = [];
$errorDatabase = false;

$sql = "
    SELECT
        id,
        user_id,
        judul,
        deskripsi,
        link,
        dibaca,
        created_at
    FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC, id DESC
";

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

// =====================================================
// 7. HITUNG NOTIFIKASI BELUM DIBACA
// =====================================================

$unreadCount = 0;

foreach ($notifications as $notification) {
    if ((int) $notification['dibaca'] === 0) {
        $unreadCount++;
    }
}

// =====================================================
// 8. FUNGSI MENENTUKAN IKON NOTIFIKASI
// =====================================================

function getNotificationIcon($judul)
{
    $judul = strtolower($judul);

    if (
        str_contains($judul, 'selamat datang') ||
        str_contains($judul, 'akun')
    ) {
        return [
            'type' => 'heart',
            'path' => 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z'
        ];
    }

    if (
        str_contains($judul, 'disetujui') ||
        str_contains($judul, 'berhasil') ||
        str_contains($judul, 'sukses')
    ) {
        return [
            'type' => 'check',
            'path' => 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z'
        ];
    }

    if (
        str_contains($judul, 'terkirim') ||
        str_contains($judul, 'mengajukan')
    ) {
        return [
            'type' => 'send',
            'path' => 'M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5'
        ];
    }

    return [
        'type' => 'gift',
        'path' => 'M21 11.25v8.25a1.5 1.5 0 01-1.5 1.5H5.25a1.5 1.5 0 01-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 109.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1114.625 7.5H12m0 0V21m-8.625-9.75h18c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125h-18c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z'
    ];
}

// =====================================================
// 9. FUNGSI FORMAT WAKTU
// =====================================================

function formatWaktu($tanggal)
{
    if (empty($tanggal)) {
        return '-';
    }

    try {
        $waktu = new DateTime($tanggal);
        $sekarang = new DateTime();

        $selisih = $sekarang->getTimestamp() - $waktu->getTimestamp();

        if ($selisih < 60) {
            return 'Baru saja';
        }

        if ($selisih < 3600) {
            return floor($selisih / 60) . ' menit lalu';
        }

        if ($selisih < 86400) {
            return floor($selisih / 3600) . ' jam lalu';
        }

        if ($selisih < 172800) {
            return 'Kemarin, ' . $waktu->format('H.i');
        }

        if ($selisih < 604800) {
            return floor($selisih / 86400) . ' hari lalu';
        }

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
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Notifikasi | ShareSpace</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap"
          rel="stylesheet">

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif']
                    },

                    colors: {
                        ink: '#18223F',
                        brand: '#2F5FE3',
                        tint: '#E8F0FE',
                        tintIcon: '#D3E3FD',
                    },
                },
            },
        };
    </script>

</head>

<body class="bg-[#1f2937] font-sans antialiased">

    <!-- Container Notifikasi -->
    <main class="relative mx-auto w-full max-w-[402px] min-h-screen bg-white overflow-hidden">

        <!-- Header -->
        <header class="px-4 pt-5">

            <div class="flex items-center justify-between">

                <div class="flex items-center gap-3">

                    <h1 class="text-[34px] leading-none font-bold text-ink tracking-tight">
                        Notifikasi
                    </h1>

                    <?php if ($unreadCount > 0): ?>

                        <span class="mt-1 inline-flex items-center justify-center
                                     min-w-[24px] h-6 px-2 rounded-full
                                     bg-tint text-[12px] font-semibold text-brand">

                            <?= $unreadCount ?>

                        </span>

                    <?php endif; ?>

                </div>

                <a href="beranda.php"
                   aria-label="Tutup"
                   class="p-1 text-ink hover:text-slate-500 transition-colors">

                    <svg class="w-6 h-6"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="2"
                         viewBox="0 0 24 24">

                        <path stroke-linecap="round"
                              stroke-linejoin="round"
                              d="M6 18L18 6M6 6l12 12"/>

                    </svg>

                </a>

            </div>

            <!-- Tombol Tandai Semua Dibaca -->
            <?php if ($unreadCount > 0): ?>

                <form method="POST" class="mt-4">

                    <button type="submit"
                            name="tandai_semua"
                            value="1"
                            class="inline-flex items-center gap-2 h-[34px]
                                   px-4 rounded-full border border-slate-400
                                   text-[14px] font-semibold text-brand
                                   hover:bg-tint transition-colors">

                        <svg class="w-[18px] h-[18px]"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="2"
                             viewBox="0 0 24 24">

                            <path stroke-linecap="round"
                                  stroke-linejoin="round"
                                  d="M2 13l4 4L14 8"/>

                            <path stroke-linecap="round"
                                  stroke-linejoin="round"
                                  d="M10 15l2 2 9-10"/>

                        </svg>

                        Tandai semua dibaca

                    </button>

                </form>

            <?php endif; ?>

        </header>


        <!-- Daftar Notifikasi -->
        <section class="mt-8 px-4 pb-8"
                 aria-label="Daftar notifikasi">

            <?php if ($errorDatabase): ?>

                <div class="rounded-xl bg-red-50 p-4 text-sm text-red-600">
                    Terjadi kesalahan ketika mengambil data notifikasi.
                    Silakan coba kembali.
                </div>

            <?php elseif (empty($notifications)): ?>

                <!-- Tampilan ketika belum ada notifikasi -->

                <div class="flex flex-col items-center justify-center
                            text-center py-20 px-6">

                    <div class="w-16 h-16 rounded-full bg-slate-100
                                flex items-center justify-center mb-4">

                        <svg class="w-8 h-8 text-slate-400"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.5"
                             viewBox="0 0 24 24">

                            <path stroke-linecap="round"
                                  stroke-linejoin="round"
                                  d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.311 6.022
                                  c1.733.64 3.56 1.1 5.454 1.31m5.714 0
                                  a24.255 24.255 0 01-5.714 0m5.714 0
                                  a3 3 0 11-5.714 0"/>

                        </svg>

                    </div>

                    <h2 class="text-lg font-semibold text-ink">
                        Belum ada notifikasi
                    </h2>

                    <p class="mt-2 text-sm text-slate-500 leading-relaxed">
                        Notifikasi aktivitas ShareSpace kamu akan muncul di sini.
                    </p>

                </div>

            <?php else: ?>

                <?php foreach ($notifications as $i => $n): ?>

                    <?php
                        $isUnread = ((int) $n['dibaca'] === 0);

                        $icon = getNotificationIcon($n['judul']);

                        $showDivider = (
                            !$isUnread &&
                            $i !== count($notifications) - 1
                        );

                        $notificationLink = 'notifikasi.php?baca=' . (int) $n['id'];
                    ?>

                    <a href="<?= htmlspecialchars($notificationLink) ?>"
                       class="relative flex items-start gap-4 px-5 py-[18px]
                              transition-colors
                              <?= $isUnread
                                  ? 'bg-tint rounded-[28px] mb-2'
                                  : 'hover:bg-slate-50'
                              ?>">

                        <!-- Ikon Notifikasi -->

                        <div class="shrink-0 w-11 h-11 mt-3 rounded-full
                                    flex items-center justify-center
                                    <?= $isUnread
                                        ? 'bg-tintIcon text-brand'
                                        : 'bg-slate-100 text-slate-500'
                                    ?>">

                            <svg class="w-5 h-5"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.7"
                                 viewBox="0 0 24 24">

                                <path stroke-linecap="round"
                                      stroke-linejoin="round"
                                      d="<?= htmlspecialchars($icon['path']) ?>"/>

                            </svg>

                        </div>


                        <!-- Isi Notifikasi -->

                        <div class="min-w-0 flex-1">

                            <div class="flex items-baseline justify-between gap-2">

                                <h2 class="text-[15px] font-semibold text-ink
                                           <?= $isUnread ? '' : 'font-medium' ?>">

                                    <?= htmlspecialchars($n['judul']) ?>

                                </h2>

                                <time class="shrink-0 text-[11px]
                                             <?= $isUnread
                                                 ? 'text-brand'
                                                 : 'text-slate-500'
                                             ?>">

                                    <?= htmlspecialchars(
                                        formatWaktu($n['created_at'])
                                    ) ?>

                                </time>

                            </div>


                            <p class="mt-1 text-[13px] leading-[1.45] text-slate-500">

                                <?= htmlspecialchars($n['deskripsi']) ?>

                            </p>

                        </div>


                        <!-- Indikator Belum Dibaca -->

                        <?php if ($isUnread): ?>

                            <span class="absolute top-5 right-4
                                         w-2 h-2 rounded-full bg-brand">
                            </span>

                        <?php endif; ?>


                        <!-- Garis Pemisah -->

                        <?php if ($showDivider): ?>

                            <span class="absolute bottom-0 left-[84px]
                                         right-5 h-px bg-slate-200">
                            </span>

                        <?php endif; ?>

                    </a>

                <?php endforeach; ?>

            <?php endif; ?>

        </section>

    </main>

</body>
</html>
