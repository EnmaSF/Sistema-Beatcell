<?php
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';

require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Controllers/TemaController.php';
require_once __DIR__ . '/../../src/Controllers/ModuloController.php';
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';

AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');

if (empty($_SESSION['csrf_gestion'])) {
    $_SESSION['csrf_gestion'] = bin2hex(random_bytes(32));
}


$temaController = null;
$moduloController = null;
$modulos = [];
$temas = [];
$mensaje = null;
$datos = $_POST;
$temaEditar = null;

try {
    $db = (new Database())->connect();
    $temaController = new TemaController($db);
    $moduloController = new ModuloController();

    $modulos = $moduloController->listarTodos();
    $temas = $temaController->listarTodos();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf_gestion'], $token)) {
            throw new InvalidArgumentException('La sesión del formulario expiró. Recarga la página.');
        }

        $accion = $_POST['accion'] ?? '';
        $idTema = (int) ($_POST['id_tema'] ?? 0);

        if ($accion === 'crear') {
            $resultado = $temaController->crear($_POST);
            $mensaje = $resultado['success']
                ? ['tipo' => 'success', 'texto' => $resultado['mensaje']]
                : ['tipo' => 'danger', 'texto' => $resultado['mensaje']];
        } elseif ($accion === 'actualizar') {
            $resultado = $temaController->actualizar($idTema, $_POST);
            $mensaje = $resultado['success']
                ? ['tipo' => 'success', 'texto' => $resultado['mensaje']]
                : ['tipo' => 'danger', 'texto' => $resultado['mensaje']];
        } elseif ($accion === 'estado') {
            $resultado = $temaController->cambiarEstado($idTema, $_POST['estado'] ?? '');
            $mensaje = $resultado['success']
                ? ['tipo' => 'success', 'texto' => $resultado['mensaje']]
                : ['tipo' => 'danger', 'texto' => $resultado['mensaje']];
        }

        $modulos = $moduloController->listarTodos();
        $temas = $temaController->listarTodos();
    }

    $idEditar = (int) ($_GET['editar'] ?? 0);
    if ($idEditar > 0) {
        $temaEditar = $temaController->buscarPorId($idEditar);
        if (!$temaEditar) {
            throw new InvalidArgumentException('El tema no existe.');
        }
    }
} catch (InvalidArgumentException $e) {
    $mensaje = ['tipo' => 'danger', 'texto' => $e->getMessage()];
} catch (Throwable $e) {
    error_log('BeatCell - temas: ' . $e->getMessage());
    $mensaje = ['tipo' => 'danger', 'texto' => 'No se pudo cargar la gestión de temas.'];
}

$nombre = $datos['nombre'] ?? ($temaEditar['nombre'] ?? '');
$descripcion = $datos['descripcion'] ?? ($temaEditar['descripcion'] ?? '');
$material = $datos['material_apoyo'] ?? ($temaEditar['material_apoyo'] ?? '');
$orden = $datos['orden'] ?? ($temaEditar['orden'] ?? '');
$idModulo = (int) ($datos['id_modulo'] ?? ($temaEditar['id_modulo'] ?? 0));

