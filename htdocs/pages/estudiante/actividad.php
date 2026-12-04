<?php
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';

require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';

$sesionUsuario = AuthMiddleware::requireRole(['Estudiante'], '../auth/login.php');

require_once __DIR__ . '/../../database/database.php';

require_once __DIR__ . '/../../src/Controllers/ResultadoController.php';

require_once __DIR__ . '/../../src/Models/TiempoActividad.php';
require_once __DIR__ . '/../../src/Support/AccesoCursos.php';
require_once __DIR__ . '/../../src/Models/JuegoActividad.php';
require_once __DIR__ . '/../../src/Support/JuegoPregunta.php';



try {
    $db = (new Database())->connect();
} catch (Throwable $ex) {
    error_log('BeatCell - conexión en actividad.php: ' . $ex->getMessage());
    http_response_code(503);
    exit('No se pudo conectar con el sistema. Inténtalo de nuevo en unos minutos.');
}

$idUsuario = (int) $sesionUsuario['id_usuario'];

$idActividad = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);


$error = '';

$resultado = null;
$reaccionChatbot = '';
$nuevosLogros = [];
$revisionRespuestas = [];



if ($idActividad === false || $idActividad === null || $idActividad < 1) {

    header('Location: actividades.php');

    exit;

}



$idActividad = (int) $idActividad;

// La actividad solo está disponible si ella y su tema, módulo y curso están activos.
$stmt = $db->prepare(
    "SELECT a.* FROM actividades a
     WHERE a.id_actividad = ? AND a.estado = 'Activo'
       AND EXISTS (
           SELECT 1 FROM temas t
           INNER JOIN modulos m ON m.id_modulo = t.id_modulo AND m.estado = 'Activo'
           INNER JOIN cursos c ON c.id_curso = m.id_curso AND c.estado = 'Activo' AND " . AccesoCursos::condicion($idUsuario) . "
           WHERE t.id_tema = a.id_tema AND t.estado = 'Activo'
       )"
);

$stmt->execute([$idActividad]);

$actividad = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$actividad) {

    http_response_code(404);

    exit('La actividad no existe o no está disponible.');

}

if (($actividad['formato'] ?? 'preguntas') !== 'preguntas') {
    header('Location: juego.php?id=' . $idActividad);
    exit;
}



$stmt = $db->prepare('SELECT 1 FROM resultados WHERE id_usuario = ? AND id_actividad = ? LIMIT 1');

$stmt->execute([$idUsuario, $idActividad]);

$yaRespondida = (bool) $stmt->fetchColumn();

$stmt = $db->prepare("SELECT * FROM preguntas WHERE id_actividad = ? AND estado = 'Activo' ORDER BY id_pregunta ASC");

$stmt->execute([$idActividad]);

$preguntas = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($preguntas as &$pregunta) {

    $stmtOpciones = $db->prepare('SELECT id_opcion, texto, imagen FROM opciones_respuesta WHERE id_pregunta = ? ORDER BY id_opcion ASC');

    $stmtOpciones->execute([(int) $pregunta['id_pregunta']]);

    $pregunta['opciones'] = $stmtOpciones->fetchAll(PDO::FETCH_ASSOC);

}

unset($pregunta);



$modoTiempo = TiempoActividad::normalizarModo($actividad['modo_tiempo'] ?? null, $actividad['tiempo_limite'] ?? null);

$segundosConfigurados = max(0, (int) ($actividad['tiempo_limite'] ?? 0));

$porPregunta = $modoTiempo === TiempoActividad::POR_PREGUNTA;

// Modo "por bloque": las preguntas se agrupan en bloques y cada bloque tiene su propio reloj.
$porBloque = $modoTiempo === TiempoActividad::POR_BLOQUE;

$cantidadPreguntas = count($preguntas);

$preguntasPorBloque = max(1, (int) ($actividad['preguntas_por_bloque'] ?? 4));

$cantidadBloques = $porBloque && $cantidadPreguntas > 0
    ? (int) ceil($cantidadPreguntas / $preguntasPorBloque)
    : 0;

// Segundos máximos para toda la actividad: el tiempo total configurado, segundos × preguntas
// en modo "por pregunta" o segundos × bloques en modo "por bloque".
$tiempoLimite = TiempoActividad::segundosTotales(
    $segundosConfigurados,
    $modoTiempo,
    $cantidadPreguntas,
    $porBloque ? $preguntasPorBloque : null
);

// En modo "por pregunta" cada reloj corre en el navegador; el servidor solo exige que el total no se pase
// de preguntas × segundos más esta holgura (latencia de red y de carga de la página).
$holguraPorPregunta = $porPregunta ? 10 + $cantidadPreguntas : 0;

$claveTemporizador = $idUsuario . ':' . $idActividad;

$tiempoAgotado = false;

// Puntaje total de la actividad: suma de los puntos de todas sus preguntas activas.
$puntajeTotalActividad = 0;
foreach ($preguntas as $preguntaPuntos) {
    $puntajeTotalActividad += max(0, (int) $preguntaPuntos['puntos']);
}

// ---- Fecha límite ----
$estadoFechaActividad = TiempoActividad::estadoFecha($actividad['fecha_limite'] ?? null);
$marcaLimite = TiempoActividad::marcaLimite($actividad['fecha_limite'] ?? null);
$plazoVencido = TiempoActividad::BLOQUEAR_ENTREGA_VENCIDA && $estadoFechaActividad === TiempoActividad::VENCIDA;

// Las actividades con reloj se inician con un botón: abrir la página por error ya no gasta el único intento.
$requiereInicioExplicito = $tiempoLimite > 0;

if (empty($_SESSION['csrf_inicio_actividad'])) {
    $_SESSION['csrf_inicio_actividad'] = bin2hex(random_bytes(32));
}

// Datos que se guardan en la sesión al comenzar un intento. En modo "por bloque" también se
// recuerda el bloque activo, cuándo empezó y las respuestas de los bloques ya cerrados.
$nuevoTemporizador = static function (bool $conBloques): array {
    $ahora = time();
    $datosTemporizador = [
        'inicio' => $ahora,
        'token' => bin2hex(random_bytes(32)),
    ];

    if ($conBloques) {
        $datosTemporizador['bloque_actual'] = 0;
        $datosTemporizador['inicio_bloque'] = $ahora;
        $datosTemporizador['respuestas_guardadas'] = [];
        $datosTemporizador['revision_guardada'] = [];
    }

    return $datosTemporizador;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'iniciar') {
    $tokenInicio = $_POST['csrf_inicio'] ?? '';

    if (
        !$yaRespondida && $preguntas && !$plazoVencido
        && is_string($tokenInicio) && hash_equals($_SESSION['csrf_inicio_actividad'], $tokenInicio)
    ) {
        $_SESSION['temporizadores_actividad'][$claveTemporizador] ??= $nuevoTemporizador($porBloque);
    }

    header('Location: actividad.php?id=' . $idActividad);
    exit;
}

// Sin límite de tiempo no hay reloj que proteger: el intento comienza al abrir la actividad.
if (!$yaRespondida && $preguntas && !$plazoVencido && !$requiereInicioExplicito && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['temporizadores_actividad'][$claveTemporizador] ??= $nuevoTemporizador($porBloque);
}

$temporizador = $_SESSION['temporizadores_actividad'][$claveTemporizador] ?? null;

if (!is_array($temporizador)) {
    $temporizador = null;
}

// Un intento iniciado antes de que la actividad pasara a "por bloque" (o con datos incompletos)
// se completa con los valores por defecto; el bloque activo nunca puede salirse del rango.
if ($temporizador !== null && $porBloque) {
    $temporizador['bloque_actual'] = min(
        max(0, (int) ($temporizador['bloque_actual'] ?? 0)),
        max(0, $cantidadBloques - 1)
    );
    $temporizador['inicio_bloque'] ??= time();
    $temporizador['respuestas_guardadas'] ??= [];
    $temporizador['revision_guardada'] ??= [];
    $_SESSION['temporizadores_actividad'][$claveTemporizador] = $temporizador;
}

