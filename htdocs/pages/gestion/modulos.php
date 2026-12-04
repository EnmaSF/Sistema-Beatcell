<?php
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';

require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../../src/Controllers/CursoController.php';
require_once __DIR__ . '/../../src/Controllers/ModuloController.php';
require_once __DIR__ . '/../../src/Support/VideoEnlace.php';
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';

AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');

if (empty($_SESSION['csrf_gestion'])) {
    $_SESSION['csrf_gestion'] = bin2hex(random_bytes(32));
}


/** Borra un video local subido por esta pantalla (ruta ya validada). */
function eliminarVideoLocal(?string $ruta): void
{
    if (
        is_string($ruta) &&
        preg_match('#^public/uploads/videos/([a-f0-9]{32}\.mp4)$#', $ruta, $m) === 1
    ) {
        $archivo = __DIR__ . '/../../public/uploads/videos/' . $m[1];

        if (is_file($archivo)) {
            @unlink($archivo);
        }
    }
}

$idCurso = (int) ($_GET['id_curso'] ?? $_POST['id_curso'] ?? 0);
$idEditar = (int) ($_GET['editar'] ?? 0);
$datos = $_POST;
$mensaje = null;
$moduloEditar = null;
$cursoController = null;
$moduloController = null;
$cursos = [];
$curso = null;
$modulos = [];
$archivoNuevo = null;

// Filtros del listado: búsqueda por nombre (q) y curso (f_curso; 0 = todos los cursos).
$busqueda = trim((string) ($_POST['q'] ?? $_GET['q'] ?? ''));
$filtroCurso = null;

// Arma una URL de esta página conservando los filtros activos.
$urlModulos = static function (array $params) use (&$busqueda, &$filtroCurso): string {
    $params['f_curso'] = $filtroCurso;
    if ($busqueda !== '') {
        $params['q'] = $busqueda;
    }
    return 'modulos.php?' . http_build_query($params);
};

