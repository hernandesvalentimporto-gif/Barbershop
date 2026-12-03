<?php
declare(strict_types=1);

require_once __DIR__ . '/web-common.php';
if (!defined('BARBERSHOP_API_LIBRARY')) {
    define('BARBERSHOP_API_LIBRARY', true);
}
require_once __DIR__ . '/api.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function webRollbackError(PDO $pdo, string $error, int $status): never
{
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    webError($error, $status);
}

function webHandleSession(): never
{
    webRequireMethod('GET');
    webSessionStart();
    $csrf = webEnsureCsrf();
    $token = webSessionToken();
    webSessionClose();

    if ($token === null) {
        webJsonResponse(['ok' => true, 'user' => null, 'csrf' => $csrf]);
    }

    [$pdo, $prefix] = webOpenDatabase();
    $user = webStoredSessionUser($pdo, $prefix, $token);
    if ($user === null) {
        $csrf = webClearAuthentication();
        webSessionClose();
        webJsonResponse(['ok' => true, 'user' => null, 'csrf' => $csrf]);
    }
    webJsonResponse(['ok' => true, 'user' => $user, 'csrf' => $csrf]);
}

function webHandleLogin(): never
{
    webRequireMethod('POST');
    webSessionStart();
    webEnsureCsrf();
    if (!webCsrfIsValid()) {
        webSessionClose();
        webError('csrf_invalid', 403);
    }
    webSessionClose();

    $data = webReadJsonBody();
    $identifier = is_string($data['identifier'] ?? null) ? trim((string)$data['identifier']) : (is_string($data['email'] ?? null) ? trim((string)$data['email']) : '');
    $email = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false ? strtolower($identifier) : '';
    $phone = $email === '' ? apiNormalizePhone($identifier) : null;
    $password = is_string($data['password'] ?? null) ? (string)$data['password'] : '';
    if (($email === '' && $phone === null) || $password === '' || strlen($password) > 4096) {
        webError('invalid_credentials', 422);
    }

    if (!webRateLimitAllowed('login', [$identifier, webClientIdentifier()], 8, 900)) {
        webError('rate_limited', 429);
    }

    [$pdo, $prefix] = webOpenDatabase();
    $stmt = $pdo->prepare("SELECT id, name, email, phone, password_hash, role, status, platform_admin, barbershop_id
        FROM `{$prefix}users` WHERE (email = ? OR phone = ?) LIMIT 1");
    $stmt->execute([$email !== '' ? $email : '__no_email__', $phone]);
    $user = $stmt->fetch();
    if (!is_array($user) || (string)$user['status'] !== 'active'
        || !password_verify($password, (string)$user['password_hash'])) {
        webError('invalid_credentials', 401);
    }

    ensureSessions($pdo, $prefix);
    $apiToken = bin2hex(random_bytes(32));
    $session = $pdo->prepare("INSERT INTO `{$prefix}sessions`
        (user_id, token_hash, expires_at)
        VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY))");
    $session->execute([(int)$user['id'], hash('sha256', $apiToken)]);
    $safeUser = webSafeUser($user);
    $csrf = webSetAuthenticatedSession($apiToken, $safeUser);
    webSessionClose();
    webJsonResponse(['ok' => true, 'user' => $safeUser, 'csrf' => $csrf]);
}

