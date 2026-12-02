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
    echo '<!doctype html><html lang="pt-BR"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="assets/site.css"><title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title><style>.test-login{width:min(560px,100%);margin:34px auto;padding:24px}.test-login input,.test-login textarea,.test-login button{width:100%;margin-top:8px;padding:12px;border-radius:10px;border:1px solid var(--line);background:#111316;color:var(--text)}.test-login button{background:var(--gold);color:var(--bg);font-weight:800}.download-button{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:10px 15px;border:1px solid transparent;border-radius:10px;color:var(--bg);background:var(--green);font-weight:800;text-decoration:none;margin-top:14px}.result-image{aspect-ratio:auto!important;object-fit:contain!important;width:100%!important;height:auto!important;max-height:none!important}</style><main>' . $body . '<script>(function(){var form=document.getElementById("nvidia-test-form");var dl=document.getElementById("download-result");if(dl){dl.addEventListener("click",function(event){event.preventDefault();var parts=dl.href.split(",");var raw=atob(parts[1]||"");var bytes=new Uint8Array(raw.length);for(var i=0;i<raw.length;i++)bytes[i]=raw.charCodeAt(i);var blob=new Blob([bytes],{type:"image/jpeg"});var objectUrl=URL.createObjectURL(blob);var link=document.createElement("a");link.href=objectUrl;link.download="resultado-visagismo-bria.jpg";document.body.appendChild(link);link.click();link.remove();setTimeout(function(){URL.revokeObjectURL(objectUrl);},1000);});}if(!form)return;form.addEventListener("submit",function(){var b=form.querySelector("button[type=submit]");var s=document.getElementById("nvidia-submit-status");if(b){b.disabled=true;b.textContent="Enviando foto para a Bria...";}if(s){s.textContent="A Bria está processando a edição mascarada. Não feche esta tela; o resultado ou o erro aparecerá aqui.";s.className="pending";}});var f=document.getElementById("image_file"),c=document.getElementById("image_camera");if(f){f.addEventListener("change",function(){var t=document.getElementById("file-status");if(t)t.textContent=f.files&&f.files[0]?"Foto escolhida: "+f.files[0].name:"Nenhuma foto escolhida.";});}if(c){c.addEventListener("change",function(){var t=document.getElementById("camera-status");if(t)t.textContent=c.files&&c.files[0]?"Foto pronta para envio: "+c.files[0].name:"Nenhuma foto tirada.";});}var open=document.getElementById("open-camera"),panel=document.getElementById("camera-panel"),video=document.getElementById("camera-video"),take=document.getElementById("take-photo"),switchCamera=document.getElementById("switch-camera"),close=document.getElementById("close-camera"),stream=null,cameraFacing="environment";async function startCamera(){if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){c.click();return;}if(stream)stream.getTracks().forEach(function(track){track.stop();});try{stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:cameraFacing}},audio:false});video.srcObject=stream;panel.hidden=false;open.disabled=true;}catch(e){var t=document.getElementById("camera-status");if(t)t.textContent="Não foi possível abrir a câmera. Verifique a permissão do navegador ou use o campo da galeria.";c.click();}}if(open&&panel&&video){open.addEventListener("click",function(){startCamera();});if(switchCamera){switchCamera.addEventListener("click",function(){cameraFacing=cameraFacing==="environment"?"user":"environment";startCamera();});}if(take){take.addEventListener("click",function(){if(!video.videoWidth)return;var canvas=document.createElement("canvas");canvas.width=video.videoWidth;canvas.height=video.videoHeight;canvas.getContext("2d").drawImage(video,0,0,canvas.width,canvas.height);canvas.toBlob(function(blob){if(!blob)return;var dt=new DataTransfer();dt.items.add(new File([blob],"foto-camera.jpg",{type:"image/jpeg"}));c.files=dt.files;var t=document.getElementById("camera-status");if(t)t.textContent="Foto tirada e pronta para envio.";if(stream)stream.getTracks().forEach(function(track){track.stop();});video.srcObject=null;panel.hidden=true;open.disabled=false;},"image/jpeg",.92);});}if(close){close.addEventListener("click",function(){if(stream)stream.getTracks().forEach(function(track){track.stop();});video.srcObject=null;panel.hidden=true;open.disabled=false;});}}})();</script></html>';
    exit;
}

function nvidiaTestLoginForm(string $message = ''): never
{
    $csrf = htmlspecialchars(webEnsureCsrf(), ENT_QUOTES, 'UTF-8');
    $body = '<h1>Teste Bria</h1><p class="info">Esta página foi aberta pelo APK e não recebeu o cookie do site. Entre com o mesmo usuário de administrador ou barbeiro para autorizar somente este teste.</p>' . $message . '<form method="post" id="nvidia-login-form"><input type="hidden" name="action" value="login"><input type="hidden" name="csrf" value="' . $csrf . '"><label for="identifier">E-mail ou telefone</label><input id="identifier" name="identifier" type="text" autocomplete="username" required><label for="password">Senha</label><input id="password" name="password" type="password" autocomplete="current-password" required><button type="submit">Entrar e abrir teste Bria</button></form><small>A senha não é armazenada por esta página. O OpenAI principal não é alterado.</small>';
    nvidiaTestHtml('Teste Bria', $body);
}

