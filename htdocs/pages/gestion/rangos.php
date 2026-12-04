<?php
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../../src/Controllers/RangoController.php';
require_once __DIR__ . '/../../src/Services/RangoService.php';
require_once __DIR__ . '/../../src/Support/RangoVista.php';
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';

AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');

if (empty($_SESSION['csrf_gestion'])) {
    $_SESSION['csrf_gestion'] = bin2hex(random_bytes(32));
}

$colorNuevo = '#4C9DFF';
$coloresSugeridos = ['#CD7F32', '#AEB9C4', '#F2B01E', '#3CC7B7', '#4C9DFF', '#8B5CF6', '#FF8A3D', '#F43F5E', '#FFE27A'];

$mensaje = null;
$datos = $_POST;
$idEditar = (int) ($_GET['editar'] ?? 0);
$rangoEditar = null;
$rangos = [];
$distribucion = ['por_rango' => [], 'sin_rango' => 0, 'total' => 0];
$puntosActividades = 0;

try {
    $controller = new RangoController();
    $db = (new Database())->connect();
    $servicio = new RangoService($db);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';

        if (!is_string($token) || !hash_equals($_SESSION['csrf_gestion'], $token)) {
            throw new InvalidArgumentException('La sesión del formulario expiró. Recarga la página.');
        }

        $accion = $_POST['accion'] ?? '';
        $idRango = (int) ($_POST['id_rango'] ?? 0);

        if ($accion === 'crear') {
            $controller->crear($_POST);
            header('Location: rangos.php?ok=creado');
            exit;
        }

        if (in_array($accion, ['actualizar', 'estado', 'eliminar'], true)) {
            if ($idRango < 1 || $controller->obtenerPorId($idRango) === null) {
                throw new InvalidArgumentException('El rango no existe.');
            }
        }

        if ($accion === 'actualizar') {
            $controller->actualizar($idRango, $_POST);
            header('Location: rangos.php?ok=actualizado');
            exit;
        }

        if ($accion === 'estado') {
            $controller->cambiarEstado($idRango, (string) ($_POST['estado'] ?? ''));
            header('Location: rangos.php?ok=estado');
            exit;
        }

        if ($accion === 'eliminar') {
            $controller->eliminar($idRango);
            header('Location: rangos.php?ok=eliminado');
            exit;
        }
    }

    $rangos = $controller->listar();
    $distribucion = $servicio->distribucion();
    $puntosActividades = (int) $db->query(
        "SELECT COALESCE(SUM(p.puntos), 0) FROM preguntas p
         INNER JOIN actividades a ON a.id_actividad = p.id_actividad AND a.estado = 'Activo'
         WHERE p.estado = 'Activo'"
    )->fetchColumn();

    if ($idEditar > 0) {
        $rangoEditar = $controller->obtenerPorId($idEditar);

        if ($rangoEditar === null) {
            $mensaje = ['tipo' => 'danger', 'texto' => 'El rango no existe.'];
            $idEditar = 0;
        }
    }

    $mensajes = [
        'creado' => 'Rango creado correctamente.',
        'actualizado' => 'Rango actualizado correctamente.',
        'estado' => 'Estado del rango actualizado.',
        'eliminado' => 'Rango eliminado.',
    ];

    if (isset($_GET['ok'], $mensajes[$_GET['ok']])) {
        $mensaje = ['tipo' => 'success', 'texto' => $mensajes[$_GET['ok']]];
    }
} catch (InvalidArgumentException $e) {
    $mensaje = ['tipo' => 'danger', 'texto' => $e->getMessage()];
    $idEditar = (int) ($datos['id_rango'] ?? 0);

    if ($idEditar > 0) {
        try {
            $rangoEditar = (new RangoController())->obtenerPorId($idEditar);
        } catch (Throwable $inner) {
            $rangoEditar = null;
        }

        // Si no se pudo leer, se mantiene el modo "Editar" con los datos que escribió el usuario.
        $rangoEditar ??= ['id_rango' => $idEditar, 'nombre' => '', 'puntos_minimos' => '', 'color' => $colorNuevo, 'imagen' => null, 'estado' => 'Activo'];
    }

    try {
        $db = $db ?? (new Database())->connect();
        $rangos = (new RangoController())->listar();
        $distribucion = (new RangoService($db))->distribucion();
        $puntosActividades = (int) $db->query(
        "SELECT COALESCE(SUM(p.puntos), 0) FROM preguntas p
         INNER JOIN actividades a ON a.id_actividad = p.id_actividad AND a.estado = 'Activo'
         WHERE p.estado = 'Activo'"
    )->fetchColumn();
    } catch (Throwable $inner) {
        error_log('BeatCell - rangos (recarga tras error): ' . $inner->getMessage());
    }
} catch (PDOException $e) {
    error_log('BeatCell - rangos: ' . $e->getMessage());
    $mensaje = ['tipo' => 'danger', 'texto' => in_array($e->getCode(), ['42S02', '42S22'], true)
        ? 'Falta actualizar la tabla de rangos. Ejecuta database/migracion_rangos_puntos.sql en phpMyAdmin.'
        : 'No se pudo completar la operación.'];
} catch (Throwable $e) {
    error_log('BeatCell - rangos: ' . $e->getMessage());
    $mensaje = ['tipo' => 'danger', 'texto' => 'No se pudo completar la operación.'];
}

