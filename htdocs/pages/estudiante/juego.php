<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
$sesionUsuario = AuthMiddleware::requireRole(['Estudiante'], '../auth/login.php');
require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/../../src/Models/JuegoActividad.php';
require_once __DIR__ . '/../../src/Models/TiempoActividad.php';
require_once __DIR__ . '/../../src/Support/ImagenSubida.php';
require_once __DIR__ . '/../../src/Controllers/ResultadoController.php';
require_once __DIR__ . '/../../src/Support/AccesoCursos.php';

function beatcell_preguntas_ruleta(PDO $db, int $idTema): array
{
    $stmt = $db->prepare(
        "SELECT DISTINCT p.id_pregunta
         FROM preguntas p
         INNER JOIN actividades a ON a.id_actividad = p.id_actividad AND a.estado = 'Activo'
         WHERE a.id_tema = ? AND p.estado = 'Activo'
           AND COALESCE(p.seleccion_multiple, 0) = 0
           AND (
                p.tipo IN ('opcion_multiple', 'imagen', 'verdadero_falso')
                OR (p.tipo = 'video' AND p.tipo_respuesta IN ('opcion_multiple', 'verdadero_falso'))
           )
           AND (SELECT COUNT(*) FROM opciones_respuesta o WHERE o.id_pregunta = p.id_pregunta) >= 2
           AND (SELECT COUNT(*) FROM opciones_respuesta o WHERE o.id_pregunta = p.id_pregunta AND o.correcta = 1) = 1
           AND EXISTS (
                SELECT 1 FROM opciones_respuesta o
                WHERE o.id_pregunta = p.id_pregunta
                  AND (TRIM(o.texto) <> '' OR COALESCE(o.imagen, '') <> '')
           )
         ORDER BY p.id_pregunta"
    );
    $stmt->execute([$idTema]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function beatcell_pregunta_ruleta(PDO $db, int $idPregunta, int $idTema): ?array
{
    $stmt = $db->prepare(
        "SELECT p.id_pregunta, p.pregunta, p.imagen, p.explicacion
         FROM preguntas p
         INNER JOIN actividades a ON a.id_actividad = p.id_actividad AND a.estado = 'Activo'
         WHERE p.id_pregunta = ? AND a.id_tema = ? AND p.estado = 'Activo'
         LIMIT 1"
    );
    $stmt->execute([$idPregunta, $idTema]);
    $pregunta = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pregunta) {
        return null;
    }

    $stmt = $db->prepare(
        'SELECT id_opcion, texto, imagen, correcta
         FROM opciones_respuesta WHERE id_pregunta = ? ORDER BY id_opcion'
    );
    $stmt->execute([$idPregunta]);
    $opciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $correctas = array_values(array_filter($opciones, static fn(array $opcion): bool => (int) $opcion['correcta'] === 1));
    if (count($opciones) < 2 || count($correctas) !== 1) {
        return null;
    }
    shuffle($opciones);
    return [
        'pregunta' => $pregunta,
        'opciones' => $opciones,
        'id_correcta' => (int) $correctas[0]['id_opcion'],
    ];
}

$idActividad = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($idActividad === false || $idActividad === null) {
    header('Location: actividades.php');
    exit;
}

$db = (new Database())->connect();
$consulta = $db->prepare(
    "SELECT a.*, c.id_curso
     FROM actividades a
     INNER JOIN temas t ON t.id_tema = a.id_tema AND t.estado = 'Activo'
     INNER JOIN modulos m ON m.id_modulo = t.id_modulo AND m.estado = 'Activo'
     INNER JOIN cursos c ON c.id_curso = m.id_curso AND c.estado = 'Activo'
     WHERE a.id_actividad = ? AND a.estado = 'Activo'
       AND " . AccesoCursos::condicion((int) $sesionUsuario['id_usuario'])
);
$consulta->execute([(int) $idActividad]);
$actividad = $consulta->fetch(PDO::FETCH_ASSOC);
if (!$actividad) {
    http_response_code(404);
    exit('La actividad no existe o no está disponible.');
}

$formato = (string) ($actividad['formato'] ?? JuegoActividad::PREGUNTAS);
if ($formato === JuegoActividad::PREGUNTAS) {
    header('Location: actividad.php?id=' . (int) $idActividad);
    exit;
}
if (!in_array($formato, [JuegoActividad::RELACIONAR, JuegoActividad::MEMORAMA, JuegoActividad::AHORCADO, JuegoActividad::SOPA, JuegoActividad::RULETA], true)) {
    http_response_code(404);
    exit('El formato de esta actividad no está disponible.');
}
$configuracion = JuegoActividad::decodificar($actividad['configuracion_juego'] ?? null);
$elementos = $formato === JuegoActividad::RULETA
    ? ($configuracion['secciones'] ?? [])
    : ($configuracion['items'] ?? []);
if (!is_array($configuracion) || !is_array($elementos) || $elementos === []) {
    http_response_code(404);
    exit('Esta actividad todavía no tiene un juego configurado.');
}

if (empty($_SESSION['csrf_juego'])) {
    $_SESSION['csrf_juego'] = bin2hex(random_bytes(32));
}
$idUsuario = (int) $sesionUsuario['id_usuario'];
$consulta = $db->prepare('SELECT * FROM resultados WHERE id_usuario = ? AND id_actividad = ? LIMIT 1');
$consulta->execute([$idUsuario, (int) $idActividad]);
$resultado = $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
$reaccionChatbot = '';
$error = '';
$relacionarClaveSesion = 'juego_relacionar_' . $idUsuario . '_' . (int) $idActividad;
$opcionesRelacionar = [];
if ($formato === JuegoActividad::RELACIONAR && $resultado === null) {
    if ($_SERVER['REQUEST_METHOD'] === 'GET' || !isset($_SESSION[$relacionarClaveSesion])) {
        $opcionesRelacionar = [];
        $respuestaPorElemento = [];
        foreach ($elementos as $indice => $item) {
            $tokenOpcion = bin2hex(random_bytes(12));
            $respuestaPorElemento[$indice] = $tokenOpcion;
            $opcionesRelacionar[] = ['token' => $tokenOpcion, 'texto' => (string) $item['b']];
        }
        shuffle($opcionesRelacionar);
        $_SESSION[$relacionarClaveSesion] = [
            'opciones' => $opcionesRelacionar,
            'respuesta_por_elemento' => $respuestaPorElemento,
        ];
    } else {
        $opcionesRelacionar = $_SESSION[$relacionarClaveSesion]['opciones'] ?? [];
    }
}
$ruletaClaveSesion = 'juego_ruleta_' . $idUsuario . '_' . (int) $idActividad;
$categoriasRuleta = [];
$estadoRuleta = null;
if ($formato === JuegoActividad::RULETA && $resultado === null) {
    $idsTemasRuleta = array_values(array_unique(array_map(
        static fn(array $seccion): int => (int) ($seccion['id_tema'] ?? 0),
        array_filter($elementos, 'is_array')
    )));
    $marcadoresTemas = implode(',', array_fill(0, count($idsTemasRuleta), '?'));
    $stmtTemasRuleta = $db->prepare(
        "SELECT t.id_tema, t.nombre
         FROM temas t
         INNER JOIN modulos m ON m.id_modulo = t.id_modulo AND m.estado = 'Activo'
         INNER JOIN cursos c ON c.id_curso = m.id_curso AND c.estado = 'Activo'
         WHERE t.estado = 'Activo' AND t.id_tema IN ($marcadoresTemas)"
    );
    $stmtTemasRuleta->execute($idsTemasRuleta);
    $nombresTemasRuleta = $stmtTemasRuleta->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($nombresTemasRuleta) !== count($idsTemasRuleta)) {
        http_response_code(404);
        exit('Uno de los temas configurados para esta ruleta ya no está disponible.');
    }
    $paletaRuleta = [
        ['color' => '#2563eb', 'icono' => '🔌'],
        ['color' => '#ea580c', 'icono' => '🛠️'],
        ['color' => '#ca8a04', 'icono' => '🔋'],
        ['color' => '#16a34a', 'icono' => '📱'],
        ['color' => '#9333ea', 'icono' => '📶'],
        ['color' => '#db2777', 'icono' => '💾'],
    ];
    $preguntasRuletaTema = [];
    foreach ($idsTemasRuleta as $indice => $idTemaRuleta) {
        $categoriasRuleta[] = [
            'id_tema' => $idTemaRuleta,
            'nombre' => (string) $nombresTemasRuleta[$idTemaRuleta],
            'color' => $paletaRuleta[$indice]['color'],
            'icono' => $paletaRuleta[$indice]['icono'],
        ];
        $preguntasRuletaTema[$idTemaRuleta] = beatcell_preguntas_ruleta($db, $idTemaRuleta);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' || !isset($_SESSION[$ruletaClaveSesion])) {
        $_SESSION[$ruletaClaveSesion] = [
            'preguntas_por_tema' => $preguntasRuletaTema,
            'usadas' => [],
            'resultados' => [],
            'aciertos' => 0,
            'vidas' => 3,
            'max_preguntas' => JuegoActividad::preguntasMaximasRuleta($actividad['configuracion_juego'] ?? null),
            'actual' => null,
            'terminado' => false,
        ];
    }
    $estadoRuleta = $_SESSION[$ruletaClaveSesion];
}
$ahorcadoClaveSesion = 'juego_ahorcado_' . $idUsuario . '_' . (int) $idActividad;
$memoramaClaveSesion = 'juego_memorama_' . $idUsuario . '_' . (int) $idActividad;
if ($formato === JuegoActividad::AHORCADO && $resultado === null) {
    if ($_SERVER['REQUEST_METHOD'] === 'GET' || !isset($_SESSION[$ahorcadoClaveSesion])) {
        $indicesRetos = array_keys($elementos);
        $_SESSION[$ahorcadoClaveSesion] = [
            'indices' => $indicesRetos,
            'indice' => $indicesRetos[0],
            'ronda_actual' => 0,
            'resultados' => array_fill_keys($indicesRetos, false),
            'letras' => [],
            'errores' => 0,
            'ronda_terminada' => false,
            'terminado' => false,
            'ganado' => false,
        ];
    }
}
$cartasMemoramaPublicas = [];
if ($formato === JuegoActividad::MEMORAMA && $resultado === null) {
    if ($_SERVER['REQUEST_METHOD'] === 'GET' || !isset($_SESSION[$memoramaClaveSesion])) {
        $mapaCartas = [];
        foreach ($elementos as $indice => $item) {
            $imagen = ImagenSubida::url(
                is_string($item['imagen'] ?? null) ? $item['imagen'] : null,
                'memorama'
            );
            $idA = count($mapaCartas);
            $mapaCartas[$idA] = $indice;
            $cartasMemoramaPublicas[] = [
                'id' => $idA,
                'tipo' => $imagen !== null ? 'imagen' : 'texto',
                'texto' => (string) $item['a'],
                'imagen' => $imagen,
            ];
            $idB = count($mapaCartas);
            $mapaCartas[$idB] = $indice;
            $cartasMemoramaPublicas[] = [
                'id' => $idB,
                'tipo' => 'texto',
                'texto' => (string) $item['b'],
                'imagen' => null,
            ];
        }
        shuffle($cartasMemoramaPublicas);
        $_SESSION[$memoramaClaveSesion] = [
            'mapa' => $mapaCartas,
            'cartas' => $cartasMemoramaPublicas,
            'parejas_encontradas' => [],
            'cartas_encontradas' => [],
        ];
    } else {
        $cartasMemoramaPublicas = $_SESSION[$memoramaClaveSesion]['cartas'] ?? [];
    }
}
$estadoAhorcado = $_SESSION[$ahorcadoClaveSesion] ?? null;
$fechaEstado = TiempoActividad::estadoFecha($actividad['fecha_limite'] ?? null);
$plazoVencido = TiempoActividad::BLOQUEAR_ENTREGA_VENCIDA && $fechaEstado === TiempoActividad::VENCIDA;

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['ajax'] ?? '', ['ruleta_girar', 'ruleta_responder'], true)
    && $resultado === null
) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf_juego'], $token)) {
            throw new InvalidArgumentException('La sesión expiró. Recarga la actividad.');
        }
        if ($formato !== JuegoActividad::RULETA || $plazoVencido || !is_array($estadoRuleta)) {
            throw new DomainException('La ruleta ya no está disponible.');
        }
        if ($_POST['ajax'] === 'ruleta_girar') {
            $maxPreguntas = (int) ($estadoRuleta['max_preguntas'] ?? JuegoActividad::RULETA_PREGUNTAS_DEFAULT);
            if (!empty($estadoRuleta['terminado']) || !empty($estadoRuleta['actual']) || count($estadoRuleta['resultados']) >= $maxPreguntas) {
                throw new DomainException('Responde la pregunta actual antes de volver a girar.');
            }
            $disponibles = [];
            foreach ($categoriasRuleta as $indice => $categoria) {
                $ids = $estadoRuleta['preguntas_por_tema'][$categoria['id_tema']] ?? [];
                $idsPendientes = array_values(array_diff($ids, $estadoRuleta['usadas']));
                if ($idsPendientes !== []) {
                    $disponibles[] = ['indice' => $indice, 'id_tema' => $categoria['id_tema'], 'preguntas' => $idsPendientes];
                }
            }
            if ($disponibles === []) {
                $estadoRuleta['terminado'] = true;
                $_SESSION[$ruletaClaveSesion] = $estadoRuleta;
                throw new DomainException('Ya respondiste todas las preguntas disponibles. Guarda tu resultado.');
            }
            $seleccion = $disponibles[random_int(0, count($disponibles) - 1)];
            $idPreguntaRuleta = $seleccion['preguntas'][random_int(0, count($seleccion['preguntas']) - 1)];
            $datosPreguntaRuleta = beatcell_pregunta_ruleta($db, (int) $idPreguntaRuleta, (int) $seleccion['id_tema']);
            if ($datosPreguntaRuleta === null) {
                $estadoRuleta['usadas'][] = (int) $idPreguntaRuleta;
                $_SESSION[$ruletaClaveSesion] = $estadoRuleta;
                throw new DomainException('Esa pregunta dejó de estar disponible. Vuelve a girar.');
            }
            $estadoRuleta['actual'] = [
                'pregunta' => (int) $idPreguntaRuleta,
                'tema' => (int) $seleccion['id_tema'],
                'correcta' => (int) $datosPreguntaRuleta['id_correcta'],
                'opciones' => array_map(static fn(array $opcion): int => (int) $opcion['id_opcion'], $datosPreguntaRuleta['opciones']),
                'explicacion' => (string) ($datosPreguntaRuleta['pregunta']['explicacion'] ?? ''),
            ];
            $_SESSION[$ruletaClaveSesion] = $estadoRuleta;
            $imagenPregunta = !empty($datosPreguntaRuleta['pregunta']['imagen'])
                ? '../../public/assets/img/preguntas/' . basename((string) $datosPreguntaRuleta['pregunta']['imagen'])
                : null;
            echo json_encode([
                'ok' => true,
                'indice_categoria' => (int) $seleccion['indice'],
                'pregunta' => (string) $datosPreguntaRuleta['pregunta']['pregunta'],
                'imagen' => $imagenPregunta,
                'opciones' => array_map(static fn(array $opcion): array => [
                    'id' => (int) $opcion['id_opcion'],
                    'texto' => (string) $opcion['texto'],
                    'imagen' => !empty($opcion['imagen'])
                        ? '../../public/assets/img/preguntas/' . basename((string) $opcion['imagen'])
                        : null,
                ], $datosPreguntaRuleta['opciones']),
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            exit;
        }

        if (!empty($estadoRuleta['terminado']) || empty($estadoRuleta['actual']) || !is_array($estadoRuleta['actual'])) {
            throw new DomainException('Gira la ruleta para recibir una pregunta.');
        }
        $idOpcion = filter_var($_POST['opcion'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actualRuleta = $estadoRuleta['actual'];
        if ($idOpcion === false || !in_array((int) $idOpcion, $actualRuleta['opciones'], true)) {
            throw new InvalidArgumentException('Selecciona una de las respuestas mostradas.');
        }
        $correcta = (int) $idOpcion === (int) $actualRuleta['correcta'];
        $estadoRuleta['usadas'][] = (int) $actualRuleta['pregunta'];
        $estadoRuleta['resultados'][] = $correcta;
        if ($correcta) {
            $estadoRuleta['aciertos']++;
        } else {
            $estadoRuleta['vidas']--;
        }
        $estadoRuleta['actual'] = null;
        $preguntasRespondidas = count($estadoRuleta['resultados']);
        $maxPreguntas = (int) ($estadoRuleta['max_preguntas'] ?? JuegoActividad::RULETA_PREGUNTAS_DEFAULT);
        $limiteAlcanzado = $preguntasRespondidas >= $maxPreguntas;
        $hayPendientes = false;
        foreach ($estadoRuleta['preguntas_por_tema'] as $ids) {
            if (array_diff($ids, $estadoRuleta['usadas']) !== []) {
                $hayPendientes = true;
                break;
            }
        }
        $estadoRuleta['terminado'] = $estadoRuleta['vidas'] <= 0 || $limiteAlcanzado || !$hayPendientes;
        $_SESSION[$ruletaClaveSesion] = $estadoRuleta;
        echo json_encode([
            'ok' => true,
            'correcta' => $correcta,
            'opcion_correcta' => (int) $actualRuleta['correcta'],
            'explicacion' => (string) $actualRuleta['explicacion'],
            'vidas' => (int) $estadoRuleta['vidas'],
            'aciertos' => (int) $estadoRuleta['aciertos'],
            'preguntas_respondidas' => $preguntasRespondidas,
            'max_preguntas' => $maxPreguntas,
            'limite_alcanzado' => $limiteAlcanzado,
            'terminado' => (bool) $estadoRuleta['terminado'],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['ajax'] ?? '') === 'memorama'
    && $resultado === null
) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf_juego'], $token)) {
            throw new InvalidArgumentException('La sesión expiró. Recarga la actividad.');
        }
        if ($plazoVencido) {
            throw new DomainException('El plazo de esta actividad ya venció.');
        }
        $estadoMemorama = $_SESSION[$memoramaClaveSesion] ?? null;
        $primera = filter_var($_POST['primera'] ?? null, FILTER_VALIDATE_INT);
        $segunda = filter_var($_POST['segunda'] ?? null, FILTER_VALIDATE_INT);
        if (!is_array($estadoMemorama) || $primera === false || $segunda === false || $primera === $segunda) {
            throw new InvalidArgumentException('Selecciona dos cartas distintas.');
        }
        $mapa = $estadoMemorama['mapa'] ?? [];
        $encontradas = $estadoMemorama['cartas_encontradas'] ?? [];
        if (!array_key_exists($primera, $mapa) || !array_key_exists($segunda, $mapa)
            || in_array($primera, $encontradas, true) || in_array($segunda, $encontradas, true)) {
            throw new InvalidArgumentException('Una de las cartas ya fue encontrada.');
        }
        $correcta = $mapa[$primera] === $mapa[$segunda];
        if ($correcta) {
            $estadoMemorama['parejas_encontradas'][] = (int) $mapa[$primera];
            $estadoMemorama['cartas_encontradas'][] = $primera;
            $estadoMemorama['cartas_encontradas'][] = $segunda;
            $_SESSION[$memoramaClaveSesion] = $estadoMemorama;
        }
        echo json_encode([
            'ok' => true,
            'correcta' => $correcta,
            'encontradas' => count($estadoMemorama['parejas_encontradas'] ?? []),
            'total' => count($elementos),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['ajax'] ?? '') === 'ahorcado'
    && $resultado === null
) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf_juego'], $token)) {
            throw new InvalidArgumentException('La sesión expiró. Recarga la actividad.');
        }
        if ($plazoVencido || !is_array($estadoAhorcado)) {
            throw new DomainException('La actividad ya no está disponible.');
        }
        if (!empty($estadoAhorcado['terminado']) || !empty($estadoAhorcado['ronda_terminada'])) {
            throw new DomainException('Continúa con el siguiente reto.');
        }

        $ronda = (int) $estadoAhorcado['ronda_actual'];
        $indice = (int) $estadoAhorcado['indice'];
        $letra = $_POST['letra'] ?? '';
        $normalizada = is_string($letra) ? JuegoActividad::normalizarPalabra($letra) : '';
        if (strlen($normalizada) !== 1) {
            throw new InvalidArgumentException('Selecciona una letra válida.');
        }
        if (in_array($normalizada, $estadoAhorcado['letras'], true)) {
            throw new InvalidArgumentException('Ya elegiste esa letra.');
        }

        $estadoAhorcado['letras'][] = $normalizada;
        $palabraAhorcado = (string) $elementos[$indice]['palabra'];
        if (!str_contains($palabraAhorcado, $normalizada)) {
            $estadoAhorcado['errores']++;
        }
        $estadoAhorcado['ganado'] = count(array_diff(
            array_unique(str_split($palabraAhorcado)),
            $estadoAhorcado['letras']
        )) === 0;
        $letrasRonda = $estadoAhorcado['letras'];
        $erroresRonda = (int) $estadoAhorcado['errores'];
        $rondaTerminada = $estadoAhorcado['ganado'] || $estadoAhorcado['errores'] >= 6;
        $proximaPista = null;
        $proximaLongitud = null;

        if ($rondaTerminada) {
            $estadoAhorcado['resultados'][$indice] = (bool) $estadoAhorcado['ganado'];
            if ($ronda + 1 >= count($estadoAhorcado['indices'])) {
                $estadoAhorcado['ronda_terminada'] = true;
                $estadoAhorcado['terminado'] = true;
            } else {
                $siguienteIndice = (int) $estadoAhorcado['indices'][$ronda + 1];
                $proximaPista = (string) $elementos[$siguienteIndice]['pista'];
                $proximaLongitud = strlen((string) $elementos[$siguienteIndice]['palabra']);
                $estadoAhorcado['ronda_actual'] = $ronda + 1;
                $estadoAhorcado['indice'] = $siguienteIndice;
                $estadoAhorcado['letras'] = [];
                $estadoAhorcado['errores'] = 0;
                $estadoAhorcado['ronda_terminada'] = false;
                $estadoAhorcado['ganado'] = false;
            }
        }
        $_SESSION[$ahorcadoClaveSesion] = $estadoAhorcado;

        $progreso = [];
        foreach (str_split($palabraAhorcado) as $caracter) {
            $progreso[] = in_array($caracter, $letrasRonda, true)
                ? $caracter
                : ($rondaTerminada && !$estadoAhorcado['resultados'][$indice] ? $caracter : '_');
        }
        echo json_encode([
            'ok' => true,
            'progreso' => $progreso,
            'errores' => $erroresRonda,
            'ronda_terminada' => $rondaTerminada,
            'partida_terminada' => (bool) $estadoAhorcado['terminado'],
            'ganado' => (bool) $estadoAhorcado['resultados'][$indice],
            'ganadas' => count(array_filter($estadoAhorcado['resultados'])),
            'ronda' => $ronda + 1,
            'total_rondas' => count($estadoAhorcado['indices']),
            'indice_siguiente' => (int) $estadoAhorcado['indice'],
            'pista_siguiente' => $proximaPista,
            'longitud_siguiente' => $proximaLongitud,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['ajax'] ?? '') === 'relacionar'
    && $resultado === null
) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf_juego'], $token)) {
            throw new InvalidArgumentException('La sesión expiró. Recarga la actividad.');
        }
        if ($plazoVencido || $formato !== JuegoActividad::RELACIONAR) {
            throw new DomainException('Esta actividad ya no está disponible para comprobar.');
        }
        $estadoRelacionar = $_SESSION[$relacionarClaveSesion] ?? null;
        if (!is_array($estadoRelacionar)) {
            throw new InvalidArgumentException('Las opciones de esta actividad expiraron. Recarga la página.');
        }
        $enviadas = is_array($_POST['respuestas'] ?? null) ? $_POST['respuestas'] : [];
        $correctas = array_fill(0, count($elementos), false);
        foreach ($elementos as $indice => $_item) {
            $seleccion = $enviadas[$indice] ?? null;
            $esperada = $estadoRelacionar['respuesta_por_elemento'][$indice] ?? '';
            $correctas[$indice] = is_string($seleccion)
                && is_string($esperada)
                && $esperada !== ''
                && hash_equals($esperada, $seleccion);
        }
        echo json_encode([
            'ok' => true,
            'correctas' => $correctas,
            'cantidad_correctas' => count(array_filter($correctas)),
            'total' => count($correctas),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $resultado === null) {
    try {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf_juego'], $token)) {
            throw new InvalidArgumentException('La sesión del juego expiró. Recarga la página.');
        }
        if ($plazoVencido) {
            throw new DomainException('El plazo de esta actividad ya venció.');
        }
        $jsonIntento = $_POST['intento'] ?? '';
        if (!is_string($jsonIntento) || strlen($jsonIntento) > 30000) {
            throw new InvalidArgumentException('No se pudo leer el resultado del juego.');
        }
        $intento = json_decode($jsonIntento, true);
        if (!is_array($intento)) {
            throw new InvalidArgumentException('El resultado enviado no tiene un formato válido.');
        }
        if ($formato === JuegoActividad::RULETA) {
            $estadoRuleta = $_SESSION[$ruletaClaveSesion] ?? null;
            if (!is_array($estadoRuleta) || empty($estadoRuleta['terminado']) || !empty($estadoRuleta['actual'])) {
                throw new InvalidArgumentException('Termina la partida de la ruleta antes de guardar el puntaje.');
            }
            $intento = ['resultados' => $estadoRuleta['resultados'] ?? []];
        }
        if ($formato === JuegoActividad::AHORCADO) {
            if (
                !is_array($estadoAhorcado)
                || empty($estadoAhorcado['terminado'])
            ) {
                throw new InvalidArgumentException('Completa los tres retos del ahorcado antes de guardar el puntaje.');
            }
            $intento['rondas'] = $estadoAhorcado['resultados'];
        }
        if ($formato === JuegoActividad::MEMORAMA) {
            $estadoMemorama = $_SESSION[$memoramaClaveSesion] ?? null;
            if (!is_array($estadoMemorama)) {
                throw new InvalidArgumentException('El tablero del memorama expiró. Recarga la actividad.');
            }
            $intento['encontradas'] = $estadoMemorama['parejas_encontradas'] ?? [];
        }
        if ($formato === JuegoActividad::RELACIONAR) {
            $estadoRelacionar = $_SESSION[$relacionarClaveSesion] ?? null;
            if (!is_array($estadoRelacionar)) {
                throw new InvalidArgumentException('Las opciones de esta actividad expiraron. Recarga la página.');
            }
            $respuestasEnviadas = is_array($intento['respuestas'] ?? null) ? $intento['respuestas'] : [];
            $intento['respuestas'] = [];
            foreach ($elementos as $indice => $_item) {
                $tokenOpcion = $respuestasEnviadas[$indice] ?? '';
                $intento['respuestas'][$indice] = is_string($tokenOpcion)
                    && hash_equals((string) ($estadoRelacionar['respuesta_por_elemento'][$indice] ?? ''), $tokenOpcion)
                        ? $indice
                        : -1;
            }
        }

        $correctas = JuegoActividad::evaluar($formato, $configuracion, $intento);
        $cantidadCorrectas = count(array_filter($correctas));
        $total = count($correctas);
        $respuestas = array_map(
            static fn(bool $correcta): array => ['correcta' => $correcta, 'puntos' => 1],
            $correctas
        );
        $controladorResultado = new ResultadoController(null, null, $db);
        $idResultado = $controladorResultado->registrarResultado(
            $idUsuario,
            (int) $idActividad,
            $respuestas,
            [
                'puntaje_total' => $total,
                'total_preguntas' => $total,
                'umbral_aprobacion' => (float) ($actividad['puntaje_minimo'] ?? 70),
            ]
        );
        $consulta = $db->prepare('SELECT * FROM resultados WHERE id_resultado = ? AND id_usuario = ?');
        $consulta->execute([$idResultado, $idUsuario]);
        $resultado = $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
        if (is_array($resultado)) {
            $reaccionChatbot = ($resultado['estado'] ?? '') === 'Aprobado' ? 'celebrar' : 'animar';
        }
    } catch (Throwable $exception) {
        if ($exception instanceof DomainException || $exception instanceof InvalidArgumentException) {
            $error = $exception->getMessage();
        } else {
            error_log('BeatCell - resultado de juego: ' . $exception->getMessage());
            $error = 'No se pudo guardar el resultado. Inténtalo nuevamente.';
        }
        $consulta = $db->prepare('SELECT * FROM resultados WHERE id_usuario = ? AND id_actividad = ? LIMIT 1');
        $consulta->execute([$idUsuario, (int) $idActividad]);
        $resultado = $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

$datosCliente = $configuracion;
if (in_array($formato, [JuegoActividad::AHORCADO, JuegoActividad::RELACIONAR, JuegoActividad::RULETA], true)) {
    unset($datosCliente['items']);
    if ($formato === JuegoActividad::RULETA) {
        $datosCliente = [
            'secciones' => $categoriasRuleta,
            'max_preguntas' => (int) ($estadoRuleta['max_preguntas'] ?? JuegoActividad::RULETA_PREGUNTAS_DEFAULT),
        ];
    }
} elseif ($formato === JuegoActividad::MEMORAMA) {
    $datosCliente = [
        'cartas' => $cartasMemoramaPublicas,
        'cartas_encontradas' => $_SESSION[$memoramaClaveSesion]['cartas_encontradas'] ?? [],
        'total_parejas' => count($elementos),
    ];
} elseif ($formato === JuegoActividad::SOPA) {
    unset($datosCliente['ubicaciones']);
}
$datosJs = json_encode($datosCliente, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$indicePalabra = (int) ($estadoAhorcado['indice'] ?? 0);
$palabraSeleccionada = $formato === JuegoActividad::AHORCADO
    ? (string) ($elementos[$indicePalabra]['palabra'] ?? '')
    : '';
$letrasAhorcado = is_array($estadoAhorcado['letras'] ?? null) ? $estadoAhorcado['letras'] : [];
$numeroRondaAhorcado = (int) ($estadoAhorcado['ronda_actual'] ?? 0) + 1;
$totalRondasAhorcado = count($estadoAhorcado['indices'] ?? []);
$rondasGanadasAhorcado = count(array_filter($estadoAhorcado['resultados'] ?? []));
$progresoAhorcado = $palabraSeleccionada === ''
    ? ''
    : implode(' ', array_map(
        static fn(string $letra): string => in_array($letra, $letrasAhorcado, true)
            || (!empty($estadoAhorcado['terminado']) && empty($estadoAhorcado['ganado']))
                ? $letra
                : '_',
        str_split($palabraSeleccionada)
    ));
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($actividad['titulo']) ?> | BeatCell</title>
    <link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/juegos.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/juegos.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/resultado-mascota.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/resultado-mascota.css') ?>">
    <?php if (($actividad['formato'] ?? '') === JuegoActividad::RULETA): ?>
        <script defer src="../../public/assets/js/ruleta-actividad.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/ruleta-actividad.js') ?>"></script>
    <?php endif; ?>
</head>
<body>
<?php require __DIR__ . '/_navegacion.php'; ?>
<main class="juego-pagina">
    <a class="juego-volver" href="actividades.php">&larr; Volver a actividades</a>
    <header class="juego-encabezado">
        <p class="juego-etiqueta"><?= e(JuegoActividad::etiqueta($formato)) ?> · <?= e($actividad['tipo']) ?></p>
        <h1><?= e($actividad['titulo']) ?></h1>
        <?php if (!empty($actividad['descripcion'])): ?><p><?= e($actividad['descripcion']) ?></p><?php endif; ?>
    </header>

    <?php if ($error !== ''): ?><p class="juego-mensaje juego-error" role="alert"><?= e($error) ?></p><?php endif; ?>

    <?php if ($resultado): ?>
        <section class="juego-resultado juego-resultado--mascota" aria-live="polite">
            <?php require __DIR__ . '/_mascota_resultado.php'; ?>
            <p class="juego-etiqueta">Resultado guardado</p>
            <h2><?= e($resultado['estado']) ?></h2>
            <p class="juego-puntaje"><?= (int) $resultado['puntaje_obtenido'] ?> de <?= (int) $resultado['puntaje_total'] ?></p>
            <p>Obtuviste <?= e(number_format((float) $resultado['porcentaje'], 1)) ?>% en esta actividad.</p>
            <a class="juego-boton" href="curso.php?id=<?= (int) $actividad['id_curso'] ?>">Volver al curso</a>
        </section>
    <?php elseif ($plazoVencido): ?>
        <p class="juego-mensaje juego-error" role="status">El plazo para resolver esta actividad ya venció.</p>
    <?php else: ?>
        <?php if ($formato === JuegoActividad::RELACIONAR): ?>
            <section class="juego-tarjeta relacionar-juego" data-total-parejas="<?= count($elementos) ?>">
                <header class="relacionar-encabezado">
                    <div>
                        <p class="juego-etiqueta">Reto 3</p>
                        <h2>Relacionar conceptos</h2>
                        <p>Selecciona un elemento de cada columna para unirlos con una línea. Toca una opción unida para cambiar su conexión.</p>
                    </div>
                    <button class="relacionar-reiniciar" id="reiniciar-relacionar" type="button">Reiniciar</button>
                </header>
                <div class="relacionar-tablero" id="tablero-relacionar">
                    <svg class="relacionar-lineas" id="lineas-relacionar" aria-hidden="true"></svg>
                    <div class="relacionar-columnas">
                        <div>
                            <h3>Concepto o componente</h3>
                            <div class="lista-relacionar" id="columna-conceptos">
                                <?php foreach ($elementos as $indice => $item): ?>
                                    <button class="opcion-relacionar" type="button" data-id-concepto="<?= (int) $indice ?>" aria-pressed="false"><?= e($item['a']) ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div>
                            <h3>Definición o función</h3>
                            <div class="lista-relacionar" id="columna-funciones">
                                <?php foreach ($opcionesRelacionar as $opcion): ?>
                                    <button class="opcion-relacionar" type="button" data-token-funcion="<?= e($opcion['token']) ?>" aria-pressed="false"><?= e($opcion['texto']) ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <footer class="relacionar-pie">
                    <p class="juego-mensaje" id="mensaje-relacionar" aria-live="polite">Has unido 0 de <?= count($elementos) ?> parejas.</p>
                    <button class="juego-boton" id="comprobar-relacionar" type="button">Comprobar resultado</button>
                </footer>
            </section>
        <?php elseif ($formato === JuegoActividad::MEMORAMA): ?>
            <section class="juego-tarjeta">
                <p>Voltea dos cartas y relaciona cada imagen con el concepto o descripción correspondiente.</p>
                <div class="memorama-tablero" id="tablero-memorama" aria-label="Tablero de memorama"></div>
                <p class="juego-mensaje" id="estado-memorama" aria-live="polite">Elige dos cartas para encontrar una pareja.</p>
            </section>
        <?php elseif ($formato === JuegoActividad::AHORCADO): ?>
            <section
                class="juego-tarjeta ahorcado-juego"
                data-indice="<?= $indicePalabra ?>"
                data-ronda="<?= $numeroRondaAhorcado ?>"
                data-total-rondas="<?= $totalRondasAhorcado ?>"
                data-rondas-ganadas="<?= $rondasGanadasAhorcado ?>"
                data-letras="<?= e(json_encode($letrasAhorcado)) ?>"
                data-longitud="<?= strlen($palabraSeleccionada) ?>"
                data-errores="<?= (int) ($estadoAhorcado['errores'] ?? 0) ?>"
                data-terminado="<?= !empty($estadoAhorcado['terminado']) ? '1' : '0' ?>"
                data-ganado="<?= !empty($estadoAhorcado['ganado']) ? '1' : '0' ?>"
            >
                <p class="ahorcado-estadistica" id="ronda-ahorcado">Reto <?= $numeroRondaAhorcado ?> de <?= $totalRondasAhorcado ?> · Errores: <?= (int) ($estadoAhorcado['errores'] ?? 0) ?> de 6</p>
                <p id="pista-ahorcado" class="ahorcado-pista">Pista: <?= e($elementos[$indicePalabra]['pista'] ?? '') ?></p>
                <p class="ahorcado-progreso" id="palabra-ahorcado" aria-label="Palabra oculta"><?= e($progresoAhorcado) ?></p>
                <p id="estado-ahorcado" class="juego-mensaje" aria-live="polite">Elige una letra para comenzar.</p>
                <div class="ahorcado-teclado" id="teclado-ahorcado" aria-label="Letras"></div>
                <button class="juego-boton" type="button" id="continuar-ahorcado" <?= empty($estadoAhorcado['terminado']) ? 'hidden' : '' ?>>Guardar resultado</button>
            </section>
        <?php elseif ($formato === JuegoActividad::SOPA): ?>
            <section class="juego-tarjeta">
                <p>Selecciona el inicio y el final de cada término. Las palabras pueden aparecer en varias direcciones.</p>
                <div class="sopa-layout">
                    <div class="sopa-tablero" id="tablero-sopa" style="grid-template-columns: repeat(<?= count($configuracion['grid'][0] ?? []) ?>, minmax(0, 1fr))" aria-label="Sopa de letras">
                        <?php foreach (($configuracion['grid'] ?? []) as $r => $fila): ?>
                            <?php foreach ($fila as $c => $letra): ?>
                                <button class="sopa-celda" type="button" data-r="<?= (int) $r ?>" data-c="<?= (int) $c ?>" aria-label="Fila <?= (int) $r + 1 ?>, columna <?= (int) $c + 1 ?>, <?= e($letra) ?>"><?= e($letra) ?></button>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </div>
                    <div>
                        <h2>Encuentra estos términos</h2>
                        <ul class="sopa-terminos" id="terminos-sopa">
                            <?php foreach ($elementos as $indice => $item): ?>
                                <li data-termino="<?= (int) $indice ?>"><?= e($item['pista'] ?? $item['texto']) ?> (<?= strlen((string) $item['palabra']) ?> letras)</li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="juego-mensaje" id="estado-sopa" aria-live="polite">Encontrados: 0 de <?= count($elementos) ?></p>
                    </div>
                </div>
            </section>
        <?php elseif ($formato === JuegoActividad::RULETA): ?>
            <section class="juego-tarjeta ruleta-juego">
                <header class="ruleta-encabezado">
                    <div>
                        <p class="juego-etiqueta">Reto · Ruleta</p>
                        <h2>Ruleta de preguntas</h2>
                        <p>Gira, responde la pregunta del tema que salga y cuida tus tres vidas.</p>
                    </div>
                    <div class="ruleta-marcador">
                        <span>Aciertos <strong id="aciertos-ruleta">0</strong></span>
                        <span>Vidas <strong id="vidas-ruleta" aria-label="3 de 3 vidas">♥♥♥</strong></span>
                        <span>Preguntas <strong id="preguntas-respondidas-ruleta">0</strong>/<strong id="max-preguntas-ruleta"><?= (int) ($estadoRuleta['max_preguntas'] ?? JuegoActividad::RULETA_PREGUNTAS_DEFAULT) ?></strong></span>
                    </div>
                </header>
                <div class="ruleta-contenido">
                    <div class="ruleta-zona">
                        <div class="ruleta-caja">
                            <span class="ruleta-puntero" aria-hidden="true"></span>
                            <svg class="ruleta-disco" id="disco-ruleta" viewBox="-110 -110 220 220" role="img" aria-label="Ruleta de temas"></svg>
                        </div>
                        <ul class="ruleta-leyenda" id="leyenda-ruleta" aria-label="Temas de preguntas"></ul>
                        <button class="juego-boton" id="girar-ruleta" type="button">Girar la ruleta</button>
                    </div>
                    <div class="ruleta-pregunta" aria-live="polite">
                        <span class="ruleta-categoria" id="categoria-ruleta" hidden></span>
                        <p class="ruleta-texto" id="texto-ruleta">Gira la ruleta para recibir tu primera pregunta.</p>
                        <img class="ruleta-imagen-pregunta" id="imagen-pregunta-ruleta" alt="" hidden>
                        <div class="ruleta-opciones" id="opciones-ruleta"></div>
                        <p class="juego-mensaje" id="mensaje-ruleta" aria-live="polite">Tienes 3 vidas. Cada respuesta incorrecta te quita una.</p>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <form method="post" class="juego-formulario" id="formulario-juego">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_juego']) ?>">
            <input type="hidden" name="accion" value="completar">
            <input type="hidden" name="intento" id="intento-juego" value="">
            <button class="juego-boton" type="submit" id="calificar-juego" <?= in_array($formato, [JuegoActividad::AHORCADO, JuegoActividad::RELACIONAR, JuegoActividad::RULETA], true) ? 'hidden' : '' ?>>Finalizar y guardar puntaje</button>
        </form>
    <?php endif; ?>
</main>
<script type="application/json" id="configuracion-juego"><?= $datosJs ?></script>
<script>
(function () {
    const config = JSON.parse(document.getElementById('configuracion-juego').textContent);
    const formato = <?= json_encode($formato) ?>;
    const formulario = document.getElementById('formulario-juego');
    if (!formulario) return;
    const campoIntento = document.getElementById('intento-juego');
    const botonCalificar = document.getElementById('calificar-juego');
    let intento = {};

    if (formato === 'relacionar') {
        const zona = document.querySelector('.relacionar-juego');
        const tablero = document.getElementById('tablero-relacionar');
        const lineasSvg = document.getElementById('lineas-relacionar');
        const estado = document.getElementById('mensaje-relacionar');
        const botonComprobar = document.getElementById('comprobar-relacionar');
        const botonReiniciar = document.getElementById('reiniciar-relacionar');
        const conceptos = Array.from(document.querySelectorAll('[data-id-concepto]'));
        const funciones = Array.from(document.querySelectorAll('[data-token-funcion]'));
        const total = Number(zona.dataset.totalParejas);
        const uniones = new Map();
        let resultados = new Map();
        let conceptoElegido = null;
        let funcionElegida = null;
        const svgNs = 'http://www.w3.org/2000/svg';
        intento.respuestas = {};

        function guardarRespuestas() {
            intento.respuestas = {};
            uniones.forEach((token, concepto) => {
                intento.respuestas[concepto] = token;
            });
        }

        function quitarUnionConcepto(id) {
            if (uniones.has(id)) return uniones.delete(id);
            return false;
        }

        function quitarUnionFuncion(token) {
            for (const [concepto, funcion] of uniones) {
                if (funcion === token) return uniones.delete(concepto);
            }
            return false;
        }

        function actualizarOpciones() {
            const funcionesUnidas = new Set(uniones.values());
            conceptos.forEach((boton) => {
                const id = boton.dataset.idConcepto;
                const unido = uniones.has(id);
                const resultado = resultados.get(id);
                boton.classList.toggle('seleccionada', conceptoElegido === id);
                boton.classList.toggle('unida', unido && resultado === undefined);
                boton.classList.toggle('correcta', unido && resultado === true);
                boton.classList.toggle('incorrecta', unido && resultado === false);
                boton.setAttribute('aria-pressed', String(conceptoElegido === id));
            });
            funciones.forEach((boton) => {
                const token = boton.dataset.tokenFuncion;
                const concepto = [...uniones].find(([, funcion]) => funcion === token)?.[0];
                const unido = funcionesUnidas.has(token);
                const resultado = concepto === undefined ? undefined : resultados.get(concepto);
                boton.classList.toggle('seleccionada', funcionElegida === token);
                boton.classList.toggle('unida', unido && resultado === undefined);
                boton.classList.toggle('correcta', unido && resultado === true);
                boton.classList.toggle('incorrecta', unido && resultado === false);
                boton.setAttribute('aria-pressed', String(funcionElegida === token));
            });
        }

        function dibujarLineas() {
            lineasSvg.replaceChildren();
            const base = tablero.getBoundingClientRect();
            if (!base.width || !base.height) return;
            lineasSvg.setAttribute('viewBox', '0 0 ' + base.width + ' ' + base.height);

            uniones.forEach((token, concepto) => {
                const origen = tablero.querySelector('[data-id-concepto="' + concepto + '"]');
                const destino = tablero.querySelector('[data-token-funcion="' + token + '"]');
                if (!origen || !destino) return;
                const a = origen.getBoundingClientRect();
                const b = destino.getBoundingClientRect();
                const x1 = a.right - base.left;
                const y1 = a.top + a.height / 2 - base.top;
                const x2 = b.left - base.left;
                const y2 = b.top + b.height / 2 - base.top;
                const curva = (x2 - x1) / 2;
                const grupo = document.createElementNS(svgNs, 'g');
                grupo.classList.add('linea-relacion');
                if (resultados.get(concepto) === true) grupo.classList.add('correcta');
                if (resultados.get(concepto) === false) grupo.classList.add('incorrecta');
                const trazo = document.createElementNS(svgNs, 'path');
                trazo.setAttribute('d', 'M ' + x1 + ' ' + y1 + ' C ' + (x1 + curva) + ' ' + y1 + ', ' + (x2 - curva) + ' ' + y2 + ', ' + x2 + ' ' + y2);
                grupo.appendChild(trazo);
                [[x1, y1], [x2, y2]].forEach(([x, y]) => {
                    const punto = document.createElementNS(svgNs, 'circle');
                    punto.setAttribute('cx', String(x));
                    punto.setAttribute('cy', String(y));
                    punto.setAttribute('r', '5');
                    grupo.appendChild(punto);
                });
                lineasSvg.appendChild(grupo);
            });
        }

        function actualizarMensaje() {
            let mensaje = 'Has unido ' + uniones.size + ' de ' + total + ' parejas.';
            if (conceptoElegido !== null) mensaje += ' Ahora elige su definición en la columna derecha.';
            if (funcionElegida !== null) mensaje += ' Ahora elige el concepto en la columna izquierda.';
            estado.textContent = mensaje;
        }

        function cambiarSeleccion(boton, tipo) {
            const esConcepto = tipo === 'concepto';
            const id = esConcepto ? boton.dataset.idConcepto : boton.dataset.tokenFuncion;
            const estabaUnida = esConcepto ? quitarUnionConcepto(id) : quitarUnionFuncion(id);
            if (estabaUnida) {
                resultados.clear();
                document.getElementById('calificar-juego').hidden = true;
                conceptoElegido = esConcepto ? id : null;
                funcionElegida = esConcepto ? null : id;
            } else if (esConcepto) {
                conceptoElegido = conceptoElegido === id ? null : id;
            } else {
                funcionElegida = funcionElegida === id ? null : id;
            }

            if (conceptoElegido !== null && funcionElegida !== null) {
                uniones.set(conceptoElegido, funcionElegida);
                conceptoElegido = null;
                funcionElegida = null;
                resultados.clear();
                document.getElementById('calificar-juego').hidden = true;
            }
            guardarRespuestas();
            actualizarOpciones();
            actualizarMensaje();
            dibujarLineas();
        }

        conceptos.forEach((boton) => boton.addEventListener('click', () => cambiarSeleccion(boton, 'concepto')));
        funciones.forEach((boton) => boton.addEventListener('click', () => cambiarSeleccion(boton, 'funcion')));
        botonReiniciar.addEventListener('click', () => {
            uniones.clear();
            resultados.clear();
            conceptoElegido = null;
            funcionElegida = null;
            document.getElementById('calificar-juego').hidden = true;
            guardarRespuestas();
            actualizarOpciones();
            actualizarMensaje();
            dibujarLineas();
        });
        botonComprobar.addEventListener('click', async () => {
            if (uniones.size === 0) {
                estado.textContent = 'Une al menos una pareja antes de comprobar el resultado.';
                return;
            }
            const datos = new URLSearchParams({
                ajax: 'relacionar',
                csrf_token: formulario.querySelector('[name="csrf_token"]').value
            });
            uniones.forEach((token, concepto) => datos.append('respuestas[' + concepto + ']', token));
            botonComprobar.disabled = true;
            try {
                const respuesta = await fetch(window.location.href, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: datos.toString()
                }).then((r) => r.json());
                if (!respuesta.ok) throw new Error(respuesta.error || 'No se pudo comprobar el resultado.');
                resultados.clear();
                (respuesta.correctas || []).forEach((correcta, indice) => {
                    if (uniones.has(String(indice))) resultados.set(String(indice), Boolean(correcta));
                });
                const correctas = [...resultados.values()].filter(Boolean).length;
                estado.textContent = correctas + ' de ' + total + ' parejas correctas. Puedes corregir las uniones rojas o guardar tu resultado.';
                document.getElementById('calificar-juego').hidden = false;
                document.getElementById('calificar-juego').textContent = 'Guardar resultado';
                actualizarOpciones();
                dibujarLineas();
            } catch (error) {
                estado.textContent = error.message;
            } finally {
                botonComprobar.disabled = false;
            }
        });
        actualizarMensaje();
        if ('ResizeObserver' in window) new ResizeObserver(dibujarLineas).observe(tablero);
        else window.addEventListener('resize', dibujarLineas);
    }

    if (formato === 'memorama') {
        const tablero = document.getElementById('tablero-memorama');
        const estado = document.getElementById('estado-memorama');
        let abiertas = [];
        let bloqueado = false;
        const cartasEncontradas = new Set(config.cartas_encontradas || []);
        const token = formulario.querySelector('[name="csrf_token"]').value;
        function mostrarCarta(boton, carta) {
            boton.replaceChildren();
            if (carta.tipo === 'imagen' && carta.imagen) {
                const imagen = document.createElement('img');
                imagen.className = 'memorama-imagen-carta';
                imagen.src = carta.imagen;
                imagen.alt = '';
                imagen.draggable = false;
                const etiqueta = document.createElement('span');
                etiqueta.className = 'memorama-etiqueta-carta';
                etiqueta.textContent = carta.texto;
                boton.append(imagen, etiqueta);
                boton.setAttribute('aria-label', 'Imagen de ' + carta.texto);
                return;
            }
            const texto = document.createElement('span');
            texto.className = 'memorama-texto-carta';
            texto.textContent = carta.texto;
            boton.appendChild(texto);
            boton.setAttribute('aria-label', carta.texto);
        }
        config.cartas.forEach((carta) => {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'memorama-carta';
            boton.dataset.id = String(carta.id);
            boton.textContent = '?';
            boton.setAttribute('aria-label', 'Carta cerrada');
            if (cartasEncontradas.has(Number(carta.id))) {
                boton.dataset.encontrada = '1';
                boton.classList.add('encontrada');
                mostrarCarta(boton, carta);
            }
            boton.addEventListener('click', async () => {
                if (bloqueado || boton.dataset.abierta === '1' || boton.dataset.encontrada === '1') return;
                boton.dataset.abierta = '1';
                mostrarCarta(boton, carta);
                abiertas.push({boton, carta});
                if (abiertas.length < 2) return;
                bloqueado = true;
                const datos = new URLSearchParams({
                    ajax: 'memorama',
                    csrf_token: token,
                    primera: abiertas[0].carta.id,
                    segunda: abiertas[1].carta.id
                });
                try {
                    const respuesta = await fetch(window.location.href, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: datos.toString()
                    }).then((r) => r.json());
                    if (!respuesta.ok) throw new Error(respuesta.error || 'No se pudo validar esa pareja.');
                    if (respuesta.correcta) {
                        abiertas.forEach((item) => {
                            item.boton.dataset.encontrada = '1';
                            item.boton.classList.add('encontrada');
                            cartasEncontradas.add(Number(item.carta.id));
                        });
                        estado.textContent = 'Parejas encontradas: ' + respuesta.encontradas + ' de ' + respuesta.total;
                    } else {
                        await new Promise((resolver) => window.setTimeout(resolver, 750));
                        abiertas.forEach((item) => {
                            item.boton.dataset.abierta = '0';
                            item.boton.textContent = '?';
                            item.boton.setAttribute('aria-label', 'Carta cerrada');
                        });
                    }
                } catch (error) {
                    estado.textContent = error.message;
                    abiertas.forEach((item) => {
                        item.boton.dataset.abierta = '0';
                        item.boton.textContent = '?';
                        item.boton.setAttribute('aria-label', 'Carta cerrada');
                    });
                }
                abiertas = [];
                bloqueado = false;
            });
            tablero.appendChild(boton);
        });
        estado.textContent = 'Parejas encontradas: ' + (cartasEncontradas.size / 2) + ' de ' + config.total_parejas;
    }
    if (formato === 'ahorcado') {
        const zona = document.querySelector('.ahorcado-juego');
        let indice = Number(zona.dataset.indice);
        let ronda = Number(zona.dataset.ronda);
        const totalRondas = Number(zona.dataset.totalRondas);
        const progreso = document.getElementById('palabra-ahorcado');
        const estado = document.getElementById('estado-ahorcado');
        const pista = document.getElementById('pista-ahorcado');
        const etiquetaRonda = document.getElementById('ronda-ahorcado');
        const teclado = document.getElementById('teclado-ahorcado');
        const boton = document.getElementById('continuar-ahorcado');
        const letras = new Set(JSON.parse(zona.dataset.letras || '[]'));
        let errores = Number(zona.dataset.errores || 0);
        let terminado = zona.dataset.terminado === '1';

        function actualizarEtiqueta() {
            etiquetaRonda.textContent = 'Reto ' + ronda + ' de ' + totalRondas + ' · Errores: ' + errores + ' de 6';
        }
        function finalizarPartida(ganadas) {
            terminado = true;
            estado.textContent = 'Retos completados. Aciertos: ' + ganadas + ' de ' + totalRondas + '.';
            boton.hidden = false;
            teclado.querySelectorAll('button').forEach((tecla) => tecla.disabled = true);
        }
        async function elegirLetra(letra, tecla) {
            if (terminado || tecla.disabled) return;
            tecla.disabled = true;
            const datos = new URLSearchParams({
                ajax: 'ahorcado',
                csrf_token: formulario.querySelector('[name="csrf_token"]').value,
                letra
            });
            try {
                const respuesta = await fetch(window.location.href, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: datos.toString()
                }).then((r) => r.json());
                if (!respuesta.ok) throw new Error(respuesta.error || 'No se pudo validar la letra.');
                if (!respuesta.ronda_terminada) {
                    letras.add(letra);
                    errores = Number(respuesta.errores);
                    progreso.textContent = respuesta.progreso.join(' ');
                    actualizarEtiqueta();
                    estado.textContent = 'Elige otra letra.';
                    return;
                }

                progreso.textContent = respuesta.progreso.join(' ');
                teclado.querySelectorAll('button').forEach((item) => item.disabled = true);
                if (respuesta.partida_terminada) {
                    finalizarPartida(Number(respuesta.ganadas));
                    return;
                }

                estado.textContent = respuesta.ganado
                    ? '¡Correcto! Pasamos al siguiente reto.'
                    : 'Se agotaron los intentos. La palabra era ' + respuesta.progreso.join('') + '.';
                window.setTimeout(() => {
                    indice = Number(respuesta.indice_siguiente);
                    ronda = Number(respuesta.ronda) + 1;
                    errores = 0;
                    letras.clear();
                    progreso.textContent = Array(Number(respuesta.longitud_siguiente)).fill('_').join(' ');
                    pista.textContent = 'Pista: ' + respuesta.pista_siguiente;
                    actualizarEtiqueta();
                    estado.textContent = 'Elige una letra para comenzar.';
                    teclado.querySelectorAll('button').forEach((item) => item.disabled = false);
                }, 1100);
            } catch (error) {
                tecla.disabled = false;
                estado.textContent = error.message;
            }
        }

        'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('').forEach((letra) => {
            const tecla = document.createElement('button');
            tecla.type = 'button';
            tecla.textContent = letra;
            tecla.disabled = letras.has(letra) || terminado;
            tecla.addEventListener('click', () => elegirLetra(letra, tecla));
            teclado.appendChild(tecla);
        });
        actualizarEtiqueta();
        if (terminado) finalizarPartida(Number(zona.dataset.rondasGanadas));
        boton.addEventListener('click', () => {
            intento = {rondas: []};
            campoIntento.value = JSON.stringify(intento);
            formulario.requestSubmit();
        });
    }
    if (formato === 'sopa_letras') {
        const tablero = document.getElementById('tablero-sopa');
        const celdas = Array.from(tablero.querySelectorAll('.sopa-celda'));
        const terminos = Array.from(document.querySelectorAll('[data-termino]'));
        const estado = document.getElementById('estado-sopa');
        const selecciones = [];
        let inicio = null;
        let encontradas = new Set();
        function evaluarRuta(primera, ultima) {
            const dr = ultima.r - primera.r;
            const dc = ultima.c - primera.c;
            const pasos = Math.max(Math.abs(dr), Math.abs(dc));
            if (pasos < 1 || (dr !== 0 && dc !== 0 && Math.abs(dr) !== Math.abs(dc))) return;
            const sr = Math.sign(dr), sc = Math.sign(dc), ruta = [];
            for (let i = 0; i <= pasos; i++) ruta.push({r: primera.r + sr * i, c: primera.c + sc * i});
            const palabra = ruta.map((coord) => tablero.querySelector('[data-r="' + coord.r + '"][data-c="' + coord.c + '"]').textContent).join('');
            const invertida = Array.from(palabra).reverse().join('');
            const indice = config.items.findIndex((item) => item.palabra === palabra || item.palabra === invertida);
            if (indice >= 0 && !encontradas.has(indice)) {
                encontradas.add(indice);
                selecciones.push(ruta);
                terminos[indice].classList.add('encontrado');
                ruta.forEach((coord) => tablero.querySelector('[data-r="' + coord.r + '"][data-c="' + coord.c + '"]').classList.add('seleccionada'));
                estado.textContent = 'Encontrados: ' + encontradas.size + ' de ' + config.items.length;
            }
        }
        celdas.forEach((celda) => celda.addEventListener('click', () => {
            const actual = {r: Number(celda.dataset.r), c: Number(celda.dataset.c)};
            if (inicio === null) {
                inicio = actual;
                celda.classList.add('inicio-seleccion');
            } else {
                evaluarRuta(inicio, actual);
                tablero.querySelector('.inicio-seleccion')?.classList.remove('inicio-seleccion');
                inicio = null;
            }
        }));
        intento.selecciones = selecciones;
    }

    formulario.addEventListener('submit', (evento) => {
        if (formato === 'memorama') intento.encontradas = [];
        if (formato === 'ruleta') intento.completado = true;
        campoIntento.value = JSON.stringify(intento);
        if (!campoIntento.value || campoIntento.value === '{}') {
            evento.preventDefault();
            return;
        }
        botonCalificar.disabled = true;
        botonCalificar.textContent = 'Guardando resultado…';
    });
})();
</script>
</body>
</html>
