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

require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Services/RangoService.php';
require_once __DIR__ . '/../../src/Support/RangoVista.php';

$escapar = static fn(mixed $valor): string => htmlspecialchars(
    (string) $valor,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$idUsuario = (int) $_SESSION['id_usuario'];
$info = null;
$error = '';

try {
    $db = (new Database())->connect();
    $info = (new RangoService($db))->paraUsuario($idUsuario);
} catch (Throwable $e) {
    error_log('BeatCell - error al cargar el rango: ' . $e->getMessage());
    $error = 'No se pudo cargar tu rango. Inténtalo nuevamente.';
}

$actual = null;
$siguiente = null;
$escalera = [];
$puntos = 0;
$actividades = 0;
$avance = 0;
if ($error === '' && is_array($info)) {
    $actual = $info['rango'];
    $siguiente = $info['siguiente'];
    $escalera = $info['rangos'];
    $puntos = (int) $info['puntos'];
    $actividades = (int) $info['actividades'];
    $avance = max(0, min(100, (int) floor((float) $info['avance'])));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi rango | BeatCell</title>
    <link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/rangos.css?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/css/rangos.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/mi_rango.css?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/css/mi_rango.css') ?>">
</head>
<body class="pagina-rangos">
<?php require __DIR__ . '/_navegacion.php'; ?>
<main class="rg-pagina">

    <?php if ($error !== ''): ?>
        <section class="rg-cabecera">
            <div class="rg-capsula" aria-hidden="true">🏅</div>
            <div class="rg-titulos">
                <p class="rg-etiqueta">Tu progreso</p>
                <h1>Mi rango</h1>
            </div>
            <div class="rg-acciones">
                <a class="rg-enlace" href="logros.php">Mis logros</a>
            </div>
        </section>
        <div class="rg-vacio">
            <p class="rg-aviso-error" role="alert"><?= $escapar($error) ?></p>
            <a class="rg-boton" href="rangos.php">Reintentar</a>
        </div>
    <?php else: ?>

        <!-- Cabecera con el rango actual -->
        <section class="rg-cabecera" aria-labelledby="titulo-rango">
            <div class="rg-capsula" aria-hidden="true">
                <?= $actual !== null ? RangoVista::emblema($actual) : '🏅' ?>
            </div>
            <div class="rg-titulos">
                <p class="rg-etiqueta">Tu rango actual</p>
                <h1 id="titulo-rango"><?= $escapar($actual['nombre'] ?? 'Sin rango todavía') ?></h1>
                <p class="rg-subtitulo">
                    <?= $escapar(RangoVista::puntos($puntos)) ?>
                    · <?= $actividades ?> <?= $actividades === 1 ? 'actividad realizada' : 'actividades realizadas' ?>
                </p>
            </div>
            <div class="rg-acciones">
                <a class="rg-enlace" href="logros.php">Mis logros</a>
                <a class="rg-enlace" href="actividades.php">Actividades</a>
            </div>
        </section>

        <?php if ($escalera === []): ?>
            <div class="rg-vacio"><p>Aún no hay rangos disponibles. Vuelve más tarde.</p></div>
        <?php else: ?>

            <!-- Progreso hacia el siguiente rango -->
            <section class="rg-tarjeta" aria-labelledby="titulo-progreso">
                <div class="rg-linea">
                    <?php if ($siguiente !== null): ?>
                        <h2 id="titulo-progreso">Camino a <?= $escapar($siguiente['nombre']) ?></h2>
                        <p class="rg-cifras">
                            <strong><?= $escapar(number_format($puntos, 0, ',', '.')) ?></strong>
                            / <?= $escapar(RangoVista::puntos((int) $siguiente['puntos_minimos'])) ?>
                        </p>
                    <?php else: ?>
                        <h2 id="titulo-progreso">Tu progreso</h2>
                    <?php endif; ?>
                </div>
                <div class="rg-barra" role="progressbar" aria-labelledby="titulo-progreso"
                     aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $avance ?>">
                    <span style="width: <?= $avance ?>%"></span>
                </div>
                <?php if ($siguiente !== null): ?>
                    <?php $faltan = (int) $info['faltan']; ?>
                    <p class="rg-pista">
                        Te <?= $faltan === 1 ? 'falta' : 'faltan' ?>
                        <strong><?= $escapar(RangoVista::puntos($faltan)) ?></strong>
                        para llegar a <strong><?= $escapar($siguiente['nombre']) ?></strong>.
                        Tus puntos son la suma del mejor puntaje que has obtenido en cada actividad.
                    </p>
                <?php else: ?>
                    <p class="rg-completo">¡Alcanzaste el rango más alto!</p>
                <?php endif; ?>
            </section>

            <!-- Escalera de rangos -->
            <section class="rg-tarjeta" aria-labelledby="titulo-escalera">
                <div class="rg-linea">
                    <h2 id="titulo-escalera">Todos los rangos</h2>
                </div>
                <ul class="rg-lista">
                    <?php foreach ($escalera as $rango): ?>
                        <?php
                        $minimo = (int) $rango['puntos_minimos'];
                        $alcanzado = $puntos >= $minimo;
                        $esActual = $actual !== null && (int) $actual['id_rango'] === (int) $rango['id_rango'];
                        $claseFila = $esActual ? 'rg-fila--actual' : ($alcanzado ? 'rg-fila--alcanzado' : 'rg-fila--bloqueado');
                        ?>
                        <li class="rg-fila <?= $claseFila ?>">
                            <span class="rg-icono rg-icono--rango" aria-hidden="true" style="<?= $escapar(RangoVista::estilo($rango['color'] ?? null)) ?>">
                                <?= RangoVista::emblema($rango) ?>
                            </span>
                            <div class="rg-detalle">
                                <h3><?= $escapar($rango['nombre']) ?></h3>
                                <p><?= $minimo === 0 ? 'Desde el inicio' : 'Desde ' . $escapar(RangoVista::puntos($minimo)) ?></p>
                            </div>
                            <?php if ($esActual): ?>
                                <span class="rg-estado rg-estado--actual">Tu rango</span>
                            <?php elseif ($alcanzado): ?>
                                <span class="rg-estado rg-estado--ok">Alcanzado</span>
                            <?php else: ?>
                                <span class="rg-estado">Bloqueado</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>

        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>