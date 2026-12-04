<?php

require_once __DIR__ . '/../Models/ModuloModel.php';
require_once __DIR__ . '/../Support/ImagenSubida.php';

class ModuloController
{
    private ModuloModel $modelo;

    public function __construct(?ModuloModel $modelo = null)
    {
        $this->modelo = $modelo ?? new ModuloModel();
    }

    public function listarPorCurso(int $idCurso): array
    {
        return $this->modelo->obtenerPorCurso($idCurso);
    }

    public function obtenerPorId(int $idModulo): ?array
    {
        return $this->modelo->obtenerPorId($idModulo);
    }

    public function crear(array $datos): int
    {
        // Nunca se acepta un nombre de archivo enviado por el formulario.
        unset($datos['imagen']);

        $imagen = ImagenSubida::procesar('imagen', 'modulos', 'La imagen del módulo');

        if ($imagen !== null) {
            $datos['imagen'] = $imagen;
        }

        try {
            return $this->modelo->crear($datos);
        } catch (Throwable $e) {
            ImagenSubida::eliminar($imagen, 'modulos');
            throw $e;
        }
    }

    public function actualizar(int $idModulo, array $datos): bool
    {
        unset($datos['imagen']);

        $anterior = $this->modelo->obtenerPorId($idModulo)['imagen'] ?? null;
        $nueva = ImagenSubida::procesar('imagen', 'modulos', 'La imagen del módulo');

        if ($nueva !== null) {
            $datos['imagen'] = $nueva;
        } elseif (!empty($datos['quitar_imagen'])) {
            $datos['imagen'] = null;
        }

        try {
            $resultado = $this->modelo->actualizar($idModulo, $datos);
        } catch (Throwable $e) {
            ImagenSubida::eliminar($nueva, 'modulos');
            throw $e;
        }

        if ($resultado && array_key_exists('imagen', $datos) && $anterior !== $datos['imagen']) {
            ImagenSubida::eliminar($anterior, 'modulos');
        }

        return $resultado;
    }

    public function cambiarEstado(int $idModulo, string $estado): bool
    {
        return $this->modelo->cambiarEstado($idModulo, $estado);
    }
    public function listarTodos(): array
    {
        return $this->modelo->obtenerTodos();
    }
}
