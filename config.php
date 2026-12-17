<?php
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_NAME = 'car_rental_db';
const DB_USER = 'root';
const DB_PASS = '';

function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $url): never { header('Location: '.$url); exit; }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('Invalid form token. Go back and try again.'); }
}
function user(): ?array { return $_SESSION['user'] ?? null; }
function require_role(string $role): void { if (!user()) go('?page=login'); if (user()['role'] !== $role) { http_response_code(403); exit('Access denied.'); } }
function flash(string $message, string $kind='success'): void { $_SESSION['flash'] = [$message,$kind]; }
function valid_date(string $value): bool {
    $date=DateTime::createFromFormat('!Y-m-d',$value);
    return $date!==false && $date->format('Y-m-d')===$value;
}
function date_ok(string $start, string $end): bool {
    return valid_date($start) && valid_date($end) && $start>=date('Y-m-d') && $end>$start;
}
function page_start(string $title): void {
    $me=user(); $flash=$_SESSION['flash']??null; unset($_SESSION['flash']);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' · Alexandria Car Rental</title><link rel="stylesheet" href="style.css"></head><body><header class="top"><a class="brand" href="?">ALEXANDRIA <span>CAR RENTAL</span></a><nav><a href="?">Home</a>';
    if ($me && $me['role']==='customer') echo '<a href="?page=search">Find a car</a><a href="?page=my-bookings">My bookings</a>';
    if ($me && $me['role']==='admin') echo '<a href="?page=admin">Dashboard</a><a href="?page=cars">Cars</a><a href="?page=reservations">Reservations</a><a href="?page=reports">Reports</a>';
    echo $me ? '<span class="nav-name">'.h($me['full_name']).'</span><a class="nav-button" href="?page=logout">Sign out</a>' : '<a class="nav-button" href="?page=login">Sign in</a><a class="nav-button primary" href="?page=register">Create account</a>';
    echo '</nav></header><main class="wrap">';
    if ($flash) echo '<div class="notice '.h($flash[1]).'">'.h($flash[0]).'</div>';
}
function page_end(): void { echo '</main><footer>Database Systems Final Project · Car Rental System</footer></body></html>'; }
function field(string $label,string $name,string $type='text',string $value='',string $attrs=''): void { echo '<label>'.h($label).'<input type="'.h($type).'" name="'.h($name).'" value="'.h($value).'" '.$attrs.'></label>'; }
function csrf_input(): void { echo '<input type="hidden" name="csrf" value="'.h(csrf()).'">'; }
