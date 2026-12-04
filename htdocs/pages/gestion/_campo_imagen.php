<?php
/**
 * Campo de imagen opcional para los formularios de gestión.
 * Variables esperadas:
 *   $campoImagenActual   ?string  nombre del archivo guardado (o null)
 *   $campoImagenCarpeta  string   'cursos' | 'modulos' | 'temas'
 *   $campoImagenEtiqueta string   texto de la etiqueta
 * El formulario que lo incluya debe tener enctype="multipart/form-data".
 */
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';

$campoImagenUrl = ImagenSubida::url($campoImagenActual ?? null, $campoImagenCarpeta);
$campoImagenId = 'imagen_' . $campoImagenCarpeta;
?>
<div class="mb-3">
    <label for="<?= e($campoImagenId) ?>" class="form-label"><?= e($campoImagenEtiqueta) ?> <span class="text-muted fw-normal">(opcional)</span></label>

    <?php if ($campoImagenUrl !== null): ?>
        <div class="mb-2 p-2 bg-light border rounded">
            <div class="small fw-semibold text-muted mb-1">Imagen actual</div>
            <img src="<?= e($campoImagenUrl) ?>" alt="Imagen actual" class="img-thumbnail" style="max-height:140px;max-width:100%;">
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="quitar_imagen" value="1" id="quitar_<?= e($campoImagenId) ?>">
                <label class="form-check-label small" for="quitar_<?= e($campoImagenId) ?>">Quitar la imagen</label>
            </div>
        </div>
    <?php endif; ?>

    <input id="<?= e($campoImagenId) ?>" type="file" name="imagen" class="form-control"
           accept="image/jpeg,image/png,image/gif,image/webp,.jpg,.jpeg,.png,.gif,.webp">
    <div class="form-text">
        JPG, PNG, GIF o WebP, máximo 5 MB.
        <?= $campoImagenUrl !== null ? 'Si eliges un archivo nuevo, reemplaza la imagen actual.' : '' ?>
    </div>
    <img id="prev_<?= e($campoImagenId) ?>" alt="Vista previa" class="img-thumbnail mt-2" style="display:none;max-height:140px;max-width:100%;">
    <script>
        (function () {
            var entrada = document.getElementById(<?= json_encode($campoImagenId) ?>);
            var vista = document.getElementById(<?= json_encode('prev_' . $campoImagenId) ?>);
            if (!entrada || !vista) { return; }
            entrada.addEventListener('change', function () {
                var archivo = entrada.files && entrada.files[0];
                if (!archivo || archivo.type.indexOf('image/') !== 0) { vista.style.display = 'none'; return; }
                vista.src = URL.createObjectURL(archivo);
                vista.style.display = 'block';
            });
        })();
    </script>
</div>
