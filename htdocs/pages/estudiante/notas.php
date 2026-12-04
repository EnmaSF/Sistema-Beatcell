<?php

declare(strict_types=1);
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
$sesionUsuario = AuthMiddleware::requireRole(['Estudiante'], '../auth/login.php');

header('Cache-Control: no-store');

require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Services/NotasService.php';
require_once __DIR__ . '/../../src/Support/NotasVista.php';

$errorNotas = '';
$cursosNotas = [];
$resumen = ['promedio' => null, 'cursos' => 0, 'actividades' => 0];
try {
    $dbNotas = (new Database())->connect();
    $servicioNotas = new NotasService($dbNotas);
    // Solo se consultan las notas del estudiante que inició sesión.
    $cursosNotas = $servicioNotas->obtenerNotasEstudiante((int) $sesionUsuario['id_usuario']);
    $resumen = $servicioNotas->resumen($cursosNotas);
} catch (Throwable $e) {
    error_log('BeatCell - notas estudiante: ' . $e->getMessage());
    http_response_code(503);
    $errorNotas = 'No se pudieron cargar tus notas en este momento.';
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mis notas | BeatCell</title>
    <link rel="stylesheet" href="../../public/assets/css/notas.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/notas.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/mensajes.css">
</head>
<body class="pagina-notas">
<?php require __DIR__ . '/_navegacion.php'; ?>
<main class="contenedor-notas">
    <header class="notas-encabezado">
        <div>
            <p class="notas-etiqueta">TU RENDIMIENTO ACADÉMICO</p>
            <h1>Mis notas</h1>
            <p>Consulta tus calificaciones por curso, módulo, tema y actividad.</p>
        </div>
        <div class="notas-escala"><strong>0–20</strong><span>Escala de calificación</span></div>
    </header>

    <?php if ($errorNotas !== ''): ?>
        <div class="notas-alerta" role="alert"><?= e($errorNotas) ?></div>
    <?php elseif ($cursosNotas === []): ?>
        <section class="notas-vacio"><h2>Aún no tienes cursos disponibles</h2><p>Cuando tengas acceso a cursos, sus calificaciones aparecerán aquí.</p></section>
    <?php else: ?>
        <section class="notas-resumen" aria-label="Resumen de notas">
            <div><strong><?= e($resumen['promedio'] === null ? '—' : number_format($resumen['promedio'], 2)) ?></strong><span>Promedio general</span></div>
            <div><strong><?= (int) $resumen['cursos'] ?></strong><span>Cursos</span></div>
            <div><strong><?= (int) $resumen['actividades'] ?></strong><span>Actividades calificadas</span></div>
        </section>
        <?php NotasVista::arbol($cursosNotas, ['enlaces_actividad' => true]); ?>
    <?php endif; ?>
</main>
<script src="../../public/assets/js/mensajes.js" defer></script>
</body>
</html>