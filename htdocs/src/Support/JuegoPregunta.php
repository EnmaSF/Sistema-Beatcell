<?php

declare(strict_types=1);

require_once __DIR__ . '/../Models/JuegoActividad.php';

/**
 * Lado servidor de las preguntas-juego que ve el estudiante dentro de actividad.php.
 *
 * Qué ve el navegador y qué NO:
 *  - relacionar: recibe los conceptos y las opciones con tokens firmados; nunca la pareja correcta.
 *  - memorama:   recibe las cartas con ids al azar; cada par se comprueba en el servidor (AJAX).
 *  - ahorcado:   recibe solo pista y longitud; cada letra se comprueba en el servidor (AJAX).
 *  - sopa:       recibe la rejilla y las pistas, pero no las posiciones; se califica al enviar.
 * El estado de memorama y ahorcado vive en $_SESSION, así que el puntaje no depende del navegador.
 */
final class JuegoPregunta
{
    private const PATRON_IMAGEN = '/^[a-f0-9]{32}\.(jpg|jpeg|png|gif|webp)$/';

    /** Secreto por sesión para firmar los tokens de "relacionar". */
    public static function secreto(): string
    {
        if (empty($_SESSION['juego_pregunta_secreto']) || !is_string($_SESSION['juego_pregunta_secreto'])) {
            $_SESSION['juego_pregunta_secreto'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['juego_pregunta_secreto'];
    }

    private static function config(array $pregunta): array
    {
        return JuegoActividad::decodificar(
            isset($pregunta['configuracion_juego']) ? (string) $pregunta['configuracion_juego'] : null
        ) ?? [];
    }

    private static function items(array $pregunta): array
    {
        $config = self::config($pregunta);
        return is_array($config['items'] ?? null) ? array_values($config['items']) : [];
    }

    /**
     * Prepara una pregunta-juego para mostrarla: crea el estado de sesión que haga falta
     * y devuelve únicamente los datos que el navegador puede conocer.
     *
     * @return array{tipo:string,instruccion:string,datos:array}
     */
    public static function preparar(array $pregunta, int $idActividad): array
    {
        $tipo = (string) ($pregunta['tipo'] ?? '');
        $id = (int) $pregunta['id_pregunta'];
        $items = self::items($pregunta);

        if ($tipo === JuegoActividad::RELACIONAR) {
            $secreto = self::secreto();
            $izquierda = [];
            $opciones = [];
            foreach ($items as $i => $item) {
                $izquierda[] = ['indice' => $i, 'texto' => (string) ($item['a'] ?? '')];
                $opciones[] = [
                    'token' => JuegoActividad::tokenRelacionar($id, $i, $secreto),
                    'texto' => (string) ($item['b'] ?? ''),
                ];
            }
            shuffle($opciones);
            return [
                'tipo' => $tipo,
                'instruccion' => 'Toca un concepto de la izquierda y su pareja de la derecha para unirlos con una línea.',
                'datos' => ['izquierda' => $izquierda, 'opciones' => $opciones],
            ];
        }

        if ($tipo === JuegoActividad::MEMORAMA) {
            $cartas = [];
            foreach ($items as $i => $item) {
                $imagen = is_string($item['imagen'] ?? null) && preg_match(self::PATRON_IMAGEN, $item['imagen'])
                    ? '../../public/assets/img/preguntas/' . $item['imagen']
                    : null;
                $cartas[] = ['pareja' => $i, 'texto' => (string) ($item['a'] ?? ''), 'imagen' => $imagen];
                $cartas[] = ['pareja' => $i, 'texto' => (string) ($item['b'] ?? ''), 'imagen' => null];
            }
            shuffle($cartas);
            // El id es la posición tras mezclar: no revela qué cartas forman pareja.
            $mapa = [];
            $publicas = [];
            foreach ($cartas as $posicion => $carta) {
                $mapa[$posicion] = $carta['pareja'];
                $publicas[] = [
                    'id' => $posicion,
                    'texto' => $carta['texto'],
                    'imagen' => $carta['imagen'],
                ];
            }
            $_SESSION['juegos_pregunta'][$idActividad][$id] = [
                'mapa' => $mapa,
                'encontradas' => [],
                'cartas_encontradas' => [],
            ];
            return [
                'tipo' => $tipo,
                'instruccion' => 'Voltea las cartas de dos en dos y encuentra todas las parejas.',
                'datos' => ['cartas' => $publicas, 'total' => count($items)],
            ];
        }

        if ($tipo === JuegoActividad::AHORCADO) {
            $item = $items[0] ?? [];
            $_SESSION['juegos_pregunta'][$idActividad][$id] = [
                'letras' => [],
                'errores' => 0,
                'ganado' => false,
                'terminado' => false,
            ];
            return [
                'tipo' => $tipo,
                'instruccion' => 'Adivina la palabra eligiendo letras. Tienes ' . JuegoActividad::AHORCADO_MAX_ERRORES . ' errores.',
                'datos' => [
                    'pista' => (string) ($item['pista'] ?? ''),
                    'longitud' => strlen((string) ($item['palabra'] ?? '')),
                    'max_errores' => JuegoActividad::AHORCADO_MAX_ERRORES,
                ],
            ];
        }

        if ($tipo === JuegoActividad::ANAGRAMA) {
            $palabras = [];
            foreach ($items as $i => $item) {
                $palabra = (string) ($item['palabra'] ?? '');
                $letras = str_split($palabra);
                // Se mezcla hasta que el orden sea distinto al original.
                for ($intento = 0; $intento < 20; $intento++) {
                    shuffle($letras);
                    if (implode('', $letras) !== $palabra) {
                        break;
                    }
                }
                $palabras[] = [
                    'indice' => $i,
                    'pista' => trim((string) ($item['pista'] ?? '')),
                    'letras' => $letras,
                    'longitud' => strlen($palabra),
                ];
            }
            return [
                'tipo' => $tipo,
                'instruccion' => 'Toca las letras en orden para formar cada palabra.',
                'datos' => ['palabras' => $palabras],
            ];
        }

        if ($tipo === JuegoActividad::CRUCIGRAMA) {
            $config = self::config($pregunta);
            $palabras = [];
            foreach (is_array($config['palabras'] ?? null) ? $config['palabras'] : [] as $lugar) {
                $item = $items[$lugar['indice']] ?? null;
                if (!is_array($item)) {
                    continue;
                }
                $longitud = strlen((string) ($item['palabra'] ?? ''));
                $pista = trim((string) ($item['pista'] ?? ''));
                $palabras[] = [
                    'numero' => (int) $lugar['numero'],
                    'fila' => (int) $lugar['fila'],
                    'col' => (int) $lugar['col'],
                    'dir' => $lugar['dir'] === 'v' ? 'v' : 'h',
                    'longitud' => $longitud,
                    'pista' => $pista !== '' ? $pista : 'Palabra de ' . $longitud . ' letras',
                ];
            }
            return [
                'tipo' => $tipo,
                'instruccion' => 'Completa el crucigrama con ayuda de las pistas. Las letras no se envían hasta que termines la actividad.',
                'datos' => [
                    'filas' => (int) ($config['filas'] ?? 0),
                    'columnas' => (int) ($config['columnas'] ?? 0),
                    'palabras' => $palabras,
                ],
            ];
        }

        if ($tipo === JuegoActividad::SOPA) {
            // Rejilla nueva en cada intento; las posiciones correctas solo viven en la sesión.
            $sopa = JuegoActividad::generarSopaAleatoria($items);
            $_SESSION['juegos_pregunta'][$idActividad][$id] = [
                'ubicaciones' => $sopa['ubicaciones'],
                'encontradas' => [],
            ];
            $terminos = [];
            foreach ($items as $item) {
                $pista = trim((string) ($item['pista'] ?? ''));
                $longitud = strlen((string) ($item['palabra'] ?? ''));
                $terminos[] = ($pista !== '' ? $pista . ' ' : '') . '(' . $longitud . ' letras)';
            }
            return [
                'tipo' => $tipo,
                'instruccion' => 'Encuentra los términos en la rejilla (pueden estar en cualquier dirección). Toca la primera y la última letra de cada uno.',
                'datos' => [
                    'rejilla' => $sopa['grid'],
                    'terminos' => $terminos,
                    'total' => count($items),
                ],
            ];
        }

        throw new InvalidArgumentException('El tipo de juego no es válido.');
    }

    /**
     * Califica una pregunta-juego con lo que envió el estudiante y el estado de sesión.
     * $entrada es null si el estudiante no interactuó con el juego.
     *
     * @return array{aciertos:int,total:int,resumen:string}
     */
    public static function evaluar(array $pregunta, ?string $entrada, int $idActividad): array
    {
        $tipo = (string) ($pregunta['tipo'] ?? '');
        $id = (int) $pregunta['id_pregunta'];
        $config = self::config($pregunta);
        $total = $tipo === JuegoActividad::AHORCADO ? 1 : count(self::items($pregunta));

        if ($entrada === null) {
            return ['aciertos' => 0, 'total' => $total, 'resumen' => ''];
        }

        $envio = [];
        if (in_array($tipo, [JuegoActividad::RELACIONAR, JuegoActividad::ANAGRAMA, JuegoActividad::CRUCIGRAMA], true)) {
            $decodificado = strlen($entrada) <= 20000 ? json_decode($entrada, true) : null;
            $envio = is_array($decodificado) ? $decodificado : [];
        }
        $estado = $_SESSION['juegos_pregunta'][$idActividad][$id] ?? null;

        return JuegoActividad::evaluarPregunta(
            $tipo,
            $config,
            $id,
            $envio,
            is_array($estado) ? $estado : null,
            self::secreto()
        );
    }

    /**
     * Atiende las comprobaciones AJAX del memorama y el ahorcado y termina la petición.
     * Si la petición no es de un juego, no hace nada y deja que actividad.php siga.
     */
    public static function manejarAjax(
        array $preguntas,
        ?array $temporizador,
        bool $yaRespondida,
        bool $plazoVencido,
        int $idActividad
    ): void {
        $accion = $_POST['ajax'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($accion, ['juego_memorama', 'juego_ahorcado', 'juego_sopa'], true)) {
            return;
        }

        header('Content-Type: application/json; charset=utf-8');
        try {
            $token = $_POST['token'] ?? '';
            if (
                $temporizador === null || $yaRespondida
                || !is_string($token) || !isset($temporizador['token'])
                || !hash_equals((string) $temporizador['token'], $token)
            ) {
                throw new DomainException('La sesión de la actividad venció. Vuelve a abrirla.');
            }
            if ($plazoVencido) {
                throw new DomainException('El plazo de esta actividad ya venció.');
            }

            $idPregunta = filter_var($_POST['id_pregunta'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $pregunta = null;
            foreach ($preguntas as $candidata) {
                if ($idPregunta !== false && (int) $candidata['id_pregunta'] === $idPregunta) {
                    $pregunta = $candidata;
                    break;
                }
            }
            $tipoEsperado = match ($accion) {
                'juego_memorama' => JuegoActividad::MEMORAMA,
                'juego_sopa' => JuegoActividad::SOPA,
                default => JuegoActividad::AHORCADO,
            };
            if ($pregunta === null || ($pregunta['tipo'] ?? '') !== $tipoEsperado) {
                throw new InvalidArgumentException('La pregunta no es válida.');
            }
            $estado = $_SESSION['juegos_pregunta'][$idActividad][$idPregunta] ?? null;
            if (!is_array($estado)) {
                throw new InvalidArgumentException('El juego expiró. Recarga la actividad.');
            }

            $respuesta = match ($accion) {
                'juego_memorama' => self::responderMemorama($pregunta, $estado),
                'juego_sopa' => self::responderSopa($pregunta, $estado),
                default => self::responderAhorcado($pregunta, $estado),
            };

            $_SESSION['juegos_pregunta'][$idActividad][$idPregunta] = $respuesta['estado'];
            echo json_encode(['ok' => true] + $respuesta['datos'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            http_response_code(400);
            $mensaje = ($e instanceof DomainException || $e instanceof InvalidArgumentException)
                ? $e->getMessage()
                : 'No se pudo comprobar la jugada.';
            if ($mensaje === 'No se pudo comprobar la jugada.') {
                error_log('BeatCell - juego en pregunta: ' . $e->getMessage());
            }
            echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    private static function responderMemorama(array $pregunta, array $estado): array
    {
        $primera = filter_var($_POST['primera'] ?? null, FILTER_VALIDATE_INT);
        $segunda = filter_var($_POST['segunda'] ?? null, FILTER_VALIDATE_INT);
        if ($primera === false || $segunda === false || $primera === $segunda) {
            throw new InvalidArgumentException('Selecciona dos cartas distintas.');
        }
        $mapa = is_array($estado['mapa'] ?? null) ? $estado['mapa'] : [];
        $halladas = is_array($estado['cartas_encontradas'] ?? null) ? $estado['cartas_encontradas'] : [];
        if (
            !array_key_exists($primera, $mapa) || !array_key_exists($segunda, $mapa)
            || in_array($primera, $halladas, true) || in_array($segunda, $halladas, true)
        ) {
            throw new InvalidArgumentException('Una de las cartas ya fue encontrada.');
        }

        $correcta = $mapa[$primera] === $mapa[$segunda];
        if ($correcta) {
            $estado['encontradas'][] = (int) $mapa[$primera];
            $estado['cartas_encontradas'][] = $primera;
            $estado['cartas_encontradas'][] = $segunda;
        }
        $total = count(self::items($pregunta));
        $encontradas = count(array_unique($estado['encontradas']));

        return [
            'estado' => $estado,
            'datos' => [
                'correcta' => $correcta,
                'encontradas' => $encontradas,
                'total' => $total,
                'completo' => $encontradas >= $total,
            ],
        ];
    }

    private static function responderSopa(array $pregunta, array $estado): array
    {
        $crudo = $_POST['seleccion'] ?? '';
        $lista = is_string($crudo) && strlen($crudo) <= 2000 ? json_decode($crudo, true) : null;
        if (!is_array($lista) || count($lista) < 2 || count($lista) > 20) {
            throw new InvalidArgumentException('La selección no es válida.');
        }
        $seleccion = [];
        foreach ($lista as $punto) {
            if (!is_array($punto) || !isset($punto['r'], $punto['c'])
                || !is_int($punto['r']) || !is_int($punto['c'])) {
                throw new InvalidArgumentException('La selección no es válida.');
            }
            $seleccion[] = [$punto['r'], $punto['c']];
        }

        $encontradas = is_array($estado['encontradas'] ?? null) ? $estado['encontradas'] : [];
        $ubicaciones = is_array($estado['ubicaciones'] ?? null) ? $estado['ubicaciones'] : [];
        $indice = JuegoActividad::comprobarSeleccionSopa($ubicaciones, $encontradas, $seleccion);
        if ($indice !== null) {
            $estado['encontradas'][] = $indice;
        }
        $total = count(self::items($pregunta));
        $cuantas = count(array_unique($estado['encontradas']));

        return [
            'estado' => $estado,
            'datos' => [
                'correcta' => $indice !== null,
                'indice' => $indice,
                'encontradas' => $cuantas,
                'total' => $total,
                'completo' => $cuantas >= $total,
            ],
        ];
    }

    private static function responderAhorcado(array $pregunta, array $estado): array
    {
        if (!empty($estado['terminado'])) {
            throw new DomainException('Este reto ya terminó.');
        }
        $item = self::items($pregunta)[0] ?? null;
        $palabra = is_array($item) ? (string) ($item['palabra'] ?? '') : '';
        if ($palabra === '') {
            throw new InvalidArgumentException('La palabra no está disponible.');
        }

        $letra = $_POST['letra'] ?? '';
        $normalizada = is_string($letra) ? JuegoActividad::normalizarPalabra($letra) : '';
        if (strlen($normalizada) !== 1) {
            throw new InvalidArgumentException('Selecciona una letra válida.');
        }
        if (in_array($normalizada, $estado['letras'], true)) {
            throw new InvalidArgumentException('Ya elegiste esa letra.');
        }

        $estado['letras'][] = $normalizada;
        $acierto = str_contains($palabra, $normalizada);
        if (!$acierto) {
            $estado['errores'] = (int) $estado['errores'] + 1;
        }
        $estado['ganado'] = count(array_diff(array_unique(str_split($palabra)), $estado['letras'])) === 0;
        $estado['terminado'] = $estado['ganado'] || $estado['errores'] >= JuegoActividad::AHORCADO_MAX_ERRORES;

        // Si perdió, se muestra la palabra completa; si no, solo las letras ya acertadas.
        $progreso = [];
        foreach (str_split($palabra) as $caracter) {
            $progreso[] = (in_array($caracter, $estado['letras'], true) || ($estado['terminado'] && !$estado['ganado']))
                ? $caracter
                : '_';
        }

        return [
            'estado' => $estado,
            'datos' => [
                'acierto' => $acierto,
                'progreso' => $progreso,
                'errores' => (int) $estado['errores'],
                'terminado' => (bool) $estado['terminado'],
                'ganado' => (bool) $estado['ganado'],
            ],
        ];
    }
}
