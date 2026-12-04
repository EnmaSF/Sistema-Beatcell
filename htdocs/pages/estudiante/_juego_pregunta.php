<?php
/**
 * Dibuja una pregunta-juego (relacionar, memorama, ahorcado o sopa de letras) dentro de actividad.php.
 * Variables esperadas: $pregunta (fila de preguntas) e $idActividad.
 * La interacción la maneja public/assets/js/juego-pregunta.js; la respuesta viaja en el campo oculto
 * respuestas[ID_PREGUNTA] junto con el resto del formulario.
 */
require_once __DIR__ . '/../../src/Support/JuegoPregunta.php';

$datosJuego = JuegoPregunta::preparar($pregunta, (int) $idActividad);
$idPreguntaJuego = (int) $pregunta['id_pregunta'];
?>
<div class="juego-pregunta" data-juego-pregunta data-tipo="<?= e($datosJuego['tipo']) ?>" data-id-pregunta="<?= $idPreguntaJuego ?>">
    <p class="juego-instruccion"><?= e($datosJuego['instruccion']) ?></p>
    <?php if (JuegoActividad::usaPuntosPorAcierto($pregunta['tipo'])):
        $puntosAcierto = JuegoActividad::puntosPorAcierto((string) $pregunta['tipo'], $pregunta['configuracion_juego'] ?? null, (int) ($pregunta['puntos'] ?? 1)); ?>
        <p class="juego-puntos">Cada acierto vale <?= $puntosAcierto ?> <?= $puntosAcierto === 1 ? 'punto' : 'puntos' ?>.</p>
    <?php endif; ?>
    <div class="juego-area" data-juego-area></div>
    <p class="juego-mensaje" role="status" aria-live="polite" data-juego-mensaje></p>
    <input type="hidden" name="respuestas[<?= $idPreguntaJuego ?>]" value="" data-juego-respuesta>
    <script type="application/json" data-juego-config><?= json_encode($datosJuego['datos'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <noscript><p class="mensaje-error">Este juego necesita JavaScript activado.</p></noscript>
</div>
