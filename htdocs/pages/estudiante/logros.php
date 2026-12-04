
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Cache-Control: no-store');

if (empty($_SESSION['id_usuario'])) {
    header('Location: ../auth/login.php');
    exit;
}

$rol = $_SESSION['rol'] ?? ($_SESSION['usuario']['rol'] ?? '');
if ($rol !== 'Estudiante') {
    header('Location: ../../public/index.php');
    exit;
}

$escapar = static fn(mixed $valor): string => htmlspecialchars(
    (string) $valor,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$idUsuario = (int) $_SESSION['id_usuario'];

$logrosObtenidos = [];
$catalogo = [];
$error = '';

try {
    require_once __DIR__ . '/../../src/Controllers/LogroController.php';

    $controlador = new LogroController();

    $logrosObtenidos = $controlador->listarPorUsuario($idUsuario);
    $catalogo = $controlador->listar(true);

} catch (Throwable $e) {
    error_log('BeatCell - error al cargar los logros: ' . $e->getMessage());
    $error = 'No se pudieron cargar tus logros. Inténtalo nuevamente.';
}

// Porcentajes globales.
$conteoPorLogro = [];
$totalEstudiantes = 0;

if ($error === '') {
    try {
        $db = (new Database())->connect();

        $totalEstudiantes = (int) $db->query(
            "SELECT COUNT(*) FROM usuarios
             WHERE rol = 'Estudiante' AND estado = 'Activo'"
        )->fetchColumn();

        $conteoPorLogro = $db->query(
            "SELECT ul.id_logro, COUNT(DISTINCT ul.id_usuario)
             FROM usuario_logros ul
             INNER JOIN usuarios u ON u.id_usuario = ul.id_usuario
             WHERE u.rol = 'Estudiante' AND u.estado = 'Activo'
             GROUP BY ul.id_logro"
        )->fetchAll(PDO::FETCH_KEY_PAIR);

    } catch (Throwable $e) {
        error_log('BeatCell - error en porcentajes: ' . $e->getMessage());

        $conteoPorLogro = [];
        $totalEstudiantes = 0;
    }
}

// Organizar logros desbloqueados y bloqueados.
$desbloqueados = [];
$idsObtenidos = [];

foreach ($logrosObtenidos as $logro) {
    $idLogro = (int) ($logro['id_logro'] ?? 0);

    if (isset($idsObtenidos[$idLogro])) {
        continue;
    }

    $idsObtenidos[$idLogro] = true;
    $desbloqueados[] = $logro;
}

$bloqueados = [];

foreach ($catalogo as $logro) {
    if (!isset($idsObtenidos[(int) ($logro['id_logro'] ?? 0)])) {
        $bloqueados[] = $logro;
    }
}

$cantidadDesbloqueados = count($desbloqueados);
$cantidadBloqueados = count($bloqueados);
$totalLogros = $cantidadDesbloqueados + $cantidadBloqueados;

$porcentajeProgreso = $totalLogros > 0
    ? (int) floor($cantidadDesbloqueados / $totalLogros * 100)
    : 0;

$coleccionCompleta = $totalLogros > 0 && $cantidadBloqueados === 0;

$mesesCortos = [
    'ene', 'feb', 'mar', 'abr', 'may', 'jun',
    'jul', 'ago', 'sep', 'oct', 'nov', 'dic'
];

$formatearFecha = static function (mixed $fecha) use ($mesesCortos): ?array {
    if (!is_string($fecha) || trim($fecha) === '') {
        return null;
    }

    try {
        $momento = new DateTimeImmutable($fecha);
    } catch (Throwable) {
        return null;
    }

    return [
        'texto' => $momento->format('j') . ' ' .
            $mesesCortos[(int) $momento->format('n') - 1] .
            ' ' . $momento->format('Y') . ' @ ' .
            $momento->format('H:i'),

        'iso' => $momento->format('Y-m-d\TH:i:s'),
    ];
};

$formatearPorcentaje = static function (float $valor): string {
    $texto = number_format($valor, 1, ',', '');

    return (
        str_ends_with($texto, ',0')
            ? substr($texto, 0, -2)
            : $texto
    ) . ' %';
};

// Iconos alternativos cuando el administrador no sube una imagen.
$iconosPorTipo = [
    'actividad' => '📝',
    'puntaje' => '🎯',
    'curso' => '🎓'
];

$obtenerIcono = static function (array $logro) use ($iconosPorTipo): string {
    $icono = trim((string) ($logro['icono'] ?? ''));

    if ($icono !== '') {
        return $icono;
    }

    return $iconosPorTipo[
        mb_strtolower(trim((string) ($logro['tipo'] ?? '')), 'UTF-8')
    ] ?? '🏆';
};

/*
 * Convierte la ruta almacenada en la base de datos
 * en una dirección accesible desde esta página.
 */
$obtenerRutaImagen = static function (mixed $ruta): ?string {
    if (!is_string($ruta) || trim($ruta) === '') {
        return null;
    }

    $ruta = trim($ruta);

    // Evita rutas externas o intentos de salir de la carpeta de imágenes.
    if (
        str_contains($ruta, '..') ||
        str_contains($ruta, '\\') ||
        preg_match('/^(?:https?:|data:|\/\/)/i', $ruta)
    ) {
        return null;
    }

    $prefijo = 'uploads/logros/';

    if (!str_starts_with($ruta, $prefijo)) {
        return null;
    }

    $nombre = substr($ruta, strlen($prefijo));

    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/i', $nombre)) {
        return null;
    }

    $rutaFisica = __DIR__ . '/../../uploads/logros/' . $nombre;

    if (!is_file($rutaFisica)) {
        return null;
    }

    // La ruta relativa se resuelve desde la ubicación de esta vista.
    return '../../uploads/logros/' . rawurlencode($nombre);
};

