<?php

require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/ValidadorDatos.php';
require_once __DIR__ . '/../Support/ImagenSubida.php';

class CursoModel
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? (new Database())->connect();
    }

    public function obtenerTodos(bool $soloActivos = false): array
    {
        $sql = "SELECT c.*,
                       (SELECT COUNT(*)
                        FROM modulos m
                        WHERE m.id_curso = c.id_curso) AS total_modulos
                FROM cursos c";

        if ($soloActivos) {
            $sql .= " WHERE c.estado = 'Activo'";
        }

        $sql .= " ORDER BY c.nombre ASC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPorId(int $idCurso): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM cursos WHERE id_curso = ?"
        );
        $stmt->execute([$idCurso]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function crear(array $datos): int
    {
        $nombre = $this->validarNombre($datos['nombre'] ?? '');
        $descripcion = ValidadorDatos::texto(
            $datos['descripcion'] ?? null,
            'La descripción',
            true
        );

        if ($this->nombreRepetido($nombre)) {
            throw new InvalidArgumentException('Ya existe un curso con ese nombre.');
        }

        $imagen = $this->normalizarImagen($datos['imagen'] ?? null);

        $stmt = $this->db->prepare(
            "INSERT INTO cursos (nombre, descripcion, imagen)
             VALUES (?, ?, ?)"
        );
        $stmt->execute([$nombre, $descripcion, $imagen]);

        return (int) $this->db->lastInsertId();
    }

    public function actualizar(int $idCurso, array $datos): bool
    {
        if (!$this->obtenerPorId($idCurso)) {
            throw new InvalidArgumentException('El curso no existe.');
        }

        $nombre = $this->validarNombre($datos['nombre'] ?? '');
        $descripcion = ValidadorDatos::texto(
            $datos['descripcion'] ?? null,
            'La descripción',
            true
        );

        if ($this->nombreRepetido($nombre, $idCurso)) {
            throw new InvalidArgumentException('Ya existe otro curso con ese nombre.');
        }

        $campos = 'nombre = ?, descripcion = ?';
        $parametros = [$nombre, $descripcion];

        // La imagen solo se toca si el formulario la envía (nueva o quitada);
        // así otras llamadas a actualizar() no borran la imagen del curso.
        if (array_key_exists('imagen', $datos)) {
            $campos .= ', imagen = ?';
            $parametros[] = $this->normalizarImagen($datos['imagen']);
        }

        $parametros[] = $idCurso;

        $stmt = $this->db->prepare(
            "UPDATE cursos SET $campos WHERE id_curso = ?"
        );

        return $stmt->execute($parametros);
    }

    public function cambiarEstado(int $idCurso, string $estado): bool
    {
        if (!$this->obtenerPorId($idCurso)) {
            throw new InvalidArgumentException('El curso no existe.');
        }

        $estado = ValidadorDatos::estado($estado);

        $stmt = $this->db->prepare(
            "UPDATE cursos SET estado = ? WHERE id_curso = ?"
        );

        return $stmt->execute([$estado, $idCurso]);
    }

    private function normalizarImagen(mixed $imagen): ?string
    {
        if ($imagen === null || trim((string) $imagen) === '') {
            return null;
        }

        $imagen = trim((string) $imagen);

        if (!ImagenSubida::nombreValido($imagen)) {
            throw new InvalidArgumentException('La imagen del curso no es válida.');
        }

        return $imagen;
    }

    private function validarNombre($valor): string
    {
        $nombre = ValidadorDatos::texto($valor, 'El nombre');

        if (mb_strlen($nombre, 'UTF-8') > 100) {
            throw new InvalidArgumentException(
                'El nombre no puede pasar de 100 caracteres.'
            );
        }

        return $nombre;
    }

    private function nombreRepetido(string $nombre, int $idIgnorar = 0): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1
             FROM cursos
             WHERE nombre = ? AND id_curso <> ?
             LIMIT 1"
        );
        $stmt->execute([$nombre, $idIgnorar]);

        return (bool) $stmt->fetchColumn();
    }
}
