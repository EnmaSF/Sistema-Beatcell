<?php



require_once __DIR__ . '/../Repositories/PreguntaRepository.php';
require_once __DIR__ . '/../Models/PreguntaModel.php';
require_once __DIR__ . '/../Models/JuegoActividad.php';



class PreguntaController {


    private PreguntaRepository $repository;
    private PDO $db;



    // Audio del enunciado: extensiones permitidas y tipos MIME aceptados para cada una.

    private const AUDIO_TIPOS = [

        'mp3' => ['audio/mpeg', 'audio/mp3', 'audio/x-mpeg'],

        'wav' => ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'],

        'ogg' => ['audio/ogg', 'application/ogg', 'video/ogg'],

        'm4a' => ['audio/mp4', 'audio/x-m4a', 'audio/m4a', 'video/mp4'],

    ];

    private const AUDIO_MAX_BYTES = 10 * 1024 * 1024; // 10 MB



    public function __construct(PDO $db) {

        $this->db = $db;

        $this->repository = new PreguntaRepository($db);

    }



    private function directorioAudio(): string {

        return __DIR__ . '/../../public/assets/audio/preguntas/';

    }



    /**

     * Procesa el archivo enviado en el campo "audio_pregunta".

     * Devuelve ['nombre' => ?string, 'error' => ?string].

     * 'nombre' es null cuando no se envió ningún archivo (no es un error).

     */

