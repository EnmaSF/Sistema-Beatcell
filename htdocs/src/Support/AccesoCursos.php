<?php

declare(strict_types=1);

/** Acceso individual de estudiantes por curso. */
final class AccesoCursos
{
    // ▼▼ EDITA ESTOS DATOS con los de tu academia (se muestran en el candado) ▼▼
    public const ACADEMIA_NOMBRE = 'Academia BeatCell';
    public const TELEFONO        = '928 953 045';   // Déjalo vacío ('') para ocultarlo
    public const WHATSAPP        = '';               // Con código de país, solo números. Ej.: 51999999999
    public const HORARIO         = '';              // Ej.: 'Lunes a sábado, 9:00 a 18:00'
    // ▲▲

    /**
     * Fragmento SQL (booleano) para filtrar cursos accesibles por el usuario.
     * El id se convierte a entero, por lo que es seguro concatenarlo.
     */
    public static function condicion(int $idUsuario, string $alias = 'c'): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/i', $alias) !== 1) {
            throw new InvalidArgumentException('Alias SQL no válido.');
        }

        $u = (int) $idUsuario;

        return "NOT EXISTS (SELECT 1 FROM bloqueos_acceso bl_ac"
            . " WHERE bl_ac.id_usuario = {$u} AND bl_ac.id_curso = {$alias}.id_curso)";
    }

    /** Comprobación en el servidor antes de abrir un curso. */
    public static function puedeAbrirCurso(PDO $db, int $idUsuario, int $idCurso): bool
    {
        $stmt = $db->prepare(
            'SELECT 1 FROM cursos c WHERE c.id_curso = ? AND ' . self::condicion($idUsuario) . ' LIMIT 1'
        );
        $stmt->execute([$idCurso]);

        return (bool) $stmt->fetchColumn();
    }

    /** Enlace de WhatsApp con un mensaje listo, o null si no hay número. */
    public static function enlaceWhatsapp(string $mensaje): ?string
    {
        $numero = preg_replace('/\D+/', '', self::WHATSAPP) ?? '';

        return $numero === '' ? null : 'https://wa.me/' . $numero . '?text=' . rawurlencode($mensaje);
    }
}
