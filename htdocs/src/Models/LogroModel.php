
<?php

require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/ValidadorDatos.php';

class LogroModel
{
    private PDO $conn;

    public function __construct(?PDO $conn = null)
    {
        $this->conn = $conn ?? (new Database())->connect();
    }

    public function obtenerTodos(bool $soloActivos = false): array
    {
        $sql = 'SELECT * FROM logros';

        if ($soloActivos) {
            $sql .= " WHERE estado = 'Activo'";
        }

        $sql .= ' ORDER BY id_logro';

        return $this->conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPorId(int $idLogro): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT * FROM logros WHERE id_logro = :id_logro'
        );

        $stmt->execute(['id_logro' => $idLogro]);
        $logro = $stmt->fetch(PDO::FETCH_ASSOC);

        return $logro === false ? null : $logro;
    }

    public function obtenerPorUsuario(int $idUsuario): array
    {
        $sql = 'SELECT l.*, ul.fecha_obtenido
                FROM usuario_logros ul
                INNER JOIN logros l ON l.id_logro = ul.id_logro
                WHERE ul.id_usuario = :id_usuario
                ORDER BY ul.fecha_obtenido DESC, l.id_logro';

        $stmt = $this->conn->prepare($sql);
        $stmt->execute(['id_usuario' => $idUsuario]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function crear(array $datos): int
    {
        $nombre = ValidadorDatos::texto(
            $datos['nombre'] ?? null,
            'nombre'
        );

        $descripcion = ValidadorDatos::texto(
            $datos['descripcion'] ?? null,
            'descripcion',
            true
        );

        $icono = ValidadorDatos::texto(
            $datos['icono'] ?? null,
            'icono',
            true
        );

        $tipo = ValidadorDatos::texto(
            $datos['tipo'] ?? null,
            'tipo',
            true
        );

        $condicion = ValidadorDatos::texto(
            $datos['condicion'] ?? null,
            'condicion',
            true
        );

        $imagen = ValidadorDatos::texto(
            $datos['imagen'] ?? null,
            'imagen',
            true
        );

        $enlace = ValidadorDatos::texto(
            $datos['enlace'] ?? null,
            'enlace',
            true
        );

        $estado = ValidadorDatos::estado(
            $datos['estado'] ?? 'Activo'
        );

        $sql = 'INSERT INTO logros
                (nombre, descripcion, icono, tipo, condicion, estado, imagen, enlace)
                VALUES
                (:nombre, :descripcion, :icono, :tipo, :condicion, :estado, :imagen, :enlace)';

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'icono' => $icono,
            'tipo' => $tipo,
            'condicion' => $condicion,
            'estado' => $estado,
            'imagen' => $imagen,
            'enlace' => $enlace,
        ]);

        return (int) $this->conn->lastInsertId();
    }

    public function actualizar(int $idLogro, array $datos): bool
    {
        if ($idLogro < 1) {
            throw new InvalidArgumentException(
                'El id del logro debe ser mayor que cero.'
            );
        }

        $permitidos = [
            'nombre',
            'descripcion',
            'icono',
            'tipo',
            'condicion',
            'estado',
            'imagen',
            'enlace'
        ];

        $campos = array_intersect_key(
            $datos,
            array_flip($permitidos)
        );

        if ($campos === []) {
            throw new InvalidArgumentException(
                'No se enviaron campos válidos para actualizar.'
            );
        }

        $sets = [];
        $parametros = ['id_logro' => $idLogro];

        foreach ($campos as $campo => $valor) {
            if ($campo === 'estado') {
                $parametros[$campo] = ValidadorDatos::estado($valor);
            } elseif ($campo === 'nombre') {
                $parametros[$campo] = ValidadorDatos::texto(
                    $valor,
                    $campo
                );
            } else {
                $parametros[$campo] = ValidadorDatos::texto(
                    $valor,
                    $campo,
                    true
                );
            }

            $sets[] = $campo . ' = :' . $campo;
        }

        $sql = 'UPDATE logros SET ' . implode(', ', $sets) .
               ' WHERE id_logro = :id_logro';

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($parametros);

        return $stmt->rowCount() > 0;
    }

    public function cambiarEstado(int $idLogro, string $estado): bool
    {
        return $this->actualizar($idLogro, ['estado' => $estado]);
    }

    public function eliminar(int $idLogro): bool
    {
        $stmt = $this->conn->prepare(
            'DELETE FROM logros WHERE id_logro = :id_logro'
        );

        $stmt->execute(['id_logro' => $idLogro]);

        return $stmt->rowCount() > 0;
    }

    public function otorgarAUsuario(
        int $idUsuario,
        int $idLogro
    ): bool {
        if ($idUsuario < 1 || $idLogro < 1) {
            throw new InvalidArgumentException(
                'Los ids de usuario y logro deben ser mayores que cero.'
            );
        }

        $sql = 'INSERT INTO usuario_logros (id_usuario, id_logro)
                SELECT :id_usuario, l.id_logro
                FROM logros l
                WHERE l.id_logro = :id_logro
                ON DUPLICATE KEY UPDATE
                id_usuario_logro = id_usuario_logro';

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            'id_usuario' => $idUsuario,
            'id_logro' => $idLogro,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function tieneLogro(int $idUsuario, int $idLogro): bool
    {
        $sql = 'SELECT 1
                FROM usuario_logros
                WHERE id_usuario = :id_usuario
                AND id_logro = :id_logro
                LIMIT 1';

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            'id_usuario' => $idUsuario,
            'id_logro' => $idLogro,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    public function contarPorUsuario(int $idUsuario): int
    {
        $stmt = $this->conn->prepare(
            'SELECT COUNT(*)
             FROM usuario_logros
             WHERE id_usuario = :id_usuario'
        );

        $stmt->execute(['id_usuario' => $idUsuario]);

        return (int) $stmt->fetchColumn();
    }
}
