<?php

declare(strict_types=1);

/**
 * Reglas compartidas para configurar y evaluar actividades con juegos.
 */
final class JuegoActividad
{
    public const PREGUNTAS = 'preguntas';
    public const RELACIONAR = 'relacionar';
    public const MEMORAMA = 'memorama';
    public const AHORCADO = 'ahorcado';
    public const SOPA = 'sopa_letras';
    public const ANAGRAMA = 'anagrama';
    public const CRUCIGRAMA = 'crucigrama';
    public const RULETA = 'ruleta';
    public const RULETA_PREGUNTAS_MIN = 10;
    public const RULETA_PREGUNTAS_MAX = 20;
    public const RULETA_PREGUNTAS_DEFAULT = 10;

    public const FORMATOS = [
        self::PREGUNTAS,
        self::RELACIONAR,
        self::MEMORAMA,
        self::AHORCADO,
        self::SOPA,
        self::RULETA,
    ];

    public const ETIQUETAS = [
        self::PREGUNTAS => 'Cuestionario',
        self::RELACIONAR => 'Relacionar conceptos',
        self::MEMORAMA => 'Memorama',
        self::AHORCADO => 'Ahorcado electrónico',
        self::SOPA => 'Sopa de letras',
        self::RULETA => 'Ruleta de preguntas',
    ];

    /** Formatos que se ofrecen al crear una actividad nueva. Los juegos sueltos ahora son tipos de pregunta. */
    public const FORMATOS_CREABLES = [self::PREGUNTAS, self::RULETA];

    /** Juegos que se gestionan como un tipo de pregunta (preguntas.tipo). */
    public const TIPOS_PREGUNTA = [self::RELACIONAR, self::MEMORAMA, self::AHORCADO, self::SOPA, self::ANAGRAMA, self::CRUCIGRAMA];

    public const ETIQUETAS_PREGUNTA = [
        self::RELACIONAR => 'Relacionar conceptos',
        self::MEMORAMA => 'Memorama',
        self::AHORCADO => 'Ahorcado electrónico',
        self::SOPA => 'Sopa de letras',
        self::ANAGRAMA => 'Anagramas',
        self::CRUCIGRAMA => 'Crucigrama',
    ];

    /** [mínimo, máximo] de filas que admite cada juego dentro de una pregunta. */
    public const LIMITES_PREGUNTA = [
        self::RELACIONAR => [2, 6],
        self::MEMORAMA => [2, 8],
        self::AHORCADO => [1, 1],
        self::SOPA => [3, 8],
        self::ANAGRAMA => [1, 5],
        self::CRUCIGRAMA => [3, 8],
    ];

    public const AHORCADO_MAX_ERRORES = 6;

    /** Juegos con varios aciertos posibles: cada acierto vale 'puntos_por_acierto' (el ahorcado usa el campo Puntos normal). */
    public const TIPOS_PUNTOS_POR_ACIERTO = [self::RELACIONAR, self::MEMORAMA, self::SOPA, self::ANAGRAMA, self::CRUCIGRAMA];
    public const MAX_PUNTOS_ACIERTO = 100;

    public static function etiqueta(string $formato): string
    {
        return self::ETIQUETAS[$formato] ?? 'Actividad';
    }

    public static function validarFormato($valor): string
    {
        if (!is_string($valor) || !in_array($valor, self::FORMATOS, true)) {
            throw new InvalidArgumentException('El formato de actividad no es válido.');
        }

        return $valor;
    }

