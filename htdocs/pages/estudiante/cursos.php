<?php

declare(strict_types=1);
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';

require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
$sesionUsuario = AuthMiddleware::requireRole(['Estudiante'], '../auth/login.php');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';
require_once __DIR__ . '/../../src/Support/AccesoCursos.php';

$cursos = [];
$error = '';

try {
	$db = (new Database())->connect();
	$consulta = $db->query(
		"SELECT c.id_curso, c.nombre, c.descripcion, c.imagen, c.id_area,
				(SELECT ar.nombre FROM areas ar WHERE ar.id_area = c.id_area) AS area,
				" . AccesoCursos::condicion((int) $sesionUsuario['id_usuario']) . " AS tiene_acceso,
				(SELECT COUNT(*) FROM modulos m
				 WHERE m.id_curso = c.id_curso AND m.estado = 'Activo') AS total_modulos,
				(SELECT AVG(r.porcentaje) FROM resultados r
				 INNER JOIN actividades a ON a.id_actividad = r.id_actividad
				 INNER JOIN temas t ON t.id_tema = a.id_tema
				 INNER JOIN modulos m ON m.id_modulo = t.id_modulo
				 WHERE r.id_usuario = " . (int) $sesionUsuario['id_usuario'] . "
				   AND m.id_curso = c.id_curso) AS promedio_curso
		 FROM cursos c
		 WHERE c.estado = 'Activo'
		 ORDER BY tiene_acceso DESC, c.nombre, c.id_curso"
	);
	$cursos = $consulta->fetchAll(PDO::FETCH_ASSOC);

	// Si el alumno llegó desde un enlace a un curso bloqueado, se abre el mensaje.
	$idBloqueado = (int) ($_GET['bloqueado'] ?? 0);
	foreach ($cursos as $c) {
		if ((int) $c['id_curso'] === $idBloqueado && !(int) $c['tiene_acceso']) {
			$cursoBloqueadoNombre = (string) $c['nombre'];
		}
	}
} catch (Throwable $exception) {
	error_log('BeatCell - cursos estudiante: ' . $exception->getMessage());
	$error = 'No se pudieron cargar los cursos. Inténtalo nuevamente más tarde.';
}

?>
<!doctype html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Cursos | BeatCell</title>
	<link rel="stylesheet" href="../../public/assets/css/cursos.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/cursos.css') ?>">
	<link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
