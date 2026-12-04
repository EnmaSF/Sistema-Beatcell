<?php



require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';

AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');



if (empty($_SESSION['csrf_gestion'])) {

    $_SESSION['csrf_gestion'] = bin2hex(random_bytes(32));

}

require_once __DIR__ . '/../../database/database.php';

require_once __DIR__ . '/../../src/Controllers/PreguntaController.php';



try {

    $database = new Database();

    $db = $database->connect();

} catch (RuntimeException $e) {

    die("No se pudo conectar a la base de datos. Verifica que MySQL esté encendido y que la base beatcell esté importada.");

}



$controller = new PreguntaController($db);



$mensaje = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_gestion'], $token)) {

        $mensaje = ['tipo' => 'danger', 'texto' => 'La sesión del formulario expiró. Recarga la página.'];

    } else {

        $mensaje = $controller->procesarFormulario();

    }

}

$actividades = $controller->obtenerActividades();

// Ruta (curso / módulo / tema) de cada actividad para los filtros del selector.
$rutaActividades = [];

try {
    $stmtRutas = $db->query(
        "SELECT a.id_actividad,
                t.id_tema, t.nombre AS tema,
                m.id_modulo, m.nombre AS modulo,
                c.id_curso, c.nombre AS curso
         FROM actividades a
         INNER JOIN temas t ON t.id_tema = a.id_tema
         INNER JOIN modulos m ON m.id_modulo = t.id_modulo
         INNER JOIN cursos c ON c.id_curso = m.id_curso"
    );

    foreach ($stmtRutas->fetchAll(PDO::FETCH_ASSOC) as $filaRuta) {
        $rutaActividades[(int) $filaRuta['id_actividad']] = $filaRuta;
    }
} catch (Throwable $exRutas) {
    error_log('BeatCell - filtros de preguntas: ' . $exRutas->getMessage());
}

// Solo se ofrecen cursos, módulos y temas que tienen actividades en la lista.
$filtroCursos = [];
$filtroModulos = [];
$filtroTemas = [];

foreach ($actividades as $actFiltro) {
    $r = $rutaActividades[(int) $actFiltro['id_actividad']] ?? null;

    if ($r === null) {
        continue;
    }

    $filtroCursos[(int) $r['id_curso']] = (string) $r['curso'];
    $filtroModulos[(int) $r['id_modulo']] = [
        'nombre' => (string) $r['modulo'],
        'id_curso' => (int) $r['id_curso'],
        'curso' => (string) $r['curso'],
    ];
    $filtroTemas[(int) $r['id_tema']] = [
        'nombre' => (string) $r['tema'],
        'id_modulo' => (int) $r['id_modulo'],
        'id_curso' => (int) $r['id_curso'],
        'modulo' => (string) $r['modulo'],
    ];
}

asort($filtroCursos, SORT_NATURAL | SORT_FLAG_CASE);
uasort($filtroModulos, static fn(array $a, array $b): int => strnatcasecmp($a['nombre'], $b['nombre']));
uasort($filtroTemas, static fn(array $a, array $b): int => strnatcasecmp($a['nombre'], $b['nombre']));
$hf = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');



$idActividadSeleccionada = isset($_GET['id_actividad']) ? (int) $_GET['id_actividad'] : ($actividades[0]['id_actividad'] ?? null);

$preguntas = $controller->listarPorActividad($idActividadSeleccionada);



$preguntaEditar = null;

if (isset($_GET['editar'])) {

    $preguntaEditar = $controller->verDetalle((int)$_GET['editar']);

}

?>

<!DOCTYPE html>

<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestión de Preguntas - BeatCell</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

<link rel="stylesheet" href="../../public/assets/css/mensajes.css">
<link rel="stylesheet" href="../../public/assets/css/preguntas.css">
<link rel="stylesheet" href="../../public/assets/css/juego-pregunta.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/juego-pregunta.css') ?>">
<link rel="stylesheet" href="../../public/assets/css/preguntas-vista-previa.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/preguntas-vista-previa.css') ?>">
<style>
/* Filtros de curso / módulo / tema / actividad (franja superior oscura) */
.kh-topbar .kh-topbar-inner { flex-wrap: wrap !important; align-items: center !important; row-gap: 12px; }
.kh-topbar .kh-selector-actividad { flex: 1 1 100% !important; width: 100% !important; max-width: 100% !important; margin: 0 !important; }
.kh-topbar .kh-selector-actividad .card { margin: 0 !important; border: 0 !important; background: transparent !important; box-shadow: none !important; }
.kh-topbar .kh-selector-actividad .card-body { padding: 0 !important; }

