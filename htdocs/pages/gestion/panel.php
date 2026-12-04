<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';

require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
$sesionUsuario = AuthMiddleware::requireRole(['Docente', 'Administrador'], '../auth/login.php');
$esDocente = $sesionUsuario['rol'] === 'Docente';
require_once __DIR__ . '/../../database/database.php';

if (empty($_SESSION['csrf_logout'])) {
    $_SESSION['csrf_logout'] = bin2hex(random_bytes(32));
}

// Escapa un valor para imprimirlo de forma segura dentro del HTML.

// -----------------------------------------------------
// Cifras del sistema (si la base no responde, se muestran guiones)
// -----------------------------------------------------
$db = null;
$cifras = [
    'cursos'      => null,
    'temas'       => null,
    'actividades' => null,
    'preguntas'   => null,
    'estudiantes' => null,
];

try {
    $db = (new Database())->connect();
    $fila = $db->query(
        "SELECT
            (SELECT COUNT(*) FROM cursos WHERE estado = 'Activo')       AS cursos,
            (SELECT COUNT(*) FROM temas WHERE estado = 'Activo')        AS temas,
            (SELECT COUNT(*) FROM actividades WHERE estado = 'Activo')  AS actividades,
            (SELECT COUNT(*) FROM preguntas WHERE estado = 'Activo')    AS preguntas,
            (SELECT COUNT(*) FROM usuarios WHERE rol = 'Estudiante')    AS estudiantes"
    )->fetch();

    if (is_array($fila)) {
        foreach ($cifras as $clave => $_) {
            $cifras[$clave] = (int) $fila[$clave];
        }
    }
} catch (Throwable $e) {
    error_log('BeatCell - panel: ' . $e->getMessage());
}

// Resumen general visible para docentes y administradores.
$etiquetasCifras = [
    'cursos'      => ['Cursos activos', 'bi-journal-bookmark'],
    'temas'       => ['Temas activos', 'bi-bookmarks'],
    'actividades' => ['Actividades activas', 'bi-journal-check'],
    'preguntas'   => ['Preguntas activas', 'bi-question-circle'],
    'estudiantes' => ['Estudiantes', 'bi-people'],
];

// Indica si el archivo de una sección ya tiene contenido.
function paginaLista(string $archivo): bool
{
    $ruta = __DIR__ . '/' . $archivo;
    return is_file($ruta) && (int) filesize($ruta) > 0;
}

// -----------------------------------------------------
// Datos extra para el inicio (cursos con imagen y avatar)
// -----------------------------------------------------
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';

$cursosInicio = [];
if ($db instanceof PDO) {
    try {
        $cursosInicio = $db->query(
            "SELECT c.id_curso, c.nombre, c.imagen,
                    (SELECT COUNT(*) FROM modulos m WHERE m.id_curso = c.id_curso) AS total_modulos,
                    (SELECT COUNT(DISTINCT pc.id_usuario) FROM progreso_curso pc WHERE pc.id_curso = c.id_curso) AS total_estudiantes
             FROM cursos c
             WHERE c.estado = 'Activo'
             ORDER BY c.id_curso DESC
             LIMIT 12"
        )->fetchAll();
    } catch (Throwable $e) {
        error_log('BeatCell - panel (cursos): ' . $e->getMessage());
    }
}

$u = $_SESSION['usuario'] ?? [];
$nombreCompleto = trim((string) ($u['nombres'] ?? '') . ' ' . (string) ($u['apellidos'] ?? ''));
$iniciales = strtoupper(mb_substr((string) ($u['nombres'] ?? 'D'), 0, 1) . mb_substr((string) ($u['apellidos'] ?? ''), 0, 1));

$atajos = [
    ['cursos.php',      'Crear un curso',       'bi-plus-square',     'Crear nuevo',  'c0'],
    ['actividades.php', 'Crear una actividad',  'bi-journal-check',   'Crear nueva',  'c1'],
    ['preguntas.php',   'Agregar preguntas',    'bi-question-circle', 'Agregar',      'c2'],
    ['logros.php',      'Crear un logro',       'bi-trophy',          'Crear nuevo',  'c3'],
];