/*
 * Valida el enlace del logro: solo http/https (evita javascript: y similares).
 */
$obtenerEnlace = static function (mixed $url): ?string {
    if (!is_string($url) || trim($url) === '') {
        return null;
    }

    $url = trim($url);
    $esquema = strtolower((string) parse_url($url, PHP_URL_SCHEME));

    return (
        filter_var($url, FILTER_VALIDATE_URL) !== false &&
        in_array($esquema, ['http', 'https'], true)
    ) ? $url : null;
};

$hayPorcentajes = $totalEstudiantes > 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Mis logros | BeatCell</title>

    <link rel="stylesheet"
          href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">

    <link rel="stylesheet"
          href="../../public/assets/css/logros.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/logros.css') ?>">

    <style>
        /* Imágenes personalizadas de los logros */
        .pagina-logros .ls-icono-imagen {
            width: 100px;
            height: 100px;
            flex: 0 0 100px;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            border-radius: 14px;
            background: #f1f5f9;
        }

        .pagina-logros .ls-icono-imagen img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 8px;
        }

        .pagina-logros .ls-logro--bloqueado .ls-icono-imagen img {
            filter: grayscale(1);
            opacity: 0.55;
        }

        .pagina-logros .ls-icono-imagen .ls-candado {
            position: absolute;
            right: 4px;
            bottom: 4px;
            font-size: 19px;
            background: #fff;
            border-radius: 50%;
            padding: 3px;
        }

        .pagina-logros .ls-icono-simbolo {
            font-size: 48px;
        }

        @media (max-width: 600px) {
            .pagina-logros .ls-icono-imagen {
                width: 75px;
                height: 75px;
                flex-basis: 75px;
            }

            .pagina-logros .ls-icono-simbolo {
                font-size: 38px;
            }
        }
    </style>
</head>

<body class="pagina-logros">

<?php require __DIR__ . '/_navegacion.php'; ?>

