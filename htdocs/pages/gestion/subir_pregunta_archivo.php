<?php
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');
header('Content-Type: application/json; charset=utf-8');

function salir(int $codigo, array $datos): void { http_response_code($codigo); echo json_encode($datos); exit; }

$token = $_POST['csrf_token'] ?? '';
if (!is_string($token) || empty($_SESSION['csrf_gestion']) || !hash_equals($_SESSION['csrf_gestion'], $token)) {
    salir(400, ['error' => 'La sesión expiró. Recarga la página.']);
}

$tipo = (string) ($_POST['tipo'] ?? '');
$nombreOriginal = (string) ($_POST['nombre'] ?? '');
$contenido = base64_decode((string) ($_POST['datos'] ?? ''), true);
if ($contenido === false || $contenido === '') {
    salir(400, ['error' => 'No se pudo recibir el archivo.']);
}
$tam = strlen($contenido);
$ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
$raiz = __DIR__ . '/../../public/assets/';

if ($tipo === 'imagen') {
    $mimes = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp'];
    $limite = 3 * 1024 * 1024;
    $dir = $raiz . 'img/preguntas/';
} elseif ($tipo === 'audio') {
    $mimes = ['mp3'=>['audio/mpeg','audio/mp3','audio/x-mpeg'],'wav'=>['audio/wav','audio/x-wav','audio/wave','audio/vnd.wave'],
              'ogg'=>['audio/ogg','application/ogg','video/ogg'],'m4a'=>['audio/mp4','audio/x-m4a','audio/m4a','video/mp4']];
    $limite = 4 * 1024 * 1024;
    $dir = $raiz . 'audio/preguntas/';
} else {
    salir(400, ['error' => 'Tipo de archivo no válido.']);
}
if (!isset($mimes[$ext]) || $tam > $limite) {
    salir(400, ['error' => $tipo === 'imagen'
        ? 'La imagen debe ser JPG, PNG, GIF o WebP y no superar 3 MB.'
        : 'El audio debe ser MP3, WAV, OGG o M4A y no superar 4 MB.']);
}

if (!is_dir($dir) && !mkdir($dir, 0755, true)) salir(500, ['error' => 'No se pudo preparar el almacenamiento.']);
$nombre = bin2hex(random_bytes(16)) . '.' . $ext;
$destino = $dir . $nombre;
if (file_put_contents($destino, $contenido) === false) salir(500, ['error' => 'No se pudo guardar el archivo.']);

// Se valida el contenido real ya guardado; si no corresponde, se borra.
if ($tipo === 'imagen') {
    $info = @getimagesize($destino);
    $valido = $info && $info['mime'] === $mimes[$ext];
} else {
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($destino);
    $valido = is_string($mime) && in_array($mime, $mimes[$ext], true);
}
if (!$valido) {
    @unlink($destino);
    salir(400, ['error' => 'El contenido del archivo no corresponde al formato indicado.']);
}
echo json_encode(['nombre' => $nombre]);