<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}

$usuarioNavegacion = $_SESSION['usuario'] ?? [];
$nombreNavegacion = trim(
	(string) ($usuarioNavegacion['nombres'] ?? '') . ' ' .
	(string) ($usuarioNavegacion['apellidos'] ?? '')
);
$nombreNavegacion = $nombreNavegacion !== '' ? $nombreNavegacion : 'Estudiante';
$escaparNavegacion = static fn(mixed $valor): string => htmlspecialchars(
	(string) $valor,
	ENT_QUOTES | ENT_SUBSTITUTE,
	'UTF-8'
);

if (empty($_SESSION['csrf_logout'])) {
	$_SESSION['csrf_logout'] = bin2hex(random_bytes(32));
}

$archivoNavegacion = basename($_SERVER['SCRIPT_NAME'] ?? '');
$paginaNavegacion = match ($archivoNavegacion) {
	'principal.php' => 'inicio',
	'cursos.php', 'curso.php' => 'cursos',
	'ruta.php' => 'rutas',
	'actividades.php', 'actividad.php' => 'actividades',
	'progreso.php', 'progreso_vista.php' => 'progreso',
	'notas.php' => 'notas',
	'historial.php' => 'historial',
	'logros.php' => 'logros',
	'rangos.php' => 'rangos',
    'taller_visual.php' => 'taller',
	default => '',
};
$actividadEnCurso = $actividadEnCurso ?? false;

// Rango del estudiante según su porcentaje de logros. Si falla (por ejemplo, si aún no existe la tabla
// de rangos), la barra se muestra igual, sin rango.
$rangoNavegacion = null;

if (!$actividadEnCurso && !empty($_SESSION['id_usuario'])) {
	try {
		require_once __DIR__ . '/../../database/database.php';
		require_once __DIR__ . '/../../src/Services/RangoService.php';
		require_once __DIR__ . '/../../src/Support/RangoVista.php';
		$conexionRango = (isset($db) && $db instanceof PDO) ? $db : (new Database())->connect();
		$rangoNavegacion = (new RangoService($conexionRango))->paraUsuario((int) $_SESSION['id_usuario']);
	} catch (Throwable $errorRango) {
		error_log('BeatCell - rango en la barra de navegación: ' . $errorRango->getMessage());
	}
}

$enlacesNavegacion = [
	'inicio' => ['Inicio', 'principal.php'],
	'cursos' => ['Cursos', 'cursos.php'],
	'rutas' => ['Rutas', 'ruta.php'],
	'actividades' => ['Actividades', 'actividades.php'],
	'progreso' => ['Mi progreso', 'progreso.php'],
	'notas' => ['Mis notas', 'notas.php'],
	'historial' => ['Historial', 'historial.php'],
	'logros' => ['Logros', 'logros.php'],
	'rangos' => ['Mi rango', 'rangos.php'],
    'taller' => ['Taller Visual (PCB)', 'taller_visual.php'],
];
?>
<script>
	/* Aplica de inmediato el estado minimizado del sidebar para evitar parpadeos al cambiar de página. */
	try { if (localStorage.getItem('beatcell-barra-lateral-minimizada') === 'true') { document.body.classList.add('barra-lateral-minimizada'); } } catch (e) {}