function briaTestMask(int $width, int $height, array $styles = []): string
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
        throw new RuntimeException('A extensão GD é necessária para preparar a máscara de cabelo/barba.');
    }
    $mask = imagecreatetruecolor($width, $height);
    $black = imagecolorallocate($mask, 0, 0, 0);
    $white = imagecolorallocate($mask, 255, 255, 255);
    imagefill($mask, 0, 0, $black);
    $styleLower = function_exists('mb_strtolower') ? mb_strtolower(implode(' ', $styles), 'UTF-8') : strtolower(implode(' ', $styles));
    $isBeard = str_contains($styleLower, 'barba') || str_contains($styleLower, 'bigode') || str_contains($styleLower, 'cavanhaque') || str_contains($styleLower, 'stubble') || str_contains($styleLower, 'pigmentação');
    $isBrow = str_contains($styleLower, 'sobrancelha');
    $isHair = count(array_filter($styles, static function (string $one): bool {
        $value = function_exists('mb_strtolower') ? mb_strtolower($one, 'UTF-8') : strtolower($one);
        return !str_contains($value, 'barba') && !str_contains($value, 'bigode') && !str_contains($value, 'cavanhaque') && !str_contains($value, 'stubble') && !str_contains($value, 'pigmentação') && !str_contains($value, 'sobrancelha');
    })) > 0;
    if ($isBrow) {
        // Faixas mais amplas para a Bria reconhecer a região em rostos de proporções
        // diferentes; a composição continua preservando tudo que fica fora delas.
        imagefilledpolygon($mask, [
            (int)($width * 0.12), (int)($height * 0.30), (int)($width * 0.48), (int)($height * 0.29),
            (int)($width * 0.49), (int)($height * 0.48), (int)($width * 0.13), (int)($height * 0.49)
        ], 4, $white);
        imagefilledpolygon($mask, [
            (int)($width * 0.51), (int)($height * 0.29), (int)($width * 0.88), (int)($height * 0.30),
            (int)($width * 0.87), (int)($height * 0.49), (int)($width * 0.50), (int)($height * 0.48)
        ], 4, $white);
    }
    if ($isBeard) {
        // Inclui bigode e queixo, mas deixa nariz, lábios, bochechas altas e a mandíbula externa intactos.
        imagefilledpolygon($mask, [
            (int)($width * 0.24), (int)($height * 0.54), (int)($width * 0.76), (int)($height * 0.54),
            (int)($width * 0.80), (int)($height * 0.72), (int)($width * 0.73), (int)($height * 0.86),
            (int)($width * 0.27), (int)($height * 0.86), (int)($width * 0.20), (int)($height * 0.72)
        ], 6, $white);
        // Faixa central separada para bigode/cavanhaque, sem liberar as bochechas.
        imagefilledpolygon($mask, [
            (int)($width * 0.31), (int)($height * 0.50), (int)($width * 0.69), (int)($height * 0.50),
            (int)($width * 0.70), (int)($height * 0.66), (int)($width * 0.30), (int)($height * 0.66)
        ], 4, $white);
    }
    if ($isHair) {
        // Área conservadora do cabelo: mantém testa, rosto, olhos e laterais inferiores intactos.
        imagefilledpolygon($mask, [
            (int)($width * 0.08), (int)($height * 0.06), (int)($width * 0.92), (int)($height * 0.06),
            (int)($width * 0.88), (int)($height * 0.27), (int)($width * 0.79), (int)($height * 0.33),
            (int)($width * 0.21), (int)($height * 0.33), (int)($width * 0.12), (int)($height * 0.27)
        ], 6, $white);
    }
    ob_start();
    imagepng($mask);
    $png = ob_get_clean();
    imagedestroy($mask);
    if (!is_string($png) || $png === '') {
        throw new RuntimeException('Não foi possível gerar a máscara.');
    }
    return $png;
}

