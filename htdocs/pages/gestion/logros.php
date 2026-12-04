<?php
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../../src/Controllers/LogroController.php';
require_once __DIR__ . '/../../src/Services/LogroService.php';

AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');

if (empty($_SESSION['csrf_gestion'])) {
    $_SESSION['csrf_gestion'] = bin2hex(random_bytes(32));
}

/*
 * Tipos de logro que el sistema sabe otorgar automáticamente (ver LogroService).
 * La condición NO se escribe a mano: se arma aquí con el formato exacto que el servicio entiende,
 * así un logro creado desde esta pantalla siempre es funcional.
 */
$tiposLogro = [
    'Actividad' => [
        'etiqueta' => 'Actividades completadas',
        'ayuda' => 'Cuenta las actividades distintas que el estudiante ha resuelto (aprobadas o no).',
        'unidad' => 'actividades',
        'min' => 1,
        'max' => 1000,
    ],
    'Puntaje' => [
        'etiqueta' => 'Porcentaje en una actividad',
        'ayuda' => 'Se consigue al sacar ese porcentaje o más en una sola actividad.',
        'unidad' => '%',
        'min' => 1,
        'max' => 100,
    ],
    'Curso' => [
        'etiqueta' => 'Cursos completados',
        'ayuda' => 'Cuenta los cursos en los que el estudiante aprobó todas las actividades activas.',
        'unidad' => 'cursos',
        'min' => 1,
        'max' => 100,
    ],
];

// Texto de condición en el formato que lee LogroService.
$armarCondicion = static function (string $tipo, int $valor): string {
    return match ($tipo) {
        'Actividad' => 'Completar ' . $valor . ($valor === 1 ? ' actividad' : ' actividades'),
        'Puntaje' => 'Obtener ' . $valor . '%',
        'Curso' => 'Completar ' . $valor . ($valor === 1 ? ' curso' : ' cursos'),
        default => '',
    };
};

// Interpreta un logro ya guardado con las mismas reglas que LogroService. Devuelve null si no se entiende.
$leerCondicion = static function (?string $tipo, ?string $condicion): ?array {
    $alias = [
        'actividad' => 'Actividad', 'actividades' => 'Actividad',
        'puntaje' => 'Puntaje', 'puntajes' => 'Puntaje', 'porcentaje' => 'Puntaje',
        'puntuacion' => 'Puntaje', 'puntuación' => 'Puntaje', 'puntuaciones' => 'Puntaje',
        'curso' => 'Curso', 'cursos' => 'Curso',
    ];
    $tipoNormal = $alias[mb_strtolower(trim((string) $tipo), 'UTF-8')] ?? null;

    if ($tipoNormal === null) {
        return null;
    }

    $patrones = [
        'Actividad' => '/(\d+)\s*actividad/u',
        'Puntaje' => '/(\d+(?:[.,]\d+)?)\s*%/u',
        'Curso' => '/(\d+)\s*curso/u',
    ];

    if (preg_match($patrones[$tipoNormal], mb_strtolower(trim((string) $condicion), 'UTF-8'), $m) !== 1) {
        return null;
    }

    return ['tipo' => $tipoNormal, 'valor' => (int) round((float) str_replace(',', '.', $m[1]))];
};