    private function procesarAudioSubido(): array {

        $previo = (string) ($_POST['audio_subido'] ?? '');
        if (preg_match('/^[a-f0-9]{32}\.(mp3|wav|ogg|m4a)$/', $previo) && is_file($this->directorioAudio() . $previo)) {
            return ['nombre' => $previo, 'error' => null];
        }

        $archivo = $_FILES['audio_pregunta'] ?? null;

        $codigo = is_array($archivo) ? ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;



        if ($codigo === UPLOAD_ERR_NO_FILE) {

            return ['nombre' => null, 'error' => null];

        }

        if ($codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE) {

            return ['nombre' => null, 'error' => 'El audio supera el tamaño máximo permitido (10 MB).'];

        }

        if ($codigo !== UPLOAD_ERR_OK) {

            return ['nombre' => null, 'error' => 'No se pudo recibir el audio. Inténtalo de nuevo.'];

        }



        $rutaTemporal = $archivo['tmp_name'] ?? '';

        $nombreOriginal = (string) ($archivo['name'] ?? '');

        $tamano = (int) ($archivo['size'] ?? 0);

        $extension = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));



        if (

            !is_string($rutaTemporal)

            || $rutaTemporal === ''

            || !is_uploaded_file($rutaTemporal)

            || $tamano < 1

            || $tamano > self::AUDIO_MAX_BYTES

            || !isset(self::AUDIO_TIPOS[$extension])

        ) {

            return ['nombre' => null, 'error' => 'El audio debe ser MP3, WAV, OGG o M4A y no superar 10 MB.'];

        }



        // Se comprueba el contenido real del archivo, no solo la extensión.

        if (class_exists('finfo')) {

            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($rutaTemporal);

            if (!is_string($mime) || !in_array($mime, self::AUDIO_TIPOS[$extension], true)) {

                return ['nombre' => null, 'error' => 'El contenido del archivo no corresponde a un audio válido.'];

            }

        }



        $directorio = $this->directorioAudio();

        if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {

            return ['nombre' => null, 'error' => 'No se pudo preparar el almacenamiento de audios.'];

        }

        if (!is_writable($directorio)) {

            return ['nombre' => null, 'error' => 'El almacenamiento de audios no está disponible.'];

        }



        $nombreNuevo = bin2hex(random_bytes(16)) . '.' . $extension;

        if (!move_uploaded_file($rutaTemporal, $directorio . $nombreNuevo)) {

            return ['nombre' => null, 'error' => 'No se pudo guardar el audio. Inténtalo de nuevo.'];

        }



        return ['nombre' => $nombreNuevo, 'error' => null];

    }



    private function eliminarArchivoAudio(?string $nombre): void {

        if ($nombre === null || $nombre === '') {

            return;

        }

        $ruta = $this->directorioAudio() . basename($nombre);

        if (is_file($ruta)) {

            @unlink($ruta);

        }

    }
    private const VIDEO_MAX_BYTES = 100 * 1024 * 1024;

    private function directorioVideo(): string {
        return __DIR__ . '/../../public/assets/video/preguntas/';
    }

    private function procesarVideoSubido(): array {
        $archivo = $_FILES['video_pregunta'] ?? null;
        $codigo = is_array($archivo) ? ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($codigo === UPLOAD_ERR_NO_FILE) return ['url' => null, 'error' => null];
        if ($codigo !== UPLOAD_ERR_OK) return ['url' => null, 'error' => 'No se pudo subir el video. Revisa el límite de subida de PHP.'];
        $tmp = $archivo['tmp_name'] ?? '';
        $tamano = (int) ($archivo['size'] ?? 0);
        $extension = strtolower(pathinfo((string) ($archivo['name'] ?? ''), PATHINFO_EXTENSION));
        if (!is_string($tmp) || !is_uploaded_file($tmp) || $extension !== 'mp4' || $tamano < 1 || $tamano > self::VIDEO_MAX_BYTES) {
            return ['url' => null, 'error' => 'El video debe ser MP4 y no superar 100 MB.'];
        }
        if (!class_exists('finfo') || (new finfo(FILEINFO_MIME_TYPE))->file($tmp) !== 'video/mp4') {
            return ['url' => null, 'error' => 'El archivo no corresponde a un video MP4 válido.'];
        }
        $dir = $this->directorioVideo();
        if ((!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) || !is_writable($dir)) {
            return ['url' => null, 'error' => 'No se pudo preparar el almacenamiento de videos.'];
        }
        $nombre = bin2hex(random_bytes(16)) . '.mp4';
        if (!move_uploaded_file($tmp, $dir . $nombre)) return ['url' => null, 'error' => 'No se pudo guardar el video.'];
        return ['url' => 'assets/video/preguntas/' . $nombre, 'error' => null];
    }

    private function eliminarVideoLocal(?string $url): void {
        if ($url === null || !preg_match('~^assets/video/preguntas/([a-f0-9]{32}\.mp4)$~', $url, $m)) return;
        $ruta = $this->directorioVideo() . $m[1];
        if (is_file($ruta)) @unlink($ruta);
    }
    private function directorioImagenPregunta(): string {
        return __DIR__ . '/../../public/assets/img/preguntas/';
    }

    /**
     * Procesa el archivo enviado en el campo "imagen" (imagen del enunciado).
     * Devuelve ['nombre' => ?string, 'error' => ?string].
     * 'nombre' es null cuando no se envió ningún archivo (no es un error).
     */
    private function procesarImagenEnunciado(): array {
        $previo = (string) ($_POST['imagen_subida'] ?? '');
        if (preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|gif|webp)$/', $previo) && is_file($this->directorioImagenPregunta() . $previo)) {
            return ['nombre' => $previo, 'error' => null];
        }
        $archivo = $_FILES['imagen'] ?? null;
        if (!$archivo || !isset($archivo['error']) || is_array($archivo['error'])) {
            return ['nombre' => null, 'error' => null];
        }
        if ($archivo['error'] === UPLOAD_ERR_NO_FILE) {
            return ['nombre' => null, 'error' => null];
        }
        if ($archivo['error'] !== UPLOAD_ERR_OK) {
            return ['nombre' => null, 'error' => 'No se pudo recibir la imagen del enunciado. Inténtalo de nuevo (máx. 5 MB).'];
        }
        $tiposImagen = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'gif' => 'image/gif', 'webp' => 'image/webp',
        ];
        $ext = strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION));
        $tmp = (string) $archivo['tmp_name'];
        $size = (int) $archivo['size'];
        $info = $tmp !== '' ? @getimagesize($tmp) : false;
        if ($size < 1 || $size > 5 * 1024 * 1024 || !isset($tiposImagen[$ext])
            || $info === false || ($info['mime'] ?? '') !== $tiposImagen[$ext]) {
            return ['nombre' => null, 'error' => 'La imagen del enunciado debe ser JPG, PNG, GIF o WebP y no superar 5 MB.'];
        }
        $dir = $this->directorioImagenPregunta();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['nombre' => null, 'error' => 'No se pudo preparar el almacenamiento de imágenes.'];
        }
        if (!is_writable($dir)) {
            return ['nombre' => null, 'error' => 'El almacenamiento de imágenes no está disponible.'];
        }
        $nombre = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($tmp, $dir . $nombre)) {
            return ['nombre' => null, 'error' => 'No se pudo guardar la imagen del enunciado.'];
        }
        return ['nombre' => $nombre, 'error' => null];
    }

    private function eliminarImagenEnunciado(?string $nombre): void {
        if ($nombre === null || $nombre === '') return;
        $ruta = $this->directorioImagenPregunta() . basename($nombre);
        if (is_file($ruta)) @unlink($ruta);
    }

    /**
     * Lee las filas del editor de juegos (campo "juego[...]") del formulario.
     * Devuelve ['filas' => array, 'nuevas' => string[]]; 'nuevas' son las imágenes recién subidas.
     * Una imagen anterior solo se conserva si ya pertenecía a la pregunta (no se confía en el cliente).
     */
    private function filasJuegoDesdePost(array $imagenesPermitidas): array {
        $juego = $_POST['juego'] ?? [];
        if (!is_array($juego)) {
            return ['filas' => [], 'nuevas' => []];
        }
        $columnaA = is_array($juego['a'] ?? null) ? $juego['a'] : [];
        $columnaB = is_array($juego['b'] ?? null) ? $juego['b'] : [];
        $subidas = is_array($juego['imagen_subida'] ?? null) ? $juego['imagen_subida'] : [];
        $actuales = is_array($juego['imagen_actual'] ?? null) ? $juego['imagen_actual'] : [];
        $directorio = $this->directorioImagenPregunta();
        $filas = [];
        $nuevas = [];
        foreach ($columnaA as $clave => $valorA) {
            $imagen = null;
            $subida = $subidas[$clave] ?? '';
            if (is_string($subida) && preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|gif|webp)$/', $subida) && is_file($directorio . $subida)) {
                $imagen = $subida;
                $nuevas[] = $subida;
            } else {
                $actual = $actuales[$clave] ?? '';
                if (is_string($actual) && in_array($actual, $imagenesPermitidas, true)) {
                    $imagen = $actual;
                }
            }
            $filas[] = [
                'a' => is_string($valorA) ? $valorA : '',
                'b' => is_string($columnaB[$clave] ?? null) ? $columnaB[$clave] : '',
                'imagen' => $imagen,
            ];
        }
        return ['filas' => $filas, 'nuevas' => $nuevas];
    }

    private function eliminarImagenesJuego(array $nombres): void {
        foreach (array_unique($nombres) as $nombre) {
            $this->eliminarImagenEnunciado(is_string($nombre) ? $nombre : null);
        }
    }

    public function obtenerActividades(): array {

        $stmt = $this->db->query("SELECT a.id_actividad, a.titulo, t.nombre AS tema_nombre 

                                FROM actividades a 

                                INNER JOIN temas t ON a.id_tema = t.id_tema 

                                WHERE a.estado = 'Activo'

                                ORDER BY t.nombre ASC, a.titulo ASC");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);

    }



    public function listarPorActividad(?int $idActividad): array {

        if (!$idActividad) {

            return [];

        }

        return $this->repository->obtenerPorActividad($idActividad);

    }



    public function verDetalle(int $idPregunta): ?array {

        return $this->repository->obtenerConOpciones($idPregunta);

    }



    public function procesarFormulario(): ?array {

        $mensaje = null;



        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

            $accion = $_POST['accion'] ?? '';



            if ($accion === 'crear' || $accion === 'actualizar') {

                $idActividad = (int) ($_POST['id_actividad'] ?? 0);

                $enunciado = $_POST['pregunta'] ?? '';

                $tipo = $_POST['tipo'] ?? 'verdadero_falso';

                $puntos = (int) ($_POST['puntos'] ?? 1);

                $tiempoLimite = !empty($_POST['tiempo_limite']) ? (int) $_POST['tiempo_limite'] : null;

                $explicacion = $_POST['explicacion'] ?? null;

                $estado = $_POST['estado'] ?? 'Activo';



                // Recolectar opciones del formulario

                $opcionesInput = $_POST['opciones'] ?? [];

                $textosOpciones = $opcionesInput['texto'] ?? [];

                $correctasOpciones = $opcionesInput['correcta'] ?? [];

                $retroalimentaciones = $opcionesInput['retroalimentacion'] ?? [];

                $imagenesActuales = $opcionesInput['imagen_actual'] ?? [];

                $idsOpciones = $opcionesInput['id_opcion'] ?? [];



                $uploadDir = __DIR__ . '/../../public/assets/img/preguntas/';



                $opcionesFormateadas = [];

                foreach ($textosOpciones as $index => $texto) {

                    $tieneTexto = trim($texto) !== '';

                    $imagenPath = $imagenesActuales[$index] ?? null;



                    $previa = (string) ($_POST['opciones']['imagen_subida'][$index] ?? '');
                    if (preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|gif|webp)$/', $previa) && is_file($uploadDir . $previa)) {
                        $imagenPath = $previa;
                    }

                    $errorSubida = $_FILES['opciones']['error']['imagen'][$index] ?? UPLOAD_ERR_NO_FILE;

                    if ($errorSubida !== UPLOAD_ERR_NO_FILE) {

                        if ($errorSubida !== UPLOAD_ERR_OK) {

                            return ['tipo' => 'danger', 'texto' => 'No se pudo recibir la imagen. Inténtalo de nuevo.'];

                        }



                        $fileTmpPath = $_FILES['opciones']['tmp_name']['imagen'][$index] ?? '';

                        $fileName = $_FILES['opciones']['name']['imagen'][$index] ?? '';

                        $fileSize = (int) ($_FILES['opciones']['size']['imagen'][$index] ?? 0);

                        $fileExtension = strtolower(pathinfo((string) $fileName, PATHINFO_EXTENSION));

                        $tiposImagen = [

                            'jpg' => 'image/jpeg',

                            'jpeg' => 'image/jpeg',

                            'png' => 'image/png',

                            'gif' => 'image/gif',

                            'webp' => 'image/webp',

                        ];

                        $informacionImagen = is_string($fileTmpPath) && $fileTmpPath !== ''

                            ? @getimagesize($fileTmpPath)

                            : false;



                        if (

                            $fileSize < 1

                            || $fileSize > 5 * 1024 * 1024

                            || !isset($tiposImagen[$fileExtension])

                            || $informacionImagen === false

                            || ($informacionImagen['mime'] ?? '') !== ($tiposImagen[$fileExtension] ?? null)

                        ) {

                            return ['tipo' => 'danger', 'texto' => 'La imagen debe ser JPG, PNG, GIF o WebP y no superar 5 MB.'];

                        }



                        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {

                            return ['tipo' => 'danger', 'texto' => 'No se pudo preparar el almacenamiento de imágenes.'];

                        }

                        if (!is_writable($uploadDir)) {

                            return ['tipo' => 'danger', 'texto' => 'El almacenamiento de imágenes no está disponible.'];

                        }



                        $newFileName = bin2hex(random_bytes(16)) . '.' . $fileExtension;

                        if (!move_uploaded_file($fileTmpPath, $uploadDir . $newFileName)) {

                            return ['tipo' => 'danger', 'texto' => 'No se pudo guardar la imagen. Inténtalo de nuevo.'];

                        }

                        $imagenPath = $newFileName;

                    }



                    // Se valida que la opción tenga contenido

                    if ($tieneTexto || $imagenPath) {

                        $opcionesFormateadas[] = [

                            'texto' => trim($texto),

                            'imagen' => $imagenPath,

                            'id_opcion' => (int) ($idsOpciones[$index] ?? 0),

                            // El formulario envía siempre un campo oculto con '1' o '0'.

                            // isset() daba true también con '0', por eso se compara el valor.

                            'correcta' => (($correctasOpciones[$index] ?? '0') === '1'),

                            'retroalimentacion' => $retroalimentaciones[$index] ?? null

                        ];

                    }

                }



                if ($tipo === 'verdadero_falso' || ($tipo === 'video' && ($_POST['tipo_respuesta'] ?? '') === 'verdadero_falso')) {

                    foreach ($opcionesFormateadas as &$opcion) {

                        $textoNormalizado = strtolower(trim($opcion['texto']));

                        if ($textoNormalizado === 'verdadero') {

                            $opcion['texto'] = 'Verdadero';

                        } elseif ($textoNormalizado === 'falso') {

                            $opcion['texto'] = 'Falso';

                        }

                    }

                    unset($opcion);

                }



                // Audio actual guardado en BD (se lee de la BD, no del formulario, para no confiar en datos del cliente)

                $audioAnterior = null;
                $imagenAnterior = null;

                if ($accion === 'actualizar') {

                    $idEdicion = (int) ($_POST['id_pregunta'] ?? 0);

                    if ($idEdicion > 0) {

                        $existente = $this->repository->obtenerPorId($idEdicion);

                        $audioAnterior = !empty($existente['audio']) ? (string) $existente['audio'] : null;
                        $imagenAnterior = !empty($existente['imagen']) ? (string) $existente['imagen'] : null;

                    }

                }



                // Solo las preguntas de tipo audio conservan archivo; en los demás tipos queda en NULL.

                $audioNuevo = null;

                $audioFinal = null;

                if ($tipo === 'audio') {

                    $subida = $this->procesarAudioSubido();

                    if ($subida['error'] !== null) {

                        return ['tipo' => 'danger', 'texto' => $subida['error']];

                    }

                    $audioNuevo = $subida['nombre'];

                    $audioFinal = $audioNuevo ?? $audioAnterior;

                }



                $videoAnterior = null;
                if ($accion === 'actualizar' && !empty($existente)) {
                    $videoAnterior = $existente['video_url'] ?? null;
                }
                $videoNuevo = null;
                $videoFinal = null;
                if ($tipo === 'video') {
                    $enlace = trim((string) ($_POST['video_url'] ?? ''));
                    if ($enlace !== '') {
                        if (strlen($enlace) > 2048 || !filter_var($enlace, FILTER_VALIDATE_URL)
                            || !in_array(strtolower((string) parse_url($enlace, PHP_URL_SCHEME)), ['https'], true)) {
                            return ['tipo' => 'danger', 'texto' => 'Introduce un enlace HTTPS válido para el video.'];
                        }
                        $videoFinal = $enlace;
                    }
                    $subidaVideo = $this->procesarVideoSubido();
                    if ($subidaVideo['error'] !== null) return ['tipo' => 'danger', 'texto' => $subidaVideo['error']];
                    $videoNuevo = $subidaVideo['url'];
                    if ($videoNuevo !== null && $enlace !== '') {
                        $this->eliminarVideoLocal($videoNuevo);
                        return ['tipo' => 'danger', 'texto' => 'Selecciona un archivo MP4 o un enlace, no ambos.'];
                    }
                    $videoFinal = $videoNuevo ?? $videoFinal ?? $videoAnterior;
                    if (!$videoFinal) return ['tipo' => 'danger', 'texto' => 'La pregunta de video requiere un MP4 o un enlace.'];
                }
                $tipoRespuesta = null;
                if ($tipo === 'video') {
                    $tipoRespuesta = (string) ($_POST['tipo_respuesta'] ?? 'opcion_multiple');
                    if (!in_array($tipoRespuesta, ['verdadero_falso', 'completar', 'opcion_multiple'], true)) {
                        $this->eliminarVideoLocal($videoNuevo);
                        return ['tipo' => 'danger', 'texto' => 'Selecciona un tipo de respuesta válido para el video.'];
                    }
                }
                $seleccionMultiple = in_array($tipo, ['opcion_multiple', 'video', 'audio', 'imagen'], true) && !empty($_POST['seleccion_multiple']) ? 1 : 0;
                if ($tipo === 'video' && $tipoRespuesta !== 'opcion_multiple') $seleccionMultiple = 0;
                $totalCorrectas = count(array_filter($opcionesFormateadas, static fn($o) => !empty($o['correcta'])));
                if ($seleccionMultiple && $totalCorrectas < 2) {
                    $this->eliminarVideoLocal($videoNuevo);
                    return ['tipo' => 'danger', 'texto' => 'La selección múltiple requiere al menos dos respuestas correctas.'];
                }

                // Imagen del enunciado (opcional): si no se sube una nueva, se conserva la anterior.
                $subidaImg = $this->procesarImagenEnunciado();
                if ($subidaImg['error'] !== null) {
                    $this->eliminarArchivoAudio($audioNuevo);
                    $this->eliminarVideoLocal($videoNuevo);
                    return ['tipo' => 'danger', 'texto' => $subidaImg['error']];
                }
                $imagenNueva = $subidaImg['nombre'];
                $imagenFinal = $imagenNueva ?? $imagenAnterior;

                // Juegos como pregunta: el contenido va en configuracion_juego y no hay opciones.
                $configuracionJuego = null;
                $imagenesJuegoNuevas = [];
                // Imágenes que ya tenía la pregunta (si se cambia de tipo o se quitan, se borran al guardar).
                $imagenesJuegoAnteriores = JuegoActividad::imagenesDeConfig(
                    !empty($existente['configuracion_juego']) ? (string) $existente['configuracion_juego'] : null
                );
                if (JuegoActividad::esTipoPregunta($tipo)) {
                    $opcionesFormateadas = [];
                    $lectura = $this->filasJuegoDesdePost($imagenesJuegoAnteriores);
                    $imagenesJuegoNuevas = $lectura['nuevas'];
                    try {
                        $configuracionJuego = JuegoActividad::normalizarPregunta(
                            $tipo,
                            $lectura['filas'],
                            (int) ($_POST['juego_puntos_acierto'] ?? 1)
                        );
                        // El total de la pregunta lo fija el servidor: aciertos posibles × puntos por acierto.
                        if (JuegoActividad::usaPuntosPorAcierto($tipo)) {
                            $puntos = JuegoActividad::puntosTotales($tipo, $configuracionJuego);
                        }
                    } catch (InvalidArgumentException $e) {
                        $this->eliminarArchivoAudio($audioNuevo);
                        $this->eliminarVideoLocal($videoNuevo);
                        $this->eliminarImagenEnunciado($imagenNueva);
                        $this->eliminarImagenesJuego($imagenesJuegoNuevas);
                        return ['tipo' => 'danger', 'texto' => $e->getMessage()];
                    }
                    // Una imagen nueva que quedó fuera de la configuración final no se necesita.
                    $this->eliminarImagenesJuego(array_diff(
                        $imagenesJuegoNuevas,
                        JuegoActividad::imagenesDeConfig($configuracionJuego)
                    ));
                    $imagenesJuegoNuevas = array_values(array_intersect(
                        $imagenesJuegoNuevas,
                        JuegoActividad::imagenesDeConfig($configuracionJuego)
                    ));
                }

                $data = [

                    'id_actividad' => $idActividad,

                    'pregunta' => $enunciado,

                    'tipo' => $tipo,

                    'puntos' => $puntos,

                    'audio' => $audioFinal,
                    'imagen' => $imagenFinal,
                    'video_url' => $videoFinal,
                    'tipo_respuesta' => $tipoRespuesta,
                    'seleccion_multiple' => $seleccionMultiple,

                    'tiempo_limite' => $tiempoLimite,

                    'explicacion' => $explicacion,

                    'estado' => $estado,

                    'configuracion_juego' => $configuracionJuego

                ];



                $modelo = new PreguntaModel($data, $opcionesFormateadas);



                if ($modelo->validar()) {

                    try {

                        if ($accion === 'crear') {

                            $this->repository->crear($modelo->toArray(), $opcionesFormateadas);

                            $mensaje = ['tipo' => 'success', 'texto' => 'Pregunta registrada con éxito.'];

                        } else {

                            $idPregunta = (int) ($_POST['id_pregunta'] ?? 0);

                            if ($idPregunta <= 0) {

                                $this->eliminarArchivoAudio($audioNuevo);
                        $this->eliminarVideoLocal($videoNuevo);
                        $this->eliminarImagenEnunciado($imagenNueva);
                        $this->eliminarImagenesJuego($imagenesJuegoNuevas);

                                return ['tipo' => 'danger', 'texto' => 'La pregunta que intentas editar no es válida.'];

                            }

                            $this->repository->actualizar($idPregunta, $modelo->toArray(), $opcionesFormateadas);

                            // Si el audio se reemplazó o el tipo dejó de ser audio, se borra el archivo viejo.

                            if ($audioAnterior !== null && $audioAnterior !== $audioFinal) {

                                $this->eliminarArchivoAudio($audioAnterior);

                            }

                            if ($imagenAnterior !== null && $imagenNueva !== null) {
                                $this->eliminarImagenEnunciado($imagenAnterior);
                            }
                            $this->eliminarImagenesJuego(array_diff(
                                $imagenesJuegoAnteriores,
                                JuegoActividad::imagenesDeConfig($configuracionJuego)
                            ));
                            if ($videoAnterior !== null && $videoAnterior !== $videoFinal) {
                                $this->eliminarVideoLocal($videoAnterior);
                            }
                            $mensaje = ['tipo' => 'success', 'texto' => 'Pregunta actualizada correctamente.'];

                        }

                    } catch (Exception $e) {

                        $this->eliminarArchivoAudio($audioNuevo);
                        $this->eliminarVideoLocal($videoNuevo);

                        $this->eliminarImagenEnunciado($imagenNueva);
                        $this->eliminarImagenesJuego($imagenesJuegoNuevas);

                        // El detalle técnico va al log del servidor, no a la pantalla.

                        error_log('BeatCell - error al guardar pregunta: ' . $e->getMessage());

                        $mensaje = ['tipo' => 'danger', 'texto' => 'No se pudo guardar la pregunta. Verifica que la base de datos esté actualizada e inténtalo de nuevo.'];

                    }

                } else {

                    $this->eliminarArchivoAudio($audioNuevo);
                    $this->eliminarVideoLocal($videoNuevo);

                    $this->eliminarImagenEnunciado($imagenNueva);
                        $this->eliminarImagenesJuego($imagenesJuegoNuevas);

                    $errores = implode("\n", $modelo->obtenerErrores());

                    $mensaje = ['tipo' => 'danger', 'texto' => $errores];

                }

            } elseif ($accion === 'eliminar') {

                $idPregunta = (int) ($_POST['id_pregunta'] ?? 0);

                if ($idPregunta > 0) {

                    $existente = $this->repository->obtenerPorId($idPregunta);

                    $this->repository->eliminar($idPregunta);

                    if (!empty($existente['video_url'])) {
                        $this->eliminarVideoLocal((string) $existente['video_url']);
                    }
                    if (!empty($existente['imagen'])) {
                        $this->eliminarImagenEnunciado((string) $existente['imagen']);
                    }
                    if (!empty($existente['configuracion_juego'])) {
                        $this->eliminarImagenesJuego(JuegoActividad::imagenesDeConfig((string) $existente['configuracion_juego']));
                    }
                    if (!empty($existente['audio'])) {

                        $this->eliminarArchivoAudio((string) $existente['audio']);

                    }

                    $mensaje = ['tipo' => 'success', 'texto' => 'Pregunta eliminada correctamente.'];

                } else {

                    $mensaje = ['tipo' => 'danger', 'texto' => 'La pregunta que intentas eliminar no es válida.'];

                }

            }

        }



        return $mensaje;

    }

}