    /** Convierte el campo multilínea del formulario en la configuración guardada. */
    public static function normalizarFormulario(string $formato, $texto, array $datos = []): ?string
    {
        $formato = self::validarFormato($formato);
        if ($formato === self::PREGUNTAS) {
            return null;
        }
        if (!is_string($texto)) {
            throw new InvalidArgumentException('Completa el contenido del juego.');
        }

        if ($formato === self::RULETA) {
            $idsTemas = [];
            foreach (preg_split('/\\R/u', trim($texto)) ?: [] as $linea) {
                $linea = trim($linea);
                if ($linea === '') {
                    continue;
                }
                $idTema = filter_var($linea, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($idTema === false) {
                    throw new InvalidArgumentException('Selecciona temas validos para la ruleta.');
                }
                $idsTemas[] = (int) $idTema;
            }
            $idsTemas = array_values(array_unique($idsTemas));
            if (count($idsTemas) < 3 || count($idsTemas) > 6) {
                throw new InvalidArgumentException('La ruleta debe tener entre 3 y 6 temas.');
            }
            $cantidadPreguntas = filter_var(
                $datos['ruleta_max_preguntas'] ?? self::RULETA_PREGUNTAS_DEFAULT,
                FILTER_VALIDATE_INT
            );
            if (
                $cantidadPreguntas === false
                || $cantidadPreguntas < self::RULETA_PREGUNTAS_MIN
                || $cantidadPreguntas > self::RULETA_PREGUNTAS_MAX
            ) {
                throw new InvalidArgumentException('La cantidad de preguntas de la ruleta debe estar entre 10 y 20.');
            }
            return json_encode(
                [
                    'secciones' => array_map(static fn(int $idTema): array => ['id_tema' => $idTema], $idsTemas),
                    'max_preguntas' => (int) $cantidadPreguntas,
                ],
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );
        }

        $lineas = preg_split('/\R/u', trim($texto)) ?: [];
        $items = [];
        foreach ($lineas as $numero => $linea) {
            $linea = trim($linea);
            if ($linea === '') {
                continue;
            }

            if ($formato === self::SOPA) {
                $partes = explode('|', $linea, 2);
                $palabra = self::limpiarTexto($partes[0], 'Cada línea debe contener un término.');
                $pista = self::limpiarTexto($partes[1] ?? $partes[0], 'Completa la pista del término.');
                $normalizada = self::normalizarPalabra($palabra);
                if (strlen($normalizada) < 3 || strlen($normalizada) > 16) {
                    throw new InvalidArgumentException('Cada término de la sopa debe tener entre 3 y 16 letras.');
                }
                $items[] = ['texto' => $palabra, 'palabra' => $normalizada, 'pista' => $pista];
                continue;
            }

            $partes = explode('|', $linea, 2);
            if (count($partes) !== 2) {
                throw new InvalidArgumentException('La línea ' . ($numero + 1) . ' debe separar sus campos con |.');
            }
            $izquierda = self::limpiarTexto($partes[0], 'Completa los dos campos de cada línea.');
            $derecha = self::limpiarTexto($partes[1], 'Completa los dos campos de cada línea.');

            if ($formato === self::AHORCADO) {
                $palabra = self::normalizarPalabra($izquierda);
                if ($palabra === '') {
                    throw new InvalidArgumentException('Cada palabra del ahorcado debe tener letras.');
                }
                $items[] = ['texto' => $izquierda, 'palabra' => $palabra, 'pista' => $derecha];
            } else {
                $items[] = ['a' => $izquierda, 'b' => $derecha];
            }
        }

        $minimo = 3;
        if (count($items) < $minimo) {
            throw new InvalidArgumentException('Agrega al menos ' . $minimo . ' elementos para este juego.');
        }
        $maximo = match ($formato) {
            self::RELACIONAR => 4,
            self::AHORCADO => 3,
            self::SOPA => 5,
            default => 16,
        };
        if (count($items) > $maximo || ($formato === self::AHORCADO && count($items) !== 3)) {
            throw new InvalidArgumentException(match ($formato) {
                self::RELACIONAR => 'Relacionar conceptos admite hasta 4 parejas.',
                self::AHORCADO => 'El ahorcado debe tener exactamente 3 retos.',
                self::SOPA => 'La sopa admite hasta 5 términos.',
                default => 'Este juego admite hasta 16 elementos.',
            });
        }

        if ($formato === self::SOPA) {
            $palabras = array_column($items, 'palabra');
            if (count(array_unique($palabras)) !== count($palabras)) {
                throw new InvalidArgumentException('La sopa no puede tener términos repetidos.');
            }
            $config = self::crearSopa($items);
        } else {
            $config = ['items' => $items];
        }

        return json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function textoFormulario(string $formato, ?string $json): string
    {
        if ($formato === self::PREGUNTAS || !$json) {
            return '';
        }
        $config = json_decode($json, true);
        if ($formato === self::RULETA && is_array($config['secciones'] ?? null)) {
            return implode("\n", array_map(
                static fn(array $seccion): string => (string) ($seccion['id_tema'] ?? ''),
                array_filter($config['secciones'], 'is_array')
            ));
        }
        if (!is_array($config) || !isset($config['items']) || !is_array($config['items'])) {
            return '';
        }

        $lineas = [];
        foreach ($config['items'] as $item) {
            if (!is_array($item)) {
                continue;
            }
            if ($formato === self::SOPA) {
                $lineas[] = (string) ($item['texto'] ?? '') . ' | ' . (string) ($item['pista'] ?? $item['texto'] ?? '');
            } elseif ($formato === self::AHORCADO) {
                $lineas[] = (string) ($item['texto'] ?? '') . ' | ' . (string) ($item['pista'] ?? '');
            } else {
                $lineas[] = (string) ($item['a'] ?? '') . ' | ' . (string) ($item['b'] ?? '');
            }
        }

        return implode("\n", $lineas);
    }

    /** Convierte el texto guardado a filas para el formulario de edición. */
    public static function filasFormulario(string $formato, ?string $texto): array
    {
        if ($formato === self::PREGUNTAS || $texto === null || trim($texto) === '') {
            return [];
        }
        $filas = [];
        foreach (preg_split('/\R/u', trim($texto)) ?: [] as $linea) {
            if (trim($linea) === '') {
                continue;
            }
            $partes = explode('|', $linea, 2);
            $filas[] = [
                'a' => trim($partes[0]),
                'b' => trim($partes[1] ?? ''),
            ];
        }
        return $filas;
    }

    /** Devuelve los elementos guardados para reconstruir el editor del juego. */
    public static function elementosFormulario(?string $json): array
    {
        $config = self::decodificar($json);
        return is_array($config) && is_array($config['items'] ?? null)
            ? array_values($config['items'])
            : [];
    }

    /** Devuelve los identificadores de tema guardados en una ruleta. */
    public static function temasRuletaFormulario(?string $json): array
    {
        $config = self::decodificar($json);
        if (!is_array($config) || !is_array($config['secciones'] ?? null)) {
            return [];
        }
        return array_values(array_map(
            static fn(array $seccion): int => (int) ($seccion['id_tema'] ?? 0),
            array_filter($config['secciones'], 'is_array')
        ));
    }

    /** Devuelve el límite de preguntas guardado para una ruleta. */
    public static function preguntasMaximasRuleta(?string $json): int
    {
        $config = self::decodificar($json);
        $cantidad = filter_var($config['max_preguntas'] ?? null, FILTER_VALIDATE_INT);
        if (
            $cantidad === false
            || $cantidad < self::RULETA_PREGUNTAS_MIN
            || $cantidad > self::RULETA_PREGUNTAS_MAX
        ) {
            return self::RULETA_PREGUNTAS_DEFAULT;
        }
        return (int) $cantidad;
    }

    public static function decodificar(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }
        $config = json_decode($json, true);
        return is_array($config) ? $config : null;
    }

    public static function contarElementos(string $formato, ?string $json): int
    {
        $config = self::decodificar($json);
        if ($config === null) {
            return 0;
        }
        if ($formato === self::RULETA) {
            return count($config['secciones'] ?? []);
        }
        return count($config['items'] ?? []);
    }

    /** Devuelve un booleano por reto; el navegador nunca decide el puntaje. */
    public static function evaluar(string $formato, array $config, array $envio): array
    {
        $formato = self::validarFormato($formato);
        if ($formato === self::RULETA) {
            $resultados = is_array($envio['resultados'] ?? null) ? $envio['resultados'] : [];
            if ($resultados === []) {
                throw new DomainException('Responde al menos una pregunta antes de guardar el resultado.');
            }
            return array_map(static fn($correcta): bool => $correcta === true, array_values($resultados));
        }
        $items = $config['items'] ?? [];
        if ($items === [] || !is_array($items)) {
            throw new DomainException('Esta actividad todavía no tiene contenido válido.');
        }

        $correctas = array_fill(0, count($items), false);
        if ($formato === self::RELACIONAR) {
            $respuestas = is_array($envio['respuestas'] ?? null) ? $envio['respuestas'] : [];
            foreach ($items as $i => $_item) {
                $seleccion = filter_var($respuestas[$i] ?? null, FILTER_VALIDATE_INT);
                $correctas[$i] = $seleccion !== false && $seleccion === $i;
            }
        } elseif ($formato === self::MEMORAMA) {
            $encontradas = is_array($envio['encontradas'] ?? null) ? $envio['encontradas'] : [];
            foreach ($encontradas as $id) {
                $indice = filter_var($id, FILTER_VALIDATE_INT);
                if ($indice !== false && isset($correctas[$indice])) {
                    $correctas[$indice] = true;
                }
            }
        } elseif ($formato === self::AHORCADO) {
            $rondas = is_array($envio['rondas'] ?? null) ? $envio['rondas'] : [];
            foreach ($items as $i => $_item) {
                $correctas[$i] = !empty($rondas[$i]);
            }
        } elseif ($formato === self::SOPA) {
            $selecciones = is_array($envio['selecciones'] ?? null) ? $envio['selecciones'] : [];
            $ubicaciones = $config['ubicaciones'] ?? [];
            foreach ($selecciones as $seleccion) {
                if (!is_array($seleccion) || count($seleccion) < 2) {
                    continue;
                }
                $coords = [];
                foreach ($seleccion as $coord) {
                    if (!is_array($coord) || !isset($coord['r'], $coord['c'])) {
                        $coords = [];
                        break;
                    }
                    $r = filter_var($coord['r'], FILTER_VALIDATE_INT);
                    $c = filter_var($coord['c'], FILTER_VALIDATE_INT);
                    if ($r === false || $c === false) {
                        $coords = [];
                        break;
                    }
                    $coords[] = [$r, $c];
                }
                if ($coords === []) {
                    continue;
                }
                foreach ($ubicaciones as $indice => $esperada) {
                    if (isset($correctas[$indice]) && !$correctas[$indice]
                        && (self::mismaRuta($coords, $esperada) || self::mismaRuta($coords, array_reverse($esperada)))) {
                        $correctas[$indice] = true;
                        break;
                    }
                }
            }
        }

        return $correctas;
    }


    // ------------------------------------------------------------------
    // Juegos como PREGUNTA (un juego = una pregunta de la actividad)
    // ------------------------------------------------------------------

    public static function esTipoPregunta($tipo): bool
    {
        return is_string($tipo) && in_array($tipo, self::TIPOS_PREGUNTA, true);
    }

    /**
     * Valida las filas del editor y devuelve el JSON que se guarda en preguntas.configuracion_juego.
     * Cada fila: ['a' => texto, 'b' => texto, 'imagen' => ?nombreArchivo].
     *  - relacionar / memorama: a = un lado de la pareja, b = el otro (memorama admite imagen en a).
     *  - ahorcado: a = palabra, b = pista (una sola fila).
     *  - sopa_letras: a = término, b = pista (opcional).
     */
    public static function normalizarPregunta(string $tipo, array $filas, int $puntosPorAcierto = 1): string
    {
        if (!self::esTipoPregunta($tipo)) {
            throw new InvalidArgumentException('El tipo de juego no es válido.');
        }
        [$minimo, $maximo] = self::LIMITES_PREGUNTA[$tipo];
        $items = [];
        foreach ($filas as $fila) {
            if (!is_array($fila)) {
                continue;
            }
            $a = trim(strip_tags((string) ($fila['a'] ?? '')));
            $b = trim(strip_tags((string) ($fila['b'] ?? '')));
            $imagen = isset($fila['imagen']) && is_string($fila['imagen'])
                && preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|gif|webp)$/', $fila['imagen']) ? $fila['imagen'] : null;
            if ($a === '' && $b === '' && $imagen === null) {
                continue; // fila vacía
            }

            if (in_array($tipo, [self::SOPA, self::ANAGRAMA, self::CRUCIGRAMA], true)) {
                $a = self::limpiarTexto($a, 'Cada fila debe tener una palabra.');
                $palabra = self::normalizarPalabra($a);
                $maxLetras = match ($tipo) {
                    self::SOPA => 16,
                    self::ANAGRAMA => 15,
                    default => 12,
                };
                if (strlen($palabra) < 3 || strlen($palabra) > $maxLetras) {
                    throw new InvalidArgumentException('Cada palabra debe tener entre 3 y ' . $maxLetras . ' letras (sin espacios).');
                }
                if ($tipo === self::CRUCIGRAMA && $b === '') {
                    throw new InvalidArgumentException('Cada palabra del crucigrama necesita una pista (su definición).');
                }
                $pista = $b === '' ? '' : self::limpiarTexto($b, 'La pista no es válida.');
                $items[] = ['texto' => $a, 'palabra' => $palabra, 'pista' => $pista];
            } elseif ($tipo === self::AHORCADO) {
                $a = self::limpiarTexto($a, 'Escribe la palabra del ahorcado.');
                $palabra = self::normalizarPalabra($a);
                if (strlen($palabra) < 3 || strlen($palabra) > 20) {
                    throw new InvalidArgumentException('La palabra del ahorcado debe tener entre 3 y 20 letras.');
                }
                $items[] = [
                    'texto' => $a,
                    'palabra' => $palabra,
                    'pista' => self::limpiarTexto($b, 'Escribe una pista para la palabra.'),
                ];
            } else {
                $mensaje = 'Completa los dos lados de cada pareja.';
                $item = ['a' => self::limpiarTexto($a, $mensaje), 'b' => self::limpiarTexto($b, $mensaje)];
                if ($tipo === self::MEMORAMA && $imagen !== null) {
                    $item['imagen'] = $imagen;
                }
                $items[] = $item;
            }
        }

        if (count($items) < $minimo || count($items) > $maximo) {
            $que = match ($tipo) {
                self::RELACIONAR, self::MEMORAMA => 'parejas',
                self::SOPA, self::CRUCIGRAMA => 'términos',
                self::ANAGRAMA => 'palabras',
                default => 'palabra',
            };
            throw new InvalidArgumentException(
                $minimo === $maximo
                    ? 'Este juego lleva exactamente ' . $minimo . ' ' . $que . '.'
                    : 'Este juego admite entre ' . $minimo . ' y ' . $maximo . ' ' . $que . '.'
            );
        }

        if (in_array($tipo, [self::SOPA, self::ANAGRAMA, self::CRUCIGRAMA], true)) {
            $palabras = array_column($items, 'palabra');
            if (count(array_unique($palabras)) !== count($palabras)) {
                throw new InvalidArgumentException('No puede haber palabras repetidas.');
            }
            $config = match ($tipo) {
                self::SOPA => self::crearSopa($items),
                self::CRUCIGRAMA => self::crearCrucigrama($items),
                default => ['items' => $items],
            };
        } else {
            $config = ['items' => $items];
        }

        if (self::usaPuntosPorAcierto($tipo)) {
            if ($puntosPorAcierto < 1 || $puntosPorAcierto > self::MAX_PUNTOS_ACIERTO) {
                throw new InvalidArgumentException('Los puntos por acierto deben estar entre 1 y ' . self::MAX_PUNTOS_ACIERTO . '.');
            }
            $config['puntos_por_acierto'] = $puntosPorAcierto;
        }

        return json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function usaPuntosPorAcierto($tipo): bool
    {
        return is_string($tipo) && in_array($tipo, self::TIPOS_PUNTOS_POR_ACIERTO, true);
    }

    /** Cuántos aciertos distintos puede lograr el estudiante en la pregunta. */
    public static function unidadesPuntuables(string $tipo, array $config): int
    {
        if ($tipo === self::CRUCIGRAMA) {
            return is_array($config['palabras'] ?? null) ? count($config['palabras']) : 0;
        }
        return is_array($config['items'] ?? null) ? count($config['items']) : 0;
    }

    /** Puntos que vale cada acierto. Si la pregunta es antigua (sin el dato) se deduce del total guardado. */
    public static function puntosPorAcierto(string $tipo, ?string $json, int $puntosTotales = 1): int
    {
        $config = self::decodificar($json) ?? [];
        if (isset($config['puntos_por_acierto'])) {
            return max(1, (int) $config['puntos_por_acierto']);
        }
        $unidades = self::unidadesPuntuables($tipo, $config);
        return $unidades > 0 ? max(1, intdiv(max(1, $puntosTotales), $unidades)) : 1;
    }

    /** Total de la pregunta = aciertos posibles × puntos por acierto (es lo que se guarda en preguntas.puntos). */
    public static function puntosTotales(string $tipo, string $json): int
    {
        $config = self::decodificar($json) ?? [];
        return max(1, self::unidadesPuntuables($tipo, $config) * self::puntosPorAcierto($tipo, $json));
    }

    /** Puntos ganados según los aciertos; sin 'puntos_por_acierto' (preguntas antiguas) se reparte proporcionalmente. */
    public static function puntosObtenidos(string $tipo, ?string $json, int $aciertos, int $total, int $puntosMax): int
    {
        $config = self::decodificar($json) ?? [];
        if (self::usaPuntosPorAcierto($tipo) && isset($config['puntos_por_acierto'])) {
            return min($puntosMax, max(0, $aciertos) * max(1, (int) $config['puntos_por_acierto']));
        }
        return $total > 0 ? (int) round($puntosMax * max(0, $aciertos) / $total) : 0;
    }

    /** Filas para rellenar el editor de gestión al editar una pregunta-juego. */
    public static function filasEditor(string $tipo, ?string $json): array
    {
        $config = self::decodificar($json);
        if (!self::esTipoPregunta($tipo) || !is_array($config['items'] ?? null)) {
            return [];
        }
        $filas = [];
        foreach ($config['items'] as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (in_array($tipo, [self::SOPA, self::AHORCADO, self::ANAGRAMA, self::CRUCIGRAMA], true)) {
                $filas[] = ['a' => (string) ($item['texto'] ?? ''), 'b' => (string) ($item['pista'] ?? ''), 'imagen' => null];
            } else {
                $filas[] = [
                    'a' => (string) ($item['a'] ?? ''),
                    'b' => (string) ($item['b'] ?? ''),
                    'imagen' => is_string($item['imagen'] ?? null) ? $item['imagen'] : null,
                ];
            }
        }
        return $filas;
    }

    /** Nombres de las imágenes (memorama) guardadas en una configuración. */
    public static function imagenesDeConfig(?string $json): array
    {
        $config = self::decodificar($json);
        $nombres = [];
        foreach (is_array($config['items'] ?? null) ? $config['items'] : [] as $item) {
            if (is_array($item) && is_string($item['imagen'] ?? null)) {
                $nombres[] = $item['imagen'];
            }
        }
        return $nombres;
    }

    /** Respuesta correcta en texto, para resumen en gestión y revisión del estudiante. */
    public static function respuestaCorrectaTexto(string $tipo, ?string $json): array
    {
        $config = self::decodificar($json);
        $items = is_array($config['items'] ?? null) ? $config['items'] : [];
        $lineas = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            if ($tipo === self::AHORCADO) {
                $lineas[] = (string) ($item['texto'] ?? '');
            } elseif (in_array($tipo, [self::SOPA, self::ANAGRAMA, self::CRUCIGRAMA], true)) {
                $lineas[] = (string) ($item['texto'] ?? '');
            } else {
                $lineas[] = (string) ($item['a'] ?? '') . ' → ' . (string) ($item['b'] ?? '');
            }
        }
        return $lineas;
    }