function webHandlePlatformDashboard(): never
{
    webRequireMethod('GET');
    $context = webAuthenticatedContext();
    if (!(bool)($context['user']['platform_admin'] ?? false)) {
        webError('forbidden', 403);
    }
    $pdo = $context['pdo'];
    $prefix = $context['prefix'];
    $table = $prefix . 'subscriptions';
    $exists = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $exists->execute([$table]);
    if ((int)$exists->fetchColumn() !== 1) {
        webError('billing_not_ready', 503);
    }
    $pdo->exec("UPDATE `{$table}` SET status = 'expired'
        WHERE status = 'trialing' AND trial_ends_at IS NOT NULL AND trial_ends_at <= UTC_TIMESTAMP()");

    $scalar = static function (PDO $pdo, string $sql): int {
        return (int)$pdo->query($sql)->fetchColumn();
    };
    $metrics = [
        'barbershops' => $scalar($pdo, "SELECT COUNT(*) FROM `{$prefix}barbershops`"),
        'active_barbers' => $scalar($pdo, "SELECT COUNT(*) FROM `{$prefix}users` WHERE role = 'barber' AND status = 'active'"),
        'active_clients' => $scalar($pdo, "SELECT COUNT(*) FROM `{$prefix}users` WHERE role = 'client' AND status = 'active'"),
        'total_clients' => $scalar($pdo, "SELECT COUNT(*) FROM `{$prefix}users` WHERE role = 'client'"),
        'inactive_clients' => $scalar($pdo, "SELECT COUNT(*) FROM `{$prefix}users` WHERE role = 'client' AND status = 'inactive'"),
        'trialing' => $scalar($pdo, "SELECT COUNT(*) FROM `{$table}` WHERE status = 'trialing' AND (trial_ends_at IS NULL OR trial_ends_at > UTC_TIMESTAMP())"),
        'active_subscriptions' => $scalar($pdo, "SELECT COUNT(*) FROM `{$table}` WHERE status = 'active'"),
        'past_due' => $scalar($pdo, "SELECT COUNT(*) FROM `{$table}` WHERE status = 'past_due'"),
        'expired' => $scalar($pdo, "SELECT COUNT(*) FROM `{$table}` WHERE status = 'expired' OR (status = 'trialing' AND trial_ends_at <= UTC_TIMESTAMP())"),
    ];

    $statusStmt = $pdo->query("SELECT status, COUNT(*) AS total FROM `{$table}` GROUP BY status ORDER BY status");
    $statusCounts = [];
    foreach ($statusStmt->fetchAll() as $row) {
        $statusCounts[(string)$row['status']] = (int)$row['total'];
    }

    $trialStmt = $pdo->query("SELECT s.id, s.barbershop_id, b.name AS barbershop_name,
            s.status, s.trial_started_at, s.trial_ends_at, s.current_period_end,
            p.code AS plan_code, p.name AS plan_name
        FROM `{$table}` s
        LEFT JOIN `{$prefix}barbershops` b ON b.id = s.barbershop_id
        LEFT JOIN `{$prefix}plans` p ON p.id = s.plan_id
        WHERE s.status IN ('trialing','past_due')
        ORDER BY COALESCE(s.trial_ends_at, s.current_period_end) ASC, s.id ASC LIMIT 25");
    $upcoming = [];
    foreach ($trialStmt->fetchAll() as $row) {
        $upcoming[] = [
            'id' => (int)$row['id'],
            'barbershop_id' => (int)$row['barbershop_id'],
            'barbershop_name' => (string)($row['barbershop_name'] ?? 'Barbearia sem nome'),
            'status' => (string)$row['status'],
            'trial_started_at' => $row['trial_started_at'],
            'trial_ends_at' => $row['trial_ends_at'],
            'current_period_end' => $row['current_period_end'],
            'plan_code' => $row['plan_code'],
            'plan_name' => $row['plan_name'],
        ];
    }
    $recentStmt = $pdo->query("SELECT b.id, b.name, b.created_at, s.status AS subscription_status
        FROM `{$prefix}barbershops` b
        LEFT JOIN `{$table}` s ON s.id = (
            SELECT s2.id FROM `{$table}` s2 WHERE s2.barbershop_id = b.id ORDER BY s2.id DESC LIMIT 1
        )
        ORDER BY b.created_at DESC, b.id DESC LIMIT 5");
    $recentSignups = [];
    foreach ($recentStmt->fetchAll() as $row) {
        $recentSignups[] = [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'created_at' => $row['created_at'],
            'subscription_status' => $row['subscription_status'] === null ? 'without_subscription' : (string)$row['subscription_status'],
        ];
    }
    webJsonResponse(['ok' => true, 'metrics' => $metrics, 'status_counts' => $statusCounts, 'upcoming' => $upcoming, 'recent_signups' => $recentSignups]);
}

function webHandlePlatformPlans(): never
{
    webRequireMethod('GET');
    $context = webAuthenticatedContext();
    if (!(bool)($context['user']['platform_admin'] ?? false)) {
        webError('forbidden', 403);
    }
    $pdo = $context['pdo'];
    $prefix = $context['prefix'];
    $table = $prefix . 'plans';
    $exists = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $exists->execute([$table]);
    if ((int)$exists->fetchColumn() !== 1) {
        webError('billing_not_ready', 503);
    }
    $plans = [];
    foreach ($pdo->query("SELECT id, code, name, description, price_cents, billing_interval, trial_days
        FROM `{$table}` WHERE active = 1 ORDER BY price_cents IS NULL, price_cents, id") as $row) {
        $plans[] = [
            'id' => (int)$row['id'],
            'code' => (string)$row['code'],
            'name' => (string)$row['name'],
            'description' => $row['description'],
            'price_cents' => $row['price_cents'] === null ? null : (int)$row['price_cents'],
            'billing_interval' => (string)$row['billing_interval'],
            'trial_days' => (int)$row['trial_days'],
        ];
    }
    $barbershops = [];
    foreach ($pdo->query("SELECT id, name FROM `{$prefix}barbershops` ORDER BY name, id") as $row) {
        $barbershops[] = ['id' => (int)$row['id'], 'name' => (string)$row['name']];
    }
    $payment = webConfig()['payment'] ?? [];
    $apiKey = trim((string)($payment['api_key'] ?? ''));
    $webhookToken = trim((string)($payment['webhook_token'] ?? ''));
    $configured = $apiKey !== '' && !str_contains($apiKey, 'PREENCHA_')
        && $webhookToken !== '' && !str_contains($webhookToken, 'GERE_');
    webJsonResponse([
        'ok' => true,
        'provider' => (string)($payment['provider'] ?? 'asaas'),
        'environment' => (string)($payment['environment'] ?? 'sandbox'),
        'payment_configured' => $configured,
        'plans' => $plans,
        'barbershops' => $barbershops,
    ]);
}

function webHandlePlatformCustomers(): never
{
    webRequireMethod('GET');
    $context = webAuthenticatedContext();
    if (!(bool)($context['user']['platform_admin'] ?? false)) {
        webError('forbidden', 403);
    }
    $pdo = $context['pdo'];
    $prefix = $context['prefix'];
    $sql = "SELECT b.id, b.name, b.phone, b.address, b.created_at,
            (SELECT u.name FROM `{$prefix}users` u WHERE u.barbershop_id = b.id AND u.role = 'admin' AND u.platform_admin = 0 ORDER BY u.id LIMIT 1) AS owner_name,
            (SELECT u.email FROM `{$prefix}users` u WHERE u.barbershop_id = b.id AND u.role = 'admin' AND u.platform_admin = 0 ORDER BY u.id LIMIT 1) AS owner_email,
            s.status AS subscription_status, s.trial_ends_at, s.current_period_end,
            p.name AS plan_name, p.price_cents,
            (SELECT COUNT(*) FROM `{$prefix}users` WHERE barbershop_id = b.id AND role = 'barber' AND status = 'active') AS active_barbers,
            (SELECT COUNT(*) FROM `{$prefix}users` WHERE barbershop_id = b.id AND role = 'client') AS total_clients,
            (SELECT COUNT(*) FROM `{$prefix}users` WHERE barbershop_id = b.id AND role = 'client' AND status = 'active') AS active_clients,
            (SELECT COUNT(*) FROM `{$prefix}users` WHERE barbershop_id = b.id AND role = 'client' AND status = 'inactive') AS inactive_clients
        FROM `{$prefix}barbershops` b
        LEFT JOIN `{$prefix}subscriptions` s ON s.id = (
            SELECT s2.id FROM `{$prefix}subscriptions` s2 WHERE s2.barbershop_id = b.id ORDER BY s2.id DESC LIMIT 1
        )
        LEFT JOIN `{$prefix}plans` p ON p.id = s.plan_id
        ORDER BY b.created_at DESC, b.id DESC";
    $customers = [];
    foreach ($pdo->query($sql) as $row) {
        $customers[] = [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'phone' => $row['phone'] === null ? null : (string)$row['phone'],
            'address' => $row['address'] === null ? null : (string)$row['address'],
            'created_at' => $row['created_at'],
            'owner_name' => $row['owner_name'] === null ? null : (string)$row['owner_name'],
            'owner_email' => $row['owner_email'] === null ? null : (string)$row['owner_email'],
            'subscription_status' => $row['subscription_status'] === null ? 'without_subscription' : (string)$row['subscription_status'],
            'trial_ends_at' => $row['trial_ends_at'],
            'current_period_end' => $row['current_period_end'],
            'plan_name' => $row['plan_name'],
            'price_cents' => $row['price_cents'] === null ? null : (int)$row['price_cents'],
            'active_barbers' => (int)$row['active_barbers'],
            'total_clients' => (int)$row['total_clients'],
            'active_clients' => (int)$row['active_clients'],
            'inactive_clients' => (int)$row['inactive_clients'],
            'counts_scope' => 'barbershop',
        ];
    }
    webJsonResponse(['ok' => true, 'customers' => $customers]);
}

function webHandlePlatformCustomerDetails(): never
{
    webRequireMethod('GET');
    $context = webAuthenticatedContext();
    if (!(bool)($context['user']['platform_admin'] ?? false)) {
        webError('forbidden', 403);
    }
    $shopId = filter_var($_GET['barbershop_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($shopId === false) {
        webError('invalid_barbershop', 422);
    }
    $pdo = $context['pdo'];
    $prefix = $context['prefix'];
    $shopStmt = $pdo->prepare("SELECT b.id, b.name, b.phone, b.address, b.created_at,
            (SELECT u.name FROM `{$prefix}users` u WHERE u.barbershop_id = b.id AND u.role = 'admin' AND u.platform_admin = 0 ORDER BY u.id LIMIT 1) AS owner_name,
            (SELECT u.email FROM `{$prefix}users` u WHERE u.barbershop_id = b.id AND u.role = 'admin' AND u.platform_admin = 0 ORDER BY u.id LIMIT 1) AS owner_email,
            s.status AS subscription_status, s.trial_started_at, s.trial_ends_at, s.current_period_start, s.current_period_end, s.grace_period_ends_at,
            p.name AS plan_name, p.price_cents, p.billing_interval
        FROM `{$prefix}barbershops` b
        LEFT JOIN `{$prefix}subscriptions` s ON s.id = (SELECT s2.id FROM `{$prefix}subscriptions` s2 WHERE s2.barbershop_id = b.id ORDER BY s2.id DESC LIMIT 1)
        LEFT JOIN `{$prefix}plans` p ON p.id = s.plan_id
        WHERE b.id = ? LIMIT 1");
    $shopStmt->execute([$shopId]);
    $shop = $shopStmt->fetch();
    if (!is_array($shop)) {
        webError('barbershop_not_found', 404);
    }
    $userStmt = $pdo->prepare("SELECT id, name, email, role, status, created_at FROM `{$prefix}users`
        WHERE barbershop_id = ? AND role IN ('admin','barber','client') ORDER BY FIELD(role,'admin','barber','client'), name, id");
    $userStmt->execute([$shopId]);
    $users = [];
    foreach ($userStmt->fetchAll() as $user) {
        $users[] = [
            'id' => (int)$user['id'], 'name' => (string)$user['name'], 'email' => (string)$user['email'],
            'role' => (string)$user['role'], 'status' => (string)$user['status'], 'created_at' => $user['created_at'],
        ];
    }
    webJsonResponse(['ok' => true, 'barbershop' => [
        'id' => (int)$shop['id'], 'name' => (string)$shop['name'],
        'phone' => $shop['phone'] === null ? null : (string)$shop['phone'],
        'address' => $shop['address'] === null ? null : (string)$shop['address'],
        'created_at' => $shop['created_at'], 'owner_name' => $shop['owner_name'], 'owner_email' => $shop['owner_email'],
        'subscription_status' => $shop['subscription_status'] === null ? 'without_subscription' : (string)$shop['subscription_status'],
        'trial_started_at' => $shop['trial_started_at'], 'trial_ends_at' => $shop['trial_ends_at'],
        'current_period_start' => $shop['current_period_start'], 'current_period_end' => $shop['current_period_end'],
        'grace_period_ends_at' => $shop['grace_period_ends_at'], 'plan_name' => $shop['plan_name'],
        'price_cents' => $shop['price_cents'] === null ? null : (int)$shop['price_cents'],
        'billing_interval' => $shop['billing_interval'],
    ], 'users' => $users]);
}

function webHandlePlatformCustomerUpdate(): never
{
    webRequireMethod('POST');
    $context = webAuthenticatedContext(true);
    if (!(bool)($context['user']['platform_admin'] ?? false)) {
        webError('forbidden', 403);
    }
    $data = webReadJsonBody();
    $shopId = filter_var($data['barbershop_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
    $phone = is_string($data['phone'] ?? null) ? trim($data['phone']) : '';
    $address = is_string($data['address'] ?? null) ? trim($data['address']) : '';
    $ownerName = is_string($data['owner_name'] ?? null) ? trim($data['owner_name']) : '';
    $ownerEmail = is_string($data['owner_email'] ?? null) ? strtolower(trim($data['owner_email'])) : '';
    if ($shopId === false || $name === '' || strlen($name) > 180 || strlen($phone) > 40 || strlen($address) > 255
        || $ownerName === '' || strlen($ownerName) > 160 || strlen($ownerEmail) > 190
        || filter_var($ownerEmail, FILTER_VALIDATE_EMAIL) === false) {
        webError('invalid_platform_customer_update', 422);
    }
    $pdo = $context['pdo'];
    $prefix = $context['prefix'];
    try {
        $pdo->beginTransaction();
        $shopStmt = $pdo->prepare("SELECT id FROM `{$prefix}barbershops` WHERE id = ? LIMIT 1 FOR UPDATE");
        $shopStmt->execute([$shopId]);
        if (!$shopStmt->fetch()) {
            $pdo->rollBack();
            webError('barbershop_not_found', 404);
        }
        $ownerStmt = $pdo->prepare("SELECT id, email FROM `{$prefix}users`
            WHERE barbershop_id = ? AND role = 'admin' AND platform_admin = 0 ORDER BY id LIMIT 1 FOR UPDATE");
        $ownerStmt->execute([$shopId]);
        $owner = $ownerStmt->fetch();
        if (!is_array($owner)) {
            $pdo->rollBack();
            webError('platform_owner_not_found', 409);
        }
        $ownerId = (int)$owner['id'];
        $emailStmt = $pdo->prepare("SELECT id FROM `{$prefix}users` WHERE email = ? AND id <> ? LIMIT 1");
        $emailStmt->execute([$ownerEmail, $ownerId]);
        if ($emailStmt->fetch()) {
            $pdo->rollBack();
            webError('email_already_exists', 409);
        }
        $shopUpdate = $pdo->prepare("UPDATE `{$prefix}barbershops` SET name = ?, phone = ?, address = ? WHERE id = ?");
        $shopUpdate->execute([$name, $phone !== '' ? $phone : null, $address !== '' ? $address : null, $shopId]);
        $ownerUpdate = $pdo->prepare("UPDATE `{$prefix}users` SET name = ?, email = ? WHERE id = ? AND barbershop_id = ? AND role = 'admin' AND platform_admin = 0");
        $ownerUpdate->execute([$ownerName, $ownerEmail, $ownerId, $shopId]);
        if (strcasecmp((string)$owner['email'], $ownerEmail) !== 0) {
            $revoke = $pdo->prepare("DELETE FROM `{$prefix}sessions` WHERE user_id = ?");
            $revoke->execute([$ownerId]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
    webJsonResponse(['ok' => true, 'barbershop_id' => (int)$shopId]);
}

function webHandlePlatformCustomerSave(): never
{
    webRequireMethod('POST');
    $context = webAuthenticatedContext(true);
    if (!(bool)($context['user']['platform_admin'] ?? false)) {
        webError('forbidden', 403);
    }
    $data = webReadJsonBody();
    $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
    $phone = is_string($data['phone'] ?? null) ? trim($data['phone']) : '';
    $address = is_string($data['address'] ?? null) ? trim($data['address']) : '';
    $ownerName = is_string($data['owner_name'] ?? null) ? trim($data['owner_name']) : '';
    $ownerEmail = is_string($data['owner_email'] ?? null) ? strtolower(trim($data['owner_email'])) : '';
    $ownerPassword = is_string($data['owner_password'] ?? null) ? $data['owner_password'] : '';
    if ($name === '' || strlen($name) > 180 || strlen($phone) > 40 || strlen($address) > 255
        || $ownerName === '' || strlen($ownerName) > 160 || filter_var($ownerEmail, FILTER_VALIDATE_EMAIL) === false
        || strlen($ownerEmail) > 190 || strlen($ownerPassword) < 8 || strlen($ownerPassword) > 4096) {
        webError('invalid_platform_customer', 422);
    }
    $pdo = $context['pdo'];
    $prefix = $context['prefix'];
    try {
        $pdo->beginTransaction();
        $check = $pdo->prepare("SELECT id FROM `{$prefix}users` WHERE email = ? LIMIT 1");
        $check->execute([$ownerEmail]);
        if ($check->fetch()) {
            $pdo->rollBack();
            webError('email_already_exists', 409);
        }
        $shop = $pdo->prepare("INSERT INTO `{$prefix}barbershops` (name, phone, address) VALUES (?, ?, ?)");
        $shop->execute([$name, $phone !== '' ? $phone : null, $address !== '' ? $address : null]);
        $barbershopId = (int)$pdo->lastInsertId();
        $owner = $pdo->prepare("INSERT INTO `{$prefix}users` (barbershop_id, name, email, password_hash, role, status, platform_admin) VALUES (?, ?, ?, ?, 'admin', 'active', 0)");
        $owner->execute([$barbershopId, $ownerName, $ownerEmail, password_hash($ownerPassword, PASSWORD_DEFAULT)]);
        $trial = $pdo->prepare("INSERT INTO `{$prefix}subscriptions` (barbershop_id, status, trial_started_at, trial_ends_at) VALUES (?, 'trialing', UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY))");
        $trial->execute([$barbershopId]);
        $pdo->commit();
        webJsonResponse(['ok' => true, 'barbershop_id' => $barbershopId], 201);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function webHandlePlatformPlanSave(): never
{
    webRequireMethod('POST');
    $context = webAuthenticatedContext(true);
    if (!(bool)($context['user']['platform_admin'] ?? false)) {
        webError('forbidden', 403);
    }
    $data = webReadJsonBody();
    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $code = is_string($data['code'] ?? null) ? strtolower(trim($data['code'])) : '';
    $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
    $description = is_string($data['description'] ?? null) ? trim($data['description']) : '';
    $interval = is_string($data['billing_interval'] ?? null) ? $data['billing_interval'] : 'month';
    $price = filter_var($data['price_cents'] ?? null, FILTER_VALIDATE_INT);
    $trialDays = filter_var($data['trial_days'] ?? 0, FILTER_VALIDATE_INT);
    $active = !empty($data['active']) ? 1 : 0;
    if (preg_match('/^[a-z0-9][a-z0-9_-]{1,63}$/', $code) !== 1 || $name === '' || strlen($name) > 120
        || strlen($description) > 500 || !in_array($interval, ['month', 'year'], true)
        || $price === false || $price < 1 || $price > 2147483647 || $trialDays === false || $trialDays < 0 || $trialDays > 30) {
        webError('invalid_plan', 422);
    }
    $pdo = $context['pdo'];
    $prefix = $context['prefix'];
    try {
        if ($id !== null) {
            $stmt = $pdo->prepare("UPDATE `{$prefix}plans`
                SET code = ?, name = ?, description = ?, price_cents = ?, billing_interval = ?, trial_days = ?, active = ?
                WHERE id = ?");
            $stmt->execute([$code, $name, $description !== '' ? $description : null, $price, $interval, $trialDays, $active, $id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO `{$prefix}plans`
                (code, name, description, price_cents, billing_interval, trial_days, active)
                VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$code, $name, $description !== '' ? $description : null, $price, $interval, $trialDays, $active]);
            $id = (int)$pdo->lastInsertId();
        }
    } catch (PDOException $exception) {
        if ((string)($exception->errorInfo[0] ?? '') === '23000') {
            webError('plan_code_exists', 409);
        }
        throw $exception;
    }
    webJsonResponse(['ok' => true, 'id' => $id]);
}

function webHandlePlatformCheckout(): never
{
    webRequireMethod('POST');
    $context = webAuthenticatedContext(true);
    if (!(bool)($context['user']['platform_admin'] ?? false)) {
        webError('forbidden', 403);
    }
    $data = webReadJsonBody();
    $barbershopId = filter_var($data['barbershop_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $planId = filter_var($data['plan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $customerName = is_string($data['customer_name'] ?? null) ? trim($data['customer_name']) : '';
    $customerEmail = is_string($data['customer_email'] ?? null) ? strtolower(trim($data['customer_email'])) : '';
    if ($barbershopId === false || $planId === false || $customerName === '' || strlen($customerName) > 160
        || strlen($customerEmail) > 190 || filter_var($customerEmail, FILTER_VALIDATE_EMAIL) === false) {
        webError('invalid_checkout_request', 422);
    }
    $config = webConfig();
    $payment = $config['payment'] ?? [];
    $apiKey = trim((string)($payment['api_key'] ?? ''));
    if ($apiKey === '' || str_contains($apiKey, 'PREENCHA_')) {
        webError('payment_not_configured', 503);
    }
    $baseUrl = webTrustedBaseUrl();
    if ($baseUrl === null) {
        webError('payment_not_configured', 503);
    }
    $pdo = $context['pdo'];
    $prefix = $context['prefix'];
    $planStmt = $pdo->prepare("SELECT id, name, description, price_cents, billing_interval, trial_days
        FROM `{$prefix}plans` WHERE id = ? AND active = 1 LIMIT 1");
    $planStmt->execute([$planId]);
    $plan = $planStmt->fetch();
    if (!is_array($plan) || (int)$plan['price_cents'] < 1) {
        webError('invalid_plan', 422);
    }
    $shopStmt = $pdo->prepare("SELECT id FROM `{$prefix}barbershops` WHERE id = ? LIMIT 1");
    $shopStmt->execute([$barbershopId]);
    if (!is_array($shopStmt->fetch())) {
        webError('barbershop_not_found', 404);
    }
    $cycle = (string)$plan['billing_interval'] === 'year' ? 'YEARLY' : 'MONTHLY';
    $due = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
    $trialDays = max(0, (int)$plan['trial_days']);
    if ($trialDays > 0) {
        $due = $due->modify('+' . $trialDays . ' days');
    }
    $payload = [
        'billingTypes' => ['CREDIT_CARD'],
        'chargeTypes' => ['RECURRENT'],
        'minutesToExpire' => 1440,
        'callback' => [
            'successUrl' => $baseUrl . '/?view=account&payment=success',
            'cancelUrl' => $baseUrl . '/?view=account&payment=cancelled',
            'expiredUrl' => $baseUrl . '/?view=account&payment=expired',
        ],
        'items' => [[
            'name' => (string)$plan['name'],
            'description' => (string)($plan['description'] ?: 'Assinatura Barber Shop'),
            'quantity' => 1,
            'value' => ((int)$plan['price_cents']) / 100,
        ]],
        'subscription' => [
            'cycle' => $cycle,
            'nextDueDate' => $due->format('Y-m-d H:i:s'),
        ],
        'customerData' => [
            'name' => $customerName,
            'email' => $customerEmail,
        ],
    ];
    $ch = curl_init(rtrim((string)($payment['base_url'] ?? 'https://api-sandbox.asaas.com'), '/') . '/v3/checkouts');
    if ($ch === false) {
        webError('payment_provider_error', 502);
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'access_token: ' . $apiKey],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $responseData = is_string($response) ? json_decode($response, true) : null;
    $checkoutId = is_array($responseData) && is_string($responseData['id'] ?? null) ? trim($responseData['id']) : '';
    if ($httpCode < 200 || $httpCode >= 300 || $checkoutId === '') {
        webError('payment_provider_error', 502);
    }
    $checkoutBase = rtrim((string)($payment['checkout_base_url'] ?? 'https://asaas.com'), '/');
    $checkoutUrl = $checkoutBase . '/checkoutSession/show?id=' . rawurlencode($checkoutId);
    $update = $pdo->prepare("UPDATE `{$prefix}subscriptions`
        SET plan_id = ?, provider = 'asaas', provider_checkout_id = ?, provider_checkout_url = ?
        WHERE barbershop_id = ? AND status IN ('trialing','active','past_due')");
    $update->execute([$planId, $checkoutId, $checkoutUrl, $barbershopId]);
    webJsonResponse(['ok' => true, 'checkout_url' => $checkoutUrl]);
}

function webHandleLogout(): never
{
    webRequireMethod('POST');
    webSessionStart();
    if (!webCsrfIsValid()) {
        webSessionClose();
        webError('csrf_invalid', 403);
    }
    $token = webSessionToken();
    webSessionClose();

    if ($token !== null) {
        [$pdo, $prefix] = webOpenDatabase();
        ensureSessions($pdo, $prefix);
        $stmt = $pdo->prepare("DELETE FROM `{$prefix}sessions` WHERE token_hash = ?");
        $stmt->execute([hash('sha256', $token)]);
    }
    $csrf = webClearAuthentication();
    webSessionClose();
    webJsonResponse(['ok' => true, 'user' => null, 'csrf' => $csrf]);
}

function webHandlePasswordChange(): never
{
    webRequireMethod('POST');
    $context = webAuthenticatedContext(true);
    $data = webReadJsonBody();
    $currentPassword = $data['current_password'] ?? null;
    if (!is_string($currentPassword) || $currentPassword === '' || strlen($currentPassword) > 4096) {
        webError('invalid_current_password', 422);
    }
    $newPassword = webValidateNewPassword(
        $data['new_password'] ?? null,
        $data['new_password_confirm'] ?? null
    );

    $pdo = $context['pdo'];
    $prefix = $context['prefix'];
    $userId = (int)$context['user']['id'];
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT id, password_hash, role, email, status
            FROM `{$prefix}users` WHERE id = ? LIMIT 1 FOR UPDATE");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!is_array($user) || (string)$user['status'] !== 'active'
            || !password_verify($currentPassword, (string)$user['password_hash'])) {
            webRollbackError($pdo, 'current_password_invalid', 403);
        }
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        if (!is_string($newHash) || $newHash === '') {
            webRollbackError($pdo, 'internal_error', 500);
        }
        $update = $pdo->prepare("UPDATE `{$prefix}users` SET password_hash = ? WHERE id = ?");
        $update->execute([$newHash, $userId]);
        // Password changes revoke every API bearer for the account, including
        // the bearer held by this web session.
        $revoke = $pdo->prepare("DELETE FROM `{$prefix}sessions` WHERE user_id = ?");
        $revoke->execute([$userId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $csrf = webClearAuthentication();
    webSessionClose();
    webJsonResponse(['ok' => true, 'require_login' => true, 'csrf' => $csrf]);
}

function webHandleForgotPassword(): never
{
    webRequireMethod('POST');
    webSessionStart();
    if (!webCsrfIsValid()) {
        webSessionClose();
        webError('csrf_invalid', 403);
    }
    webSessionClose();

    $emailEnabled = webMailEnabled();
    $data = webReadJsonBody();
    $email = is_string($data['email'] ?? null) ? strtolower(trim((string)$data['email'])) : '';
    if (!webRateLimitAllowed('forgot', [$email, webClientIdentifier()], 5, 900)) {
        webError('rate_limited', 429);
    }
    if ($email === '' || strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        webGenericForgotResponse($emailEnabled);
    }

    [$pdo, $prefix] = webOpenDatabase();
    webEnsurePasswordResets($pdo, $prefix);
    $token = null;
    $tokenHash = null;
    $recipient = null;
    $name = '';
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT id, name, email FROM `{$prefix}users`
            WHERE email = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (is_array($user) && $emailEnabled) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $invalidate = $pdo->prepare("UPDATE `{$prefix}password_resets`
                SET used_at = UTC_TIMESTAMP()
                WHERE user_id = ? AND used_at IS NULL");
            $invalidate->execute([(int)$user['id']]);
            $insert = $pdo->prepare("INSERT INTO `{$prefix}password_resets`
                (user_id, token_hash, expires_at)
                VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL " . BARBERSHOP_WEB_RESET_MINUTES . " MINUTE))");
            $insert->execute([(int)$user['id'], $tokenHash]);
            $recipient = (string)$user['email'];
            $name = (string)$user['name'];
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $deliveryFailed = false;
    if ($token !== null && $tokenHash !== null && $recipient !== null) {
        $sent = webSendResetMail($recipient, $token, $name);
        if (!$sent) {
            $deliveryFailed = true;
            // Do not leave a usable token when the configured transport failed.
            $delete = $pdo->prepare("DELETE FROM `{$prefix}password_resets`
                WHERE token_hash = ? AND used_at IS NULL");
            $delete->execute([$tokenHash]);
        }
    }
    // The opaque token is never included in the JSON response or application log.
    unset($token, $tokenHash, $recipient, $name);
    if ($deliveryFailed) webJsonResponse(['ok' => true, 'email_enabled' => false, 'message' => 'Não foi possível enviar o e-mail agora. Tente novamente mais tarde.']);
    webGenericForgotResponse($emailEnabled);
}

function webHandleResetPassword(): never
{
    webRequireMethod('POST');
    webSessionStart();
    if (!webCsrfIsValid()) {
        webSessionClose();
        webError('csrf_invalid', 403);
    }
    webSessionClose();

    $data = webReadJsonBody();
    $token = is_string($data['token'] ?? null) ? trim((string)$data['token']) : '';
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        webError('invalid_reset_token', 422);
    }
    $newPassword = webValidateNewPassword(
        $data['new_password'] ?? null,
        $data['new_password_confirm'] ?? null
    );
    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    if (!is_string($newHash) || $newHash === '') {
        webError('internal_error', 500);
    }

    [$pdo, $prefix] = webOpenDatabase();
    webEnsurePasswordResets($pdo, $prefix);
    $tokenHash = hash('sha256', $token);
    try {
        $pdo->beginTransaction();
        $resetStmt = $pdo->prepare("SELECT id, user_id, expires_at, used_at
            FROM `{$prefix}password_resets`
            WHERE token_hash = ? LIMIT 1 FOR UPDATE");
        $resetStmt->execute([$tokenHash]);
        $reset = $resetStmt->fetch();
        if (!is_array($reset) || $reset['used_at'] !== null
            || strtotime((string)$reset['expires_at'] . ' UTC') <= time()) {
            webRollbackError($pdo, 'invalid_reset_token', 422);
        }

        $userStmt = $pdo->prepare("SELECT id, status FROM `{$prefix}users`
            WHERE id = ? LIMIT 1 FOR UPDATE");
        $userStmt->execute([(int)$reset['user_id']]);
        $user = $userStmt->fetch();
        if (!is_array($user) || (string)$user['status'] !== 'active') {
            webRollbackError($pdo, 'invalid_reset_token', 422);
        }
        $update = $pdo->prepare("UPDATE `{$prefix}users` SET password_hash = ? WHERE id = ?");
        $update->execute([$newHash, (int)$reset['user_id']]);
        $used = $pdo->prepare("UPDATE `{$prefix}password_resets`
            SET used_at = UTC_TIMESTAMP() WHERE id = ? AND used_at IS NULL");
        $used->execute([(int)$reset['id']]);
        if ($used->rowCount() !== 1) {
            webRollbackError($pdo, 'invalid_reset_token', 422);
        }
        $revoke = $pdo->prepare("DELETE FROM `{$prefix}sessions` WHERE user_id = ?");
        $revoke->execute([(int)$reset['user_id']]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    unset($token, $tokenHash, $newHash);
    $csrf = webClearAuthentication();
    webSessionClose();
    webJsonResponse(['ok' => true, 'require_login' => true, 'csrf' => $csrf]);
}

/**
 * All non-account actions go through the original API handlers. The bearer is
 * injected only server-side, and the PHP session is already closed.
 */
function webHandleMailTest(): never
{
    webRequireMethod('POST');
    $context = webAuthenticatedContext(true);
    if (!(bool)($context['user']['platform_admin'] ?? false)) webError('forbidden', 403);
    $data = webReadJsonBody();
    $recipient = is_string($data['recipient'] ?? null) ? strtolower(trim($data['recipient'])) : '';
    $result = webSmtpTest($recipient, true);
    webJsonResponse(['ok' => (bool)$result['ok'], 'result' => $result]);
}

/** @return array{http_code:int, generated:string, curl_error:string, provider_error:string} */
function webVisagismoOpenAiEdit(string $apiKey, string $model, string $temporaryPath, string $prompt, ?string $referencePath = null): array
{
    $imageFile = new CURLFile($temporaryPath, 'image/jpeg', 'client-photo.jpg');
    $postFields = [
        'model' => $model,
        'prompt' => $prompt,
        'image[0]' => $imageFile,
        'size' => '1024x1024',
        'quality' => 'medium',
        'output_format' => 'jpeg',
    ];
    if ($referencePath !== null && is_file($referencePath)) {
        $postFields['image[1]'] = new CURLFile($referencePath, 'image/jpeg', 'haircut-reference.jpg');
    }
    $ch = curl_init('https://api.openai.com/v1/images/edits');
    if ($ch === false) {
        return ['http_code' => 0, 'generated' => '', 'curl_error' => 'curl_init'];
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 65000, CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 45, CURLOPT_NOSIGNAL => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $apiKey],
        CURLOPT_POSTFIELDS => $postFields,
    ]);
    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $responseData = is_string($response) ? json_decode($response, true) : null;
    $generated = is_array($responseData) ? (string)($responseData['data'][0]['b64_json'] ?? '') : '';
    if ($generated === '' && is_array($responseData) && is_string($responseData['data'][0]['url'] ?? null)) {
        $imageCh = curl_init($responseData['data'][0]['url']);
        if ($imageCh !== false) {
            curl_setopt_array($imageCh, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 30000, CURLOPT_FOLLOWLOCATION => true]);
            $imageBinary = curl_exec($imageCh);
            curl_close($imageCh);
            if (is_string($imageBinary) && $imageBinary !== '') $generated = base64_encode($imageBinary);
        }
    }
    $providerError = is_array($responseData) && is_array($responseData['error'] ?? null)
        ? trim((string)($responseData['error']['message'] ?? $responseData['error']['code'] ?? ''))
        : '';
    $providerError = substr(str_replace(["\r", "\n"], ' ', $providerError), 0, 300);
    return ['http_code' => $httpCode, 'generated' => $generated, 'curl_error' => $curlError, 'provider_error' => $providerError];
}

function webVisagismoBriaMask(int $width, int $height, string $style): string
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
        throw new RuntimeException('gd_unavailable');
    }
    $mask = imagecreatetruecolor($width, $height);
    $black = imagecolorallocate($mask, 0, 0, 0);
    $white = imagecolorallocate($mask, 255, 255, 255);
    imagefill($mask, 0, 0, $black);
    $value = function_exists('mb_strtolower') ? mb_strtolower($style, 'UTF-8') : strtolower($style);
    $isBeard = preg_match('/barba|bigode|cavanhaque|por fazer|stubble|pigmentação/i', $value) === 1;
    $isBrow = str_contains($value, 'sobrancelha');
    $hasHair = preg_match('/corte|clássico|discreto|moderno|degradê|máquina|crew|crop|pompadour|slick|risca|quiff|franja|undercut|topo|camadas|moicano|burst|fácil de manter/i', $value) === 1;
    if ($isBrow) {
        imagefilledpolygon($mask, [
            (int)($width * .12), (int)($height * .30), (int)($width * .48), (int)($height * .29),
            (int)($width * .49), (int)($height * .48), (int)($width * .13), (int)($height * .49)
        ], 4, $white);
        imagefilledpolygon($mask, [
            (int)($width * .51), (int)($height * .29), (int)($width * .88), (int)($height * .30),
            (int)($width * .87), (int)($height * .49), (int)($width * .50), (int)($height * .48)
        ], 4, $white);
    }
    if ($isBeard) {
        imagefilledpolygon($mask, [
            (int)($width * .24), (int)($height * .54), (int)($width * .76), (int)($height * .54),
            (int)($width * .80), (int)($height * .72), (int)($width * .73), (int)($height * .86),
            (int)($width * .27), (int)($height * .86), (int)($width * .20), (int)($height * .72)
        ], 6, $white);
        imagefilledpolygon($mask, [
            (int)($width * .31), (int)($height * .50), (int)($width * .69), (int)($height * .50),
            (int)($width * .70), (int)($height * .66), (int)($width * .30), (int)($height * .66)
        ], 4, $white);
    }
    if ($hasHair || (!$isBeard && !$isBrow)) {
        imagefilledpolygon($mask, [
            (int)($width * .08), (int)($height * .06), (int)($width * .92), (int)($height * .06),
            (int)($width * .88), (int)($height * .27), (int)($width * .79), (int)($height * .33),
            (int)($width * .21), (int)($height * .33), (int)($width * .12), (int)($height * .27)
        ], 6, $white);
    }
    ob_start();
    imagepng($mask);
    $result = ob_get_clean();
    imagedestroy($mask);
    if (!is_string($result) || $result === '') throw new RuntimeException('mask_failed');
    return $result;
}

function webVisagismoBriaComposite(string $originalBinary, string $generatedBinary, string $maskBinary): string
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) return $generatedBinary;
    $original = @imagecreatefromstring($originalBinary);
    $generated = @imagecreatefromstring($generatedBinary);
    $mask = @imagecreatefromstring($maskBinary);
    if ($original === false || $generated === false || $mask === false) return $generatedBinary;
    $width = imagesx($original);
    $height = imagesy($original);
    $composite = imagecreatetruecolor($width, $height);
    imagecopyresampled($composite, $original, 0, 0, 0, 0, $width, $height, imagesx($original), imagesy($original));
    $aligned = imagecreatetruecolor($width, $height);
    $targetRatio = $width / max(1, $height);
    $generatedRatio = imagesx($generated) / max(1, imagesy($generated));
    if ($generatedRatio > $targetRatio) {
        $cropWidth = max(1, (int)round(imagesy($generated) * $targetRatio));
        $cropHeight = imagesy($generated);
        $cropX = max(0, (int)floor((imagesx($generated) - $cropWidth) / 2));
        $cropY = 0;
    } else {
        $cropWidth = imagesx($generated);
        $cropHeight = max(1, (int)round(imagesx($generated) / $targetRatio));
        $cropX = 0;
        $cropY = max(0, (int)floor((imagesy($generated) - $cropHeight) / 2));
    }
    imagecopyresampled($aligned, $generated, 0, 0, $cropX, $cropY, $width, $height, $cropWidth, $cropHeight);
    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            $maskColor = imagecolorat($mask, min($x, imagesx($mask) - 1), min($y, imagesy($mask) - 1));
            if ((($maskColor >> 16) & 0xFF) >= 128) imagesetpixel($composite, $x, $y, imagecolorat($aligned, $x, $y));
        }
    }
    ob_start();
    imagejpeg($composite, null, 92);
    $result = ob_get_clean();
    foreach ([$original, $generated, $mask, $aligned, $composite] as $image) imagedestroy($image);
    return is_string($result) && $result !== '' ? $result : $generatedBinary;
}

function webVisagismoBriaDownload(string $url): string
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) return '';
    $ch = curl_init($url);
    if ($ch === false) return '';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 120000, CURLOPT_NOSIGNAL => true]);
    $data = curl_exec($ch);
    curl_close($ch);
    return is_string($data) ? $data : '';
}

/** @return array{http_code:int, generated:string, curl_error:string, provider_error:string} */
function webVisagismoBriaEdit(string $apiToken, string $endpoint, string $binary, string $style, string $face, string $texture, string $length, ?string $referenceBinary = null): array
{
    try {
        $source = @imagecreatefromstring($binary);
        if ($source === false) throw new RuntimeException('invalid_image');
        $maskBinary = webVisagismoBriaMask(imagesx($source), imagesy($source), $style);
        imagedestroy($source);
        $prompt = 'Edit this exact reference photo of a real adult client. Preserve identity, facial features, skin tone, face shape, pose, camera angle, lighting, clothing, background, original framing and aspect ratio exactly. Change only the requested barbershop feature inside the white mask: ' . $style . '. Face shape: ' . $face . '. Hair texture: ' . $texture . '. Current length: ' . $length . '. Make a photorealistic, modest and believable edit. Never change black unmasked pixels, eyes, nose, mouth or facial structure.';
        if ($referenceBinary !== null) $prompt .= ' A second image was provided as a haircut reference. Use it only to understand the requested hairstyle, length, texture and finishing; do not copy its person, face, skin, pose, clothing or background.';
        if (str_contains(strtolower($style), 'sobrancelha')) $prompt .= ' The eyebrow change must be clearly visible: apply the requested shape, definition, arch or cleanup without leaving it identical to the input.';
        if (preg_match('/barba|bigode|cavanhaque|por fazer|stubble|pigmentação/i', $style)) $prompt .= ' The beard or moustache change must be clearly visible while preserving lips and facial structure.';
        $payload = [
            'images' => array_values(array_filter([
                'data:image/jpeg;base64,' . base64_encode($binary),
                $referenceBinary !== null ? 'data:image/jpeg;base64,' . base64_encode($referenceBinary) : null,
            ])),
            'mask' => 'data:image/png;base64,' . base64_encode($maskBinary),
            'instruction' => $prompt,
            'sync' => true,
            'output_type' => 'jpeg',
            'prompt_content_moderation' => true,
            'visual_input_content_moderation' => true,
            'visual_output_content_moderation' => true,
        ];
        $ch = curl_init($endpoint);
        if ($ch === false) throw new RuntimeException('curl_init');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 180000, CURLOPT_NOSIGNAL => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'api_token: ' . $apiToken], CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES)]);
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $decoded = is_string($response) ? json_decode($response, true) : null;
        $imageUrl = is_array($decoded) ? (string)($decoded['result']['image_url'] ?? '') : '';
        $generated = $imageUrl !== '' ? webVisagismoBriaDownload($imageUrl) : '';
        if ($generated !== '') $generated = webVisagismoBriaComposite($binary, $generated, $maskBinary);
        $providerError = is_array($decoded) && is_array($decoded['error'] ?? null)
            ? (string)($decoded['error']['message'] ?? $decoded['error']['details'] ?? $decoded['error']['code'] ?? '') : '';
        return ['http_code' => $httpCode, 'generated' => $generated, 'curl_error' => $curlError, 'provider_error' => substr(str_replace(["\r", "\n"], ' ', $providerError), 0, 300)];
    } catch (Throwable $error) {
        return ['http_code' => 0, 'generated' => '', 'curl_error' => $error->getMessage(), 'provider_error' => ''];
    }
}

function webHandleVisagismoGenerate(): never
{
    webRequireMethod('POST');
    $context = webAuthenticatedContext(true);
    $role = (string)($context['user']['role'] ?? '');
    if (!in_array($role, ['admin', 'barber'], true)) {
        webError('forbidden', 403);
    }
    $data = webReadJsonBody();
    if (($data['consent'] ?? false) !== true) {
        webError('visagismo_consent_required', 422);
    }
    $image = is_string($data['image'] ?? null) ? trim($data['image']) : '';
    if (preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $image, $matches) !== 1) {
        webError('visagismo_invalid_image', 422);
    }
    $binary = base64_decode($matches[1], true);
    if (!is_string($binary) || strlen($binary) < 1000 || strlen($binary) > 5242880 || substr($binary, 0, 3) !== "\xFF\xD8\xFF") {
        webError('visagismo_invalid_image', 422);
    }
    $referenceImage = is_string($data['reference_image'] ?? null) ? trim($data['reference_image']) : '';
    $referenceBinary = null;
    if ($referenceImage !== '') {
        if (preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $referenceImage, $referenceMatches) !== 1) {
            webError('visagismo_invalid_reference_image', 422);
        }
        $referenceBinary = base64_decode($referenceMatches[1], true);
        if (!is_string($referenceBinary) || strlen($referenceBinary) < 500 || strlen($referenceBinary) > 5242880 || substr($referenceBinary, 0, 3) !== "\xFF\xD8\xFF") {
            webError('visagismo_invalid_reference_image', 422);
        }
    }
    if (!webRateLimitAllowed('visagismo-v2', [(string)$context['user']['id'], webClientIdentifier()], 30, 600)) {
        webError('visagismo_rate_limited', 429);
    }
    $config = webConfig();
    $openai = is_array($config['openai'] ?? null) ? $config['openai'] : [];
    $bria = is_array($config['bria'] ?? null) ? $config['bria'] : [];
    $apiKey = trim((string)($openai['api_key'] ?? ''));
    if ($apiKey !== '' && str_contains($apiKey, 'PREENCHA_')) $apiKey = '';
    $briaToken = trim((string)($bria['api_token'] ?? ''));
    if ($briaToken !== '' && str_contains($briaToken, 'PREENCHA_')) $briaToken = '';
    $briaEndpoint = trim((string)($bria['endpoint'] ?? 'https://engine.prod.bria-api.com/v2/image/edit'));
    if ($apiKey === '' && $briaToken === '') webError('visagismo_providers_not_configured', 503);
    $styleMap = [
        'classic' => 'clássico e discreto', 'modern' => 'moderno e marcante',
        'low-maintenance' => 'fácil de manter', 'fade' => 'degradê',
        'buzz' => 'corte máquina bem curto', 'crew' => 'crew cut com topo curto',
        'crop' => 'texturizado crop francês', 'pompadour' => 'pompadour com volume',
        'slick-back' => 'slick back penteado para trás', 'side-part' => 'risca lateral clássica',
        'quiff' => 'quiff texturizado', 'fringe' => 'franja texturizada',
        'undercut' => 'undercut com contraste', 'curly-top' => 'topo cacheado com laterais definidas',
        'long-layers' => 'cabelo médio ou longo em camadas', 'mohawk' => 'moicano discreto',
        'burst-fade' => 'burst fade', 'beard' => 'valorizar a barba',
        'beard-short' => 'barba curta alinhada', 'beard-boxed' => 'barba boxed bem desenhada',
        'beard-full' => 'barba cheia natural', 'beard-stubble' => 'barba por fazer de três dias',
        'beard-goatee' => 'cavanhaque definido', 'beard-chin' => 'barba no queixo',
        'moustache' => 'bigode natural', 'moustache-handlebar' => 'bigode handlebar com pontas discretas',
        'beard-van-dyke' => 'barba Van Dyke', 'eyebrows-natural' => 'sobrancelha natural',
        'eyebrows-defined' => 'sobrancelha definida', 'eyebrows-soft-arch' => 'sobrancelha com arco suave'
    ];
    $styles = is_array($data['styles'] ?? null) ? array_values(array_filter(array_map('strval', $data['styles']))) : [];
    $styleLabels = array_values(array_filter(array_map(static fn(string $item): string => $styleMap[$item] ?? '', $styles)));
    if (!$styleLabels) {
        webError('visagismo_invalid_style', 422);
    }
    $face = is_string($data['face_shape'] ?? null) ? trim($data['face_shape']) : 'unknown';
    $texture = is_string($data['texture'] ?? null) ? trim($data['texture']) : 'unknown';
    $length = is_string($data['length'] ?? null) ? trim($data['length']) : 'unknown';
    $temporaryPath = tempnam(sys_get_temp_dir(), 'barbershop-visagismo-');
    if ($temporaryPath === false || file_put_contents($temporaryPath, $binary) !== strlen($binary)) {
        if (is_string($temporaryPath)) @unlink($temporaryPath);
        webError('visagismo_provider_error', 502);
    }
    $referencePath = null;
    if ($referenceBinary !== null) {
        $referencePath = tempnam(sys_get_temp_dir(), 'barbershop-visagismo-reference-');
        if ($referencePath === false || file_put_contents($referencePath, $referenceBinary) !== strlen($referenceBinary)) {
            if (is_string($referencePath)) @unlink($referencePath);
            @unlink($temporaryPath);
            webError('visagismo_invalid_reference_image', 422);
        }
    }
    register_shutdown_function(static function () use ($temporaryPath, $referencePath): void {
        @unlink($temporaryPath);
        if (is_string($referencePath)) @unlink($referencePath);
    });
    if (!function_exists('curl_init') || !class_exists('CURLFile')) {
        webError('visagismo_curl_unavailable', 503);
    }
    $model = (string)($openai['model'] ?? 'gpt-image-2.5-sunburst');
    $images = [];
    $openaiHttpCode = 0;
    $providerError = '';
    $providerCurlError = '';
    $providerFailures = [];
    $styleLabel = implode(' + ', $styleLabels);
    $prompt = 'Edit this exact reference photo of a real adult client. Preserve identity, facial features, skin tone, face shape, pose, camera angle, lighting, clothing and background exactly. Apply all requested changes together in ONE final image: ' . $styleLabel . '. Change only the hairstyle, beard or eyebrows requested. Do not beautify, age, gender-swap, reshape the face, add people, text, logos or accessories. Face shape context: ' . $face . '. Hair texture: ' . $texture . '. Current length: ' . $length . '. Make the result photorealistic and suitable for showing the client before a haircut.';
    if ($referenceBinary !== null) $prompt .= ' The second image is only a visual haircut reference. Use it to understand the requested hair shape, length, texture and finish. Do not copy its person, face, skin, pose, clothing or background; the first image remains the client identity and composition.';
    if ($apiKey !== '') {
        try {
            $edit = webVisagismoOpenAiEdit($apiKey, $model, $temporaryPath, $prompt, $referencePath);
        } catch (Throwable $error) {
            $edit = ['http_code' => 0, 'generated' => '', 'curl_error' => $error->getMessage(), 'provider_error' => ''];
        }
        $openaiHttpCode = (int)$edit['http_code'];
        $providerError = (string)($edit['provider_error'] ?? '');
        $providerCurlError = (string)($edit['curl_error'] ?? '');
        if ($openaiHttpCode >= 200 && $openaiHttpCode < 300 && $edit['generated'] !== '' && $edit['curl_error'] === '') {
            $images[] = ['style' => $styles, 'style_label' => $styleLabel, 'image_base64' => $edit['generated'], 'mime_type' => 'image/jpeg', 'provider' => 'openai'];
        } else {
            $providerFailures[] = 'OpenAI' . ($providerError !== '' ? ': ' . $providerError : ($providerCurlError !== '' ? ': ' . $providerCurlError : ''));
        }
    }
    if (!$images && $briaToken !== '') {
        $briaEdit = webVisagismoBriaEdit($briaToken, $briaEndpoint, $binary, $styleLabel, $face, $texture, $length, $referenceBinary);
        if ($briaEdit['http_code'] >= 200 && $briaEdit['http_code'] < 300 && $briaEdit['generated'] !== '' && $briaEdit['curl_error'] === '') {
            $images[] = ['style' => $styles, 'style_label' => $styleLabel, 'image_base64' => base64_encode($briaEdit['generated']), 'mime_type' => 'image/jpeg', 'provider' => 'bria'];
        } else {
            $providerFailures[] = 'Bria' . ($briaEdit['provider_error'] !== '' ? ': ' . $briaEdit['provider_error'] : ($briaEdit['curl_error'] !== '' ? ': ' . $briaEdit['curl_error'] : ''));
        }
    }
    if (count($images) === 1) {
        $first = $images[0];
        $providers = array_values(array_unique(array_map(static fn(array $image): string => (string)($image['provider'] ?? ''), $images)));
        unset($binary, $apiKey, $briaToken);
        webJsonResponse([
            'ok' => true,
            'images' => $images,
            'image_base64' => $first['image_base64'],
            'mime_type' => 'image/jpeg',
            'style_label' => implode(', ', $styleLabels),
            'provider' => count($providers) === 1 ? $providers[0] : 'fallback',
        ]);
    }
    unset($binary, $apiKey, $briaToken);
    $detail = substr(implode(' | ', array_filter($providerFailures)), 0, 500);
    webJsonResponse(['ok' => false, 'error' => 'visagismo_fallback_failed', 'provider_detail' => $detail], 502);
}

function webDelegateToApi(string $action): never
{
    $context = webAuthenticatedContext(webRequestMethod() !== 'GET');
    $_GET['action'] = $action;
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $context['token'];
    unset($context);
    runApi();
    exit;
}

function webDispatch(): never
{
    $rawAction = $_GET['action'] ?? 'session';
    $action = is_string($rawAction) ? trim($rawAction) : '';
    if ($action === '') {
        webError('not_found', 404);
    }

    switch ($action) {
        case 'session':
            webHandleSession();
        case 'login':
            webHandleLogin();
        case 'logout':
            webHandleLogout();
        case 'password_change':
        case 'change_password':
            webHandlePasswordChange();
        case 'forgot_password':
            webHandleForgotPassword();
        case 'reset_password':
            webHandleResetPassword();
        case 'platform_dashboard':
            webHandlePlatformDashboard();
        case 'platform_plans':
            webHandlePlatformPlans();
        case 'platform_customers':
            webHandlePlatformCustomers();
        case 'platform_customer_details':
            webHandlePlatformCustomerDetails();
        case 'platform_customer_update':
            webHandlePlatformCustomerUpdate();
        case 'platform_customer_save':
            webHandlePlatformCustomerSave();
        case 'platform_plan_save':
            webHandlePlatformPlanSave();
        case 'platform_checkout':
            webHandlePlatformCheckout();
        case 'mail_test':
            webHandleMailTest();
        case 'visagismo_generate':
            webHandleVisagismoGenerate();
        default:
            webDelegateToApi($action);
    }
}

try {
    webDispatch();
} catch (Throwable $error) {
    error_log('Barbershop web gateway error: ' . get_class($error) . ': ' . $error->getMessage());
    if ((string)($_GET['action'] ?? '') === 'visagismo_generate') {
        webError('visagismo_internal_error', 500);
    }
    webError('internal_error', 500);
}
