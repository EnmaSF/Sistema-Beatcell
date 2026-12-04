<?php

declare(strict_types=1);
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
$sesionUsuario = AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');

require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Services/NotasService.php';
require_once __DIR__ . '/../../src/Support/NotasVista.php';

const NOTAS_POR_PAGINA = 15;

$busqueda = trim((string) ($_GET['q'] ?? ''));
$pagina = max(1, (int) ($_GET['p'] ?? 1));
$idEstudiante = filter_input(INPUT_GET, 'estudiante', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$estudiantes = [];
$total = 0;
$estudianteSeleccionado = null;
$cursosNotas = [];
$resumen = ['promedio' => null, 'cursos' => 0, 'actividades' => 0];
$errorNotas = '';

try {
    $dbNotas = (new Database())->connect();
    $servicioNotas = new NotasService($dbNotas);

    if ($idEstudiante !== false && $idEstudiante !== null) {
        $estudianteSeleccionado = $servicioNotas->obtenerEstudiante($idEstudiante);

        if ($estudianteSeleccionado === null) {
            $errorNotas = 'El estudiante seleccionado no existe.';
        } else {
            $cursosNotas = $servicioNotas->obtenerNotasEstudiante($idEstudiante, false);
            $resumen = $servicioNotas->resumen($cursosNotas);
        }
    }

    if ($estudianteSeleccionado === null) {
        [$estudiantes, $total] = $servicioNotas->buscarEstudiantes($busqueda, NOTAS_POR_PAGINA, ($pagina - 1) * NOTAS_POR_PAGINA);
    }
} catch (Throwable $e) {
    error_log('BeatCell - notas gestion: ' . $e->getMessage());
    $errorNotas = 'No se pudieron cargar las notas.';
}

$paginas = max(1, (int) ceil($total / NOTAS_POR_PAGINA));
$enlaceLista = static fn(int $p): string => 'notas.php?' . http_build_query(['q' => $busqueda, 'p' => $p]);
$paginaActiva = 'notas.php';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notas de estudiantes | BeatCell</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/mensajes.css">
    <link rel="stylesheet" href="../../public/assets/css/gestion.css">
    <link rel="stylesheet" href="../../public/assets/css/notas.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/notas.css') ?>">
</head>
<body class="bg-light kh-body kh-gestion-body kh-progreso">
<?php require __DIR__ . '/_menu_gestion.php'; ?>
<header class="kh-topbar">
    <div class="kh-topbar-inner">
        <div class="kh-titulo-bloque">
            <h1 class="kh-titulo"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i> Notas de estudiantes</h1>
            <p class="kh-topbar-subtitulo">Notas por curso, módulo, tema y actividad de cada estudiante.</p>
        </div>
    </div>
</header>

<main class="container py-4 kh-gestion-main">
    <?php if ($errorNotas !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= e($errorNotas) ?></div>
    <?php endif; ?>

    <?php if ($estudianteSeleccionado !== null): ?>
        <?php $inicialesEst = strtoupper(mb_substr((string) $estudianteSeleccionado['nombres'], 0, 1) . mb_substr((string) $estudianteSeleccionado['apellidos'], 0, 1)); ?>
        <a class="btn btn-link px-0 mb-3" href="<?= e($enlaceLista($pagina)) ?>">&larr; Volver a estudiantes</a>
        <div class="notas-gestion">

        <section class="cab-estudiante" aria-label="Estudiante">
            <span class="avatar-est" aria-hidden="true"><?= e($inicialesEst) ?></span>
            <div>
                <h2><?= e($estudianteSeleccionado['apellidos'] . ', ' . $estudianteSeleccionado['nombres']) ?>
                    <?php if ($estudianteSeleccionado['estado'] !== 'Activo'): ?><span class="badge text-bg-secondary"><?= e($estudianteSeleccionado['estado']) ?></span><?php endif; ?>
                </h2>
                <p><?= e($estudianteSeleccionado['correo']) ?> · DNI <?= e($estudianteSeleccionado['dni']) ?> · Código <?= e($estudianteSeleccionado['codigo']) ?></p>
            </div>
            <div class="cifras">
                <div><strong><?= e($resumen['promedio'] === null ? '—' : number_format($resumen['promedio'], 2)) ?></strong><span>Promedio general</span></div>
                <div><strong><?= (int) $resumen['cursos'] ?></strong><span>Cursos</span></div>
                <div><strong><?= (int) $resumen['actividades'] ?></strong><span>Actividades calificadas</span></div>
            </div>
        </section>

        <?php if ($cursosNotas === []): ?>
            <div class="alert alert-info">Este estudiante todavía no tiene cursos activos.</div>
        <?php else: ?>
            <?php NotasVista::arbol($cursosNotas); ?>
        <?php endif; ?>
        </div>

    <?php elseif ($errorNotas === ''): ?>
        <section class="card shadow-sm kh-panel">
            <div class="table-responsive">
                <form class="row g-2 p-3" method="get" action="notas.php" role="search">
                    <div class="<?= $busqueda !== '' ? 'col-sm-7' : 'col-sm-9' ?>">
                        <label class="visually-hidden" for="buscar-estudiante">Buscar estudiante</label>
                        <input class="form-control" id="buscar-estudiante" name="q" type="search" value="<?= e($busqueda) ?>"
                               placeholder="Buscar por nombre, correo, DNI o código">
                    </div>
                    <div class="col-sm-3 d-grid"><button class="btn btn-primary" type="submit">Buscar</button></div>
                    <?php if ($busqueda !== ''): ?>
                        <div class="col-sm-2 d-grid"><a class="btn btn-outline-secondary" href="notas.php">Limpiar</a></div>
                    <?php endif; ?>
                </form>

                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>Estudiante</th>
                        <th>Código</th>
                        <th>DNI</th>
                        <th>Estado</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($estudiantes as $est): ?>
                        <?php $verNotas = 'notas.php?' . http_build_query(['estudiante' => (int) $est['id_usuario'], 'q' => $busqueda, 'p' => $pagina]); ?>
                        <tr style="cursor:pointer" onclick="location.href=<?= e(json_encode($verNotas, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
                            <td><?= e($est['nombres'] . ' ' . $est['apellidos']) ?><div class="small text-muted"><?= e($est['correo']) ?></div></td>
                            <td><?= e($est['codigo']) ?></td>
                            <td><?= e($est['dni']) ?></td>
                            <td><span class="badge <?= $est['estado'] === 'Activo' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($est['estado']) ?></span></td>
                            <td><a class="btn btn-sm btn-outline-primary text-nowrap" href="<?= e($verNotas) ?>">Ver notas</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ($estudiantes === []): ?>
                    <p class="p-3 mb-0 text-muted"><?= $busqueda !== '' ? 'No se encontraron estudiantes.' : 'Todavía no hay estudiantes registrados.' ?></p>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($paginas > 1): ?>
            <nav class="d-flex justify-content-between align-items-center mt-3" aria-label="Paginación">
                <span class="small text-muted"><?= $total ?> estudiantes · página <?= $pagina ?> de <?= $paginas ?></span>
                <div class="btn-group">
                    <a class="btn btn-outline-secondary btn-sm <?= $pagina <= 1 ? 'disabled' : '' ?>" href="<?= e($enlaceLista($pagina - 1)) ?>">Anterior</a>
                    <a class="btn btn-outline-secondary btn-sm <?= $pagina >= $paginas ? 'disabled' : '' ?>" href="<?= e($enlaceLista($pagina + 1)) ?>">Siguiente</a>
                </div>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>