    /** Token (no adivinable) de la pareja correcta de un concepto en "relacionar". */
    public static function tokenRelacionar(int $idPregunta, int $indice, string $secreto): string
    {
        return substr(hash_hmac('sha256', $idPregunta . '|' . $indice, $secreto), 0, 20);
    }

    /**
     * Evalúa UNA pregunta-juego. Devuelve ['aciertos' => int, 'total' => int, 'resumen' => string].
     * $envio: lo que mandó el navegador (relacionar: [indice => token]; sopa: lista de selecciones).
     * $estado: estado guardado en la sesión del servidor (memorama y ahorcado); el navegador no decide.
     */
    public static function evaluarPregunta(
        string $tipo,
        array $config,
        int $idPregunta,
        array $envio,
        ?array $estado,
        string $secreto
    ): array {
        $items = is_array($config['items'] ?? null) ? array_values($config['items']) : [];
        $total = count($items);

        if ($tipo === self::RELACIONAR) {
            $aciertos = 0;
            foreach ($items as $i => $_item) {
                $enviado = $envio[$i] ?? null;
                if (is_string($enviado) && $enviado !== ''
                    && hash_equals(self::tokenRelacionar($idPregunta, $i, $secreto), $enviado)) {
                    $aciertos++;
                }
            }
            return ['aciertos' => $aciertos, 'total' => $total,
                'resumen' => $aciertos . ' de ' . $total . ' parejas correctas'];
        }

        if ($tipo === self::MEMORAMA) {
            $encontradas = is_array($estado['encontradas'] ?? null) ? count(array_unique($estado['encontradas'])) : 0;
            $aciertos = min($encontradas, $total);
            return ['aciertos' => $aciertos, 'total' => $total,
                'resumen' => $aciertos . ' de ' . $total . ' parejas encontradas'];
        }

        if ($tipo === self::AHORCADO) {
            $gano = !empty($estado['ganado']);
            return ['aciertos' => $gano ? 1 : 0, 'total' => 1,
                'resumen' => $gano ? 'Palabra adivinada' : 'Palabra no adivinada'];
        }

        if ($tipo === self::ANAGRAMA) {
            $aciertos = 0;
            foreach ($items as $i => $item) {
                $enviada = $envio[$i] ?? null;
                if (is_string($enviada) && $enviada !== ''
                    && self::normalizarPalabra($enviada) === (string) ($item['palabra'] ?? '')) {
                    $aciertos++;
                }
            }
            return ['aciertos' => $aciertos, 'total' => $total,
                'resumen' => $aciertos . ' de ' . $total . ' palabras ordenadas correctamente'];
        }

        if ($tipo === self::CRUCIGRAMA) {
            // $envio: ["fila,col" => letra]. Una palabra cuenta solo si todas sus casillas son correctas.
            $colocadas = is_array($config['palabras'] ?? null) ? $config['palabras'] : [];
            $aciertos = 0;
            foreach ($colocadas as $lugar) {
                $esperada = (string) ($items[$lugar['indice']]['palabra'] ?? '');
                $correcta = $esperada !== '';
                for ($k = 0; $correcta && $k < strlen($esperada); $k++) {
                    $fila = (int) $lugar['fila'] + ($lugar['dir'] === 'v' ? $k : 0);
                    $col = (int) $lugar['col'] + ($lugar['dir'] === 'h' ? $k : 0);
                    $letra = $envio[$fila . ',' . $col] ?? '';
                    $correcta = is_string($letra) && self::normalizarPalabra($letra) === $esperada[$k];
                }
                if ($correcta) {
                    $aciertos++;
                }
            }
            $totalPalabras = count($colocadas);
            return ['aciertos' => $aciertos, 'total' => $totalPalabras,
                'resumen' => $aciertos . ' de ' . $totalPalabras . ' palabras correctas'];
        }

        if ($tipo === self::SOPA) {
            // Las palabras encontradas las valida el servidor jugada a jugada (estado de sesión).
            $aciertos = is_array($estado['encontradas'] ?? null)
                ? min(count(array_unique($estado['encontradas'])), $total)
                : 0;
            return ['aciertos' => $aciertos, 'total' => $total,
                'resumen' => $aciertos . ' de ' . $total . ' términos encontrados'];
        }

        throw new InvalidArgumentException('El tipo de juego no es válido.');
    }