$modulosPorCurso = [];
$cursosPorId = [];
foreach ($modulos as $modulo) {
    $curso = $modulo['curso_nombre'] ?? 'Sin curso';
    $modulosPorCurso[$curso][] = $modulo;
    $cursosPorId[(int) $modulo['id_curso']] = $curso;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Temas - BeatCell</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../public/assets/css/mensajes.css">
    <link rel="stylesheet" href="../../public/assets/css/gestion.css">
</head>
<body class="bg-light kh-body kh-gestion-body">
<?php $paginaActiva = 'temas.php'; require __DIR__ . '/_menu_gestion.php'; ?>
<header class="kh-topbar">
    <div class="kh-topbar-inner">
        <div class="kh-titulo-bloque">
            <h1 class="kh-titulo"><i class="bi bi-journal-text" aria-hidden="true"></i> Gestión de Temas</h1>
            <p class="kh-topbar-subtitulo">Organiza los temas de cada módulo.</p>
        </div>
    </div>
</header>
<div class="container py-4 kh-gestion-main">

    <?php if ($mensaje): ?>
        <div class="alert alert-<?= e($mensaje['tipo']) ?>"><?= e($mensaje['texto']) ?></div>
    <?php endif; ?>

    <?php if (empty($modulos)): ?>
        <div class="alert alert-warning">
            Primero crea al menos un módulo para poder registrar temas.
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm kh-panel">
                <div class="card-header kh-panel-cabecera">
                    <h2><i class="bi bi-plus-circle" aria-hidden="true"></i> <?= $temaEditar ? 'Editar tema' : 'Nuevo tema' ?></h2>
                </div>
                <div class="card-body">
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                        <input type="hidden" name="accion" value="<?= $temaEditar ? 'actualizar' : 'crear' ?>">
                        <?php if ($temaEditar): ?>
                            <input type="hidden" name="id_tema" value="<?= (int) $temaEditar['id_tema'] ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label">Módulo</label>
                            <select name="id_modulo" class="form-select" required <?= empty($modulos) ? 'disabled' : '' ?>>
                                <option value="">Selecciona un módulo</option>
                                <?php foreach ($modulosPorCurso as $curso => $lista): ?>
                                    <optgroup label="<?= e($curso) ?>">
                                        <?php foreach ($lista as $modulo): ?>
                                            <option value="<?= (int) $modulo['id_modulo'] ?>"
                                                <?= $idModulo === (int) $modulo['id_modulo'] ? 'selected' : '' ?>>
                                                <?= e($modulo['nombre']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Nombre del tema</label>
                            <input type="text" name="nombre" class="form-control" maxlength="200"
                                   value="<?= e($nombre) ?>" placeholder="Ej. Variables y tipos de datos" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Descripción</label>
                            <textarea name="descripcion" class="form-control" rows="3"
                                      placeholder="Explicación breve del tema"><?= e($descripcion) ?></textarea>
                        </div>

                        <?php
                        $campoImagenActual = $temaEditar['imagen'] ?? null;
                        $campoImagenCarpeta = 'temas';
                        $campoImagenEtiqueta = 'Imagen del tema';
                        require __DIR__ . '/_campo_imagen.php';
                        ?>

                        <div class="mb-3">
                            <label class="form-label">Material de apoyo</label>
                            <textarea name="material_apoyo" class="form-control" rows="3"
                                      placeholder="Ej. Video, enlace o material para repasar"><?= e($material) ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Orden</label>
                            <input type="number" name="orden" class="form-control" min="1"
                                   value="<?= e($orden) ?>" required>
                        </div>

                        <button class="btn btn-primary" <?= empty($modulos) ? 'disabled' : '' ?>>
                            <?= $temaEditar ? 'Guardar cambios' : 'Crear tema' ?>
                        </button>

                        <?php if ($temaEditar): ?>
                            <a href="temas.php" class="btn btn-outline-secondary">Cancelar</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <?php if (!empty($temas)): ?>
            <div class="row g-2 mb-3">
                <div class="col-lg-6">
                    <div class="input-group">
                        <label class="visually-hidden" for="buscador-temas">Buscar temas</label>
                        <span class="input-group-text bg-white"><i class="bi bi-search" aria-hidden="true"></i></span>
                        <input type="search" id="buscador-temas" class="form-control"
                               placeholder="Buscar tema, descripción, curso o módulo..." autocomplete="off"
                               aria-controls="tabla-temas">
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="visually-hidden" for="filtro-curso-temas">Filtrar por curso</label>
                    <select id="filtro-curso-temas" class="form-select" aria-controls="tabla-temas">
                        <option value="">Todos los cursos</option>
                        <?php foreach ($cursosPorId as $idCurso => $nombreCurso): ?>
                            <option value="<?= (int) $idCurso ?>"><?= e($nombreCurso) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="visually-hidden" for="filtro-modulo-temas">Filtrar por módulo</label>
                    <select id="filtro-modulo-temas" class="form-select" aria-controls="tabla-temas">
                        <option value="">Todos los módulos</option>
                        <?php foreach ($modulosPorCurso as $curso => $lista): ?>
                            <optgroup label="<?= e($curso) ?>">
                                <?php foreach ($lista as $modulo): ?>
                                    <option value="<?= (int) $modulo['id_modulo'] ?>"
                                            data-curso="<?= (int) $modulo['id_curso'] ?>"><?= e($modulo['nombre']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?php endif; ?>
            <div class="card shadow-sm kh-panel">
                <div class="card-header kh-panel-cabecera">
                    <h2><i class="bi bi-list-check" aria-hidden="true"></i> Temas Registrados</h2>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($temas)): ?>
                        <div class="p-4 text-muted">
                            Todavía no hay temas. Puedes empezar con <strong>Variables y tipos de datos</strong>,
                            <strong>Condicionales</strong> u <strong>Operaciones básicas</strong>.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0" id="tabla-temas">
                                <thead>
                                <tr>
                                    <th style="width:84px">Imagen</th>
                                    <th>Curso</th>
                                    <th>Módulo</th>
                                    <th>Tema</th>
                                    <th>Orden</th>
                                    <th>Estado</th>
                                    <th></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($temas as $tema): ?>
                                    <?php $activo = $tema['estado'] === 'Activo'; ?>
                                    <tr data-tema-curso="<?= (int) $tema['id_curso'] ?>"
                                        data-tema-modulo="<?= (int) $tema['id_modulo'] ?>"
                                        data-tema-busqueda="<?= e($tema['nombre'] . ' ' . ($tema['descripcion'] ?? '') . ' ' . $tema['modulo'] . ' ' . $tema['curso']) ?>">
                                        <td>
                                            <?php $miniatura = ImagenSubida::url($tema['imagen'] ?? null, 'temas'); ?>
                                            <?php if ($miniatura !== null): ?>
                                                <img src="<?= e($miniatura) ?>" alt="" class="rounded" style="width:64px;height:48px;object-fit:cover;">
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e($tema['curso']) ?></td>
                                        <td><?= e($tema['modulo']) ?></td>
                                        <td>
                                            <strong><?= e($tema['nombre']) ?></strong>
                                            <?php if (!empty($tema['descripcion'])): ?>
                                                <div class="small text-muted"><?= e($tema['descripcion']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= (int) $tema['orden'] ?></td>
                                        <td><?= e($tema['estado']) ?></td>
                                        <td class="text-end text-nowrap">
                                            <a href="temas.php?editar=<?= (int) $tema['id_tema'] ?>"
                                               class="btn btn-sm btn-outline-primary">Editar</a>
                                            <form method="post" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                                                <input type="hidden" name="accion" value="estado">
                                                <input type="hidden" name="id_tema" value="<?= (int) $tema['id_tema'] ?>">
                                                <input type="hidden" name="estado" value="<?= $activo ? 'Inactivo' : 'Activo' ?>">
                                                <button class="btn btn-sm btn-outline-<?= $activo ? 'danger' : 'success' ?>">
                                                    <?= $activo ? 'Desactivar' : 'Activar' ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="sin-resultados-temas" class="d-none">
                                    <td colspan="7" class="p-3 text-center text-muted">No se encontraron temas con esos criterios.</td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="../../public/assets/js/mensajes.js" defer></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const buscador = document.getElementById('buscador-temas');
    const filtroCurso = document.getElementById('filtro-curso-temas');
    const filtroModulo = document.getElementById('filtro-modulo-temas');
    const tabla = document.getElementById('tabla-temas');

    if (!buscador || !filtroCurso || !filtroModulo || !tabla) return;

    const filas = Array.from(tabla.querySelectorAll('tbody tr[data-tema-modulo]'));
    const mensajeSinResultados = document.getElementById('sin-resultados-temas');
    const normalizar = (texto) => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');

    const filtrarTemas = () => {
        const consulta = normalizar(buscador.value.trim());
        const idCurso = filtroCurso.value;
        const idModulo = filtroModulo.value;
        let coincidencias = 0;

        filas.forEach((fila) => {
            const coincideTexto = normalizar(fila.dataset.temaBusqueda || '').includes(consulta);
            const coincideCurso = idCurso === '' || fila.dataset.temaCurso === idCurso;
            const coincideModulo = idModulo === '' || fila.dataset.temaModulo === idModulo;
            const visible = coincideTexto && coincideCurso && coincideModulo;

            fila.classList.toggle('d-none', !visible);
            if (visible) coincidencias++;
        });

        mensajeSinResultados.classList.toggle('d-none', coincidencias > 0);
    };

    buscador.addEventListener('input', filtrarTemas);
    filtroCurso.addEventListener('change', () => {
        const moduloSeleccionado = filtroModulo.selectedOptions[0];
        if (filtroCurso.value !== '' && moduloSeleccionado?.dataset.curso !== filtroCurso.value) {
            filtroModulo.value = '';
        }
        filtrarTemas();
    });
    filtroModulo.addEventListener('change', filtrarTemas);
});
</script>
</body>
</html>