try {
    $cursoController = new CursoController();
    $moduloController = new ModuloController();

    // 1. Obtener todos los cursos para el selector
    $cursos = method_exists($cursoController, 'obtenerTodos') 
        ? $cursoController->obtenerTodos() 
        : (method_exists($cursoController, 'listar') ? $cursoController->listar() : []);

    // 2. Si no viene id_curso por parámetro, tomar el ID del primer curso disponible
    if ($idCurso === 0 && !empty($cursos)) {
        $idCurso = (int) ($cursos[0]['id_curso'] ?? 0);
    }

    // 2.1 Filtro por curso del listado: sin valor = curso actual; 0 = todos los cursos.
    $idsCursosValidos = array_map(static fn(array $c): int => (int) $c['id_curso'], $cursos);
    $filtroCrudo = $_POST['f_curso'] ?? $_GET['f_curso'] ?? null;
    $filtroCurso = $filtroCrudo === null ? $idCurso : (int) $filtroCrudo;

    if ($filtroCurso < 0 || ($filtroCurso > 0 && !in_array($filtroCurso, $idsCursosValidos, true))) {
        $filtroCurso = $idCurso;
    }

    // Al elegir un curso concreto en el filtro, ese pasa a ser el curso actual.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $filtroCurso > 0) {
        $idCurso = $filtroCurso;
    }

    // 3. Obtener los datos del curso actual si existe idCurso
    if ($idCurso > 0) {
        $curso = $cursoController->obtenerPorId($idCurso);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Comprobar la sesión del formulario.
        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf_gestion'], $token)
        ) {
            throw new InvalidArgumentException(
                'La sesión del formulario expiró. Recarga la página. '
                . 'Si subiste un video, comprueba el límite de carga de PHP.'
            );
        }

        $accion = $_POST['accion'] ?? '';
        $idModulo = (int) ($_POST['id_modulo'] ?? 0);

        if (!in_array($accion, ['crear', 'actualizar', 'estado'], true)) {
            throw new InvalidArgumentException('La acción no es válida.');
        }

        // Verificar que el módulo pertenece al curso.
        $moduloActual = null;

        if ($accion === 'actualizar' || $accion === 'estado') {
            $moduloActual = $moduloController->obtenerPorId($idModulo);

            if (
                !$moduloActual ||
                (int) $moduloActual['id_curso'] !== $idCurso
            ) {
                throw new InvalidArgumentException(
                    'El módulo no existe en este curso.'
                );
            }

            if ($accion === 'actualizar') {
                $moduloEditar = $moduloActual;
            }
        }

        if ($accion === 'crear' || $accion === 'actualizar') {
            $datosGuardar = $_POST;
            $datosGuardar['id_curso'] = $idCurso;

            // Conservar el video actual si no se selecciona otro.
            $datosGuardar['video_url'] =
                $moduloActual['video_url'] ?? null;

            if (isset($_POST['quitar_video'])) {
                $datosGuardar['video_url'] = null;
            }

            // Origen del video: mantener el actual, subir un archivo, usar un enlace o quitarlo.
            // Sin esta opción (formularios antiguos) se conserva el comportamiento anterior.
            $origenVideo = (string) ($_POST['origen_video'] ?? '');
            if (!in_array($origenVideo, ['', 'mantener', 'archivo', 'enlace', 'quitar'], true)) {
                throw new InvalidArgumentException('La opción de video no es válida.');
            }

            if ($origenVideo === 'quitar') {
                $datosGuardar['video_url'] = null;
            }

            if ($origenVideo === 'enlace') {
                $enlaceVideo = trim((string) ($_POST['video_enlace'] ?? ''));

                if (!VideoEnlace::esUrlHttp($enlaceVideo)) {
                    throw new InvalidArgumentException(
                        'Ingresa un enlace de video válido que empiece con http:// o https://'
                    );
                }

                $datosGuardar['video_url'] = $enlaceVideo;
            }

            // El archivo solo se procesa si se eligió "subir archivo" (o en formularios antiguos).
            $video = in_array($origenVideo, ['', 'archivo'], true)
                ? ($_FILES['video'] ?? null)
                : null;

            if (
                $origenVideo === 'archivo' &&
                (
                    !is_array($video) ||
                    !isset($video['error']) ||
                    $video['error'] === UPLOAD_ERR_NO_FILE
                )
            ) {
                throw new InvalidArgumentException(
                    'Selecciona un archivo de video MP4 o elige otra opción.'
                );
            }

            if (
                $video !== null &&
                (
                    !is_array($video) ||
                    !isset($video['error']) ||
                    !is_int($video['error'])
                )
            ) {
                throw new InvalidArgumentException(
                    'El archivo de video no es válido.'
                );
            }

            if (
                $video !== null &&
                $video['error'] !== UPLOAD_ERR_NO_FILE
            ) {
                if ($video['error'] !== UPLOAD_ERR_OK) {
                    throw new InvalidArgumentException(
                        'No se pudo subir el video. '
                        . 'Revisa el límite de carga de PHP.'
                    );
                }

                $temporal = $video['tmp_name'] ?? '';

                if (
                    !is_string($temporal) ||
                    !is_uploaded_file($temporal)
                ) {
                    throw new InvalidArgumentException(
                        'La carga del archivo no es válida.'
                    );
                }

                // Validar tamaño y tipo real del archivo.
                $tamano = filesize($temporal);
                $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($temporal);

                if (
                    !$tamano ||
                    $tamano > 50 * 1024 * 1024 ||
                    $tipo !== 'video/mp4'
                ) {
                    throw new InvalidArgumentException(
                        'Selecciona un video MP4 de hasta 50 MB.'
                    );
                }

                $carpeta = __DIR__ . '/../../public/uploads/videos';

                if (
                    !is_dir($carpeta) &&
                    !mkdir($carpeta, 0755, true) &&
                    !is_dir($carpeta)
                ) {
                    throw new RuntimeException(
                        'No se pudo crear la carpeta de videos.'
                    );
                }

                // Generar un nombre único para el archivo.
                $nombreArchivo = bin2hex(random_bytes(16)) . '.mp4';
                $archivoNuevo = $carpeta . '/' . $nombreArchivo;

                if (!move_uploaded_file($temporal, $archivoNuevo)) {
                    throw new RuntimeException(
                        'No se pudo guardar el video.'
                    );
                }

                $datosGuardar['video_url'] =
                    'public/uploads/videos/' . $nombreArchivo;
            }

            if ($accion === 'crear') {
                $moduloController->crear($datosGuardar);
                $resultado = 'creado';
            } else {
                if (
                    !$moduloController->actualizar(
                        $idModulo,
                        $datosGuardar
                    )
                ) {
                    throw new RuntimeException(
                        'No se pudo actualizar el módulo.'
                    );
                }

                $resultado = 'actualizado';

                $videoAnterior = $moduloActual['video_url'] ?? null;

                if ($videoAnterior !== ($datosGuardar['video_url'] ?? null)) {
                    eliminarVideoLocal($videoAnterior);
                }
            }

            // El archivo ya está asociado al módulo.
            $archivoNuevo = null;

            header('Location: ' . $urlModulos(['id_curso' => $idCurso, 'ok' => $resultado]));
            exit;
        }

        if ($accion === 'estado') {
            if (
                !$moduloController->cambiarEstado(
                    $idModulo,
                    $_POST['estado'] ?? ''
                )
            ) {
                throw new RuntimeException(
                    'No se pudo cambiar el estado del módulo.'
                );
            }

            header('Location: ' . $urlModulos(['id_curso' => $idCurso, 'ok' => 'estado']));
            exit;
        }
    }

    if ($idEditar > 0 && $moduloEditar === null) {
        $moduloEditar = $moduloController->obtenerPorId($idEditar);

        if (!$moduloEditar || (int) $moduloEditar['id_curso'] !== $idCurso) {
            $moduloEditar = null;

            throw new InvalidArgumentException(
                'El módulo no existe en este curso.'
            );
        }
    }

    $mensajes = [
        'creado' => 'Módulo creado correctamente.',
        'actualizado' => 'Módulo actualizado correctamente.',
        'estado' => 'Estado del módulo actualizado.'
    ];

    $ok = $_GET['ok'] ?? '';

    if (is_string($ok) && isset($mensajes[$ok])) {
        $mensaje = [
            'tipo' => 'success',
            'texto' => $mensajes[$ok]
        ];
    }
} catch (InvalidArgumentException $exception) {
    if ($archivoNuevo !== null && is_file($archivoNuevo)) {
        unlink($archivoNuevo);
    }

    $mensaje = [
        'tipo' => 'danger',
        'texto' => $exception->getMessage()
    ];
} catch (Throwable $exception) {
    if ($archivoNuevo !== null && is_file($archivoNuevo)) {
        unlink($archivoNuevo);
    }

    error_log('BeatCell - módulos: ' . $exception->getMessage());

    $mensaje = [
        'tipo' => 'danger',
        'texto' => 'No se pudo completar la operación. '
            . 'Revisa la conexión y los permisos de la carpeta de videos.'
    ];
}