    public static function normalizarPalabra(string $texto): string
    {
        $texto = self::mayusculas($texto);
        $transliterado = function_exists('iconv')
            ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto)
            : false;
        if (is_string($transliterado)) {
            $texto = strtoupper($transliterado);
        } else {
            $texto = strtr($texto, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        }
        return preg_replace('/[^A-Z]/', '', $texto) ?? '';
    }

    private static function crearSopa(array $items, ?array $direcciones = null): array
    {
        $size = max(10, min(18, max(array_map(static fn(array $item): int => strlen($item['palabra']), $items)) + 2));
        $direcciones ??= [[0, 1], [1, 0], [1, 1], [1, -1]];
        $grid = array_fill(0, $size, array_fill(0, $size, ''));
        $ubicaciones = [];

        foreach ($items as $indice => $item) {
            $palabra = $item['palabra'];
            $colocada = false;
            for ($intento = 0; $intento < 500 && !$colocada; $intento++) {
                [$dr, $dc] = $direcciones[random_int(0, count($direcciones) - 1)];
                $r = random_int(0, $size - 1);
                $c = random_int(0, $size - 1);
                $finR = $r + ($dr * (strlen($palabra) - 1));
                $finC = $c + ($dc * (strlen($palabra) - 1));
                if ($finR < 0 || $finR >= $size || $finC < 0 || $finC >= $size) {
                    continue;
                }

                $ruta = [];
                $compatible = true;
                for ($i = 0; $i < strlen($palabra); $i++) {
                    $rr = $r + ($dr * $i);
                    $cc = $c + ($dc * $i);
                    if ($grid[$rr][$cc] !== '' && $grid[$rr][$cc] !== $palabra[$i]) {
                        $compatible = false;
                        break;
                    }
                    $ruta[] = [$rr, $cc];
                }
                if (!$compatible) {
                    continue;
                }
                foreach ($ruta as $i => [$rr, $cc]) {
                    $grid[$rr][$cc] = $palabra[$i];
                }
                $ubicaciones[$indice] = $ruta;
                $colocada = true;
            }
            if (!$colocada) {
                throw new InvalidArgumentException('No se pudo armar la sopa. Reduce la cantidad o longitud de los términos.');
            }
        }

        foreach ($grid as $r => $fila) {
            foreach ($fila as $c => $letra) {
                if ($letra === '') {
                    $grid[$r][$c] = chr(random_int(65, 90));
                }
            }
        }
        return ['items' => $items, 'grid' => $grid, 'ubicaciones' => $ubicaciones];
    }

