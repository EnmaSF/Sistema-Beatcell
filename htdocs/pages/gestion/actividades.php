<?php
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');
require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Controllers/ActividadController.php';
require_once __DIR__ . '/../../src/Models/TiempoActividad.php';
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';

if (empty($_SESSION['csrf_gestion'])) {
    $_SESSION['csrf_gestion'] = bin2hex(random_bytes(32));
}

$datosFormulario = [
    'titulo' => '',
    'descripcion' => '',
    'tipo' => 'Cuestionario',
    'formato' => 'preguntas',
    'contenido_juego_texto' => '',
    'configuracion_juego' => null,
    'ruleta_max_preguntas' => (string) JuegoActividad::RULETA_PREGUNTAS_DEFAULT,
    'modo_tiempo' => 'sin_limite',
    'tiempo_minutos' => '10',
    'tiempo_por_pregunta' => '20',
    'preguntas_por_bloque' => '4',
    'tiempo_por_bloque_minutos' => '5',
    'puntaje_minimo' => '70',
    'fecha_limite' => '',
];

$actividades = [];
$temas = [];
$error = null;
$mensaje = '';
$database = null;
$actividadController = null;
$idEditando = 0; // > 0 cuando el formulario está en modo edición.

try {
    $database = (new Database())->connect();
    $actividadController = new ActividadController(
        new ActividadModel($database)
    );

    $stmtTemas = $database->query(
        "SELECT t.id_tema, t.nombre AS tema, m.nombre AS modulo, c.nombre AS curso, c.id_curso
         FROM temas t
         INNER JOIN modulos m ON m.id_modulo = t.id_modulo
         INNER JOIN cursos c ON c.id_curso = m.id_curso
         WHERE t.estado = 'Activo'
           AND m.estado = 'Activo'
           AND c.estado = 'Activo'
         ORDER BY c.nombre, m.orden, t.orden"
    );

    $temas = $stmtTemas->fetchAll(PDO::FETCH_ASSOC);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $datosFormulario = array_merge($datosFormulario, $_POST);

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token)
            || !hash_equals($_SESSION['csrf_gestion'], $token)
        ) {
            throw new InvalidArgumentException(
                'La sesión del formulario expiró. Recarga la página.'
            );
        }

        $accion = $_POST['accion'] ?? '';

        if ($accion === 'eliminar') {
            $idActividad = filter_var(
                $_POST['id_actividad'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($idActividad === false || $idActividad === null || $idActividad < 1) {
                throw new InvalidArgumentException(
                    'La actividad seleccionada no es válida.'
                );
            }

            $actividadModel = new ActividadModel($database);

            if (!$actividadModel->eliminar((int) $idActividad)) {
                throw new InvalidArgumentException(
                    'La actividad no existe o ya fue eliminada.'
                );
            }

            header('Location: actividades.php?ok=eliminada');
            exit;
        }

        if ($accion === 'ocultar' || $accion === 'mostrar') {
            $idActividad = filter_var(
                $_POST['id_actividad'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($idActividad === false || $idActividad === null || $idActividad < 1) {
                throw new InvalidArgumentException(
                    'La actividad seleccionada no es válida.'
                );
            }

            // Ocultar = pasar a Inactivo. El estudiante solo ve las Activo.
            (new ActividadModel($database))->cambiarEstado(
                (int) $idActividad,
                $accion === 'ocultar' ? 'Inactivo' : 'Activo'
            );

            header(
                'Location: actividades.php?ok='
                . ($accion === 'ocultar' ? 'oculta' : 'visible')
            );
            exit;
        }

        if ($accion === 'editar') {
            $idActividad = filter_var(
                $_POST['id_actividad'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($idActividad === false || $idActividad === null || $idActividad < 1) {
                throw new InvalidArgumentException(
                    'La actividad seleccionada no es válida.'
                );
            }

            // Si falla la validación, el formulario sigue en modo edición.
            $idEditando = (int) $idActividad;

            (new ActividadModel($database))->actualizarDesdeFormulario(
                $idEditando,
                $_POST
            );

            header('Location: actividades.php?ok=editada');
            exit;
        }

        if ($accion !== 'crear') {
            throw new InvalidArgumentException(
                'La operación solicitada no es válida.'
            );
        }

        $actividadController->crear($_POST);

        header('Location: actividades.php?ok=creada');
        exit;
    }

    // Modo edición: ?editar=ID carga la actividad en el formulario.
    $idSolicitado = filter_var($_GET['editar'] ?? null, FILTER_VALIDATE_INT);

    if ($idSolicitado !== false && $idSolicitado !== null && $idSolicitado > 0) {
        $actividadEditar = (new ActividadModel($database))
            ->obtenerPorId((int) $idSolicitado);

        if ($actividadEditar === null) {
            $error = 'La actividad que intentas editar no existe.';
        } else {
            $idEditando = (int) $idSolicitado;

            $modoGuardado = $actividadEditar['modo_tiempo'] ?? 'sin_limite';
            $segundos = (int) ($actividadEditar['tiempo_limite'] ?? 0);

            $datosFormulario = array_merge($datosFormulario, [
                'id_tema' => (string) $actividadEditar['id_tema'],
                'titulo' => (string) $actividadEditar['titulo'],
                'descripcion' => (string) ($actividadEditar['descripcion'] ?? ''),
                'tipo' => (string) $actividadEditar['tipo'],
                'formato' => (string) ($actividadEditar['formato'] ?? 'preguntas'),
                'contenido_juego_texto' => JuegoActividad::textoFormulario(
                    (string) ($actividadEditar['formato'] ?? 'preguntas'),
                    $actividadEditar['configuracion_juego'] ?? null
                ),
                'configuracion_juego' => $actividadEditar['configuracion_juego'] ?? null,
                'ruleta_max_preguntas' => (string) JuegoActividad::preguntasMaximasRuleta(
                    $actividadEditar['configuracion_juego'] ?? null
                ),
                'ruleta_temas' => JuegoActividad::temasRuletaFormulario(
                    $actividadEditar['configuracion_juego'] ?? null
                ),
                'modo_tiempo' => $modoGuardado,
                'puntaje_minimo' => (string) ($actividadEditar['puntaje_minimo'] ?? ''),
                'fecha_limite' => !empty($actividadEditar['fecha_limite'])
                    ? date('Y-m-d\TH:i', strtotime($actividadEditar['fecha_limite']))
                    : '',
            ]);

            if ($modoGuardado === TiempoActividad::TOTAL && $segundos > 0) {
                $datosFormulario['tiempo_minutos'] = (string) intdiv($segundos, 60);
            } elseif ($modoGuardado === TiempoActividad::POR_PREGUNTA && $segundos > 0) {
                $datosFormulario['tiempo_por_pregunta'] = (string) $segundos;
            } elseif ($modoGuardado === TiempoActividad::POR_BLOQUE && $segundos > 0) {
                $datosFormulario['tiempo_por_bloque_minutos'] = (string) intdiv($segundos, 60);

                if (!empty($actividadEditar['preguntas_por_bloque'])) {
                    $datosFormulario['preguntas_por_bloque']
                        = (string) $actividadEditar['preguntas_por_bloque'];
                }
            }
        }
    }

    $actividades = $actividadController->listar();

if (($_GET['ok'] ?? '') === 'creada') {
    $mensaje = 'Actividad creada correctamente.';
} elseif (($_GET['ok'] ?? '') === 'eliminada') {
    $mensaje = 'Actividad eliminada correctamente.';
} elseif (($_GET['ok'] ?? '') === 'editada') {
    $mensaje = 'Actividad actualizada correctamente.';
} elseif (($_GET['ok'] ?? '') === 'oculta') {
    $mensaje = 'Actividad oculta. Los estudiantes ya no la ven.';
} elseif (($_GET['ok'] ?? '') === 'visible') {
    $mensaje = 'Actividad visible de nuevo para los estudiantes.';
}

} catch (InvalidArgumentException $ex) {
    $error = $ex->getMessage();

    if ($actividadController !== null) {
        $actividades = $actividadController->listar();
    }
} catch (Throwable $ex) {
    error_log('BeatCell - gestión de actividades: ' . $ex->getMessage());

    $error = 'No se pudo completar la operación. Verifica la base de datos y vuelve a intentarlo.';
}

// Ruta (curso / módulo / tema) de cada tema, incluso de los temas inactivos,
// para mostrarla en las tarjetas y alimentar los filtros.
$rutaTemas = [];

if ($database instanceof PDO) {
    try {
        $stmtRutas = $database->query(
            "SELECT t.id_tema, t.nombre AS tema,
                    m.id_modulo, m.nombre AS modulo,
                    c.id_curso, c.nombre AS curso
             FROM temas t
             INNER JOIN modulos m ON m.id_modulo = t.id_modulo
             INNER JOIN cursos c ON c.id_curso = m.id_curso"
        );

        foreach ($stmtRutas->fetchAll(PDO::FETCH_ASSOC) as $filaRuta) {
            $rutaTemas[(int) $filaRuta['id_tema']] = $filaRuta;
        }
    } catch (Throwable $ex) {
        error_log('BeatCell - rutas de actividades: ' . $ex->getMessage());
    }
}

// Solo se ofrecen en los filtros los cursos, módulos y temas que tienen actividades.
$filtroCursos = [];
$filtroModulos = [];
$filtroTemas = [];

foreach ($actividades as $actividadFiltro) {
    $rutaFiltro = $rutaTemas[(int) ($actividadFiltro['id_tema'] ?? 0)] ?? null;

    if ($rutaFiltro === null) {
        continue;
    }

    $filtroCursos[(int) $rutaFiltro['id_curso']] = (string) $rutaFiltro['curso'];
    $filtroModulos[(int) $rutaFiltro['id_modulo']] = [
        'nombre' => (string) $rutaFiltro['modulo'],
        'id_curso' => (int) $rutaFiltro['id_curso'],
        'curso' => (string) $rutaFiltro['curso'],
    ];
    $filtroTemas[(int) $rutaFiltro['id_tema']] = [
        'nombre' => (string) $rutaFiltro['tema'],
        'id_modulo' => (int) $rutaFiltro['id_modulo'],
        'id_curso' => (int) $rutaFiltro['id_curso'],
        'modulo' => (string) $rutaFiltro['modulo'],
    ];
}

asort($filtroCursos, SORT_NATURAL | SORT_FLAG_CASE);
uasort($filtroModulos, static fn(array $a, array $b): int => strnatcasecmp($a['nombre'], $b['nombre']));
uasort($filtroTemas, static fn(array $a, array $b): int => strnatcasecmp($a['nombre'], $b['nombre']));

$modoSeleccionado = in_array(
    $datosFormulario['modo_tiempo'] ?? '',
    TiempoActividad::MODOS,
    true
)
    ? $datosFormulario['modo_tiempo']
    : TiempoActividad::SIN_LIMITE;
$formatoSeleccionado = (string) ($datosFormulario['formato'] ?? JuegoActividad::PREGUNTAS);
$filasContenidoJuego = JuegoActividad::filasFormulario(
    $formatoSeleccionado,
    isset($datosFormulario['contenido_juego_texto']) && is_string($datosFormulario['contenido_juego_texto'])
        ? $datosFormulario['contenido_juego_texto']
        : ''
);
$itemsMemoramaFormulario = JuegoActividad::elementosFormulario(
    is_string($datosFormulario['configuracion_juego'] ?? null)
        ? $datosFormulario['configuracion_juego']
        : null
);
$imagenesMemoramaActuales = is_array($datosFormulario['memorama_imagenes_actuales'] ?? null)
    ? $datosFormulario['memorama_imagenes_actuales']
    : array_map(
        static fn(array $item): string => (string) ($item['imagen'] ?? ''),
        array_filter($itemsMemoramaFormulario, 'is_array')
    );
$cantidadFilasMemorama = $formatoSeleccionado === JuegoActividad::MEMORAMA
    ? min(16, max(3, count($filasContenidoJuego)))
    : 3;
$temasRuletaSeleccionados = is_array($datosFormulario['ruleta_temas'] ?? null)
    ? array_values(array_map(
        static fn($id): int => is_scalar($id) ? (int) $id : 0,
        $datosFormulario['ruleta_temas']
    ))
    : JuegoActividad::temasRuletaFormulario(
        is_string($datosFormulario['configuracion_juego'] ?? null)
            ? $datosFormulario['configuracion_juego']
            : null
    );
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de actividades | BeatCell</title>

    <link
        rel="stylesheet"
        href="../../public/assets/css/actividades.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/actividades.css') ?>"
    >
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../../public/assets/css/mensajes.css">
    <link rel="stylesheet" href="../../public/assets/css/gestion.css">
</head>
<body class="kh-body kh-gestion-body kh-gestion-actividades">
<?php $paginaActiva = 'actividades.php'; require __DIR__ . '/_menu_gestion.php'; ?>
    <header class="kh-topbar">
        <div class="kh-topbar-inner">
            <h1 class="kh-titulo"><i class="bi bi-ui-checks-grid" aria-hidden="true"></i> Gestión de Actividades</h1>
        </div>
    </header>
    <main class="contenedor-actividades">
        <section class="encabezado-actividades">
            <h1>Actividades</h1>
            <p>Gestiona las actividades y sus evaluaciones.</p>
        </section>

        <?php if ($error): ?>
            <div class="mensaje-error" role="alert">
                <?= e($error) ?>
            </div>
        <?php elseif ($mensaje !== ''): ?>
            <div class="mensaje-exito" role="status">
                <?= e($mensaje) ?>
            </div>
        <?php endif; ?>

        <section
            class="formulario-actividad"
            id="formulario-actividad"
            aria-labelledby="titulo-nueva-actividad"
        >
            <h2 id="titulo-nueva-actividad">
                <?= $idEditando > 0 ? 'Editar actividad' : 'Crear actividad' ?>
            </h2>

            <?php if ($temas === []): ?>
                <p class="mensaje-info">
                    Primero crea un curso, un módulo y un tema activo
                    para poder asociar una actividad.
                </p>
            <?php else: ?>

                <form method="post" action="actividades.php" enctype="multipart/form-data">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_gestion']) ?>"
                    >

                    <input
                        type="hidden"
                        name="accion"
                        value="<?= $idEditando > 0 ? 'editar' : 'crear' ?>"
                    >

                    <?php if ($idEditando > 0): ?>
                        <input
                            type="hidden"
                            name="id_actividad"
                            value="<?= (int) $idEditando ?>"
                        >
                    <?php endif; ?>

                    <div class="formulario-actividad-grid">

                        <label>Curso, módulo y tema
                            <select name="id_tema" id="id-tema-actividad" required>
                                <option value="">Selecciona un tema</option>

                                <?php foreach ($temas as $tema): ?>
                                    <option
                                        value="<?= (int) $tema['id_tema'] ?>"
                                        data-curso="<?= (int) $tema['id_curso'] ?>"
                                        <?= (string) ($datosFormulario['id_tema'] ?? '') === (string) $tema['id_tema'] ? 'selected' : '' ?>
                                    >
                                        <?= e(
                                            $tema['curso']
                                            . ' / '
                                            . $tema['modulo']
                                            . ' / '
                                            . $tema['tema']
                                        ) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>Título
                            <input
                                type="text"
                                name="titulo"
                                maxlength="150"
                                value="<?= e($datosFormulario['titulo']) ?>"
                                required
                            >
                        </label>

                        <label>Tipo
                            <select name="tipo" id="tipo-actividad" required>
                                <?php foreach (['Cuestionario', 'Práctica', 'Evaluación'] as $tipo): ?>
                                    <option
                                        value="<?= e($tipo) ?>"
                                        <?= ($datosFormulario['tipo'] ?? '') === $tipo ? 'selected' : '' ?>
                                    >
                                        <?= e($tipo) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>Formato de actividad
                            <select name="formato" id="formato-actividad" required>
                                <?php foreach (JuegoActividad::ETIQUETAS as $formato => $etiquetaFormato): ?>
                                    <?php
                                    // Relacionar, memorama, ahorcado y sopa ahora son tipos de pregunta (se crean en Preguntas).
                                    // Solo se muestran aquí si la actividad que se edita ya usa ese formato antiguo.
                                    if (!in_array($formato, JuegoActividad::FORMATOS_CREABLES, true)
                                        && ($datosFormulario['formato'] ?? 'preguntas') !== $formato) {
                                        continue;
                                    }
                                    ?>
                                    <option
                                        value="<?= e($formato) ?>"
                                        <?= ($datosFormulario['formato'] ?? 'preguntas') === $formato ? 'selected' : '' ?>
                                    ><?= e($etiquetaFormato) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small>Para memorama, ahorcado, sopa de letras o relacionar conceptos, crea una actividad de tipo «Cuestionario» y agrega esos juegos desde <strong>Preguntas</strong>: cada juego es una pregunta y puedes combinarlos con otras.</small>
                        </label>

                        <div class="contenido-juego" id="contenido-juego" data-contenido-juego hidden>
                            <p id="ayuda-contenido-juego" class="ayuda-contenido-juego" aria-live="polite"></p>
                            <input type="hidden" id="contenido-juego-texto" name="contenido_juego_texto" value="">

                            <div class="campos-juego" data-formato-campos="relacionar" hidden>
                                <h3>Parejas de conceptos (máximo 4)</h3>
                                <p>Escribe el concepto y su definición. Completa al menos 3 parejas.</p>
                                <?php for ($i = 0; $i < 4; $i++): $fila = $filasContenidoJuego[$i] ?? ['a' => '', 'b' => '']; ?>
                                    <fieldset class="fila-juego-config">
                                        <legend>Pareja <?= $i + 1 ?></legend>
                                        <label>Concepto
                                            <input type="text" maxlength="120" data-juego-fila="relacionar" data-campo="a" value="<?= e($fila['a']) ?>" placeholder="Ej. Multímetro en modo diodo">
                                        </label>
                                        <label>Definición
                                            <input type="text" maxlength="120" data-juego-fila="relacionar" data-campo="b" value="<?= e($fila['b']) ?>" placeholder="Ej. Comprueba la caída de tensión">
                                        </label>
                                    </fieldset>
                                <?php endfor; ?>
                            </div>

                            <div class="campos-juego" data-formato-campos="ahorcado" hidden>
                                <h3>Retos del ahorcado (3 palabras)</h3>
                                <p>Escribe una palabra técnica y una pista para cada reto.</p>
                                <?php for ($i = 0; $i < 3; $i++): $fila = $filasContenidoJuego[$i] ?? ['a' => '', 'b' => '']; ?>
                                    <fieldset class="fila-juego-config">
                                        <legend>Reto <?= $i + 1 ?> de 3</legend>
                                        <label>Palabra
                                            <input type="text" maxlength="120" data-juego-fila="ahorcado" data-campo="a" value="<?= e($fila['a']) ?>" placeholder="Ej. Diodo" required>
                                        </label>
                                        <label>Pista
                                            <input type="text" maxlength="120" data-juego-fila="ahorcado" data-campo="b" value="<?= e($fila['b']) ?>" placeholder="Ej. Permite el paso de corriente en un sentido" required>
                                        </label>
                                    </fieldset>
                                <?php endfor; ?>
                            </div>

                            <div class="campos-juego" data-formato-campos="sopa_letras" hidden>
                                <h3>Términos y pistas (hasta 5)</h3>
                                <p>El estudiante verá las pistas y deberá encontrar cada término en la cuadrícula.</p>
                                <?php for ($i = 0; $i < 5; $i++): $fila = $filasContenidoJuego[$i] ?? ['a' => '', 'b' => '']; ?>
                                    <fieldset class="fila-juego-config">
                                        <legend>Término <?= $i + 1 ?></legend>
                                        <label>Palabra (3 a 16 letras)
                                            <input type="text" maxlength="32" data-juego-fila="sopa_letras" data-campo="a" value="<?= e($fila['a']) ?>" placeholder="Ej. Placa">
                                        </label>
                                        <label>Pista
                                            <input type="text" maxlength="120" data-juego-fila="sopa_letras" data-campo="b" value="<?= e($fila['b']) ?>" placeholder="Ej. Tarjeta principal donde se montan los componentes">
                                        </label>
                                    </fieldset>
                                <?php endfor; ?>
                            </div>

                            <div class="campos-juego" data-formato-campos="ruleta" hidden>
                                <h3>Secciones de la ruleta</h3>
                                <p>Elige entre 3 y 6 temas del curso seleccionado. Cada sección usará preguntas activas de opción única o verdadero/falso de ese tema. Las imágenes y colores de la ruleta se asignan automáticamente.</p>
                                <label class="ruleta-cantidad-preguntas" for="ruleta-max-preguntas">
                                    Preguntas por partida (de 10 a 20)
                                    <input
                                        type="number"
                                        id="ruleta-max-preguntas"
                                        name="ruleta_max_preguntas"
                                        min="<?= JuegoActividad::RULETA_PREGUNTAS_MIN ?>"
                                        max="<?= JuegoActividad::RULETA_PREGUNTAS_MAX ?>"
                                        step="1"
                                        value="<?= e((string) ($datosFormulario['ruleta_max_preguntas'] ?? JuegoActividad::RULETA_PREGUNTAS_DEFAULT)) ?>"
                                        required
                                    >
                                </label>
                                <p class="ayuda-contenido-juego">Los temas seleccionados deben reunir como mínimo esa cantidad de preguntas activas para completar la partida.</p>
                                <div class="ruleta-temas-config" id="ruleta-temas-config">
                                    <?php foreach ($temas as $tema): ?>
                                        <label class="ruleta-tema-opcion" data-ruleta-tema data-curso="<?= (int) $tema['id_curso'] ?>">
                                            <input
                                                type="checkbox"
                                                name="ruleta_temas[]"
                                                value="<?= (int) $tema['id_tema'] ?>"
                                                data-ruleta-tema-input
                                                <?= in_array((int) $tema['id_tema'], $temasRuletaSeleccionados, true) ? 'checked' : '' ?>
                                            >
                                            <span><strong><?= e($tema['tema']) ?></strong><small><?= e($tema['modulo']) ?></small></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <p class="contador-ruleta-temas" id="contador-ruleta-temas" aria-live="polite">0 de 6 secciones seleccionadas</p>
                            </div>

                            <div class="campos-juego" data-formato-campos="memorama" hidden>
                                <h3>Parejas de imagen y concepto</h3>
                                <p>Agrega las parejas que necesites: cada una lleva una imagen, un concepto y su descripción. El estudiante relacionará la imagen con la descripción. Máximo 16 parejas, 8 MB por imagen y 30 MB en total.</p>
                                <div class="memorama-controles-parejas">
                                    <span id="contador-parejas-memorama" aria-live="polite"><?= $cantidadFilasMemorama ?> de 16 parejas</span>
                                    <button class="boton-agregar-pareja" type="button" id="agregar-pareja-memorama">+ Añadir pareja con imagen</button>
                                </div>
                                <div class="memorama-lista-parejas" id="lista-parejas-memorama">
                                    <?php for ($i = 0; $i < $cantidadFilasMemorama; $i++): $fila = $filasContenidoJuego[$i] ?? ['a' => '', 'b' => '']; $imagenMemorama = $imagenesMemoramaActuales[$i] ?? ''; $imagenMemorama = is_string($imagenMemorama) ? $imagenMemorama : ''; $urlImagenMemorama = ImagenSubida::url($imagenMemorama, 'memorama'); ?>
                                        <fieldset class="fila-juego-config fila-memorama-config">
                                            <legend>Pareja <?= $i + 1 ?></legend>
                                            <button class="boton-quitar-pareja" type="button" data-quitar-pareja aria-label="Quitar pareja <?= $i + 1 ?>">Quitar</button>
                                            <label>Concepto
                                                <input type="text" maxlength="120" data-juego-fila="memorama" data-campo="a" value="<?= e($fila['a']) ?>" placeholder="Ej. Diodo">
                                            </label>
                                            <label>Descripción o función
                                                <input type="text" maxlength="120" data-juego-fila="memorama" data-campo="b" value="<?= e($fila['b']) ?>" placeholder="Ej. Permite el paso de corriente en un solo sentido">
                                            </label>
                                            <label class="memorama-imagen-campo">Imagen del concepto
                                                <input type="file" name="memorama_imagenes[<?= $i ?>]" accept="image/jpeg,image/png,image/gif,image/webp,.jpg,.jpeg,.jfif,.png,.gif,.webp" data-memorama-imagen>
                                                <input type="hidden" name="memorama_imagenes_actuales[<?= $i ?>]" value="<?= e($imagenMemorama) ?>" data-memorama-actual>
                                                <?php if ($urlImagenMemorama !== null): ?>
                                                    <img src="<?= e($urlImagenMemorama) ?>" alt="Imagen guardada para <?= e($fila['a'] ?: 'la pareja ' . ($i + 1)) ?>" class="memorama-vista-previa">
                                                    <small>Selecciona otra imagen si quieres reemplazar esta.</small>
                                                <?php else: ?>
                                                    <small>Formatos JPG, JFIF, PNG, GIF o WebP; máximo 8 MB.</small>
                                                <?php endif; ?>
                                                <img alt="Vista previa de la imagen" class="memorama-vista-previa memorama-vista-previa-nueva" data-memorama-previa hidden>
                                            </label>
                                        </fieldset>
                                    <?php endfor; ?>
                                </div>
                                <template id="plantilla-pareja-memorama">
                                    <fieldset class="fila-juego-config fila-memorama-config">
                                        <legend>Pareja __NUMERO__</legend>
                                        <button class="boton-quitar-pareja" type="button" data-quitar-pareja aria-label="Quitar pareja __NUMERO__">Quitar</button>
                                        <label>Concepto
                                            <input type="text" maxlength="120" data-juego-fila="memorama" data-campo="a" placeholder="Ej. Diodo">
                                        </label>
                                        <label>Descripción o función
                                            <input type="text" maxlength="120" data-juego-fila="memorama" data-campo="b" placeholder="Ej. Permite el paso de corriente en un solo sentido">
                                        </label>
                                        <label class="memorama-imagen-campo">Imagen del concepto
                                            <input type="file" accept="image/jpeg,image/png,image/gif,image/webp,.jpg,.jpeg,.jfif,.png,.gif,.webp" data-memorama-imagen>
                                            <input type="hidden" value="" data-memorama-actual>
                                            <small>Formatos JPG, JFIF, PNG, GIF o WebP; máximo 8 MB.</small>
                                            <img alt="Vista previa de la imagen" class="memorama-vista-previa memorama-vista-previa-nueva" data-memorama-previa hidden>
                                        </label>
                                    </fieldset>
                                </template>
                            </div>
                        </div>
                        <fieldset class="grupo-tiempo" id="grupo-tiempo">
                            <legend>Tiempo de la actividad</legend>
                            <p class="ayuda-tiempo-juego" id="ayuda-tiempo-juego" hidden>Por ahora, los juegos se realizan sin límite de tiempo.</p>

                            <div
                                class="modos-tiempo"
                                role="radiogroup"
                                aria-label="Cómo se mide el tiempo"
                            >
                                <label class="modo-tiempo">
                                    <input
                                        type="radio"
                                        name="modo_tiempo"
                                        value="sin_limite"
                                        <?= $modoSeleccionado === 'sin_limite' ? 'checked' : '' ?>
                                    >
                                    <span class="modo-contenido">
                                        <strong>Sin límite</strong>
                                        <small>Los estudiantes no tienen reloj.</small>
                                    </span>
                                </label>

                                <label class="modo-tiempo">
                                    <input
                                        type="radio"
                                        name="modo_tiempo"
                                        value="total"
                                        <?= $modoSeleccionado === 'total' ? 'checked' : '' ?>
                                    >
                                    <span class="modo-contenido">
                                        <strong>Tiempo total</strong>
                                        <small>Un solo reloj para toda la actividad.</small>
                                    </span>
                                </label>

                                <label class="modo-tiempo">
                                    <input
                                        type="radio"
                                        name="modo_tiempo"
                                        value="por_pregunta"
                                        <?= $modoSeleccionado === 'por_pregunta' ? 'checked' : '' ?>
                                    >
                                    <span class="modo-contenido">
                                        <strong>Por pregunta</strong>
                                        <small>Cada pregunta tiene su propio reloj.</small>
                                    </span>
                                </label>

                                <label class="modo-tiempo">
                                    <input
                                        type="radio"
                                        name="modo_tiempo"
                                        value="por_bloque"
                                        <?= $modoSeleccionado === 'por_bloque' ? 'checked' : '' ?>
                                    >
                                    <span class="modo-contenido">
                                        <strong>Por bloque de preguntas</strong>
                                        <small>
                                            Define cuántas preguntas contiene cada bloque
                                            y cuánto tiempo tiene el estudiante para resolverlo.
                                        </small>
                                    </span>
                                </label>
                            </div>

                            <!-- Tiempo total de la actividad -->
                            <div
                                class="panel-tiempo"
                                data-modo="total"
                                <?= $modoSeleccionado === 'total' ? '' : 'hidden' ?>
                            >
                                <span class="etiqueta-panel">
                                    ¿Cuántos minutos dura toda la actividad?
                                </span>

                                <div class="control-tiempo">
                                    <div class="selector-numero">
                                        <button
                                            type="button"
                                            class="paso-tiempo"
                                            data-paso="-1"
                                            aria-label="Restar un minuto"
                                        >−</button>

                                        <input
                                            type="number"
                                            name="tiempo_minutos"
                                            min="<?= TiempoActividad::MIN_TOTAL_MINUTOS ?>"
                                            max="<?= TiempoActividad::MAX_TOTAL_MINUTOS ?>"
                                            step="1"
                                            inputmode="numeric"
                                            value="<?= e($datosFormulario['tiempo_minutos']) ?>"
                                            aria-label="Minutos totales"
                                        >

                                        <button
                                            type="button"
                                            class="paso-tiempo"
                                            data-paso="1"
                                            aria-label="Sumar un minuto"
                                        >+</button>

                                        <span class="unidad-tiempo">minutos</span>
                                    </div>

                                    <div class="atajos-tiempo">
                                        <?php foreach ([5, 10, 15, 20, 30, 45, 60] as $minutos): ?>
                                            <button
                                                type="button"
                                                class="chip-tiempo"
                                                data-valor="<?= $minutos ?>"
                                            ><?= $minutos ?> min</button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Tiempo individual por pregunta -->
                            <div
                                class="panel-tiempo"
                                data-modo="por_pregunta"
                                <?= $modoSeleccionado === 'por_pregunta' ? '' : 'hidden' ?>
                            >
                                <span class="etiqueta-panel">
                                    ¿Cuántos segundos tiene cada pregunta?
                                </span>

                                <div class="control-tiempo">
                                    <div class="selector-numero">
                                        <button
                                            type="button"
                                            class="paso-tiempo"
                                            data-paso="-5"
                                            aria-label="Restar 5 segundos"
                                        >−</button>

                                        <input
                                            type="number"
                                            name="tiempo_por_pregunta"
                                            min="<?= TiempoActividad::MIN_PREGUNTA_SEGUNDOS ?>"
                                            max="<?= TiempoActividad::MAX_PREGUNTA_SEGUNDOS ?>"
                                            step="1"
                                            inputmode="numeric"
                                            value="<?= e($datosFormulario['tiempo_por_pregunta']) ?>"
                                            aria-label="Segundos por pregunta"
                                        >

                                        <button
                                            type="button"
                                            class="paso-tiempo"
                                            data-paso="5"
                                            aria-label="Sumar 5 segundos"
                                        >+</button>

                                        <span class="unidad-tiempo">segundos</span>
                                    </div>

                                    <div class="atajos-tiempo">
                                        <?php foreach ([10, 15, 20, 30, 45, 60, 90] as $segundos): ?>
                                            <button
                                                type="button"
                                                class="chip-tiempo"
                                                data-valor="<?= $segundos ?>"
                                            ><?= $segundos ?> s</button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Nuevo modo: tiempo por bloque -->
                            <div
                                class="panel-tiempo"
                                data-modo="por_bloque"
                                <?= $modoSeleccionado === 'por_bloque' ? '' : 'hidden' ?>
                            >
                                <span class="etiqueta-panel">
                                    Configura las preguntas y el tiempo de cada bloque.
                                </span>

                                <div class="control-tiempo">
                                    <label class="etiqueta-panel" for="preguntas_por_bloque">
                                        ¿Cuántas preguntas tendrá cada bloque?
                                    </label>

                                    <div class="selector-numero">
                                        <button
                                            type="button"
                                            class="paso-tiempo"
                                            data-paso="-1"
                                            aria-label="Restar una pregunta por bloque"
                                        >−</button>

                                        <input
                                            type="number"
                                            id="preguntas_por_bloque"
                                            name="preguntas_por_bloque"
                                            min="<?= TiempoActividad::MIN_PREGUNTAS_BLOQUE ?>"
                                            max="<?= TiempoActividad::MAX_PREGUNTAS_BLOQUE ?>"
                                            step="1"
                                            inputmode="numeric"
                                            value="<?= e($datosFormulario['preguntas_por_bloque']) ?>"
                                            aria-label="Cantidad de preguntas por bloque"
                                        >

                                        <button
                                            type="button"
                                            class="paso-tiempo"
                                            data-paso="1"
                                            aria-label="Añadir una pregunta por bloque"
                                        >+</button>

                                        <span class="unidad-tiempo">preguntas</span>
                                    </div>

                                    <div class="atajos-tiempo">
                                        <?php foreach ([2, 3, 4, 5, 10] as $cantidad): ?>
                                            <button
                                                type="button"
                                                class="chip-tiempo"
                                                data-valor="<?= $cantidad ?>"
                                            ><?= $cantidad ?> preguntas</button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="control-tiempo">
                                    <label class="etiqueta-panel" for="tiempo_por_bloque_minutos">
                                        ¿Cuántos minutos durará cada bloque?
                                    </label>

                                    <div class="selector-numero">
                                        <button
                                            type="button"
                                            class="paso-tiempo"
                                            data-paso="-1"
                                            aria-label="Restar un minuto por bloque"
                                        >−</button>

                                        <input
                                            type="number"
                                            id="tiempo_por_bloque_minutos"
                                            name="tiempo_por_bloque_minutos"
                                            min="<?= TiempoActividad::MIN_BLOQUE_MINUTOS ?>"
                                            max="<?= TiempoActividad::MAX_BLOQUE_MINUTOS ?>"
                                            step="1"
                                            inputmode="numeric"
                                            value="<?= e($datosFormulario['tiempo_por_bloque_minutos']) ?>"
                                            aria-label="Minutos por bloque"
                                        >

                                        <button
                                            type="button"
                                            class="paso-tiempo"
                                            data-paso="1"
                                            aria-label="Añadir un minuto por bloque"
                                        >+</button>

                                        <span class="unidad-tiempo">minutos</span>
                                    </div>

                                    <div class="atajos-tiempo">
                                        <?php foreach ([1, 2, 3, 5, 10, 15] as $minutos): ?>
                                            <button
                                                type="button"
                                                class="chip-tiempo"
                                                data-valor="<?= $minutos ?>"
                                            ><?= $minutos ?> min</button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <p class="mensaje-info">
                                    Ejemplo: si una actividad tiene 10 preguntas,
                                    con 4 preguntas por bloque se formarán 3 bloques.
                                    Si asignas 5 minutos por bloque, el tiempo máximo
                                    será de 15 minutos.
                                </p>
                            </div>

                            <p
                                class="resumen-tiempo"
                                id="resumen-tiempo"
                                aria-live="polite"
                            ></p>
                        </fieldset>

                        <label>Puntaje mínimo para aprobar (%)
                            <input
                                type="number"
                                name="puntaje_minimo"
                                min="0"
                                max="100"
                                step="0.01"
                                value="<?= e($datosFormulario['puntaje_minimo']) ?>"
                            >
                        </label>

                        <label>Fecha límite (opcional)
                            <input
                                type="datetime-local"
                                name="fecha_limite"
                                value="<?= e($datosFormulario['fecha_limite']) ?>"
                            >
                            <small>
                                Déjala vacía si la actividad no tiene fecha de entrega.
                                Los estudiantes la verán y el asistente se la recordará.
                            </small>
                        </label>

                        <label>Descripción (opcional)
                            <textarea name="descripcion" rows="3"><?= e($datosFormulario['descripcion']) ?></textarea>
                        </label>
                    </div>

                    <button type="submit" class="btn-crear-actividad">
                        <?= $idEditando > 0 ? 'Guardar cambios' : 'Crear actividad' ?>
                    </button>

                    <?php if ($idEditando > 0): ?>
                        <a href="actividades.php" class="btn-cancelar-edicion">
                            Cancelar edición
                        </a>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </section>

        <?php if (!empty($actividades)): ?>
            <div class="buscador-actividades" role="search">
                <div class="buscador-actividades-campo">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input
                        type="search"
                        id="buscador-actividades"
                        aria-label="Buscar actividades"
                        aria-controls="listado-actividades"
                        placeholder="Buscar por título, descripción, tipo, curso, módulo o tema..."
                        autocomplete="off"
                    >
                </div>

                <div class="filtros-actividades" aria-label="Filtrar actividades">
                    <label class="filtro-actividad">
                        <span>Curso</span>
                        <select id="filtro-curso" aria-controls="listado-actividades">
                            <option value="">Todos los cursos</option>
                            <?php foreach ($filtroCursos as $idCursoFiltro => $nombreCursoFiltro): ?>
                                <option value="<?= (int) $idCursoFiltro ?>"><?= e($nombreCursoFiltro) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="filtro-actividad">
                        <span>Módulo</span>
                        <select id="filtro-modulo" aria-controls="listado-actividades">
                            <option value="">Todos los módulos</option>
                            <?php foreach ($filtroModulos as $idModuloFiltro => $moduloFiltro): ?>
                                <option
                                    value="<?= (int) $idModuloFiltro ?>"
                                    data-curso="<?= (int) $moduloFiltro['id_curso'] ?>"
                                    data-nombre="<?= e($moduloFiltro['nombre']) ?>"
                                    data-curso-nombre="<?= e($moduloFiltro['curso']) ?>"
                                ><?= e($moduloFiltro['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="filtro-actividad">
                        <span>Tema</span>
                        <select id="filtro-tema" aria-controls="listado-actividades">
                            <option value="">Todos los temas</option>
                            <?php foreach ($filtroTemas as $idTemaFiltro => $temaFiltro): ?>
                                <option
                                    value="<?= (int) $idTemaFiltro ?>"
                                    data-curso="<?= (int) $temaFiltro['id_curso'] ?>"
                                    data-modulo="<?= (int) $temaFiltro['id_modulo'] ?>"
                                    data-nombre="<?= e($temaFiltro['nombre']) ?>"
                                    data-modulo-nombre="<?= e($temaFiltro['modulo']) ?>"
                                ><?= e($temaFiltro['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <button type="button" class="btn-limpiar-filtros" id="limpiar-filtros" hidden>
                        <i class="bi bi-x-circle" aria-hidden="true"></i> Limpiar filtros
                    </button>
                </div>

                <p id="contador-actividades" class="contador-actividades" role="status" aria-live="polite"></p>
                <p id="sin-resultados-actividades" class="buscador-actividades-resultado" role="status" aria-live="polite">
                    No se encontraron actividades que coincidan con la búsqueda o los filtros.
                </p>
            </div>
        <?php endif; ?>

        <section class="lista-actividades" id="listado-actividades">
            <?php if (empty($actividades)): ?>
                <div class="sin-actividades">
                    <h2>No hay actividades registradas</h2>
                    <p>Aún no existen actividades creadas en el sistema.</p>
                </div>
            <?php else: ?>
                <?php foreach ($actividades as $actividad): ?>
                    <?php $oculta = ($actividad['estado'] ?? '') === 'Inactivo'; ?>
                    <?php $rutaActividad = $rutaTemas[(int) ($actividad['id_tema'] ?? 0)] ?? null; ?>
                    <?php $formatoActividad = (string) ($actividad['formato'] ?? 'preguntas'); ?>
                    <?php $elementosActividad = $formatoActividad === JuegoActividad::PREGUNTAS
                        ? (int) ($actividad['preguntas_registradas'] ?? 0)
                        : JuegoActividad::contarElementos($formatoActividad, $actividad['configuracion_juego'] ?? null); ?>
                    <article
                        class="tarjeta-actividad<?= $oculta ? ' actividad-oculta' : '' ?>"
                        data-actividad-busqueda="<?= e(($actividad['titulo'] ?? '') . ' ' . ($actividad['descripcion'] ?? '') . ' ' . ($actividad['tipo'] ?? '') . ' ' . JuegoActividad::etiqueta($formatoActividad) . ' ' . ($rutaActividad['curso'] ?? '') . ' ' . ($rutaActividad['modulo'] ?? '') . ' ' . ($rutaActividad['tema'] ?? '')) ?>"
                        data-curso="<?= $rutaActividad !== null ? (int) $rutaActividad['id_curso'] : '' ?>"
                        data-modulo="<?= $rutaActividad !== null ? (int) $rutaActividad['id_modulo'] : '' ?>"
                        data-tema="<?= $rutaActividad !== null ? (int) $rutaActividad['id_tema'] : '' ?>"
                    >
                        <?php if ($oculta): ?>
                            <span class="estado-actividad oculta">Oculta para estudiantes</span>
                        <?php endif; ?>

                        <span class="actividad-tipo">
                            <?= e($actividad['tipo'] ?? 'Actividad') ?> · <?= e(JuegoActividad::etiqueta($formatoActividad)) ?>
                        </span>

                        <h2><?= e($actividad['titulo'] ?? 'Sin título') ?></h2>

                        <?php if ($rutaActividad !== null): ?>
                            <div class="actividad-ruta" title="Curso / Módulo / Tema">
                                <i class="bi bi-diagram-3" aria-hidden="true"></i>
                                <span><?= e($rutaActividad['curso']) ?></span>
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                <span><?= e($rutaActividad['modulo']) ?></span>
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                <span><?= e($rutaActividad['tema']) ?></span>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($actividad['descripcion'])): ?>
                            <p class="actividad-descripcion">
                                <?= e($actividad['descripcion']) ?>
                            </p>
                        <?php endif; ?>

                        <div class="actividad-informacion">
                            <div class="dato-actividad">
                                <strong>Estado:</strong>
                                <span><?= e($actividad['estado'] ?? 'Sin estado') ?></span>
                            </div>

                            <div class="dato-actividad">
                                <strong><?= $formatoActividad === JuegoActividad::PREGUNTAS ? 'Preguntas:' : ($formatoActividad === JuegoActividad::RULETA ? 'Secciones:' : 'Elementos:') ?></strong>
                                <span>
                                    <?= $elementosActividad ?>
                                </span>
                            </div>

                            <div class="dato-actividad">
                                <strong>Tiempo:</strong>
                                <span>
                                    <?= e(
                                        TiempoActividad::describir(
                                            $actividad['tiempo_limite'] ?? null,
                                            $actividad['modo_tiempo'] ?? null,
                                            (int) ($actividad['preguntas_registradas'] ?? 0),
                                            isset($actividad['preguntas_por_bloque'])
                                                ? (int) $actividad['preguntas_por_bloque']
                                                : null
                                        )
                                    ) ?>
                                </span>
                            </div>

                            <div class="dato-actividad">
                                <strong>Fecha límite:</strong>
                                <span>
                                    <?= e(
                                        TiempoActividad::describirFecha(
                                            $actividad['fecha_limite'] ?? null
                                        )
                                    ) ?>
                                </span>
                            </div>

                            <div class="dato-actividad">
                                <strong>Puntaje mínimo:</strong>
                                <span>
                                    <?= isset($actividad['puntaje_minimo'])
                                        && $actividad['puntaje_minimo'] !== null
                                            ? e($actividad['puntaje_minimo'])
                                            : 'No definido' ?>
                                </span>
                            </div>
                        </div>

                        <div class="actividad-acciones">
                            <?php if ($formatoActividad === JuegoActividad::PREGUNTAS): ?>
                                <a
                                    href="preguntas.php?id_actividad=<?= (int) ($actividad['id_actividad'] ?? 0) ?>"
                                    class="btn-resolver"
                                >Gestionar preguntas</a>
                            <?php else: ?>
                                <a
                                    href="actividades.php?editar=<?= (int) ($actividad['id_actividad'] ?? 0) ?>#contenido-juego"
                                    class="btn-resolver"
                                >Editar contenido del juego</a>
                            <?php endif; ?>

                            <a
                                href="actividades.php?editar=<?= (int) ($actividad['id_actividad'] ?? 0) ?>#formulario-actividad"
                                class="btn-editar-actividad"
                            >Editar</a>

                            <form method="post" action="actividades.php">
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['csrf_gestion']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="accion"
                                    value="<?= $oculta ? 'mostrar' : 'ocultar' ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_actividad"
                                    value="<?= (int) ($actividad['id_actividad'] ?? 0) ?>"
                                >

                                <button type="submit" class="btn-ocultar-actividad">
                                    <?= $oculta ? 'Mostrar' : 'Ocultar' ?>
                                </button>
                            </form>

                            <form
                                method="post"
                                action="actividades.php"
                                data-confirmar='¿Seguro que deseas eliminar esta actividad? Esta acción no se puede deshacer.'
                            >
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['csrf_gestion']) ?>"
                                >

                                <input type="hidden" name="accion" value="eliminar">

                                <input
                                    type="hidden"
                                    name="id_actividad"
                                    value="<?= (int) ($actividad['id_actividad'] ?? 0) ?>"
                                >

                                <button type="submit" class="btn-eliminar-actividad">
                                    Eliminar
                                </button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const buscador = document.getElementById('buscador-actividades');
        const lista = document.getElementById('listado-actividades');

        if (!buscador || !lista) return;

        const selCurso = document.getElementById('filtro-curso');
        const selModulo = document.getElementById('filtro-modulo');
        const selTema = document.getElementById('filtro-tema');
        const botonLimpiar = document.getElementById('limpiar-filtros');
        const contador = document.getElementById('contador-actividades');
        const mensajeSinResultados = document.getElementById('sin-resultados-actividades');
        const tarjetas = Array.from(lista.querySelectorAll('[data-actividad-busqueda]'));
        const opcionesModulo = Array.from(selModulo.options).filter((o) => o.value !== '');
        const opcionesTema = Array.from(selTema.options).filter((o) => o.value !== '');
        const normalizar = (texto) => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');

        // Muestra solo los módulos y temas que corresponden a lo ya elegido.
        function actualizarOpciones() {
            const curso = selCurso.value;
            const modulo = selModulo.value;

            opcionesModulo.forEach((op) => {
                const visible = curso === '' || op.dataset.curso === curso;
                op.hidden = !visible;
                op.disabled = !visible;
                op.textContent = curso === '' ? op.dataset.nombre + ' · ' + op.dataset.cursoNombre : op.dataset.nombre;
            });

            if (selModulo.value !== '' && selModulo.selectedOptions[0].disabled) selModulo.value = '';

            opcionesTema.forEach((op) => {
                const visible = (curso === '' || op.dataset.curso === curso)
                    && (selModulo.value === '' || op.dataset.modulo === selModulo.value);
                op.hidden = !visible;
                op.disabled = !visible;
                op.textContent = selModulo.value === '' ? op.dataset.nombre + ' · ' + op.dataset.moduloNombre : op.dataset.nombre;
            });

            if (selTema.value !== '' && selTema.selectedOptions[0].disabled) selTema.value = '';
        }

        function filtrar() {
            const consulta = normalizar(buscador.value.trim());
            const curso = selCurso.value;
            const modulo = selModulo.value;
            const tema = selTema.value;
            let visibles = 0;

            tarjetas.forEach((tarjeta) => {
                const d = tarjeta.dataset;
                const coincide = (curso === '' || d.curso === curso)
                    && (modulo === '' || d.modulo === modulo)
                    && (tema === '' || d.tema === tema)
                    && normalizar(d.actividadBusqueda || '').includes(consulta);

                tarjeta.classList.toggle('filtrada', !coincide);
                if (coincide) visibles++;
            });

            const hayFiltros = consulta !== '' || curso !== '' || modulo !== '' || tema !== '';

            mensajeSinResultados.classList.toggle('visible', visibles === 0);
            contador.textContent = hayFiltros
                ? 'Mostrando ' + visibles + ' de ' + tarjetas.length + (tarjetas.length === 1 ? ' actividad' : ' actividades')
                : '';
            botonLimpiar.hidden = !hayFiltros;
        }

        // Al elegir un módulo o tema sin curso, se completan los niveles superiores.
        selCurso.addEventListener('change', () => { actualizarOpciones(); filtrar(); });

        selModulo.addEventListener('change', () => {
            const op = selModulo.selectedOptions[0];
            if (selModulo.value !== '' && op) selCurso.value = op.dataset.curso;
            actualizarOpciones();
            filtrar();
        });

        selTema.addEventListener('change', () => {
            const op = selTema.selectedOptions[0];
            if (selTema.value !== '' && op) {
                selCurso.value = op.dataset.curso;
                selModulo.value = op.dataset.modulo;
            }
            actualizarOpciones();
            filtrar();
        });

        buscador.addEventListener('input', filtrar);

        botonLimpiar.addEventListener('click', () => {
            buscador.value = '';
            selCurso.value = '';
            selModulo.value = '';
            selTema.value = '';
            actualizarOpciones();
            filtrar();
            buscador.focus();
        });

        actualizarOpciones();
        filtrar();
    });
    </script>

    <script>
    (function () {
        const grupo = document.getElementById('grupo-tiempo');

        if (!grupo) {
            return;
        }

        const radios = Array.from(
            grupo.querySelectorAll('input[name="modo_tiempo"]')
        );

        const paneles = Array.from(
            grupo.querySelectorAll('.panel-tiempo')
        );

        const resumen = document.getElementById('resumen-tiempo');

        function formatear(segundos) {
            const minutos = Math.floor(segundos / 60);
            const resto = segundos % 60;

            if (minutos === 0) {
                return resto + ' s';
            }

            return resto === 0
                ? minutos + ' min'
                : minutos + ' min ' + resto + ' s';
        }

        function modoActual() {
            const marcado = radios.find((radio) => radio.checked);

            return marcado ? marcado.value : 'sin_limite';
        }

        function valorValido(input) {
            const valor = Number(input.value);

            const dentro = input.value !== ''
                && Number.isInteger(valor)
                && valor >= Number(input.min)
                && valor <= Number(input.max);

            return dentro ? valor : null;
        }

        function actualizar() {
            const modo = modoActual();

            let texto = 'Los estudiantes podrán tomarse el tiempo que necesiten.';

            paneles.forEach((panel) => {
                const activo = panel.dataset.modo === modo;

                panel.hidden = !activo;

                const inputs = Array.from(
                    panel.querySelectorAll('input[type="number"]')
                );

                // Activa y exige solamente los campos del modo seleccionado.
                inputs.forEach((input) => {
                    input.disabled = !activo;
                    input.required = activo;
                });

                // Actualiza los chips y botones de cada campo numérico.
                panel.querySelectorAll('.control-tiempo').forEach((control) => {
                    const input = control.querySelector('input[type="number"]');

                    if (!input) {
                        return;
                    }

                    control.querySelectorAll('.chip-tiempo').forEach((chip) => {
                        const seleccionado = input.value !== ''
                            && chip.dataset.valor === String(Number(input.value));

                        chip.classList.toggle('activo', seleccionado);
                    });
                });

                if (!activo) {
                    return;
                }

                if (modo === 'total') {
                    const input = panel.querySelector(
                        'input[name="tiempo_minutos"]'
                    );

                    const minutos = valorValido(input);

                    if (minutos === null) {
                        texto = 'Ingresa una duración total entre '
                            + input.min + ' y ' + input.max + ' minutos.';
                    } else {
                        texto = 'Los estudiantes tendrán '
                            + minutos
                            + (minutos === 1 ? ' minuto' : ' minutos')
                            + ' para completar toda la actividad.';
                    }

                    return;
                }

                if (modo === 'por_pregunta') {
                    const input = panel.querySelector(
                        'input[name="tiempo_por_pregunta"]'
                    );

                    const segundos = valorValido(input);

                    if (segundos === null) {
                        texto = 'Ingresa un tiempo por pregunta entre '
                            + input.min + ' y ' + input.max + ' segundos.';
                    } else {
                        texto = 'Cada pregunta durará '
                            + formatear(segundos)
                            + '. Al terminar su tiempo, el estudiante pasará '
                            + 'a la siguiente pregunta.';
                    }

                    return;
                }

                if (modo === 'por_bloque') {
                    const inputPreguntas = panel.querySelector(
                        'input[name="preguntas_por_bloque"]'
                    );

                    const inputMinutos = panel.querySelector(
                        'input[name="tiempo_por_bloque_minutos"]'
                    );

                    const preguntas = valorValido(inputPreguntas);
                    const minutos = valorValido(inputMinutos);

                    if (preguntas === null) {
                        texto = 'Ingresa una cantidad de preguntas por bloque entre '
                            + inputPreguntas.min + ' y '
                            + inputPreguntas.max + '.';
                        return;
                    }

                    if (minutos === null) {
                        texto = 'Ingresa una duración por bloque entre '
                            + inputMinutos.min + ' y '
                            + inputMinutos.max + ' minutos.';
                        return;
                    }

                    texto = 'Cada bloque tendrá '
                        + preguntas
                        + (preguntas === 1 ? ' pregunta' : ' preguntas')
                        + ' y durará '
                        + minutos
                        + (minutos === 1 ? ' minuto' : ' minutos')
                        + '. Al agotarse el tiempo, el bloque deberá cerrarse '
                        + 'y se continuará con el siguiente.';

                    return;
                }
            });

            resumen.textContent = texto;
        }

        radios.forEach((radio) => {
            radio.addEventListener('change', actualizar);
        });

        // Cada grupo de controles maneja su propio campo numérico.
        grupo.querySelectorAll('.control-tiempo').forEach((control) => {
            const input = control.querySelector('input[type="number"]');

            if (!input) {
                return;
            }

            input.addEventListener('input', actualizar);

            control.querySelectorAll('.chip-tiempo').forEach((chip) => {
                chip.addEventListener('click', () => {
                    input.value = chip.dataset.valor;
                    actualizar();
                });
            });

            control.querySelectorAll('.paso-tiempo').forEach((boton) => {
                boton.addEventListener('click', () => {
                    const minimo = Number(input.min);
                    const maximo = Number(input.max);

                    const base = input.value !== ''
                        && Number.isFinite(Number(input.value))
                            ? Number(input.value)
                            : minimo;

                    input.value = Math.min(
                        maximo,
                        Math.max(
                            minimo,
                            base + Number(boton.dataset.paso)
                        )
                    );

                    actualizar();
                });
            });
        });

        actualizar();
    })();
    </script>
<script>
    (function () {
        const selector = document.getElementById('formato-actividad');
        const selectorTipo = document.getElementById('tipo-actividad');
        const selectorTema = document.getElementById('id-tema-actividad');
        const panel = document.querySelector('[data-contenido-juego]');
        const campoOculto = document.getElementById('contenido-juego-texto');
        const ayuda = document.getElementById('ayuda-contenido-juego');
        const ayudaTiempo = document.getElementById('ayuda-tiempo-juego');
        const formulario = selector ? selector.closest('form') : null;
        const estaEditando = <?= $idEditando > 0 ? 'true' : 'false' ?>;
        let tipoCambiadoManualmente = false;
        const radiosTiempo = Array.from(document.querySelectorAll('input[name="modo_tiempo"]'));
        const grupos = Array.from(document.querySelectorAll('[data-formato-campos]'));
        const listaMemorama = document.getElementById('lista-parejas-memorama');
        const botonAgregarMemorama = document.getElementById('agregar-pareja-memorama');
        const plantillaMemorama = document.getElementById('plantilla-pareja-memorama');
        const contadorMemorama = document.getElementById('contador-parejas-memorama');
        const maximoParejasMemorama = 16;
        const listaTemasRuleta = document.getElementById('ruleta-temas-config');
        const contadorTemasRuleta = document.getElementById('contador-ruleta-temas');

        function filasMemorama() {
            return listaMemorama ? Array.from(listaMemorama.querySelectorAll('.fila-memorama-config')) : [];
        }

        function actualizarContadorMemorama() {
            const filas = filasMemorama();
            if (contadorMemorama) contadorMemorama.textContent = filas.length + ' de ' + maximoParejasMemorama + ' parejas';
            if (botonAgregarMemorama) botonAgregarMemorama.disabled = filas.length >= maximoParejasMemorama;
            filas.forEach((fila, indice) => {
                fila.querySelector('legend').textContent = 'Pareja ' + (indice + 1);
                const quitar = fila.querySelector('[data-quitar-pareja]');
                if (quitar) {
                    quitar.disabled = filas.length <= 3;
                    quitar.setAttribute('aria-label', 'Quitar pareja ' + (indice + 1));
                }
            });
        }

        function actualizarTemasRuleta() {
            if (!listaTemasRuleta) return;
            const curso = selectorTema?.selectedOptions[0]?.dataset.curso || '';
            const entradas = Array.from(listaTemasRuleta.querySelectorAll('[data-ruleta-tema]'));
            entradas.forEach((entrada) => {
                const visible = curso !== '' && entrada.dataset.curso === curso;
                entrada.hidden = !visible;
                const input = entrada.querySelector('[data-ruleta-tema-input]');
                if (!visible) input.checked = false;
            });
            const seleccionados = listaTemasRuleta.querySelectorAll('[data-ruleta-tema-input]:checked').length;
            entradas.forEach((entrada) => {
                const input = entrada.querySelector('[data-ruleta-tema-input]');
                input.disabled = entrada.hidden || selector.value !== 'ruleta' || (seleccionados >= 6 && !input.checked);
            });
            if (contadorTemasRuleta) contadorTemasRuleta.textContent = seleccionados + ' de 6 secciones seleccionadas';
        }

        if (listaTemasRuleta) {
            listaTemasRuleta.addEventListener('change', actualizarTemasRuleta);
            actualizarTemasRuleta();
        }
        if (selectorTema) selectorTema.addEventListener('change', actualizarTemasRuleta);

        if (botonAgregarMemorama && plantillaMemorama && listaMemorama) {
            botonAgregarMemorama.addEventListener('click', () => {
                const filas = filasMemorama();
                if (filas.length >= maximoParejasMemorama) return;
                const nueva = plantillaMemorama.content.firstElementChild.cloneNode(true);
                const indice = filas.length;
                nueva.querySelector('legend').textContent = 'Pareja ' + (indice + 1);
                nueva.querySelector('[data-memorama-imagen]').name = 'memorama_imagenes[' + indice + ']';
                nueva.querySelector('[data-memorama-actual]').name = 'memorama_imagenes_actuales[' + indice + ']';
                listaMemorama.appendChild(nueva);
                actualizarContadorMemorama();
            });

            listaMemorama.addEventListener('click', (evento) => {
                const botonQuitar = evento.target.closest('[data-quitar-pareja]');
                if (!botonQuitar || filasMemorama().length <= 3) return;
                botonQuitar.closest('.fila-memorama-config').remove();
                actualizarContadorMemorama();
            });

            listaMemorama.addEventListener('change', (evento) => {
                const entrada = evento.target.closest('[data-memorama-imagen]');
                if (!entrada) return;
                const fila = entrada.closest('.fila-memorama-config');
                const vista = fila.querySelector('[data-memorama-previa]');
                const vistaAnterior = fila.querySelector('.memorama-vista-previa:not([data-memorama-previa])');
                const archivo = entrada.files && entrada.files[0];
                if (!archivo) {
                    entrada.setCustomValidity('');
                    vista.hidden = true;
                    if (vistaAnterior) vistaAnterior.hidden = false;
                    return;
                }
                if (archivo.size > 8 * 1024 * 1024) {
                    entrada.setCustomValidity('Cada imagen debe pesar como máximo 8 MB.');
                    entrada.reportValidity();
                    entrada.value = '';
                    vista.hidden = true;
                    if (vistaAnterior) vistaAnterior.hidden = false;
                    return;
                }
                entrada.setCustomValidity('');
                vista.src = URL.createObjectURL(archivo);
                vista.hidden = false;
                if (vistaAnterior) vistaAnterior.hidden = true;
            });
            actualizarContadorMemorama();
        }

        const textosAyuda = {
            ruleta: 'Configura de 3 a 6 temas y de 10 a 20 preguntas por partida. El estudiante juega con tres vidas.',
            preguntas: '',
            relacionar: 'Completa tres o cuatro conceptos y sus definiciones. El orden de las definiciones se mezclará para el estudiante.',
            memorama: 'Configura de 3 a 16 parejas con una imagen, el concepto y su descripción.',
            ahorcado: 'Configura tres palabras técnicas y una pista para cada una. El estudiante resolverá los tres retos.',
            sopa_letras: 'Agrega de 3 a 5 palabras únicas y una pista para cada palabra. Cada término admite de 3 a 16 letras.'
        };

        function actualizar() {
            if (!selector || !panel || !campoOculto) return;
            const formato = selector.value;
            const esJuego = formato !== 'preguntas';
            if (selectorTipo && !estaEditando && !tipoCambiadoManualmente) {
                if (esJuego && selectorTipo.value === 'Cuestionario') selectorTipo.value = 'Práctica';
                if (!esJuego && selectorTipo.value === 'Práctica') selectorTipo.value = 'Cuestionario';
            }
            panel.hidden = !esJuego;
            if (ayudaTiempo) ayudaTiempo.hidden = !esJuego;
            ayuda.textContent = textosAyuda[formato] || '';
            grupos.forEach((grupo) => {
                const visible = esJuego && grupo.dataset.formatoCampos === formato;
                grupo.hidden = !visible;
                grupo.querySelectorAll('input, textarea').forEach((input) => {
                    input.disabled = !visible;
                });
            });
            actualizarTemasRuleta();
            radiosTiempo.forEach((radio) => {
                const etiqueta = radio.closest('label');
                if (etiqueta) etiqueta.hidden = esJuego && radio.value !== 'sin_limite';
            });
            if (esJuego) {
                const sinLimite = document.querySelector('input[name="modo_tiempo"][value="sin_limite"]');
                if (sinLimite) sinLimite.checked = true;
            }
        }

        function componerContenido() {
            const formato = selector.value;
            if (formato === 'preguntas') {
                campoOculto.value = '';
                return true;
            }
            const grupo = document.querySelector('[data-formato-campos="' + formato + '"]');
            if (!grupo) return false;
            const lineas = [];
            let incompleta = null;
            if (formato === 'ruleta') {
                const seleccionados = Array.from(grupo.querySelectorAll('[data-ruleta-tema-input]:checked'));
                if (seleccionados.length < 3 || seleccionados.length > 6) {
                    window.alert('Selecciona entre 3 y 6 temas para la ruleta.');
                    return false;
                }
                const cantidadPreguntas = grupo.querySelector('#ruleta-max-preguntas');
                cantidadPreguntas.setCustomValidity('');
                const valorCantidad = Number(cantidadPreguntas.value);
                if (!Number.isInteger(valorCantidad) || valorCantidad < 10 || valorCantidad > 20) {
                    cantidadPreguntas.setCustomValidity('Indica una cantidad entre 10 y 20 preguntas.');
                    cantidadPreguntas.reportValidity();
                    return false;
                }
                campoOculto.value = seleccionados.map((entrada) => entrada.value).join('\n');
                return true;
            }
            if (formato === 'memorama') {
                let pesoTotalImagenes = 0;
                grupo.querySelectorAll('.fila-memorama-config').forEach((fila) => {
                    const concepto = fila.querySelector('[data-juego-fila="memorama"][data-campo="a"]');
                    const descripcion = fila.querySelector('[data-juego-fila="memorama"][data-campo="b"]');
                    const archivo = fila.querySelector('[data-memorama-imagen]');
                    const imagenActual = fila.querySelector('[data-memorama-actual]');
                    const a = concepto.value.trim();
                    const b = descripcion.value.trim();
                    archivo.disabled = false;
                    imagenActual.disabled = false;
                    concepto.setCustomValidity('');
                    descripcion.setCustomValidity('');
                    archivo.setCustomValidity('');
                    if (!a && !b && !archivo.files.length) {
                        archivo.disabled = true;
                        imagenActual.disabled = true;
                        return;
                    }
                    if (!a || !b) {
                        concepto.setCustomValidity('Completa el concepto y su descripción.');
                        descripcion.setCustomValidity('Completa el concepto y su descripción.');
                        incompleta = incompleta || concepto;
                        return;
                    }
                    if (!archivo.files.length && !imagenActual.value) {
                        archivo.setCustomValidity('Sube una imagen para esta pareja.');
                        incompleta = incompleta || archivo;
                        return;
                    }
                    if (archivo.files.length) pesoTotalImagenes += archivo.files[0].size;
                    const indice = lineas.length;
                    archivo.name = 'memorama_imagenes[' + indice + ']';
                    imagenActual.name = 'memorama_imagenes_actuales[' + indice + ']';
                    lineas.push(a + ' | ' + b);
                });
                if (incompleta) {
                    incompleta.reportValidity();
                    return false;
                }
                if (pesoTotalImagenes > 30 * 1024 * 1024) {
                    window.alert('Las imágenes nuevas no pueden superar 30 MB en total.');
                    return false;
                }
                if (lineas.length < 3) {
                    window.alert('Agrega al menos tres parejas con concepto, descripción e imagen.');
                    return false;
                }
                campoOculto.value = lineas.join('\n');
                return true;
            }

            grupo.querySelectorAll('[data-juego-fila="' + formato + '"]').forEach((fila) => {
                const campo = fila.dataset.campo;
                const valor = fila.value.trim();
                fila.setCustomValidity('');
                if (!valor) return;
                const contenedor = fila.closest('.fila-juego-config');
                const otro = contenedor.querySelector('[data-juego-fila="' + formato + '"][data-campo="' + (campo === 'a' ? 'b' : 'a') + '"]');
                if (!otro.value.trim()) {
                    fila.setCustomValidity('Completa los dos campos de esta fila.');
                    otro.setCustomValidity('Completa los dos campos de esta fila.');
                    incompleta = incompleta || fila;
                }
            });
            if (incompleta) {
                incompleta.reportValidity();
                return false;
            }
            grupo.querySelectorAll('.fila-juego-config').forEach((fila) => {
                const primero = fila.querySelector('[data-juego-fila="' + formato + '"][data-campo="a"]');
                const segundo = fila.querySelector('[data-juego-fila="' + formato + '"][data-campo="b"]');
                const a = primero.value.trim();
                const b = segundo.value.trim();
                if (a && b) lineas.push(a + ' | ' + b);
            });
            const minimo = 3;
            if (lineas.length < minimo) {
                window.alert(formato === 'ahorcado'
                    ? 'Completa los tres retos del ahorcado.'
                    : 'Completa al menos tres filas para este juego.');
                return false;
            }
            campoOculto.value = lineas.join('\n');
            return true;
        }

        if (selector) {
            selector.addEventListener('change', actualizar);
            actualizar();
        }
        if (selectorTipo) selectorTipo.addEventListener('change', () => { tipoCambiadoManualmente = true; });
        if (formulario) {
            formulario.addEventListener('submit', (evento) => {
                if (!componerContenido()) evento.preventDefault();
            });
        }
    })();
</script>
<script src="../../public/assets/js/mensajes.js" defer></script>
</body>
</html>