$filtroCurso = $filtroCurso ?? $idCurso;

if ($moduloController !== null && $idCurso > 0) {
    try {
        $nombresCursos = [];
        foreach ($cursos as $cursoLista) {
            $nombresCursos[(int) $cursoLista['id_curso']] = (string) $cursoLista['nombre'];
        }

        $idsListar = $filtroCurso === 0 ? array_keys($nombresCursos) : [$filtroCurso];

        foreach ($idsListar as $idListar) {
            foreach ($moduloController->listarPorCurso($idListar) as $filaModulo) {
                $filaModulo['id_curso'] = (int) ($filaModulo['id_curso'] ?? $idListar);
                $filaModulo['curso_nombre'] = $nombresCursos[$idListar] ?? '';
                $modulos[] = $filaModulo;
            }
        }

        if ($busqueda !== '') {
            $modulos = array_values(array_filter(
                $modulos,
                static fn(array $m): bool => mb_stripos((string) $m['nombre'], $busqueda) !== false
            ));
        }
    } catch (Throwable $exception) {
        error_log('BeatCell - módulos (listado): ' . $exception->getMessage());
    }
}

$nombre = $datos['nombre'] ?? ($moduloEditar['nombre'] ?? '');
$descripcion = $datos['descripcion']
    ?? ($moduloEditar['descripcion'] ?? '');
