
<?php

require_once __DIR__ . '/../Models/LogroModel.php';

class LogroController
{
    private LogroModel $modelo;

    public function __construct(?LogroModel $modelo = null)
    {
        $this->modelo = $modelo ?? new LogroModel();
    }

    public function listar(bool $soloActivos = false): array
    {
        return $this->modelo->obtenerTodos($soloActivos);
    }

    public function obtenerPorId(int $idLogro): ?array
    {
        return $this->modelo->obtenerPorId($idLogro);
    }

    public function listarPorUsuario(int $idUsuario): array
    {
        return $this->modelo->obtenerPorUsuario($idUsuario);
    }

    public function crear(array $datos): int
    {
        return $this->modelo->crear($datos);
    }

    public function actualizar(int $idLogro, array $datos): bool
    {
        return $this->modelo->actualizar($idLogro, $datos);
    }

    public function cambiarEstado(int $idLogro, string $estado): bool
    {
        return $this->modelo->cambiarEstado($idLogro, $estado);
    }

    public function eliminar(int $idLogro): bool
    {
        $logro = $this->modelo->obtenerPorId($idLogro);

        if ($logro === null) {
            return false;
        }

        $eliminado = $this->modelo->eliminar($idLogro);

        if ($eliminado) {
            $this->eliminarImagen($logro['imagen'] ?? null);
        }

        return $eliminado;
    }

    public function otorgarAUsuario(int $idUsuario, int $idLogro): bool
    {
        return $this->modelo->otorgarAUsuario($idUsuario, $idLogro);
    }

    // Guarda la imagen y devuelve su ruta relativa.
    public function subirImagen(array $archivo): ?string
    {
        if (
            !isset($archivo['error']) ||
            $archivo['error'] === UPLOAD_ERR_NO_FILE
        ) {
            return null;
        }

        if ($archivo['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('No se pudo recibir la imagen.');
        }

        if (!is_uploaded_file($archivo['tmp_name'])) {
            throw new RuntimeException('El archivo recibido no es válido.');
        }

        if ($archivo['size'] > 3 * 1024 * 1024) {
            throw new RuntimeException('La imagen no debe superar los 3 MB.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($archivo['tmp_name']);

        $permitidos = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

        if (!isset($permitidos[$mime])) {
            throw new RuntimeException(
                'Solo se permiten imágenes JPG, PNG o WEBP.'
            );
        }

        $directorio = dirname(__DIR__, 2) . '/uploads/logros';

        if (
            !is_dir($directorio) &&
            !mkdir($directorio, 0755, true) &&
            !is_dir($directorio)
        ) {
            throw new RuntimeException(
                'No se pudo crear la carpeta de imágenes.'
            );
        }

        $nombre = bin2hex(random_bytes(16)) .
                  '.' . $permitidos[$mime];

        $destino = $directorio . '/' . $nombre;

        if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
            throw new RuntimeException(
                'No se pudo guardar la imagen en el servidor.'
            );
        }

        return 'uploads/logros/' . $nombre;
    }

    // Elimina solamente imágenes almacenadas en la carpeta de logros.
    public function eliminarImagen(?string $ruta): void
    {
        if (
            !$ruta ||
            !str_starts_with($ruta, 'uploads/logros/')
        ) {
            return;
        }

        $base = realpath(dirname(__DIR__, 2) . '/uploads/logros');

        if ($base === false) {
            return;
        }

        $archivo = realpath(dirname(__DIR__, 2) . '/' . $ruta);

        if (
            $archivo !== false &&
            str_starts_with($archivo, $base . DIRECTORY_SEPARATOR) &&
            is_file($archivo)
        ) {
            unlink($archivo);
        }
    }
}
