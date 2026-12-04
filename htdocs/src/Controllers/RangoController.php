<?php

declare(strict_types=1);

require_once __DIR__ . '/../Models/RangoModel.php';
require_once __DIR__ . '/../Support/ImagenSubida.php';

class RangoController
{
    private RangoModel $modelo;

    public function __construct(?RangoModel $modelo = null)
    {
        $this->modelo = $modelo ?? new RangoModel();
    }

    public function listar(bool $soloActivos = false): array
    {
        return $this->modelo->listar($soloActivos);
    }

    public function obtenerPorId(int $idRango): ?array
    {
        return $this->modelo->obtenerPorId($idRango);
    }

    public function crear(array $datos): int
    {
        // Nunca se acepta un nombre de archivo enviado por el formulario.
        unset($datos['imagen']);

        $imagen = ImagenSubida::procesar('imagen', 'rangos', 'La imagen del rango');

        if ($imagen !== null) {
            $datos['imagen'] = $imagen;
        }

        try {
            return $this->modelo->crear($datos);
        } catch (Throwable $e) {
            ImagenSubida::eliminar($imagen, 'rangos');
            throw $e;
        }
    }

    public function actualizar(int $idRango, array $datos): bool
    {
        unset($datos['imagen']);

        $anterior = $this->modelo->obtenerPorId($idRango)['imagen'] ?? null;
        $nueva = ImagenSubida::procesar('imagen', 'rangos', 'La imagen del rango');

        if ($nueva !== null) {
            $datos['imagen'] = $nueva;
        } elseif (!empty($datos['quitar_imagen'])) {
            $datos['imagen'] = null;
        }

        try {
            $resultado = $this->modelo->actualizar($idRango, $datos);
        } catch (Throwable $e) {
            ImagenSubida::eliminar($nueva, 'rangos');
            throw $e;
        }

        if ($resultado && array_key_exists('imagen', $datos) && $anterior !== $datos['imagen']) {
            ImagenSubida::eliminar($anterior, 'rangos');
        }

        return $resultado;
    }

    public function cambiarEstado(int $idRango, string $estado): bool
    {
        return $this->modelo->cambiarEstado($idRango, $estado);
    }

    public function eliminar(int $idRango): bool
    {
        $anterior = $this->modelo->obtenerPorId($idRango)['imagen'] ?? null;
        $resultado = $this->modelo->eliminar($idRango);

        if ($resultado) {
            ImagenSubida::eliminar($anterior, 'rangos');
        }

        return $resultado;
    }
}
