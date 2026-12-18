<?php
declare(strict_types=1);
$configFile = dirname(__DIR__) . '/config.php';
if (!is_file($configFile)) { http_response_code(503); exit('Application not configured. Copy config.example.php to config.php and run install.php.'); }
$config = require $configFile;
date_default_timezone_set($config['timezone'] ?? 'Asia/Riyadh');
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('pow_session');
session_set_cookie_params(['httponly'=>true,'secure'=>$isHttps,'samesite'=>'Lax','path'=>'/']);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$dsn = 'mysql:host='.$config['db_host'].';dbname='.$config['db_name'].';charset='.($config['db_charset'] ?? 'utf8mb4');
$pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
 PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
 PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
 PDO::ATTR_EMULATE_PREPARES=>false,
]);
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_token(): string { if (empty($_SESSION['_csrf'])) $_SESSION['_csrf']=bin2hex(random_bytes(32)); return $_SESSION['_csrf']; }
function require_csrf(): void { if (!hash_equals($_SESSION['_csrf'] ?? '', $_POST['_csrf'] ?? '')) { http_response_code(419); exit('Invalid security token. Refresh and try again.'); } }
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void { if (!current_user()) { header('Location: index.php'); exit; } }
function require_role(array $roles): void { require_login(); if (!in_array(current_user()['role'], $roles, true)) { http_response_code(403); exit('Access denied.'); } }
function audit(PDO $pdo, string $action, string $type, ?int $id, array $details=[]): void {
 $s=$pdo->prepare('INSERT INTO audit_log(user_id,action,entity_type,entity_id,details_json,ip_address) VALUES(?,?,?,?,?,?)');
 $s->execute([current_user()['id'] ?? null,$action,$type,$id,json_encode($details,JSON_UNESCAPED_UNICODE),$_SERVER['REMOTE_ADDR'] ?? null]);
}
function decimal_input($value, string $label, bool $allowZero = true): float {
 $raw = trim((string)$value);
 if ($raw === '' || !preg_match('/^(?:\\d+)(?:\\.\\d{1,3})?$/', $raw)) {
  throw new RuntimeException($label.' must be a valid non-negative number (up to 3 decimal places).');
 }
 $number = (float)$raw;
 if (!is_finite($number) || (!$allowZero && $number <= 0)) {
  throw new RuntimeException($label.($allowZero ? ' is invalid.' : ' must be greater than zero.'));
 }
 return $number;
}
function money($n): string { return number_format((float)$n,2,'.',','); }
