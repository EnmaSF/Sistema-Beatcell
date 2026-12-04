<?php

declare(strict_types=1);

/**
 * Calcula el rango de un estudiante a partir de sus PUNTOS.
 *
 * Puntos = suma del mejor puntaje obtenido en cada actividad (tabla resultados). Repetir una actividad
 * solo suma si se mejora el puntaje. El rango es el más alto cuyos puntos mínimos ya se alcanzaron.
 */
final class RangoService
{
    public function __construct(private PDO $db)
    {
    }

    /** Rangos activos de menor a mayor puntos mínimos. */
    public function listarActivos(): array
    {
        return $this->db->query(
            "SELECT id_rango, nombre, puntos_minimos, color, imagen, estado
             FROM rangos
             WHERE estado = 'Activo'
             ORDER BY puntos_minimos ASC, id_rango ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Calcula rango actual, siguiente rango y avance a partir de los puntos.
     *
     * @param array $rangos Rangos activos ordenados de menor a mayor (ver listarActivos()).
     * @return array{
     *     puntos: int, actividades: int, rango: ?array, siguiente: ?array,
     *     avance: float, faltan: ?int, rangos: array
     * }
     */
    public static function calcular(int $puntos, array $rangos, int $actividades = 0): array
    {
        $puntos = max(0, $puntos);
        $actual = null;
        $siguiente = null;

        foreach ($rangos as $rango) {
            if ((int) $rango['puntos_minimos'] <= $puntos) {
                $actual = $rango;
                continue;
            }

            $siguiente = $rango;
            break;
        }

        $desde = $actual !== null ? (int) $actual['puntos_minimos'] : 0;
        $avance = 100.0;
        $faltan = null;

        if ($siguiente !== null) {
            $hasta = (int) $siguiente['puntos_minimos'];
            $avance = $hasta > $desde ? ($puntos - $desde) / ($hasta - $desde) * 100 : 100.0;
            $avance = min(100.0, max(0.0, $avance));
            $faltan = max(0, $hasta - $puntos);
        }

        return [
            'puntos' => $puntos,
            'actividades' => max(0, $actividades),
            'rango' => $actual,
            'siguiente' => $siguiente,
            'avance' => $avance,
            'faltan' => $faltan,
            'rangos' => $rangos,
        ];
    }

    /**
     * Puntos de un estudiante y cuántas actividades distintas los aportan.
     *
     * @return array{0: int, 1: int} [puntos, actividades]
     */
    public function puntosDeUsuario(int $idUsuario): array
    {
        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(mejor), 0) AS puntos, COUNT(*) AS actividades
             FROM (
                 SELECT MAX(puntaje_obtenido) AS mejor
                 FROM resultados
                 WHERE id_usuario = ?
                 GROUP BY id_actividad
             ) AS mejores'
        );
        $stmt->execute([$idUsuario]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['puntos' => 0, 'actividades' => 0];

        return [(int) $fila['puntos'], (int) $fila['actividades']];
    }

    /** Rango de un estudiante (consulta sus resultados y calcula). */
    public function paraUsuario(int $idUsuario): array
    {
        [$puntos, $actividades] = $this->puntosDeUsuario($idUsuario);

        return self::calcular($puntos, $this->listarActivos(), $actividades);
    }

    /**
     * Cuántos estudiantes activos hay en cada rango (para la pantalla de gestión).
     *
     * @return array{por_rango: array<int,int>, sin_rango: int, total: int}
     */
    public function distribucion(): array
    {
        $rangos = $this->listarActivos();

        $filas = $this->db->query(
            "SELECT u.id_usuario, COALESCE(SUM(m.mejor), 0) AS puntos
             FROM usuarios u
             LEFT JOIN (
                 SELECT id_usuario, MAX(puntaje_obtenido) AS mejor
                 FROM resultados
                 GROUP BY id_usuario, id_actividad
             ) AS m ON m.id_usuario = u.id_usuario
             WHERE u.rol = 'Estudiante' AND u.estado = 'Activo'
             GROUP BY u.id_usuario"
        )->fetchAll(PDO::FETCH_ASSOC);

        $porRango = [];
        $sinRango = 0;

        foreach ($filas as $fila) {
            $info = self::calcular((int) $fila['puntos'], $rangos);

            if ($info['rango'] === null) {
                $sinRango++;
                continue;
            }

            $id = (int) $info['rango']['id_rango'];
            $porRango[$id] = ($porRango[$id] ?? 0) + 1;
        }

        return ['por_rango' => $porRango, 'sin_rango' => $sinRango, 'total' => count($filas)];
    }
}