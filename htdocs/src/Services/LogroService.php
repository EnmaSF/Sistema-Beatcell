<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/LogroModel.php';

/**
 * Otorga automáticamente los logros activos que el estudiante ya cumple.
 *
 * Lee la definición de cada logro de la tabla `logros` (columnas `tipo` y `condicion`),
 * por lo que un logro nuevo con el mismo formato funciona sin tocar código:
 *   tipo "Actividad" · condición "Completar N actividad(es)"
 *   tipo "Puntaje"   · condición "Obtener N%"
 *   tipo "Curso"     · condición "Completar N curso(s)"   (curso con TODAS sus actividades aprobadas)
 *
 * Es seguro llamarlo varias veces: `usuario_logros` tiene clave única y nunca duplica.
 */
class LogroService
{
    private PDO $db;
    private LogroModel $logros;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->logros = new LogroModel($db);
    }

    /**
     * @return string[] Nombres de los logros que se otorgaron en esta evaluación.
     */
    public function evaluarPendientes(int $idUsuario): array
    {
        $stmt = $this->db->prepare(
            "SELECT l.id_logro, l.nombre, l.tipo, l.condicion
             FROM logros l
             WHERE l.estado = 'Activo'
               AND NOT EXISTS (
                   SELECT 1 FROM usuario_logros ul
                   WHERE ul.id_usuario = ? AND ul.id_logro = l.id_logro
               )
             ORDER BY l.id_logro ASC"
        );
        $stmt->execute([$idUsuario]);

        $nuevos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $logro) {
            if (
                $this->cumple($idUsuario, (string) $logro['tipo'], (string) $logro['condicion'])
                && $this->logros->otorgarAUsuario($idUsuario, (int) $logro['id_logro'])
            ) {
                $nuevos[] = (string) $logro['nombre'];
            }
        }

        return $nuevos;
    }

    private function cumple(int $idUsuario, string $tipo, string $condicion): bool
    {
        $tipo = mb_strtolower(trim($tipo), 'UTF-8');
        if (in_array($tipo, ['actividades'], true)) {
            $tipo = 'actividad';
        } elseif (in_array($tipo, ['puntajes'], true)) {
            $tipo = 'puntaje';
        } elseif (in_array($tipo, ['puntuaciones'], true)) {
            $tipo = 'puntuación';
        } elseif (in_array($tipo, ['cursos'], true)) {
            $tipo = 'curso';
        }
        $condicion = mb_strtolower(trim($condicion), 'UTF-8');

        switch ($tipo) {
            case 'actividad':
                if (preg_match('/(\d+)\s*actividad/u', $condicion, $m) !== 1) {
                    return false;
                }
                return $this->contar(
                    'SELECT COUNT(DISTINCT id_actividad) FROM resultados WHERE id_usuario = ?',
                    [$idUsuario]
                ) >= (int) $m[1];

            case 'puntaje':
            case 'puntuacion':
            case 'puntuación':
            case 'porcentaje':
                if (preg_match('/(\d+(?:[.,]\d+)?)\s*%/u', $condicion, $m) !== 1) {
                    return false;
                }
                $minimo = (float) str_replace(',', '.', $m[1]);
                return $this->contar(
                    'SELECT COUNT(*) FROM resultados WHERE id_usuario = ? AND porcentaje >= ?',
                    [$idUsuario, $minimo]
                ) > 0;

            case 'curso':
                if (preg_match('/(\d+)\s*curso/u', $condicion, $m) !== 1) {
                    return false;
                }
                return $this->cursosAprobados($idUsuario) >= (int) $m[1];

            default:
                return false;
        }
    }

    /** Cursos activos cuyas actividades activas están TODAS aprobadas por el estudiante. */
    private function cursosAprobados(int $idUsuario): int
    {
        return $this->contar(
            "SELECT COUNT(*) FROM (
                 SELECT c.id_curso
                 FROM cursos c
                 INNER JOIN modulos m ON m.id_curso = c.id_curso AND m.estado = 'Activo'
                 INNER JOIN temas t ON t.id_modulo = m.id_modulo AND t.estado = 'Activo'
                 INNER JOIN actividades a ON a.id_tema = t.id_tema AND a.estado = 'Activo'
                 LEFT JOIN resultados r
                        ON r.id_actividad = a.id_actividad
                       AND r.id_usuario = ?
                       AND r.estado = 'Aprobado'
                 WHERE c.estado = 'Activo'
                 GROUP BY c.id_curso
                 HAVING COUNT(DISTINCT a.id_actividad) > 0
                    AND COUNT(DISTINCT a.id_actividad) = COUNT(DISTINCT r.id_actividad)
             ) AS cursos_completos",
            [$idUsuario]
        );
    }

    private function contar(string $sql, array $parametros): int
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($parametros);

        return (int) $stmt->fetchColumn();
    }
}