function briaTestPreserveUnmasked(string $originalBinary, string $generatedBinary, string $maskBinary): string
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        return $generatedBinary;
    }
    $original = @imagecreatefromstring($originalBinary);
    $generated = @imagecreatefromstring($generatedBinary);
    $mask = @imagecreatefromstring($maskBinary);
    if ($original === false || $generated === false || $mask === false) {
        foreach ([$original, $generated, $mask] as $image) {
            if ($image !== false) imagedestroy($image);
        }
        return $generatedBinary;
    }
    $width = min(imagesx($original), imagesx($mask));
    $height = min(imagesy($original), imagesy($mask));
    // Começa pela foto original e aplica somente os pixels brancos da máscara gerada.
    $composite = imagecreatetruecolor($width, $height);
    imagecopyresampled($composite, $original, 0, 0, 0, 0, $width, $height, imagesx($original), imagesy($original));
    // A API pode devolver outra proporção (por exemplo, retrato para uma foto 4:3).
    // Primeiro alinhamos o resultado ao enquadramento original; sem isso, os pixels
    // da barba/cabelo podem cair sobre olhos, nariz e boca de outra posição.
    $generatedAligned = imagecreatetruecolor($width, $height);
    $generatedWidth = imagesx($generated);
    $generatedHeight = imagesy($generated);
    $targetRatio = $width / max(1, $height);
    $generatedRatio = $generatedWidth / max(1, $generatedHeight);
    if ($generatedRatio > $targetRatio) {
        $cropWidth = max(1, (int)round($generatedHeight * $targetRatio));
        $cropHeight = $generatedHeight;
        $cropX = max(0, (int)floor(($generatedWidth - $cropWidth) / 2));
        $cropY = 0;
    } else {
        $cropWidth = $generatedWidth;
        $cropHeight = max(1, (int)round($generatedWidth / $targetRatio));
        $cropX = 0;
        $cropY = max(0, (int)floor(($generatedHeight - $cropHeight) / 2));
    }
    imagecopyresampled($generatedAligned, $generated, 0, 0, $cropX, $cropY, $width, $height, $cropWidth, $cropHeight);
    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            $maskColor = imagecolorat($mask, $x, $y);
            $red = ($maskColor >> 16) & 0xFF;
            if ($red >= 128) {
                imagesetpixel($composite, $x, $y, imagecolorat($generatedAligned, $x, $y));
            }
        }
    }
    ob_start();
    imagejpeg($composite, null, 92);
    $result = ob_get_clean();
    imagedestroy($original);
    imagedestroy($generated);
    imagedestroy($generatedAligned);
    imagedestroy($mask);
    imagedestroy($composite);
    return is_string($result) && $result !== '' ? $result : $generatedBinary;
}

function briaTestDownload(string $url): string
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }
    $ch = curl_init($url);
    if ($ch === false) {
        return '';
    }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 120000, CURLOPT_NOSIGNAL => true]);
    $data = curl_exec($ch);
    curl_close($ch);
    return is_string($data) ? $data : '';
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

