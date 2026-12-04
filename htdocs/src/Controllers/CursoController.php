<?php

require_once __DIR__ . '/../Models/CursoModel.php';
require_once __DIR__ . '/../Support/ImagenSubida.php';

class CursoController
{
    private CursoModel $modelo;

    public function __construct(?CursoModel $modelo = null)
    {
        $this->modelo = $modelo ?? new CursoModel();
    }

    public function listar(bool $soloActivos = false): array
    {
        return $this->modelo->obtenerTodos($soloActivos);
    }

    public function obtenerPorId(int $idCurso): ?array
    {
        return $this->modelo->obtenerPorId($idCurso);
    }

    public function crear(array $datos): int
    {
        // Nunca se acepta un nombre de archivo enviado por el formulario.
        unset($datos['imagen']);

        $imagen = ImagenSubida::procesar('imagen', 'cursos', 'La imagen del curso');

        if ($imagen !== null) {
            $datos['imagen'] = $imagen;
        }

        try {
            return $this->modelo->crear($datos);
        } catch (Throwable $e) {
            ImagenSubida::eliminar($imagen, 'cursos');
            throw $e;
        }
    }

    public function actualizar(int $idCurso, array $datos): bool
    {
        unset($datos['imagen']);

        $anterior = $this->modelo->obtenerPorId($idCurso)['imagen'] ?? null;
        $nueva = ImagenSubida::procesar('imagen', 'cursos', 'La imagen del curso');

        if ($nueva !== null) {
            $datos['imagen'] = $nueva;
        } elseif (!empty($datos['quitar_imagen'])) {
            $datos['imagen'] = null;
        }

        try {
            $resultado = $this->modelo->actualizar($idCurso, $datos);
        } catch (Throwable $e) {
            ImagenSubida::eliminar($nueva, 'cursos');
            throw $e;
        }

        if ($resultado && array_key_exists('imagen', $datos) && $anterior !== $datos['imagen']) {
            ImagenSubida::eliminar($anterior, 'cursos');
        }

        return $resultado;
    }

    public function cambiarEstado(int $idCurso, string $estado): bool
    {
        return $this->modelo->cambiarEstado($idCurso, $estado);
    }
}