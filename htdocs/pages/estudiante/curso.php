<?php

declare(strict_types=1);
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';

require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
$sesionUsuario = AuthMiddleware::requireRole(['Estudiante'], '../auth/login.php');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Models/TiempoActividad.php';
require_once __DIR__ . '/../../src/Models/JuegoActividad.php';
require_once __DIR__ . '/../../src/Support/VideoEnlace.php';
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';
require_once __DIR__ . '/../../src/Support/AccesoCursos.php';

$idCurso = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
	'options' => ['min_range' => 1],
]);
$curso = null;
$modulos = [];
$temasPorModulo = [];
$actividadesPorTema = [];
$notasPorModulo = [];
$notasPorTema = [];
$notaCurso = null;
$error = '';

if ($idCurso === false || $idCurso === null) {
	http_response_code(404);
	$error = 'El curso no existe o no está disponible.';
} else {
	try {
		$db = (new Database())->connect();

		$consulta = $db->prepare(
			"SELECT id_curso, nombre, descripcion, imagen
			 FROM cursos WHERE id_curso = ? AND estado = 'Activo'"
		);
		$consulta->execute([$idCurso]);
		$curso = $consulta->fetch(PDO::FETCH_ASSOC);

		// Curso de un área que el alumno aún no pagó: se le muestra el candado.
		if ($curso && !AccesoCursos::puedeAbrirCurso($db, (int) $sesionUsuario['id_usuario'], (int) $idCurso)) {
			header('Location: cursos.php?bloqueado=' . (int) $idCurso);
			exit;
		}

		if (!$curso) {
			http_response_code(404);
			$error = 'El curso no existe o no está disponible.';
		} else {
			$consulta = $db->prepare(
				"SELECT m.* FROM modulos m
				 WHERE m.id_curso = ? AND m.estado = 'Activo'
				 ORDER BY m.orden, m.id_modulo"
			);
			$consulta->execute([$idCurso]);
			$modulos = $consulta->fetchAll(PDO::FETCH_ASSOC);

			$consulta = $db->prepare(
				"SELECT t.* FROM temas t
				 INNER JOIN modulos m ON m.id_modulo = t.id_modulo
				 WHERE m.id_curso = ? AND m.estado = 'Activo' AND t.estado = 'Activo'
				 ORDER BY m.orden, t.orden, t.id_tema"
			);
			$consulta->execute([$idCurso]);
			foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $tema) {
				$temasPorModulo[(int) $tema['id_modulo']][] = $tema;
			}

			$consulta = $db->prepare(
				"SELECT a.*,
						(SELECT COUNT(*) FROM preguntas p
						 WHERE p.id_actividad = a.id_actividad AND p.estado = 'Activo') AS preguntas_activas,
						EXISTS (
							SELECT 1 FROM resultados r
							WHERE r.id_actividad = a.id_actividad AND r.id_usuario = ?
						) AS realizada,
						(SELECT r.porcentaje FROM resultados r
						 WHERE r.id_actividad = a.id_actividad AND r.id_usuario = ?
						 ORDER BY r.fecha DESC, r.id_resultado DESC LIMIT 1) AS porcentaje_resultado,
						(SELECT r.estado FROM resultados r
						 WHERE r.id_actividad = a.id_actividad AND r.id_usuario = ?
						 ORDER BY r.fecha DESC, r.id_resultado DESC LIMIT 1) AS estado_resultado
				 FROM actividades a
				 INNER JOIN temas t ON t.id_tema = a.id_tema
				 INNER JOIN modulos m ON m.id_modulo = t.id_modulo
				 WHERE m.id_curso = ? AND m.estado = 'Activo'
				   AND t.estado = 'Activo' AND a.estado = 'Activo'
				 ORDER BY m.orden, t.orden, a.id_actividad"
			);
			$consulta->execute([
				(int) $sesionUsuario['id_usuario'],
				(int) $sesionUsuario['id_usuario'],
				(int) $sesionUsuario['id_usuario'],
				$idCurso,
			]);
			foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $actividad) {
				$actividadesPorTema[(int) $actividad['id_tema']][] = $actividad;
			}

			// Promedios calculados solo con actividades que ya tienen resultado.
			$consulta = $db->prepare(
				"SELECT t.id_tema, m.id_modulo, AVG(r.porcentaje) AS promedio
				 FROM resultados r
				 INNER JOIN actividades a ON a.id_actividad = r.id_actividad
				 INNER JOIN temas t ON t.id_tema = a.id_tema
				 INNER JOIN modulos m ON m.id_modulo = t.id_modulo
				 WHERE r.id_usuario = ? AND m.id_curso = ?
				 GROUP BY t.id_tema, m.id_modulo"
			);
			$consulta->execute([(int) $sesionUsuario['id_usuario'], $idCurso]);
			$promediosModulos = [];
			foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $filaNota) {
				$promedio = (float) $filaNota['promedio'];
				$idTemaNota = (int) $filaNota['id_tema'];
				$idModuloNota = (int) $filaNota['id_modulo'];
				$notasPorTema[$idTemaNota] = $promedio * 20 / 100;

			}
			$consultaModulos = $db->prepare(
				"SELECT m.id_modulo, AVG(r.porcentaje) AS promedio
				 FROM resultados r
				 INNER JOIN actividades a ON a.id_actividad = r.id_actividad
				 INNER JOIN temas t ON t.id_tema = a.id_tema
				 INNER JOIN modulos m ON m.id_modulo = t.id_modulo
				 WHERE r.id_usuario = ? AND m.id_curso = ?
				 GROUP BY m.id_modulo"
			);
			$consultaModulos->execute([(int) $sesionUsuario['id_usuario'], $idCurso]);
			foreach ($consultaModulos->fetchAll(PDO::FETCH_ASSOC) as $filaModulo) {
				$notasPorModulo[(int) $filaModulo['id_modulo']] = (float) $filaModulo['promedio'] * 20 / 100;
			}
			$consultaCurso = $db->prepare(
				"SELECT AVG(r.porcentaje)
				 FROM resultados r
				 INNER JOIN actividades a ON a.id_actividad = r.id_actividad
				 INNER JOIN temas t ON t.id_tema = a.id_tema
				 INNER JOIN modulos m ON m.id_modulo = t.id_modulo
				 WHERE r.id_usuario = ? AND m.id_curso = ?"
			);
			$consultaCurso->execute([(int) $sesionUsuario['id_usuario'], $idCurso]);
			$promedioCurso = $consultaCurso->fetchColumn();
			if ($promedioCurso !== false && $promedioCurso !== null) {
				$notaCurso = (float) $promedioCurso * 20 / 100;
			}
		}
	} catch (Throwable $exception) {
		error_log('BeatCell - detalle curso estudiante: ' . $exception->getMessage());
		http_response_code(503);
		$error = 'No se pudo cargar el curso. Inténtalo nuevamente más tarde.';
	}
}