// Valida el formulario y devuelve los campos listos para guardar.
$leerFormulario = static function (array $post) use ($tiposLogro, $armarCondicion): array {
    $nombre = trim((string) ($post['nombre'] ?? ''));
    $descripcion = trim((string) ($post['descripcion'] ?? ''));
    $icono = trim((string) ($post['icono'] ?? ''));
    $tipo = (string) ($post['tipo'] ?? '');

    if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 100) {
        throw new InvalidArgumentException('El nombre es obligatorio y puede tener hasta 100 caracteres.');
    }

    if (mb_strlen($descripcion, 'UTF-8') > 500) {
        throw new InvalidArgumentException('La descripción puede tener hasta 500 caracteres.');
    }

    if (mb_strlen($icono, 'UTF-8') > 16) {
        throw new InvalidArgumentException('El icono debe ser un emoji o un texto corto (hasta 16 caracteres).');
    }

    if (!isset($tiposLogro[$tipo])) {
        throw new InvalidArgumentException('Elige cómo se consigue el logro.');
    }

    $regla = $tiposLogro[$tipo];
    $valor = filter_var($post['valor'] ?? null, FILTER_VALIDATE_INT);

    if ($valor === false || $valor < $regla['min'] || $valor > $regla['max']) {
        throw new InvalidArgumentException(
            'El número debe estar entre ' . $regla['min'] . ' y ' . $regla['max'] . ' para este tipo de logro.'
        );
    }

    $enlace = trim((string) ($post['enlace'] ?? ''));

    if ($enlace !== '') {
        $esquema = strtolower((string) parse_url($enlace, PHP_URL_SCHEME));

        if (
            mb_strlen($enlace, 'UTF-8') > 255 ||
            filter_var($enlace, FILTER_VALIDATE_URL) === false ||
            !in_array($esquema, ['http', 'https'], true)
        ) {
            throw new InvalidArgumentException('El enlace debe ser una URL válida (http:// o https://).');
        }
    }

    return [
        'nombre' => $nombre,
        'descripcion' => $descripcion,
        'icono' => $icono,
        'tipo' => $tipo,
        'condicion' => $armarCondicion($tipo, (int) $valor),
        'enlace' => $enlace,
    ];
};

