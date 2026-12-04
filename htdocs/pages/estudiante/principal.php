<?php
// La sesión contiene los datos guardados al iniciar sesión.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Cache-Control: no-store');

// Solo un estudiante autenticado puede entrar a esta página.
if (empty($_SESSION['id_usuario'])) {
    header('Location: ../auth/login.php');
    exit;
}
if (($_SESSION['rol'] ?? '') !== 'Estudiante') {
    header('Location: ../../public/index.php');
    exit;
}

// Se escapan los datos antes de mostrarlos en HTML.
$usuario = $_SESSION['usuario'] ?? [];
$nombre = trim(($usuario['nombres'] ?? '') . ' ' . ($usuario['apellidos'] ?? ''));
$nombre = $nombre !== '' ? $nombre : 'Estudiante';
$escapar = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');

// Token para que el cierre de sesión provenga del formulario del sistema.
if (empty($_SESSION['csrf_logout'])) {
    $_SESSION['csrf_logout'] = bin2hex(random_bytes(32));
}

// Consulta únicamente los datos del estudiante autenticado.
require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Models/ResultadoModel.php';
require_once __DIR__ . '/../../src/Models/TiempoActividad.php';
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';
require_once __DIR__ . '/../../src/Support/AccesoCursos.php';
$resumen = null;
$ultimosResultados = [];
$errorDatos = '';
$cursosInicio = [];
try {
    $db = (new Database())->connect();
    $idUsuario = (int) $_SESSION['id_usuario'];

    // Cursos activos y avance real del estudiante en cada uno.
    $consultaCursos = $db->prepare(
        "SELECT c.id_curso, c.nombre, c.descripcion, c.imagen,
            (SELECT COUNT(DISTINCT a.id_actividad)
             FROM actividades a
             INNER JOIN temas t ON t.id_tema = a.id_tema AND t.estado = 'Activo'
             INNER JOIN modulos m ON m.id_modulo = t.id_modulo AND m.estado = 'Activo'
             WHERE m.id_curso = c.id_curso
               AND a.estado = 'Activo'
               AND EXISTS (SELECT 1 FROM preguntas p WHERE p.id_actividad = a.id_actividad AND p.estado = 'Activo')) AS total_actividades,
            (SELECT COUNT(DISTINCT r.id_actividad)
             FROM resultados r
             INNER JOIN actividades a ON a.id_actividad = r.id_actividad AND a.estado = 'Activo'
             INNER JOIN temas t ON t.id_tema = a.id_tema AND t.estado = 'Activo'
             INNER JOIN modulos m ON m.id_modulo = t.id_modulo AND m.estado = 'Activo'
             WHERE m.id_curso = c.id_curso AND r.id_usuario = ?) AS realizadas
         FROM cursos c
         WHERE c.estado = 'Activo'
           AND " . AccesoCursos::condicion($idUsuario, 'c') . "
         ORDER BY c.nombre, c.id_curso
         LIMIT 3"
    );
    $consultaCursos->execute([$idUsuario]);
    $cursosInicio = $consultaCursos->fetchAll(PDO::FETCH_ASSOC);
    // "Pendientes" = actividades que el estudiante todavía puede resolver (mismas reglas que la lista de actividades).
    $filtroPlazo = TiempoActividad::BLOQUEAR_ENTREGA_VENCIDA ? ' AND (a.fecha_limite IS NULL OR a.fecha_limite >= ?)' : '';
    $parametros = [$idUsuario];
    if ($filtroPlazo !== '') {
        $parametros[] = date('Y-m-d H:i:s');
    }
    array_push($parametros, $idUsuario, $idUsuario);
    $consulta = $db->prepare(
        "SELECT
            (SELECT COUNT(DISTINCT id_actividad) FROM resultados WHERE id_usuario = ?) AS realizadas,
            (SELECT COUNT(*) FROM actividades a
                WHERE a.estado = 'Activo'
                AND EXISTS (SELECT 1 FROM preguntas p WHERE p.id_actividad = a.id_actividad AND p.estado = 'Activo')
                AND EXISTS (
                    SELECT 1 FROM temas t
                    INNER JOIN modulos m ON m.id_modulo = t.id_modulo AND m.estado = 'Activo'
                    INNER JOIN cursos c ON c.id_curso = m.id_curso AND c.estado = 'Activo' AND " . AccesoCursos::condicion($idUsuario) . "
                    WHERE t.id_tema = a.id_tema AND t.estado = 'Activo')"
        . $filtroPlazo . "
                AND NOT EXISTS (SELECT 1 FROM resultados r
                    WHERE r.id_actividad = a.id_actividad AND r.id_usuario = ?)) AS pendientes,
            (SELECT COUNT(*) FROM certificados WHERE id_usuario = ?) AS certificados"
    );
    $consulta->execute($parametros);
    $datosResumen = $consulta->fetch();
    $modeloResultado = new ResultadoModel($db);
    $ultimosResultados = array_slice($modeloResultado->obtenerPorUsuario($idUsuario), 0, 5);
    $resumen = $datosResumen;
} catch (Throwable $e) {
    error_log('BeatCell - inicio del estudiante: ' . $e->getMessage());
    $errorDatos = 'No se pudo cargar tu resumen. Verifica la conexión e inténtalo de nuevo.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inicio del estudiante | BeatCell</title>
    <link rel="stylesheet" href="../../public/assets/css/principal.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/principal.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/dashboard.css') ?>">
    <!-- Estilos de los accesos a rangos. Puedes moverlos al final de estudiante.css. -->
    <style>
        .bienvenida-botones {
            display: flex;
            flex-wrap: wrap;
            gap: .75rem;
        }

        .boton-hero-secundario {
            background: rgba(4, 45, 110, .3);
            border: 2px solid rgba(255, 255, 255, .82);
            color: #fff;
            font-weight: 800;
            text-shadow: 0 1px 2px rgba(0, 30, 80, .45);
        }

        .boton-hero-secundario:hover,
        .boton-hero-secundario:focus-visible {
            background: rgba(255, 255, 255, .2);
        }
    </style>
</head>
<body class="pagina-inicio">
    <?php require __DIR__ . '/_navegacion.php'; ?>
<main class="contenedor">
    <?php $imagenHero = isset($cursosInicio[0]) ? ImagenSubida::url($cursosInicio[0]['imagen'] ?? null, 'cursos') : null; ?>
    <section class="bienvenida" aria-labelledby="bienvenida">
        <div class="bienvenida-contenido">
            <span class="bienvenida-etiqueta">TU ESPACIO DE APRENDIZAJE</span>
            <h1 id="bienvenida">¡Bienvenido, <?= $escapar($nombre) ?>!</h1>
            <p>Continúa aprendiendo y fortalece tus habilidades en tecnología celular.</p>
            <div class="bienvenida-botones">
                <a class="boton-hero" href="cursos.php"><span aria-hidden="true">▶</span> Continuar aprendiendo</a>
                <a class="boton-hero boton-hero-secundario" href="rangos.php"><span aria-hidden="true">🏅</span> Mi rango</a>
            </div>
        </div>
        <div class="bienvenida-decoracion" aria-hidden="true">
            <?php if ($imagenHero !== null): ?><img class="bienvenida-imagen" src="<?= $escapar($imagenHero) ?>" alt="" loading="lazy"><?php endif; ?>
            <span class="circuito circuito-uno"></span>
            <span class="circuito circuito-dos"></span>
            <span class="chip">BC</span>
        </div>
    </section>

    <?php if ($errorDatos !== ''): ?>
        <p class="error" role="alert"><?= $escapar($errorDatos) ?></p>
    <?php else: ?>
        <section class="resumen" aria-label="Resumen del estudiante">
            <article class="contador contador-realizadas">
                <span class="contador-icono" aria-hidden="true">✓</span>
                <div><strong><?= (int) ($resumen['realizadas'] ?? 0) ?></strong><span>Actividades realizadas</span></div>
                <span class="contador-detalle" aria-hidden="true">▥</span>
            </article>
            <article class="contador contador-pendientes">
                <span class="contador-icono" aria-hidden="true">◷</span>
                <div><strong><?= (int) ($resumen['pendientes'] ?? 0) ?></strong><span>Actividades pendientes</span></div>
                <span class="contador-detalle" aria-hidden="true">▦</span>
            </article>
            <article class="contador contador-certificados">
                <span class="contador-icono" aria-hidden="true">★</span>
                <div><strong><?= (int) ($resumen['certificados'] ?? 0) ?></strong><span>Certificados obtenidos</span></div>
                <span class="contador-detalle" aria-hidden="true">↗</span>
            </article>
        </section>
    <?php endif; ?>

    <section class="seccion-panel" aria-labelledby="titulo-cursos">
        <div class="titulo-seccion">
            <h2 id="titulo-cursos">Continuar aprendiendo</h2>
            <a href="cursos.php">Ver todos <span aria-hidden="true">→</span></a>
        </div>
        <?php if ($cursosInicio === []): ?>
            <div class="estado-panel"><p>Por ahora no hay cursos activos para mostrar.</p><a href="cursos.php">Revisar cursos</a></div>
        <?php else: ?>
            <div class="cursos-destacados">
                <?php foreach ($cursosInicio as $curso): ?>
                    <?php
                        $totalCurso = (int) ($curso['total_actividades'] ?? 0);
                        $realizadasCurso = (int) ($curso['realizadas'] ?? 0);
                        $porcentajeCurso = $totalCurso > 0 ? min(100, (int) round(($realizadasCurso / $totalCurso) * 100)) : 0;
                        $imagenCurso = ImagenSubida::url($curso['imagen'] ?? null, 'cursos');
                    ?>
                    <article class="curso-destacado">
                        <?php if ($imagenCurso !== null): ?>
                            <img class="curso-destacado-imagen" src="<?= $escapar($imagenCurso) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <div class="curso-destacado-imagen curso-imagen-vacia" aria-hidden="true">BC</div>
                        <?php endif; ?>
                        <div class="curso-destacado-cuerpo">
                            <span class="curso-estado"><?= $porcentajeCurso > 0 ? '● En progreso' : '✓ Disponible' ?></span>
                            <h3><?= $escapar($curso['nombre']) ?></h3>
                            <div class="progreso-curso" role="progressbar" aria-label="Avance de <?= $escapar($curso['nombre']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $porcentajeCurso ?>">
                                <span style="width: <?= $porcentajeCurso ?>%"></span>
                            </div>
                            <div class="curso-pie"><span><?= $realizadasCurso ?> de <?= $totalCurso ?> actividades</span><strong><?= $porcentajeCurso ?>%</strong></div>
                            <a class="boton-curso" href="curso.php?id=<?= (int) $curso['id_curso'] ?>">◉ Ver curso</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="seccion-panel" aria-labelledby="titulo-accesos">
        <div class="titulo-seccion"><h2 id="titulo-accesos">Accesos rápidos</h2></div>
        <nav class="accesos-rapidos" aria-label="Accesos rápidos del estudiante">
            <a class="acceso acceso-actividades" href="actividades.php"><span class="acceso-icono" aria-hidden="true">☷</span><span><strong>Actividades</strong><small>Realiza tus actividades</small></span><b aria-hidden="true">›</b></a>
            <a class="acceso acceso-progreso" href="progreso.php"><span class="acceso-icono" aria-hidden="true">▥</span><span><strong>Mi progreso</strong><small>Consulta tu avance</small></span><b aria-hidden="true">›</b></a>
            <a class="acceso acceso-historial" href="historial.php"><span class="acceso-icono" aria-hidden="true">◷</span><span><strong>Historial</strong><small>Revisa tus resultados</small></span><b aria-hidden="true">›</b></a>
            <a class="acceso acceso-taller" href="cursos.php"><span class="acceso-icono" aria-hidden="true">▣</span><span><strong>Cursos</strong><small>Explora tus cursos disponibles</small></span><b aria-hidden="true">›</b></a>
            <a class="acceso acceso-rango" href="rangos.php"><span class="acceso-icono" aria-hidden="true">🏅</span><span><strong>Mi rango</strong><small>Consulta tu rango y tus logros</small></span><b aria-hidden="true">›</b></a>
        </nav>
    </section>

    <div class="panel-inferior">
        <section class="seccion-panel ruta-panel" aria-labelledby="titulo-ruta">
            <div class="titulo-seccion"><h2 id="titulo-ruta">Mi ruta de aprendizaje</h2><a href="ruta.php">Ver ruta <span aria-hidden="true">→</span></a></div>
            <a class="ruta-enlace" href="ruta.php">
                <span class="ruta-icono" aria-hidden="true">▶</span>
                <span><strong>Explora tus contenidos y videos</strong><small><br>Avanza paso a paso con los recursos de aprendizaje.</small></span>
                <b aria-hidden="true">→</b>
            </a>
        </section>

        <section class="seccion-panel talleres-panel" aria-labelledby="titulo-talleres">
            <div class="titulo-seccion"><h2 id="titulo-talleres">Talleres</h2></div>
            <div class="taller-enlaces">
                <a href="taller_visual.php">Taller Visual (PCB) <span aria-hidden="true">↗</span></a>
            </div>
        </section>
    </div>

    <?php if ($errorDatos === ''): ?>
        <section class="seccion-panel resultados-panel" aria-labelledby="resultados">
            <div class="titulo-seccion"><h2 id="resultados">Últimos resultados</h2><a href="historial.php">Ver historial <span aria-hidden="true">→</span></a></div>
            <?php if ($ultimosResultados === []): ?>
                <div class="estado-panel"><p>Todavía no tienes resultados registrados. ¡Cuando completes una actividad, aparecerán aquí!</p></div>
            <?php else: ?>
                <div class="tabla">
                    <table>
                        <caption>Tus cinco resultados más recientes</caption>
                        <thead><tr><th scope="col">Actividad</th><th scope="col">Puntaje</th><th scope="col">Porcentaje</th><th scope="col">Estado</th><th scope="col">Fecha</th></tr></thead>
                        <tbody>
                        <?php foreach ($ultimosResultados as $resultado): ?>
                            <tr>
                                <td><?= $escapar($resultado['actividad']) ?></td>
                                <td><?= (int) $resultado['puntaje_obtenido'] ?> / <?= (int) $resultado['puntaje_total'] ?></td>
                                <td><?= $escapar(number_format((float) $resultado['porcentaje'], 2)) ?> %</td>
                                <?php
                                    $estadoResultado = trim((string) ($resultado['estado'] ?? ''));
                                    $estadoNormalizado = strtolower($estadoResultado);
                                    $claseEstado = match ($estadoNormalizado) {
                                        'aprobado' => 'estado-aprobado',
                                        'desaprobado' => 'estado-desaprobado',
                                        default => 'estado-neutral',
                                    };
                                ?>
                                <td><span class="estado-resultado <?= $claseEstado ?>"><?= $escapar($estadoResultado) ?></span></td>
                                <td><?= $escapar($resultado['fecha']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <footer>Panel del estudiante · BeatCell</footer>
</main>
</body>
</html>