?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de gestión - BeatCell</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --azul:#1769aa; --azul-hover:#0f568f; --borde:#e1e5eb; --fondo:#f3f5f8; --texto:#20252b; --suave:#687482; --azul-claro:#e8f1fa; }
        body { font-family:'Montserrat',system-ui,sans-serif; background:var(--fondo); color:var(--texto); }

        main { padding:1.2rem 1.2rem 3rem; max-width:1440px; }
        h2.seccion { font-size:1.15rem; font-weight:800; margin:0 0 .9rem; }
        h2.seccion small { font-weight:500; color:var(--suave); font-size:.85rem; display:block; margin-top:.15rem; }

        /* Herramientas rápidas */
        .atajo { --bg:#fff; --sd:#e2e7ed; background:var(--bg); color:var(--texto); border:1px solid #e4e8ed; border-radius:.65rem; padding:1rem; min-height:128px; height:100%;
                 display:flex; flex-direction:column; justify-content:space-between; box-shadow:0 3px 8px rgb(25 40 55 / 9%); }
        .atajo.c0, .atajo.c1, .atajo.c2, .atajo.c3 { --bg:#fff; --sd:#e2e7ed; }
        .atajo.pronto { --bg:#f8fafc; --sd:#e2e7ed; color:#687482; }
        .atajo-top { display:flex; align-items:center; gap:.9rem; font-weight:700; font-size:.92rem; }
        .atajo-icono { width:3rem; height:3rem; flex:none; border-radius:.6rem; background:#e5eff9; color:var(--azul); display:grid; place-items:center; font-size:1.6rem; }
        .atajo-btn { align-self:flex-start; background:var(--azul); color:#fff; font-weight:700; font-size:.78rem; border-radius:.3rem; padding:.38rem .8rem; text-decoration:none; box-shadow:0 2px 4px rgb(20 65 105 / 18%); }
        .atajo-btn:hover { background:var(--azul-hover); color:#fff; }
        .atajo-btn:focus-visible { outline:3px solid #9cc9ed; outline-offset:2px; }

        /* Cifras */
        .cifra { background:#fff; border:1px solid #e7ebef; border-radius:.55rem; padding:.85rem .9rem; display:flex; align-items:center; gap:.7rem; height:100%; box-shadow:0 2px 6px rgb(25 40 55 / 7%); }
        .cifra-icono { width:2.5rem; height:2.5rem; border-radius:.55rem; background:#e8f1fa; color:var(--azul); display:grid; place-items:center; font-size:1.15rem; flex:none; }
        .cifra-num { font-size:1.55rem; font-weight:800; line-height:1; color:#20252b; }
        .cifra-txt { font-size:.72rem; font-weight:600; color:var(--suave); margin:0; }

        /* Tarjetas de cursos */
        .curso { display:block; background:#fff; border:1px solid #e5e9ee; border-radius:.55rem; overflow:hidden; text-decoration:none; color:var(--texto);
                 box-shadow:0 3px 7px rgb(25 40 55 / 9%); transition:transform .12s ease, box-shadow .12s ease; height:100%; }
        .curso:hover { color:var(--texto); transform:translateY(-3px); box-shadow:0 8px 16px rgb(25 40 55 / 13%); }
        .curso:focus-visible { outline:3px solid var(--azul); outline-offset:2px; }
        .curso-etiqueta { font-size:.68rem; font-weight:600; color:var(--suave); padding:.3rem .6rem; }
        .curso-img { position:relative; aspect-ratio:16/10; background:linear-gradient(135deg,#dce9f5,#b8d2e8); display:grid; place-items:center; color:#6d91b1; font-size:2.6rem; }
        .curso-img img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
        .curso-esquina { position:absolute; top:0; right:0; width:3.4rem; height:3.4rem; background:var(--azul); clip-path:polygon(0 0,100% 0,100% 100%);
                         color:#fff; font-size:1rem; display:flex; justify-content:flex-end; padding:.35rem .4rem; }
        .curso-chips { position:absolute; right:.4rem; bottom:.4rem; display:flex; gap:.3rem; }
        .curso-chips span { background:rgba(32,45,58,.82); color:#fff; font-size:.68rem; font-weight:700; border-radius:.3rem; padding:.1rem .4rem; }
        .curso-titulo { font-weight:800; font-size:.92rem; padding:.55rem .6rem .8rem; display:-webkit-box; -webkit-line-clamp:2; line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
        .vacio { background:#fff; border:1px dashed #cbd3dc; border-radius:.6rem; padding:2rem; text-align:center; color:var(--suave); font-weight:600; }

        @media (max-width:991.98px) { main { padding-left:1rem; padding-right:1rem; } }
        @media (prefers-reduced-motion: reduce) { .curso { transition:none; } }
    </style>
    <link rel="stylesheet" href="../../public/assets/css/panel-gestion.css?v=2">
</head>
<body>

<?php $paginaActiva = 'panel.php'; $gsBuscador = true; require __DIR__ . '/_menu_gestion.php'; ?>

<main>

    <?php if (!$esDocente): ?>
    <!-- Herramientas rápidas: solo administrador -->
    <section class="mb-5" aria-labelledby="t-rapidas">
        <h2 class="seccion" id="t-rapidas">Herramientas rápidas para empezar</h2>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3">
            <?php foreach ($atajos as [$archivo, $titulo, $icono, $boton, $color]): ?>
                <?php $lista = paginaLista($archivo); ?>
                <div class="col">
                    <div class="atajo <?= $lista ? e($color) : 'pronto' ?>">
                        <div class="atajo-top">
                            <span class="atajo-icono" aria-hidden="true"><i class="bi <?= e($icono) ?>"></i></span>
                            <?= e($titulo) ?>
                        </div>
                        <?php if ($lista): ?>
                            <a href="<?= e($archivo) ?>" class="atajo-btn"><?= e($boton) ?></a>
                        <?php else: ?>
                            <span class="atajo-btn" style="opacity:.7">En desarrollo</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Cifras -->
    <section class="mb-5" aria-labelledby="t-cifras">
        <h2 class="seccion" id="t-cifras">Resumen del sistema</h2>
        <div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3">
            <?php foreach ($etiquetasCifras as $clave => [$etiqueta, $icono]): ?>
                <div class="col">
                    <div class="cifra">
                        <span class="cifra-icono" aria-hidden="true"><i class="bi <?= e($icono) ?>"></i></span>
                        <div>
                            <div class="cifra-num"><?= $cifras[$clave] === null ? '—' : (int) $cifras[$clave] ?></div>
                            <p class="cifra-txt"><?= e($etiqueta) ?></p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($cifras['cursos'] === null): ?>
            <p class="text-danger small fw-semibold mt-3 mb-0">
                No se pudo leer la base de datos. Verifica que MySQL esté encendido y que la base beatcell esté importada.
            </p>
        <?php endif; ?>
    </section>

    <!-- Cursos -->
    <section aria-labelledby="t-cursos">
        <h2 class="seccion" id="t-cursos">Tus cursos activos
            <small>Toca un curso para administrarlo.</small>
        </h2>

        <?php if (!$cursosInicio): ?>
            <div class="vacio">
                <i class="bi bi-journal-bookmark fs-2 d-block mb-2" aria-hidden="true"></i>
                Aún no hay cursos activos. ¡Crea el primero con «Crear un curso»!
            </div>
        <?php else: ?>
            <div class="row row-cols-2 row-cols-md-3 row-cols-xl-4 g-3" id="listaCursos">
                <?php foreach ($cursosInicio as $curso): ?>
                    <?php $img = ImagenSubida::url($curso['imagen'] ?? null, 'cursos'); ?>
                    <div class="col curso-item" data-nombre="<?= e(mb_strtolower((string) $curso['nombre'])) ?>">
                        <a href="cursos.php" class="curso">
                            <div class="curso-etiqueta"><i class="bi bi-journal-bookmark" aria-hidden="true"></i> Curso</div>
                            <div class="curso-img">
                                <?php if ($img !== null): ?>
                                    <img src="<?= e($img) ?>" alt="" loading="lazy">
                                <?php else: ?>
                                    <i class="bi bi-music-note-beamed" aria-hidden="true"></i>
                                <?php endif; ?>
                                <span class="curso-esquina" aria-hidden="true"><i class="bi bi-mortarboard"></i></span>
                                <span class="curso-chips">
                                    <span title="Estudiantes"><i class="bi bi-person" aria-hidden="true"></i> <?= (int) $curso['total_estudiantes'] ?></span>
                                    <span title="Módulos"><i class="bi bi-collection" aria-hidden="true"></i> <?= (int) $curso['total_modulos'] ?></span>
                                </span>
                            </div>
                            <div class="curso-titulo"><?= e($curso['nombre']) ?></div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="vacio mt-3" id="sinResultados" hidden>No encontramos cursos con ese nombre.</p>
        <?php endif; ?>
    </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
        // Buscador de cursos
    const cajaBuscar = document.getElementById('buscar');
    if (cajaBuscar) cajaBuscar.addEventListener('input', () => {
        const q = cajaBuscar.value.trim().toLowerCase();
        let visibles = 0;
        document.querySelectorAll('.curso-item').forEach((el) => {
            const coincide = el.dataset.nombre.includes(q);
            el.hidden = !coincide;
            if (coincide) visibles++;
        });
        const aviso = document.getElementById('sinResultados');
        if (aviso) aviso.hidden = visibles > 0;
    });
</script>
</body>
</html>