// Comprobaciones en vivo de las preguntas-juego (memorama y ahorcado): responde JSON y termina.
JuegoPregunta::manejarAjax($preguntas, $temporizador, $yaRespondida, $plazoVencido, $idActividad);

/**
 * Valida y evalúa las respuestas recibidas para las preguntas indicadas.
 *
 * Devuelve ['error' => string, 'respuestas' => array, 'revision' => array].
 * 'respuestas' es lo que se guarda en la base de datos y 'revision' lo que se muestra al estudiante
 * después de guardar el intento. Si hay error, las dos listas vienen vacías.
 */
$calcularRespuestas = static function (
    array $preguntasEvaluar,
    $enviadas,
    bool $permiteSinResponder,
    string $mensajeIncompleto
) use ($db, $idActividad): array { // $idActividad: estado de sesión de las preguntas-juego
    $fallo = static fn(string $mensaje): array => ['error' => $mensaje, 'respuestas' => [], 'revision' => []];

    if (!is_array($enviadas)) {
        return $fallo('Las respuestas enviadas no tienen un formato válido.');
    }

    // Solo se aceptan respuestas de las preguntas que se están evaluando.
    $idsPermitidos = [];
    foreach ($preguntasEvaluar as $preguntaPermitida) {
        $idsPermitidos[(int) $preguntaPermitida['id_pregunta']] = true;
    }

    foreach ($enviadas as $idEnviado => $valorEnviado) {
        $idValidado = filter_var((string) $idEnviado, FILTER_VALIDATE_INT);

        if ($idValidado === false || !isset($idsPermitidos[(int) $idValidado])) {
            return $fallo('Se recibió una respuesta que no pertenece a las preguntas permitidas.');
        }
    }

    $respuestasCalculadas = [];
    $revision = [];

    foreach ($preguntasEvaluar as $pregunta) {
        $idPregunta = (int) $pregunta['id_pregunta'];
        $puntos = max(0, (int) $pregunta['puntos']);
        $correcta = false;
        $idOpcionRespuesta = null;
        $respuestaTexto = null;
        $opcionesSeleccionadas = null;
        $tipoEvaluacion = ($pregunta['tipo'] ?? '') === 'video' ? ($pregunta['tipo_respuesta'] ?? 'opcion_multiple') : ($pregunta['tipo'] ?? '');

        if (JuegoActividad::esTipoPregunta($tipoEvaluacion)) {
            // Juego dentro de la pregunta: el servidor califica (puntaje parcial según aciertos).
            $entradaJuego = $enviadas[$idPregunta] ?? null;
            $hayEntradaJuego = is_string($entradaJuego) && trim($entradaJuego) !== '';
            if (!$hayEntradaJuego && !$permiteSinResponder) {
                return $fallo($mensajeIncompleto);
            }
            $juego = JuegoPregunta::evaluar($pregunta, $hayEntradaJuego ? $entradaJuego : null, $idActividad);
            $correcta = $juego['total'] > 0 && $juego['aciertos'] === $juego['total'];
            $puntosJuego = JuegoActividad::puntosObtenidos($tipoEvaluacion, $pregunta['configuracion_juego'] ?? null, $juego['aciertos'], $juego['total'], $puntos);
            $resumenJuego = $hayEntradaJuego ? $juego['resumen'] : null;
            $revision[] = [
                'id_pregunta' => $idPregunta,
                'pregunta' => (string) $pregunta['pregunta'],
                'correcta' => $correcta,
                'respuesta_usuario' => $resumenJuego !== null ? [$resumenJuego] : [],
                'respuesta_correcta' => JuegoActividad::respuestaCorrectaTexto($tipoEvaluacion, $pregunta['configuracion_juego'] ?? null),
                'explicacion' => trim((string) ($pregunta['explicacion'] ?? '')),
            ];
            $respuestasCalculadas[] = [
                'id_pregunta' => $idPregunta,
                'id_opcion' => null,
                'respuesta_texto' => $resumenJuego,
                'opciones_seleccionadas' => null,
                'correcta' => $correcta,
                'puntos' => $puntos,
                'puntos_obtenidos' => $puntosJuego,
            ];
            continue;
        }
        if ($tipoEvaluacion === 'completar') {
            $entrada = $enviadas[$idPregunta] ?? null;

            if (!is_string($entrada) || trim($entrada) === '') {
                if (!$permiteSinResponder) {
                    return $fallo($mensajeIncompleto);
                }
            } else {
                $respuestaTexto = trim($entrada);
                $stmtCorrecta = $db->prepare('SELECT texto FROM opciones_respuesta WHERE id_pregunta = ? AND correcta = 1 LIMIT 1');
                $stmtCorrecta->execute([$idPregunta]);
                $esperada = trim((string) $stmtCorrecta->fetchColumn());
                $correcta = $esperada !== ''
                    && mb_strtolower($respuestaTexto, 'UTF-8') === mb_strtolower($esperada, 'UTF-8');
            }
        } elseif ($tipoEvaluacion === 'opcion_multiple' && (int) ($pregunta['seleccion_multiple'] ?? 0) === 1) {
            $entrada = $enviadas[$idPregunta] ?? [];

            if (!is_array($entrada)) {
                return $fallo('El formato de las respuestas múltiples no es válido.');
            }

            $idsElegidos = [];

            foreach ($entrada as $valor) {
                $id = is_scalar($valor) ? filter_var($valor, FILTER_VALIDATE_INT) : false;

                if ($id === false || $id < 1) {
                    return $fallo('Una respuesta múltiple contiene una opción inválida.');
                }

                $idsElegidos[] = (int) $id;
            }

            $idsElegidos = array_values(array_unique($idsElegidos));
            sort($idsElegidos, SORT_NUMERIC);

            if (!$idsElegidos && !$permiteSinResponder) {
                return $fallo($mensajeIncompleto);
            }

            $stmtCorrectas = $db->prepare('SELECT id_opcion, correcta FROM opciones_respuesta WHERE id_pregunta = ?');
            $stmtCorrectas->execute([$idPregunta]);
            $filas = $stmtCorrectas->fetchAll(PDO::FETCH_ASSOC);
            $idsValidos = array_map(static fn($fila) => (int) $fila['id_opcion'], $filas);

            if (array_diff($idsElegidos, $idsValidos)) {
                return $fallo('Una de las opciones enviadas no pertenece a esta pregunta.');
            }

            $idsCorrectos = [];

            foreach ($filas as $fila) {
                if ((int) $fila['correcta'] === 1) {
                    $idsCorrectos[] = (int) $fila['id_opcion'];
                }
            }

            sort($idsCorrectos, SORT_NUMERIC);
            $correcta = $idsElegidos !== [] && $idsElegidos === $idsCorrectos;
            // Guardar todas las alternativas en la columna JSON.
            $opcionesSeleccionadas = $idsElegidos;
        } else {
            $entrada = $enviadas[$idPregunta] ?? null;
            $idOpcion = is_scalar($entrada)
                ? filter_var($entrada, FILTER_VALIDATE_INT)
                : false;

            if ($idOpcion === false || $idOpcion < 1) {
                if (!$permiteSinResponder) {
                    return $fallo($mensajeIncompleto);
                }
            } else {
                $stmtCorrecta = $db->prepare('SELECT correcta FROM opciones_respuesta WHERE id_opcion = ? AND id_pregunta = ?');
                $stmtCorrecta->execute([$idOpcion, $idPregunta]);
                $valorCorrecta = $stmtCorrecta->fetchColumn();

                if ($valorCorrecta === false) {
                    return $fallo('Una de las opciones enviadas no pertenece a esta pregunta.');
                }

                $idOpcionRespuesta = (int) $idOpcion;
                $correcta = (bool) $valorCorrecta;
            }
        }

        // Preparar la revisión que se mostrará solo después de guardar el intento.
        $stmtRevision = $db->prepare(
            'SELECT texto FROM opciones_respuesta WHERE id_pregunta = ? AND correcta = 1 ORDER BY id_opcion ASC'
        );
        $stmtRevision->execute([$idPregunta]);
        $respuestasCorrectasTexto = array_map(
            static fn($fila) => (string) $fila['texto'],
            $stmtRevision->fetchAll(PDO::FETCH_ASSOC)
        );

        $idsMarcados = $opcionesSeleccionadas ?? ($idOpcionRespuesta !== null ? [$idOpcionRespuesta] : []);
        $respuestasUsuarioTexto = [];

        foreach ($pregunta['opciones'] as $opcionRevision) {
            if (in_array((int) $opcionRevision['id_opcion'], $idsMarcados, true)) {
                $respuestasUsuarioTexto[] = (string) ($opcionRevision['texto'] ?? '');
            }
        }

        if ($tipoEvaluacion === 'completar' && $respuestaTexto !== null && $respuestaTexto !== '') {
            $respuestasUsuarioTexto = [$respuestaTexto];
        }

        $revision[] = [
            'id_pregunta' => $idPregunta,
            'pregunta' => (string) $pregunta['pregunta'],
            'correcta' => $correcta,
            'respuesta_usuario' => $respuestasUsuarioTexto,
            'respuesta_correcta' => $respuestasCorrectasTexto,
            'explicacion' => trim((string) ($pregunta['explicacion'] ?? '')),
        ];

        $respuestasCalculadas[] = [
            'id_pregunta' => $idPregunta,
            'id_opcion' => $idOpcionRespuesta,
            'respuesta_texto' => $respuestaTexto,
            'opciones_seleccionadas' => $opcionesSeleccionadas,
            'correcta' => $correcta,
            'puntos' => $puntos,
            'puntos_obtenidos' => $correcta ? $puntos : 0,
        ];
    }

    return ['error' => '', 'respuestas' => $respuestasCalculadas, 'revision' => $revision];
};

