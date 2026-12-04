<?php
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
$sesionUsuario = AuthMiddleware::requireRole(['Estudiante'], '../auth/login.php');
require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Models/TiempoActividad.php';
require_once __DIR__ . '/../../src/Models/JuegoActividad.php';
require_once __DIR__ . '/../../src/Support/AccesoCursos.php';
$actividades = [];
$errorCarga = null;
try {
    $db = (new Database())->connect();
    $stmt = $db->prepare("SELECT a.id_actividad, a.titulo, a.descripcion, a.tipo, a.formato, a.configuracion_juego, a.modo_tiempo, a.tiempo_limite, a.preguntas_por_bloque, a.puntaje_minimo, a.fecha_limite,
        (SELECT c.nombre
         FROM temas t
         INNER JOIN modulos m ON m.id_modulo = t.id_modulo
         INNER JOIN cursos c ON c.id_curso = m.id_curso
         WHERE t.id_tema = a.id_tema
         LIMIT 1) AS curso,
        (SELECT COUNT(*) FROM preguntas p WHERE p.id_actividad = a.id_actividad AND p.estado = 'Activo') AS preguntas_registradas,
        EXISTS (
            SELECT 1 FROM resultados r
            WHERE r.id_actividad = a.id_actividad AND r.id_usuario = ?
        ) AS realizada
        FROM actividades a
        WHERE a.estado = 'Activo'
            AND (
                (a.formato = 'preguntas' AND EXISTS (
                    SELECT 1 FROM preguntas p
                    WHERE p.id_actividad = a.id_actividad AND p.estado = 'Activo'
                ))
                OR (a.formato <> 'preguntas' AND a.configuracion_juego IS NOT NULL)
            )
            AND EXISTS (
                SELECT 1 FROM temas t
                INNER JOIN modulos m ON m.id_modulo = t.id_modulo AND m.estado = 'Activo'
                INNER JOIN cursos c ON c.id_curso = m.id_curso AND c.estado = 'Activo' AND " . AccesoCursos::condicion((int) $sesionUsuario['id_usuario']) . "
                WHERE t.id_tema = a.id_tema AND t.estado = 'Activo'
            )
        ORDER BY a.id_actividad DESC");
    $stmt->execute([(int) $sesionUsuario['id_usuario']]);
    $actividades = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('BeatCell - error al cargar actividades del estudiante: ' . $e->getMessage());
    $errorCarga = 'No se pudieron cargar las actividades. Inténtalo de nuevo más tarde.';
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Actividades | BeatCell</title>
    <link rel="stylesheet" href="../../public/assets/css/actividades.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/actividades.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
<link rel="stylesheet" href="../../public/assets/css/mensajes.css">
</head>
<body class="pagina-actividades">
<?php require __DIR__ . '/_navegacion.php'; ?>
<main class="contenedor-actividades">
    <section class="encabezado-actividades">
        <p class="sobrelinea">PRACTICA Y AVANZA</p>
        <h1>Actividades</h1>
        <p>Encuentra un reto, pon a prueba lo que sabes y sigue avanzando en tus cursos.</p>
    </section>
    <?php if ($errorCarga): ?><p class="mensaje-error" role="alert"><?= e($errorCarga) ?></p><?php endif; ?>
    <?php if (!$errorCarga && $actividades): ?>
    <section class="filtros-actividades" aria-label="Buscar actividades">
        <div class="filtros-encabezado">
            <div>
                <h2>Explora tus actividades</h2>
                <p>Busca por nombre o curso y combina los filtros.</p>
            </div>
            <button type="button" class="limpiar-filtros" id="limpiar-filtros">Limpiar filtros</button>
        </div>
        <label class="filtro-campo">
            <span>Buscar</span>
            <input type="search" id="buscar-actividad" placeholder="Ej. diagnóstico, reparación..." autocomplete="off">
        </label>
        <label class="filtro-campo">
            <span>Tipo</span>
            <select id="filtrar-tipo">
                <option value="">Todos</option>
                <?php
                $tiposActividad = array_unique(array_map(static fn($item) => (string) $item['tipo'], $actividades));
                sort($tiposActividad, SORT_NATURAL | SORT_FLAG_CASE);
                foreach ($tiposActividad as $tipoActividad):
                ?>
                    <option value="<?= e(strtolower($tipoActividad)) ?>"><?= e($tipoActividad) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="filtro-campo">
            <span>Estado</span>
            <select id="filtrar-estado">
                <option value="">Todas</option>
                <option value="pendiente">Pendientes</option>
                <option value="realizada">Realizadas</option>
            </select>
        </label>
        <p class="resultado-filtro" id="resultado-filtro" aria-live="polite"></p>
    </section>
    <?php endif; ?>
    <section class="lista-actividades" id="lista-actividades">
    <?php if (!$errorCarga && !$actividades): ?>
        <p>No hay actividades activas disponibles.</p>
    <?php elseif ($actividades): foreach ($actividades as $actividad): ?>
        <article class="tarjeta-actividad<?= (int) $actividad['realizada'] === 1 ? ' actividad-realizada' : '' ?>"
            data-actividad
            data-titulo="<?= e(strtolower((string) $actividad['titulo'])) ?>"
            data-descripcion="<?= e(strtolower((string) ($actividad['descripcion'] ?? ''))) ?>"
            data-curso="<?= e(strtolower((string) ($actividad['curso'] ?? ''))) ?>"
            data-tipo="<?= e(strtolower((string) $actividad['tipo'])) ?>"
            data-estado="<?= (int) $actividad['realizada'] === 1 ? 'realizada' : 'pendiente' ?>">
            <?php if ((int) $actividad['realizada'] === 1): ?>
                <span class="estado-actividad realizada" aria-label="Actividad realizada">
                    <span aria-hidden="true">✓</span> Realizada
                </span>
            <?php endif; ?>
            <span class="actividad-tipo"><?= e($actividad['tipo']) ?> · <?= e(JuegoActividad::etiqueta((string) ($actividad['formato'] ?? 'preguntas'))) ?></span>
            <h2><?= e($actividad['titulo']) ?></h2>
            <?php if (!empty($actividad['curso'])): ?>
                <p class="actividad-curso"><?= e($actividad['curso']) ?></p>
            <?php endif; ?>
            <?php if (!empty($actividad['descripcion'])): ?><p><?= e($actividad['descripcion']) ?></p><?php endif; ?>
            <?php $esJuego = ($actividad['formato'] ?? 'preguntas') !== JuegoActividad::PREGUNTAS; ?>
            <?php $cantidadElementos = $esJuego
                ? JuegoActividad::contarElementos((string) $actividad['formato'], $actividad['configuracion_juego'] ?? null)
                : (int) $actividad['preguntas_registradas']; ?>
            <p><?= !$esJuego ? 'Preguntas:' : (($actividad['formato'] ?? '') === JuegoActividad::RULETA ? 'Secciones:' : 'Elementos:') ?> <?= $cantidadElementos ?></p>
            <p>Tiempo: <?= e(TiempoActividad::describir($actividad['tiempo_limite'], $actividad['modo_tiempo'] ?? null, null, isset($actividad['preguntas_por_bloque']) ? (int) $actividad['preguntas_por_bloque'] : null)) ?></p>
            <?php
            // Una actividad ya realizada no necesita la alerta de vencimiento.
            $estadoFecha = TiempoActividad::estadoFecha($actividad['fecha_limite'] ?? null);
            if ((int) $actividad['realizada'] === 1 && in_array($estadoFecha, [TiempoActividad::PRONTO, TiempoActividad::VENCIDA], true)) {
                $estadoFecha = TiempoActividad::VIGENTE;
            }
            $avisoFecha = TiempoActividad::avisoFecha($estadoFecha);
            ?>
            <p class="fecha-limite fecha-limite--<?= e($estadoFecha) ?>">
                <?= e(TiempoActividad::describirFecha($actividad['fecha_limite'] ?? null)) ?>
                <?php if ($avisoFecha !== ''): ?><strong class="fecha-limite-aviso"><?= e($avisoFecha) ?></strong><?php endif; ?>
            </p>
            <?php $plazoCerrado = (int) $actividad['realizada'] !== 1
                && TiempoActividad::BLOQUEAR_ENTREGA_VENCIDA
                && $estadoFecha === TiempoActividad::VENCIDA; ?>
            <?php if ($plazoCerrado): ?>
                <span class="btn-resolver btn-resolver--cerrada" aria-disabled="true">Plazo vencido</span>
            <?php else: ?>
                <a class="btn-resolver" href="actividad.php?id=<?= (int)$actividad['id_actividad'] ?>">
                    <?= (int) $actividad['realizada'] === 1 ? 'Ver estado' : 'Resolver actividad' ?>
                </a>
            <?php endif; ?>
        </article>
    <?php endforeach; endif; ?>
    <?php if (!$errorCarga && $actividades): ?>
        <p class="sin-resultados-actividades" id="sin-resultados-actividades" hidden>
            No encontramos actividades con esos filtros. Prueba otra búsqueda.
        </p>
    <?php endif; ?>
    </section>
</main>
<script src="../../public/assets/js/mensajes.js" defer></script>
<script src="../../public/assets/js/actividades.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/actividades.js') ?>" defer></script>
</body>
</html>
