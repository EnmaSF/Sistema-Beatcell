<?php

declare(strict_types=1);

require_once __DIR__ . '/ViewHelpers.php';
require_once __DIR__ . '/../Services/NotasService.php';

/** Dibuja las notas (curso > módulo > bloques de 4 temas > tema > actividades). Lo usan el estudiante y gestión. */
final class NotasVista
{
    public static function clase(?float $nota): string
    {
        return $nota === null ? 'sin-nota' : ($nota >= NotasService::NOTA_APROBATORIA ? 'aprobada' : 'desaprobada');
    }

    public static function texto(?float $nota): string
    {
        return $nota === null ? 'Sin nota' : number_format($nota, 2) . ' / 20';
    }

    public static function valor(?float $nota): string
    {
        return '<span class="nota-valor ' . self::clase($nota) . '">' . e(self::texto($nota)) . '</span>';
    }

    public static function arbol(array $cursos, array $opciones = []): void
    {
        $enlaces = !empty($opciones['enlaces_actividad']);
        ?>
        <section class="notas-lista" aria-label="Calificaciones por curso">
        <?php foreach ($cursos as $curso): ?>
            <details class="nota-curso" open>
                <summary class="nota-curso-cabecera">
                    <span><small>CURSO · PROMEDIO DEL CURSO</small><strong><?= e($curso['curso']) ?></strong></span>
                    <?= self::valor($curso['nota']) ?>
                </summary>
                <div class="nota-contenido">
                <?php if ($curso['modulos'] === []): ?>
                    <p class="nota-sin-elementos">Este curso todavía no tiene módulos.</p>
                <?php else: foreach ($curso['modulos'] as $modulo): ?>
                    <details class="nota-modulo">
                        <summary>
                            <span><?= e($modulo['modulo']) ?> <small class="nota-etiqueta-prom">Promedio del módulo</small></span>
                            <?= self::valor($modulo['nota']) ?>
                        </summary>
                        <?php if ($modulo['temas'] === []): ?>
                            <p class="nota-sin-elementos">Este módulo todavía no tiene temas.</p>
                        <?php else: foreach ($modulo['bloques'] as $bloque): ?>
                            <div class="nota-bloque">
                                <div class="nota-bloque-cabecera">
                                    <strong><?= $bloque['desde'] === $bloque['hasta'] ? 'Tema ' . (int) $bloque['desde'] : 'Temas ' . (int) $bloque['desde'] . '–' . (int) $bloque['hasta'] ?></strong>
                                    <span class="nota-bloque-meta">
                                        <?= (int) $bloque['con_nota'] ?> de <?= (int) $bloque['total'] ?> temas con nota<?= $bloque['completo'] ? '' : ' · bloque incompleto' ?>
                                    </span>
                                    <span class="nota-bloque-prom">Promedio <?= self::valor($bloque['nota']) ?></span>
                                </div>
                                <?php foreach ($bloque['temas'] as $tema): ?>
                                    <div class="nota-tema">
                                        <div class="nota-tema-cabecera">
                                            <strong>Tema <?= (int) $tema['posicion'] ?> · <?= e($tema['tema']) ?></strong>
                                            <?= self::valor($tema['nota']) ?>
                                        </div>
                                        <?php if ($tema['actividades'] === []): ?>
                                            <p class="nota-sin-elementos">Este tema todavía no tiene actividades.</p>
                                        <?php else: ?>
                                            <ul class="nota-actividades">
                                            <?php foreach ($tema['actividades'] as $actividad): ?>
                                                <li>
                                                    <span>
                                                        <?php if ($enlaces): ?>
                                                            <a href="actividad.php?id=<?= (int) $actividad['id_actividad'] ?>"><?= e($actividad['actividad']) ?></a>
                                                        <?php else: ?>
                                                            <?= e($actividad['actividad']) ?>
                                                        <?php endif; ?>
                                                    </span>
                                                    <?= self::valor($actividad['nota']) ?>
                                                </li>
                                            <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; endif; ?>
                    </details>
                <?php endforeach; endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
        </section>
        <p class="notas-leyenda">
            <span class="leyenda-verde">12 a 20: Aprobado</span>
            <span class="leyenda-roja">Menos de 12: Desaprobado</span>
            <span>Cada 4 temas de un módulo se calcula un promedio. Las actividades pendientes no entran en los promedios.</span>
        </p>
        <?php
    }
}