/**
 * Guarda el intento completo del estudiante (resultado, respuestas y logros) y deja listas
 * las variables que usa la vista: $resultado, $revisionRespuestas, $nuevosLogros, $yaRespondida y $error.
 */
$completarIntento = static function (array $respuestas, array $revision, string $avisoTiempo) use (
    $db,
    $idUsuario,
    $idActividad,
    $actividad,
    $claveTemporizador,
    $puntajeTotalActividad,
    $cantidadPreguntas,
    &$resultado,
    &$revisionRespuestas,
    &$nuevosLogros,
    &$reaccionChatbot,
    &$yaRespondida,
    &$error
): void {
    try {
        $db->beginTransaction();
        $controller = new ResultadoController(null, null, $db);
        $idResultado = $controller->registrarResultado($idUsuario, $idActividad, $respuestas, [
            'puntaje_total' => $puntajeTotalActividad,
            'total_preguntas' => $cantidadPreguntas,
            'umbral_aprobacion' => (float) ($actividad['puntaje_minimo'] ?? 70),
        ]);
        $db->commit();
        unset($_SESSION['temporizadores_actividad'][$claveTemporizador]);

        $stmt = $db->prepare('SELECT puntaje_obtenido, puntaje_total, porcentaje, estado FROM resultados WHERE id_resultado = ? AND id_usuario = ?');
        $stmt->execute([$idResultado, $idUsuario]);
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($resultado)) {
            $reaccionChatbot = ($resultado['estado'] ?? '') === 'Aprobado' ? 'celebrar' : 'animar';
        }
        $yaRespondida = true;
        $revisionRespuestas = $revision;

        // Logros: un fallo aquí nunca debe afectar al resultado ya guardado.
        try {
            require_once __DIR__ . '/../../src/Services/LogroService.php';
            $nuevosLogros = (new LogroService($db))->evaluarPendientes($idUsuario);
        } catch (Throwable $exLogro) {
            error_log('BeatCell - evaluación de logros: ' . $exLogro->getMessage());
        }

        if ($avisoTiempo !== '') {
            $error = $avisoTiempo;
        }
    } catch (DomainException $ex) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        unset($_SESSION['temporizadores_actividad'][$claveTemporizador]);
        $yaRespondida = true;
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        error_log('BeatCell - error al guardar respuestas de actividad: ' . $ex->getMessage());
        $error = 'No se pudo guardar la evaluación. Verifica los datos e inténtalo de nuevo.';
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$yaRespondida) {
    $tokenEnviado = $_POST['token'] ?? '';

    $tokenValido = $temporizador !== null
        && is_string($tokenEnviado)
        && isset($temporizador['token'])
        && hash_equals($temporizador['token'], $tokenEnviado);

    if (!$tokenValido) {
        $error = 'La sesión de la actividad venció. Vuelve a abrirla para continuar.';
    } elseif (TiempoActividad::BLOQUEAR_ENTREGA_VENCIDA && $marcaLimite !== null && (int) $temporizador['inicio'] > $marcaLimite) {
        $error = 'La fecha límite de esta actividad ya venció.';
    } elseif (!$preguntas) {
        $error = 'Esta actividad todavía no tiene preguntas activas.';
    } elseif ($porBloque) {
        // ---- Modo "por bloque": el servidor controla el bloque activo y su reloj ----
        $bloqueActual = (int) ($temporizador['bloque_actual'] ?? 0);
        $bloqueEnviado = filter_var($_POST['bloque'] ?? null, FILTER_VALIDATE_INT);

        if (
            $bloqueActual < 0
            || $bloqueActual >= $cantidadBloques
            || $bloqueEnviado === false
            || $bloqueEnviado !== $bloqueActual
        ) {
            $error = 'El bloque enviado no coincide con el bloque activo. Actualiza la página para continuar.';
        } elseif ($segundosConfigurados <= 0) {
            $error = 'El tiempo configurado para los bloques no es válido.';
        } else {
            $inicioBloque = (int) ($temporizador['inicio_bloque'] ?? time());
            $transcurridoBloque = max(0, time() - $inicioBloque);
            $accionBloque = $_POST['accion_bloque'] ?? 'continuar';

            if (!is_string($accionBloque)) {
                $accionBloque = '';
            }

            $bloqueExpirado = $transcurridoBloque >= $segundosConfigurados;
            $esUltimoBloque = $bloqueActual >= $cantidadBloques - 1;

            if ($accionBloque === 'expirado' && $transcurridoBloque + 1 < $segundosConfigurados) {
                $error = 'El tiempo del bloque todavía no ha terminado.';
            } elseif (!in_array($accionBloque, ['continuar', 'finalizar', 'expirado'], true)) {
                $error = 'La acción del bloque no es válida.';
            } elseif (!$bloqueExpirado && $accionBloque === 'finalizar' && !$esUltimoBloque) {
                $error = 'Debes completar los bloques en orden.';
            } elseif (!$bloqueExpirado && $accionBloque === 'continuar' && $esUltimoBloque) {
                $error = 'Este es el último bloque. Debes finalizar la evaluación.';
            } else {
                $preguntasBloque = array_slice($preguntas, $bloqueActual * $preguntasPorBloque, $preguntasPorBloque);

                // Se aceptan las respuestas durante un pequeño margen de latencia. Fuera de ese margen,
                // el bloque se registra con las preguntas sin responder en blanco.
                $aceptarRespuestasEnviadas = !$bloqueExpirado || $transcurridoBloque <= $segundosConfigurados + 10;
                $enviadas = $aceptarRespuestasEnviadas ? ($_POST['respuestas'] ?? []) : [];

                $validacion = $calcularRespuestas(
                    $preguntasBloque,
                    $enviadas,
                    $bloqueExpirado,
                    $esUltimoBloque
                        ? 'Responde todas las preguntas antes de enviar la actividad.'
                        : 'Responde todas las preguntas del bloque antes de continuar.'
                );

                if ($validacion['error'] !== '') {
                    $error = $validacion['error'];
                } else {
                    // Las respuestas del bloque se guardan en la sesión del servidor: los bloques
                    // anteriores no se vuelven a aceptar ni se pueden modificar.
                    $guardadas = $temporizador['respuestas_guardadas'] ?? [];
                    $revisionGuardada = $temporizador['revision_guardada'] ?? [];

                    foreach ($validacion['respuestas'] as $respuestaBloque) {
                        $guardadas[(int) $respuestaBloque['id_pregunta']] = $respuestaBloque;
                    }

                    foreach ($validacion['revision'] as $revisionBloque) {
                        $revisionGuardada[(int) $revisionBloque['id_pregunta']] = $revisionBloque;
                    }

                    $temporizador['respuestas_guardadas'] = $guardadas;
                    $temporizador['revision_guardada'] = $revisionGuardada;

                    if (!$esUltimoBloque) {
                        $temporizador['bloque_actual'] = $bloqueActual + 1;
                        $temporizador['inicio_bloque'] = time();
                        $_SESSION['temporizadores_actividad'][$claveTemporizador] = $temporizador;
                        header('Location: actividad.php?id=' . $idActividad);
                        exit;
                    }

                    // Último bloque: las preguntas que no tengan respuesta guardada se registran en blanco.
                    $faltantes = array_values(array_filter(
                        $preguntas,
                        static fn(array $preguntaFaltante): bool => !isset($guardadas[(int) $preguntaFaltante['id_pregunta']])
                    ));

                    $errorFaltantes = '';

                    if ($faltantes) {
                        $enBlanco = $calcularRespuestas($faltantes, [], true, '');
                        $errorFaltantes = $enBlanco['error'];

                        foreach ($enBlanco['respuestas'] as $respuestaEnBlanco) {
                            $guardadas[(int) $respuestaEnBlanco['id_pregunta']] = $respuestaEnBlanco;
                        }

                        foreach ($enBlanco['revision'] as $revisionEnBlanco) {
                            $revisionGuardada[(int) $revisionEnBlanco['id_pregunta']] = $revisionEnBlanco;
                        }
                    }

                    if ($errorFaltantes !== '') {
                        $error = $errorFaltantes;
                    } else {
                        $respuestasFinales = [];
                        $revisionFinal = [];

                        foreach ($preguntas as $preguntaFinal) {
                            $idPreguntaFinal = (int) $preguntaFinal['id_pregunta'];

                            if (isset($guardadas[$idPreguntaFinal])) {
                                $respuestasFinales[] = $guardadas[$idPreguntaFinal];
                            }

                            if (isset($revisionGuardada[$idPreguntaFinal])) {
                                $revisionFinal[] = $revisionGuardada[$idPreguntaFinal];
                            }
                        }

                        $completarIntento(
                            $respuestasFinales,
                            $revisionFinal,
                            $bloqueExpirado
                                ? 'Se agotó el tiempo del último bloque. Se registraron las respuestas disponibles.'
                                : ''
                        );
                    }
                }
            }
        }
    } else {
        // ---- Modos "sin límite", "tiempo total" y "por pregunta" ----
        $tiempoTranscurrido = time() - (int) $temporizador['inicio'];
        $tiempoAgotado = $tiempoLimite > 0 && $tiempoTranscurrido >= $tiempoLimite + $holguraPorPregunta;
        $dentroDelMargenEnvio = $tiempoLimite > 0
            && $tiempoTranscurrido <= $tiempoLimite + $holguraPorPregunta + 2;
        $aceptarRespuestasEnviadas = !$tiempoAgotado || $dentroDelMargenEnvio;
        // En modo "por pregunta" una pregunta puede quedar sin responder porque se acabó su tiempo.
        $permiteSinResponder = $porPregunta || $tiempoAgotado;
        $enviadas = $aceptarRespuestasEnviadas ? ($_POST['respuestas'] ?? []) : [];

        $validacion = $calcularRespuestas(
            $preguntas,
            $enviadas,
            $permiteSinResponder,
            'Responde todas las preguntas antes de enviar la actividad.'
        );

        if ($validacion['error'] !== '') {
            $error = $validacion['error'];
        } else {
            $avisoTiempo = '';

            if ($tiempoAgotado) {
                $avisoTiempo = $aceptarRespuestasEnviadas
                    ? 'Se agotó el tiempo; se registraron las respuestas enviadas.'
                    : 'Se agotó el tiempo antes de recibir las respuestas; el intento se registró sin ellas.';
            }

            $completarIntento($validacion['respuestas'], $validacion['revision'], $avisoTiempo);
        }
    }
}

