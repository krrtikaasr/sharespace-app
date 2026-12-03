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

if (!function_exists('format_tanggal_id')) {
    function format_tanggal_id($tanggal) {
        if (empty($tanggal)) return '-';
        $ts = strtotime((string) $tanggal);
        if ($ts === false) return (string) $tanggal;
        $bulan = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
        ];
        return date('j', $ts) . ' ' . ($bulan[(int) date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
    }
}

$userId   = current_user_id();
$username = $_SESSION['user']['nama'] ?? $_SESSION['nama'] ?? 'Pengguna';
$email    = $_SESSION['user']['email'] ?? $_SESSION['email'] ?? '-';
$phone    = $_SESSION['user']['no_hp'] ?? $_SESSION['user']['telepon'] ?? '';
$address  = $_SESSION['user']['alamat'] ?? '';

$errors     = [];
$successMsg = null;
$dbError    = null;

if (isset($_GET['diambil']) && $_GET['diambil'] === '1') {
    $successMsg = 'Status barang berhasil diperbarui menjadi Sudah Diambil!';
} elseif (isset($_GET['edited']) && $_GET['edited'] === '1') {
    $successMsg = 'Data donasi berhasil diperbarui!';
} elseif (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
    $successMsg = 'Barang donasi berhasil dihapus.';
}

$getColumns = function ($table) use (&$db, &$conn) {
    $cols = [];
    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->query("SHOW COLUMNS FROM `{$table}`");
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $cols[] = $r['Field'];
            }
        }
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}`");
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) {
                $cols[] = $r['Field'];
            }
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

    if (!$colInfo || empty($colInfo['Type'])) {
        return $fallbackDefault;
    }

    $type = (string) $colInfo['Type'];
    if (stripos($type, 'enum(') !== 0) {
        return $candidates[0] ?? $fallbackDefault;
    }

    preg_match_all("/'([^']+)'/", $type, $matches);
    $allowed = $matches[1] ?? [];
    if (empty($allowed)) {
        return $fallbackDefault;
    }

    foreach ($candidates as $cand) {
        foreach ($allowed as $opt) {
            if (strcasecmp($cand, $opt) === 0) {
                return $opt;
            }
        }
    }

    return $colInfo['Default'] ?? $allowed[0];
};

$userColumns = [];
try {
    $userColumns = $getColumns('users');
} catch (Throwable $ex) {
    $dbError = $ex->getMessage();
}

$phoneCol   = in_array('no_hp', $userColumns, true) ? 'no_hp' : (in_array('telepon', $userColumns, true) ? 'telepon' : null);
$addressCol = in_array('alamat', $userColumns, true) ? 'alamat' : null;
$emailCol   = in_array('email', $userColumns, true) ? 'email' : null;

// Proses POST: Edit Profil, Edit Donasi, Hapus Donasi, atau Tandai Sudah Diambil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $userId > 0) {
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'update_profile') {
        $newName    = trim((string) ($_POST['nama'] ?? ''));
        $newPhone   = trim((string) ($_POST['no_hp'] ?? ''));
        $newAddress = trim((string) ($_POST['alamat'] ?? ''));

        if ($newName === '') {
            $errors[] = 'Nama lengkap wajib diisi.';
        } else {
            try {
                $setParts = ["nama = :nama"];
                $params   = [':nama' => $newName, ':id' => $userId];

                if ($phoneCol !== null) {
                    $setParts[]       = "{$phoneCol} = :phone";
                    $params[':phone'] = $newPhone !== '' ? $newPhone : null;
                }
                if ($addressCol !== null) {
                    $setParts[]         = "{$addressCol} = :address";
                    $params[':address'] = $newAddress !== '' ? $newAddress : null;
                }

                if (isset($db) && $db instanceof PDO) {
                    $stmt = $db->prepare("UPDATE users SET " . implode(', ', $setParts) . " WHERE id = :id");
                    $stmt->execute($params);
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $mSet    = ["nama = ?"];
                    $types   = "s";
                    $mParams = [$newName];
                    if ($phoneCol !== null) {
                        $mSet[]    = "{$phoneCol} = ?";
                        $types    .= "s";
                        $mParams[] = $newPhone !== '' ? $newPhone : null;
                    }
                    if ($addressCol !== null) {
                        $mSet[]    = "{$addressCol} = ?";
                        $types    .= "s";
                        $mParams[] = $newAddress !== '' ? $newAddress : null;
                    }
                    $types    .= "i";
                    $mParams[] = $userId;

                    $stmt = mysqli_prepare($conn, "UPDATE users SET " . implode(', ', $mSet) . " WHERE id = ?");
                    mysqli_stmt_bind_param($stmt, $types, ...$mParams);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }

                $_SESSION['user']['nama'] = $newName;
                $_SESSION['nama']         = $newName;
                if ($phoneCol !== null) {
                    $_SESSION['user'][$phoneCol] = $newPhone;
                }
                if ($addressCol !== null) {
                    $_SESSION['user'][$addressCol] = $newAddress;
                }
                $successMsg = 'Profil berhasil diperbarui.';
            } catch (Throwable $ex) {
                $errors[] = 'Gagal memperbarui profil: ' . $ex->getMessage();
            }
        }

    } elseif ($action === 'edit_donation') {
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

                // Sinkronkan juga ke tabel donations jika ada
                if ($tableExists('donations')) {
                    $donCols    = $getColumns('donations');
                    $donStatus  = $statusReq === 'habis'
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

                header('Location: profil.php?edited=1');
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

                header('Location: profil.php?deleted=1');
                exit;
            } catch (Throwable $ex) {
                $errors[] = 'Gagal menghapus donasi: ' . $ex->getMessage();
            }
        }

    } elseif ($action === 'sudah_diambil') {
        $idPermintaan = (int) ($_POST['id_permintaan'] ?? 0);
        if ($idPermintaan > 0) {
            try {
                $resCol = null;
                if (isset($db) && $db instanceof PDO) {
                    $stC = $db->query("SHOW COLUMNS FROM permintaan LIKE 'status_verifikasi'");
                    $resCol = $stC ? $stC->fetch(PDO::FETCH_ASSOC) : null;
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $qC = mysqli_query($conn, "SHOW COLUMNS FROM permintaan LIKE 'status_verifikasi'");
                    $resCol = $qC ? mysqli_fetch_assoc($qC) : null;
                    if ($qC) mysqli_free_result($qC);
                }

                if ($resCol && !empty($resCol['Type']) && stripos($resCol['Type'], 'enum(') === 0 && stripos($resCol['Type'], 'Sudah Diambil') === false) {
                    $newType  = preg_replace('/\)$/', ",'Sudah Diambil')", $resCol['Type']);
                    $alterSql = "ALTER TABLE permintaan MODIFY status_verifikasi {$newType} NOT NULL DEFAULT 'Pending'";
                    if (isset($db) && $db instanceof PDO) {
                        $db->exec($alterSql);
                    } elseif (isset($conn) && $conn instanceof mysqli) {
                        mysqli_query($conn, $alterSql);
                    }
                }

                $infoReq = null;
                $sqlInfo = "
                    SELECT p.id_permintaan, p.id_barang, i.nama_barang, i.user_id AS owner_id
                    FROM permintaan p
                    JOIN items i ON p.id_barang = i.id
                    WHERE p.id_permintaan = ? AND p.id_penerima = ?
                    LIMIT 1
                ";
                if (isset($db) && $db instanceof PDO) {
                    $stI = $db->prepare($sqlInfo);
                    $stI->execute([$idPermintaan, $userId]);
                    $infoReq = $stI->fetch(PDO::FETCH_ASSOC);
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $stI = mysqli_prepare($conn, $sqlInfo);
                    mysqli_stmt_bind_param($stI, "ii", $idPermintaan, $userId);
                    mysqli_stmt_execute($stI);
                    $infoReq = mysqli_fetch_assoc(mysqli_stmt_get_result($stI));
                    mysqli_stmt_close($stI);
                }

                if ($infoReq) {
                    $idBarang = (int) $infoReq['id_barang'];
                    $ownerId  = (int) $infoReq['owner_id'];

                    if (isset($db) && $db instanceof PDO) {
                        $db->prepare("UPDATE permintaan SET status_verifikasi = 'Sudah Diambil' WHERE id_permintaan = ? AND id_penerima = ?")
                           ->execute([$idPermintaan, $userId]);
                    } elseif (isset($conn) && $conn instanceof mysqli) {
                        $stU = mysqli_prepare($conn, "UPDATE permintaan SET status_verifikasi = 'Sudah Diambil' WHERE id_permintaan = ? AND id_penerima = ?");
                        mysqli_stmt_bind_param($stU, "ii", $idPermintaan, $userId);
                        mysqli_stmt_execute($stU);
                        mysqli_stmt_close($stU);
                    }

                    if ($tableExists('donations')) {
                        if (isset($db) && $db instanceof PDO) {
                            $db->prepare("UPDATE donations SET status = 'selesai' WHERE id = ?")->execute([$idBarang]);
                        } elseif (isset($conn) && $conn instanceof mysqli) {
                            $stD = mysqli_prepare($conn, "UPDATE donations SET status = 'selesai' WHERE id = ?");
                            mysqli_stmt_bind_param($stD, "i", $idBarang);
                            mysqli_stmt_execute($stD);
                            mysqli_stmt_close($stD);
                        }
                    }

                    if ($ownerId > 0 && $tableExists('notifications')) {
                        $judulN = $infoReq['nama_barang'] . ' telah diambil';
                        $deskN  = $username . ' mengonfirmasi bahwa barang donasi sudah berhasil diambil.';
                        $linkN  = 'status-donasi.php?tab=donasi';
                        if (isset($db) && $db instanceof PDO) {
                            $db->prepare("INSERT INTO notifications (user_id, judul, deskripsi, link, dibaca, created_at) VALUES (?, ?, ?, ?, 0, NOW())")
                               ->execute([$ownerId, $judulN, $deskN, $linkN]);
                        } elseif (isset($conn) && $conn instanceof mysqli) {
                            $stN = mysqli_prepare($conn, "INSERT INTO notifications (user_id, judul, deskripsi, link, dibaca, created_at) VALUES (?, ?, ?, ?, 0, NOW())");
                            mysqli_stmt_bind_param($stN, "isss", $ownerId, $judulN, $deskN, $linkN);
                            mysqli_stmt_execute($stN);
                            mysqli_stmt_close($stN);
                        }
                    }

                    header("Location: profil.php?diambil=1");
                    exit;
                }
            } catch (Throwable $ex) {
                $errors[] = 'Gagal memperbarui status pengambilan: ' . $ex->getMessage();
            }
        }
    }
}

// Ambil data profil, ringkasan donasi milik user, dan ringkasan permintaan user
$totalDonasi      = 0;
$totalPermintaan  = 0;
$myDonations      = [];
$myRequestHistory = [];

try {
    if ($userId > 0) {
        $selectCols = ["nama"];
        if ($emailCol !== null) $selectCols[] = $emailCol;
        if ($phoneCol !== null) $selectCols[] = $phoneCol;
        if ($addressCol !== null) $selectCols[] = $addressCol;

        if (isset($db) && $db instanceof PDO) {
            $stmtU = $db->prepare("SELECT " . implode(', ', $selectCols) . " FROM users WHERE id = :id LIMIT 1");
            $stmtU->execute([':id' => $userId]);
            if ($rowU = $stmtU->fetch(PDO::FETCH_ASSOC)) {
                $username = $rowU['nama'] ?? $username;
                if ($emailCol !== null) $email = $rowU[$emailCol] ?? $email;
                if ($phoneCol !== null) $phone = (string) ($rowU[$phoneCol] ?? '');
                if ($addressCol !== null) $address = (string) ($rowU[$addressCol] ?? '');
            }

            $stmtD = $db->prepare("
                SELECT i.*,
                       (SELECT COUNT(*) FROM permintaan p WHERE p.id_barang = i.id) AS total_pemohon,
                       (SELECT COUNT(*) FROM permintaan p WHERE p.id_barang = i.id AND LOWER(p.status_verifikasi) IN ('pending', 'menunggu')) AS pemohon_menunggu
                FROM items i
                WHERE i.user_id = :uid
                ORDER BY i.created_at DESC, i.id DESC
            ");
            $stmtD->execute([':uid' => $userId]);
            $myDonations = $stmtD->fetchAll(PDO::FETCH_ASSOC);
            $totalDonasi = count($myDonations);

            $stmtHist = $db->prepare("
                SELECT p.id_permintaan, p.id_barang, p.status_verifikasi, p.tanggal_pengajuan, p.catatan,
                       i.nama_barang, i.kategori, i.lokasi, i.foto,
                       d.nama AS nama_pemberi
                FROM permintaan p
                JOIN items i ON p.id_barang = i.id
                LEFT JOIN users d ON i.user_id = d.id
                WHERE p.id_penerima = :uid
                ORDER BY p.tanggal_pengajuan DESC, p.id_permintaan DESC
            ");
            $stmtHist->execute([':uid' => $userId]);
            $myRequestHistory = $stmtHist->fetchAll(PDO::FETCH_ASSOC);
            $totalPermintaan  = count($myRequestHistory);
        } elseif (isset($conn) && $conn instanceof mysqli) {
            $stmtU = mysqli_prepare($conn, "SELECT " . implode(', ', $selectCols) . " FROM users WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtU, "i", $userId);
            mysqli_stmt_execute($stmtU);
            $resU = mysqli_stmt_get_result($stmtU);
            if ($rowU = mysqli_fetch_assoc($resU)) {
                $username = $rowU['nama'] ?? $username;
                if ($emailCol !== null) $email = $rowU[$emailCol] ?? $email;
                if ($phoneCol !== null) $phone = (string) ($rowU[$phoneCol] ?? '');
                if ($addressCol !== null) $address = (string) ($rowU[$addressCol] ?? '');
            }
            mysqli_stmt_close($stmtU);

            $stmtD = mysqli_prepare($conn, "
                SELECT i.*,
                       (SELECT COUNT(*) FROM permintaan p WHERE p.id_barang = i.id) AS total_pemohon,
                       (SELECT COUNT(*) FROM permintaan p WHERE p.id_barang = i.id AND LOWER(p.status_verifikasi) IN ('pending', 'menunggu')) AS pemohon_menunggu
                FROM items i
                WHERE i.user_id = ?
                ORDER BY i.created_at DESC, i.id DESC
            ");
            mysqli_stmt_bind_param($stmtD, "i", $userId);
            mysqli_stmt_execute($stmtD);
            $resD = mysqli_stmt_get_result($stmtD);
            while ($row = mysqli_fetch_assoc($resD)) $myDonations[] = $row;
            mysqli_stmt_close($stmtD);
            $totalDonasi = count($myDonations);

            $stmtHist = mysqli_prepare($conn, "
                SELECT p.id_permintaan, p.id_barang, p.status_verifikasi, p.tanggal_pengajuan, p.catatan,
                       i.nama_barang, i.kategori, i.lokasi, i.foto,
                       d.nama AS nama_pemberi
                FROM permintaan p
                JOIN items i ON p.id_barang = i.id
                LEFT JOIN users d ON i.user_id = d.id
                WHERE p.id_penerima = ?
                ORDER BY p.tanggal_pengajuan DESC, p.id_permintaan DESC
            ");
            mysqli_stmt_bind_param($stmtHist, "i", $userId);
            mysqli_stmt_execute($stmtHist);
            $resHist = mysqli_stmt_get_result($stmtHist);
            while ($row = mysqli_fetch_assoc($resHist)) $myRequestHistory[] = $row;
            mysqli_stmt_close($stmtHist);
            $totalPermintaan = count($myRequestHistory);
        } else {
            $dbError = "Koneksi database (\$db / \$conn) tidak ditemukan di includes/auth.php.";
        }
    }
} catch (Throwable $ex) {
    $dbError = $ex->getMessage();
}

$previewDonations = array_slice($myDonations, 0, 3);
$previewRequests  = array_slice($myRequestHistory, 0, 3);

$kata     = preg_split('/\s+/', trim($username));
$initials = count($kata) > 1
    ? strtoupper(substr($kata[0], 0, 1) . substr(end($kata), 0, 1))
    : strtoupper(substr($kata[0] ?? 'U', 0, 2));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ShareSpace - Profil</title>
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
                <a href="status-donasi.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Aktivitas</a>
                <a href="profil.php" class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-[#EEF2FF] text-[#2554E8]">Profil</a>
            </nav>

            <div class="flex items-center gap-2.5 shrink-0">
                <a href="notifikasi.php" class="relative w-10 h-10 rounded-full border border-slate-200 bg-white flex items-center justify-center text-slate-700 hover:bg-slate-50 transition-colors" aria-label="Notifikasi">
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

        <?php if ($successMsg !== null): ?>
            <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800">
                <?= e($successMsg) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800 space-y-1">
                <?php foreach ($errors as $err): ?>
                    <p><?= e($err) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- KOLOM KIRI: Area Profil -->
            <div class="lg:col-span-5 space-y-5">
                <section class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs">
                    <div class="flex items-center justify-between gap-4">
                        <div class="flex items-center gap-4 min-w-0">
                            <div class="w-14 h-14 rounded-2xl bg-[#EEF2FF] text-[#2554E8] text-lg font-bold flex items-center justify-center shrink-0">
                                <?= e($initials) ?>
                            </div>
                            <div class="min-w-0">
                                <h1 class="text-lg font-bold text-slate-900 truncate"><?= e($username) ?></h1>
                                <p class="text-xs text-slate-500 truncate"><?= e($email) ?></p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onclick="openModal('editProfilModal')"
                            class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors shrink-0 cursor-pointer"
                        >
                            Edit Profil
                        </button>
                    </div>

                    <?php if ($phone !== '' || $address !== ''): ?>
                        <div class="mt-4 pt-4 border-t border-slate-100 space-y-1.5 text-xs text-slate-600">
                            <?php if ($phone !== ''): ?>
                                <p><span class="text-slate-400">No. HP:</span> <?= e($phone) ?></p>
                            <?php endif; ?>
                            <?php if ($address !== ''): ?>
                                <p><span class="text-slate-400">Alamat:</span> <?= e($address) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="grid grid-cols-2 gap-3 mt-5 pt-5 border-t border-slate-100">
                        <a href="status-donasi.php?tab=donasi" class="rounded-xl bg-[#F3F6FD] hover:bg-[#E8EEFC] p-3.5 transition-colors">
                            <p class="text-xl font-bold text-slate-900"><?= $totalDonasi ?></p>
                            <p class="text-[11px] font-medium text-slate-600 mt-0.5">Barang Dibagikan</p>
                        </a>
                        <a href="status-donasi.php?tab=permintaan" class="rounded-xl bg-[#F3F6FD] hover:bg-[#E8EEFC] p-3.5 transition-colors">
                            <p class="text-xl font-bold text-slate-900"><?= $totalPermintaan ?></p>
                            <p class="text-[11px] font-medium text-slate-600 mt-0.5">Permintaan Diajukan</p>
                        </a>
                    </div>

                    <div class="mt-5 pt-5 border-t border-slate-100">
                        <a href="status-donasi.php" class="w-full py-2.5 px-4 rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-semibold flex items-center justify-center transition-colors">
                            Kelola Donasi &amp; Permintaan
                        </a>
                    </div>
                </section>
            </div>

            <!-- KOLOM KANAN: Ringkasan Riwayat Donasi & Riwayat Permintaan Saya -->
            <div class="lg:col-span-7 space-y-8">

                <!-- 1. RIWAYAT DONASI SAYA -->
                <section class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Riwayat Donasi Saya</h2>
                            <p class="text-xs text-slate-400">Menampilkan <?= count($previewDonations) ?> dari <?= $totalDonasi ?> barang dibagikan</p>
                        </div>
                        <a href="status-donasi.php?tab=donasi" class="text-xs font-semibold text-[#2554E8] hover:underline">
                            Lihat Semua &rarr;
                        </a>
                    </div>

                    <?php if (empty($previewDonations)): ?>
                        <div class="bg-white rounded-2xl border border-slate-200/90 p-6 text-center">
                            <p class="text-sm font-medium text-slate-600">Belum ada barang yang dibagikan.</p>
                            <a href="bagikan.php" class="inline-flex mt-3 px-4 py-2 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors">
                                Bagikan Barang
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="space-y-3.5">
                            <?php foreach ($previewDonations as $don): ?>
                                <?php
                                    $stDon       = trim((string) ($don['status'] ?? 'Tersedia'));
                                    $stDonLower  = strtolower($stDon);
                                    $donBadge    = 'bg-emerald-100 text-emerald-700';
                                    if (strpos($stDonLower, 'pesan') !== false || strpos($stDonLower, 'proses') !== false) {
                                        $donBadge = 'bg-amber-100 text-amber-700';
                                    } elseif (strpos($stDonLower, 'selesai') !== false || strpos($stDonLower, 'habis') !== false) {
                                        $donBadge = 'bg-slate-100 text-slate-600';
                                    }
                                    $fotoDon         = trim((string) ($don['foto'] ?? ''));
                                    $totalPemohon    = (int) ($don['total_pemohon'] ?? 0);
                                    $pemohonMenunggu = (int) ($don['pemohon_menunggu'] ?? 0);
                                ?>
                                <article class="bg-white rounded-2xl border border-slate-200/90 p-5 shadow-2xs space-y-4">
                                    <div class="flex items-start gap-4">
                                        <div class="w-16 h-16 rounded-2xl bg-slate-200/75 flex items-center justify-center text-slate-400 font-semibold text-sm overflow-hidden shrink-0">
                                            <?php if ($fotoDon !== '' && file_exists(__DIR__ . '/' . ltrim($fotoDon, '/'))): ?>
                                                <img src="<?= e($fotoDon) ?>" alt="<?= e($don['nama_barang'] ?? 'Foto') ?>" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <span>Foto</span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-start justify-between gap-2">
                                                <h3 class="text-base font-bold text-slate-900 truncate">
                                                    <?= e($don['nama_barang'] ?? 'Barang Donasi') ?>
                                                </h3>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold shrink-0 <?= $donBadge ?>">
                                                    <?= e(ucfirst($stDon)) ?>
                                                </span>
                                            </div>
                                            <p class="text-xs text-slate-400 mt-1">
                                                <?= e($don['kategori'] ?? 'Lainnya') ?> &bull; <?= (int) ($don['jumlah'] ?? 1) ?> unit &bull; <?= e(format_tanggal_id($don['created_at'] ?? '')) ?>
                                            </p>
                                            <p class="text-xs text-slate-600 mt-2">
                                                <?php if ($pemohonMenunggu > 0): ?>
                                                    <span class="font-semibold text-[#2554E8]"><?= $pemohonMenunggu ?> permintaan baru</span> menunggu verifikasi dari total <?= $totalPemohon ?> pemohon.
                                                <?php elseif ($totalPemohon > 0): ?>
                                                    Ada <?= $totalPemohon ?> riwayat permintaan untuk barang ini.
                                                <?php else: ?>
                                                    Belum ada permintaan masuk untuk barang ini.
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- 2 Tombol Sejajar: Verifikasi Permintaan & Edit Donasi (Jadwalkan Penjemputan dihilangkan) -->
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                                        <a href="status-verifikasi.php?id=<?= (int) $don['id'] ?>" class="py-2.5 px-3 rounded-xl bg-[#2554E8] hover:bg-blue-700 text-white text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors">
                                            <span>Verifikasi Permintaan</span>
                                        </a>
                                        <button
                                            type="button"
                                            onclick='openEditDonasiModal(<?= json_encode([
                                                "id"          => (int) $don["id"],
                                                "nama_barang" => (string) ($don["nama_barang"] ?? ""),
                                                "kategori"    => (string) ($don["kategori"] ?? "Lainnya"),
                                                "jumlah"      => (int) ($don["jumlah"] ?? 1),
                                                "kondisi"     => (string) ($don["kondisi"] ?? "Bagus"),
                                                "lokasi"      => (string) ($don["lokasi"] ?? ""),
                                                "deskripsi"   => (string) ($don["deskripsi"] ?? ""),
                                                "status"      => strtolower(trim((string) ($don["status"] ?? "tersedia"))) === "habis" ? "habis" : "tersedia",
                                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                            class="py-2.5 px-3 rounded-xl bg-[#F3F6FD] hover:bg-[#E8EEFC] text-[#2554E8] text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                                        >
                                            <span>Edit Donasi</span>
                                        </button>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- 2. RIWAYAT PERMINTAAN SAYA -->
                <section class="space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Riwayat Permintaan Saya</h2>
                            <p class="text-xs text-slate-400">Menampilkan <?= count($previewRequests) ?> dari <?= $totalPermintaan ?> barang diminta</p>
                        </div>
                        <a href="status-donasi.php?tab=permintaan" class="text-xs font-semibold text-[#2554E8] hover:underline">
                            Lihat Semua &rarr;
                        </a>
                    </div>

                    <?php if (empty($previewRequests)): ?>
                        <div class="bg-white rounded-2xl border border-slate-200/90 p-6 text-center">
                            <p class="text-sm font-medium text-slate-600">Belum ada riwayat permintaan barang.</p>
                            <a href="jelajahi.php" class="inline-flex mt-3 px-4 py-2 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors">
                                Jelajahi Barang
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="space-y-3.5">
                            <?php foreach ($previewRequests as $req): ?>
                                <?php
                                    $statusVerif = trim((string) ($req['status_verifikasi'] ?? 'Menunggu'));
                                    $statusLower = strtolower($statusVerif);

                                    $isDisetujui    = (strpos($statusLower, 'setuju') !== false || strpos($statusLower, 'terima') !== false);
                                    $isSudahDiambil = (strpos($statusLower, 'ambil') !== false || strpos($statusLower, 'selesai') !== false);
                                    $isDitolak      = (strpos($statusLower, 'tolak') !== false || strpos($statusLower, 'batal') !== false);

                                    $badgeClass = 'bg-amber-100 text-amber-700';
                                    if ($isSudahDiambil) {
                                        $badgeClass = 'bg-blue-100 text-[#2554E8]';
                                    } elseif ($isDisetujui) {
                                        $badgeClass = 'bg-emerald-100 text-emerald-700';
                                    } elseif ($isDitolak) {
                                        $badgeClass = 'bg-rose-100 text-rose-700';
                                    }

                                    $catatanTeks = trim((string) ($req['catatan'] ?? ''));
                                    if ($catatanTeks === '') {
                                        if ($isSudahDiambil) {
                                            $catatanTeks = 'Barang sudah berhasil diambil. Terima kasih telah berbagi!';
                                        } elseif ($isDisetujui) {
                                            $catatanTeks = 'Permintaanmu disetujui. Tekan tombol di bawah setelah barang selesai diambil.';
                                        } elseif ($isDitolak) {
                                            $catatanTeks = 'Permintaan belum dapat disetujui oleh pemberi donasi.';
                                        } else {
                                            $catatanTeks = 'Permintaan sedang menunggu verifikasi dari pemberi donasi.';
                                        }
                                    }

                                    $fotoPath = trim((string) ($req['foto'] ?? ''));
                                ?>
                                <article class="bg-white rounded-2xl border border-slate-200/90 p-5 shadow-2xs space-y-4">
                                    <div class="flex items-start gap-4">
                                        <div class="w-16 h-16 rounded-2xl bg-slate-200/75 flex items-center justify-center text-slate-400 font-semibold text-sm overflow-hidden shrink-0">
                                            <?php if ($fotoPath !== '' && file_exists(__DIR__ . '/' . ltrim($fotoPath, '/'))): ?>
                                                <img src="<?= e($fotoPath) ?>" alt="<?= e($req['nama_barang'] ?? 'Foto') ?>" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <span>Foto</span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="min-w-0 flex-1">
                                            <h3 class="text-base font-bold text-slate-900 truncate">
                                                <?= e($req['nama_barang'] ?? 'Barang Donasi') ?>
                                            </h3>
                                            <div class="mt-1">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold <?= $badgeClass ?>">
                                                    <?= e($statusVerif) ?>
                                                </span>
                                            </div>
                                            <p class="text-xs text-slate-400 mt-1.5">
                                                Dari <?= e($req['nama_pemberi'] ?? 'Pemberi') ?> &bull; <?= e(format_tanggal_id($req['tanggal_pengajuan'] ?? '')) ?>
                                            </p>
                                        </div>
                                    </div>

                                    <p class="text-xs text-slate-600 leading-relaxed">
                                        <?= e($catatanTeks) ?>
                                    </p>

                                    <?php if ($isDisetujui): ?>
                                        <form method="POST" onsubmit="return confirm('Konfirmasi bahwa barang ini sudah kamu ambil?');">
                                            <input type="hidden" name="action" value="sudah_diambil">
                                            <input type="hidden" name="id_permintaan" value="<?= (int) $req['id_permintaan'] ?>">
                                            <button
                                                type="submit"
                                                class="w-full py-3 px-4 rounded-xl bg-[#059669] hover:bg-[#047857] active:scale-[0.99] text-white text-xs font-semibold flex items-center justify-center gap-2 transition-all cursor-pointer"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                </svg>
                                                <span>Tandai Sudah Diambil</span>
                                            </button>
                                        </form>
                                    <?php elseif ($isSudahDiambil): ?>
                                        <div class="w-full py-2.5 px-4 rounded-xl bg-blue-50 border border-blue-100 text-[#2554E8] text-xs font-semibold flex items-center justify-center gap-2">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                            <span>Barang Sudah Diambil</span>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <p class="text-center text-xs text-slate-400 pt-2">
                    Barang berpindah, kebaikan bertambah.
                </p>
            </div>
        </div>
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

            <a href="status-donasi.php" class="flex flex-col items-center gap-1 py-1 text-slate-500 hover:text-slate-900">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <rect x="4" y="4" width="16" height="12" rx="2"/>
                    <path stroke-linecap="round" d="M2 20h20"/>
                </svg>
                <span class="text-[11px] font-medium">Aktivitas</span>
            </a>

            <a href="profil.php" class="flex flex-col items-center gap-1 py-1 text-[#2554E8]">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/>
                    <circle cx="12" cy="7" r="4"/>
                </svg>
                <span class="text-[11px] font-semibold">Profil</span>
            </a>
        </div>
    </nav>

    <!-- MODAL EDIT PROFIL -->
    <div id="editProfilModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4">
        <div class="bg-white w-full max-w-md rounded-2xl border border-slate-200 p-6 shadow-xl">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-slate-900">Edit Profil</h3>
                <button type="button" onclick="closeModal('editProfilModal')" class="text-slate-400 hover:text-slate-600 text-lg leading-none cursor-pointer">&times;</button>
            </div>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="action" value="update_profile">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap</label>
                    <input type="text" name="nama" value="<?= e($username) ?>" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#2554E8]">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Email</label>
                    <input type="email" value="<?= e($email) ?>" disabled class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-400">
                </div>
                <?php if ($phoneCol !== null): ?>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor HP / WhatsApp</label>
                        <input type="text" name="no_hp" value="<?= e($phone) ?>" placeholder="Contoh: 08123456789" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#2554E8]">
                    </div>
                <?php endif; ?>
                <?php if ($addressCol !== null): ?>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Alamat</label>
                        <textarea name="alamat" rows="2" placeholder="Alamat lengkap" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs focus:outline-none focus:border-[#2554E8]"><?= e($address) ?></textarea>
                    </div>
                <?php endif; ?>
                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" onclick="closeModal('editProfilModal')" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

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

        ['editProfilModal', 'editDonasiModal'].forEach((modalId) => {
            document.getElementById(modalId)?.addEventListener('click', (e) => {
                if (e.target.id === modalId) closeModal(modalId);
            });
        });
    </script>
</body>
</html>