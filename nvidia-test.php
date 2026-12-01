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

/** @return array{http_code:int, generated:string, error:string} */
function nvidiaTestOpenAiEdit(string $apiKey, string $model, string $binary, string $prompt): array
{
    $temporaryPath = tempnam(sys_get_temp_dir(), 'barbershop-test-');
    if ($temporaryPath === false || file_put_contents($temporaryPath, $binary) !== strlen($binary)) {
        if (is_string($temporaryPath)) @unlink($temporaryPath);
        return ['http_code' => 0, 'generated' => '', 'error' => 'Não foi possível preparar a foto para o provedor alternativo.'];
    }
    $file = new CURLFile($temporaryPath, 'image/jpeg', 'client-photo.jpg');
    $postFields = ['model' => $model, 'prompt' => $prompt, 'image' => $file, 'size' => '1024x1024', 'quality' => 'medium', 'output_format' => 'jpeg'];
    $ch = curl_init('https://api.openai.com/v1/images/edits');
    if ($ch === false) {
        @unlink($temporaryPath);
        return ['http_code' => 0, 'generated' => '', 'error' => 'curl_init'];
    }
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 90000, CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 60, CURLOPT_NOSIGNAL => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $apiKey], CURLOPT_POSTFIELDS => $postFields]);
    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    @unlink($temporaryPath);
    $decoded = is_string($response) ? json_decode($response, true) : null;
    $generated = is_array($decoded) ? (string)($decoded['data'][0]['b64_json'] ?? '') : '';
    $error = is_array($decoded) && is_array($decoded['error'] ?? null) ? (string)($decoded['error']['message'] ?? $decoded['error']['code'] ?? '') : $curlError;
    return ['http_code' => $httpCode, 'generated' => $generated, 'error' => substr(str_replace(["\r", "\n"], ' ', $error), 0, 300)];
}

