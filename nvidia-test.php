<?php
declare(strict_types=1);

require_once __DIR__ . '/web-common.php';

function nvidiaTestHtml(string $title, string $body): never
{
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="pt-BR"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title><style>body{font-family:system-ui,sans-serif;background:#111;color:#eee;max-width:760px;margin:32px auto;padding:0 18px}main{background:#1b1b1b;border:1px solid #665526;border-radius:16px;padding:24px}h1{color:#f5d36b}label{display:block;margin:16px 0 6px;font-weight:700}input,textarea,button{box-sizing:border-box;width:100%;padding:12px;border-radius:10px;border:1px solid #665526;background:#111;color:#eee;font:inherit}button{background:#f5d36b;color:#111;font-weight:800;cursor:pointer;margin-top:18px}img{max-width:100%;border-radius:12px;margin-top:18px}.ok{color:#8ee28e}.err{color:#ff9494}small{color:#aaa}</style><main>' . $body . '</main></html>';
    exit;
}

try {
    $context = webAuthenticatedContext(false);
    $role = (string)($context['user']['role'] ?? '');
    if (!in_array($role, ['admin', 'barber'], true)) {
        nvidiaTestHtml('Teste NVIDIA', '<h1>Acesso negado</h1><p>Apenas administrador ou barbeiro pode acessar este teste.</p>');
    }

    $message = '';
    $resultImage = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $configPath = __DIR__ . '/nvidia.local.php';
        $nvidia = is_file($configPath) ? require $configPath : [];
        $apiKey = trim((string)($nvidia['api_key'] ?? ''));
        $model = trim((string)($nvidia['model'] ?? 'black-forest-labs/flux.2-klein-4b'));
        $file = $_FILES['image'] ?? null;
        $prompt = trim((string)($_POST['prompt'] ?? ''));
        if ($apiKey === '' || !is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $message = '<p class="err">Chave NVIDIA não configurada ou foto inválida.</p>';
        } elseif ((int)($file['size'] ?? 0) > 5242880) {
            $message = '<p class="err">A foto precisa ter no máximo 5 MB.</p>';
        } else {
            $binary = file_get_contents((string)$file['tmp_name']);
            $mime = function_exists('mime_content_type') ? (string)mime_content_type((string)$file['tmp_name']) : 'image/jpeg';
            if (!is_string($binary) || !str_starts_with($mime, 'image/')) {
                $message = '<p class="err">Envie uma imagem válida.</p>';
            } else {
                $prompt = $prompt !== '' ? $prompt : 'Edit this exact reference photo of an adult client. Preserve identity, face, pose, lighting, clothing and background. Change only the haircut to a modern barbershop style. Create a photorealistic result.';
                $payload = json_encode([
                    'prompt' => $prompt,
                    'mode' => 'Image Editing',
                    'image' => ['data:' . $mime . ';base64,' . base64_encode($binary)],
                    'width' => 1024,
                    'height' => 1024,
                    'cfg_scale' => 0,
                    'samples' => 1,
                    'seed' => 0,
                    'steps' => 4,
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $ch = curl_init('https://ai.api.nvidia.com/v1/genai/' . $model);
                if ($ch === false || !is_string($payload)) {
                    $message = '<p class="err">Não foi possível preparar a chamada NVIDIA.</p>';
                } else {
                    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 150000, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer ' . $apiKey], CURLOPT_POSTFIELDS => $payload]);
                    $response = curl_exec($ch);
                    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    $decoded = is_string($response) ? json_decode($response, true) : null;
                    $resultImage = is_array($decoded) ? (string)($decoded['artifacts'][0]['base64'] ?? '') : '';
                    if ($resultImage !== '') {
                        $message = '<p class="ok">NVIDIA respondeu com uma imagem. O fluxo OpenAI não foi alterado.</p>';
                    } else {
                        $detail = is_array($decoded) && is_array($decoded['error'] ?? null) ? (string)($decoded['error']['message'] ?? $decoded['error']['code'] ?? '') : '';
                        $detail = htmlspecialchars(substr(str_replace(["\r", "\n"], ' ', $detail), 0, 300), ENT_QUOTES, 'UTF-8');
                        $message = '<p class="err">NVIDIA não gerou imagem. HTTP ' . $httpCode . ($detail !== '' ? ': ' . $detail : '') . '</p>';
                    }
                }
            }
        }
    }

    $body = '<h1>Teste isolado da NVIDIA</h1><p>Usuário: ' . htmlspecialchars((string)($context['user']['email'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p><small>Esta página não altera o Visagismo OpenAI nem o APK.</small>' . $message . '<form method="post" enctype="multipart/form-data"><label for="image">Foto JPG autorizada</label><input id="image" name="image" type="file" accept="image/jpeg,image/png" required><label for="prompt">Estilo/prompt</label><textarea id="prompt" name="prompt" rows="4">Edit this exact reference photo of an adult client. Preserve identity, face, pose, lighting, clothing and background. Change only the haircut to a classic barbershop style. Create a photorealistic result.</textarea><button type="submit">Testar NVIDIA</button></form>' . ($resultImage !== '' ? '<h2>Resultado NVIDIA</h2><img src="data:image/jpeg;base64,' . $resultImage . '" alt="Resultado do teste NVIDIA">' : '');
    nvidiaTestHtml('Teste NVIDIA', $body);
} catch (Throwable $error) {
    nvidiaTestHtml('Teste NVIDIA', '<h1>Teste NVIDIA</h1><p class="err">Não foi possível abrir o teste. Faça login no site antes de acessar esta página.</p>');
}