// Sube la imagen (PNG) y convierte los errores de subida en mensajes para el usuario.
$subirImagen = static function (LogroController $c): ?string {
    try {
        return $c->subirImagen($_FILES['imagen'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
    } catch (RuntimeException $e) {
        throw new InvalidArgumentException($e->getMessage());
    }
};

// Ruta de la imagen accesible desde esta vista (solo la carpeta de logros).
$rutaImagenWeb = static function (mixed $ruta): ?string {
    if (
        !is_string($ruta) ||
        !str_starts_with($ruta, 'uploads/logros/') ||
        str_contains($ruta, '..') ||
        str_contains($ruta, '\\')
    ) {
        return null;
    }

    return '../../' . $ruta;
};

$mensaje = null;
$datos = $_POST;
$idEditar = (int) ($_GET['editar'] ?? 0);
$logroEditar = null;
$logros = [];
$otorgados = [];
$totalEstudiantes = 0;
$totales = ['Actividad' => 0, 'Curso' => 0];

try {
    $controller = new LogroController();
    $db = (new Database())->connect();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';

        if (!is_string($token) || !hash_equals($_SESSION['csrf_gestion'], $token)) {
            throw new InvalidArgumentException('La sesión del formulario expiró. Recarga la página.');
        }

        $accion = $_POST['accion'] ?? '';
        $idLogro = (int) ($_POST['id_logro'] ?? 0);

        if ($accion === 'crear') {
            $campos = $leerFormulario($_POST) + ['estado' => 'Activo'];
            $imagen = $subirImagen($controller);

            if ($imagen !== null) {
                $campos['imagen'] = $imagen;
            }

            try {
                $controller->crear($campos);
            } catch (Throwable $e) {
                $controller->eliminarImagen($imagen); // no dejar archivos huérfanos
                throw $e;
            }

            header('Location: logros.php?ok=creado');
            exit;
        }

        if ($accion === 'actualizar') {
            $actual = $idLogro > 0 ? $controller->obtenerPorId($idLogro) : null;

            if ($actual === null) {
                throw new InvalidArgumentException('El logro no existe.');
            }

            $campos = $leerFormulario($_POST);
            $imagen = $subirImagen($controller);
            $quitar = !empty($_POST['quitar_imagen']);

            if ($imagen !== null) {
                $campos['imagen'] = $imagen;
            } elseif ($quitar) {
                $campos['imagen'] = '';
            }

            try {
                $controller->actualizar($idLogro, $campos);
            } catch (Throwable $e) {
                $controller->eliminarImagen($imagen);
                throw $e;
            }

            if ($imagen !== null || $quitar) {
                $controller->eliminarImagen($actual['imagen'] ?? null); // borra la anterior
            }

            header('Location: logros.php?ok=actualizado');
            exit;
        }

        if ($accion === 'estado') {
            if ($idLogro < 1 || $controller->obtenerPorId($idLogro) === null) {
                throw new InvalidArgumentException('El logro no existe.');
            }

            $controller->cambiarEstado($idLogro, (string) ($_POST['estado'] ?? ''));
            header('Location: logros.php?ok=estado');
            exit;
        }

        if ($accion === 'eliminar') {
            if ($idLogro < 1 || $controller->obtenerPorId($idLogro) === null) {
                throw new InvalidArgumentException('El logro no existe.');
            }

            $stmt = $db->prepare('SELECT COUNT(*) FROM usuario_logros WHERE id_logro = ?');
            $stmt->execute([$idLogro]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new InvalidArgumentException(
                    'Este logro ya fue conseguido por estudiantes. Desactívalo en lugar de eliminarlo.'
                );
            }

            $controller->eliminar($idLogro);
            header('Location: logros.php?ok=eliminado');
            exit;
        }

        if ($accion === 'otorgar') {
            // Revisa a todos los estudiantes activos y entrega los logros que ya cumplen.
            $estudiantes = $db->query(
                "SELECT id_usuario FROM usuarios WHERE rol = 'Estudiante' AND estado = 'Activo'"
            )->fetchAll(PDO::FETCH_COLUMN);
            $servicio = new LogroService($db);
            $totalOtorgados = 0;
            $conLogros = 0;

            foreach ($estudiantes as $idEstudiante) {
                $nuevos = $servicio->evaluarPendientes((int) $idEstudiante);

                if ($nuevos !== []) {
                    $totalOtorgados += count($nuevos);
                    $conLogros++;
                }
            }

            header('Location: logros.php?ok=otorgado&n=' . $totalOtorgados . '&e=' . $conLogros);
            exit;
        }
    }

    $logros = $controller->listar();

    if ($idEditar > 0) {
        $logroEditar = $controller->obtenerPorId($idEditar) ?? null;

        if (!$logroEditar) {
            $mensaje = ['tipo' => 'danger', 'texto' => 'El logro no existe.'];
            $idEditar = 0;
        }
    }

    $otorgados = $db->query(
        'SELECT id_logro, COUNT(*) FROM usuario_logros GROUP BY id_logro'
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    $totalEstudiantes = (int) $db->query(
        "SELECT COUNT(*) FROM usuarios WHERE rol = 'Estudiante' AND estado = 'Activo'"
    )->fetchColumn();

    $totales['Actividad'] = (int) $db->query(
        "SELECT COUNT(*) FROM actividades WHERE estado = 'Activo'"
    )->fetchColumn();

    // Mismo criterio que LogroService: cursos activos que tienen al menos una actividad activa.
    $totales['Curso'] = (int) $db->query(
        "SELECT COUNT(*) FROM (
             SELECT c.id_curso
             FROM cursos c
             INNER JOIN modulos m ON m.id_curso = c.id_curso AND m.estado = 'Activo'
             INNER JOIN temas t ON t.id_modulo = m.id_modulo AND t.estado = 'Activo'
             INNER JOIN actividades a ON a.id_tema = t.id_tema AND a.estado = 'Activo'
             WHERE c.estado = 'Activo'
             GROUP BY c.id_curso
         ) AS cursos_con_actividades"
    )->fetchColumn();

    if (isset($_GET['ok'])) {
        $mensajes = [
            'creado' => 'Logro creado. Se otorgará a los estudiantes cuando terminen una actividad y cumplan la condición.',
            'actualizado' => 'Logro actualizado correctamente.',
            'estado' => 'Estado del logro actualizado.',
            'eliminado' => 'Logro eliminado.',
        ];

        if ($_GET['ok'] === 'otorgado') {
            $n = max(0, (int) ($_GET['n'] ?? 0));
            $est = max(0, (int) ($_GET['e'] ?? 0));
            $mensaje = $n > 0
                ? ['tipo' => 'success', 'texto' => 'Se otorgaron ' . $n . ($n === 1 ? ' logro' : ' logros')
                    . ' a ' . $est . ($est === 1 ? ' estudiante' : ' estudiantes') . ' que ya cumplían las condiciones.']
                : ['tipo' => 'info', 'texto' => 'Revisé a todos los estudiantes activos: nadie tenía logros pendientes por otorgar.'];
        } elseif (isset($mensajes[$_GET['ok']])) {
            $mensaje = ['tipo' => 'success', 'texto' => $mensajes[$_GET['ok']]];
        }
    }
} catch (InvalidArgumentException $e) {
    $mensaje = ['tipo' => 'danger', 'texto' => $e->getMessage()];
    $idEditar = (int) ($datos['id_logro'] ?? 0);

    if ($idEditar > 0) {
        $logroEditar = ['id_logro' => $idEditar, 'nombre' => '', 'descripcion' => '', 'icono' => '', 'tipo' => '', 'condicion' => '', 'imagen' => '', 'enlace' => ''];
    }

    try {
        $logros = $logros ?: (new LogroController())->listar();
        $db = $db ?? (new Database())->connect();
        $otorgados = $db->query('SELECT id_logro, COUNT(*) FROM usuario_logros GROUP BY id_logro')->fetchAll(PDO::FETCH_KEY_PAIR);
        $totalEstudiantes = (int) $db->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'Estudiante' AND estado = 'Activo'")->fetchColumn();
    } catch (Throwable $inner) {
        error_log('BeatCell - logros (recarga tras error): ' . $inner->getMessage());
    }
} catch (Throwable $e) {
    error_log('BeatCell - logros: ' . $e->getMessage());
    $mensaje = ['tipo' => 'danger', 'texto' => 'No se pudo completar la operación.'];
}

// Valores que se muestran en el formulario (lo recién escrito tiene prioridad sobre lo guardado).
$interpretado = $logroEditar ? $leerCondicion($logroEditar['tipo'] ?? null, $logroEditar['condicion'] ?? null) : null;
$formNombre = $datos['nombre'] ?? ($logroEditar['nombre'] ?? '');
$formDescripcion = $datos['descripcion'] ?? ($logroEditar['descripcion'] ?? '');
$formIcono = $datos['icono'] ?? ($logroEditar['icono'] ?? '');
$formTipo = $datos['tipo'] ?? ($interpretado['tipo'] ?? '');
$formValor = $datos['valor'] ?? ($interpretado['valor'] ?? '');
$condicionNoReconocida = $logroEditar && $interpretado === null && !isset($datos['tipo']);
$sugerencias = ['🏆', '🥇', '⭐', '🔥', '🚀', '🎯', '📝', '🎓', '💡', '📱', '🔧', '⚡'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Logros - BeatCell</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/mensajes.css">
    <link rel="stylesheet" href="../../public/assets/css/gestion.css">
</head>
<body class="bg-light kh-body kh-gestion-body kh-gestion-logros">
<?php $paginaActiva = 'logros.php'; require __DIR__ . '/_menu_gestion.php'; ?>
<header class="kh-topbar">
    <div class="kh-topbar-inner">
        <h1 class="kh-titulo"><i class="bi bi-trophy-fill" aria-hidden="true"></i> Gestión de Logros</h1>
    </div>
</header>
<div class="container py-4 kh-gestion-main">

    <?php if ($mensaje): ?>
        <div class="alert alert-<?= e($mensaje['tipo']) ?>">
            <?= e($mensaje['texto']) ?>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card kh-panel">
                <div class="card-header kh-panel-cabecera">
                    <h2><i class="bi bi-plus-circle" aria-hidden="true"></i> <?= $logroEditar ? 'Editar logro' : 'Nuevo logro' ?></h2>
                </div>
                <div class="card-body">

                    <?php if ($condicionNoReconocida): ?>
                        <div class="alert alert-warning small">
                            Este logro tiene una condición que el sistema no entiende
                            (<?= e($logroEditar['condicion'] ?? '') ?>), por eso no se otorga.
                            Elige abajo cómo se consigue y guarda para que funcione.
                        </div>
                    <?php endif; ?>

                    <form method="post" id="formulario-logro" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                        <input type="hidden" name="accion" value="<?= $logroEditar ? 'actualizar' : 'crear' ?>">
                        <?php if ($logroEditar): ?>
                            <input type="hidden" name="id_logro" value="<?= (int) $logroEditar['id_logro'] ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="nombre" class="form-label">Nombre</label>
                            <input type="text" id="nombre" name="nombre" class="form-control"
                                   maxlength="100" value="<?= e($formNombre) ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="descripcion" class="form-label">Descripción <span class="text-muted fw-normal">(opcional)</span></label>
                            <textarea id="descripcion" name="descripcion" class="form-control" rows="2"
                                      maxlength="500"><?= e($formDescripcion) ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="icono" class="form-label">Icono <span class="text-muted fw-normal">(opcional)</span></label>
                            <input type="text" id="icono" name="icono" class="form-control" maxlength="16"
                                   value="<?= e($formIcono) ?>" placeholder="Un emoji, por ejemplo 🏆">
                            <div class="d-flex flex-wrap gap-1 mt-2" aria-label="Iconos sugeridos">
                                <?php foreach ($sugerencias as $emoji): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary js-emoji"
                                            data-emoji="<?= e($emoji) ?>" aria-label="Usar <?= e($emoji) ?>"><?= e($emoji) ?></button>
                                <?php endforeach; ?>
                            </div>
                            <div class="form-text">Si lo dejas vacío se usa un icono según el tipo de logro.</div>
                        </div>

                        <div class="mb-3">
                            <label for="imagen" class="form-label">Imagen <span class="text-muted fw-normal">(opcional, PNG)</span></label>
                            <input type="file" id="imagen" name="imagen" class="form-control" accept="image/png">
                            <div class="form-text">Máximo 3 MB. Si la subes, se muestra en lugar del icono.</div>

                            <?php $imagenActual = $logroEditar ? $rutaImagenWeb($logroEditar['imagen'] ?? null) : null; ?>
                            <?php if ($imagenActual !== null): ?>
                                <div class="d-flex align-items-center gap-2 mt-2">
                                    <img src="<?= e($imagenActual) ?>" alt="" width="56" height="56"
                                         class="border rounded bg-white" style="object-fit: contain;">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="quitar_imagen" id="quitar_imagen" value="1">
                                        <label class="form-check-label" for="quitar_imagen">Quitar imagen actual</label>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <img id="vista-previa" alt="" class="mt-2 border rounded bg-white d-none"
                                 width="56" height="56" style="object-fit: contain;">
                        </div>

                        <div class="mb-3">
                            <label for="enlace" class="form-label">Enlace <span class="text-muted fw-normal">(opcional)</span></label>
                            <input type="url" id="enlace" name="enlace" class="form-control" maxlength="255"
                                   placeholder="https://..."
                                   value="<?= e($datos['enlace'] ?? ($logroEditar['enlace'] ?? '')) ?>">
                            <div class="form-text">Se mostrará a los estudiantes como «Más información».</div>
                        </div>

                        <div class="mb-3">
                            <label for="tipo" class="form-label">¿Cómo se consigue?</label>
                            <select id="tipo" name="tipo" class="form-select" required>
                                <option value="">Elige una opción…</option>
                                <?php foreach ($tiposLogro as $clave => $regla): ?>
                                    <option value="<?= e($clave) ?>" <?= $formTipo === $clave ? 'selected' : '' ?>><?= e($regla['etiqueta']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="valor" class="form-label">Cantidad requerida</label>
                            <div class="input-group">
                                <input type="number" id="valor" name="valor" class="form-control"
                                       min="1" max="1000" step="1" value="<?= e($formValor) ?>" required>
                                <span class="input-group-text" id="unidad-valor">—</span>
                            </div>
                            <div class="form-text" id="ayuda-tipo">Primero elige cómo se consigue el logro.</div>
                        </div>

                        <div class="alert alert-secondary py-2 small" aria-live="polite">
                            Condición que se guardará: <strong id="vista-condicion">—</strong>
                        </div>

                        <button class="btn btn-primary">
                            <?= $logroEditar ? 'Guardar cambios' : 'Crear logro' ?>
                        </button>
                        <?php if ($logroEditar): ?>
                            <a href="logros.php" class="btn btn-outline-secondary">Cancelar</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card kh-panel mb-3">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <p class="mb-0 small text-muted" style="max-width: 36rem;">
                        Los logros se otorgan solos cuando un estudiante termina una actividad.
                        Si acabas de crear uno, usa este botón para que lo reciban ahora quienes
                        ya cumplen la condición.
                    </p>
                    <form method="post" onsubmit="return confirm('¿Revisar a todos los estudiantes activos y otorgar los logros pendientes?')">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                        <input type="hidden" name="accion" value="otorgar">
                        <button class="btn btn-outline-primary text-nowrap">Otorgar a quienes ya cumplen</button>
                    </form>
                </div>
            </div>

            <div class="card kh-panel">
                <div class="card-header kh-panel-cabecera">
                    <h2><i class="bi bi-award" aria-hidden="true"></i> Logros registrados</h2>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($logros)): ?>
                        <p class="p-3 mb-0 text-muted">Aún no hay logros. Crea el primero con el formulario.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>Logro</th>
                                    <th>Cómo se consigue</th>
                                    <th>Lo tienen</th>
                                    <th>Estado</th>
                                    <th></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($logros as $logro): ?>
                                    <?php
                                    $idLogro = (int) $logro['id_logro'];
                                    $activo = ($logro['estado'] ?? '') === 'Activo';
                                    $entendido = $leerCondicion($logro['tipo'] ?? null, $logro['condicion'] ?? null);
                                    $cantidadOtorgados = (int) ($otorgados[$idLogro] ?? 0);
                                    $imposible = $entendido !== null
                                        && isset($totales[$entendido['tipo']])
                                        && $entendido['valor'] > $totales[$entendido['tipo']];
                                    $icono = trim((string) ($logro['icono'] ?? ''));
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <?php $img = $rutaImagenWeb($logro['imagen'] ?? null); ?>
                                                <?php if ($img !== null): ?>
                                                    <img src="<?= e($img) ?>" alt="" width="40" height="40" style="object-fit: contain;">
                                                <?php else: ?>
                                                    <span class="fs-4" aria-hidden="true"><?= e($icono !== '' ? $icono : '🏆') ?></span>
                                                <?php endif; ?>
                                                <div>
                                                    <strong><?= e($logro['nombre']) ?></strong>
                                                    <?php if (!empty($logro['descripcion'])): ?>
                                                        <div class="small text-muted"><?= e($logro['descripcion']) ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <?= e($logro['condicion'] ?? '—') ?>
                                            <?php if ($entendido === null): ?>
                                                <div><span class="badge text-bg-warning">Formato no reconocido: no se otorgará</span></div>
                                            <?php elseif ($imposible): ?>
                                                <div><span class="badge text-bg-secondary">Hoy no se puede conseguir (hay <?= (int) $totales[$entendido['tipo']] ?>)</span></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-nowrap">
                                            <?= $cantidadOtorgados ?> de <?= $totalEstudiantes ?>
                                        </td>
                                        <td><?= e($logro['estado']) ?></td>
                                        <td class="text-end text-nowrap">
                                            <a href="logros.php?editar=<?= $idLogro ?>" class="btn btn-sm btn-outline-primary">Editar</a>
                                            <form method="post" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                                                <input type="hidden" name="accion" value="estado">
                                                <input type="hidden" name="id_logro" value="<?= $idLogro ?>">
                                                <input type="hidden" name="estado" value="<?= $activo ? 'Inactivo' : 'Activo' ?>">
                                                <button class="btn btn-sm btn-outline-<?= $activo ? 'danger' : 'success' ?>">
                                                    <?= $activo ? 'Desactivar' : 'Activar' ?>
                                                </button>
                                            </form>
                                            <?php if ($cantidadOtorgados === 0): ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este logro? No se puede deshacer.')">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_gestion']) ?>">
                                                    <input type="hidden" name="accion" value="eliminar">
                                                    <input type="hidden" name="id_logro" value="<?= $idLogro ?>">
                                                    <button class="btn btn-sm btn-outline-secondary">Eliminar</button>
                                                </form>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-outline-secondary" disabled
                                                        title="Ya lo tienen estudiantes: desactívalo en lugar de eliminarlo.">Eliminar</button>
                                            <?php endif; ?>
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
</div>

