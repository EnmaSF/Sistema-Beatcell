<?php
declare(strict_types=1);

/**
 * Interpreta el video de un módulo (archivo subido o enlace) y decide cómo mostrarlo.
 *
 * Solo se incrustan (iframe) proveedores conocidos y con el identificador validado:
 * YouTube, Vimeo y Google Drive. Un enlace directo a .mp4/.webm/.ogg se reproduce con
 * <video>. Cualquier otro enlace se muestra como un vínculo normal.
 */
final class VideoEnlace
{
    public const NINGUNO = 'ninguno';
    public const LOCAL = 'local';          // archivo MP4 subido a public/uploads/videos
    public const YOUTUBE = 'youtube';
    public const VIMEO = 'vimeo';
    public const DRIVE = 'drive';
    public const DIRECTO = 'directo';      // URL que termina en .mp4, .webm u .ogg
    public const ENLACE = 'enlace';        // cualquier otra URL

    /**
     * @return array{tipo: string, src: string, url: string}
     *   src: dirección para <video> o <iframe>; url: enlace original (vacío si es archivo local).
     */
    public static function analizar(?string $valor): array
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return ['tipo' => self::NINGUNO, 'src' => '', 'url' => ''];
        }

        if (preg_match('#^public/uploads/videos/[a-f0-9]{32}\.mp4$#', $valor) === 1) {
            return ['tipo' => self::LOCAL, 'src' => $valor, 'url' => ''];
        }

        if (!self::esUrlHttp($valor)) {
            return ['tipo' => self::NINGUNO, 'src' => '', 'url' => ''];
        }

        $partes = parse_url($valor);
        $host = strtolower((string) ($partes['host'] ?? ''));
        $host = preg_replace('#^(www|m)\.#', '', $host) ?? $host;
        $ruta = (string) ($partes['path'] ?? '');
        parse_str((string) ($partes['query'] ?? ''), $consulta);

        // YouTube
        $idYoutube = null;
        if (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            $v = $consulta['v'] ?? null;
            if ($ruta === '/watch' && is_string($v) && preg_match('#^[A-Za-z0-9_-]{11}$#', $v) === 1) {
                $idYoutube = $v;
            } elseif (preg_match('#^/(?:embed|shorts|live|v)/([A-Za-z0-9_-]{11})(?:/|$)#', $ruta, $m) === 1) {
                $idYoutube = $m[1];
            }
        } elseif ($host === 'youtu.be' && preg_match('#^/([A-Za-z0-9_-]{11})(?:/|$)#', $ruta, $m) === 1) {
            $idYoutube = $m[1];
        }
        if ($idYoutube !== null) {
            return [
                'tipo' => self::YOUTUBE,
                'src' => 'https://www.youtube-nocookie.com/embed/' . $idYoutube,
                'url' => $valor,
            ];
        }

        // Vimeo (también enlaces privados con código: vimeo.com/ID/CODIGO)
        if (
            in_array($host, ['vimeo.com', 'player.vimeo.com'], true)
            && preg_match('#^/(?:video/)?(\d{6,12})(?:/([a-f0-9]{8,}))?/?$#', $ruta, $m) === 1
        ) {
            $codigo = $m[2] ?? ($consulta['h'] ?? '');
            $sufijo = (is_string($codigo) && preg_match('#^[a-f0-9]{8,}$#', $codigo) === 1) ? '?h=' . $codigo : '';
            return [
                'tipo' => self::VIMEO,
                'src' => 'https://player.vimeo.com/video/' . $m[1] . $sufijo,
                'url' => $valor,
            ];
        }

        // Google Drive (el archivo debe compartirse como "cualquiera con el enlace")
        if (
            $host === 'drive.google.com'
            && preg_match('#^/file/d/([A-Za-z0-9_-]{10,})(?:/|$)#', $ruta, $m) === 1
        ) {
            return [
                'tipo' => self::DRIVE,
                'src' => 'https://drive.google.com/file/d/' . $m[1] . '/preview',
                'url' => $valor,
            ];
        }

        // Archivo de video directo
        if (preg_match('#\.(?:mp4|webm|ogg)$#i', $ruta) === 1) {
            return ['tipo' => self::DIRECTO, 'src' => $valor, 'url' => $valor];
        }

        return ['tipo' => self::ENLACE, 'src' => '', 'url' => $valor];
    }

    /** true si es una URL http(s) bien formada y de longitud razonable. */
    public static function esUrlHttp(string $valor): bool
    {
        return strlen($valor) <= 2048
            && filter_var($valor, FILTER_VALIDATE_URL) !== false
            && preg_match('#^https?://#i', $valor) === 1;
    }
}
