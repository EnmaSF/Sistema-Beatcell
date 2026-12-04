<?php

declare(strict_types=1);

require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../Support/ImagenSubida.php';

/**
 * Rangos que se otorgan según los puntos conseguidos en las actividades.
 * El rango de cada estudiante no se guarda: se calcula con RangoService.
 */
class RangoModel
{
    private PDO $conn;

    public function __construct(?PDO $conn = null)
    {
        $this->conn = $conn ?? (new Database())->connect();
    }

    /** Rangos ordenados de menor a mayor puntos mínimos. */
    public function listar(bool $soloActivos = false): array
    {
        $sql = 'SELECT id_rango, nombre, puntos_minimos, color, imagen, estado FROM rangos';

        if ($soloActivos) {
            $sql .= " WHERE estado = 'Activo'";
        }

        return $this->conn->query($sql . ' ORDER BY puntos_minimos ASC, id_rango ASC')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPorId(int $idRango): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT id_rango, nombre, puntos_minimos, color, imagen, estado FROM rangos WHERE id_rango = ? LIMIT 1'
        );
        $stmt->execute([$idRango]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        return $fila ?: null;
    }

    public function crear(array $datos): int
    {
        [$nombre, $puntos, $color] = $this->validar($datos, null);
        $imagen = $this->normalizarImagen($datos['imagen'] ?? null);

        $stmt = $this->conn->prepare(
            "INSERT INTO rangos (nombre, puntos_minimos, color, imagen, estado) VALUES (?, ?, ?, ?, 'Activo')"
        );
        $stmt->execute([$nombre, $puntos, $color, $imagen]);

        return (int) $this->conn->lastInsertId();
    }

    public function actualizar(int $idRango, array $datos): bool
    {
        if ($this->obtenerPorId($idRango) === null) {
            throw new InvalidArgumentException('El rango no existe.');
        }

        [$nombre, $puntos, $color] = $this->validar($datos, $idRango);

        $campos = 'nombre = ?, puntos_minimos = ?, color = ?';
        $parametros = [$nombre, $puntos, $color];

        // La imagen solo se toca si el formulario la envía (nueva o quitada).
        if (array_key_exists('imagen', $datos)) {
            $campos .= ', imagen = ?';
            $parametros[] = $this->normalizarImagen($datos['imagen']);
        }

        $parametros[] = $idRango;

        return $this->conn->prepare("UPDATE rangos SET $campos WHERE id_rango = ?")->execute($parametros);
    }

    public function cambiarEstado(int $idRango, string $estado): bool
    {
        if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
            throw new InvalidArgumentException('El estado no es válido.');
        }

        return $this->conn->prepare('UPDATE rangos SET estado = ? WHERE id_rango = ?')->execute([$estado, $idRango]);
    }

    public function eliminar(int $idRango): bool
    {
        return $this->conn->prepare('DELETE FROM rangos WHERE id_rango = ?')->execute([$idRango]);
    }

    /**
     * Valida nombre, puntos mínimos y color, y comprueba que no se repitan.
     *
     * @return array{0: string, 1: int, 2: string} nombre, puntos mínimos (entero) y color (#RRGGBB)
     */
    private function validar(array $datos, ?int $idActual): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));

        if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 50) {
            throw new InvalidArgumentException('El nombre del rango es obligatorio y puede tener hasta 50 caracteres.');
        }

        $bruto = trim((string) ($datos['puntos_minimos'] ?? ''));

        if (preg_match('/^\d{1,7}$/', $bruto) !== 1) {
            throw new InvalidArgumentException('Los puntos mínimos deben ser un número entero igual o mayor que 0.');
        }

        $puntos = (int) $bruto;

        $color = strtoupper(trim((string) ($datos['color'] ?? '')));

        if (preg_match('/^#[0-9A-F]{6}$/', $color) !== 1) {
            throw new InvalidArgumentException('El color debe tener el formato #RRGGBB.');
        }

        $stmt = $this->conn->prepare(
            'SELECT nombre, puntos_minimos FROM rangos WHERE (LOWER(nombre) = LOWER(?) OR puntos_minimos = ?) AND id_rango <> ? LIMIT 1'
        );
        $stmt->execute([$nombre, $puntos, $idActual ?? 0]);
        $repetido = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($repetido) {
            if (mb_strtolower((string) $repetido['nombre'], 'UTF-8') === mb_strtolower($nombre, 'UTF-8')) {
                throw new InvalidArgumentException('Ya existe un rango con ese nombre.');
            }

            throw new InvalidArgumentException(
                'Ya existe el rango "' . $repetido['nombre'] . '" que empieza en esos mismos puntos.'
            );
        }

        return [$nombre, $puntos, $color];
    }

    private function normalizarImagen(mixed $imagen): ?string
    {
        if ($imagen === null || trim((string) $imagen) === '') {
            return null;
        }

        $imagen = trim((string) $imagen);

        if (!ImagenSubida::nombreValido($imagen)) {
            throw new InvalidArgumentException('La imagen del rango no es válida.');
        }

        return $imagen;
    }
}