<?php
declare(strict_types=1);

require_once __DIR__ . '/web-common.php';
if (!defined('BARBERSHOP_API_LIBRARY')) {
    define('BARBERSHOP_API_LIBRARY', true);
}
require_once __DIR__ . '/api.php';

function nvidiaTestHtml(string $title, string $body): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="pt-BR"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title><style>body{font-family:system-ui,sans-serif;background:#111;color:#eee;max-width:760px;margin:32px auto;padding:0 18px}main{background:#1b1b1b;border:1px solid #665526;border-radius:16px;padding:24px}h1{color:#f5d36b}label{display:block;margin:16px 0 6px;font-weight:700}input,textarea,button{box-sizing:border-box;width:100%;padding:12px;border-radius:10px;border:1px solid #665526;background:#111;color:#eee;font:inherit}button{background:#f5d36b;color:#111;font-weight:800;cursor:pointer;margin-top:18px}button:disabled{opacity:.65;cursor:wait}img{max-width:100%;border-radius:12px;margin-top:18px}.ok{color:#8ee28e}.err{color:#ff9494}.info{color:#b9d8ff}.pending{color:#f5d36b;font-weight:700}small{color:#aaa}</style><main>' . $body . '</main><script>(function(){var form=document.getElementById("nvidia-test-form");if(!form)return;form.addEventListener("submit",function(){var b=form.querySelector("button[type=submit]");var s=document.getElementById("nvidia-submit-status");if(b){b.disabled=true;b.textContent="Enviando foto para a NVIDIA...";}if(s){s.textContent="A NVIDIA está processando a imagem. Não feche esta tela; o resultado ou o erro aparecerá aqui.";s.className="pending";}});})();</script></html>';
    exit;
}

function nvidiaTestLoginForm(string $message = ''): never
{
    $csrf = htmlspecialchars(webEnsureCsrf(), ENT_QUOTES, 'UTF-8');
    $body = '<h1>Teste NVIDIA</h1><p class="info">Esta página foi aberta pelo APK e não recebeu o cookie do site. Entre com o mesmo usuário de administrador ou barbeiro para autorizar somente este teste.</p>' . $message . '<form method="post" id="nvidia-login-form"><input type="hidden" name="action" value="login"><input type="hidden" name="csrf" value="' . $csrf . '"><label for="identifier">E-mail ou telefone</label><input id="identifier" name="identifier" type="text" autocomplete="username" required><label for="password">Senha</label><input id="password" name="password" type="password" autocomplete="current-password" required><button type="submit">Entrar e abrir teste NVIDIA</button></form><small>A senha não é armazenada por esta página. O OpenAI principal não é alterado.</small>';
    nvidiaTestHtml('Teste NVIDIA', $body);
}

function nvidiaTestAuthenticate(): array
{
    webSessionStart();
    $token = webSessionToken();
    webSessionClose();
    if ($token !== null) {
        [$pdo, $prefix] = webOpenDatabase();
        $user = webStoredSessionUser($pdo, $prefix, $token);
        if (is_array($user)) {
            return ['pdo' => $pdo, 'prefix' => $prefix, 'user' => $user];
        }
        webClearAuthentication();
        webSessionClose();
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || (string)($_POST['action'] ?? '') !== 'login') {
        nvidiaTestLoginForm();
    }
    webSessionStart();
    $expectedCsrf = (string)($_SESSION['csrf_token'] ?? '');
    webSessionClose();
    if ($expectedCsrf === '' || !hash_equals($expectedCsrf, (string)($_POST['csrf'] ?? ''))) {
        nvidiaTestLoginForm('<p class="err">Sessão expirada. Tente entrar novamente.</p>');
    }
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $email = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false ? strtolower($identifier) : '';
    $phone = $email === '' ? apiNormalizePhone($identifier) : null;
    $password = (string)($_POST['password'] ?? '');
    if (($email === '' && $phone === null) || $password === '' || strlen($password) > 4096) {
        nvidiaTestLoginForm('<p class="err">E-mail/telefone ou senha inválidos.</p>');
    }
    if (!webRateLimitAllowed('nvidia_test_login', [$identifier, webClientIdentifier()], 8, 900)) {
        nvidiaTestLoginForm('<p class="err">Muitas tentativas. Aguarde alguns minutos.</p>');
    }
    [$pdo, $prefix] = webOpenDatabase();
    $stmt = $pdo->prepare("SELECT id, name, email, phone, password_hash, role, status, platform_admin, barbershop_id FROM `{$prefix}users` WHERE (email = ? OR phone = ?) LIMIT 1");
    $stmt->execute([$email !== '' ? $email : '__no_email__', $phone]);
    $user = $stmt->fetch();
    if (!is_array($user) || (string)$user['status'] !== 'active' || !password_verify($password, (string)$user['password_hash'])) {
        nvidiaTestLoginForm('<p class="err">Credenciais inválidas.</p>');
    }
    $role = (string)($user['role'] ?? '');
    if (!in_array($role, ['admin', 'barber'], true)) {
        nvidiaTestLoginForm('<p class="err">Apenas administrador ou barbeiro pode acessar este teste.</p>');
    }
    ensureSessions($pdo, $prefix);
    $apiToken = bin2hex(random_bytes(32));
    $session = $pdo->prepare("INSERT INTO `{$prefix}sessions` (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY))");
    $session->execute([(int)$user['id'], hash('sha256', $apiToken)]);
    webSetAuthenticatedSession($apiToken, $user);
    webSessionClose();
    header('Location: ' . strtok((string)($_SERVER['REQUEST_URI'] ?? '/nvidia-test.php'), '?'), true, 303);
    exit;
}