function nvidiaTestPrepareImage(string $binary, ?string $sourcePath = null): array
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        return [$binary, 'image/jpeg'];
    }
    $source = @imagecreatefromstring($binary);
    if ($source === false) {
        return [$binary, 'image/jpeg'];
    }
    // Fotos de celulares costumam guardar a rotação no EXIF, e não nos pixels.
    // Convertemos essa orientação para pixels reais antes de enviar à API.
    $orientation = 1;
    if ($sourcePath !== null && function_exists('exif_read_data')) {
        $exif = @exif_read_data($sourcePath, 'IFD0', true);
        $orientation = (int)($exif['IFD0']['Orientation'] ?? 1);
    }
    if (function_exists('imageflip')) {
        if ($orientation === 2) {
            imageflip($source, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 3) {
            $rotated = imagerotate($source, 180, 0);
            if ($rotated !== false) {
                imagedestroy($source);
                $source = $rotated;
            }
        } elseif ($orientation === 4) {
            imageflip($source, IMG_FLIP_VERTICAL);
        } elseif ($orientation === 5) {
            $rotated = imagerotate($source, -90, 0);
            if ($rotated !== false) {
                imagedestroy($source);
                $source = $rotated;
                imageflip($source, IMG_FLIP_HORIZONTAL);
            }
        } elseif ($orientation === 6) {
            $rotated = imagerotate($source, -90, 0);
            if ($rotated !== false) {
                imagedestroy($source);
                $source = $rotated;
            }
        } elseif ($orientation === 7) {
            $rotated = imagerotate($source, 90, 0);
            if ($rotated !== false) {
                imagedestroy($source);
                $source = $rotated;
                imageflip($source, IMG_FLIP_HORIZONTAL);
            }
        } elseif ($orientation === 8) {
            $rotated = imagerotate($source, 90, 0);
            if ($rotated !== false) {
                imagedestroy($source);
                $source = $rotated;
            }
        }
    }
    $width = imagesx($source);
    $height = imagesy($source);
    $scale = min(1.0, 1536 / max($width, $height));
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

function nvidiaTestAppShell(string $content, array $context): string
{
    $userName = htmlspecialchars((string)($context['user']['name'] ?? $context['user']['email'] ?? 'Usuário'), ENT_QUOTES, 'UTF-8');
    return '<div class="app-shell"><aside class="sidebar"><a class="brand-lockup" href="nvidia-test.php"><img src="assets/logo.png" width="190" height="176" alt="Barber Shop Sistemas HP"><span>Barber Shop Sistemas HP</span></a><div class="sidebar-user"><div class="user-name">' . $userName . '</div><div class="user-role">Teste de visagismo</div></div><nav class="nav-list" aria-label="Navegação principal"><a class="nav-item" href="nvidia-test.php"><span class="nav-symbol">VI</span><span class="nav-label">Visagismo</span></a><a class="nav-item" href="nvidia-test.php"><span class="nav-symbol">AG</span><span class="nav-label">Agenda</span></a></nav><div class="sidebar-footer">Teste isolado com API Bria</div></aside><div class="main-area"><header class="topbar"><div class="topbar-title"><img class="topbar-brand-image" src="assets/logo.png" width="52" height="48" alt="Barber Shop Sistemas HP"><div class="topbar-copy"><div class="eyebrow">Visagismo</div><h1>Consultor de visagismo</h1></div></div><div class="topbar-actions"><span class="user-name">' . $userName . '</span><a class="button secondary small" href="nvidia-test.php">Sair</a></div></header><main class="main-content">' . $content . '</main></div></div><nav class="mobile-nav" aria-label="Navegação móvel"><a class="mobile-nav-item" href="nvidia-test.php"><span class="nav-symbol">IN</span><span class="nav-label">Início</span></a><a class="mobile-nav-item" href="nvidia-test.php"><span class="nav-symbol">AG</span><span class="nav-label">Agenda</span></a><a class="mobile-nav-item" aria-current="page" href="nvidia-test.php"><span class="nav-symbol">VI</span><span class="nav-label">Visagismo</span></a><a class="mobile-nav-item" href="nvidia-test.php"><span class="nav-symbol">CL</span><span class="nav-label">Clientes</span></a><a class="mobile-nav-item" href="nvidia-test.php"><span class="nav-symbol">SV</span><span class="nav-label">Serviços</span></a></nav>';
}

try {
    $context = nvidiaTestAuthenticate();
    $role = (string)($context['user']['role'] ?? '');
    if (!in_array($role, ['admin', 'barber'], true)) {
        nvidiaTestHtml('Teste Bria', '<h1>Acesso negado</h1><p>Apenas administrador ou barbeiro pode acessar este teste.</p>');
    }

    $message = '';
    $resultImage = '';
    $styleCatalog = [
        'Cortes clássicos e sociais' => ['Corte social', 'Corte na tesoura', 'Corte clássico penteado para trás', 'Corte executivo', 'Corte lateral com risca', 'Corte militar', 'Corte americano', 'Corte Caesar', 'Corte Ivy League', 'Corte Princeton', 'Corte flat top'],
        'Degradês e cortes modernos' => ['Degradê baixo (low fade)', 'Degradê médio (mid fade)', 'Degradê alto (high fade)', 'Skin fade / degradê na navalha', 'Taper fade', 'Burst fade', 'Drop fade', 'Temple fade', 'Shadow fade', 'Mullet moderno', 'Wolf cut masculino', 'French crop', 'Textured crop', 'Crew cut', 'Undercut', 'Pompadour', 'Quiff', 'Topete texturizado', 'Corte surfista', 'Corte black power', 'Corte afro com degradê', 'Corte com twists', 'Corte com tranças'],
        'Barbas e bigodes' => ['Barba cheia curta', 'Barba cheia média', 'Barba cheia longa', 'Barba desenhada', 'Barba degradê', 'Barba lenhador', 'Barba boxed', 'Barba balbo', 'Barba ducktail', 'Barba van dyke', 'Barba royale', 'Barba anchor', 'Barba por fazer / stubble', 'Barba cerrada', 'Cavanhaque', 'Cavanhaque circular', 'Barba sem bigode', 'Bigode chevron', 'Bigode handlebar', 'Bigode inglês', 'Bigode lápis', 'Bigode walrus', 'Barba com pigmentação'],
        'Sobrancelhas' => ['Sobrancelha natural limpa', 'Sobrancelha masculina marcada', 'Sobrancelha com risquinho', 'Sobrancelha com dois riscos', 'Sobrancelha alinhada na navalha', 'Sobrancelha degradê suave', 'Sobrancelha arqueada discreta']
    ];
    $hairStyles = array_merge($styleCatalog['Cortes clássicos e sociais'], $styleCatalog['Degradês e cortes modernos']);
    $beardStyles = $styleCatalog['Barbas e bigodes'];
    $browStyles = $styleCatalog['Sobrancelhas'];
    // A API recebe uma descrição visual, não apenas o nome comercial do corte.
    // Isso evita que estilos diferentes acabem produzindo sempre o mesmo resultado.
    $styleProfiles = [
        'Corte social' => 'classic short business haircut, neat sides and a natural medium-length top combed softly to the side',
        'Corte na tesoura' => 'scissor-cut haircut with natural tapered sides, soft layering and a medium textured top; no clipper fade',
        'Corte clássico penteado para trás' => 'classic medium top brushed backward with a subtle natural side shape, tapered sides and no exaggerated shine',
        'Corte executivo' => 'conservative executive haircut, short tidy sides, clean natural part and moderate side-swept top',
        'Corte lateral com risca' => 'clean side-part haircut with a subtle realistic part line, tapered sides and controlled side-swept top',
        'Corte militar' => 'short military crew cut, very short even sides and a slightly longer but low-profile top',
        'Corte americano' => 'classic American taper haircut with gradually shortened sides and a natural textured top, not a high skin fade',
        'Corte Caesar' => 'short Caesar haircut with a compact textured top and a restrained short forward fringe',
        'Corte Ivy League' => 'Ivy League haircut with short tapered sides and a refined longer top naturally swept to the side',
        'Corte Princeton' => 'Princeton haircut with neatly tapered sides and a moderate classic top with a soft side part',
        'Corte flat top' => 'structured flat-top haircut with a level short top and clean tapered sides, keeping realistic proportions',
        'Degradê baixo (low fade)' => 'low fade beginning just above the ears, smoothly blended into a modest textured top; preserve the original hairline',
        'Degradê médio (mid fade)' => 'medium fade starting around the temples, smoothly blended sides and a natural moderate textured top',
        'Degradê alto (high fade)' => 'high fade on the upper sides with a clearly shorter perimeter and a natural controlled top; do not alter forehead or face',
        'Skin fade / degradê na navalha' => 'very close skin fade only on the lower sides and nape, clean gradual transition and a natural top',
        'Taper fade' => 'subtle taper fade only around temples, sideburns and nape, leaving most side volume and the original top intact',
        'Burst fade' => 'small curved burst fade around the ears, with the back and top left natural and proportional',
        'Drop fade' => 'drop fade that curves naturally behind the ears and drops toward the nape, with a moderate textured top',
        'Temple fade' => 'restrained temple fade around the temples and sideburns only, preserving side volume and top length',
        'Shadow fade' => 'soft shadow fade with visible dark stubble at the shortest area, never a completely bald transition',
        'Mullet moderno' => 'modern subtle mullet with textured medium top, shorter sides and a modest longer back; no exaggerated length',
        'Wolf cut masculino' => 'moderate layered wolf cut with natural texture and soft layers, preserving believable volume',
        'French crop' => 'short French crop with textured top and a small natural forward fringe, tapered sides',
        'Textured crop' => 'short textured crop with separated natural strands, low controlled volume and gently tapered sides',
        'Crew cut' => 'classic crew cut, short tapered sides and a slightly longer top following the original head shape',
        'Undercut' => 'moderate undercut with distinct but natural shorter sides and a longer top, without changing the face or forehead',
        'Pompadour' => 'moderate classic pompadour with controlled swept-back volume, natural strands and no oversized silhouette',
        'Quiff' => 'subtle quiff with a lightly lifted textured front and tapered sides, realistic low-to-medium volume',
        'Topete texturizado' => 'textured top with a modest lifted front, separated strands and natural matte volume',
        'Corte surfista' => 'medium relaxed surfer haircut with soft natural layers and gentle movement, not excessive length',
        'Corte black power' => 'natural rounded afro shape with realistic tight coils and controlled volume following the original head proportions',
        'Corte afro com degradê' => 'natural coiled afro top with a low clean fade on the sides, maintaining realistic curl density',
        'Corte com twists' => 'short-to-medium natural twists with clearly separated strands and restrained volume',
        'Corte com tranças' => 'neat natural braids close to the scalp with realistic spacing and a modest hairline, no face changes',
        'Barba cheia curta' => 'short full beard with even natural density, clean but soft cheek line and neatly trimmed lower edge',
        'Barba cheia média' => 'medium full beard with realistic graduated length, natural cheek transition and a controlled neckline',
        'Barba cheia longa' => 'long full beard with believable layered length and natural density, without enlarging the jaw or changing the chin',
        'Barba desenhada' => 'precisely shaped short beard with a clean natural cheek line and neckline, preserving the original jaw contour',
        'Barba degradê' => 'beard fade from short sideburns into fuller chin and jaw, with a soft realistic transition',
        'Barba lenhador' => 'full lumberjack beard with moderately longer chin and jaw hair, natural edges and controlled volume',
        'Barba boxed' => 'short boxed beard with defined but realistic cheek and neckline edges, keeping the original face proportions',
        'Barba balbo' => 'Balbo beard: separated moustache and shaped chin beard with clean restrained edges, no full cheek coverage',
        'Barba ducktail' => 'medium beard fuller and gently tapered toward the chin in a subtle ducktail shape',
        'Barba van dyke' => 'Van Dyke: separate pointed moustache and goatee with clean small contours, cheeks mostly natural',
        'Barba royale' => 'Royale beard with a connected moustache and rounded goatee, cheeks lightly groomed and natural',
        'Barba anchor' => 'small anchor beard with defined chin and moustache connection, leaving most cheeks natural',
        'Barba por fazer / stubble' => 'very short realistic stubble with irregular individual hairs and minimal density, not a painted shadow',
        'Barba cerrada' => 'dense short five-o-clock shadow with subtle natural variation, preserving cheeks and jaw shape',
        'Cavanhaque' => 'compact goatee on the chin with a natural moustache, cheeks left clean and face proportions unchanged',
        'Cavanhaque circular' => 'small circular beard connecting moustache and chin around the mouth, with restrained natural edges',
        'Barba sem bigode' => 'short beard on chin and jaw with the moustache area clean and natural, no alteration to lips or mouth',
        'Bigode chevron' => 'full chevron moustache with natural downward shape over the upper lip, moderate thickness',
        'Bigode handlebar' => 'moderate handlebar moustache with gently curled ends, realistic strands and no oversized width',
        'Bigode inglês' => 'slender English moustache with subtly lifted tapered ends, leaving cheeks and chin natural',
        'Bigode lápis' => 'very thin precise pencil moustache following the upper-lip line, without touching the lips',
        'Bigode walrus' => 'full natural walrus moustache with controlled length and realistic strands, not covering the whole mouth',
        'Barba com pigmentação' => 'subtle natural-looking beard enhancement with restrained pigment variation, never a solid painted color',
        'Sobrancelha natural limpa' => 'natural eyebrow cleanup, remove only stray hairs and keep original thickness, arch and spacing',
        'Sobrancelha masculina marcada' => 'slightly more defined masculine eyebrow with natural thickness and a restrained clean lower edge',
        'Sobrancelha com risquinho' => 'one narrow realistic eyebrow slit, preserving the original brow shape and avoiding the eyelid',
        'Sobrancelha com dois riscos' => 'two narrow realistic eyebrow slits, preserving the original brow shape and avoiding the eyelid',
        'Sobrancelha alinhada na navalha' => 'clean razor-aligned eyebrow edges with minimal trimming, keeping the original arch and density',
        'Sobrancelha degradê suave' => 'soft eyebrow gradient from lighter inner corner to slightly defined outer section, natural hair texture',
        'Sobrancelha arqueada discreta' => 'subtle modest eyebrow arch with only a small lift, preserving original thickness and eye distance',
    ];
    $selectStyles = static function (string $name, string $label, array $styles): string {
        $html = '<label for="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</label><select id="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"><option value="">Não alterar</option>';
        foreach ($styles as $style) {
            $safe = htmlspecialchars($style, ENT_QUOTES, 'UTF-8');
            $html .= '<option value="' . $safe . '">' . $safe . '</option>';
        }
        return $html . '</select>';
    };
    $styleHtml = $selectStyles('hair_style', 'Cabelo — escolha o corte', $hairStyles)
        . $selectStyles('beard_style', 'Barba e bigode — escolha o estilo', $beardStyles)
        . $selectStyles('brow_style', 'Sobrancelha — escolha o estilo', $browStyles);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($_POST['action'] ?? '') !== 'login') {
        $configPath = __DIR__ . '/bria.local.php';
        $bria = is_file($configPath) ? require $configPath : [];
        $apiToken = trim((string)($bria['api_token'] ?? ''));
        $endpoint = trim((string)($bria['endpoint'] ?? 'https://engine.prod.bria-api.com/v2/image/edit'));
        $file = null;
        foreach (['image_camera', 'image_file'] as $uploadKey) {
            $candidate = $_FILES[$uploadKey] ?? null;
            if (is_array($candidate) && (int)($candidate['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $file = $candidate;
                break;
            }
        }
        $instruction = trim((string)($_POST['prompt'] ?? ''));
        $selectedStyles = array_values(array_filter([
            trim((string)($_POST['hair_style'] ?? '')),
            trim((string)($_POST['beard_style'] ?? '')),
            trim((string)($_POST['brow_style'] ?? '')),
        ], static fn(string $style): bool => $style !== ''));
        $selectedStyle = implode(' + ', $selectedStyles);
        $selectedStyleDetails = implode(' Also apply this precise visual profile: ', array_map(
            static fn(string $style): string => $styleProfiles[$style] ?? $style,
            $selectedStyles
        ));
        // Mesmo prompt-base do visagismo principal/OpenAI; a única extensão é
        // permitir sobrancelhas, pois este teste também possui essa seleção.
        $conservativeInstruction = 'Edit this exact reference photo of a real adult client. Preserve identity, facial features, skin tone, face shape, pose, camera angle, lighting, clothing and background exactly. Change only the hairstyle and, if requested, the beard or eyebrows, creating one realistic barbershop simulation. Do not beautify, age, gender-swap, reshape the face, add people, text, logos or accessories. Apply only the requested style inside the corresponding white mask: ' . ($selectedStyle !== '' ? $selectedStyle : 'natural barbershop refinement') . '. Face shape context: unknown. Hair texture: unknown. Current length: unknown. Make the result photorealistic and suitable for showing the client before a haircut. Keep the original framing, aspect ratio, image dimensions and head position; do not crop, zoom, rotate, stretch or recompose the photo. Never change black unmasked pixels.';
        $featureInstructions = [];
        if (array_filter($selectedStyles, static function (string $style): bool {
            $value = function_exists('mb_strtolower') ? mb_strtolower($style, 'UTF-8') : strtolower($style);
            return str_contains($value, 'sobrancelha');
        })) {
            $featureInstructions[] = 'EYEBROW EDIT IS REQUIRED AND MUST BE VISIBLE: clearly change the eyebrow hairs according to the selected style inside the two white eyebrow mask regions. For a marked brow make it visibly cleaner and more defined; for an arch change the arch; for a slit add the requested narrow slit; for natural cleanup remove stray hairs. Keep both eyes, eyelids, nose and forehead structure unchanged. Do not leave the eyebrows identical to the input.';
        }
        if (array_filter($selectedStyles, static fn(string $style): bool => preg_match('/barba|bigode|cavanhaque|stubble|pigmentação/i', $style) === 1)) {
            $featureInstructions[] = 'BEARD EDIT IS REQUIRED: visibly apply the selected beard or moustache style inside the lower-face mask. Keep the lips and facial structure unchanged, but do not leave the facial hair identical to the input.';
        }
        if (array_filter($selectedStyles, static fn(string $style): bool => !preg_match('/barba|bigode|cavanhaque|stubble|pigmentação|sobrancelha/i', $style))) {
            $featureInstructions[] = 'HAIR EDIT IS REQUIRED: visibly apply the selected haircut inside the scalp mask while preserving the original forehead and face.';
        }
        $featureInstruction = implode(' ', $featureInstructions);
        if ($selectedStyle !== '') {
            $instruction = $featureInstruction . ' Apply only these selected changes in the same original photo: ' . $selectedStyle . '. Precise visual profiles: ' . $selectedStyleDetails . '. Make the difference modest and believable, not dramatic. ' . $instruction;
        }
        if ($apiToken === '' || !is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $message = '<p class="err">Bria não configurada ou foto inválida.</p>';
        } elseif ((int)($file['size'] ?? 0) > 5242880) {
            $message = '<p class="err">A foto precisa ter no máximo 5 MB.</p>';
        } else {
            $binary = file_get_contents((string)$file['tmp_name']);
            $mime = function_exists('mime_content_type') ? (string)mime_content_type((string)$file['tmp_name']) : 'image/jpeg';
            if (!is_string($binary) || !str_starts_with($mime, 'image/')) {
                $message = '<p class="err">Envie uma imagem válida.</p>';
            } else {
                $instruction = $conservativeInstruction . ' ' . ($instruction !== '' ? $instruction : 'Make only a modest, natural refinement suitable for a barbershop preview.');
                try {
                    [$prepared, $preparedMime] = nvidiaTestPrepareImage($binary, (string)$file['tmp_name']);
                    $source = @imagecreatefromstring($prepared);
                    if ($source === false) {
                        throw new RuntimeException('Não foi possível preparar a foto.');
                    }
                    $width = imagesx($source);
                    $height = imagesy($source);
                    imagedestroy($source);
                    $maskBinary = briaTestMask($width, $height, $selectedStyles);
                    $payload = [
                        'images' => ['data:' . $preparedMime . ';base64,' . base64_encode($prepared)],
                        'mask' => 'data:image/png;base64,' . base64_encode($maskBinary),
                        'instruction' => $instruction,
                        'sync' => true,
                        'output_type' => 'jpeg',
                        'prompt_content_moderation' => true,
                        'visual_input_content_moderation' => true,
                        'visual_output_content_moderation' => true,
                    ];
                    $ch = curl_init($endpoint);
                    if ($ch === false) {
                        throw new RuntimeException('Não foi possível preparar a chamada Bria.');
                    }
                    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 8000, CURLOPT_TIMEOUT_MS => 180000, CURLOPT_NOSIGNAL => true, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'api_token: ' . $apiToken], CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES)]);
                    $response = curl_exec($ch);
                    $curlError = curl_error($ch);
                    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    $decoded = is_string($response) ? json_decode($response, true) : null;
                    $imageUrl = is_array($decoded) ? (string)($decoded['result']['image_url'] ?? '') : '';
                    $resultBinary = $imageUrl !== '' ? briaTestDownload($imageUrl) : '';
                    if ($resultBinary !== '') {
                        $resultBinary = briaTestPreserveUnmasked($prepared, $resultBinary, $maskBinary);
                        $resultImage = base64_encode($resultBinary);
                        $message = '<p class="ok">Bria respondeu com uma edição mascarada. O rosto fora da máscara foi preservado pelo endpoint.</p>';
                    } else {
                        $detail = '';
                        if (is_array($decoded)) {
                            $errorData = $decoded['error'] ?? null;
                            if (is_array($errorData)) {
                                $detail = (string)($errorData['message'] ?? $errorData['details'] ?? $errorData['code'] ?? '');
                            }
                        }
                        $detail = htmlspecialchars(substr(str_replace(["\r", "\n"], ' ', $detail), 0, 300), ENT_QUOTES, 'UTF-8');
                        $transport = $curlError !== '' ? ': conexão: ' . htmlspecialchars(substr(str_replace(["\r", "\n"], ' ', $curlError), 0, 220), ENT_QUOTES, 'UTF-8') : '';
                        $message = '<p class="err">Bria não gerou a edição. HTTP ' . $httpCode . ($detail !== '' ? ': ' . $detail : '') . $transport . '</p>';
                    }
                } catch (Throwable $error) {
                    $message = '<p class="err">Erro no teste Bria: ' . htmlspecialchars(substr($error->getMessage(), 0, 300), ENT_QUOTES, 'UTF-8') . '</p>';
                }
            }
        }
    }

    $faceShapeHtml = '<div class="field"><label for="face_shape">Formato do rosto</label><select id="face_shape" name="face_shape"><option value="unknown">Formato do rosto (opcional)</option><option value="oval">Oval</option><option value="round">Redondo</option><option value="square">Quadrado</option><option value="long">Alongado</option><option value="heart">Coração</option></select></div>';
    $textureHtml = '<div class="field"><label for="texture">Textura do cabelo</label><select id="texture" name="texture"><option value="unknown">Textura do cabelo</option><option value="straight">Liso</option><option value="wavy">Ondulado</option><option value="curly">Cacheado</option><option value="coily">Crespo</option></select></div>';
    $lengthHtml = '<div class="field"><label for="length">Comprimento atual</label><select id="length" name="length"><option value="unknown">Comprimento atual</option><option value="short">Curto</option><option value="medium">Médio</option><option value="long">Longo</option></select></div>';
    $body = '<form method="post" id="nvidia-test-form" enctype="multipart/form-data"><input type="hidden" name="action" value="generate"><div class="page-intro"><div><div class="eyebrow">Consultor de visagismo</div><h2>Visagismo</h2><p>Envie uma foto autorizada para simular o corte escolhido. A foto é usada somente durante esta geração e não é salva no sistema.</p></div></div><section class="card form-card visagismo-card"><h3>Foto e preferências</h3><p>Use a câmera do celular ou escolha uma foto. Evite documentos e outras pessoas no enquadramento.</p><div class="visagismo-upload"><div class="visagismo-photo-actions"><div class="field"><label for="open-camera">Tirar foto com a câmera</label><button class="button secondary" type="button" id="open-camera">Abrir câmera</button><input id="image_camera" name="image_camera" type="file" accept="image/*" capture="environment" hidden><div id="camera-panel" hidden><video id="camera-video" autoplay playsinline muted></video><button class="button secondary" type="button" id="take-photo">Tirar foto</button><button class="button secondary" type="button" id="switch-camera">Virar câmera</button><button class="button secondary" type="button" id="close-camera">Fechar câmera</button></div></div><div class="field"><label for="image_file">Escolher foto da galeria</label><input id="image_file" name="image_file" type="file" accept="image/jpeg,image/png,image/webp"></div><div class="field-hint" id="file-status">Nenhuma foto selecionada.</div></div><div class="visagismo-preview" id="preview-panel" hidden><img id="preview-image" alt="Foto original do cliente"><p>A foto original fica somente nesta tela até você sair.</p></div></div><div class="checkbox-field visagismo-consent"><input id="consent" name="consent" type="checkbox"><label for="consent">O cliente autorizou o uso da imagem para esta simulação.</label></div><div class="form-grid three">' . $faceShapeHtml . $textureHtml . $lengthHtml . '</div><div class="form-grid"><div class="field"><label for="hair_style">Cabelo — escolha o corte</label>' . $selectStyles('hair_style', '', $hairStyles) . '</div><div class="field"><label for="beard_style">Barba e bigode — escolha o estilo</label>' . $selectStyles('beard_style', '', $beardStyles) . '</div><div class="field"><label for="brow_style">Sobrancelha — escolha o estilo</label>' . $selectStyles('brow_style', '', $browStyles) . '</div></div><div class="field" style="margin-top:16px"><label for="prompt">Instrução complementar</label><textarea id="prompt" name="prompt" rows="4">Altere somente o cabelo, a barba ou a sobrancelha dentro da máscara. Preserve exatamente a mesma pessoa, o mesmo rosto, olhos, nariz, boca, pele, idade, expressão, pose, roupa, iluminação e fundo. Faça uma simulação realista de barbearia e não redesenhe nenhuma área fora da máscara.</textarea></div><div class="form-actions"><button class="button" type="submit">Gerar Antes e Depois</button><p id="nvidia-submit-status" class="form-message" aria-live="polite">' . strip_tags($message) . '</p></div></section></form>' . ($resultImage !== '' ? '<section class="visagismo-results"><h3>Comparação visual</h3><p class="section-description">Resultado da simulação Bria.</p><div class="visagismo-comparison"><figure><img class="result-image" src="data:image/jpeg;base64,' . htmlspecialchars($resultImage, ENT_QUOTES, 'UTF-8') . '" alt="Resultado da simulação Bria"><figcaption>Depois — simulação Bria</figcaption></figure></div><a id="download-result" class="download-button" href="data:image/jpeg;base64,' . htmlspecialchars($resultImage, ENT_QUOTES, 'UTF-8') . '" download="resultado-visagismo-bria.jpg">Salvar imagem no aparelho</a></section>' : '');
    $body = nvidiaTestAppShell($body, $context);
    nvidiaTestHtml('Teste Bria', $body);
} catch (Throwable $error) {
    nvidiaTestHtml('Teste Bria', '<h1>Teste Bria</h1><p class="err">Não foi possível abrir o teste. Tente entrar novamente.</p>');
}