$tiempoRestante = $temporizador !== null && $tiempoLimite > 0
    ? max(0, $tiempoLimite - (time() - (int) $temporizador['inicio']))
    : 0;

// Datos para mostrar el bloque activo y su reloj (solo modo "por bloque").
$bloqueActualVista = $porBloque ? (int) ($temporizador['bloque_actual'] ?? 0) : 0;
$inicioPreguntaVista = $porBloque ? $bloqueActualVista * $preguntasPorBloque : 0;
$preguntasVista = $porBloque
    ? array_slice($preguntas, $inicioPreguntaVista, $preguntasPorBloque)
    : $preguntas;
$tiempoRestanteBloque = 0;

if ($porBloque && $temporizador !== null) {
    $inicioBloqueVista = (int) ($temporizador['inicio_bloque'] ?? time());
    $tiempoRestanteBloque = max(0, $segundosConfigurados - (time() - $inicioBloqueVista));
}

// Estado guardado: si el alumno ya resolvió la actividad y solo la está consultando,
// se reconstruyen el resultado y la revisión (correctas e incorrectas) desde la base de datos.
if ($yaRespondida && $resultado === null && $preguntas !== []) {
    try {
        $stmt = $db->prepare(
            'SELECT id_resultado, puntaje_obtenido, puntaje_total, porcentaje, estado
             FROM resultados WHERE id_usuario = ? AND id_actividad = ?
             ORDER BY id_resultado DESC LIMIT 1'
        );
        $stmt->execute([$idUsuario, $idActividad]);
        $filaResultado = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($filaResultado) {
            $stmt = $db->prepare(
                'SELECT id_pregunta, id_opcion, opciones_seleccionadas, respuesta_texto, correcta
                 FROM respuestas_estudiante WHERE id_resultado = ?'
            );
            $stmt->execute([(int) $filaResultado['id_resultado']]);
            $respuestasGuardadas = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $filaGuardada) {
                $respuestasGuardadas[(int) $filaGuardada['id_pregunta']] = $filaGuardada;
            }

            $idsPreguntasRevision = array_map(static fn($p) => (int) $p['id_pregunta'], $preguntas);
            $marcasRevision = implode(',', array_fill(0, count($idsPreguntasRevision), '?'));
            $stmt = $db->prepare(
                "SELECT id_opcion, id_pregunta, texto, correcta FROM opciones_respuesta
                 WHERE id_pregunta IN ($marcasRevision) ORDER BY id_opcion ASC"
            );
            $stmt->execute($idsPreguntasRevision);
            $opcionesPorPregunta = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $filaOpcion) {
                $opcionesPorPregunta[(int) $filaOpcion['id_pregunta']][] = $filaOpcion;
            }

            $revisionGuardada = [];
            foreach ($preguntas as $preguntaRevision) {
                $idPreguntaRevision = (int) $preguntaRevision['id_pregunta'];
                $guardada = $respuestasGuardadas[$idPreguntaRevision] ?? null;
                $textosPorOpcion = [];
                $textosCorrectos = [];

                foreach ($opcionesPorPregunta[$idPreguntaRevision] ?? [] as $opcionRevision) {
                    $textosPorOpcion[(int) $opcionRevision['id_opcion']] = (string) ($opcionRevision['texto'] ?? '');
                    if ((int) $opcionRevision['correcta'] === 1) {
                        $textosCorrectos[] = (string) ($opcionRevision['texto'] ?? '');
                    }
                }

                if (JuegoActividad::esTipoPregunta($preguntaRevision['tipo'] ?? '')) {
                    $textosCorrectos = JuegoActividad::respuestaCorrectaTexto(
                        (string) $preguntaRevision['tipo'],
                        $preguntaRevision['configuracion_juego'] ?? null
                    );
                }
                $respuestaUsuario = [];
                if ($guardada !== null) {
                    $textoLibre = trim((string) ($guardada['respuesta_texto'] ?? ''));

                    if ($textoLibre !== '') {
                        $respuestaUsuario = [$textoLibre];
                    } else {
                        $idsMarcadosGuardados = [];
                        $jsonOpciones = trim((string) ($guardada['opciones_seleccionadas'] ?? ''));

                        if ($jsonOpciones !== '') {
                            $decodificadas = json_decode($jsonOpciones, true);
                            if (!is_array($decodificadas)) {
                                $decodificadas = preg_split('/\s*,\s*/', trim($jsonOpciones, "[] \t\n\r"), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                            }
                            foreach ($decodificadas as $valorGuardado) {
                                if (is_scalar($valorGuardado) && ctype_digit((string) $valorGuardado)) {
                                    $idsMarcadosGuardados[] = (int) $valorGuardado;
                                }
                            }
                        } elseif ($guardada['id_opcion'] !== null) {
                            $idsMarcadosGuardados[] = (int) $guardada['id_opcion'];
                        }

                        foreach ($idsMarcadosGuardados as $idMarcado) {
                            if (isset($textosPorOpcion[$idMarcado])) {
                                $respuestaUsuario[] = $textosPorOpcion[$idMarcado];
                            }
                        }
                    }
                }

                $revisionGuardada[] = [
                    'id_pregunta' => $idPreguntaRevision,
                    'pregunta' => (string) $preguntaRevision['pregunta'],
                    'correcta' => $guardada !== null && (int) $guardada['correcta'] === 1,
                    'respuesta_usuario' => $respuestaUsuario,
                    'respuesta_correcta' => $textosCorrectos,
                    'explicacion' => trim((string) ($preguntaRevision['explicacion'] ?? '')),
                ];
            }

            $resultado = $filaResultado;
            $revisionRespuestas = $revisionGuardada;
        }
    } catch (Throwable $exRevision) {
        error_log('BeatCell - revisión guardada de actividad: ' . $exRevision->getMessage());
    }
}

