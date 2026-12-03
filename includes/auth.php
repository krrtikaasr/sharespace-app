<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!function_exists('e')) {
    function e($str) {
        return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('current_user_id')) {
    function current_user_id() {
        return (int) ($_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? $_SESSION['id_user'] ?? 0);
    }
}

if (!function_exists('current_user')) {
    function current_user() {
        return $_SESSION['user'] ?? null;
    }
}

if (!function_exists('is_logged_in')) {
    function is_logged_in() {
        return current_user_id() > 0;
    }
}

if (!function_exists('arah_role')) {
    function arah_role($role = null) {
        if ($role === null) {
            $role = $_SESSION['user']['role'] ?? $_SESSION['role'] ?? 'user';
        }
        $role = strtolower(trim((string) $role));
        if ($role === 'admin') {
            return 'admin/dashboard.php';
        }
        return 'beranda.php';
    }
}

if (!function_exists('redirect_role')) {
    function redirect_role($role = null) {
        header('Location: ' . arah_role($role));
        exit;
    }
}

if (!function_exists('wajib_login')) {
    function wajib_login() {
        if (!is_logged_in()) {
            header('Location: masuk.php');
            exit;
        }
    }
}

if (!function_exists('wajib_admin')) {
    function wajib_admin() {
        wajib_login();
        $role = strtolower((string) ($_SESSION['user']['role'] ?? $_SESSION['role'] ?? 'user'));
        if ($role !== 'admin') {
            header('Location: beranda.php');
            exit;
        }
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token() {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field() {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_ok')) {
    function csrf_ok() {
        $token = (string) ($_POST['csrf_token'] ?? $_POST['csrf'] ?? '');
        return $token !== '' && hash_equals(csrf_token(), $token);
    }
}

if (!function_exists('verify_csrf')) {
    function verify_csrf() {
        return csrf_ok();
    }
}