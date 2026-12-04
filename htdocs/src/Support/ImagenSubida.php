<?php

declare(strict_types=1);

/**
 * Subida, validación y borrado de imágenes de cursos, módulos y temas.
 *
 * Las imágenes se guardan en public/assets/img/<carpeta>/ con un nombre
 * aleatorio de 32 caracteres hexadecimales; en la base de datos solo se
 * almacena ese nombre de archivo (igual que en las imágenes de preguntas).
 */
final class ImagenSubida
{
    public const MAX_BYTES = 5 * 1024 * 1024; // 5 MB

    private const CARPETAS = ['cursos', 'modulos', 'temas', 'rangos'];

    private const TIPOS = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ];

    private const PATRON_NOMBRE = '/^[a-f0-9]{32}\.(jpg|jpeg|png|gif|webp)$/';

    /** ¿El valor es un nombre de archivo generado por esta clase? */
    public static function nombreValido(?string $nombre): bool
    {
        return $nombre !== null && preg_match(self::PATRON_NOMBRE, $nombre) === 1;
    }

    /**
     * Procesa el archivo enviado en $_FILES[$campo].
     *
     * @return string|null Nombre guardado, o null si no se envió ningún archivo.
     * @throws InvalidArgumentException Si el archivo no es válido.
     * @throws RuntimeException Si no se pudo guardar en el servidor.
     */
    public static function procesar(string $campo, string $carpeta, string $etiqueta = 'La imagen'): ?string
    {
        $archivo = $_FILES[$campo] ?? null;

        if (!is_array($archivo) || !isset($archivo['error']) || is_array($archivo['error'])) {
            return null;
        }

        if ($archivo['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if ($archivo['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException(
                $etiqueta . ' no se pudo recibir. Inténtalo de nuevo (máximo 5 MB).'
            );
        }

        $temporal = (string) ($archivo['tmp_name'] ?? '');

        if ($temporal === '' || !is_uploaded_file($temporal)) {
            throw new InvalidArgumentException('La carga del archivo no es válida.');
        }

        $extension = strtolower(pathinfo((string) ($archivo['name'] ?? ''), PATHINFO_EXTENSION));
        $tamano = (int) filesize($temporal);
        $info = @getimagesize($temporal);

        if (
            $tamano < 1
            || $tamano > self::MAX_BYTES
            || !isset(self::TIPOS[$extension])
            || $info === false
            || ($info['mime'] ?? '') !== self::TIPOS[$extension]
        ) {
            throw new InvalidArgumentException(
                $etiqueta . ' debe ser JPG, PNG, GIF o WebP y no superar 5 MB.'
            );
        }

        $directorio = self::directorio($carpeta);

        if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
            throw new RuntimeException('No se pudo crear la carpeta de imágenes.');
        }

        if (!is_writable($directorio)) {
            throw new RuntimeException('La carpeta de imágenes no tiene permisos de escritura.');
        }

        $nombre = bin2hex(random_bytes(16)) . '.' . $extension;

        if (!move_uploaded_file($temporal, $directorio . $nombre)) {
            throw new RuntimeException('No se pudo guardar la imagen.');
        }

        return $nombre;
    }

    /** Borra del disco una imagen guardada (ignora nombres no válidos). */
    public static function eliminar(?string $nombre, string $carpeta): void
    {
        if (!self::nombreValido($nombre)) {
            return;
        }

        $ruta = self::directorio($carpeta) . $nombre;

        if (is_file($ruta)) {
            @unlink($ruta);
        }
    }

    /** Ruta pública relativa a pages/<rol>/ para usar en un atributo src. */
    public static function url(?string $nombre, string $carpeta): ?string
    {
        if (!self::nombreValido($nombre) || !in_array($carpeta, self::CARPETAS, true)) {
            return null;
        }

        return '../../public/assets/img/' . $carpeta . '/' . $nombre;
    }

    private static function directorio(string $carpeta): string
    {
        if (!in_array($carpeta, self::CARPETAS, true)) {
            throw new InvalidArgumentException('Carpeta de imágenes no válida.');
        }

        return __DIR__ . '/../../public/assets/img/' . $carpeta . '/';
    }
}
