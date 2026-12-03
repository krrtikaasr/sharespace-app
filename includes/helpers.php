<?php
if (!function_exists('e')) {
    function e($s) {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('inisial')) {
    function inisial($nama) {
        $kata = preg_split('/\s+/', trim((string) $nama));
        if (count($kata) > 1) {
            return strtoupper(substr($kata[0], 0, 1) . substr(end($kata), 0, 1));
        }
        return strtoupper(substr($kata[0] ?? 'U', 0, 2));
    }
}

if (!function_exists('warna_avatar')) {
    function warna_avatar($id) {
        $warna = [
            'bg-blue-100 text-blue-700',
            'bg-emerald-100 text-emerald-700',
            'bg-amber-100 text-amber-700',
            'bg-purple-100 text-purple-700',
            'bg-rose-100 text-rose-700',
        ];
        return $warna[abs((int) $id) % count($warna)];
    }
}

if (!function_exists('waktu_relatif')) {
    function waktu_relatif($datetime) {
        if (empty($datetime)) return '-';
        try {
            $waktu    = new DateTime($datetime);
            $sekarang = new DateTime();
            $selisih  = $sekarang->getTimestamp() - $waktu->getTimestamp();

            if ($selisih < 60) return 'Baru saja';
            if ($selisih < 3600) return floor($selisih / 60) . ' menit lalu';
            if ($selisih < 86400) return floor($selisih / 3600) . ' jam lalu';
            if ($selisih < 604800) return floor($selisih / 86400) . ' hari lalu';
            return $waktu->format('d M Y');
        } catch (Throwable $ex) {
            return (string) $datetime;
        }
    }
}

if (!function_exists('format_jarak')) {
    function format_jarak($km) {
        $nilai = (float) $km;
        if ($nilai < 1) {
            return round($nilai * 1000) . ' m';
        }
        return number_format($nilai, 1, ',', '.') . ' km';
    }
}

if (!function_exists('foto_atau_placeholder')) {
    function foto_atau_placeholder($foto, $alt = '', $class = 'w-16 h-16 rounded-xl') {
        $src = 'assets/roti-gandum.png';
        $raw = trim((string) $foto);
        if ($raw !== '') {
            if (preg_match('#^https?://#i', $raw)) {
                $src = $raw;
            } elseif (file_exists(__DIR__ . '/../' . ltrim($raw, '/'))) {
                $src = ltrim($raw, '/');
            } elseif (file_exists(__DIR__ . '/../uploads/' . basename($raw))) {
                $src = 'uploads/' . basename($raw);
            }
        }
        return '<img src="' . e($src) . '" alt="' . e($alt) . '" class="object-cover bg-slate-100 ' . e($class) . '">';
    }
}

if (!function_exists('badge_status')) {
    function badge_status($status) {
        $key = strtolower(trim((string) $status));
        $map = [
            'tersedia'    => ['Tersedia', 'bg-emerald-50 text-emerald-700'],
            'menunggu'    => ['Menunggu Verifikasi', 'bg-amber-50 text-amber-700'],
            'pending'     => ['Menunggu Verifikasi', 'bg-amber-50 text-amber-700'],
            'atur_jadwal' => ['Atur Jadwal', 'bg-blue-50 text-blue-700'],
            'disetujui'   => ['Disetujui', 'bg-blue-50 text-blue-700'],
            'diterima'    => ['Diterima', 'bg-blue-50 text-blue-700'],
            'selesai'     => ['Selesai', 'bg-slate-100 text-slate-600'],
            'habis'       => ['Habis', 'bg-slate-100 text-slate-600'],
            'ditolak'     => ['Ditolak', 'bg-rose-50 text-rose-700'],
        ];
        [$label, $cls] = $map[$key] ?? [ucfirst((string) $status), 'bg-slate-100 text-slate-700'];
        return '<span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold ' . $cls . '">' . e($label) . '</span>';
    }
}

if (!function_exists('icon')) {
    function icon($name, $class = 'w-4 h-4') {
        $paths = [
            'check'        => '<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>',
            'x'            => '<path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>',
            'check-circle' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
            'map-pin'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 22s7-7 7-12a7 7 0 00-14 0c0 5 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
            'calendar'     => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        ];
        $path = $paths[$name] ?? '';
        return '<svg class="' . e($class) . '" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">' . $path . '</svg>';
    }
}

if (!function_exists('ambil_donasi_user')) {
    function ambil_donasi_user($pdo, $userId) {
        if (!$pdo || !$userId) return [];
        try {
            $stmt = $pdo->prepare('SELECT id, nama_barang, jumlah, foto, status, created_at FROM donations WHERE user_id = ? ORDER BY created_at DESC');
            $stmt->execute([(int) $userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $ex) {
            return [];
        }
    }
}

if (!function_exists('tambah_notifikasi')) {
    function tambah_notifikasi($pdo, $userId, $judul, $deskripsi = null, $link = null) {
        if (!$pdo || !$userId) return false;
        try {
            $stmt = $pdo->prepare('INSERT INTO notifications (user_id, judul, deskripsi, link, dibaca, created_at) VALUES (?, ?, ?, ?, 0, NOW())');
            return $stmt->execute([(int) $userId, (string) $judul, $deskripsi, $link]);
        } catch (Throwable $ex) {
            return false;
        }
    }
}