    /**
     * Arma el crucigrama: coloca la palabra más larga y va cruzando las demás por letras en común.
     * Guarda solo posiciones (fila, col, dirección h/v, número); las letras salen de 'items'.
     */
    private static function crearCrucigrama(array $items): array
    {
        $items = array_values($items);
        $total = count($items);
        $largos = array_map(static fn(array $item): int => strlen($item['palabra']), $items);

        for ($intento = 0; $intento < 400; $intento++) {
            $orden = range(0, $total - 1);
            shuffle($orden);
            usort($orden, static fn(int $a, int $b): int => $largos[$b] <=> $largos[$a]);

            $celdas = [];
            $usos = [];
            $colocadas = [];
            $completo = true;

            foreach ($orden as $posicion => $indice) {
                $palabra = $items[$indice]['palabra'];
                $candidatos = [];
                if ($posicion === 0) {
                    $candidatos[] = [0, 0, 'h'];
                } else {
                    foreach ($colocadas as $lugar) {
                        $otra = $items[$lugar['indice']]['palabra'];
                        for ($i = 0; $i < strlen($palabra); $i++) {
                            for ($j = 0; $j < strlen($otra); $j++) {
                                if ($palabra[$i] !== $otra[$j]) {
                                    continue;
                                }
                                if ($lugar['dir'] === 'h') {
                                    $fila = $lugar['fila'] - $i;
                                    $col = $lugar['col'] + $j;
                                    $dir = 'v';
                                } else {
                                    $fila = $lugar['fila'] + $j;
                                    $col = $lugar['col'] - $i;
                                    $dir = 'h';
                                }
                                if (self::cabeEnCrucigrama($celdas, $usos, $palabra, $fila, $col, $dir)) {
                                    $candidatos[] = [$fila, $col, $dir];
                                }
                            }
                        }
                    }
                }
                if (!$candidatos) {
                    $completo = false;
                    break;
                }
                [$fila, $col, $dir] = $candidatos[random_int(0, count($candidatos) - 1)];
                for ($k = 0; $k < strlen($palabra); $k++) {
                    $clave = ($fila + ($dir === 'v' ? $k : 0)) . ',' . ($col + ($dir === 'h' ? $k : 0));
                    $celdas[$clave] = $palabra[$k];
                    $usos[$clave][$dir] = true;
                }
                $colocadas[] = ['indice' => $indice, 'fila' => $fila, 'col' => $col, 'dir' => $dir];
            }
            if (!$completo) {
                continue;
            }

            // Se mueve todo para que empiece en (0,0) y se comprueba el tamaño.
            $minFila = min(array_column($colocadas, 'fila'));
            $minCol = min(array_column($colocadas, 'col'));
            $maxFila = 0;
            $maxCol = 0;
            foreach ($colocadas as &$lugar) {
                $lugar['fila'] -= $minFila;
                $lugar['col'] -= $minCol;
                $largo = strlen($items[$lugar['indice']]['palabra']);
                $maxFila = max($maxFila, $lugar['fila'] + ($lugar['dir'] === 'v' ? $largo - 1 : 0));
                $maxCol = max($maxCol, $lugar['col'] + ($lugar['dir'] === 'h' ? $largo - 1 : 0));
            }
            unset($lugar);
            if ($maxFila >= 20 || $maxCol >= 20) {
                continue;
            }

            // Numeración: las casillas donde empieza una palabra, de arriba abajo y de izquierda a derecha.
            usort($colocadas, static fn(array $a, array $b): int => [$a['fila'], $a['col']] <=> [$b['fila'], $b['col']]);
            $numeros = [];
            foreach ($colocadas as &$lugar) {
                $clave = $lugar['fila'] . ',' . $lugar['col'];
                $numeros[$clave] ??= count($numeros) + 1;
                $lugar['numero'] = $numeros[$clave];
            }
            unset($lugar);

            return [
                'items' => $items,
                'filas' => $maxFila + 1,
                'columnas' => $maxCol + 1,
                'palabras' => $colocadas,
            ];
        }

        throw new InvalidArgumentException('No se pudo armar el crucigrama con esas palabras. Prueba con palabras que compartan más letras o cambia alguna.');
    }