.filtros-preguntas { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px 12px; align-items: end; margin: 0; }
.filtro-pregunta-campo { min-width: 0; }
.filtros-preguntas .form-label { display: block; margin: 0 0 4px; color: #dbe8ff !important; font-size: .76rem; font-weight: 700; letter-spacing: .03em; text-transform: uppercase; }
.filtros-preguntas .form-select { min-height: 38px; padding: 5px 30px 5px 10px; font-size: .88rem; text-overflow: ellipsis; }
.filtros-preguntas-pie { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; min-height: 0; }
.filtros-preguntas-pie small { color: #c3d5f7 !important; font-size: .8rem; }
.filtros-preguntas-pie small:empty { display: none; }
.boton-limpiar-filtros-preguntas { margin-left: auto; border: 1px solid #8fb6ff; background: rgb(255 255 255 / 10%); color: #e6f0ff; font-weight: 600; }
.boton-limpiar-filtros-preguntas:hover, .boton-limpiar-filtros-preguntas:focus-visible { background: #ffffff; color: #0b3f9e; border-color: #ffffff; }
.boton-limpiar-filtros-preguntas[hidden] { display: none; }

@media (max-width: 1100px) { .filtros-preguntas { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 560px)  { .filtros-preguntas { grid-template-columns: 1fr; } }
</style>
</head>

<body class="bg-light kh-body">
<?php $paginaActiva = 'preguntas.php'; require __DIR__ . '/_menu_gestion.php'; ?>



    <!-- ================= BARRA SUPERIOR ================= -->
    <header class="kh-topbar">

        <div class="kh-topbar-inner">

            <h1 class="kh-titulo"><i class="bi bi-question-circle-fill text-primary"></i> Gestión de Preguntas - BeatCell</h1>

            <!-- Seleccionar actividad -->

            <div class="kh-selector-actividad">

                <div class="card shadow-sm mb-4">

                    <div class="card-body">

                        <form method="GET" class="filtros-preguntas" id="form-filtro-actividad">

                            <div class="filtro-pregunta-campo">
                                <label for="filtro_curso" class="form-label">Curso</label>
                                <select id="filtro_curso" class="form-select">
                                    <option value="">Todos los cursos</option>
                                    <?php foreach ($filtroCursos as $idCursoF => $nombreCursoF): ?>
                                        <option value="<?= (int) $idCursoF ?>"><?= $hf($nombreCursoF) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="filtro-pregunta-campo">
                                <label for="filtro_modulo" class="form-label">Módulo</label>
                                <select id="filtro_modulo" class="form-select">
                                    <option value="">Todos los módulos</option>
                                    <?php foreach ($filtroModulos as $idModuloF => $moduloF): ?>
                                        <option value="<?= (int) $idModuloF ?>"
                                            data-curso="<?= (int) $moduloF['id_curso'] ?>"
                                            data-nombre="<?= $hf($moduloF['nombre']) ?>"
                                            data-curso-nombre="<?= $hf($moduloF['curso']) ?>"><?= $hf($moduloF['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="filtro-pregunta-campo">
                                <label for="filtro_tema" class="form-label">Tema</label>
                                <select id="filtro_tema" class="form-select">
                                    <option value="">Todos los temas</option>
                                    <?php foreach ($filtroTemas as $idTemaF => $temaF): ?>
                                        <option value="<?= (int) $idTemaF ?>"
                                            data-curso="<?= (int) $temaF['id_curso'] ?>"
                                            data-modulo="<?= (int) $temaF['id_modulo'] ?>"
                                            data-nombre="<?= $hf($temaF['nombre']) ?>"
                                            data-modulo-nombre="<?= $hf($temaF['modulo']) ?>"><?= $hf($temaF['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="filtro-pregunta-campo">
                                <label for="id_actividad" class="form-label">Actividad</label>
                                <select name="id_actividad" id="id_actividad" class="form-select" onchange="this.form.submit()">
                                    <option value="">-- Seleccione una Actividad --</option>
                                    <?php foreach ($actividades as $act): ?>
                                        <?php $rutaF = $rutaActividades[(int) $act['id_actividad']] ?? null; ?>
                                        <option value="<?= $act['id_actividad'] ?>"
                                            data-curso="<?= $rutaF ? (int) $rutaF['id_curso'] : '' ?>"
                                            data-modulo="<?= $rutaF ? (int) $rutaF['id_modulo'] : '' ?>"
                                            data-tema="<?= $rutaF ? (int) $rutaF['id_tema'] : '' ?>"
                                            <?= $idActividadSeleccionada == $act['id_actividad'] ? 'selected' : '' ?>>
                                            [Actividad #<?= $act['id_actividad'] ?>] <?= htmlspecialchars($act['titulo']) ?> (Tema: <?= htmlspecialchars($act['tema_nombre']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="filtros-preguntas-pie">
                                <small id="contador-filtro-actividad" role="status" aria-live="polite"></small>
                                <button type="button" class="btn btn-sm boton-limpiar-filtros-preguntas" id="limpiar-filtro-actividad" hidden>
                                    <i class="bi bi-x-circle"></i> Limpiar filtros
                                </button>
                            </div>

                        </form>

                    </div>

                </div>

            </div>


        </div>

    </header>



    <?php if ($mensaje): ?>

        <div class="kh-alertas">

            <div class="alert alert-<?= htmlspecialchars($mensaje['tipo'], ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show" role="alert">

                <?= nl2br(htmlspecialchars($mensaje['texto'], ENT_QUOTES, 'UTF-8')) ?>

                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>

            </div>

        </div>

    <?php endif; ?>



    <div class="kh-app">

        <!-- ================= PANEL IZQUIERDO: LISTADO ================= -->
        <aside class="kh-panel kh-panel-lista">

            <div class="kh-panel-cabecera">

                <h2><i class="bi bi-list-check"></i> Preguntas Registradas</h2>

                <a href="preguntas.php?id_actividad=<?= $idActividadSeleccionada ?>" class="kh-btn-nueva"><i class="bi bi-plus-lg"></i> Nueva</a>

            </div>

            <div class="kh-lista-scroll">

                        <?php if (empty($preguntas)): ?>

                            <p class="text-muted text-center py-4 kh-vacio">No hay preguntas para esta actividad.</p>

                        <?php else: ?>

                            <div class="accordion" id="accordionPreguntas">

                                <?php foreach ($preguntas as $preg): $conOpciones = $controller->verDetalle($preg['id_pregunta']); ?>

                                    <div class="accordion-item mb-2">

                                        <h2 class="accordion-header" id="heading<?= $preg['id_pregunta'] ?>">

                                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?= $preg['id_pregunta'] ?>">

                                                <span class="badge bg-primary me-2">#<?= $preg['id_pregunta'] ?></span>

                                                <span class="badge bg-info text-dark me-2"><?= htmlspecialchars($preg['tipo']) ?></span>

                                                <strong class="me-auto"><?= htmlspecialchars(mb_substr($preg['pregunta'], 0, 50)) ?>...</strong>

                                                <span class="badge bg-secondary ms-2"><?= (int) $preg['puntos'] ?> pts</span>

                                                <?php if ($preg['estado'] === 'Inactivo'): ?><span class="badge bg-dark ms-1">Inactiva</span><?php endif; ?>

                                            </button>

                                        </h2>

                                        <div id="collapse<?= $preg['id_pregunta'] ?>" class="accordion-collapse collapse" data-bs-parent="#accordionPreguntas">

                                            <div class="accordion-body">

                                                <p><strong>Enunciado:</strong> <?= htmlspecialchars($preg['pregunta']) ?></p>

                                                <?php if (!empty($preg['imagen'])): ?>
                                                    <div class="mb-3 p-2 bg-light border rounded">
                                                        <span class="small fw-bold text-muted d-block mb-1"><i class="bi bi-image"></i> Imagen del Enunciado:</span>
                                                        <img src="../../public/assets/img/preguntas/<?= htmlspecialchars(basename($preg['imagen']), ENT_QUOTES, 'UTF-8') ?>" alt="Imagen del enunciado" class="img-thumbnail" style="max-height: 200px; max-width: 100%;">
                                                    </div>
                                                <?php endif; ?>



                                                <?php 

                                                $audioPregunta = $conOpciones['audio'] ?? $preg['audio'] ?? null;

                                                if (!empty($audioPregunta)): 

                                                ?>

                                                    <div class="mb-3 p-2 bg-light border rounded">

                                                        <span class="small fw-bold text-muted d-block mb-1"><i class="bi bi-volume-up-fill"></i> Audio del Enunciado:</span>

                                                        <audio controls style="max-width: 100%; height: 35px;">

                                                            <source src="../../public/assets/audio/preguntas/<?= htmlspecialchars($audioPregunta) ?>">

                                                            Tu navegador no soporta el reproductor de audio.

                                                        </audio>

                                                    </div>

                                                <?php endif; ?>



                                                <?php if (!empty($preg['explicacion'])): ?>

                                                    <p><strong>Explicación:</strong> <?= htmlspecialchars($preg['explicacion']) ?></p>

                                                <?php endif; ?>



                                                <?php if (JuegoActividad::esTipoPregunta($preg['tipo'])): ?>
                                                    <h6 class="fw-bold mt-3"><?= htmlspecialchars(JuegoActividad::ETIQUETAS_PREGUNTA[$preg['tipo']] ?? 'Juego', ENT_QUOTES, 'UTF-8') ?> — contenido:</h6>
                                                    <ul class="list-group mb-3">
                                                        <?php foreach (JuegoActividad::respuestaCorrectaTexto($preg['tipo'], $preg['configuracion_juego'] ?? null) as $lineaJuego): ?>
                                                            <li class="list-group-item"><?= htmlspecialchars($lineaJuego, ENT_QUOTES, 'UTF-8') ?></li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                <?php else: ?>
                                                <h6 class="fw-bold mt-3">Opciones / Respuesta:</h6>

                                                <ul class="list-group mb-3">

                                                    <?php foreach ($conOpciones['opciones'] as $opcion): ?>

                                                        <li class="list-group-item d-flex justify-content-between align-items-center <?= $opcion['correcta'] ? 'list-group-item-success' : '' ?>">

                                                            <div>

                                                                <?php if (!empty($opcion['texto'])): ?>

                                                                    <span><?= htmlspecialchars($opcion['texto']) ?></span><br>

                                                                <?php endif; ?>

                                                                <?php if (!empty($opcion['imagen'])): ?>

                                                                    <img src="../../public/assets/img/preguntas/<?= htmlspecialchars($opcion['imagen']) ?>" alt="Imagen opción" class="img-thumbnail mt-1" style="max-height: 80px;">

                                                                <?php endif; ?>

                                                            </div>

                                                            <?php if ($opcion['correcta']): ?>

                                                                <span class="badge bg-success"><i class="bi bi-check-circle"></i> Correcta</span>

                                                            <?php endif; ?>

                                                        </li>

                                                    <?php endforeach; ?>

                                                </ul>
                                                <?php endif; ?>



                                                <div class="d-flex justify-content-end gap-2">

                                                    <a href="preguntas.php?id_actividad=<?= $idActividadSeleccionada ?>&editar=<?= $preg['id_pregunta'] ?>" class="btn btn-sm btn-warning"><i class="bi bi-pencil"></i> Editar</a>



                                                    <form method="POST" action="preguntas.php?id_actividad=<?= $idActividadSeleccionada ?>" data-confirmar='¿Eliminar pregunta?' style="display:inline;">

                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_gestion'], ENT_QUOTES, 'UTF-8') ?>">

                                                        <input type="hidden" name="accion" value="eliminar">

                                                        <input type="hidden" name="id_pregunta" value="<?= $preg['id_pregunta'] ?>">

                                                        <button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash"></i> Eliminar</button>

                                                    </form>

                                                </div>

                                            </div>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

            </div>

        </aside>



        <!-- ============ FORMULARIO ÚNICO (panel central + panel derecho) ============ -->
        <form method="POST" class="kh-form" action="preguntas.php?id_actividad=<?= $idActividadSeleccionada ?>" enctype="multipart/form-data">

            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_gestion'], ENT_QUOTES, 'UTF-8') ?>">

            <input type="hidden" name="accion" value="<?= $preguntaEditar ? 'actualizar' : 'crear' ?>">

            <?php if ($preguntaEditar): ?>

                <input type="hidden" name="id_pregunta" value="<?= $preguntaEditar['id_pregunta'] ?>">

            <?php endif; ?>



            <!-- ================= PANEL CENTRAL: EDICIÓN ================= -->
            <section class="kh-panel kh-panel-editor">

                <div class="kh-panel-cabecera">

                    <h2><i class="bi bi-plus-circle"></i> <?= $preguntaEditar ? 'Editar Pregunta #' . $preguntaEditar['id_pregunta'] : 'Nueva Pregunta' ?></h2>

                </div>

                <div class="kh-panel-cuerpo">

                    <div class="kh-editor-enunciado">

                        <label for="pregunta" class="form-label fw-bold">Enunciado</label>

                        <textarea name="pregunta" id="pregunta" rows="3" class="form-control" required><?= htmlspecialchars($preguntaEditar['pregunta'] ?? '') ?></textarea>

                    </div>



                    <div class="kh-medios">

                        <div class="mb-3">

                            <label for="imagen" class="form-label fw-bold">Imagen del enunciado (opcional)</label>

                            <?php if (!empty($preguntaEditar['imagen'])): ?>

                                <div class="mb-2">

                                    <img src="../../public/assets/img/preguntas/<?= htmlspecialchars(basename($preguntaEditar['imagen']), ENT_QUOTES, 'UTF-8') ?>" alt="Imagen actual del enunciado" class="img-thumbnail" style="max-height: 140px;">

                                    <input type="hidden" name="imagen_actual_pregunta" value="<?= htmlspecialchars(basename($preguntaEditar['imagen']), ENT_QUOTES, 'UTF-8') ?>">

                                </div>

                            <?php endif; ?>

                            <input type="file" name="imagen" id="imagen" class="form-control" accept="image/*">

                            <div class="form-text small text-muted">Puedes adjuntar una imagen que acompañe el enunciado.</div>

                        </div>



                        <!-- Campo de Audio para la Pregunta (Visible cuando tipo === 'audio') -->

                        <div class="mb-3" id="contenedor-audio-pregunta" style="display: none;">

                            <label for="audio_pregunta" class="form-label fw-bold"><i class="bi bi-volume-up-fill text-primary"></i> Archivo de Audio de la Pregunta</label>

                            <?php if (!empty($preguntaEditar['audio'])): ?>

                                <div class="mb-2 p-2 border rounded bg-white">

                                    <audio controls style="max-width: 100%; height: 35px;">

                                        <source src="../../public/assets/audio/preguntas/<?= htmlspecialchars($preguntaEditar['audio'], ENT_QUOTES, 'UTF-8') ?>">

                                        Tu navegador no soporta el reproductor de audio.

                                    </audio>

                                    <input type="hidden" name="audio_actual_pregunta" value="<?= htmlspecialchars($preguntaEditar['audio'], ENT_QUOTES, 'UTF-8') ?>">

                                </div>

                            <?php endif; ?>

                            <input type="file" name="audio_pregunta" id="audio_pregunta" class="form-control" accept="audio/*">

                            <div class="form-text small text-muted">Sube el archivo de audio que escuchará el estudiante como enunciado.</div>

                        </div>



                        <div class="mb-3" id="contenedor-video-pregunta" style="display:none;">
                            <label class="form-label fw-bold" for="video_url">Video de la pregunta</label>
                            <?php if (!empty($preguntaEditar['video_url'])): ?>
                                <p class="small">Video actual: <?= htmlspecialchars($preguntaEditar['video_url'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                            <input type="url" name="video_url" id="video_url" class="form-control mb-2" placeholder="https://www.youtube.com/watch?v=..." value="<?= htmlspecialchars((isset($preguntaEditar['video_url']) && preg_match('~^https://~i', $preguntaEditar['video_url'])) ? $preguntaEditar['video_url'] : '', ENT_QUOTES, 'UTF-8') ?>">
                            <div class="form-text">Pega un enlace HTTPS del video (YouTube, Drive, etc.).</div>
                        </div>

                    </div>



                    <!-- Editor de juegos (relacionar, memorama, ahorcado, sopa): visible solo para esos tipos -->
                    <div class="kh-juego" id="contenedor-juego-pregunta" style="display:none;">
                        <hr>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold mb-0" id="label-juego">Contenido del juego</label>
                            <div class="d-flex gap-2">
                                <button type="button" id="btn-vista-previa" class="btn btn-sm btn-primary"><i class="bi bi-eye"></i> Vista previa</button>
                                <button type="button" id="btn-agregar-fila-juego" class="btn btn-sm btn-outline-success"><i class="bi bi-plus"></i> Añadir fila</button>
                            </div>
                        </div>
                        <p class="form-text" id="ayuda-juego"></p>
                        <div class="row g-2 align-items-end mb-3" id="bloque-puntos-acierto" style="display:none;">
                            <div class="col-sm-5">
                                <label class="form-label small fw-bold" for="juego-puntos-acierto">Puntos por cada acierto</label>
                                <input type="number" class="form-control" id="juego-puntos-acierto" name="juego_puntos_acierto" min="1" max="100" value="1">
                            </div>
                            <div class="col-sm-7">
                                <p class="form-text mb-0" id="resumen-puntos-juego"></p>
                            </div>
                        </div>
                        <div id="filas-juego"></div>
                    </div>
                    <div class="kh-respuestas">

                        <hr>

                        <div class="d-flex justify-content-between align-items-center mb-2 kh-respuestas-cab">

                            <label class="form-label fw-bold mb-0" id="label-opciones">Opciones y Respuesta Correcta</label>

                            <button type="button" id="btn-agregar-opcion" class="btn btn-sm btn-outline-success" onclick="agregarOpcion()"><i class="bi bi-plus"></i> Añadir Opción</button>

                        </div>



                        <div id="contenedor-opciones" class="mb-3">

                            <!-- Se renderiza dinámicamente mediante JS -->

                        </div>

                    </div>

                </div>

            </section>



            <!-- ================= PANEL DERECHO: PROPIEDADES ================= -->
            <aside class="kh-panel kh-panel-props">

                <div class="kh-panel-cabecera">

                    <h2><i class="bi bi-sliders"></i> Propiedades</h2>

                </div>

                <div class="kh-props-scroll">

                    <div class="mb-3">

                        <label for="form_id_actividad" class="form-label fw-bold">Asociar a Actividad</label>

                        <select name="id_actividad" id="form_id_actividad" class="form-select" required>

                            <?php foreach ($actividades as $act): ?>

                                <option value="<?= $act['id_actividad'] ?>" <?= ($preguntaEditar ? $preguntaEditar['id_actividad'] : $idActividadSeleccionada) == $act['id_actividad'] ? 'selected' : '' ?>>

                                    <?= htmlspecialchars($act['titulo']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>



                    <div class="row">

                        <div class="col-md-6 mb-3">

                            <label for="tipo" class="form-label fw-bold">Tipo</label>

                            <select name="tipo" id="tipo" class="form-select" onchange="cambiarTipoPregunta()">

                                <option value="verdadero_falso" <?= ($preguntaEditar['tipo'] ?? '') === 'verdadero_falso' ? 'selected' : '' ?>>Verdadero / Falso</option>

                                <option value="completar" <?= ($preguntaEditar['tipo'] ?? '') === 'completar' ? 'selected' : '' ?>>Completar</option>

                                <option value="imagen" <?= ($preguntaEditar['tipo'] ?? '') === 'imagen' ? 'selected' : '' ?>>Imagen</option>

                                <option value="audio" <?= ($preguntaEditar['tipo'] ?? '') === 'audio' ? 'selected' : '' ?>>Audio</option>
                                <option value="opcion_multiple" <?= ($preguntaEditar['tipo'] ?? '') === 'opcion_multiple' ? 'selected' : '' ?>>Opción múltiple</option>
                                <option value="video" <?= ($preguntaEditar['tipo'] ?? '') === 'video' ? 'selected' : '' ?>>Video</option>
                                <optgroup label="Juegos">
                                    <?php foreach (JuegoActividad::ETIQUETAS_PREGUNTA as $valorJuego => $etiquetaJuego): ?>
                                        <option value="<?= htmlspecialchars($valorJuego, ENT_QUOTES, 'UTF-8') ?>" <?= ($preguntaEditar['tipo'] ?? '') === $valorJuego ? 'selected' : '' ?>><?= htmlspecialchars($etiquetaJuego, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </optgroup>

                            </select>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label for="puntos" class="form-label fw-bold">Puntos</label>

                            <input type="number" name="puntos" id="puntos" class="form-control" value="<?= (int) ($preguntaEditar['puntos'] ?? 1) ?>" min="1" required>

                        </div>

                    </div>



                    <div class="mb-3" id="contenedor-tipo-respuesta-video" style="display:none;">
                        <label for="tipo_respuesta" class="form-label fw-bold">Tipo de respuesta del video</label>
                        <select name="tipo_respuesta" id="tipo_respuesta" class="form-select" onchange="cambiarTipoPregunta(true)">
                            <option value="opcion_multiple" <?= ($preguntaEditar['tipo_respuesta'] ?? 'opcion_multiple') === 'opcion_multiple' ? 'selected' : '' ?>>Opciones</option>
                            <option value="verdadero_falso" <?= ($preguntaEditar['tipo_respuesta'] ?? '') === 'verdadero_falso' ? 'selected' : '' ?>>Verdadero / Falso</option>
                            <option value="completar" <?= ($preguntaEditar['tipo_respuesta'] ?? '') === 'completar' ? 'selected' : '' ?>>Completar</option>
                        </select>
                    </div>

                    <div class="mb-3" id="contenedor-seleccion-multiple" style="display:none;">
                        <input type="hidden" name="seleccion_multiple" value="0">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="seleccion_multiple" id="seleccion_multiple" value="1" <?= !empty($preguntaEditar['seleccion_multiple']) ? 'checked' : '' ?> onchange="actualizarModoSeleccion()">
                            <label class="form-check-label" for="seleccion_multiple">Permitir varias respuestas correctas</label>
                        </div>
                    </div>



                    <div class="mb-3">

                        <label for="estado" class="form-label fw-bold">Estado</label>

                        <select name="estado" id="estado" class="form-select">

                            <option value="Activo" <?= ($preguntaEditar['estado'] ?? 'Activo') === 'Activo' ? 'selected' : '' ?>>Activo</option>

                            <option value="Inactivo" <?= ($preguntaEditar['estado'] ?? 'Activo') === 'Inactivo' ? 'selected' : '' ?>>Inactivo</option>

                        </select>

                    </div>



                    <div class="mb-3">

                        <label for="explicacion" class="form-label fw-bold">Explicación / Retroalimentación</label>

                        <textarea name="explicacion" id="explicacion" rows="2" class="form-control"><?= htmlspecialchars($preguntaEditar['explicacion'] ?? '') ?></textarea>

                    </div>

                </div>

                <div class="kh-acciones">

                    <div class="d-grid gap-2">

                        <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> <?= $preguntaEditar ? 'Actualizar Pregunta' : 'Guardar Pregunta' ?></button>

                        <?php if ($preguntaEditar): ?>

                            <a href="preguntas.php?id_actividad=<?= $idActividadSeleccionada ?>" class="btn btn-secondary">Cancelar</a>

                        <?php endif; ?>

                    </div>

                </div>

            </aside>

        </form>

    </div>



    <!-- Vista previa del juego tal como lo ve el estudiante (usa los datos del formulario, sin guardar) -->
    <div class="modal fade" id="modalVistaPrevia" tabindex="-1" aria-labelledby="vp-titulo" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content vp-contenido">
                <div class="modal-header vp-cabecera">
                    <h5 class="modal-title" id="vp-titulo">Vista previa del estudiante</h5>
                    <span class="vp-insignia" id="vp-tipo"></span>
                    <div class="vp-dispositivos" role="group" aria-label="Tamaño de pantalla">
                        <button type="button" class="activo" data-vp-dispositivo="computadora"><i class="bi bi-display"></i> Computadora</button>
                        <button type="button" data-vp-dispositivo="telefono"><i class="bi bi-phone"></i> Celular</button>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="vp-barra" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                <div class="modal-body">
                    <div class="vp-escenario" id="vp-escenario" data-dispositivo="computadora">
                        <div class="vp-pantalla">
                            <h2 class="vp-enunciado" id="vp-enunciado"></h2>
                            <div class="vp-juego" id="vp-juego"></div>
                            <p class="vp-resultado" id="vp-resultado" hidden></p>
                        </div>
                    </div>
                    <p class="vp-nota">Es una simulación con los datos actuales del formulario (aún sin guardar). Puedes jugarlo. La sopa de letras y el crucigrama se arman de nuevo cada vez.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn vp-boton-celeste" id="vp-comprobar" hidden><i class="bi bi-check2-circle"></i> Comprobar respuestas</button>
                    <button type="button" class="btn vp-boton" id="vp-reiniciar"><i class="bi bi-arrow-repeat"></i> Reiniciar</button>
                    <button type="button" class="btn vp-boton" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../../public/assets/js/preguntas-juegos.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/preguntas-juegos.js') ?>"></script>
<script src="../../public/assets/js/juego-pregunta.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/juego-pregunta.js') ?>"></script>
<script src="../../public/assets/js/preguntas-vista-previa.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/preguntas-vista-previa.js') ?>"></script>

<script>

     <?php

    // Normalización del tipo para garantizar coincidencia con el <select>

    $tipoRaw = strtolower(trim($preguntaEditar['tipo'] ?? 'verdadero_falso'));

    if (JuegoActividad::esTipoPregunta($tipoRaw)) {$tipoNormalizado = $tipoRaw;
    } elseif (strpos($tipoRaw, 'verdadero') !== false) {$tipoNormalizado = 'verdadero_falso';

    } elseif (strpos($tipoRaw, 'completar') !== false) {$tipoNormalizado = 'completar';

    } elseif (strpos($tipoRaw, 'imagen') !== false) {$tipoNormalizado = 'imagen';

    } elseif (strpos($tipoRaw, 'audio') !== false) {$tipoNormalizado = 'audio';
    } elseif (strpos($tipoRaw, 'video') !== false) {$tipoNormalizado = 'video';
    } elseif (strpos($tipoRaw, 'opcion_multiple') !== false) {$tipoNormalizado = 'opcion_multiple';

    } else {

        $tipoNormalizado = 'verdadero_falso';

    }

    ?>



    // array_values() garantiza que json_encode devuelva un Array [] y no un Objeto {}

    const opcionesRaw = <?= json_encode(array_values($preguntaEditar['opciones'] ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    const opcionesExistentes = Array.isArray(opcionesRaw) ? opcionesRaw : Object.values(opcionesRaw || {});

    const tipoActual = <?= json_encode($tipoNormalizado) ?>;
    // Filas del juego al editar una pregunta de tipo juego (vacío si no aplica).
    const juegoPuntosAcierto = <?= (int) (JuegoActividad::esTipoPregunta((string) ($preguntaEditar['tipo'] ?? ''))
        ? JuegoActividad::puntosPorAcierto((string) $preguntaEditar['tipo'], $preguntaEditar['configuracion_juego'] ?? null, (int) ($preguntaEditar['puntos'] ?? 1))
        : 1) ?>;
    const juegoFilasIniciales = <?= json_encode(
        JuegoActividad::filasEditor((string) ($preguntaEditar['tipo'] ?? ''), $preguntaEditar['configuracion_juego'] ?? null),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    ) ?>;



    function esc(valor) {

        return String(valor ?? '')

            .replace(/&/g, '&amp;')

            .replace(/"/g, '&quot;')

            .replace(/</g, '&lt;')

            .replace(/>/g, '&gt;');

    }



    document.addEventListener("DOMContentLoaded", function() {

        const selectTipo = document.getElementById('tipo');

        if (selectTipo) {

            selectTipo.value = tipoActual;

        }

        cambiarTipoPregunta(true);

    });



    function cambiarTipoPregunta(cargarDatos = false) {

        const tipo = document.getElementById('tipo').value;
        const esVideo = tipo === 'video';
        const tipoEfectivo = esVideo ? (document.getElementById('tipo_respuesta')?.value || 'opcion_multiple') : tipo;
        const selectorVideo = document.getElementById('contenedor-tipo-respuesta-video');
        if (selectorVideo) selectorVideo.style.display = esVideo ? 'block' : 'none';

        const contenedor = document.getElementById('contenedor-opciones');

        const btnAgregar = document.getElementById('btn-agregar-opcion');

        const labelOpciones = document.getElementById('label-opciones');

        const contenedorAudioPregunta = document.getElementById('contenedor-audio-pregunta');
        const contenedorVideo = document.getElementById('contenedor-video-pregunta');
        const contenedorMultiple = document.getElementById('contenedor-seleccion-multiple');
        if (contenedorVideo) contenedorVideo.style.display = tipo === 'video' ? 'block' : 'none';
        if (contenedorMultiple) contenedorMultiple.style.display = (esVideo ? tipoEfectivo === 'opcion_multiple' : ['audio','imagen','opcion_multiple'].includes(tipo)) ? 'block' : 'none';



        if (!contenedor) return;



        // Mostrar u ocultar campo de audio del enunciado

        if (contenedorAudioPregunta) {

            contenedorAudioPregunta.style.display = (tipo === 'audio') ? 'block' : 'none';

        }



        contenedor.innerHTML = '';
        // Juegos: se oculta el bloque de opciones y se muestra su propio editor.
        const esJuego = EditorJuegoPregunta.esJuego(tipo);
        const bloqueRespuestas = document.querySelector('.kh-respuestas');
        if (bloqueRespuestas) bloqueRespuestas.style.display = esJuego ? 'none' : '';
        EditorJuegoPregunta.mostrar(esJuego ? tipo : null, (cargarDatos && tipo === tipoActual) ? juegoFilasIniciales : [], (cargarDatos && tipo === tipoActual) ? juegoPuntosAcierto : 1);
        if (esJuego) {
            if (btnAgregar) btnAgregar.style.display = 'none';
            return;
        }



        if (tipoEfectivo === 'verdadero_falso') {

            if (btnAgregar) btnAgregar.style.display = 'none';

            if (labelOpciones) labelOpciones.textContent = 'Indique la Respuesta Correcta';



            let esVerdaderoCorrecta = true;

            let esFalsoCorrecta = false;



            if (cargarDatos && opcionesExistentes.length >= 2) {

                esVerdaderoCorrecta = opcionesExistentes.find(o => String(o.texto).trim().toLowerCase() === 'verdadero')?.correcta == 1;

                esFalsoCorrecta = opcionesExistentes.find(o => String(o.texto).trim().toLowerCase() === 'falso')?.correcta == 1;

            }



            const idVerdadero = opcionesExistentes.find(o => String(o.texto).trim().toLowerCase() === 'verdadero')?.id_opcion ?? '';

            const idFalso = opcionesExistentes.find(o => String(o.texto).trim().toLowerCase() === 'falso')?.id_opcion ?? '';



            contenedor.innerHTML = `

                <div class="form-check mb-2 p-2 border rounded bg-white">

                    <input class="form-check-input ms-1 me-2" type="radio" name="opciones[correcta_vf]" id="vf_verdadero" value="Verdadero" ${esVerdaderoCorrecta ? 'checked' : ''} required>

                    <label class="form-check-label fw-bold" for="vf_verdadero">Verdadero</label>

                    <input type="hidden" name="opciones[texto][0]" value="Verdadero">

                    <input type="hidden" name="opciones[correcta][0]" value="${esVerdaderoCorrecta ? '1' : '0'}">

                    <input type="hidden" name="opciones[id_opcion][0]" value="${idVerdadero}">

                </div>

                <div class="form-check mb-2 p-2 border rounded bg-white">

                    <input class="form-check-input ms-1 me-2" type="radio" name="opciones[correcta_vf]" id="vf_falso" value="Falso" ${esFalsoCorrecta ? 'checked' : ''} required>

                    <label class="form-check-label fw-bold" for="vf_falso">Falso</label>

                    <input type="hidden" name="opciones[texto][1]" value="Falso">

                    <input type="hidden" name="opciones[correcta][1]" value="${esFalsoCorrecta ? '1' : '0'}">

                    <input type="hidden" name="opciones[id_opcion][1]" value="${idFalso}">

                </div>

            `;



            document.querySelectorAll('input[name="opciones[correcta_vf]"]').forEach((radio, idx) => {

                radio.addEventListener('change', function() {
            if (document.getElementById('seleccion_multiple')?.checked) { sincronizarCorrectas(); return; }

                    document.querySelectorAll('input[name^="opciones[correcta]"]').forEach(inp => inp.value = "0");

                    const targetInput = document.querySelector(`input[name="opciones[correcta][${idx}]"]`);

                    if (targetInput) targetInput.value = "1";

                });

            });



        } else if (tipoEfectivo === 'completar') {

            if (btnAgregar) btnAgregar.style.display = 'none';

            if (labelOpciones) labelOpciones.textContent = 'Respuesta Correcta (Palabra o frase esperada)';



            let textoRespuesta = '';

            if (cargarDatos && opcionesExistentes.length > 0) {

                textoRespuesta = opcionesExistentes[0].texto || '';

            }

            const idRespuesta = opcionesExistentes[0]?.id_opcion ?? '';



            contenedor.innerHTML = `

                <div class="input-group mb-2">

                    <input type="text" name="opciones[texto][0]" class="form-control" placeholder="Escribe la respuesta correcta..." value="${esc(textoRespuesta)}" required>

                    <input type="hidden" name="opciones[correcta][0]" value="1">

                    <input type="hidden" name="opciones[id_opcion][0]" value="${idRespuesta}">

                </div>

            `;



        } else if (tipo === 'audio' || tipo === 'video' || tipo === 'opcion_multiple') {

            if (btnAgregar) btnAgregar.style.display = 'inline-block';

            if (labelOpciones) labelOpciones.textContent = 'Opciones y Respuesta Correcta';



            if (cargarDatos && opcionesExistentes.length > 0) {

                opcionesExistentes.forEach((op, idx) => {

                    crearFilaOpcion(idx, op.texto, op.correcta == 1, op.imagen || '', false, op.id_opcion);

                });

            } else {

                crearFilaOpcion(0, '', false, '', false, 0);

                crearFilaOpcion(1, '', false, '', false, 0);

            }



        } else if (tipo === 'imagen') {

            if (btnAgregar) btnAgregar.style.display = 'inline-block';

            if (labelOpciones) labelOpciones.textContent = 'Opciones con Imágenes y Respuesta Correcta';



            if (cargarDatos && opcionesExistentes.length > 0) {

                opcionesExistentes.forEach((op, idx) => {

                    crearFilaOpcion(idx, op.texto, op.correcta == 1, op.imagen || '', true, op.id_opcion);

                });

            } else {

                crearFilaOpcion(0, '', false, '', true, 0);

                crearFilaOpcion(1, '', false, '', true, 0);

            }

        }

    }



    function actualizarModoSeleccion() {
        const multiple = document.getElementById('seleccion_multiple')?.checked;
        const checks = document.querySelectorAll('.opcion-item input[name="opciones[correcta_radio]"]');
        checks.forEach((input) => { input.type = multiple ? 'checkbox' : 'radio'; });
        if (!multiple) {
            let elegido = false;
            checks.forEach((input) => {
                if (input.checked && !elegido) elegido = true;
                else input.checked = false;
            });
        }
        sincronizarCorrectas();
    }

    function sincronizarCorrectas() {
        document.querySelectorAll('.opcion-item').forEach(item => {
            const input = item.querySelector('input[name="opciones[correcta_radio]"]');
            const hidden = item.querySelector('input[name^="opciones[correcta]"]');
            if (input && hidden) hidden.value = input.checked ? '1' : '0';
        });
    }

    // Verificar la respuesta correcta antes de enviar el formulario.
    document.querySelector('form[enctype="multipart/form-data"]')?.addEventListener('submit', function (evento) {
        const tipo = document.getElementById('tipo').value;
        if (EditorJuegoPregunta.esJuego(tipo) || tipo === 'completar' || tipo === 'verdadero_falso' || (tipo === 'video' && ['completar', 'verdadero_falso'].includes(document.getElementById('tipo_respuesta')?.value))) return;
        sincronizarCorrectas();
        const opciones = [...document.querySelectorAll('.opcion-item input[name="opciones[correcta_radio]"]')];
        if (opciones.length < 2 || !opciones.some(op => op.checked)) {
            evento.preventDefault();
            alert('Agrega al menos dos opciones y marca una respuesta correcta.');
        }
    });

    // Los archivos se suben uno a uno (peticiones pequeñas) y el formulario se envía como texto normal.
    (function () {
        const form = document.querySelector('form[enctype="multipart/form-data"]');
        if (!form) return;
        let listo = false;

        const destino = (input) => {
            if (input.name === 'imagen') return ['imagen', 'imagen_subida'];
            if (input.name === 'audio_pregunta') return ['audio', 'audio_subido'];
            const mj = input.name.match(/^juego\[imagen\]\[(\d+)\]$/);
            if (mj) return ['imagen', `juego[imagen_subida][${mj[1]}]`];
            const m = input.name.match(/^opciones\[imagen\]\[(\d+)\]$/);
            return m ? ['imagen', `opciones[imagen_subida][${m[1]}]`] : null;
        };

        form.addEventListener('submit', async function (e) {
            if (listo || e.defaultPrevented) return;
            e.preventDefault();
            const csrf = form.querySelector('[name="csrf_token"]').value;
            const botones = form.querySelectorAll('button[type="submit"]');
            botones.forEach(b => b.disabled = true);

            const aBase64 = (archivo) => new Promise((ok, fallo) => {
                const lector = new FileReader();
                lector.onload = () => ok(String(lector.result).split(',')[1] || '');
                lector.onerror = () => fallo(new Error('No se pudo leer el archivo.'));
                lector.readAsDataURL(archivo);
            });

            for (const input of form.querySelectorAll('input[type="file"]')) {
                const d = destino(input);
                if (!d || !input.files.length) continue;
                try {
                    const archivo = input.files[0];
                    const cuerpo = new URLSearchParams();
                    cuerpo.append('csrf_token', csrf);
                    cuerpo.append('tipo', d[0]);
                    cuerpo.append('nombre', archivo.name);
                    cuerpo.append('datos', await aBase64(archivo));
                    const r = await fetch('subir_pregunta_archivo.php', { method: 'POST', body: cuerpo, credentials: 'same-origin' });
                    const texto = await r.text();
                    let j;
                    try { j = JSON.parse(texto); }
                    catch (_) { throw new Error('El servidor respondió HTTP ' + r.status + ' (no es JSON): ' + texto.replace(/<[^>]*>/g, ' ').trim().slice(0, 120)); }
                    if (!r.ok) throw new Error(j.error || 'Error al subir el archivo.');
                    const oculto = document.createElement('input');
                    oculto.type = 'hidden'; oculto.name = d[1]; oculto.value = j.nombre;
                    form.appendChild(oculto);
                } catch (err) {
                    alert(err.message || 'No se pudo subir el archivo.');
                    botones.forEach(b => b.disabled = false);
                    return;
                }
            }
            form.querySelectorAll('input[type="file"]').forEach(i => i.disabled = true);
            form.enctype = 'application/x-www-form-urlencoded';
            listo = true;
            form.submit();
        });
    })();

    function agregarOpcion() {

        const contadorOpciones = document.querySelectorAll('.opcion-item').length;

        const tipo = document.getElementById('tipo').value;

        crearFilaOpcion(

            contadorOpciones, 

            '', 

            false, 

            '', 

            tipo === 'imagen', 

            0

        );

    }



    function crearFilaOpcion(index, texto = '', correcta = false, imagen = '', mostrarImagen = false, idOpcion = 0) {

        const contenedor = document.getElementById('contenedor-opciones');

        const div = document.createElement('div');

        div.className = 'mb-3 border p-3 rounded bg-white opcion-item';



        let imagenActualHtml = '';

        if (imagen) {

            imagenActualHtml = `

                <div class="mb-2">

                    <img src="../../public/assets/img/preguntas/${esc(imagen)}" alt="Vista previa" class="img-thumbnail" style="max-height: 60px;">

                    <input type="hidden" name="opciones[imagen_actual][${index}]" value="${esc(imagen)}">

                </div>

            `;

        }



        let inputImagenHtml = '';

        if (mostrarImagen) {

            inputImagenHtml = `

                ${imagenActualHtml}

                <div class="mb-1">

                    <label class="form-label small text-muted">Subir imagen para la opción:</label>

                    <input type="file" name="opciones[imagen][${index}]" class="form-control form-control-sm" accept="image/*">

                </div>

            `;

        }



        div.innerHTML = `

            <div class="d-flex justify-content-between align-items-center mb-2">

                <div class="form-check">

                    <input class="form-check-input" type="${document.getElementById('seleccion_multiple')?.checked ? 'checkbox' : 'radio'}" name="opciones[correcta_radio]" value="${index}" ${correcta ? 'checked' : ''} id="chk_${index}">

                    <label class="form-check-label fw-bold" for="chk_${index}">Marcar como Correcta</label>

                    <input type="hidden" name="opciones[correcta][${index}]" value="${correcta ? '1' : '0'}">

                    <input type="hidden" name="opciones[id_opcion][${index}]" value="${idOpcion}">

                </div>

                <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('.opcion-item').remove(); actualizarIndices();"><i class="bi bi-trash"></i> Eliminar</button>

            </div>

            <div class="mb-2">

                <input type="text" name="opciones[texto][${index}]" class="form-control" placeholder="${mostrarImagen ? 'Texto de la opción (Opcional si se usa imagen)' : 'Texto de la opción'}" value="${esc(texto)}" ${mostrarImagen ? '' : 'required'}>

            </div>

            ${inputImagenHtml}

        `;

        contenedor.appendChild(div);



        const radio = div.querySelector('input[name="opciones[correcta_radio]"]');

        radio.addEventListener('change', function() {
            if (document.getElementById('seleccion_multiple')?.checked) { sincronizarCorrectas(); return; }

            document.querySelectorAll('.opcion-item').forEach((item) => {

                const hid = item.querySelector('input[name^="opciones[correcta]"]');

                const rad = item.querySelector('input[name="opciones[correcta_radio]"]');

                if (hid && rad) {

                    hid.value = rad.checked ? '1' : '0';

                }

            });

        });

    }



    function actualizarIndices() {

        document.querySelectorAll('.opcion-item').forEach((item, newIndex) => {

            const radio = item.querySelector('input[name="opciones[correcta_radio]"]');

            const hiddenCorrecta = item.querySelector('input[name^="opciones[correcta]"]');

            const hiddenIdOpcion = item.querySelector('input[name^="opciones[id_opcion]"]');

            const inputTexto = item.querySelector('input[name^="opciones[texto]"]');

            const hiddenImagenActual = item.querySelector('input[name^="opciones[imagen_actual]"]');

            const inputFileImagen = item.querySelector('input[type="file"][name*="[imagen]"]');

            const label = item.querySelector('.form-check-label');



            if (radio) {

                radio.id = `chk_${newIndex}`;

                radio.value = newIndex;

            }

            if (label) {

                label.setAttribute('for', `chk_${newIndex}`);

            }

            if (hiddenCorrecta) {

                hiddenCorrecta.name = `opciones[correcta][${newIndex}]`;

            }

            if (hiddenIdOpcion) {

                hiddenIdOpcion.name = `opciones[id_opcion][${newIndex}]`;

            }

            if (inputTexto) {

                inputTexto.name = `opciones[texto][${newIndex}]`;

            }

            if (hiddenImagenActual) {

                hiddenImagenActual.name = `opciones[imagen_actual][${newIndex}]`;

            }

            if (inputFileImagen) {

                inputFileImagen.name = `opciones[imagen][${newIndex}]`;

            }

        });

    }

</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var selCurso = document.getElementById('filtro_curso');
    var selModulo = document.getElementById('filtro_modulo');
    var selTema = document.getElementById('filtro_tema');
    var selAct = document.getElementById('id_actividad');
    var contador = document.getElementById('contador-filtro-actividad');
    var botonLimpiar = document.getElementById('limpiar-filtro-actividad');
    if (!selCurso || !selModulo || !selTema || !selAct) { return; }

    var opModulo = Array.prototype.filter.call(selModulo.options, function (o) { return o.value !== ''; });
    var opTema = Array.prototype.filter.call(selTema.options, function (o) { return o.value !== ''; });
    var opAct = Array.prototype.filter.call(selAct.options, function (o) { return o.value !== ''; });

    function mostrar(op, visible) { op.hidden = !visible; op.disabled = !visible; }

    function aplicar() {
        var curso = selCurso.value;

        opModulo.forEach(function (o) {
            mostrar(o, curso === '' || o.dataset.curso === curso);
            o.textContent = curso === '' ? o.dataset.nombre + ' · ' + o.dataset.cursoNombre : o.dataset.nombre;
        });
        if (selModulo.value !== '' && selModulo.selectedOptions[0].disabled) { selModulo.value = ''; }

        var modulo = selModulo.value;

        opTema.forEach(function (o) {
            mostrar(o, (curso === '' || o.dataset.curso === curso) && (modulo === '' || o.dataset.modulo === modulo));
            o.textContent = modulo === '' ? o.dataset.nombre + ' · ' + o.dataset.moduloNombre : o.dataset.nombre;
        });
        if (selTema.value !== '' && selTema.selectedOptions[0].disabled) { selTema.value = ''; }

        var tema = selTema.value;
        var visibles = 0;

        opAct.forEach(function (o) {
            var ok = (curso === '' || o.dataset.curso === curso)
                && (modulo === '' || o.dataset.modulo === modulo)
                && (tema === '' || o.dataset.tema === tema);
            mostrar(o, ok);
            if (ok) { visibles++; }
        });
        // Si la actividad elegida ya no coincide con los filtros, se vuelve a "Seleccione".
        if (selAct.value !== '' && selAct.selectedOptions[0].disabled) { selAct.value = ''; }

        var hayFiltros = curso !== '' || modulo !== '' || tema !== '';
        contador.textContent = hayFiltros
            ? visibles + (visibles === 1 ? ' actividad coincide con los filtros' : ' actividades coinciden con los filtros')
            : '';
        botonLimpiar.hidden = !hayFiltros;
    }

    selCurso.addEventListener('change', aplicar);

    selModulo.addEventListener('change', function () {
        var op = selModulo.selectedOptions[0];
        if (selModulo.value !== '' && op) { selCurso.value = op.dataset.curso; }
        aplicar();
    });

    selTema.addEventListener('change', function () {
        var op = selTema.selectedOptions[0];
        if (selTema.value !== '' && op) {
            selCurso.value = op.dataset.curso;
            selModulo.value = op.dataset.modulo;
        }
        aplicar();
    });

    botonLimpiar.addEventListener('click', function () {
        selCurso.value = '';
        selModulo.value = '';
        selTema.value = '';
        aplicar();
    });

    // Al cargar, los filtros reflejan la ruta de la actividad que se está viendo.
    var actual = selAct.selectedOptions[0];
    if (actual && actual.value !== '' && actual.dataset.curso) {
        selCurso.value = actual.dataset.curso;
        selModulo.value = actual.dataset.modulo;
        selTema.value = actual.dataset.tema;
    }
    aplicar();
});
</script>

<script src="../../public/assets/js/mensajes.js" defer></script>
</body>

</html>