function nvidiaTestPrepareImage(string $binary): array
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        return [$binary, 'image/jpeg'];
    }
    $source = @imagecreatefromstring($binary);
    if ($source === false) {
        return [$binary, 'image/jpeg'];
    }
    $width = imagesx($source);
    $height = imagesy($source);
    $scale = min(1.0, 1024 / max($width, $height));
    $targetWidth = max(1, (int)round($width * $scale));
    $targetHeight = max(1, (int)round($height * $scale));
    $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
    ob_start();
    imagejpeg($canvas, null, 86);
    $prepared = ob_get_clean();
    imagedestroy($canvas);
    imagedestroy($source);
    return [is_string($prepared) && $prepared !== '' ? $prepared : $binary, 'image/jpeg'];
}

try {
    $context = nvidiaTestAuthenticate();
    $role = (string)($context['user']['role'] ?? '');
    if (!in_array($role, ['admin', 'barber'], true)) {
        nvidiaTestHtml('Teste Cloudflare', '<h1>Acesso negado</h1><p>Apenas administrador ou barbeiro pode acessar este teste.</p>');
    }

    $message = '';
    $resultImage = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($_POST['action'] ?? '') !== 'login') {
        $configPath = __DIR__ . '/cloudflare.local.php';
        $cloudflare = is_file($configPath) ? require $configPath : [];
        $apiToken = trim((string)($cloudflare['api_token'] ?? ''));
        $accountId = trim((string)($cloudflare['account_id'] ?? ''));
        $model = trim((string)($cloudflare['model'] ?? '@cf/black-forest-labs/flux-2-klein-9b'));
        $file = $_FILES['image'] ?? null;
        $prompt = trim((string)($_POST['prompt'] ?? ''));
        if ($apiToken === '' || $accountId === '' || !is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $message = '<p class="err">Cloudflare não configurada ou foto inválida.</p>';
        } elseif ((int)($file['size'] ?? 0) > 5242880) {
            $message = '<p class="err">A foto precisa ter no máximo 5 MB.</p>';
        } else {
            $binary = file_get_contents((string)$file['tmp_name']);
            $mime = function_exists('mime_content_type') ? (string)mime_content_type((string)$file['tmp_name']) : 'image/jpeg';
            if (!is_string($binary) || !str_starts_with($mime, 'image/')) {
                $message = '<p class="err">Envie uma imagem válida.</p>';
            } else {
                $prompt = $prompt !== '' ? $prompt : 'IMAGE EDITING ONLY. Keep the exact same person and exact same original face. Do not regenerate, redraw, beautify, retouch or modify the face in any way. Preserve identity, facial geometry, eyes, eyebrows, nose, mouth, ears, jawline, cheekbones, skin tone, age, expression, head angle, pose, lighting, clothing and background pixel-faithfully. Change only the hair or beard area requested, with a realistic barbershop style. The output must be unmistakably the same person as the input. If exact identity cannot be preserved, leave the face unchanged rather than inventing a new face.';
                $imageFile = new CURLFile((string)$file['tmp_name'], $mime, 'client-photo.jpg');
                $ch = curl_init('https://api.cloudflare.com/client/v4/accounts/' . rawurlencode($accountId) . '/ai/run/' . ltrim($model, '/'));
                if ($ch === false) {
                    $message = '<p class="err">Não foi possível preparar a chamada Cloudflare.</p>';
                } else {
                    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 120000, CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 60, CURLOPT_NOSIGNAL => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $apiToken, 'Expect:'], CURLOPT_POSTFIELDS => ['prompt' => $prompt, 'image' => $imageFile]]);
                    $response = curl_exec($ch);
                    $curlError = curl_error($ch);
                    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    $decoded = is_string($response) ? json_decode($response, true) : null;
                    $resultImage = is_array($decoded) ? (string)($decoded['result']['image'] ?? '') : '';
                    if ($resultImage !== '') {
                        $message = '<p class="ok">Cloudflare Workers AI respondeu com uma imagem. O fluxo OpenAI não foi alterado.</p>';
                    } else {
                        $detail = '';
                        if (is_array($decoded)) {
                            $errorData = $decoded['error'] ?? null;
                            if (is_array($errorData)) {
                                $detail = (string)($errorData['message'] ?? $errorData['code'] ?? '');
                            }
                            if ($detail === '' && isset($decoded['detail'])) {
                                $detail = is_string($decoded['detail']) ? $decoded['detail'] : (string)json_encode($decoded['detail'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                            }
                        }
                        $detail = htmlspecialchars(substr(str_replace(["\r", "\n"], ' ', $detail), 0, 300), ENT_QUOTES, 'UTF-8');
                        $transport = $curlError !== '' ? ': conexão: ' . htmlspecialchars(substr(str_replace(["\r", "\n"], ' ', $curlError), 0, 220), ENT_QUOTES, 'UTF-8') : '';
                        $message = '<p class="err">Cloudflare não gerou imagem. HTTP ' . $httpCode . ($detail !== '' ? ': ' . $detail : '') . $transport . '</p>';
                    }
                }
            }
        }
    }

    $body = '<h1>Teste isolado Cloudflare</h1><p>Usuário: ' . htmlspecialchars((string)($context['user']['email'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p><small>Modelo: @cf/black-forest-labs/flux-2-klein-9b. Esta página não altera o Visagismo OpenAI nem o APK.</small>' . $message . '<form method="post" id="nvidia-test-form" enctype="multipart/form-data"><input type="hidden" name="action" value="generate"><label for="image">Foto JPG autorizada</label><input id="image" name="image" type="file" accept="image/jpeg,image/png" required><label for="prompt">Estilo/prompt</label><textarea id="prompt" name="prompt" rows="6">IMAGE EDITING ONLY. Keep the exact same person and exact same original face. Do not regenerate, redraw, beautify, retouch or modify the face in any way. Preserve identity, facial geometry, eyes, eyebrows, nose, mouth, ears, jawline, cheekbones, skin tone, age, expression, head angle, pose, lighting, clothing and background pixel-faithfully. Change only the hair or beard area requested, with a realistic barbershop style. The output must be unmistakably the same person as the input. If exact identity cannot be preserved, leave the face unchanged rather than inventing a new face.</textarea><button type="submit">Testar Cloudflare</button><p id="nvidia-submit-status" aria-live="polite"></p></form>' . ($resultImage !== '' ? '<h2>Resultado Cloudflare</h2><img src="data:image/jpeg;base64,' . htmlspecialchars($resultImage, ENT_QUOTES, 'UTF-8') . '" alt="Resultado do teste Cloudflare">' : '');
    nvidiaTestHtml('Teste Cloudflare', $body);
} catch (Throwable $error) {
    nvidiaTestHtml('Teste Cloudflare', '<h1>Teste Cloudflare</h1><p class="err">Não foi possível abrir o teste. Tente entrar novamente.</p>');
}
