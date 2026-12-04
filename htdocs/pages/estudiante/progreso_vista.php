<?php
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
$cursos = isset($cursos) && is_array($cursos) ? $cursos : [];
$porcentajeSeguro = static fn($valor): float => min(100, max(0, (float) $valor));
$totalCursos = count($cursos);
$cursosCompletados = 0;
$sumaPorcentajes = 0.0;

foreach ($cursos as $curso) {
    $avance = $porcentajeSeguro($curso['porcentaje'] ?? 0);
    $sumaPorcentajes += $avance;
    if (($curso['estado'] ?? '') === 'Completado') {
        $cursosCompletados++;
    }
}

$avanceGeneral = $totalCursos > 0 ? round($sumaPorcentajes / $totalCursos) : 0;
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$baseUrl = preg_replace('~/(?:public|pages)/.*$~', '', $scriptName) ?? '';
$baseUrl = rtrim($baseUrl, '/');
$urlCss = $baseUrl . '/public/assets/css/progreso.css';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mi progreso | BeatCell</title>
    <link rel="stylesheet" href="<?= e($urlCss) ?>">
</head>
<body class="pagina-progreso">
    <?php require __DIR__ . '/_navegacion.php'; ?>
    <main class="contenedor-progreso">
        <header class="encabezado-progreso">
            <div>
                <p class="sobrelinea">TU APRENDIZAJE</p>
                <h1>Mi progreso</h1>
                <p class="descripcion-pagina">Revisa cuánto has avanzado en tus cursos y temas.</p>
            </div>
            <div class="resumen-general" aria-label="Avance promedio de tus cursos">
                <span class="resumen-etiqueta">Avance promedio</span>
                <strong><?= $avanceGeneral ?>%</strong>
                <span class="resumen-detalle"><?= $cursosCompletados ?> de <?= $totalCursos ?> cursos completados</span>
            </div>
        </header>

        <section class="resumen-progreso" aria-label="Resumen de resultados">
            <article class="dato-progreso">
                <span class="dato-etiqueta">Actividades realizadas</span>
                <strong><?= (int) ($totalResultados ?? 0) ?></strong>
                <span class="dato-ayuda">Actividades con resultado registrado</span>
            </article>
            <article class="dato-progreso">
                <span class="dato-etiqueta">Promedio de resultados</span>
                <strong>
                    <?= isset($promedioResultados) && $promedioResultados !== null
                        ? number_format((float) $promedioResultados, 1) . '%'
                        : '—' ?>
                </strong>
                <span class="dato-ayuda">Promedio de tus porcentajes obtenidos</span>
            </article>
        </section>

        <?php if (!empty($resultadosRecientes)): ?>
            <section class="resultados-recientes" aria-labelledby="titulo-resultados-recientes">
                <div class="titulo-seccion-progreso">
                    <div>
                        <p class="sobrelinea">TU ACTIVIDAD</p>
                        <h2 id="titulo-resultados-recientes">Resultados recientes</h2>
                    </div>
                    <a href="historial.php">Ver historial</a>
                </div>
                <div class="tabla-progreso-contenedor">
                    <table class="tabla-progreso">
                        <thead>
                            <tr>
                                <th scope="col">Actividad</th>
                                <th scope="col">Curso</th>
                                <th scope="col">Puntaje</th>
                                <th scope="col">Resultado</th>
                                <th scope="col">Fecha</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($resultadosRecientes as $resultado): ?>
                                <tr>
                                    <td><?= e($resultado['actividad'] ?? 'Actividad') ?></td>
                                    <td><?= e($resultado['curso'] ?? '—') ?></td>
                                    <td><?= (int) ($resultado['puntaje_obtenido'] ?? 0) ?> / <?= (int) ($resultado['puntaje_total'] ?? 0) ?></td>
                                    <td>
                                        <span class="etiqueta-resultado <?= strtolower((string) ($resultado['estado'] ?? '')) === 'aprobado' ? 'aprobado' : 'desaprobado' ?>">
                                            <?= e($resultado['estado'] ?? 'Sin estado') ?>
                                        </span>
                                        <small><?= number_format((float) ($resultado['porcentaje'] ?? 0), 1) ?>%</small>
                                    </td>
                                    <td><?= e($resultado['fecha'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($cursos === []): ?>
            <section class="estado-vacio" aria-live="polite">
                <span class="icono-vacio" aria-hidden="true">♪</span>
                <h2>Aún no hay cursos disponibles</h2>
                <p>Cuando haya cursos activos, aquí podrás seguir tu avance.</p>
            </section>
        <?php else: ?>
            <div class="buscador-cursos" role="search">
                <label class="buscador-etiqueta" for="buscar-curso">Buscar curso o tema</label>
                <div class="buscador-campo">
                    <span class="buscador-icono" aria-hidden="true">⌕</span>
                    <input type="search" id="buscar-curso" class="buscador-input"
                        placeholder="Escribe el nombre de un curso o de un tema…" autocomplete="off">
                </div>
                <p class="buscador-resultado" id="buscador-resultado" aria-live="polite"></p>
            </div>
            <p class="buscador-vacio" id="buscador-vacio" hidden>No encontramos cursos ni temas con esa búsqueda.</p>
            <section class="lista-cursos" aria-label="Progreso por curso">
                <?php foreach ($cursos as $indice => $curso): ?>
                    <?php
                    $avanceCurso = $porcentajeSeguro($curso['porcentaje'] ?? 0);
                    $estadoCurso = (string) ($curso['estado'] ?? 'No iniciado');
                    $claseEstadoCurso = strtolower(str_replace(' ', '-', $estadoCurso));
                    $temas = isset($curso['temas']) && is_array($curso['temas'])
                        ? $curso['temas']
                        : [];
                    ?>
                    <details class="tarjeta-curso" <?= $indice === 0 ? 'open' : '' ?>>
                        <summary class="encabezado-curso">
                            <span class="curso-indicador" aria-hidden="true">♪</span>
                            <span class="curso-info">
                                <span class="curso-nombre"><?= e($curso['curso'] ?? 'Curso') ?></span>
                                <span class="curso-meta"><?= count($temas) ?> temas</span>
                            </span>
                            <span class="estado estado-<?= e($claseEstadoCurso) ?>"><?= e($estadoCurso) ?></span>
                            <span class="curso-porcentaje"><?= number_format($avanceCurso, 0) ?>%</span>
                            <span class="flecha-detalle" aria-hidden="true"></span>
                            <span class="barra-progreso curso-barra" role="progressbar"
                                aria-label="Avance de <?= e($curso['curso'] ?? 'curso') ?>"
                                aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) round($avanceCurso) ?>">
                                <span style="width: <?= $avanceCurso ?>%"></span>
                            </span>
                        </summary>

                        <div class="temas-curso">
                            <?php if ($temas === []): ?>
                                <p class="sin-temas">Este curso todavía no tiene temas activos.</p>
                            <?php else: ?>
                                <?php foreach ($temas as $tema): ?>
                                    <?php
                                    $avanceTema = $porcentajeSeguro($tema['porcentaje'] ?? 0);
                                    $estadoTema = (string) ($tema['estado'] ?? 'No iniciado');
                                    $claseEstadoTema = strtolower(str_replace(' ', '-', $estadoTema));
                                    ?>
                                    <article class="fila-tema">
                                        <div class="tema-titulo">
                                            <span class="punto-tema" aria-hidden="true"></span>
                                            <div>
                                                <h3><?= e($tema['tema'] ?? 'Tema') ?></h3>
                                                <p>
                                                    <?= (int) ($tema['intentos'] ?? 0) ?> intentos
                                                    <span aria-hidden="true">·</span>
                                                    Promedio <?= number_format((float) ($tema['promedio'] ?? 0), 1) ?>%
                                                </p>
                                            </div>
                                        </div>
                                        <span class="estado estado-<?= e($claseEstadoTema) ?>"><?= e($estadoTema) ?></span>
                                        <div class="tema-avance">
                                            <span><?= number_format($avanceTema, 0) ?>%</span>
                                            <span class="barra-progreso" role="progressbar"
                                                aria-label="Avance de <?= e($tema['tema'] ?? 'tema') ?>"
                                                aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) round($avanceTema) ?>">
                                                <span style="width: <?= $avanceTema ?>%"></span>
                                            </span>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </section>
            <p class="nota-progreso">Cada actividad se registra una sola vez; al finalizarla, cuenta para tu avance.</p>
        <?php endif; ?>
    </main>
    <script>
    (function () {
        var input = document.getElementById('buscar-curso');
        if (!input) { return; }
        var info = document.getElementById('buscador-resultado');
        var vacio = document.getElementById('buscador-vacio');
        var norm = function (t) {
            return (t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
        };
        var cursos = [].slice.call(document.querySelectorAll('.lista-cursos .tarjeta-curso')).map(function (el) {
            return {
                el: el,
                abierto: el.open,
                nombre: norm(el.querySelector('.curso-nombre').textContent),
                temas: [].slice.call(el.querySelectorAll('.fila-tema')).map(function (f) {
                    var h = f.querySelector('h3');
                    return { el: f, texto: norm(h ? h.textContent : '') };
                })
            };
        });
        var filtrando = false;

        function filtrar() {
            var q = norm(input.value);
            var visibles = 0;

            if (q && !filtrando) {            /* guarda qué tarjetas estaban abiertas */
                cursos.forEach(function (c) { c.abierto = c.el.open; });
            }

            cursos.forEach(function (c) {
                if (!q) {
                    c.el.hidden = false;
                    c.el.open = c.abierto;
                    c.temas.forEach(function (t) { t.el.hidden = false; });
                    visibles++;
                    return;
                }
                var porCurso = c.nombre.indexOf(q) !== -1;
                var coincidencias = 0;
                c.temas.forEach(function (t) {
                    var ok = porCurso || t.texto.indexOf(q) !== -1;
                    t.el.hidden = !ok;
                    if (ok) { coincidencias++; }
                });
                var mostrar = porCurso || coincidencias > 0;
                c.el.hidden = !mostrar;
                if (mostrar) { c.el.open = true; visibles++; }
            });

            filtrando = q !== '';
            vacio.hidden = visibles > 0;
            info.textContent = filtrando
                ? 'Mostrando ' + visibles + ' de ' + cursos.length + ' cursos'
                : '';
        }

        input.addEventListener('input', filtrar);
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && input.value !== '') { input.value = ''; filtrar(); }
        });
    })();
    </script>
</body>
</html>