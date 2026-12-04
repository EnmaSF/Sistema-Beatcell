<?php
/**
 * Barra superior + sidebar compartidos por todas las vistas de gestión.
 * Úsalo justo después de <body>:
 *
 *     <?php $paginaActiva = 'cursos.php'; require __DIR__ . '/_menu_gestion.php'; ?>
 *
 * Variables opcionales (se definen antes de incluirlo):
 *   $paginaActiva  archivo de la sección resaltada (por ejemplo 'notas.php')
 *   $gsBuscador    true para mostrar el buscador de cursos (solo lo usa panel.php)
 *   $sesionUsuario si existe, se usa para saber el rol; si no, se toma de $_SESSION
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$paginaActiva = $paginaActiva ?? '';
$gsBuscador = !empty($gsBuscador);
$gsE = static fn(mixed $valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

if (empty($_SESSION['csrf_logout'])) {
    $_SESSION['csrf_logout'] = bin2hex(random_bytes(32));
}

if (!function_exists('paginaLista')) {
    function paginaLista(string $archivo): bool
    {
        $ruta = __DIR__ . '/' . $archivo;
        return is_file($ruta) && (int) filesize($ruta) > 0;
    }
}

$gsSecciones = [
    'Contenido académico' => [
        ['cursos.php',      'Cursos',      'bi-journal-bookmark'],
        ['modulos.php',     'Módulos',     'bi-collection'],
        ['temas.php',       'Temas',       'bi-bookmarks'],
        ['actividades.php', 'Actividades', 'bi-journal-check'],
        ['preguntas.php',   'Preguntas',   'bi-question-circle'],
    ],
    'Seguimiento' => [
        
        ['progreso.php',    'Progreso',             'bi-graph-up'],
        ['resultados.php',  'Resultados',           'bi-clipboard-data'],
        ['notas.php',       'Notas de estudiantes', 'bi-mortarboard'],
        ['logros.php',      'Logros',               'bi-trophy'],
        ['rangos.php',      'Rangos',               'bi-award'],
    ],
    'Administración' => [
        ['usuarios.php',    'Usuarios',          'bi-person-gear'],
        ['accesos.php',     'Accesos a cursos',  'bi-key'],
    ],
];

$gsRol = (string) ($sesionUsuario['rol'] ?? ($_SESSION['rol'] ?? ($_SESSION['usuario']['rol'] ?? '')));
if ($gsRol !== 'Administrador') {
    unset($gsSecciones['Administración']);
}

// El docente también puede gestionar accesos a cursos; el administrador conserva su sección completa.
if ($gsRol === 'Docente') {
    $gsSecciones['Acceso a cursos'] = [
        ['accesos.php', 'Accesos a cursos', 'bi-key'],
    ];

    $gsSeccionesDocente = ['actividades.php', 'preguntas.php', 'progreso.php', 'resultados.php', 'notas.php', 'accesos.php'];
    foreach ($gsSecciones as $gsTitulo => $gsLista) {
        $gsSecciones[$gsTitulo] = array_values(array_filter(
            $gsLista,
            static fn(array $gsItem): bool => in_array($gsItem[0], $gsSeccionesDocente, true)
        ));
        if ($gsSecciones[$gsTitulo] === []) {
            unset($gsSecciones[$gsTitulo]);
        }
    }
}

$gsUsuario = is_array($_SESSION['usuario'] ?? null) ? $_SESSION['usuario'] : [];
$gsNombre = trim((string) ($gsUsuario['nombres'] ?? '') . ' ' . (string) ($gsUsuario['apellidos'] ?? ''));
$gsIniciales = strtoupper(mb_substr((string) ($gsUsuario['nombres'] ?? 'D'), 0, 1) . mb_substr((string) ($gsUsuario['apellidos'] ?? ''), 0, 1));
$gsCss = __DIR__ . '/../../public/assets/css/layout-gestion.css';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700;800&display=swap">
<link rel="stylesheet" href="../../public/assets/css/layout-gestion.css?v=<?= (int) @filemtime($gsCss) ?>">
<script>
    /* Aplica de inmediato el estado minimizado para evitar parpadeos al cambiar de página. */
    try { if (localStorage.getItem('beatcell-sidebar-minimizada') === 'true') { document.body.classList.add('gs-minimizada'); } } catch (e) {}
</script>

<!-- Barra superior -->
<header class="gs-topbar">
    <button class="gs-btn-menu" type="button" id="gs-btn-menu" aria-label="Abrir menú" aria-controls="gs-sidebar" aria-expanded="false"><i class="bi bi-list" aria-hidden="true"></i></button>
    <a href="panel.php" class="gs-logo">BeatCell</a>

    <?php if ($gsBuscador): ?>
        <div class="gs-buscador">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" id="buscar" placeholder="Buscar un curso" aria-label="Buscar un curso" autocomplete="off">
        </div>
    <?php endif; ?>

    <div class="gs-acciones">
        <div class="gs-drop">
            <button class="gs-btn-crear" type="button" data-gs-alternar aria-expanded="false" aria-haspopup="true">Crear</button>
            <div class="gs-menu" role="menu">
                <p class="gs-menu-titulo">Ir a crear en</p>
                <?php foreach (($gsSecciones['Contenido académico'] ?? []) as [$gsArchivo, $gsTexto, $gsIcono]): ?>
                    <?php if (paginaLista($gsArchivo)): ?>
                        <a href="<?= $gsE($gsArchivo) ?>" role="menuitem"><i class="bi <?= $gsE($gsIcono) ?>" aria-hidden="true"></i><?= $gsE($gsTexto) ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="gs-drop">
            <button class="gs-avatar" type="button" data-gs-alternar aria-expanded="false" aria-haspopup="true" aria-label="Mi cuenta"><?= $gsE($gsIniciales) ?></button>
            <div class="gs-menu" role="menu">
                <div class="gs-menu-datos">
                    <strong><?= $gsE($gsNombre !== '' ? $gsNombre : 'Mi cuenta') ?></strong>
                    <span><?= $gsE($gsRol) ?></span>
                </div>
                <hr>
                <form action="../auth/logout.php" method="POST">
                    <input type="hidden" name="csrf_logout" value="<?= $gsE($_SESSION['csrf_logout']) ?>">
                    <button type="submit" role="menuitem"><i class="bi bi-box-arrow-left" aria-hidden="true"></i>Cerrar sesión</button>
                </form>
            </div>
        </div>
    </div>