$orden = $datos['orden'] ?? ($moduloEditar['orden'] ?? '');

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Módulos - <?= e($curso['nombre'] ?? 'BeatCell') ?></title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../public/assets/css/mensajes.css">
    <link rel="stylesheet" href="../../public/assets/css/gestion.css">
</head>
<body class="bg-light kh-body kh-gestion-body">
<?php $paginaActiva = 'modulos.php'; require __DIR__ . '/_menu_gestion.php'; ?>

<header class="kh-topbar">
    <div class="kh-topbar-inner">
        <div class="kh-titulo-bloque">
            <h1 class="kh-titulo"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i> Gestión de Módulos</h1>
            <p class="kh-topbar-subtitulo">Curso actual: <strong><?= e($curso['nombre'] ?? 'Ninguno seleccionado') ?></strong></p>
        </div>

        <div class="kh-topbar-controles">
            <form method="get" action="modulos.php" class="kh-selector-curso">
                <label for="id_curso_select" class="form-label mb-0 fw-semibold text-nowrap">Curso:</label>
                <select name="id_curso" id="id_curso_select" class="form-select" onchange="this.form.submit()">
                    <?php if (empty($cursos)): ?>
                        <option value="0">No hay cursos disponibles</option>
                    <?php else: ?>
                        <?php foreach ($cursos as $c): ?>
                            <option value="<?= (int) $c['id_curso'] ?>" <?= (int) $c['id_curso'] === $idCurso ? 'selected' : '' ?>>
                                <?= e($c['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </form>

            <a href="cursos.php" class="btn btn-outline-secondary text-nowrap"><i class="bi bi-arrow-left" aria-hidden="true"></i> Cursos</a>
        </div>
    </div>
</header>

<div class="container py-4 kh-gestion-main">

    <?php if ($mensaje): ?>
        <div
            class="alert alert-<?= e($mensaje['tipo']) ?>"
            role="alert"
        >
            <?= e($mensaje['texto']) ?>
        </div>
    <?php endif; ?>

    <?php if (!$curso): ?>
        <div class="alert alert-warning">
            Por favor, selecciona un curso válido para gestionar sus módulos.
        </div>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card kh-panel">
                    <div class="card-header kh-panel-cabecera">
                        <h2><i class="bi bi-plus-circle" aria-hidden="true"></i> <?= $moduloEditar ? 'Editar módulo' : 'Nuevo módulo' ?></h2>
                    </div>
                    <div class="card-body">
                        <form method="post" id="formulario-modulo" enctype="multipart/form-data">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['csrf_gestion']) ?>"
                            >

                            <input
                                type="hidden"
                                name="accion"
                                value="<?= $moduloEditar
                                    ? 'actualizar'
                                    : 'crear' ?>"
                            >

                            <input
                                type="hidden"
                                name="id_curso"
                                value="<?= $idCurso ?>"
                            >
                            <input type="hidden" name="f_curso" value="<?= (int) $filtroCurso ?>">
                            <input type="hidden" name="q" value="<?= e($busqueda) ?>">

                            <?php if ($moduloEditar): ?>
                                <input
                                    type="hidden"
                                    name="id_modulo"
                                    value="<?= (int) $moduloEditar['id_modulo'] ?>"
                                >
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="nombre" class="form-label">
                                    Nombre
                                </label>

                                <input
                                    id="nombre"
                                    type="text"
                                    name="nombre"
                                    class="form-control"
                                    maxlength="150"
                                    value="<?= e($nombre) ?>"
                                    required
                                >
                            </div>

                            <div class="mb-3">
                                <label for="descripcion" class="form-label">
                                    Descripción
                                </label>

                                <textarea
                                    id="descripcion"
                                    name="descripcion"
                                    class="form-control"
                                    rows="4"
                                ><?= e($descripcion) ?></textarea>
                            </div>

                            <div class="mb-3">
                                <label for="orden" class="form-label">
                                    Orden
                                </label>

                                <input
                                    id="orden"
                                    type="number"
                                    name="orden"
                                    class="form-control"
                                    min="1"
                                    value="<?= e($orden) ?>"
                                    required
                                >
                            </div>

                            <?php
                            $campoImagenActual = $moduloEditar['imagen'] ?? null;
                            $campoImagenCarpeta = 'modulos';
                            $campoImagenEtiqueta = 'Imagen del módulo';
                            require __DIR__ . '/_campo_imagen.php';
                            ?>

                            <?php
                            $videoActual = (string) ($moduloEditar['video_url'] ?? '');
                            $infoVideoActual = VideoEnlace::analizar($videoActual);
                            $origenVideoSel = (string) ($datos['origen_video'] ?? 'mantener');
                            if (
                                !in_array($origenVideoSel, ['mantener', 'archivo', 'enlace', 'quitar'], true) ||
                                ($origenVideoSel === 'quitar' && $videoActual === '')
                            ) {
                                $origenVideoSel = 'mantener';
                            }
                            $enlaceValor = (string) ($datos['video_enlace'] ?? $infoVideoActual['url']);
                            ?>
                            <fieldset class="mb-3" id="grupo-video">
                                <legend class="form-label fs-6">Video del módulo</legend>

                                <?php if ($videoActual !== ''): ?>
                                    <p class="small mb-2">
                                        <strong>Video actual:</strong>
                                        <?php if ($infoVideoActual['tipo'] === VideoEnlace::LOCAL): ?>
                                            archivo MP4 subido.
                                        <?php else: ?>
                                            enlace
                                            <a href="<?= e($infoVideoActual['url']) ?>" target="_blank" rel="noopener noreferrer">
                                                <?= e($infoVideoActual['url']) ?>
                                            </a>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>

                                <div class="form-check">
                                    <input id="origen_mantener" type="radio" name="origen_video" value="mantener" class="form-check-input" <?= $origenVideoSel === 'mantener' ? 'checked' : '' ?>>
                                    <label for="origen_mantener" class="form-check-label">
                                        <?= $videoActual !== '' ? 'Mantener el video actual' : 'Sin video' ?>
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input id="origen_archivo" type="radio" name="origen_video" value="archivo" class="form-check-input" <?= $origenVideoSel === 'archivo' ? 'checked' : '' ?>>
                                    <label for="origen_archivo" class="form-check-label">Subir un archivo MP4</label>
                                </div>
                                <div class="form-check">
                                    <input id="origen_enlace" type="radio" name="origen_video" value="enlace" class="form-check-input" <?= $origenVideoSel === 'enlace' ? 'checked' : '' ?>>
                                    <label for="origen_enlace" class="form-check-label">Usar un enlace (URL) de video</label>
                                </div>
                                <?php if ($videoActual !== ''): ?>
                                    <div class="form-check">
                                        <input id="origen_quitar" type="radio" name="origen_video" value="quitar" class="form-check-input" <?= $origenVideoSel === 'quitar' ? 'checked' : '' ?>>
                                        <label for="origen_quitar" class="form-check-label">Quitar el video del módulo</label>
                                    </div>
                                <?php endif; ?>

                                <div class="mt-3" data-video-panel="archivo">
                                    <label for="video" class="form-label">Archivo de video</label>
                                    <input id="video" type="file" name="video" class="form-control" accept="video/mp4,.mp4">
                                    <div class="form-text">
                                        MP4, máximo 50 MB. Si ocurre un error, selecciona nuevamente
                                        el archivo antes de guardar.
                                    </div>
                                </div>

                                <div class="mt-3" data-video-panel="enlace">
                                    <label for="video_enlace" class="form-label">Enlace del video</label>
                                    <input
                                        id="video_enlace"
                                        type="url"
                                        name="video_enlace"
                                        class="form-control"
                                        maxlength="2048"
                                        placeholder="https://www.youtube.com/watch?v=..."
                                        value="<?= e($enlaceValor) ?>"
                                    >
                                    <div class="form-text">
                                        Pega un enlace de YouTube, Vimeo o Google Drive (compartido como
                                        «cualquiera con el enlace»), o un enlace directo a un archivo
                                        .mp4 / .webm.
                                    </div>
                                </div>
                            </fieldset>
                            <script>
                                (function () {
                                    var grupo = document.getElementById('grupo-video');
                                    if (!grupo) { return; }
                                    var radios = grupo.querySelectorAll('input[name="origen_video"]');
                                    var paneles = grupo.querySelectorAll('[data-video-panel]');
                                    function actualizar() {
                                        var elegido = grupo.querySelector('input[name="origen_video"]:checked');
                                        var valor = elegido ? elegido.value : 'mantener';
                                        // El formulario siempre es multipart porque también envía la imagen.
                                        var formulario = document.getElementById('formulario-modulo');
                                        if (formulario) {
                                            formulario.enctype = 'multipart/form-data';
                                        }
                                        paneles.forEach(function (panel) {
                                            var activo = panel.getAttribute('data-video-panel') === valor;
                                            panel.hidden = !activo;
                                            // Un campo oculto no se valida ni se envía.
                                            panel.querySelectorAll('input').forEach(function (campo) {
                                                campo.disabled = !activo;
                                            });
                                        });
                                    }
                                    radios.forEach(function (radio) { radio.addEventListener('change', actualizar); });
                                    actualizar();
                                })();
                            </script>
                            <button type="submit" class="btn btn-primary">
                                <?= $moduloEditar
                                    ? 'Guardar cambios'
                                    : 'Crear módulo' ?>
                            </button>

                            <?php if ($moduloEditar): ?>
                                <a
                                    href="<?= e($urlModulos(['id_curso' => $idCurso])) ?>"
                                    class="btn btn-outline-secondary"
                                >
                                    Cancelar
                                </a>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card kh-panel">
                    <div class="card-header kh-panel-cabecera">
                        <h2><i class="bi bi-grid-3x3-gap" aria-hidden="true"></i> Módulos Registrados</h2>
                    </div>
                    <div class="card-body p-0">
                        <form method="get" action="modulos.php" class="p-3 border-bottom d-flex flex-wrap gap-2 align-items-end" role="search" aria-label="Filtrar módulos">
                            <input type="hidden" name="id_curso" value="<?= $idCurso ?>">

                            <div class="flex-grow-1" style="min-width:180px">
                                <label for="buscar-modulo" class="form-label small mb-1">Buscar por nombre</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                                    <input type="search" id="buscar-modulo" name="q" class="form-control" maxlength="150"
                                           placeholder="Nombre del módulo" value="<?= e($busqueda) ?>" autocomplete="off">
                                </div>
                            </div>

                            <div style="min-width:200px">
                                <label for="filtro-curso" class="form-label small mb-1">Curso</label>
                                <select id="filtro-curso" name="f_curso" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="0" <?= $filtroCurso === 0 ? 'selected' : '' ?>>Todos los cursos</option>
                                    <?php foreach ($cursos as $cursoOpcion): ?>
                                        <option value="<?= (int) $cursoOpcion['id_curso'] ?>" <?= (int) $cursoOpcion['id_curso'] === $filtroCurso ? 'selected' : '' ?>>
                                            <?= e($cursoOpcion['nombre']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-sm btn-primary">Buscar</button>
                            <?php if ($busqueda !== '' || $filtroCurso === 0): ?>
                                <a href="modulos.php?id_curso=<?= $idCurso ?>" class="btn btn-sm btn-outline-secondary">Limpiar</a>
                            <?php endif; ?>
                        </form>

                        <?php if (empty($modulos)): ?>
                            <p class="p-3 mb-0 text-muted">
                                <?php if ($busqueda !== ''): ?>
                                    No se encontraron módulos con ese nombre.
                                <?php elseif ($filtroCurso === 0): ?>
                                    Todavía no hay módulos registrados.
                                <?php else: ?>
                                    Este curso todavía no tiene módulos.
                                <?php endif; ?>
                            </p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead>
                                    <tr>
                                        <th>Orden</th>
                                        <th style="width:84px">Imagen</th>
                                        <th>Módulo</th>
                                        <?php if ($filtroCurso === 0): ?>
                                            <th>Curso</th>
                                        <?php endif; ?>
                                        <th>Video</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                    </thead>

                                    <tbody>
                                    <?php foreach ($modulos as $modulo): ?>
                                        <?php
                                        $activo = $modulo['estado'] === 'Activo';
                                        ?>

                                        <tr>
                                            <td>
                                                <?= (int) $modulo['orden'] ?>
                                            </td>

                                            <td>
                                                <?php $miniatura = ImagenSubida::url($modulo['imagen'] ?? null, 'modulos'); ?>
                                                <?php if ($miniatura !== null): ?>
                                                    <img src="<?= e($miniatura) ?>" alt="" class="rounded" style="width:64px;height:48px;object-fit:cover;">
                                                <?php else: ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <strong>
                                                    <?= e($modulo['nombre']) ?>
                                                </strong>

                                                <?php if (!empty($modulo['descripcion'])): ?>
                                                    <div class="small text-muted">
                                                        <?= e($modulo['descripcion']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>

                                            <?php if ($filtroCurso === 0): ?>
                                                <td><?= e($modulo['curso_nombre']) ?></td>
                                            <?php endif; ?>

                                            <td>
                                                <?php $tipoVideoFila = VideoEnlace::analizar($modulo['video_url'] ?? null)['tipo']; ?>
                                                <?= $tipoVideoFila === VideoEnlace::NINGUNO
                                                    ? 'Sin video'
                                                    : ($tipoVideoFila === VideoEnlace::LOCAL ? 'Archivo MP4' : 'Enlace') ?>
                                            </td>

                                            <td>
                                                <?= e($modulo['estado']) ?>
                                            </td>

                                            <td class="text-end text-nowrap">
                                                <a
                                                    href="<?= e($urlModulos(['id_curso' => (int) $modulo['id_curso'], 'editar' => (int) $modulo['id_modulo']])) ?>"
                                                    class="btn btn-sm btn-outline-primary"
                                                >
                                                    Editar
                                                </a>

                                                <form
                                                    method="post"
                                                    class="d-inline"
                                                >
                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= e($_SESSION['csrf_gestion']) ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="accion"
                                                        value="estado"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="id_curso"
                                                        value="<?= (int) $modulo['id_curso'] ?>"
                                                    >
                                                    <input type="hidden" name="f_curso" value="<?= (int) $filtroCurso ?>">
                                                    <input type="hidden" name="q" value="<?= e($busqueda) ?>">

                                                    <input
                                                        type="hidden"
                                                        name="id_modulo"
                                                        value="<?= (int) $modulo['id_modulo'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="estado"
                                                        value="<?= $activo
                                                            ? 'Inactivo'
                                                            : 'Activo' ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="btn btn-sm btn-outline-<?= $activo
                                                            ? 'danger'
                                                            : 'success' ?>"
                                                    >
                                                        <?= $activo
                                                            ? 'Desactivar'
                                                            : 'Activar' ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="../../public/assets/js/mensajes.js" defer></script>
</body>

</html>