    /** ¿Cabe la palabra en esa posición sin tocar otras palabras por los lados? */
    private static function cabeEnCrucigrama(array $celdas, array $usos, string $palabra, int $fila, int $col, string $dir): bool
    {
        $df = $dir === 'v' ? 1 : 0;
        $dc = $dir === 'h' ? 1 : 0;
        $largo = strlen($palabra);
        if (isset($celdas[($fila - $df) . ',' . ($col - $dc)]) || isset($celdas[($fila + $df * $largo) . ',' . ($col + $dc * $largo)])) {
            return false;
        }
        $cruces = 0;
        for ($k = 0; $k < $largo; $k++) {
            $r = $fila + $df * $k;
            $c = $col + $dc * $k;
            $clave = $r . ',' . $c;
            if (isset($celdas[$clave])) {
                if ($celdas[$clave] !== $palabra[$k] || !empty($usos[$clave][$dir])) {
                    return false;
                }
                $cruces++;
            } elseif (isset($celdas[($r + $dc) . ',' . ($c + $df)]) || isset($celdas[($r - $dc) . ',' . ($c - $df)])) {
                return false;
            }
        }
        return $cruces >= 1;
    }

    /**
     * Rejilla nueva para un intento: posiciones y direcciones al azar (8 direcciones, incluidas
     * las palabras al revés). Cada estudiante recibe una rejilla distinta; las posiciones
     * correctas se quedan en el servidor.
     */
    public static function generarSopaAleatoria(array $items): array
    {
        return self::crearSopa(array_values($items), [
            [0, 1], [1, 0], [1, 1], [1, -1],
            [0, -1], [-1, 0], [-1, -1], [-1, 1],
        ]);
    }

