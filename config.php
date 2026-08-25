<?php
session_start();

const DB_HOST = '127.0.0.1';
const DB_NAME = 'ndf_system_v3';
const DB_USER = 'root';
const DB_PASS = '';

function server_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function database_exists(): bool {
    try {
        $stmt = server_db()->prepare('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME=?');
        $stmt->execute([DB_NAME]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function money($value): string { return '₱' . number_format((float)$value, 2); }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function is_logged_in(): bool { return isset($_SESSION['user']); }
function current_role(): string { return $_SESSION['user']['role'] ?? ''; }
function current_user_id(): ?int { return isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null; }
function current_customer_id(): ?int { return isset($_SESSION['user']['customer_id']) && $_SESSION['user']['customer_id'] ? (int)$_SESSION['user']['customer_id'] : null; }
function is_customer(): bool { return current_role() === 'customer'; }
function is_internal(): bool { return in_array(current_role(), ['owner','manager','staff'], true); }
function is_owner(): bool { return current_role() === 'owner'; }
function is_manager(): bool { return current_role() === 'manager'; }

function require_login(): void {
    if (!database_exists()) redirect('setup.php');
    if (!is_logged_in()) redirect('login.php');
}

function default_manager_permission(string $module, bool $manage): bool {
    if ($module === 'users') return false;
    return in_array($module, ['dashboard','customers','suppliers','inventory','products','orders','projects','purchases','expenses','sales','reports','audit','search'], true);
}

function has_permission(string $module, bool $manage=false): bool {
    if (!is_logged_in()) return false;
    $role = current_role();
    if ($role === 'owner') return true;
    if ($role === 'manager') return default_manager_permission($module, $manage);
    if ($role === 'customer') return in_array($module, ['portal','catalog','my_orders'], true);
    if ($role !== 'staff') return false;
    if ($module === 'dashboard') return true;
    if ($module === 'search') return true;

    try {
        $stmt = db()->prepare('SELECT can_view, can_manage FROM user_permissions WHERE user_id=? AND module_name=? LIMIT 1');
        $stmt->execute([current_user_id(), $module]);
        $p = $stmt->fetch();
        if (!$p) return false;
        return $manage ? (bool)$p['can_manage'] : (bool)$p['can_view'];
    } catch (Throwable $e) {
        return false;
    }
}

function require_permission(string $module, bool $manage=false): void {
    require_login();
    if (!has_permission($module, $manage)) {
        http_response_code(403);
        exit('Access denied. Your account does not have permission for this module.');
    }
}

function audit(string $action, string $module, ?int $recordId = null): void {
    if (!is_logged_in() || !database_exists()) return;
    $stmt = db()->prepare('INSERT INTO audit_logs (user_id, action, module, record_id) VALUES (?,?,?,?)');
    $stmt->execute([current_user_id(), $action, $module, $recordId]);
}

function flash(string $message, string $type='success'): void {
    $_SESSION['flash'] = ['message'=>$message,'type'=>$type];
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Invalid CSRF token');
    }
}

function module_labels(): array {
    return [
        'customers'=>'Customers',
        'suppliers'=>'Suppliers',
        'inventory'=>'Inventory',
        'products'=>'Products',
        'orders'=>'Customer Orders',
        'projects'=>'Projects / Costing',
        'purchases'=>'Purchases',
        'expenses'=>'Expenses',
        'sales'=>'Sales',
        'reports'=>'Reports',
        'audit'=>'Audit Trail',
    ];
}