</header>

<!-- Barra lateral -->
<div class="gs-fondo" id="gs-fondo" aria-hidden="true"></div>
<nav class="gs-sidebar" id="gs-sidebar" aria-label="Navegación principal">
    <div class="gs-nav">
        <a href="panel.php" class="gs-item<?= $paginaActiva === 'panel.php' ? ' gs-activo' : '' ?>"<?= $paginaActiva === 'panel.php' ? ' aria-current="page"' : '' ?> title="Inicio">
            <i class="bi bi-house-door" aria-hidden="true"></i><span class="gs-etiqueta">Inicio</span>
        </a>
        <?php foreach ($gsSecciones as $gsTitulo => $gsLista): ?>
            <h6 class="gs-seccion"><?= $gsE($gsTitulo) ?></h6>
            <?php foreach ($gsLista as [$gsArchivo, $gsTexto, $gsIcono]): ?>
                <?php if (paginaLista($gsArchivo)): ?>
                    <a href="<?= $gsE($gsArchivo) ?>" class="gs-item<?= $gsArchivo === $paginaActiva ? ' gs-activo' : '' ?>"<?= $gsArchivo === $paginaActiva ? ' aria-current="page"' : '' ?> title="<?= $gsE($gsTexto) ?>">
                        <i class="bi <?= $gsE($gsIcono) ?>" aria-hidden="true"></i><span class="gs-etiqueta"><?= $gsE($gsTexto) ?></span>
                    </a>
                <?php else: ?>
                    <span class="gs-item gs-pronto" aria-disabled="true" title="<?= $gsE($gsTexto) ?> (pronto)">
                        <i class="bi <?= $gsE($gsIcono) ?>" aria-hidden="true"></i><span class="gs-etiqueta"><?= $gsE($gsTexto) ?></span><span class="gs-mini">Pronto</span>
                    </span>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>

    <div class="gs-pie">
        <button type="button" class="gs-colapsar" id="gs-colapsar" aria-expanded="true" aria-controls="gs-sidebar" title="Minimizar barra lateral">
            <i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i>
            <span class="gs-etiqueta" id="gs-colapsar-texto">Minimizar barra lateral</span>
        </button>
    </div>
</nav>

<script>
    (function () {
        var cuerpo = document.body;
        var CLAVE = 'beatcell-sidebar-minimizada';

        /* Menús desplegables (Crear y cuenta) */
        var menus = document.querySelectorAll('.gs-topbar .gs-drop');
        function cerrarMenus(excepto) {
            menus.forEach(function (m) {
                if (m !== excepto) {
                    m.classList.remove('gs-abierto');
                    m.querySelector('[data-gs-alternar]').setAttribute('aria-expanded', 'false');
                }
            });
        }
        menus.forEach(function (m) {
            var boton = m.querySelector('[data-gs-alternar]');
            boton.addEventListener('click', function (ev) {
                ev.stopPropagation();
                cerrarMenus(m);
                var abierto = m.classList.toggle('gs-abierto');
                boton.setAttribute('aria-expanded', String(abierto));
            });
        });
        document.addEventListener('click', function (ev) {
            if (!ev.target.closest('.gs-drop')) cerrarMenus(null);
        });

        /* Cajón lateral en celular/tablet */
        var botonMenu = document.getElementById('gs-btn-menu');
        function abrirCajon(abrir) {
            cuerpo.classList.toggle('gs-menu-abierto', abrir);
            botonMenu.setAttribute('aria-expanded', String(abrir));
        }
        botonMenu.addEventListener('click', function () { abrirCajon(!cuerpo.classList.contains('gs-menu-abierto')); });
        document.getElementById('gs-fondo').addEventListener('click', function () { abrirCajon(false); });
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') { cerrarMenus(null); abrirCajon(false); }
        });
        window.addEventListener('resize', function () { if (window.innerWidth >= 992) abrirCajon(false); });

        /* Minimizar y expandir el sidebar (se recuerda entre páginas) */
        var colapsar = document.getElementById('gs-colapsar');
        var texto = document.getElementById('gs-colapsar-texto');
        function pintar() {
            var mini = cuerpo.classList.contains('gs-minimizada');
            texto.textContent = mini ? 'Expandir barra lateral' : 'Minimizar barra lateral';
            colapsar.title = texto.textContent;
            colapsar.setAttribute('aria-expanded', String(!mini));
        }
        colapsar.addEventListener('click', function () {
            var mini = cuerpo.classList.toggle('gs-minimizada');
            try { localStorage.setItem(CLAVE, String(mini)); } catch (e) {}
            pintar();
        });
        pintar();
    })();
</script>