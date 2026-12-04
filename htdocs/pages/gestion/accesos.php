<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../../src/Models/AccesoCursoModel.php';

// Docentes y administradores pueden gestionar el acceso a cursos.
$sesionUsuario = AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');

if (empty($_SESSION['csrf_gestion'])) {
    $_SESSION['csrf_gestion'] = bin2hex(random_bytes(32));
}

const POR_PAGINA = 20;

$mensaje = null;
$busqueda = trim((string) ($_REQUEST['q'] ?? ''));
$pagina = max(1, (int) ($_REQUEST['p'] ?? 1));
$cursos = $estudiantes = $bloqueosCursos = [];
$total = 0;

try {
    $modelo = new AccesoCursoModel();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf_gestion'], $token)) {
            throw new InvalidArgumentException('La sesión del formulario expiró. Recarga la página.');
        }

        $accion = (string) ($_POST['accion'] ?? '');
        $volver = 'accesos.php?' . http_build_query(['q' => $busqueda, 'p' => $pagina]);

        switch ($accion) {
            case 'guardar_bloqueos_cursos':
                $estados = $_POST['cursos'] ?? [];
                if (!is_array($estados)) {
                    throw new InvalidArgumentException('La lista de cursos no es válida.');
                }
                $modelo->guardarBloqueosCursos(
                    (int) ($_POST['id_usuario'] ?? 0),
                    $estados,
                    (int) $sesionUsuario['id_usuario']
                );
                header('Location: ' . $volver . '&ok=cursos_actualizados');
                exit;
        }
    }

    $cursos = $modelo->cursos();
    [$estudiantes, $total] = $modelo->estudiantes($busqueda, POR_PAGINA, ($pagina - 1) * POR_PAGINA);
    $bloqueosCursos = $modelo->bloqueosCursosDe(array_column($estudiantes, 'id_usuario'));

    $textos = [
        'cursos_actualizados' => 'Cambios de acceso a cursos guardados.',
    ];
    if (isset($_GET['ok'], $textos[$_GET['ok']])) {
        $mensaje = ['tipo' => 'success', 'texto' => $textos[$_GET['ok']]];
    }
} catch (InvalidArgumentException $e) {
    $mensaje = ['tipo' => 'danger', 'texto' => $e->getMessage()];
} catch (Throwable $e) {
    error_log('BeatCell - accesos: ' . $e->getMessage());
    $mensaje = ['tipo' => 'danger', 'texto' => 'No se pudo cargar la información. ¿Ejecutaste el archivo database/migracion_acceso_cursos.sql?'];
}

$paginas = max(1, (int) ceil($total / POR_PAGINA));
$enlacePagina = static fn(int $p): string => 'accesos.php?' . http_build_query(['q' => $busqueda, 'p' => $p]);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accesos a cursos - BeatCell</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../public/assets/css/mensajes.css">
    <link rel="stylesheet" href="../../public/assets/css/gestion.css">
</head>
<body class="bg-light kh-body kh-gestion-body">
<?php $paginaActiva = 'accesos.php'; require __DIR__ . '/_menu_gestion.php'; ?>
<header class="kh-topbar">
    <div class="kh-topbar-inner">
        <div class="kh-titulo-bloque">
            <h1 class="kh-titulo"><i class="bi bi-key-fill" aria-hidden="true"></i> Accesos a cursos</h1>
            <p class="kh-topbar-subtitulo">Consulta el acceso de cada estudiante y bloquea cursos específicos.</p>
        </div>
    </div>
</header>