    /**
     * Comprueba una selección [[fila, col], ...] contra las ubicaciones de la sopa.
     * Devuelve el índice del término encontrado, o null si no coincide con ninguno pendiente.
     */
    public static function comprobarSeleccionSopa(array $ubicaciones, array $encontradas, array $seleccion): ?int
    {
        foreach ($ubicaciones as $indice => $esperada) {
            if (in_array((int) $indice, $encontradas, true) || !is_array($esperada)) {
                continue;
            }
            if (self::mismaRuta($seleccion, $esperada) || self::mismaRuta($seleccion, array_reverse($esperada))) {
                return (int) $indice;
            }
        }
        return null;
    }

    private static function mismaRuta(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }
        foreach ($a as $i => $coord) {
            if (!isset($b[$i]) || (int) $coord[0] !== (int) $b[$i][0] || (int) $coord[1] !== (int) $b[$i][1]) {
                return false;
            }
        }
        return true;
    }

    private static function limpiarTexto(string $texto, string $error): string
    {
        $texto = trim(strip_tags($texto));
        $longitud = function_exists('mb_strlen') ? mb_strlen($texto, 'UTF-8') : strlen($texto);
        if ($texto === '' || $longitud > 120) {
            throw new InvalidArgumentException($error . ' Cada campo admite hasta 120 caracteres.');
        }
        return $texto;
    }

    private static function mayusculas(string $texto): string
    {
        return function_exists('mb_strtoupper') ? mb_strtoupper($texto, 'UTF-8') : strtoupper($texto);
    }
}
