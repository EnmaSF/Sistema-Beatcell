<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/database/database.php';
require_once __DIR__ . '/../Services/ProgresoService.php';

class ProgresoController
{
    private PDO $db;
    private ProgresoService $servicio;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? (new Database())->connect();
        $this->servicio = new ProgresoService($this->db);
    }

    public function obtenerPorUsuario(int $idUsuario): array
    {
        return $this->servicio->obtenerProgresoEstudiante($idUsuario);
    }

    public function actualizarTrasIntentoFinalizado(int $idUsuario, int $idActividad): void
    {
        $this->servicio->actualizarTrasIntentoFinalizado($idUsuario, $idActividad);
    }

    public function mostrar(int $idUsuario): void
    {
        $cursos = $this->obtenerPorUsuario($idUsuario);
        $promedioResultados = null;
        $totalResultados = 0;
        $resultadosRecientes = [];

        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS total, AVG(porcentaje) AS promedio
             FROM resultados
             WHERE id_usuario = ?'
        );
        $stmt->execute([$idUsuario]);
        $resumen = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $totalResultados = (int) ($resumen['total'] ?? 0);
        if ($totalResultados > 0) {
            $promedioResultados = (float) ($resumen['promedio'] ?? 0);
        }

        $stmt = $this->db->prepare(
            "SELECT r.id_resultado, r.puntaje_obtenido, r.puntaje_total,
                    r.porcentaje, r.estado, r.fecha,
                    a.titulo AS actividad, c.nombre AS curso
             FROM resultados r
             INNER JOIN actividades a ON a.id_actividad = r.id_actividad
             INNER JOIN temas t ON t.id_tema = a.id_tema
             INNER JOIN modulos m ON m.id_modulo = t.id_modulo
             INNER JOIN cursos c ON c.id_curso = m.id_curso
             WHERE r.id_usuario = ?
             ORDER BY r.fecha DESC, r.id_resultado DESC
             LIMIT 5"
        );
        $stmt->execute([$idUsuario]);
        $resultadosRecientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        require dirname(__DIR__, 2) . '/pages/estudiante/progreso_vista.php';
    }
}