<link rel="stylesheet" href="../../public/assets/css/mensajes.css">
<style>
	.tarjeta-curso { position: relative; }
	.tarjeta-curso.curso-bloqueado .curso-imagen,
	.tarjeta-curso.curso-bloqueado h2,
	.tarjeta-curso.curso-bloqueado .texto,
	.tarjeta-curso.curso-bloqueado .curso-modulos { opacity: .55; filter: grayscale(.6); }
	.candado { position: absolute; top: .6rem; right: .6rem; z-index: 2; width: 2.4rem; height: 2.4rem; display: grid; place-items: center;
		border-radius: 50%; background: #0b1f4d; color: #fff; font-size: 1.1rem; box-shadow: 0 2px 6px rgb(0 0 0 / 30%); }
	.boton-candado { display: inline-block; cursor: pointer; border: 0; font: inherit; background: #5a6d96; color: #fff; }
	.dlg-bloqueado { border: 0; border-radius: 1rem; padding: 1.75rem; max-width: 26rem; width: calc(100% - 2rem); text-align: center;
		box-shadow: 0 20px 50px rgb(11 31 77 / 35%); }
	.dlg-bloqueado::backdrop { background: rgb(11 31 77 / 55%); }
	.dlg-bloqueado .dlg-icono { font-size: 2.6rem; }
	.dlg-bloqueado h2 { margin: .3rem 0 .6rem; }
	.dlg-bloqueado p { margin: .4rem 0; }
	.dlg-contacto { background: #eaf1fc; border-radius: .6rem; padding: .7rem; margin: .9rem 0 !important; font-weight: 700; }
	.dlg-contacto a { color: #1368ce; }
	.dlg-wa { width: 1.15em; height: 1.15em; margin-right: .2em; vertical-align: -.2em; }
</style>
</head>
<body>
<?php require __DIR__ . '/_navegacion.php'; ?>
<main class="contenedor-cursos">
	<header class="encabezado-cursos">
		<p class="marca">BeatCell · Aprendizaje</p>
		<h1>Cursos disponibles</h1>
		<p>Selecciona un curso para consultar sus módulos, temas y actividades.</p>
	</header>

	<?php if ($error !== ''): ?>
		<p class="aviso aviso-error" role="alert"><?= e($error) ?></p>
	<?php elseif ($cursos === []): ?>
		<p class="aviso">Todavía no hay cursos activos disponibles.</p>
	<?php else: ?>
		<section class="lista-cursos" aria-label="Cursos activos">
			<?php foreach ($cursos as $curso): ?>
				<article class="tarjeta-curso<?= (int) $curso['tiene_acceso'] ? '' : ' curso-bloqueado' ?>">
					<?php if ($curso['promedio_curso'] !== null): ?>
						<?php $notaCurso = (float) $curso['promedio_curso'] * 20 / 100; ?>
						<span class="nota-jerarquia <?= $notaCurso >= 12 ? 'nota-aprobada' : 'nota-desaprobada' ?>" aria-label="Promedio del curso: <?= e(number_format($notaCurso, 1)) ?> de 20">
							<?= e(number_format($notaCurso, 1)) ?> <small>/ 20</small>
						</span>
					<?php else: ?>
						<span class="nota-jerarquia nota-sin-calificar">Sin nota</span>
					<?php endif; ?>
					<?php if (!(int) $curso['tiene_acceso']): ?><span class="candado" aria-hidden="true">🔒</span><?php endif; ?>
					<?php $imagenCurso = ImagenSubida::url($curso['imagen'] ?? null, 'cursos'); ?>
					<?php if ($imagenCurso !== null): ?>
						<img class="curso-imagen" src="<?= e($imagenCurso) ?>" alt="Imagen del curso <?= e($curso['nombre']) ?>" loading="lazy">
					<?php else: ?>
						<div class="curso-imagen curso-imagen--vacia" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $curso['nombre'], 0, 1, 'UTF-8'), 'UTF-8')) ?></div>
					<?php endif; ?>
					<p class="curso-etiqueta">Curso<?= !empty($curso['area']) ? ' · ' . e($curso['area']) : '' ?></p>
					<h2><?= e($curso['nombre']) ?></h2>
					<?php if (!empty($curso['descripcion'])): ?>
						<p class="texto"><?= e($curso['descripcion']) ?></p>
					<?php endif; ?>
					<p class="curso-modulos">Módulos activos: <?= (int) $curso['total_modulos'] ?></p>
					<?php if ((int) $curso['tiene_acceso']): ?>
						<a class="boton" href="curso.php?id=<?= (int) $curso['id_curso'] ?>">Abrir curso</a>
					<?php else: ?>
		<button type="button" class="boton boton-candado" data-curso="<?= e($curso['nombre']) ?>">🔒 Bloqueado</button>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>
</main>
<dialog id="dlg-bloqueado" class="dlg-bloqueado" aria-labelledby="dlg-titulo" data-abrir="<?= e($cursoBloqueadoNombre ?? '') ?>">
	<div class="dlg-icono" aria-hidden="true">🔒</div>
	<h2 id="dlg-titulo">Curso bloqueado</h2>
	<p>El curso <strong id="dlg-curso"></strong> está bloqueado en tu cuenta.</p>
	<p>Comunícate con la <?= e(AccesoCursos::ACADEMIA_NOMBRE) ?> para solicitar acceso a este curso.</p>
	<p><small>Esto no afecta tus calificaciones.</small></p>
	<?php if (AccesoCursos::TELEFONO !== '' || AccesoCursos::HORARIO !== ''): ?>
		<p class="dlg-contacto">
			<?php if (AccesoCursos::TELEFONO !== ''): ?><svg class="dlg-wa" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#25D366" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg> <?= e(AccesoCursos::TELEFONO) ?><br><?php endif; ?>
			<?php if (AccesoCursos::HORARIO !== ''): ?><small><?= e(AccesoCursos::HORARIO) ?></small><?php endif; ?>
		</p>
	<?php endif; ?>
	<form method="dialog"><button class="boton" autofocus>Entendido</button></form>
</dialog>
<script>
	(function () {
		const dlg = document.getElementById('dlg-bloqueado');
		const nombre = document.getElementById('dlg-curso');
		function abrir(texto) {
			nombre.textContent = texto;
			if (!dlg.open) dlg.showModal();
		}
		document.querySelectorAll('.boton-candado').forEach(function (b) {
			b.addEventListener('click', function () { abrir(b.dataset.curso); });
		});
		if (dlg.dataset.abrir) abrir(dlg.dataset.abrir);
	})();
</script>
<script src="../../public/assets/js/mensajes.js" defer></script>
</body>
</html>