$actividadEnCurso = !$yaRespondida && $preguntas !== [] && $temporizador !== null;

?>

<!doctype html>

<html lang="es">

<head>

    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= e($actividad['titulo']) ?> | BeatCell</title>

    <link rel="stylesheet" href="../../public/assets/css/actividades.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/actividades.css') ?>">

    <link rel="stylesheet" href="../../public/assets/css/resultado-mascota.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/resultado-mascota.css') ?>">

    <link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">

<?php if ($porPregunta): ?>

    <noscript><style>.oculta { display: block !important; }</style></noscript>

<?php endif; ?>

<link rel="stylesheet" href="../../public/assets/css/mensajes.css">
<link rel="stylesheet" href="../../public/assets/css/juego-pregunta.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/juego-pregunta.css') ?>">
</head>



<body class="pagina-actividad">

<?php require __DIR__ . '/_navegacion.php'; ?>

<main>

<h1><?= e($actividad['titulo']) ?></h1>

<?php if (!empty($actividad['descripcion'])): ?><p class="descripcion-actividad"><?= e($actividad['descripcion']) ?></p><?php endif; ?>

<?php if ($error): ?><p role="alert" class="mensaje-error"><?= e($error) ?></p><?php endif; ?>



<?php if ($resultado): ?>

    <?php
    $respuestasCorrectasTotal = 0;
    $respuestasIncorrectasTotal = 0;
    $sinResponderTotal = 0;
    foreach ($revisionRespuestas as $revision) {
        if (empty($revision['respuesta_usuario'])) {
            $sinResponderTotal++;
        } elseif (!empty($revision['correcta'])) {
            $respuestasCorrectasTotal++;
        } else {
            $respuestasIncorrectasTotal++;
        }
    }
    ?>
    <section class="tarjeta-resultado tarjeta-resultado--mascota">

        <?php require __DIR__ . '/_mascota_resultado.php'; ?>

        <h2>Resultado guardado</h2>

        <p><strong>Puntaje:</strong> <?= (int)$resultado['puntaje_obtenido'] ?> de <?= (int)$resultado['puntaje_total'] ?></p>

        <p><strong>Porcentaje:</strong> <?= e($resultado['porcentaje']) ?>%</p>

        <p><strong>Estado:</strong> <?= e($resultado['estado']) ?></p>
        <div class="resumen-respuestas" aria-label="Resumen de respuestas">
            <div class="resumen-respuesta resumen-correctas">
                <span class="resumen-numero"><?= $respuestasCorrectasTotal ?></span>
                <span>Correctas</span>
            </div>
            <div class="resumen-respuesta resumen-incorrectas">
                <span class="resumen-numero"><?= $respuestasIncorrectasTotal ?></span>
                <span>Incorrectas</span>
            </div>
            <div class="resumen-respuesta resumen-sin-responder">
                <span class="resumen-numero"><?= $sinResponderTotal ?></span>
                <span>Sin responder</span>
            </div>
        </div>
        <?php if ($nuevosLogros): ?>
            <div class="logro-desbloqueado" role="status" aria-live="polite">
                <span class="logro-desbloqueado-icono" aria-hidden="true">🏆</span>
                <div>
                    <strong>¡Nuevo logro!</strong>
                    <p><?= e(implode(', ', $nuevosLogros)) ?></p>
                    <a href="logros.php">Ver mis logros</a>
                </div>
            </div>
        <?php endif; ?>

    </section>

    <?php if ($revisionRespuestas): ?>
        <section class="revision-respuestas" aria-labelledby="titulo-revision">
            <h2 id="titulo-revision">Revisión de respuestas</h2>
            <?php foreach ($revisionRespuestas as $indiceRevision => $revision): ?>
                <article class="revision-pregunta">
                    <h3><?= ($indiceRevision + 1) ?>. <?= e($revision['pregunta']) ?></h3>
                    <p class="revision-estado <?= $revision['correcta'] ? 'es-correcta' : 'es-incorrecta' ?>">
                        <?= $revision['correcta'] ? 'Respuesta correcta' : 'Respuesta incorrecta' ?>
                    </p>
                    <p><strong>Tu respuesta:</strong>
                        <?= $revision['respuesta_usuario'] ? e(implode(' · ', $revision['respuesta_usuario'])) : 'Sin responder' ?>
                    </p>
                    <?php if (!$revision['correcta'] && $revision['respuesta_correcta']): ?>
                        <p><strong>Respuesta correcta:</strong> <?= e(implode(' · ', $revision['respuesta_correcta'])) ?></p>
                    <?php endif; ?>
                    <?php if ($revision['explicacion'] !== ''): ?>
                        <p class="revision-explicacion"><strong>Explicación:</strong> <?= e($revision['explicacion']) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

<?php elseif ($yaRespondida): ?>

    <p class="mensaje-info">Ya realizaste el intento permitido para esta actividad.</p>

<?php elseif (!$preguntas): ?>

    <p class="mensaje-info">Esta actividad todavía no tiene preguntas activas.</p>

<?php elseif (!$temporizador && $plazoVencido): ?>
    <section class="tarjeta-resultado">
        <h2>Plazo vencido</h2>
        <p><?= e(TiempoActividad::describirFecha($actividad['fecha_limite'] ?? null)) ?>. Ya no es posible iniciar esta actividad.</p>
        <p><a href="actividades.php">Volver a actividades</a></p>
    </section>

