<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !hash_equals('ZmqbwHJCW3GqrQ493fI5jLKyu5KJHgMIT14r1Gxdons', (string)($_GET['key'] ?? ''))) { http_response_code(404); exit; }
define('BARBERSHOP_API_LIBRARY', true);
require_once __DIR__ . '/api.php';
try {
    [$pdo, $prefix] = database();
    $stmt = $pdo->prepare("UPDATE `{\$prefix}users` SET password_hash = ? WHERE email = ? AND platform_admin = 1");
    $stmt->execute(['$2y$10$2hf9qX4Ek9.//R16e/4LluSD/widKE3/1NZPW7eKfcQkKMMLq/OZC', 'hernandesporto@gmail.com']);
    $updated = $stmt->rowCount();
    @unlink(__FILE__);
    if ($updated !== 1) { http_response_code(404); echo json_encode(['ok'=>false,'error'=>'master_not_found']); exit; }
    echo json_encode(['ok'=>true,'updated'=>1]);
} catch (Throwable $e) {
    @unlink(__FILE__);
    http_response_code(500);
    echo json_encode(['ok'=>false,'error'=>'reset_failed']);
}