// Rangos activos: si ninguno empieza en 0 %, los estudiantes con pocos logros se quedan sin rango.
$primerActivo = null;

foreach ($rangos as $rango) {
    if (($rango['estado'] ?? '') === 'Activo') {
        $primerActivo = $rango;
        break;
    }
}

$hayHuecoInicial = $rangos !== [] && ($primerActivo === null || (int) $primerActivo['puntos_minimos'] > 0);

$formNombre = $datos['nombre'] ?? ($rangoEditar['nombre'] ?? '');
$formPuntos = $datos['puntos_minimos'] ?? ($rangoEditar['puntos_minimos'] ?? '');
$formColor = strtolower((string) ($datos['color'] ?? ($rangoEditar['color'] ?? $colorNuevo)));
$formColor = preg_match('/^#[0-9a-f]{6}$/', $formColor) === 1 ? $formColor : strtolower($colorNuevo);
$imagenActualUrl = $rangoEditar ? ImagenSubida::url($rangoEditar['imagen'] ?? null, 'rangos') : null;
$rangoVista = [
    'nombre' => $formNombre !== '' ? $formNombre : 'Nuevo rango',
    'color' => $formColor,
    'imagen' => $rangoEditar['imagen'] ?? null,
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Rangos - BeatCell</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../public/assets/css/mensajes.css">
    <link rel="stylesheet" href="../../public/assets/css/gestion.css">
    <link rel="stylesheet" href="../../public/assets/css/rangos.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/rangos.css') ?>">
</head>
<body class="bg-light kh-body kh-gestion-body">
<?php $paginaActiva = 'rangos.php'; require __DIR__ . '/_menu_gestion.php'; ?>
<header class="kh-topbar">
    <div class="kh-topbar-inner">
        <div class="kh-titulo-bloque">
            <h1 class="kh-titulo"><i class="bi bi-award-fill" aria-hidden="true"></i> Gestión de Rangos</h1>
            <p class="kh-topbar-subtitulo">Niveles que obtienen los estudiantes según sus puntos en las actividades.</p>
        </div>
        <div class="kh-topbar-controles">
            <a href="logros.php" class="btn btn-outline-secondary text-nowrap"><i class="bi bi-trophy" aria-hidden="true"></i> Gestionar logros</a>
        </div>
    </div>
</header>

<div class="container py-4 kh-gestion-main">

    <?php if ($mensaje): ?>
        <div class="alert alert-<?= e($mensaje['tipo']) ?>">
            <?= e($mensaje['texto']) ?>
        </div>
    <?php endif; ?>

    <?php if ($hayHuecoInicial && $distribucion['sin_rango'] > 0): ?>
        <div class="alert alert-warning">
            Ningún rango activo empieza en 0 puntos, así que
            <?= (int) $distribucion['sin_rango'] ?> <?= $distribucion['sin_rango'] === 1 ? 'estudiante todavía no tiene' : 'estudiantes todavía no tienen' ?>
            rango. Crea o edita un rango que empiece en 0 puntos.
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card kh-panel">
                <div class="card-header kh-panel-cabecera">
                    <h2><i class="bi bi-plus-circle" aria-hidden="true"></i> <?= $rangoEditar ? 'Editar rango' : 'Nuevo rango' ?></h2>
                </div>
                <div class="card-body">

                    <div class="d-flex justify-content-center mb-3 py-3 bg-body-tertiary rounded" aria-label="Vista previa">
                        <?= RangoVista::insignia($rangoVista, 'mediana') ?>
                    </div>

                    <form method="post" enctype="multipart/form-data" id="formulario-rango">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                        <input type="hidden" name="accion" value="<?= $rangoEditar ? 'actualizar' : 'crear' ?>">
                        <?php if ($rangoEditar): ?>
                            <input type="hidden" name="id_rango" value="<?= (int) $rangoEditar['id_rango'] ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="nombre" class="form-label">Nombre</label>
                            <input type="text" id="nombre" name="nombre" class="form-control" maxlength="50"
                                   value="<?= e($formNombre) ?>" placeholder="Por ejemplo: Oro" required>
                        </div>

                        <div class="mb-3">
                            <label for="puntos_minimos" class="form-label">Puntos mínimos</label>
                            <div class="input-group">
                                <input type="number" id="puntos_minimos" name="puntos_minimos" class="form-control"
                                       min="0" max="9999999" step="1" value="<?= e($formPuntos) ?>" required>
                                <span class="input-group-text">pts</span>
                            </div>
                            <div class="form-text">
                                El estudiante obtiene este rango al sumar esos puntos. Sus puntos son la suma del mejor
                                puntaje de cada actividad.
                                <?php if ($puntosActividades > 0): ?>
                                    Hoy las actividades activas suman unos <?= e(RangoVista::puntos($puntosActividades)) ?>.
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="color" class="form-label">Color</label>
                            <div class="d-flex align-items-center gap-2">
                                <input type="color" id="color" name="color" class="form-control form-control-color"
                                       value="<?= e($formColor) ?>" title="Elegir color">
                                <code id="color-texto"><?= e(strtoupper($formColor)) ?></code>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mt-2" aria-label="Colores sugeridos">
                                <?php foreach ($coloresSugeridos as $sugerido): ?>
                                    <button type="button" class="btn btn-sm border js-color" data-color="<?= e(strtolower($sugerido)) ?>"
                                            style="width: 28px; height: 28px; background: <?= e($sugerido) ?>;"
                                            aria-label="Usar color <?= e($sugerido) ?>"></button>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php
                        $campoImagenActual = $rangoEditar['imagen'] ?? null;
                        $campoImagenCarpeta = 'rangos';
                        $campoImagenEtiqueta = 'Emblema del rango';
                        require __DIR__ . '/_campo_imagen.php';
                        ?>
                        <p class="form-text">Si no subes una imagen, se dibuja un escudo con el color del rango.</p>

                        <button class="btn btn-primary">
                            <?= $rangoEditar ? 'Guardar cambios' : 'Crear rango' ?>
                        </button>
                        <?php if ($rangoEditar): ?>
                            <a href="rangos.php" class="btn btn-outline-secondary">Cancelar</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card kh-panel">
                <div class="card-header kh-panel-cabecera">
                    <h2><i class="bi bi-award" aria-hidden="true"></i> Rangos registrados</h2>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($rangos)): ?>
                        <p class="p-3 mb-0 text-muted">Aún no hay rangos. Crea el primero con el formulario.</p>
                    <?php else: ?>
                        <div class="p-3 border-bottom small text-muted">
                            El rango de cada estudiante se calcula con los puntos que ha conseguido en las actividades.
                            Solo cuentan los rangos activos.
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                <tr>
                                    <th>Rango</th>
                                    <th>Desde</th>
                                    <th>Estudiantes</th>
                                    <th>Estado</th>
                                    <th></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($rangos as $rango): ?>
                                    <?php
                                    $idRango = (int) $rango['id_rango'];
                                    $activo = ($rango['estado'] ?? '') === 'Activo';
                                    $minimo = (int) $rango['puntos_minimos'];
                                    ?>
                                    <tr class="<?= $activo ? '' : 'text-muted' ?>">
                                        <td><?= RangoVista::insignia($rango, 'chica') ?></td>
                                        <td class="text-nowrap">
                                            <?= $minimo === 0 ? 'Desde el inicio' : e(RangoVista::puntos($minimo)) ?>
                                        </td>
                                        <td><?= $activo ? (int) ($distribucion['por_rango'][$idRango] ?? 0) : '—' ?></td>
                                        <td><span class="badge <?= $activo ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($rango['estado']) ?></span></td>
                                        <td class="text-end text-nowrap">
                                            <a href="rangos.php?editar=<?= $idRango ?>" class="btn btn-sm btn-outline-primary">Editar</a>
                                            <form method="post" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                                                <input type="hidden" name="accion" value="estado">
                                                <input type="hidden" name="id_rango" value="<?= $idRango ?>">
                                                <input type="hidden" name="estado" value="<?= $activo ? 'Inactivo' : 'Activo' ?>">
                                                <button class="btn btn-sm btn-outline-<?= $activo ? 'danger' : 'success' ?>">
                                                    <?= $activo ? 'Desactivar' : 'Activar' ?>
                                                </button>
                                            </form>
                                            <form method="post" class="d-inline"
                                                  onsubmit="return confirm('¿Eliminar este rango? Los estudiantes que lo tienen pasarán al rango anterior.')">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                                                <input type="hidden" name="accion" value="eliminar">
                                                <input type="hidden" name="id_rango" value="<?= $idRango ?>">
                                                <button class="btn btn-sm btn-outline-secondary">Eliminar</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="p-3 border-top small text-muted">
                            <?= (int) $distribucion['total'] ?> <?= $distribucion['total'] === 1 ? 'estudiante activo' : 'estudiantes activos' ?>.
                            <?php if ($distribucion['sin_rango'] > 0): ?>
                                <?= (int) $distribucion['sin_rango'] ?> sin rango.
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<template id="plantilla-escudo"><svg class="rango-svg" viewBox="0 0 48 48" focusable="false" aria-hidden="true"><path class="rs-borde" d="M24 2 42 9v15c0 11-8 19-18 23C14 43 6 35 6 24V9z"/><path class="rs-cuerpo" d="M24 6.2 38 11.6V24c0 8.4-6 14.9-14 18.4C16 38.9 10 32.4 10 24V11.6z"/><path class="rs-brillo" d="M24 6.2 10 11.6V24c0 8.4 6 14.9 14 18.4z"/><path class="rs-gema" d="M24 14.5 31.5 24 24 33.5 16.5 24z"/><path class="rs-nucleo" d="M24 19.2 28.2 24 24 28.8 19.8 24z"/></svg></template>

