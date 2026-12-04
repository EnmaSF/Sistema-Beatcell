<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/AccesoCursos.php';

/**
 * Calcula las calificaciones en escala vigesimal (0-20) a partir del porcentaje guardado.
 *
 * - Nota de una actividad: porcentaje del último resultado del alumno / 5.
 * - Nota de un tema: promedio de sus actividades realizadas.
 * - Cada 4 temas de un módulo forman un bloque con su propio promedio
 *   (promedio de las notas de esos temas). El último bloque puede tener menos de 4.
 * - Nota del módulo: promedio de las notas de sus temas.
 * - Nota del curso: promedio de las notas de sus módulos.
 */
class NotasService
{
    public const NOTA_APROBATORIA = 12.0;
    public const TEMAS_POR_BLOQUE = 4;

    public function __construct(private PDO $db)
    {
    }

    /**
     * @param bool $respetarAcceso true (vista del estudiante): solo cursos que puede abrir o donde ya tiene notas.
     *                             false (gestión): todos los cursos activos.
     */
    public function obtenerNotasEstudiante(int $idUsuario, bool $respetarAcceso = true): array
    {
        if ($idUsuario < 1) {
            throw new InvalidArgumentException('El estudiante seleccionado no es válido.');
        }

        // Un curso al que se le quitó el acceso no hace desaparecer las notas ya obtenidas.
        $condicionAcceso = '';
        if ($respetarAcceso) {
            $condicionAcceso = ' AND (' . AccesoCursos::condicion($idUsuario, 'c')
                . ' OR EXISTS (SELECT 1 FROM modulos mx
                               INNER JOIN temas tx ON tx.id_modulo = mx.id_modulo
                               INNER JOIN actividades ax ON ax.id_tema = tx.id_tema
                               INNER JOIN resultados rx ON rx.id_actividad = ax.id_actividad AND rx.id_usuario = ' . $idUsuario . '
                               WHERE mx.id_curso = c.id_curso))';
        }

        $sql = "SELECT c.id_curso, c.nombre AS curso,
                       m.id_modulo, m.nombre AS modulo,
                       t.id_tema, t.nombre AS tema,
                       a.id_actividad, a.titulo AS actividad,
                       r.porcentaje, r.fecha
                FROM cursos c
                LEFT JOIN modulos m ON m.id_curso = c.id_curso AND m.estado = 'Activo'
                LEFT JOIN temas t ON t.id_modulo = m.id_modulo AND t.estado = 'Activo'
                LEFT JOIN actividades a ON a.id_tema = t.id_tema AND a.estado = 'Activo'
                LEFT JOIN resultados r ON r.id_resultado = (
                    SELECT MAX(r2.id_resultado) FROM resultados r2
                    WHERE r2.id_actividad = a.id_actividad AND r2.id_usuario = ?
                )
                WHERE c.estado = 'Activo' {$condicionAcceso}
                ORDER BY c.nombre, c.id_curso, m.orden, m.id_modulo, t.orden, t.id_tema, a.id_actividad";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$idUsuario]);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $cursos = [];

        foreach ($filas as $fila) {
            $idCurso = (int) $fila['id_curso'];
            if (!isset($cursos[$idCurso])) {
                $cursos[$idCurso] = [
                    'id_curso' => $idCurso,
                    'curso' => $fila['curso'],
                    'modulos' => [],
                    'nota' => null,
                ];
            }

            if ($fila['id_modulo'] === null) {
                continue;
            }
            $idModulo = (int) $fila['id_modulo'];
            if (!isset($cursos[$idCurso]['modulos'][$idModulo])) {
                $cursos[$idCurso]['modulos'][$idModulo] = [
                    'id_modulo' => $idModulo,
                    'modulo' => $fila['modulo'],
                    'temas' => [],
                    'bloques' => [],
                    'nota' => null,
                ];
            }

            if ($fila['id_tema'] === null) {
                continue;
            }
            $idTema = (int) $fila['id_tema'];
            if (!isset($cursos[$idCurso]['modulos'][$idModulo]['temas'][$idTema])) {
                $cursos[$idCurso]['modulos'][$idModulo]['temas'][$idTema] = [
                    'id_tema' => $idTema,
                    'tema' => $fila['tema'],
                    'posicion' => 0,
                    'actividades' => [],
                    'nota' => null,
                ];
            }

            if ($fila['id_actividad'] === null) {
                continue;
            }
            $idActividad = (int) $fila['id_actividad'];
            if (!isset($cursos[$idCurso]['modulos'][$idModulo]['temas'][$idTema]['actividades'][$idActividad])) {
                $porcentaje = $fila['porcentaje'] !== null ? (float) $fila['porcentaje'] : null;
                $cursos[$idCurso]['modulos'][$idModulo]['temas'][$idTema]['actividades'][$idActividad] = [
                    'id_actividad' => $idActividad,
                    'actividad' => $fila['actividad'],
                    'porcentaje' => $porcentaje,
                    'nota' => $porcentaje !== null ? round($porcentaje / 5, 2) : null,
                    'fecha' => $fila['fecha'],
                ];
            }
        }

        return $this->calcularPromedios($cursos);
    }

    /** Promedio general de los cursos que ya tienen nota. */
    public function promedioGeneral(array $cursos): ?float
    {
        return $this->promedio(array_map(static fn(array $c) => $c['nota'], $cursos));
    }

    /** @return array{promedio: ?float, cursos: int, actividades: int} */
    public function resumen(array $cursos): array
    {
        $calificadas = 0;
        foreach ($cursos as $curso) {
            foreach ($curso['modulos'] as $modulo) {
                foreach ($modulo['temas'] as $tema) {
                    foreach ($tema['actividades'] as $actividad) {
                        $calificadas += $actividad['nota'] !== null ? 1 : 0;
                    }
                }
            }
        }

        return [
            'promedio' => $this->promedioGeneral($cursos),
            'cursos' => count($cursos),
            'actividades' => $calificadas,
        ];
    }

    public function listarEstudiantes(): array
    {
        $stmt = $this->db->query(
            "SELECT id_usuario, codigo, nombres, apellidos
             FROM usuarios
             WHERE rol = 'Estudiante' AND estado = 'Activo'
             ORDER BY apellidos, nombres"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{0: array, 1: int} Filas de la página y total de coincidencias. */
    public function buscarEstudiantes(string $busqueda, int $limite, int $desplazamiento): array
    {
        $where = "rol = 'Estudiante'";
        $params = [];

        if ($busqueda !== '') {
            $where .= " AND (nombres LIKE ? OR apellidos LIKE ? OR CONCAT(nombres, ' ', apellidos) LIKE ?
                        OR CONCAT(apellidos, ' ', nombres) LIKE ? OR correo LIKE ? OR dni LIKE ? OR codigo LIKE ?)";
            $params = array_fill(0, 7, '%' . $busqueda . '%');
        }

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM usuarios WHERE $where");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $limite = max(1, $limite);
        $desplazamiento = max(0, $desplazamiento);
        $stmt = $this->db->prepare(
            "SELECT id_usuario, codigo, dni, nombres, apellidos, correo, estado
             FROM usuarios WHERE $where
             ORDER BY apellidos ASC, nombres ASC
             LIMIT $limite OFFSET $desplazamiento"
        );
        $stmt->execute($params);

        return [$stmt->fetchAll(PDO::FETCH_ASSOC), $total];
    }

    public function obtenerEstudiante(int $idUsuario): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT id_usuario, codigo, dni, nombres, apellidos, correo, estado
             FROM usuarios WHERE id_usuario = ? AND rol = 'Estudiante'"
        );
        $stmt->execute([$idUsuario]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function calcularPromedios(array $cursos): array
    {
        $salida = [];

        foreach ($cursos as $curso) {
            $modulosSalida = [];

            foreach ($curso['modulos'] as $modulo) {
                $temas = [];
                $posicion = 0;

                foreach ($modulo['temas'] as $tema) {
                    $posicion++;
                    $notas = [];
                    foreach ($tema['actividades'] as $actividad) {
                        if ($actividad['nota'] !== null) {
                            $notas[] = $actividad['nota'];
                        }
                    }
                    $tema['posicion'] = $posicion;
                    $tema['nota'] = $this->promedio($notas);
                    $tema['actividades'] = array_values($tema['actividades']);
                    $temas[] = $tema;
                }

                $bloques = [];
                foreach (array_chunk($temas, self::TEMAS_POR_BLOQUE) as $grupo) {
                    $notasBloque = array_map(static fn(array $t) => $t['nota'], $grupo);
                    $bloques[] = [
                        'desde' => $grupo[0]['posicion'],
                        'hasta' => $grupo[count($grupo) - 1]['posicion'],
                        'nota' => $this->promedio($notasBloque),
                        'con_nota' => count(array_filter($notasBloque, static fn($n) => $n !== null)),
                        'total' => count($grupo),
                        'completo' => count($grupo) === self::TEMAS_POR_BLOQUE,
                        'temas' => $grupo,
                    ];
                }

                $modulo['temas'] = $temas;
                $modulo['bloques'] = $bloques;
                $modulo['nota'] = $this->promedio(array_map(static fn(array $t) => $t['nota'], $temas));
                $modulosSalida[] = $modulo;
            }

            $curso['modulos'] = $modulosSalida;
            $curso['nota'] = $this->promedio(array_map(static fn(array $m) => $m['nota'], $modulosSalida));
            $salida[] = $curso;
        }

        return $salida;
    }

    private function promedio(array $notas): ?float
    {
        $notas = array_values(array_filter($notas, static fn($n) => $n !== null));
        if ($notas === []) {
            return null;
        }
        return round(array_sum($notas) / count($notas), 2);
    }
}