<main class="ls-pagina">

    <header class="ls-cabecera">
        <div class="ls-capsula" aria-hidden="true">🏆</div>

        <div class="ls-titulos">
            <p class="ls-etiqueta">BeatCell · Aprendizaje</p>

            <h1>Mis logros</h1>

            <p class="ls-subtitulo">
                Revisa los reconocimientos que has conseguido durante tus actividades.
            </p>
        </div>
    </header>

    <?php if ($error !== ''): ?>

        <p class="ls-aviso-error" role="alert">
            <?= $escapar($error) ?>
        </p>

    <?php elseif ($totalLogros === 0): ?>

        <section class="ls-vacio">
            <div class="ls-icono ls-icono--vacio" aria-hidden="true">🏆</div>

            <h2>Todavía no hay logros disponibles</h2>

            <p>
                Cuando se publiquen nuevos logros aparecerán aquí.
                Mientras tanto, sigue avanzando con tus actividades.
            </p>

            <a class="ls-boton" href="actividades.php">
                Ver actividades
            </a>
        </section>

    <?php else: ?>

        <section class="ls-resumen" aria-label="Resumen de logros">

            <div class="ls-resumen-linea">
                <h2>Progreso de logros</h2>

                <p class="ls-resumen-cifras">
                    <strong>
                        <?= $cantidadDesbloqueados ?> de <?= $totalLogros ?>
                    </strong>

                    <span>(<?= $porcentajeProgreso ?>%)</span>
                </p>
            </div>

            <div class="ls-barra"
                 role="progressbar"
                 aria-label="Logros desbloqueados"
                 aria-valuemin="0"
                 aria-valuemax="100"
                 aria-valuenow="<?= $porcentajeProgreso ?>">

                <span style="width: <?= $porcentajeProgreso ?>%"></span>
            </div>

            <?php if ($coleccionCompleta): ?>

                <p class="ls-completo">
                    ★ ¡Colección completa! Has desbloqueado todos los logros.
                </p>

            <?php elseif ($cantidadDesbloqueados === 0): ?>

                <p class="ls-pista">
                    Aún no has desbloqueado ningún logro.
                    Completa tus actividades para conseguir el primero.
                    <a href="actividades.php">Ver actividades</a>
                </p>

            <?php endif; ?>

        </section>

        <div class="ls-filtros"
             role="group"
             aria-label="Filtrar logros"
             hidden>

            <button type="button"
                    class="activo"
                    data-filtro="todos"
                    aria-pressed="true">

                Todos (<?= $totalLogros ?>)
            </button>

            <button type="button"
                    data-filtro="desbloqueado"
                    aria-pressed="false">

                Desbloqueados (<?= $cantidadDesbloqueados ?>)
            </button>

            <button type="button"
                    data-filtro="bloqueado"
                    aria-pressed="false">

                Bloqueados (<?= $cantidadBloqueados ?>)
            </button>

        </div>

        <section class="ls-lista" aria-label="Lista de logros">

            <?php foreach (array_merge($desbloqueados, $bloqueados) as $posicion => $logro): ?>

                <?php
                $estaDesbloqueado = $posicion < $cantidadDesbloqueados;

                $idLogro = (int) ($logro['id_logro'] ?? 0);

                $fecha = $estaDesbloqueado
                    ? $formatearFecha($logro['fecha_obtenido'] ?? null)
                    : null;

                $porcentajeGlobal = $hayPorcentajes
                    ? min(
                        100.0,
                        ((int) ($conteoPorLogro[$idLogro] ?? 0))
                        / $totalEstudiantes * 100
                    )
                    : null;

                $imagen = $obtenerRutaImagen($logro['imagen'] ?? null);

                $enlace = $obtenerEnlace($logro['enlace'] ?? null);
                ?>

                <article
                    class="ls-logro <?= $estaDesbloqueado
                        ? 'ls-logro--desbloqueado'
                        : 'ls-logro--bloqueado' ?>"
                    data-estado="<?= $estaDesbloqueado
                        ? 'desbloqueado'
                        : 'bloqueado' ?>">

                    <div class="ls-icono <?= $imagen !== null ? 'ls-icono-imagen' : '' ?>"
                         aria-hidden="true">

                        <?php if ($imagen !== null): ?>

                            <img
                                src="<?= $escapar($imagen) ?>"
                                alt=""
                                loading="lazy"
                            >

                        <?php else: ?>

                            <span class="ls-icono-simbolo">
                                <?= $escapar($obtenerIcono($logro)) ?>
                            </span>

                        <?php endif; ?>

                        <?php if (!$estaDesbloqueado): ?>
                            <span class="ls-candado">🔒</span>
                        <?php endif; ?>

                    </div>

                    <div class="ls-detalle">

                        <h2>
                            <?= $escapar($logro['nombre'] ?? 'Logro') ?>
                        </h2>

                        <?php if (!empty($logro['descripcion'])): ?>

                            <p class="ls-descripcion">
                                <?= $escapar($logro['descripcion']) ?>
                            </p>

                        <?php endif; ?>

                        <?php if ($enlace !== null): ?>

                            <p class="ls-descripcion">
                                <a href="<?= $escapar($enlace) ?>"
                                   target="_blank"
                                   rel="noopener noreferrer">
                                    Más información ↗
                                </a>
                            </p>

                        <?php endif; ?>

                        <?php if (!$estaDesbloqueado && !empty($logro['condicion'])): ?>

                            <p class="ls-requisito">
                                Requisito:
                                <?= $escapar($logro['condicion']) ?>
                            </p>

                        <?php endif; ?>

                    </div>

                    <div class="ls-lateral">

                        <?php if ($estaDesbloqueado): ?>

                            <span class="ls-estado ls-estado--ok">
                                Desbloqueado
                            </span>

                            <?php if ($fecha !== null): ?>

                                <time class="ls-fecha"
                                      datetime="<?= $escapar($fecha['iso']) ?>">

                                    <?= $escapar($fecha['texto']) ?>

                                </time>

                            <?php else: ?>

                                <span class="ls-fecha">
                                    Fecha no disponible
                                </span>

                            <?php endif; ?>

                        <?php else: ?>

                            <span class="ls-estado">
                                Bloqueado
                            </span>

                        <?php endif; ?>

                        <?php if ($porcentajeGlobal !== null): ?>

                            <div class="ls-global">

                                <span>
                                    <?= $escapar(
                                        $formatearPorcentaje($porcentajeGlobal)
                                    ) ?>
                                    de los estudiantes
                                </span>

                                <div class="ls-global-barra" aria-hidden="true">
                                    <span style="width: <?= number_format(
                                        $porcentajeGlobal,
                                        1,
                                        '.',
                                        ''
                                    ) ?>%"></span>
                                </div>

                            </div>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

            <p class="ls-sin-resultados" hidden>
                No hay logros en esta categoría.
            </p>

        </section>

    <?php endif; ?>

</main>

<script>
(function () {
    var grupo = document.querySelector('.ls-filtros');

    if (!grupo) {
        return;
    }

    var botones = grupo.querySelectorAll('button[data-filtro]');
    var logros = document.querySelectorAll('.ls-logro');
    var sinResultados = document.querySelector('.ls-sin-resultados');

    grupo.hidden = false;

    botones.forEach(function (boton) {
        boton.addEventListener('click', function () {
            var filtro = boton.getAttribute('data-filtro');
            var visibles = 0;

            botones.forEach(function (otro) {
                var activo = otro === boton;

                otro.classList.toggle('activo', activo);

                otro.setAttribute(
                    'aria-pressed',
                    activo ? 'true' : 'false'
                );
            });

            logros.forEach(function (logro) {
                var mostrar =
                    filtro === 'todos' ||
                    logro.getAttribute('data-estado') === filtro;

                logro.hidden = !mostrar;

                if (mostrar) {
                    visibles++;
                }
            });

            if (sinResultados) {
                sinResultados.hidden = visibles !== 0;
            }
        });
    });
})();
</script>

</body>
</html>