try {
    $context = nvidiaTestAuthenticate();
    $role = (string)($context['user']['role'] ?? '');
    if (!in_array($role, ['admin', 'barber'], true)) {
        nvidiaTestHtml('Teste NVIDIA', '<h1>Acesso negado</h1><p>Apenas administrador ou barbeiro pode acessar este teste.</p>');
    }

    $message = '';
    $resultImage = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($_POST['action'] ?? '') !== 'login') {
        $configPath = __DIR__ . '/nvidia.local.php';
        $nvidia = is_file($configPath) ? require $configPath : [];
        $apiKey = trim((string)($nvidia['api_key'] ?? ''));
        $model = trim((string)($nvidia['model'] ?? 'black-forest-labs/flux.2-klein-4b'));
        $file = $_FILES['image'] ?? null;
        $prompt = trim((string)($_POST['prompt'] ?? ''));
        $exampleId = trim((string)($_POST['example_id'] ?? ''));
        $imageReference = '';
        if ($apiKey === '') {
            $message = '<p class="err">A chave NVIDIA não foi encontrada no servidor. Confira o Secret BARBERSHOP_NVIDIA_API_KEY.</p>';
        } elseif (in_array($exampleId, ['0', '1', '2'], true)) {
            // A API Preview oficial aceita somente estas referências de exemplo.
            $imageReference = 'data:image/png;example_id,' . $exampleId;
            $prompt = $prompt !== '' ? $prompt : 'Make the reference image visibly different while preserving the main subject.';
        } elseif (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $message = '<p class="err">Escolha uma imagem oficial de exemplo para testar a chave NVIDIA. A API Preview não aceita foto real neste endpoint.</p>';
        } elseif ((int)($file['size'] ?? 0) > 5242880) {
            $message = '<p class="err">A foto precisa ter no máximo 5 MB.</p>';
        } else {
            $binary = file_get_contents((string)$file['tmp_name']);
            $mime = function_exists('mime_content_type') ? (string)mime_content_type((string)$file['tmp_name']) : 'image/jpeg';
            if (!is_string($binary) || !str_starts_with($mime, 'image/')) {
                $message = '<p class="err">Envie uma imagem válida.</p>';
            } else {
                [$binary, $mime] = nvidiaTestPrepareImage($binary);
                $imageReference = 'data:' . $mime . ';base64,' . base64_encode($binary);
                $prompt = $prompt !== '' ? $prompt : 'Edit this exact reference photo of an adult client. Preserve identity, face, pose, lighting, clothing and background. Change only the haircut to a modern barbershop style. Create a photorealistic result.';
            }
        }
        if ($imageReference !== '') {
                // O endpoint Flux 2 Klein recebe a referência como lista.
                $payload = json_encode(['prompt' => $prompt, 'image' => [$imageReference], 'width' => 1024, 'height' => 1024, 'steps' => 4], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $ch = curl_init('https://ai.api.nvidia.com/v1/genai/' . $model);
                if ($ch === false || !is_string($payload)) {
                    $message = '<p class="err">Não foi possível preparar a chamada NVIDIA.</p>';
                } else {
                    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 90000, CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 45, CURLOPT_NOSIGNAL => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer ' . $apiKey, 'Expect:'], CURLOPT_POSTFIELDS => $payload]);
                    $response = curl_exec($ch);
                    $curlError = curl_error($ch);
                    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    $decoded = is_string($response) ? json_decode($response, true) : null;
                    $resultImage = is_array($decoded) ? (string)($decoded['artifacts'][0]['base64'] ?? '') : '';
                    if ($resultImage !== '') {
                        $message = '<p class="ok">NVIDIA respondeu com uma imagem. O fluxo OpenAI não foi alterado.</p>';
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
                        if ($exampleId === '' && $httpCode === 422 && str_contains(strtolower($detail), 'example_id')) {
                            $openaiConfigPath = __DIR__ . '/openai.local.php';
                            $openai = is_file($openaiConfigPath) ? require $openaiConfigPath : [];
                            $openaiKey = is_array($openai) ? trim((string)($openai['api_key'] ?? '')) : '';
                            $openaiModel = is_array($openai) ? trim((string)($openai['model'] ?? 'gpt-image-2.5-sunburst')) : 'gpt-image-2.5-sunburst';
                            if ($openaiKey !== '' && is_string($binary ?? null) && $binary !== '') {
                                $fallback = nvidiaTestOpenAiEdit($openaiKey, $openaiModel, $binary, $prompt);
                                if ($fallback['generated'] !== '') {
                                    $resultImage = $fallback['generated'];
                                    $message = '<p class="ok">A NVIDIA Preview bloqueou foto real. A imagem foi gerada pelo provedor alternativo configurado, sem expor a chave e sem alterar o fluxo principal.</p>';
                                } else {
                                    $detail .= ' | Alternativa: ' . $fallback['error'];
                                }
                            }
                        }
                        $detail = htmlspecialchars(substr(str_replace(["\r", "\n"], ' ', $detail), 0, 300), ENT_QUOTES, 'UTF-8');
                        $transport = $curlError !== '' ? ': conexão: ' . htmlspecialchars(substr(str_replace(["\r", "\n"], ' ', $curlError), 0, 220), ENT_QUOTES, 'UTF-8') : '';
                        if ($resultImage === '') {
                            $message = '<p class="err">NVIDIA não gerou imagem. HTTP ' . $httpCode . ($detail !== '' ? ': ' . $detail : '') . $transport . '</p>';
                        }
                    }
                }
        }
    }

    $body = '<h1>Teste isolado da NVIDIA</h1><p>Usuário: ' . htmlspecialchars((string)($context['user']['email'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p><small>Esta página não altera o Visagismo OpenAI nem o APK.</small><p class="info">Primeiro teste a chave com uma imagem oficial de exemplo. A API Preview da NVIDIA não aceita foto real enviada pelo cliente; isso exige um endpoint NVIDIA de produção.</p>' . $message . '<form method="post" id="nvidia-test-form" enctype="multipart/form-data"><input type="hidden" name="action" value="generate"><label for="example_id">Teste recomendado — imagem oficial NVIDIA</label><select id="example_id" name="example_id"><option value="">Escolher depois</option><option value="0">Exemplo 0 — sapo</option><option value="1">Exemplo 1 — quarto</option><option value="2">Exemplo 2 — perfume</option></select><label for="image">Foto real (somente endpoint NVIDIA de produção)</label><input id="image" name="image" type="file" accept="image/jpeg,image/png"><label for="prompt">Estilo/prompt</label><textarea id="prompt" name="prompt" rows="4">Make the reference image visibly different while preserving the main subject.</textarea><button type="submit">Testar NVIDIA</button><p id="nvidia-submit-status" aria-live="polite"></p></form>' . ($resultImage !== '' ? '<h2>Resultado NVIDIA</h2><img src="data:image/jpeg;base64,' . htmlspecialchars($resultImage, ENT_QUOTES, 'UTF-8') . '" alt="Resultado do teste NVIDIA">' : '');
    nvidiaTestHtml('Teste NVIDIA', $body);
} catch (Throwable $error) {
    nvidiaTestHtml('Teste NVIDIA', '<h1>Teste NVIDIA</h1><p class="err">Não foi possível abrir o teste. Tente entrar novamente.</p>');
}
