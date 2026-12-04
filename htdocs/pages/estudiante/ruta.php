<?php

declare(strict_types=1);
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';

$sesionUsuario = AuthMiddleware::requireRole(['Estudiante'], '../auth/login.php');

header('Cache-Control: no-store');

require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Models/JuegoActividad.php';
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';
require_once __DIR__ . '/../../src/Support/AccesoCursos.php';

$idUsuario = (int) $sesionUsuario['id_usuario'];
$arbol = [];      // id_curso => curso + modulos => temas => actividades
$error = '';

try {
    $db = (new Database())->connect();

    // Solo los cursos activos que el alumno puede abrir (pago y bloqueos incluidos).
    $cursos = $db->query(
        "SELECT c.id_curso, c.nombre, c.descripcion, c.imagen
         FROM cursos c
         WHERE c.estado = 'Activo' AND " . AccesoCursos::condicion($idUsuario) . "
         ORDER BY c.nombre, c.id_curso"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($cursos as $c) {
        $c['modulos'] = [];
        $arbol[(int) $c['id_curso']] = $c;
    }

    if ($arbol !== []) {
        $ids = array_keys($arbol);
        $marcas = implode(',', array_fill(0, count($ids), '?'));

        $consulta = $db->prepare(
            "SELECT m.* FROM modulos m
             WHERE m.id_curso IN ($marcas) AND m.estado = 'Activo'
             ORDER BY m.id_curso, m.orden, m.id_modulo"
        );
        $consulta->execute($ids);
        foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $m['temas'] = [];
            $arbol[(int) $m['id_curso']]['modulos'][(int) $m['id_modulo']] = $m;
        }

        $consulta = $db->prepare(
            "SELECT t.*, m.id_curso AS ruta_id_curso
             FROM temas t
             INNER JOIN modulos m ON m.id_modulo = t.id_modulo
             WHERE m.id_curso IN ($marcas) AND m.estado = 'Activo' AND t.estado = 'Activo'
             ORDER BY m.orden, t.orden, t.id_tema"
        );
        $consulta->execute($ids);
        foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $t['actividades'] = [];
            $arbol[(int) $t['ruta_id_curso']]['modulos'][(int) $t['id_modulo']]['temas'][(int) $t['id_tema']] = $t;
        }

        $consulta = $db->prepare(
            "SELECT a.*, m.id_curso AS ruta_id_curso, t.id_modulo AS ruta_id_modulo,
                    (SELECT COUNT(*) FROM preguntas p
                     WHERE p.id_actividad = a.id_actividad AND p.estado = 'Activo') AS preguntas_activas,
                    EXISTS (
                        SELECT 1 FROM resultados r
                        WHERE r.id_actividad = a.id_actividad AND r.id_usuario = ?
                    ) AS realizada
             FROM actividades a
             INNER JOIN temas t ON t.id_tema = a.id_tema
             INNER JOIN modulos m ON m.id_modulo = t.id_modulo
             WHERE m.id_curso IN ($marcas) AND m.estado = 'Activo'
               AND t.estado = 'Activo' AND a.estado = 'Activo'
             ORDER BY m.orden, t.orden, a.id_actividad"
        );
        $consulta->execute(array_merge([$idUsuario], $ids));
        foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $a) {
            // Misma regla que curso.php: una actividad sin contenido no se puede resolver.
            $formato = (string) ($a['formato'] ?? JuegoActividad::PREGUNTAS);
            $elementos = $formato !== JuegoActividad::PREGUNTAS
                ? JuegoActividad::contarElementos($formato, $a['configuracion_juego'] ?? null)
                : (int) $a['preguntas_activas'];
            if ($elementos < 1) {
                continue;
            }
            $arbol[(int) $a['ruta_id_curso']]['modulos'][(int) $a['ruta_id_modulo']]['temas'][(int) $a['id_tema']]['actividades'][] = $a;
        }
    }
} catch (Throwable $ex) {
    error_log('BeatCell - ruta del estudiante: ' . $ex->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar tu ruta. Inténtalo más tarde.';
    $arbol = [];
}

// Totales: una actividad está completa si tiene resultado; un tema o módulo,
// cuando todas sus actividades lo están (y tiene al menos una).
foreach ($arbol as &$curso) {
    $totalCurso = 0;
    $hechasCurso = 0;
    foreach ($curso['modulos'] as &$modulo) {
        $totalModulo = 0;
        $hechasModulo = 0;
        foreach ($modulo['temas'] as &$tema) {
            $total = count($tema['actividades']);
            $hechas = 0;
            foreach ($tema['actividades'] as $act) {
                $hechas += (int) $act['realizada'] === 1 ? 1 : 0;
            }
            $tema['total'] = $total;
            $tema['hechas'] = $hechas;
            $tema['completo'] = $total > 0 && $hechas === $total;
            $totalModulo += $total;
            $hechasModulo += $hechas;
        }
        unset($tema);
        $modulo['total'] = $totalModulo;
        $modulo['hechas'] = $hechasModulo;
        $modulo['completo'] = $totalModulo > 0 && $hechasModulo === $totalModulo;
        $totalCurso += $totalModulo;
        $hechasCurso += $hechasModulo;
    }
    unset($modulo);
    $curso['total'] = $totalCurso;
    $curso['hechas'] = $hechasCurso;
    $curso['completo'] = $totalCurso > 0 && $hechasCurso === $totalCurso;
    $curso['porcentaje'] = $totalCurso > 0 ? (int) round($hechasCurso / $totalCurso * 100) : 0;
}
unset($curso);

$primero = true;
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mi ruta de aprendizaje | BeatCell</title>
    <link rel="stylesheet" href="../../public/assets/css/rutas.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/rutas.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/mensajes.css">
</head>
<body class="pagina-rutas-estudiante">
<?php require __DIR__ . '/_navegacion.php'; ?>
<main class="contenedor-rutas">
    <header class="encabezado-rutas">
        <p class="sobrelinea">TU APRENDIZAJE</p>
        <h1>Mi ruta de aprendizaje</h1>
        <p>Tus cursos disponibles, con el recorrido de módulos, temas y actividades.</p>
        <div class="ruta-leyenda" aria-hidden="true">
            <span><i class="ruta-circulo ruta-circulo--leyenda"></i> Pendiente</span>
            <span><i class="ruta-circulo ruta-circulo--leyenda ruta-circulo--hecho"></i> Completado</span>
        </div>
    </header>

    <?php if ($error !== ''): ?>
        <p class="mensaje-error" role="alert"><?= e($error) ?></p>
    <?php elseif ($arbol === []): ?>
        <section class="tarjeta-ruta">
            <p>Todavía no tienes cursos disponibles. Revisa la sección <a href="cursos.php">Cursos</a>.</p>
        </section>
    <?php else: ?>
        <?php foreach ($arbol as $curso): ?>
            <?php $imagen = ImagenSubida::url($curso['imagen'] ?? null, 'cursos'); ?>
            <article class="ruta-curso">
                <div class="ruta-curso-cabecera">
                    <?php if ($imagen !== null): ?>
                        <img class="ruta-curso-imagen" src="<?= e($imagen) ?>" alt="Imagen del curso <?= e($curso['nombre']) ?>" loading="lazy">
                    <?php else: ?>
                        <div class="ruta-curso-imagen ruta-curso-imagen--vacia" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $curso['nombre'], 0, 1, 'UTF-8'), 'UTF-8')) ?></div>
                    <?php endif; ?>
                    <div>
                        <h2>
                            <a href="curso.php?id=<?= (int) $curso['id_curso'] ?>"><?= e($curso['nombre']) ?></a>
                            <?php if ($curso['completo']): ?><span class="ruta-insignia">✓ Completado</span><?php endif; ?>
                        </h2>
                        <?php if (!empty($curso['descripcion'])): ?>
                            <p class="ruta-curso-descripcion"><?= e($curso['descripcion']) ?></p>
                        <?php endif; ?>
                        <div class="barra-progreso" role="progressbar" aria-label="Avance de <?= e($curso['nombre']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $curso['porcentaje'] ?>">
                            <span style="width: <?= $curso['porcentaje'] ?>%"></span>
                        </div>
                        <p class="ruta-curso-conteo"><?= $curso['hechas'] ?> de <?= $curso['total'] ?> actividades · <?= $curso['porcentaje'] ?>%</p>
                        <a class="accion-ruta" href="curso.php?id=<?= (int) $curso['id_curso'] ?>">Abrir curso</a>
                    </div>
                </div>

                <?php if ($curso['modulos'] === []): ?>
                    <p class="ruta-vacio">Este curso todavía no tiene módulos activos.</p>
                <?php else: ?>
                    <details class="ruta-detalle"<?= $primero ? ' open' : '' ?>>
                        <summary>Ver recorrido del curso</summary>

                        <div class="ruta-herramientas">
                            <button type="button" class="ruta-boton-mini" data-ruta-accion="abrir">Expandir todo</button>
                            <button type="button" class="ruta-boton-mini" data-ruta-accion="cerrar">Contraer todo</button>
                        </div>

                        <ol class="ruta-linea">
                            <?php foreach ($curso['modulos'] as $modulo): ?>
                                <li class="ruta-nodo<?= $modulo['completo'] ? ' ruta-nodo--hecho' : '' ?>">
                                    <span class="ruta-circulo<?= $modulo['completo'] ? ' ruta-circulo--hecho' : '' ?>" role="img" aria-label="<?= $modulo['completo'] ? 'Módulo completado' : 'Módulo pendiente' ?>"></span>

                                    <details class="ruta-colapsable"<?= $modulo['completo'] ? '' : ' open' ?>>
                                        <summary class="ruta-nodo-fila ruta-resumen">
                                            <h3 class="ruta-titulo-modulo">Módulo <?= (int) $modulo['orden'] ?> · <?= e($modulo['nombre']) ?></h3>
                                            <span class="ruta-conteo"><?= $modulo['hechas'] ?>/<?= $modulo['total'] ?></span>
                                            <span class="ruta-flecha" aria-hidden="true"></span>
                                        </summary>

                                        <?php if ($modulo['temas'] === []): ?>
                                            <p class="ruta-vacio">Sin temas activos.</p>
                                        <?php else: ?>
                                            <ol class="ruta-linea">
                                                <?php foreach ($modulo['temas'] as $tema): ?>
                                                    <li class="ruta-nodo<?= $tema['completo'] ? ' ruta-nodo--hecho' : '' ?>">
                                                        <span class="ruta-circulo<?= $tema['completo'] ? ' ruta-circulo--hecho' : '' ?>" role="img" aria-label="<?= $tema['completo'] ? 'Tema completado' : 'Tema pendiente' ?>"></span>

                                                        <?php if ($tema['actividades'] === []): ?>
                                                            <div class="ruta-nodo-fila">
                                                                <h4 class="ruta-titulo-tema">Tema <?= (int) $tema['orden'] ?> · <?= e($tema['nombre']) ?></h4>
                                                                <span class="ruta-conteo"><?= $tema['hechas'] ?>/<?= $tema['total'] ?></span>
                                                            </div>
                                                        <?php else: ?>
                                                            <details class="ruta-colapsable"<?= $tema['completo'] ? '' : ' open' ?>>
                                                                <summary class="ruta-nodo-fila ruta-resumen">
                                                                    <h4 class="ruta-titulo-tema">Tema <?= (int) $tema['orden'] ?> · <?= e($tema['nombre']) ?></h4>
                                                                    <span class="ruta-conteo"><?= $tema['hechas'] ?>/<?= $tema['total'] ?></span>
                                                                    <span class="ruta-flecha" aria-hidden="true"></span>
                                                                </summary>

                                                                <ol class="ruta-linea">
                                                                    <?php foreach ($tema['actividades'] as $act): ?>
                                                                        <?php $hecha = (int) $act['realizada'] === 1; ?>
                                                                        <li class="ruta-nodo ruta-nodo--actividad<?= $hecha ? ' ruta-nodo--hecho' : '' ?>">
                                                                            <span class="ruta-circulo<?= $hecha ? ' ruta-circulo--hecho' : '' ?>" role="img" aria-label="<?= $hecha ? 'Actividad completada' : 'Actividad pendiente' ?>"></span>
                                                                            <div class="ruta-nodo-fila">
                                                                                <span class="ruta-titulo-actividad"><?= e($act['titulo']) ?></span>
                                                                                <a class="ruta-accion-mini" href="actividad.php?id=<?= (int) $act['id_actividad'] ?>">
                                                                                    <?= $hecha ? 'Ver estado' : 'Resolver' ?>
                                                                                </a>
                                                                            </div>
                                                                        </li>
                                                                    <?php endforeach; ?>
                                                                </ol>
                                                            </details>
                                                        <?php endif; ?>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ol>
                                        <?php endif; ?>
                                    </details>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </details>
                    <?php $primero = false; ?>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
<script src="../../public/assets/js/mensajes.js" defer></script>
<script src="../../public/assets/js/rutas.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/rutas.js') ?>" defer></script>
</body>
</html>