<div class="container py-4 kh-gestion-main">

    <?php if ($mensaje): ?>
        <div class="alert alert-<?= e($mensaje['tipo']) ?>" role="alert"><?= e($mensaje['texto']) ?></div>
    <?php endif; ?>

    <!-- Alumnos -->
    <div class="card shadow-sm mb-4 kh-panel">
        <div class="card-header kh-panel-cabecera">
            <h2><i class="bi bi-people" aria-hidden="true"></i> Alumnos</h2>
        </div>
        <div class="card-body">
            <p class="text-muted small mb-3">
                Con el botón <strong>Cursos</strong> de cada alumno puedes consultar el acceso y bloquear o desbloquear cursos específicos.
                Los cambios quedan pendientes hasta pulsar <strong>Guardar cambios</strong> y no borran las calificaciones.
            </p>

            <form method="get" class="row g-2 mb-3">
                <div class="col-sm-8 col-md-6">
                    <input type="search" name="q" class="form-control" value="<?= e($busqueda) ?>"
                           placeholder="Buscar por nombre, correo, DNI o código">
                </div>
                <div class="col-auto"><button class="btn btn-primary"><i class="bi bi-search"></i> Buscar</button></div>
                <?php if ($busqueda !== ''): ?>
                    <div class="col-auto"><a class="btn btn-outline-secondary" href="accesos.php">Limpiar</a></div>
                <?php endif; ?>
            </form>

            <?php if (!$estudiantes): ?>
                <p class="text-muted mb-0">No se encontraron estudiantes.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th>Alumno</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($estudiantes as $est): ?>
                            <?php
                            $idU = (int) $est['id_usuario'];
                            $bloqCursos = $bloqueosCursos[$idU] ?? [];
                            $cursosBloqueados = count($bloqCursos);
                            $idCollapse = 'cursos-alumno-' . $idU;
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e($est['apellidos'] . ', ' . $est['nombres']) ?>
                                        <?php if (($est['estado'] ?? 'Activo') !== 'Activo'): ?>
                                            <span class="badge text-bg-secondary"><?= e($est['estado']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted"><?= e($est['correo']) ?> · DNI <?= e($est['dni']) ?></div>
                                    <button class="btn btn-link btn-sm p-0" type="button" data-bs-toggle="collapse"
                                            data-bs-target="#<?= e($idCollapse) ?>" aria-expanded="false" aria-controls="<?= e($idCollapse) ?>">
                                        <i class="bi bi-list-check"></i> Cursos
                                        <?php if ($cursosBloqueados > 0): ?>
                                            <span class="badge text-bg-danger"><?= $cursosBloqueados ?> curso(s) bloqueado(s)</span>
                                        <?php endif; ?>
                                    </button>
                                </td>
                            </tr>
                            <tr>
                                <td class="p-0 border-0">
                                    <div class="collapse" id="<?= e($idCollapse) ?>">
                                        <div class="bg-body-tertiary p-3">
                                            <?php
                                            $formCursosId = 'form-cursos-' . $idU;
                                            $buscadorCursosId = 'buscar-cursos-' . $idU;
                                            ?>
                                            <div class="d-flex flex-column flex-md-row gap-2 align-items-md-center mb-3">
                                                <div class="input-group flex-grow-1">
                                                    <label class="visually-hidden" for="<?= e($buscadorCursosId) ?>">Buscar cursos de <?= e($est['nombres']) ?></label>
                                                    <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                                                    <input type="search" id="<?= e($buscadorCursosId) ?>" class="form-control"
                                                           placeholder="Buscar curso por nombre" autocomplete="off" data-buscar-curso>
                                                </div>
                                                <div class="d-flex align-items-center justify-content-between gap-2">
                                                    <small class="text-muted text-nowrap" data-resumen-cambios aria-live="polite">Sin cambios pendientes</small>
                                                    <button type="submit" form="<?= e($formCursosId) ?>" name="accion" value="guardar_bloqueos_cursos"
                                                            class="btn btn-primary text-nowrap" data-guardar-cambios disabled>
                                                        <i class="bi bi-save" aria-hidden="true"></i> Guardar cambios
                                                    </button>
                                                </div>
                                            </div>

                                            <form method="post" id="<?= e($formCursosId) ?>" data-form-cursos>
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                                                <input type="hidden" name="id_usuario" value="<?= $idU ?>">
                                                <input type="hidden" name="q" value="<?= e($busqueda) ?>">
                                                <input type="hidden" name="p" value="<?= $pagina ?>">
                                                <ul class="list-group" data-lista-cursos>
                                                    <?php if ($cursos === []): ?>
                                                        <li class="list-group-item text-muted">No hay cursos registrados.</li>
                                                    <?php endif; ?>
                                                    <?php foreach ($cursos as $curso): ?>
                                                        <?php
                                                        $idC = (int) $curso['id_curso'];
                                                        $cursoBloq = isset($bloqCursos[$idC]);

                                                        if ($cursoBloq) {
                                                            $estadoCurso = 'Curso bloqueado';
                                                            $claseEstado = 'text-bg-danger';
                                                        } else {
                                                            $estadoCurso = 'Con acceso';
                                                            $claseEstado = 'text-bg-success';
                                                        }
                                                        $estadoBloqueo = $cursoBloq ? '1' : '0';
                                                        ?>
                                                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2"
                                                            data-curso-item data-nombre-curso="<?= e($curso['nombre']) ?>"
                                                            data-bloqueo-inicial="<?= $estadoBloqueo ?>">
                                                            <div class="d-flex align-items-center flex-wrap gap-2">
                                                                <span><?= e($curso['nombre']) ?></span>
                                                                <span class="badge <?= e($claseEstado) ?>" data-estado-curso><?= e($estadoCurso) ?></span>
                                                                <span class="badge text-bg-info d-none" data-cambio-pendiente hidden>Pendiente</span>
                                                            </div>
                                                            <div class="d-flex align-items-center gap-2">
                                                                <button type="button"
                                                                        class="btn btn-sm <?= $cursoBloq ? 'btn-outline-success' : 'btn-outline-danger' ?>"
                                                                        aria-pressed="<?= $cursoBloq ? 'true' : 'false' ?>" data-alternar-bloqueo>
                                                                    <i class="bi <?= $cursoBloq ? 'bi-unlock' : 'bi-lock' ?>" aria-hidden="true"></i>
                                                                    <?= $cursoBloq ? 'Desbloquear' : 'Bloquear' ?>
                                                                </button>
                                                                <input type="hidden" name="cursos[<?= $idC ?>]" value="<?= $estadoBloqueo ?>"
                                                                       data-estado-bloqueo>
                                                            </div>
                                                        </li>
                                                    <?php endforeach; ?>
                                                    <li class="list-group-item text-muted d-none" data-sin-resultados hidden>No hay cursos que coincidan con la búsqueda.</li>
                                                </ul>
                                            </form>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($paginas > 1): ?>
                    <nav class="d-flex justify-content-between align-items-center mt-3" aria-label="Paginación">
                        <span class="small text-muted"><?= $total ?> alumnos · página <?= $pagina ?> de <?= $paginas ?></span>
                        <div class="btn-group">
                            <a class="btn btn-outline-secondary btn-sm <?= $pagina <= 1 ? 'disabled' : '' ?>" href="<?= e($enlacePagina($pagina - 1)) ?>">Anterior</a>
                            <a class="btn btn-outline-secondary btn-sm <?= $pagina >= $paginas ? 'disabled' : '' ?>" href="<?= e($enlacePagina($pagina + 1)) ?>">Siguiente</a>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    (() => {
        const normalizar = (texto) => texto
            .toLocaleLowerCase('es')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();

        document.querySelectorAll('[data-buscar-curso]').forEach((buscador) => {
            const panel = buscador.closest('.collapse');
            const lista = panel?.querySelector('[data-lista-cursos]');
            if (!lista) return;

            const cursos = Array.from(lista.querySelectorAll('[data-curso-item]'));
            const sinResultados = lista.querySelector('[data-sin-resultados]');

            buscador.addEventListener('input', () => {
                const consulta = normalizar(buscador.value);
                let visibles = 0;

                cursos.forEach((curso) => {
                    const coincide = normalizar(curso.dataset.nombreCurso || '').includes(consulta);
                    curso.hidden = !coincide;
                    curso.classList.toggle('d-none', !coincide);
                    if (coincide) visibles++;
                });

                if (sinResultados) {
                    const mostrar = cursos.length > 0 && visibles === 0;
                    sinResultados.hidden = !mostrar;
                    sinResultados.classList.toggle('d-none', !mostrar);
                }
            });
        });

        document.querySelectorAll('[data-form-cursos]').forEach((formulario) => {
            const panel = formulario.closest('.bg-body-tertiary');
            const guardar = panel?.querySelector('[data-guardar-cambios]');
            const resumen = panel?.querySelector('[data-resumen-cambios]');
            const cursos = Array.from(formulario.querySelectorAll('[data-curso-item]'));

            const actualizarCurso = (curso) => {
                const estado = curso.querySelector('[data-estado-bloqueo]');
                const boton = curso.querySelector('[data-alternar-bloqueo]');
                const etiqueta = curso.querySelector('[data-estado-curso]');
                const pendiente = curso.querySelector('[data-cambio-pendiente]');
                const bloqueado = estado.value === '1';
                const modificado = estado.value !== curso.dataset.bloqueoInicial;

                boton.classList.toggle('btn-outline-success', bloqueado);
                boton.classList.toggle('btn-outline-danger', !bloqueado);
                boton.setAttribute('aria-pressed', bloqueado ? 'true' : 'false');
                boton.replaceChildren();

                const icono = document.createElement('i');
                icono.className = `bi ${bloqueado ? 'bi-unlock' : 'bi-lock'}`;
                icono.setAttribute('aria-hidden', 'true');
                boton.append(icono, document.createTextNode(bloqueado ? ' Desbloquear' : ' Bloquear'));

                let textoEstado;
                let claseEstado;
                if (bloqueado) {
                    textoEstado = 'Curso bloqueado';
                    claseEstado = 'text-bg-danger';
                } else {
                    textoEstado = 'Con acceso';
                    claseEstado = 'text-bg-success';
                }
                etiqueta.className = `badge ${claseEstado}`;
                etiqueta.textContent = textoEstado;
                pendiente.hidden = !modificado;
                pendiente.classList.toggle('d-none', !modificado);
            };

            cursos.forEach((curso) => {
                curso.querySelector('[data-alternar-bloqueo]').addEventListener('click', () => {
                    const estado = curso.querySelector('[data-estado-bloqueo]');
                    estado.value = estado.value === '1' ? '0' : '1';
                    actualizarCurso(curso);

                    const pendientes = cursos.filter((item) =>
                        item.querySelector('[data-estado-bloqueo]').value !== item.dataset.bloqueoInicial
                    ).length;
                    if (guardar) guardar.disabled = pendientes === 0;
                    if (resumen) {
                        resumen.textContent = pendientes === 0
                            ? 'Sin cambios pendientes'
                            : `${pendientes} curso(s) con cambios pendientes`;
                    }
                });
            });
        });
    })();
</script>
</body>
</html>
