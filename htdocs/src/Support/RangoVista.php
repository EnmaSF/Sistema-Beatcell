<?php

declare(strict_types=1);

require_once __DIR__ . '/ImagenSubida.php';

/**
 * Dibuja las insignias y emblemas de rango.
 *
 * Si el rango tiene imagen se usa; si no, se dibuja un escudo con el color del rango.
 * A partir del color se calculan tonos claro, oscuro y de fondo, y un color de texto que
 * siempre contrasta con el fondo (aunque el docente elija un amarillo o un gris muy claro).
 * Los estilos están en public/assets/css/rangos.css.
 */
final class RangoVista
{
    private const COLOR_POR_DEFECTO = '#8A94A6';

    private const ESCUDO = '<svg class="rango-svg" viewBox="0 0 48 48" focusable="false" aria-hidden="true">'
        . '<path class="rs-borde" d="M24 2 42 9v15c0 11-8 19-18 23C14 43 6 35 6 24V9z"/>'
        . '<path class="rs-cuerpo" d="M24 6.2 38 11.6V24c0 8.4-6 14.9-14 18.4C16 38.9 10 32.4 10 24V11.6z"/>'
        . '<path class="rs-brillo" d="M24 6.2 10 11.6V24c0 8.4 6 14.9 14 18.4z"/>'
        . '<path class="rs-gema" d="M24 14.5 31.5 24 24 33.5 16.5 24z"/>'
        . '<path class="rs-nucleo" d="M24 19.2 28.2 24 24 28.8 19.8 24z"/>'
        . '</svg>';

    /** Tonos derivados de un color #RRGGBB. */
    public static function colores(?string $hex): array
    {
        $hex = strtoupper(trim((string) $hex));

        if (preg_match('/^#[0-9A-F]{6}$/', $hex) !== 1) {
            $hex = self::COLOR_POR_DEFECTO;
        }

        $base = self::aRgb($hex);
        $fondo = self::mezclar($base, [255, 255, 255], 0.88);
        $texto = $base;

        // Se oscurece el texto hasta que contraste lo suficiente con el fondo claro de la insignia.
        for ($paso = 0; $paso <= 20; $paso++) {
            $texto = self::mezclar($base, [0, 0, 0], min(0.95, 0.35 + $paso * 0.03));

            if (self::contraste($texto, $fondo) >= 4.5) {
                break;
            }
        }

        return [
            'color' => $hex,
            'claro' => self::aHex(self::mezclar($base, [255, 255, 255], 0.35)),
            'oscuro' => self::aHex(self::mezclar($base, [0, 0, 0], 0.38)),
            'fondo' => self::aHex($fondo),
            'texto' => self::aHex($texto),
        ];
    }

    /** Variables CSS (--rango-*) listas para un atributo style. */
    public static function estilo(?string $hex): string
    {
        $c = self::colores($hex);

        return '--rango-color:' . $c['color'] . ';--rango-claro:' . $c['claro'] . ';--rango-oscuro:' . $c['oscuro']
            . ';--rango-fondo:' . $c['fondo'] . ';--rango-texto:' . $c['texto'];
    }

    /** Emblema solo (imagen del rango o escudo dibujado). */
    public static function emblema(array $rango, string $claseExtra = ''): string
    {
        $url = ImagenSubida::url($rango['imagen'] ?? null, 'rangos');
        $interior = $url !== null
            ? '<img src="' . self::esc($url) . '" alt="" loading="lazy">'
            : self::ESCUDO;
        $clase = 'rango-emblema' . ($claseExtra !== '' ? ' ' . self::esc($claseExtra) : '');

        return '<span class="' . $clase . '" style="' . self::estilo($rango['color'] ?? null) . '" aria-hidden="true">'
            . $interior . '</span>';
    }

    /**
     * Insignia con emblema y nombre. $variante: 'chica' (barra), 'mediana' (saludo).
     * Con $enlace se muestra como enlace.
     */
    public static function insignia(array $rango, string $variante = 'chica', ?string $enlace = null): string
    {
        $variante = preg_match('/^[a-z]+$/', $variante) === 1 ? $variante : 'chica';
        $nombre = self::esc((string) ($rango['nombre'] ?? ''));
        $etiqueta = 'Rango: ' . $nombre;
        $contenido = self::emblema($rango) . '<span class="rango-nombre">' . $nombre . '</span>';
        $atributos = 'class="rango-insignia rango-insignia--' . $variante . '" style="'
            . self::estilo($rango['color'] ?? null) . '" title="' . $etiqueta . '" aria-label="' . $etiqueta . '"';

        if ($enlace !== null) {
            return '<a ' . $atributos . ' href="' . self::esc($enlace) . '">' . $contenido . '</a>';
        }

        return '<span ' . $atributos . ' role="img">' . $contenido . '</span>';
    }

    /** "1.250 pts" (o "1 pt"): separador de miles con punto. */
    public static function puntos(int $valor): string
    {
        return number_format($valor, 0, ',', '.') . ($valor === 1 ? ' pt' : ' pts');
    }

    /** "45 %" o "66,67 %": coma decimal y sin ceros sobrantes. */
    public static function porcentaje(float $valor): string
    {
        $texto = number_format($valor, 2, ',', '');

        if (str_contains($texto, ',')) {
            $texto = rtrim(rtrim($texto, '0'), ',');
        }

        return $texto . ' %';
    }

    private static function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @return array{0:int,1:int,2:int} */
    private static function aRgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    /** @param array{0:int,1:int,2:int} $rgb */
    private static function aHex(array $rgb): string
    {
        return sprintf('#%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]);
    }

    /**
     * Mezcla $base con $con: 0 deja el color original y 1 lo reemplaza por completo.
     *
     * @param array{0:int,1:int,2:int} $base
     * @param array{0:int,1:int,2:int} $con
     * @return array{0:int,1:int,2:int}
     */
    private static function mezclar(array $base, array $con, float $cantidad): array
    {
        return [
            (int) round($base[0] + ($con[0] - $base[0]) * $cantidad),
            (int) round($base[1] + ($con[1] - $base[1]) * $cantidad),
            (int) round($base[2] + ($con[2] - $base[2]) * $cantidad),
        ];
    }

    /** @param array{0:int,1:int,2:int} $rgb */
    private static function luminancia(array $rgb): float
    {
        $canales = array_map(static function (int $valor): float {
            $c = $valor / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $canales[0] + 0.7152 * $canales[1] + 0.0722 * $canales[2];
    }

    /**
     * @param array{0:int,1:int,2:int} $a
     * @param array{0:int,1:int,2:int} $b
     */
    private static function contraste(array $a, array $b): float
    {
        $la = self::luminancia($a);
        $lb = self::luminancia($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }
}