<?php elseif (!$temporizador && $requiereInicioExplicito): ?>
    <section class="tarjeta-resultado">
        <h2>Antes de comenzar</h2>
        <ul>
            <li><strong>Preguntas:</strong> <?= count($preguntas) ?></li>
            <li><strong>Tiempo:</strong> <?= e(TiempoActividad::describir($actividad['tiempo_limite'], $actividad['modo_tiempo'] ?? null, count($preguntas), $porBloque ? $preguntasPorBloque : null)) ?></li>
            <?php if ($porBloque): ?>
                <li><strong>Bloques:</strong> <?= $cantidadBloques ?> (de hasta <?= $preguntasPorBloque ?> preguntas cada uno). Al cerrar un bloque no podrás volver a él.</li>
            <?php endif; ?>
            <li><strong>Puntaje mínimo para aprobar:</strong> <?= e(rtrim(rtrim(number_format((float) ($actividad['puntaje_minimo'] ?? 0), 2, '.', ''), '0'), '.')) ?>%</li>
            <li><strong>Fecha límite:</strong> <?= e(TiempoActividad::describirFecha($actividad['fecha_limite'] ?? null)) ?></li>
        </ul>
        <p class="mensaje-info">Solo tienes un intento. El tiempo empieza al pulsar «Comenzar» y no se detiene si cierras la página.</p>
        <form method="post" action="actividad.php?id=<?= $idActividad ?>">
            <input type="hidden" name="accion" value="iniciar">
            <input type="hidden" name="csrf_inicio" value="<?= e($_SESSION['csrf_inicio_actividad']) ?>">
            <button type="submit" class="btn-resolver">Comenzar actividad</button>
            <a href="actividades.php">Volver a actividades</a>
        </form>
    </section>

<?php elseif (!$temporizador): ?>
    <p role="alert" class="mensaje-error">La sesión de la actividad venció. <a href="actividad.php?id=<?= $idActividad ?>">Vuelve a abrirla</a>.</p>

<?php else: ?>

<?php if ($porBloque): ?>
    <section class="tarjeta-pregunta">
        <div id="info-bloque">
            <h2>Bloque <?= $bloqueActualVista + 1 ?> de <?= $cantidadBloques ?></h2>
            <p>Preguntas <?= $inicioPreguntaVista + 1 ?> a <?= min($inicioPreguntaVista + count($preguntasVista), $cantidadPreguntas) ?> de <?= $cantidadPreguntas ?>.</p>
            <p class="mensaje-info">Tienes <?= e(TiempoActividad::formatearDuracion($segundosConfigurados)) ?> para resolver este bloque. Al agotarse el tiempo, se guardarán las respuestas disponibles y avanzarás al siguiente bloque. No podrás volver a los bloques cerrados.</p>
        </div>
        <button type="button" id="btn-toggle-info-bloque" class="btn-toggle-info-bloque" aria-controls="info-bloque" aria-expanded="true">Ocultar información del bloque</button>
        <p id="contador-bloque" class="contador-bloque-grande" role="timer" aria-live="polite" data-segundos-restantes="<?= $tiempoRestanteBloque ?>"></p>
    </section>
<?php elseif ($tiempoLimite > 0 && !$porPregunta): ?>
    <p id="contador-tiempo" role="timer" aria-live="polite" data-segundos-restantes="<?= $tiempoRestante ?>"></p>
<?php endif; ?>



<form id="form-actividad" method="post" action=""<?php if ($porPregunta): ?> data-segundos-pregunta="<?= $segundosConfigurados ?>" data-segundos-totales-restantes="<?= $tiempoRestante + $holguraPorPregunta ?>"<?php endif; ?>>

<input type="hidden" name="token" value="<?= e($temporizador['token']) ?>">
<?php if ($porBloque): ?>
    <input type="hidden" name="bloque" value="<?= $bloqueActualVista ?>">
    <input type="hidden" id="accion-bloque" name="accion_bloque" value="<?= $bloqueActualVista >= $cantidadBloques - 1 ? 'finalizar' : 'continuar' ?>">
<?php endif; ?>



<?php if ($porPregunta): ?>

    <p class="mensaje-info">Cada pregunta tiene <?= e(TiempoActividad::formatearDuracion($segundosConfigurados)) ?> para responderse. Al terminar su tiempo pasarás solo a la siguiente y no podrás volver atrás.</p>

    <div id="barra-pregunta" class="barra-pregunta" role="timer">

        <div class="barra-pregunta-datos">

            <span id="barra-pregunta-numero">Pregunta 1 de <?= count($preguntas) ?></span>

            <span id="barra-pregunta-reloj">Tiempo: <?= e(TiempoActividad::formatearDuracion($segundosConfigurados)) ?></span>

        </div>

        <div class="barra-pregunta-pista"><div id="barra-pregunta-progreso" class="barra-pregunta-progreso"></div></div>

    </div>

<?php endif; ?>