$formatearTiempo = static function ($valor): string {

    $segundos = max(0, (int) $valor);

    if ($segundos === 0) {

        return 'Sin límite';

    }if ($segundos < 60) {

        return $segundos . ' s';

    }

    $minutos = intdiv($segundos, 60);
    $resto = $segundos % 60;
    return $resto === 0 ? $minutos . ' min' : $minutos . ' min ' . $resto . ' s';

};

?>
<!doctype html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?= e($curso['nombre'] ?? 'Curso') ?> | BeatCell</title>
	<link rel="stylesheet" href="../../public/assets/css/cursos.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/cursos.css') ?>">
	<link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
<link rel="stylesheet" href="../../public/assets/css/mensajes.css">
<style>
	.actividad-curso .nota-actividad { position: static; display: inline-block; margin: 0 0 .6rem; }
</style>
</head>
<body>
<?php require __DIR__ . '/_navegacion.php'; ?>
<main class="contenedor-cursos">
	<?php if ($error !== ''): ?>
		<h1>Curso no disponible</h1>
		<p class="aviso aviso-error" role="alert"><?= e($error) ?></p>
	<?php else: ?>
		<?php $portadaCurso = ImagenSubida::url($curso['imagen'] ?? null, 'cursos'); ?>
		<header class="encabezado-cursos<?= $portadaCurso !== null ? ' encabezado-con-portada' : '' ?>">
			<?php if ($portadaCurso !== null): ?>
				<img class="portada-curso" src="<?= e($portadaCurso) ?>" alt="Imagen del curso <?= e($curso['nombre']) ?>">
			<?php endif; ?>
			<div class="encabezado-texto">
				<?php if ($notaCurso !== null): ?>
					<span class="nota-jerarquia <?= $notaCurso >= 12 ? 'nota-aprobada' : 'nota-desaprobada' ?>">Promedio del curso: <?= e(number_format($notaCurso, 1)) ?> / 20</span>
				<?php else: ?>
					<span class="nota-jerarquia nota-sin-calificar">Curso sin nota</span>
				<?php endif; ?>
				<p class="marca">BeatCell · Curso</p>
				<h1><?= e($curso['nombre']) ?></h1>
				<?php if (!empty($curso['descripcion'])): ?><p><?= e($curso['descripcion']) ?></p><?php endif; ?>
			</div>
		</header>

		<?php if ($modulos === []): ?>
			<p class="aviso">Este curso todavía no tiene módulos activos.</p>
		<?php else: ?>
			<section class="buscador-curso" aria-label="Buscar contenido del curso">
				<label for="buscar-contenido-curso">Buscar módulo, tema o actividad</label>
				<div class="campo-busqueda-curso">
					<span aria-hidden="true" class="icono-busqueda"></span>
					<input
						id="buscar-contenido-curso"
						type="search"
						placeholder="Escribe un nombre o palabra clave"
						autocomplete="off"
						aria-describedby="estado-busqueda-curso"
					>
				</div>
				<p id="estado-busqueda-curso" class="estado-busqueda-curso" role="status" aria-live="polite">
					Escribe para filtrar el contenido de este curso.
				</p>
			</section>
			<section class="lista-modulos" aria-label="Módulos del curso">
				<?php foreach ($modulos as $modulo): ?>
					<details class="modulo" data-course-module>
						<?php $imagenModulo = ImagenSubida::url($modulo['imagen'] ?? null, 'modulos'); ?>
						<summary>
							<?php if ($imagenModulo !== null): ?>
								<img class="miniatura-jerarquia" src="<?= e($imagenModulo) ?>" alt="" loading="lazy">
							<?php endif; ?>
							<span class="modulo-titulo">
								<span class="etiqueta-jerarquia">Módulo <?= (int) $modulo['orden'] ?></span>
								<span><?= e($modulo['nombre']) ?></span>
							</span>
							<?php if (isset($notasPorModulo[(int) $modulo['id_modulo']])): ?>
								<?php $notaModulo = $notasPorModulo[(int) $modulo['id_modulo']]; ?>
								<span class="nota-jerarquia <?= $notaModulo >= 12 ? 'nota-aprobada' : 'nota-desaprobada' ?>"><?= e(number_format($notaModulo, 1)) ?> <small>/ 20</small></span>
							<?php else: ?>
								<span class="nota-jerarquia nota-sin-calificar">Sin nota</span>
							<?php endif; ?>
						</summary>
						<div class="modulo-contenido">
							<?php if ($imagenModulo !== null): ?>
								<figure class="figura-contenido">
									<img src="<?= e($imagenModulo) ?>" alt="Imagen del módulo <?= e($modulo['nombre']) ?>" loading="lazy">
								</figure>
							<?php endif; ?>
							<?php if (!empty($modulo['descripcion'])): ?><p class="texto"><?= e($modulo['descripcion']) ?></p><?php endif; ?>

							<?php $videoInfo = VideoEnlace::analizar($modulo['video_url'] ?? null); ?>
							<?php if ($videoInfo['tipo'] === VideoEnlace::LOCAL): ?>
								<video class="video-modulo" controls preload="metadata" style="display:block;width:100%;max-width:720px;margin:0 0 1rem;border-radius:8px;">
									<source src="../../<?= e($videoInfo['src']) ?>" type="video/mp4">
									Tu navegador no soporta la reproducción de video.
								</video>
							<?php elseif ($videoInfo['tipo'] === VideoEnlace::DIRECTO): ?>
								<video class="video-modulo" controls preload="metadata" style="display:block;width:100%;max-width:720px;margin:0 0 1rem;border-radius:8px;">
									<source src="<?= e($videoInfo['src']) ?>">
									Tu navegador no soporta la reproducción de video.
								</video>
								<p class="texto"><a href="<?= e($videoInfo['url']) ?>" target="_blank" rel="noopener noreferrer">Abrir el video en otra pestaña</a></p>
							<?php elseif (in_array($videoInfo['tipo'], [VideoEnlace::YOUTUBE, VideoEnlace::VIMEO, VideoEnlace::DRIVE], true)): ?>
								<div class="video-modulo-marco" style="position:relative;width:100%;max-width:720px;aspect-ratio:16/9;margin:0 0 .5rem;border-radius:8px;overflow:hidden;background:#000;">
									<iframe src="<?= e($videoInfo['src']) ?>" title="Video del módulo: <?= e($modulo['nombre']) ?>" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" style="position:absolute;inset:0;width:100%;height:100%;border:0;"></iframe>
								</div>
								<p class="texto"><a href="<?= e($videoInfo['url']) ?>" target="_blank" rel="noopener noreferrer">Abrir el video en otra pestaña</a></p>
							<?php elseif ($videoInfo['tipo'] === VideoEnlace::ENLACE): ?>
								<p class="texto"><a href="<?= e($videoInfo['url']) ?>" target="_blank" rel="noopener noreferrer">Ver video del módulo</a></p>
							<?php endif; ?>

							<?php $temas = $temasPorModulo[(int) $modulo['id_modulo']] ?? []; ?>
							<?php if ($temas === []): ?>
								<p class="aviso">Este módulo todavía no tiene temas activos.</p>
							<?php else: ?>
								<div class="lista-temas">
									<?php foreach ($temas as $tema): ?>
										<?php $imagenTema = ImagenSubida::url($tema['imagen'] ?? null, 'temas'); ?>
										<details class="tema" data-course-topic>
											<summary>
												<?php if ($imagenTema !== null): ?>
													<img class="miniatura-jerarquia miniatura-tema" src="<?= e($imagenTema) ?>" alt="" loading="lazy">
												<?php endif; ?>
												<span class="tema-titulo">
													<span class="etiqueta-jerarquia">Tema <?= (int) $tema['orden'] ?></span>
													<span><?= e($tema['nombre']) ?></span>
												</span>
								<?php if (isset($notasPorTema[(int) $tema['id_tema']])): ?>
									<?php $notaTema = $notasPorTema[(int) $tema['id_tema']]; ?>
									<span class="nota-jerarquia <?= $notaTema >= 12 ? 'nota-aprobada' : 'nota-desaprobada' ?>"><?= e(number_format($notaTema, 1)) ?> <small>/ 20</small></span>
								<?php else: ?>
									<span class="nota-jerarquia nota-sin-calificar">Sin nota</span>
								<?php endif; ?>
							</summary>
											<div class="tema-contenido">
												<?php if ($imagenTema !== null): ?>
													<figure class="figura-contenido">
														<img src="<?= e($imagenTema) ?>" alt="Imagen del tema <?= e($tema['nombre']) ?>" loading="lazy">
													</figure>
												<?php endif; ?>
												<?php if (!empty($tema['descripcion'])): ?><p class="texto"><?= e($tema['descripcion']) ?></p><?php endif; ?>
												<?php if (!empty($tema['material_apoyo'])): ?>
													<h4>Material de apoyo</h4>
													<p class="texto material-apoyo"><?= nl2br(e($tema['material_apoyo'])) ?></p>
												<?php endif; ?>

												<?php $actividades = $actividadesPorTema[(int) $tema['id_tema']] ?? []; ?>
												<h4>Actividades</h4>
												<?php if ($actividades === []): ?>
													<p class="aviso">Este tema todavía no tiene actividades activas.</p>
												<?php else: ?>
													<div class="lista-actividades-curso">
														<?php foreach ($actividades as $actividad): ?>
										<?php $formatoActividad = (string) ($actividad['formato'] ?? JuegoActividad::PREGUNTAS); ?>
										<?php $esJuego = $formatoActividad !== JuegoActividad::PREGUNTAS; ?>
										<?php $elementosActividad = $esJuego
											? JuegoActividad::contarElementos($formatoActividad, $actividad['configuracion_juego'] ?? null)
											: (int) $actividad['preguntas_activas']; ?>
															<article class="actividad-curso<?= (int) $actividad['realizada'] === 1 ? ' actividad-realizada' : '' ?>" data-course-activity>
																<?php if ((int) $actividad['realizada'] === 1): ?>
																	<span class="estado-actividad realizada" aria-label="Actividad realizada">
																		<span aria-hidden="true">✓</span> Realizada
																	</span>
																<?php endif; ?>
																<h5><?= e($actividad['titulo']) ?></h5>
																<?php if ($actividad['porcentaje_resultado'] !== null): ?>
																	<?php $notaActividad = (float) $actividad['porcentaje_resultado'] * 20 / 100; ?>
																	<span class="nota-jerarquia nota-actividad <?= ($actividad['estado_resultado'] ?? '') === 'Aprobado' ? 'nota-aprobada' : 'nota-desaprobada' ?>" aria-label="Nota de la actividad: <?= e(number_format($notaActividad, 1)) ?> de 20"><?= e(number_format($notaActividad, 1)) ?> <small>/ 20</small></span>
																<?php else: ?>
																	<span class="nota-jerarquia nota-actividad nota-sin-calificar">Sin nota</span>
																<?php endif; ?>
																<?php if (!empty($actividad['descripcion'])): ?><p class="texto"><?= e($actividad['descripcion']) ?></p><?php endif; ?>
															<?php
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
																<p class="actividad-meta">
																	Tipo: <?= e($actividad['tipo']) ?> ·
												<?= $esJuego ? 'Juego: ' . e(JuegoActividad::etiqueta($formatoActividad)) : 'Preguntas: ' . (int) $elementosActividad ?> ·
												<?= $esJuego ? 'Elementos: ' . (int) $elementosActividad . ' · ' : '' ?>
																	Tiempo: <?= e(TiempoActividad::describir($actividad['tiempo_limite'], $actividad['modo_tiempo'] ?? null, null, isset($actividad['preguntas_por_bloque']) ? (int) $actividad['preguntas_por_bloque'] : null)) ?> ·
																	Mínimo para aprobar: <?= e($actividad['puntaje_minimo'] ?? 70) ?>%
																</p>
										<?php if ($elementosActividad > 0): ?>
																	<a class="boton" href="actividad.php?id=<?= (int) $actividad['id_actividad'] ?>">
																		<?= (int) $actividad['realizada'] === 1 ? 'Ver estado' : 'Resolver actividad' ?>
																	</a>
																<?php else: ?>
											<p class="aviso">Esta actividad todavía no tiene contenido disponible.</p>
																<?php endif; ?>
															</article>
														<?php endforeach; ?>
													</div>
												<?php endif; ?>
											</div>
										</details>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					</details>
				<?php endforeach; ?>
			</section>
			<p class="aviso aviso-sin-resultados" hidden>No se encontró contenido con esa búsqueda.</p>
		<?php endif; ?>
	<?php endif; ?>
</main>
<?php if ($error === '' && $modulos !== []): ?>
	<script src="../../public/assets/js/cursos.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/cursos.js') ?>" defer></script>
<?php endif; ?>
<script src="../../public/assets/js/mensajes.js" defer></script>
</body>
</html>