<script>
    (function () {
        var reglas = <?= json_encode(
            array_map(static fn(array $r): array => [
                'ayuda' => $r['ayuda'], 'unidad' => $r['unidad'], 'min' => $r['min'], 'max' => $r['max'],
            ], $tiposLogro),
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        ) ?>;
        var totales = <?= json_encode($totales) ?>;
        var tipo = document.getElementById('tipo');
        var valor = document.getElementById('valor');
        var unidad = document.getElementById('unidad-valor');
        var ayuda = document.getElementById('ayuda-tipo');
        var vista = document.getElementById('vista-condicion');
        var icono = document.getElementById('icono');

        function condicion(t, n) {
            if (t === 'Actividad') { return 'Completar ' + n + (n === 1 ? ' actividad' : ' actividades'); }
            if (t === 'Puntaje') { return 'Obtener ' + n + '%'; }
            if (t === 'Curso') { return 'Completar ' + n + (n === 1 ? ' curso' : ' cursos'); }
            return '';
        }

        function actualizar() {
            var regla = reglas[tipo.value];
            if (!regla) {
                unidad.textContent = '—';
                ayuda.textContent = 'Primero elige cómo se consigue el logro.';
                vista.textContent = '—';
                return;
            }

            valor.min = regla.min;
            valor.max = regla.max;
            unidad.textContent = regla.unidad;

            var n = parseInt(valor.value, 10);
            var texto = regla.ayuda;
            if (!isNaN(n) && totales[tipo.value] !== undefined && n > totales[tipo.value]) {
                texto += ' Hoy solo hay ' + totales[tipo.value] + ', así que nadie podría conseguirlo todavía.';
            }
            ayuda.textContent = texto;
            vista.textContent = isNaN(n) ? '—' : condicion(tipo.value, n);
        }

        tipo.addEventListener('change', actualizar);
        valor.addEventListener('input', actualizar);

        document.querySelectorAll('.js-emoji').forEach(function (boton) {
            boton.addEventListener('click', function () {
                icono.value = boton.getAttribute('data-emoji');
                icono.focus();
            });
        });

        var archivo = document.getElementById('imagen');
        var previa = document.getElementById('vista-previa');
        archivo.addEventListener('change', function () {
            var f = archivo.files[0];
            if (!f) { previa.classList.add('d-none'); return; }
            previa.src = URL.createObjectURL(f);
            previa.classList.remove('d-none');
        });

        actualizar();
    })();
</script>
</body>
</html>