<script>
    // Vista previa en vivo: mismos cálculos de color que RangoVista.php.
    (function () {
        var insignia = document.querySelector('.rango-insignia');
        var emblema = insignia ? insignia.querySelector('.rango-emblema') : null;
        var nombreVista = insignia ? insignia.querySelector('.rango-nombre') : null;
        var campoNombre = document.getElementById('nombre');
        var campoColor = document.getElementById('color');
        var textoColor = document.getElementById('color-texto');
        var campoImagen = document.getElementById('imagen_rangos');
        var casillaQuitar = document.getElementById('quitar_imagen_rangos');
        var plantilla = document.getElementById('plantilla-escudo');
        if (!insignia || !emblema || !campoColor) { return; }

        var imagenGuardada = <?= json_encode($imagenActualUrl) ?>;
        var archivoNuevo = null;

        function mezclar(base, con, t) {
            return base.map(function (v, i) { return Math.round(v + (con[i] - v) * t); });
        }
        function hex(rgb) {
            return '#' + rgb.map(function (v) { return ('0' + v.toString(16)).slice(-2); }).join('').toUpperCase();
        }
        function luminancia(rgb) {
            var c = rgb.map(function (v) {
                v /= 255;
                return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
            });
            return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
        }
        function contraste(a, b) {
            var la = luminancia(a), lb = luminancia(b);
            return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
        }
        function colores(h) {
            var base = [parseInt(h.substr(1, 2), 16), parseInt(h.substr(3, 2), 16), parseInt(h.substr(5, 2), 16)];
            var fondo = mezclar(base, [255, 255, 255], 0.88);
            var texto = base;
            for (var i = 0; i <= 20; i++) {
                texto = mezclar(base, [0, 0, 0], Math.min(0.95, 0.35 + i * 0.03));
                if (contraste(texto, fondo) >= 4.5) { break; }
            }
            return {
                color: h.toUpperCase(),
                claro: hex(mezclar(base, [255, 255, 255], 0.35)),
                oscuro: hex(mezclar(base, [0, 0, 0], 0.38)),
                fondo: hex(fondo),
                texto: hex(texto)
            };
        }

        function pintarColor() {
            var c = colores(campoColor.value);
            [insignia, emblema].forEach(function (el) {
                el.style.setProperty('--rango-color', c.color);
                el.style.setProperty('--rango-claro', c.claro);
                el.style.setProperty('--rango-oscuro', c.oscuro);
                el.style.setProperty('--rango-fondo', c.fondo);
                el.style.setProperty('--rango-texto', c.texto);
            });
            if (textoColor) { textoColor.textContent = c.color; }
        }

        function pintarEmblema() {
            var url = archivoNuevo || (imagenGuardada && !(casillaQuitar && casillaQuitar.checked) ? imagenGuardada : null);
            if (url) {
                emblema.innerHTML = '';
                var img = document.createElement('img');
                img.src = url;
                img.alt = '';
                emblema.appendChild(img);
            } else if (plantilla) {
                emblema.innerHTML = plantilla.innerHTML;
            }
        }

        campoColor.addEventListener('input', pintarColor);
        campoNombre.addEventListener('input', function () {
            if (nombreVista) { nombreVista.textContent = campoNombre.value.trim() || 'Nuevo rango'; }
        });
        document.querySelectorAll('.js-color').forEach(function (boton) {
            boton.addEventListener('click', function () {
                campoColor.value = boton.getAttribute('data-color');
                pintarColor();
            });
        });
        if (campoImagen) {
            campoImagen.addEventListener('change', function () {
                var f = campoImagen.files && campoImagen.files[0];
                archivoNuevo = f && f.type.indexOf('image/') === 0 ? URL.createObjectURL(f) : null;
                pintarEmblema();
            });
        }
        if (casillaQuitar) { casillaQuitar.addEventListener('change', pintarEmblema); }

        pintarColor();
    })();
</script>
</body>
</html>