</script>
<?php
$archivoVistaEstudiante = basename($_SERVER['SCRIPT_NAME'] ?? '');
$vistasConTemaBeatCell = [
    'cursos.php',
    'curso.php',
    'ruta.php',
    'actividades.php',
    'actividad.php',
    'juego.php',
    'taller_visual.php',
    'talleres_modalidades.php',
    'asistente.php',
    'certificados.php',
    'logros.php',
    'rangos.php',
];
$aplicarTemaBeatCell = in_array($archivoVistaEstudiante, $vistasConTemaBeatCell, true);
$vistasConInterfazInicio = [
    'cursos.php',
    'curso.php',
    'ruta.php',
    'actividades.php',
    'actividad.php',
    'progreso.php',
    'progreso_vista.php',
    'notas.php',
    'historial.php',
    'logros.php',
    'rangos.php',
    'taller_visual.php',
];
$aplicarInterfazInicio = in_array($archivoVistaEstudiante, $vistasConInterfazInicio, true);
?>
<?php if ($aplicarTemaBeatCell): ?>
<link rel="stylesheet" href="../../public/assets/css/vistas-estudiante.css?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/css/vistas-estudiante.css') ?>">
<script>document.documentElement.classList.add('beatcell-vistas-secundarias');</script>
<?php endif; ?>
<?php if ($aplicarInterfazInicio): ?>
<link rel="stylesheet" href="../../public/assets/css/interfaz-estudiante.css?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/css/interfaz-estudiante.css') ?>">
<script>document.documentElement.classList.add('beatcell-vistas-inicio');</script>
<?php endif; ?>
<link rel="stylesheet" href="../../public/assets/css/sidebar.css?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/css/sidebar.css') ?>">
<?php if (!empty($rangoNavegacion['rango'])): ?>
<link rel="stylesheet" href="../../public/assets/css/rangos.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/rangos.css') ?>">
<?php endif; ?>
<?php if (!$actividadEnCurso): ?>
<button type="button" class="sidebar-menu-boton" aria-label="Abrir menú" aria-controls="barra-estudiante" aria-expanded="false"><span aria-hidden="true">☰</span></button>
<div class="sidebar-fondo" aria-hidden="true"></div>
<?php endif; ?>
<div class="barra-estudiante<?= $actividadEnCurso ? ' barra-estudiante--evaluacion' : '' ?>" id="barra-estudiante">
	<?php if ($actividadEnCurso): ?>
		<div class="marca-estudiante" aria-label="BeatCell">
			<span class="marca-estudiante-nombre">BeatCell</span>
			<span class="marca-estudiante-subtitulo">Academia de Tecnología Celular</span>
		</div>
		<div class="cuenta-estudiante">
			<span class="estado-evaluacion" role="status" title="Evaluación en curso" aria-label="Evaluación en curso">Evaluación en curso</span>
		</div>
	<?php else: ?>
		<a class="marca-estudiante" href="principal.php" aria-label="BeatCell, ir al inicio">
			<span class="marca-estudiante-nombre">BeatCell</span>
			<span class="marca-estudiante-subtitulo">Academia de Tecnología Celular</span>
		</a>
		<button class="boton-sidebar-toggle" type="button" aria-label="Minimizar barra lateral" title="Minimizar barra lateral" aria-controls="navegacion-estudiante" aria-expanded="true">
			<span aria-hidden="true">‹</span>
		</button>
		<nav class="navegacion-estudiante" id="navegacion-estudiante" aria-label="Navegación del estudiante">
			<?php foreach ($enlacesNavegacion as $clave => [$texto, $destino]): ?>
				<a
					href="<?= $escaparNavegacion($destino) ?>"
					class="<?= $clave === 'rangos' ? 'navegacion-rangos' : '' ?>"
					<?= $paginaNavegacion === $clave ? 'aria-current="page"' : '' ?>
				>
					<?= $escaparNavegacion($texto) ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<div class="cuenta-estudiante">
			<?php if (!empty($rangoNavegacion['rango'])): ?>
				<?= RangoVista::insignia($rangoNavegacion['rango'], 'chica', 'rangos.php') ?>
			<?php endif; ?>
			<span class="nombre-estudiante"><?= $escaparNavegacion($nombreNavegacion) ?></span>
			<form action="../auth/logout.php" method="post">
				<input type="hidden" name="csrf_logout" value="<?= $escaparNavegacion($_SESSION['csrf_logout']) ?>">
				<button type="submit">Cerrar sesión</button>
			</form>
		</div>
	<?php endif; ?>
</div>

<?php if (!$actividadEnCurso) { require __DIR__ . '/_chatbot.php'; } ?>
<script defer src="../../public/assets/js/principal.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/principal.js') ?>"></script>
<script defer src="../../public/assets/js/sidebar.js?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/js/sidebar.js') ?>"></script>