<?php foreach ($preguntasVista as $i => $pregunta): ?>

    <article class="tarjeta-pregunta<?= ($porPregunta && $i > 0) ? ' oculta' : '' ?>" data-tarjeta-pregunta<?= JuegoActividad::esTipoPregunta($pregunta['tipo'] ?? '') ? ' data-juego="1"' : '' ?>>

        <header class="encabezado-pregunta">

            <span class="numero-pregunta">Pregunta <?= ($inicioPreguntaVista + $i + 1) ?></span>

            <span class="puntos-pregunta"><?= (int)$pregunta['puntos'] ?> pts.</span>

        </header>



        <h2 class="texto-pregunta"><?= e($pregunta['pregunta']) ?></h2>



        <?php if (!empty($pregunta['audio'])): ?>

            <audio class="audio-pregunta" controls preload="none" playsinline>

                <source src="../../public/assets/audio/preguntas/<?= e(basename($pregunta['audio'])) ?>">

                Tu navegador no soporta la reproducción de audio.

            </audio>

        <?php endif; ?>



            <?php
                $videoUrl = trim((string) ($pregunta['video_url'] ?? ''));
                $videoYoutube = null;
                $videoMp4 = null;
                if ($videoUrl !== '') {
                    $partesVideo = parse_url($videoUrl);
                    $hostVideo = strtolower((string) ($partesVideo['host'] ?? ''));
                    $esHttps = ($partesVideo['scheme'] ?? '') === 'https';
                    if ($esHttps && in_array($hostVideo, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
                        parse_str((string) ($partesVideo['query'] ?? ''), $paramsVideo);
                        $idVideo = (string) ($paramsVideo['v'] ?? '');
                        if ($idVideo === '' && preg_match('~^/(?:embed|shorts)/([a-zA-Z0-9_-]{11})~', (string) ($partesVideo['path'] ?? ''), $m)) {
                            $idVideo = $m[1];
                        }
                        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $idVideo)) {
                            $videoYoutube = 'https://www.youtube-nocookie.com/embed/' . $idVideo;
                        }
                    } elseif ($esHttps && $hostVideo === 'youtu.be') {
                        $idVideo = trim((string) ($partesVideo['path'] ?? ''), '/');
                        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $idVideo)) {
                            $videoYoutube = 'https://www.youtube-nocookie.com/embed/' . $idVideo;
                        }
                    } elseif (preg_match('~^(?:[a-zA-Z0-9_-]+\.mp4|(?:\.\./){0,3}public/assets/video/preguntas/[a-zA-Z0-9_-]+\.mp4|/?assets/video/preguntas/[a-zA-Z0-9_-]+\.mp4)$~i', $videoUrl)) {
                        $videoMp4 = '../../public/assets/video/preguntas/' . basename($videoUrl);
                    } elseif ($esHttps && preg_match('~\.mp4(?:$|\?)~i', (string) ($partesVideo['path'] ?? ''))) {
                        $videoMp4 = $videoUrl;
                    }
                }
            ?>
            <?php if ($videoYoutube !== null): ?>
                <div class="contenedor-video-pregunta" style="max-width:760px;margin:16px 0;">
                    <iframe src="<?= e($videoYoutube) ?>" title="Video de la pregunta" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" style="width:100%;aspect-ratio:16/9;border:0;border-radius:8px;"></iframe>
                </div>
            <?php elseif ($videoMp4 !== null): ?>
                <div class="contenedor-video-pregunta" style="max-width:760px;margin:16px 0;">
                    <video controls preload="metadata" playsinline style="width:100%;border-radius:8px;">
                        <source src="<?= e($videoMp4) ?>" type="video/mp4">
                        Tu navegador no soporta videos MP4.
                    </video>
                </div>
            <?php endif; ?>

        <?php if (!empty($pregunta['imagen'])): ?>

            <div class="contenedor-imagen-pregunta">

                <img src="../../public/assets/img/preguntas/<?= e(basename($pregunta['imagen'])) ?>" alt="Imagen de la pregunta" class="imagen-pregunta">

            </div>

        <?php endif; ?>



        <div class="opciones-contenedor<?= (($pregunta['tipo'] ?? '') === 'imagen') ? ' opciones-imagenes' : '' ?>">

        <?php $tipoEvaluacion = ($pregunta['tipo'] ?? '') === 'video' ? ($pregunta['tipo_respuesta'] ?? 'opcion_multiple') : ($pregunta['tipo'] ?? ''); ?>
        <?php if (JuegoActividad::esTipoPregunta($tipoEvaluacion)): ?>
            <?php require __DIR__ . '/_juego_pregunta.php'; ?>
        <?php elseif ($tipoEvaluacion === 'completar'): ?>

            <div class="campo-completar">

                <label for="p_<?= (int)$pregunta['id_pregunta'] ?>">Tu respuesta:</label>

                <input type="text" id="p_<?= (int)$pregunta['id_pregunta'] ?>" name="respuestas[<?= (int)$pregunta['id_pregunta'] ?>]" placeholder="Escribe tu respuesta..." <?= ($porPregunta || $porBloque) ? '' : 'required' ?>>

            </div>

        <?php else: foreach ($pregunta['opciones'] as$opcion): ?>

            <label class="opcion-respuesta<?= (($pregunta['tipo'] ?? '') === 'imagen') ? ' opcion-respuesta-imagen' : '' ?>">

                <?php $esMultiple = $tipoEvaluacion === 'opcion_multiple' && (int) ($pregunta['seleccion_multiple'] ?? 0) === 1; ?>
                <input type="<?= $esMultiple ? 'checkbox' : 'radio' ?>" name="respuestas[<?= (int)$pregunta['id_pregunta'] ?>]<?= $esMultiple ? '[]' : '' ?>" value="<?= (int)$opcion['id_opcion'] ?>" <?= ($porPregunta || $porBloque || $esMultiple) ? '' : 'required' ?>>

                <span class="texto-opcion"><?= e($opcion['texto'] ?? '') ?></span>

                <?php if (!empty($opcion['imagen'])): ?>

                    <img src="../../public/assets/img/preguntas/<?= e(basename($opcion['imagen'])) ?>" alt="Imagen de opción" class="imagen-opcion">

                <?php endif; ?>

            </label>

        <?php endforeach; endif; ?>

        </div>

        <?php if ($porPregunta && $i < count($preguntas) - 1): ?>

            <button type="button" class="btn-siguiente" data-accion="siguiente">Siguiente pregunta</button>

        <?php endif; ?>

    </article>

<?php endforeach; ?>



<?php if ($porBloque): ?>
    <?php if ($bloqueActualVista < $cantidadBloques - 1): ?>
        <button type="submit" id="btn-continuar-bloque" class="btn-enviar">Guardar bloque y continuar →</button>
    <?php else: ?>
        <button type="submit" id="btn-enviar" class="btn-enviar" disabled>Enviar respuestas</button>
    <?php endif; ?>
<?php else: ?>
    <button type="submit" id="btn-enviar" class="btn-enviar<?= $porPregunta ? ' oculta' : '' ?>" disabled>Enviar respuestas</button>
<?php endif; ?>

</form>

<dialog id="dialogo-confirmar-envio" class="dialogo-confirmar-envio" aria-labelledby="titulo-confirmar-envio">
    <div class="dialogo-envio-contenido">
        <span class="dialogo-envio-icono" aria-hidden="true">?</span>
        <h2 id="titulo-confirmar-envio">¿Enviar tus respuestas?</h2>
        <p>Solo tienes un intento.</p>
        <div class="dialogo-envio-acciones">
            <button type="button" id="cancelar-envio" class="btn-dialogo-volver">Volver</button>
            <button type="button" id="confirmar-envio" class="btn-dialogo-confirmar">Enviar respuestas</button>
        </div>
    </div>
</dialog>

<script>
(function () {
    const formulario = document.getElementById('form-actividad');
    const dialogo = document.getElementById('dialogo-confirmar-envio');
    const cancelar = document.getElementById('cancelar-envio');
    const confirmar = document.getElementById('confirmar-envio');
    let envioConfirmado = false;
    let botonFinal = null;

    formulario.addEventListener('submit', function (evento) {
        if (!evento.submitter || evento.submitter.id !== 'btn-enviar' || envioConfirmado) return;
        evento.preventDefault();
        botonFinal = evento.submitter;
        dialogo.showModal();
    });

    cancelar.addEventListener('click', function () {
        dialogo.close();
    });

    confirmar.addEventListener('click', function () {
        if (!botonFinal) return;
        envioConfirmado = true;
        dialogo.close();
        formulario.requestSubmit(botonFinal);
    });
})();
</script>
<script>
    (function () {
        const formulario = document.getElementById('form-actividad');
        const botonEnviar = document.getElementById('btn-enviar');

        if (!formulario || !botonEnviar || formulario.dataset.segundosPregunta) {
            return;
        }

        const tarjetas = Array.from(formulario.querySelectorAll('[data-tarjeta-pregunta]'));

        function tieneRespuesta(tarjeta) {
            if (tarjeta.dataset.juego) {
                const campoJuego = tarjeta.querySelector('input[type="hidden"][name^="respuestas["]');
                return Boolean(campoJuego) && campoJuego.value.trim() !== '';
            }
            const campos = Array.from(tarjeta.querySelectorAll(
                'input[name^="respuestas["]'
            ));

            if (!campos.length) {
                return false;
            }

            const campoTexto = campos.find((campo) => campo.type === 'text');
            if (campoTexto) {
                return campoTexto.value.trim() !== '';
            }

            return campos.some((campo) => campo.checked);
        }

        function actualizarEstado() {
            const todasRespondidas = tarjetas.length > 0 && tarjetas.every(tieneRespuesta);
            botonEnviar.disabled = !todasRespondidas;
            botonEnviar.setAttribute('aria-disabled', String(botonEnviar.disabled));
        }

        formulario.addEventListener('input', actualizarEstado);
        formulario.addEventListener('change', (evento) => {
            const opcion = evento.target.closest('input[name^="respuestas["]');
            if (opcion) {
                const tarjeta = opcion.closest('[data-tarjeta-pregunta]');
                tarjeta?.querySelectorAll('.opcion-respuesta').forEach((etiquetaOpcion) => {
                    const entrada = etiquetaOpcion.querySelector('input');
                    etiquetaOpcion.classList.toggle('respuesta-seleccionada', Boolean(entrada?.checked));
                });
            }

            actualizarEstado();
        });

        actualizarEstado();
    })();
