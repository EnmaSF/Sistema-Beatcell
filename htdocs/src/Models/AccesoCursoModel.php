<?php

declare(strict_types=1);

require_once __DIR__ . '/../../database/database.php';

/** Administración del acceso individual de los estudiantes a los cursos. */
final class AccesoCursoModel
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? (new Database ())->connect();
    }

    public function cursos(): array
    {
        return $this->db->query(
            'SELECT id_curso, nombre FROM cursos ORDER BY nombre ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{0: array, 1: int} Filas de la página y total de coincidencias. */
    public function estudiantes(string $busqueda, int $limite, int $desplazamiento): array
    {
        $where = "u.rol = 'Estudiante'";
        $params = [];

        if ($busqueda !== '') {
            $where .= ' AND (u.nombres LIKE ? OR u.apellidos LIKE ? OR u.correo LIKE ? OR u.dni LIKE ? OR u.codigo LIKE ?)';
            $params = array_fill(0, 5, '%' . $busqueda . '%');
        }

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM usuarios u WHERE $where");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $limite = max(1, $limite);
        $desplazamiento = max(0, $desplazamiento);

        $stmt = $this->db->prepare(
            "SELECT u.id_usuario, u.codigo, u.dni, u.nombres, u.apellidos, u.correo, u.estado
             FROM usuarios u
             WHERE $where
             ORDER BY u.apellidos ASC, u.nombres ASC
             LIMIT $limite OFFSET $desplazamiento"
        );
        $stmt->execute($params);

        return [$stmt->fetchAll(PDO::FETCH_ASSOC), $total];
    }

    /** @return array<int, array<int, bool>> id_usuario => [id_curso => true] */
    public function bloqueosCursosDe(array $idsUsuario): array
    {
        $mapa = [];
        $idsUsuario = array_values(array_filter(array_map('intval', $idsUsuario)));
        if ($idsUsuario === []) {
            return [];
        }

        $marcas = implode(',', array_fill(0, count($idsUsuario), '?'));
        $stmt = $this->db->prepare(
            "SELECT id_usuario, id_curso FROM bloqueos_acceso
             WHERE id_curso IS NOT NULL AND id_usuario IN ($marcas)"
        );
        $stmt->execute($idsUsuario);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $u = (int) $fila['id_usuario'];
            $mapa[$u][(int) $fila['id_curso']] = true;
        }

        return $mapa;
    }

    /** Guarda en una sola operación los estados modificados para los cursos de un alumno. */
    public function guardarBloqueosCursos(int $idUsuario, array $estados, int $idAdministrador): void
    {
        $this->exigirEstudiante($idUsuario);
        if ($estados === []) {
            return;
        }

        $estadosValidados = [];
        foreach ($estados as $idCurso => $bloqueado) {
            if ((!is_int($idCurso) && !is_string($idCurso))
                || !ctype_digit((string) $idCurso)
                || !is_scalar($bloqueado)) {
                throw new InvalidArgumentException('El estado de uno de los cursos no es válido.');
            }
            $idCurso = (int) $idCurso;
            $bloqueado = (string) $bloqueado;
            if ($idCurso <= 0 || !in_array($bloqueado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado de uno de los cursos no es válido.');
            }
            $this->exigirCurso($idCurso);
            $estadosValidados[$idCurso] = $bloqueado === '1';
        }

        $transaccionExistente = $this->db->inTransaction();
        if (!$transaccionExistente) {
            $this->db->beginTransaction();
        }

        try {
            $stmtActuales = $this->db->prepare(
                'SELECT id_curso FROM bloqueos_acceso WHERE id_usuario = ? AND id_curso IS NOT NULL'
            );
            $stmtActuales->execute([$idUsuario]);
            $bloqueadosActuales = array_fill_keys(
                array_map('intval', $stmtActuales->fetchAll(PDO::FETCH_COLUMN)),
                true
            );

            $stmtBloquear = $this->db->prepare(
                'INSERT INTO bloqueos_acceso (id_usuario, id_curso, bloqueado_por) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE bloqueado_por = VALUES(bloqueado_por)'
            );
            $stmtDesbloquear = $this->db->prepare(
                'DELETE FROM bloqueos_acceso WHERE id_usuario = ? AND id_curso = ?'
            );

            foreach ($estadosValidados as $idCurso => $bloqueado) {
                $yaBloqueado = isset($bloqueadosActuales[$idCurso]);
                if ($bloqueado && !$yaBloqueado) {
                    if (!$stmtBloquear->execute([$idUsuario, $idCurso, $idAdministrador])) {
                        throw new RuntimeException('No se pudo bloquear uno de los cursos.');
                    }
                } elseif (!$bloqueado && $yaBloqueado) {
                    if (!$stmtDesbloquear->execute([$idUsuario, $idCurso])) {
                        throw new RuntimeException('No se pudo desbloquear uno de los cursos.');
                    }
                }
            }

            if (!$transaccionExistente) {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if (!$transaccionExistente && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Bloquea todos los cursos existentes para un estudiante (por ejemplo, al crearlo).
     * Los bloqueos que ya tenía se conservan; no se duplican filas.
     */
    public function bloquearTodosLosCursos(int $idUsuario, ?int $bloqueadoPor = null): void
    {
        $this->exigirEstudiante($idUsuario);

        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO bloqueos_acceso (id_usuario, id_curso, bloqueado_por)
             SELECT ?, c.id_curso, ? FROM cursos c'
        );
        $stmt->execute([$idUsuario, $bloqueadoPor]);
    }

    private function exigirCurso(int $idCurso): void
    {
        $stmt = $this->db->prepare('SELECT 1 FROM cursos WHERE id_curso = ?');
        $stmt->execute([$idCurso]);
        if (!$stmt->fetchColumn()) {
            throw new InvalidArgumentException('El curso no existe.');
        }
    }

    private function exigirEstudiante(int $idUsuario): void
    {
        $stmt = $this->db->prepare("SELECT 1 FROM usuarios WHERE id_usuario = ? AND rol = 'Estudiante'");
        $stmt->execute([$idUsuario]);
        if (!$stmt->fetchColumn()) {
            throw new InvalidArgumentException('El estudiante no existe.');
        }
    }
}