</script>
<?php if ($porBloque): ?>
<script>
    (function () {
        const formulario = document.getElementById('form-actividad');
        const contador = document.getElementById('contador-bloque');
        const accion = document.getElementById('accion-bloque');
        const infoBloque = document.getElementById('info-bloque');
        const botonInfo = document.getElementById('btn-toggle-info-bloque');
        botonInfo.addEventListener('click', function () {
            const estaVisible = !infoBloque.hidden;
            infoBloque.hidden = estaVisible;
            botonInfo.textContent = estaVisible ? 'Mostrar información del bloque' : 'Ocultar información del bloque';
            botonInfo.setAttribute('aria-expanded', String(!estaVisible));
        });
        const enviarAlExpirar = <?= $_SERVER['REQUEST_METHOD'] === 'GET' ? 'true' : 'false' ?>;
        let restante = Number(contador.dataset.segundosRestantes);
        let intervalo = null;
        function pintarReloj() {
            const minutos = Math.floor(restante / 60);
            const segundos = String(restante % 60).padStart(2, '0');
            contador.textContent = 'Tiempo restante del bloque: ' + minutos + ':' + segundos;
            contador.classList.toggle('urgente', restante <= 10);
        }
        function terminarBloque() {
            window.clearInterval(intervalo);
            if (enviarAlExpirar) {
                accion.value = 'expirado';
                // Envía el bloque sin depender de la validación del navegador; el servidor valida las respuestas.
                formulario.submit();
                return;
            }
            contador.textContent = 'Tiempo agotado. Pulsa el botón para registrar las respuestas disponibles y continuar.';
        }
        if (restante <= 0) {
            terminarBloque();
        } else {
            pintarReloj();
            intervalo = window.setInterval(function () {
                restante -= 1;
                if (restante <= 0) {
                    restante = 0;
                    pintarReloj();
                    terminarBloque();
                    return;
                }
                pintarReloj();
            }, 1000);
        }
    })();
</script>
<?php endif; ?>
<?php if ($porPregunta): ?>
<script>
    (function () {
        const formulario = document.getElementById('form-actividad');
        const tarjetas = Array.from(formulario.querySelectorAll('[data-tarjeta-pregunta]'));
        const barra = document.getElementById('barra-pregunta');
        const etiqueta = document.getElementById('barra-pregunta-numero');
        const reloj = document.getElementById('barra-pregunta-reloj');
        const progreso = document.getElementById('barra-pregunta-progreso');
        const botonEnviar = document.getElementById('btn-enviar');
        const segundosPorPregunta = Number(formulario.dataset.segundosPregunta);
        const enviarAlExpirar = <?= $_SERVER['REQUEST_METHOD'] === 'GET' ? 'true' : 'false' ?>;

        let totalRestante = Number(formulario.dataset.segundosTotalesRestantes);
        let actual = 0;
        let restante = segundosPorPregunta;
        let intervalo = null;
        let tiempoAgotado = false;

        function tieneRespuesta(tarjeta) {
            if (tarjeta.dataset.juego) {
                const campoJuego = tarjeta.querySelector('input[type="hidden"][name^="respuestas["]');
                return Boolean(campoJuego) && campoJuego.value.trim() !== '';
            }
            const campos = Array.from(tarjeta.querySelectorAll(
                'input[name^="respuestas["]'
            ));

            if (!campos.length) {
                return false;
            }

            const campoTexto = campos.find((campo) => campo.type === 'text');
            if (campoTexto) {
                return campoTexto.value.trim() !== '';
            }

            return campos.some((campo) => campo.checked);
        }

        function actualizarEstado() {
            const todasRespondidas = tarjetas.every(tieneRespuesta);

            if (botonEnviar) {
                botonEnviar.disabled = !todasRespondidas && !tiempoAgotado;
                botonEnviar.setAttribute('aria-disabled', String(botonEnviar.disabled));
            }

            tarjetas.forEach((tarjeta) => {
                const siguiente = tarjeta.querySelector('[data-accion="siguiente"]');
                if (siguiente) {
                    siguiente.disabled = !tieneRespuesta(tarjeta);
                }
            });
        }

        function pintarReloj() {
            const minutos = Math.floor(restante / 60);
            const segundos = String(restante % 60).padStart(2, '0');

            reloj.textContent = 'Tiempo: ' + minutos + ':' + segundos;
            progreso.style.width = (restante / segundosPorPregunta * 100) + '%';
            barra.classList.toggle('urgente', restante <= 5);
        }

        function mostrar(indice) {
            actual = indice;
            restante = segundosPorPregunta;

            tarjetas.forEach((tarjeta, i) => {
                tarjeta.classList.toggle('oculta', i !== indice);
                tarjeta.classList.remove('pregunta-entra');
            });

            const tarjetaActual = tarjetas[indice];
            tarjetaActual.classList.add('pregunta-entra');

            etiqueta.textContent = 'Pregunta ' + (indice + 1) + ' de ' + tarjetas.length;
            botonEnviar.classList.toggle('oculta', indice !== tarjetas.length - 1);

            pintarReloj();
            actualizarEstado();

            if (indice > 0) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        function terminar() {
            window.clearInterval(intervalo);
            tiempoAgotado = true;

            if (enviarAlExpirar) {
                formulario.submit();
                return;
            }

            reloj.textContent = 'Tiempo agotado. Envía la actividad para registrar el resultado.';
            botonEnviar.classList.remove('oculta');
            actualizarEstado();
        }

        function avanzar(forzar = false) {
            if (!forzar && !tieneRespuesta(tarjetas[actual])) {
                const campo = tarjetas[actual].querySelector(
                    'input[name^="respuestas["]'
                );
                campo?.focus();
                return;
            }

            if (actual < tarjetas.length - 1) {
                mostrar(actual + 1);
            } else {
                terminar();
            }
        }

        formulario.addEventListener('input', actualizarEstado);
        formulario.addEventListener('change', (evento) => {
            const opcion = evento.target.closest('input[name^="respuestas["]');
            if (opcion) {
                const tarjeta = opcion.closest('[data-tarjeta-pregunta]');
                tarjeta?.querySelectorAll('.opcion-respuesta').forEach((etiquetaOpcion) => {
                    const entrada = etiquetaOpcion.querySelector('input');
                    etiquetaOpcion.classList.toggle('respuesta-seleccionada', Boolean(entrada?.checked));
                });
            }

            actualizarEstado();
        });

        formulario.addEventListener('click', (evento) => {
            if (evento.target.closest('[data-accion="siguiente"]')) {
                avanzar();
            }
        });

        actualizarEstado();
        mostrar(0);

        intervalo = window.setInterval(() => {
            totalRestante -= 1;
            restante -= 1;

            if (totalRestante <= 0) {
                terminar();
                return;
            }

            if (restante <= 0) {
                avanzar(true);
                return;
            }

            pintarReloj();
        }, 1000);
    })();
</script>
<?php endif; ?>



<?php if ($tiempoLimite > 0 && !$porPregunta && !$porBloque): ?>
<script>
    const contadorTiempo = document.getElementById('contador-tiempo');

    const formularioActividad = document.getElementById('form-actividad');

    const enviarAlExpirar = <?= $_SERVER['REQUEST_METHOD'] === 'GET' ? 'true' : 'false' ?>;

    let segundosRestantes = Number(contadorTiempo.dataset.segundosRestantes);



    function actualizarContador() {

        const minutos = Math.floor(segundosRestantes / 60);

        const segundos = String(segundosRestantes % 60).padStart(2, '0');

        contadorTiempo.textContent = `Tiempo restante: ${minutos}:${segundos}`;

    }



    actualizarContador();

    if (segundosRestantes <= 0) {

        if (enviarAlExpirar) {

            formularioActividad.submit();

        } else {

            contadorTiempo.textContent = 'Tiempo agotado. Envía la actividad para registrar el resultado.';

        }

    } else {

        const intervalo = window.setInterval(() => {

            segundosRestantes -= 1;

            actualizarContador();

            if (segundosRestantes <= 0) {

                window.clearInterval(intervalo);

                if (enviarAlExpirar) {

                    formularioActividad.submit();

                } else {

                    contadorTiempo.textContent = 'Tiempo agotado. Envía la actividad para registrar el resultado.';

                }

            }

        }, 1000);

    }

</script>

<?php endif; ?>

<?php endif; ?>

</main>
<script src="../../public/assets/js/mensajes.js" defer></script>
<script src="../../public/assets/js/juego-pregunta.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/juego-pregunta.js') ?>" defer></script>
</body>
</html>