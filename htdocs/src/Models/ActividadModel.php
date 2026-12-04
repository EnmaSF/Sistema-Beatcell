<?php
declare(strict_types=1); // Hace que PHP sea estricto con los tipos declarados.

require_once __DIR__ . '/../../database/database.php';
require_once __DIR__ . '/ValidadorDatos.php';
require_once __DIR__ . '/TiempoActividad.php';
require_once __DIR__ . '/JuegoActividad.php';
require_once __DIR__ . '/../Support/ImagenSubida.php';

class ActividadModel
{
    private PDO $conn;

    // Consulta base que devuelve los datos de cada actividad y cuenta sus preguntas.
    private const SELECT_BASE = '
        SELECT a.*,
               (SELECT COUNT(*)
                FROM preguntas p
                WHERE p.id_actividad = a.id_actividad) AS preguntas_registradas
        FROM actividades a';

    /**
     * Prepara el modelo para usar la base de datos.
     *
     * Si se pasa una conexión PDO, la reutiliza;
     * si no, crea una mediante Database.
     */
    public function __construct(?PDO $conn = null)
    {
        $this->conn = $conn ?? (new Database())->connect();
    }

    /**
     * Obtiene todas las actividades, opcionalmente solo las activas.
     */
    public function obtenerTodos(bool $soloActivas = false): array
    {
        $sql = self::SELECT_BASE;

        if ($soloActivas) {
            $sql .= " WHERE a.estado = 'Activo'";
        }

        $sql .= ' ORDER BY a.id_tema, a.id_actividad';

        return $this->conn->query($sql)->fetchAll();
    }

    /**
     * Busca una actividad por su id.
     */
    public function obtenerPorId(int $idActividad): ?array
    {
        $sql = self::SELECT_BASE . ' WHERE a.id_actividad = :id_actividad';

        $stmt = $this->conn->prepare($sql);
        $stmt->execute(['id_actividad' => $idActividad]);

        $actividad = $stmt->fetch();

        return $actividad === false ? null : $actividad;
    }

    /**
     * Lista las actividades asociadas a un tema.
     */
    public function obtenerPorTema(int $idTema, bool $soloActivas = false): array
    {
        $sql = self::SELECT_BASE . ' WHERE a.id_tema = :id_tema';

        if ($soloActivas) {
            $sql .= " AND a.estado = 'Activo'";
        }

        $sql .= ' ORDER BY a.id_actividad';

        $stmt = $this->conn->prepare($sql);
        $stmt->execute(['id_tema' => $idTema]);

        return $stmt->fetchAll();
    }

    /**
     * Crea una actividad usando los datos recibidos.
     *
     * @param array $datos Datos del formulario.
     * @return int Id generado para la actividad nueva.
     */
    public function crear(array $datos): int
    {
        $idTema = $this->validarIdTema($datos['id_tema'] ?? null);

        $titulo = ValidadorDatos::texto(
            $datos['titulo'] ?? null,
            'titulo'
        );

        $descripcion = ValidadorDatos::texto(
            $datos['descripcion'] ?? null,
            'descripcion',
            true
        );

        $tipo = ValidadorDatos::texto(
            $datos['tipo'] ?? 'Cuestionario',
            'tipo'
        );

        $formato = JuegoActividad::validarFormato($datos['formato'] ?? JuegoActividad::PREGUNTAS);
        $configuracionJuego = JuegoActividad::normalizarFormulario(
            $formato,
            $datos['contenido_juego_texto'] ?? '',
            $datos
        );
        if ($formato === JuegoActividad::RULETA) {
            $configuracionJuego = $this->validarConfiguracionRuleta($idTema, $configuracionJuego);
        }

        // Obtiene el modo, los segundos y el tamaño del bloque.
        [$modoTiempo, $tiempoLimite, $preguntasPorBloque]
            = $this->resolverTiempo($datos);

        if ($formato !== JuegoActividad::PREGUNTAS && $modoTiempo !== TiempoActividad::SIN_LIMITE) {
            throw new InvalidArgumentException('Los juegos de esta etapa se configuran sin límite de tiempo.');
        }

        $puntajeMinimo = $this->validarPuntajeMinimo(
            $datos['puntaje_minimo'] ?? null
        );

        $fechaLimite = TiempoActividad::normalizarFechaLimite(
            $datos['fecha_limite'] ?? null
        );

        $estado = ValidadorDatos::estado(
            $datos['estado'] ?? 'Activo'
        );

        $imagenesNuevas = [];
        if ($formato === JuegoActividad::MEMORAMA) {
            [$configuracionJuego, $imagenesNuevas] = $this->prepararImagenesMemorama(
                (string) $configuracionJuego,
                [],
                null,
                false
            );
        }

        $sql = 'INSERT INTO actividades
                    (
                        id_tema,
                        titulo,
                        descripcion,
                        tipo,
                        formato,
                        configuracion_juego,
                        modo_tiempo,
                        tiempo_limite,
                        preguntas_por_bloque,
                        puntaje_minimo,
                        fecha_limite,
                        estado
                    )
                VALUES
                    (
                        :id_tema,
                        :titulo,
                        :descripcion,
                        :tipo,
                        :formato,
                        :configuracion_juego,
                        :modo_tiempo,
                        :tiempo_limite,
                        :preguntas_por_bloque,
                        :puntaje_minimo,
                        :fecha_limite,
                        :estado
                    )';

        try {
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([
                'id_tema' => $idTema,
                'titulo' => $titulo,
                'descripcion' => $descripcion,
                'tipo' => $tipo,
                'formato' => $formato,
                'configuracion_juego' => $configuracionJuego,
                'modo_tiempo' => $modoTiempo,
                'tiempo_limite' => $tiempoLimite,
                'preguntas_por_bloque' => $preguntasPorBloque,
                'puntaje_minimo' => $puntajeMinimo,
                'fecha_limite' => $fechaLimite,
                'estado' => $estado,
            ]);
        } catch (Throwable $exception) {
            foreach ($imagenesNuevas as $nombre) {
                ImagenSubida::eliminar($nombre, 'memorama');
            }
            throw $exception;
        }

        return (int) $this->conn->lastInsertId();
    }

    /**
     * Actualiza únicamente los campos permitidos que se incluyan en $datos.
     */
    public function actualizar(int $idActividad, array $datos): bool
    {
        if ($idActividad < 1) {
            throw new InvalidArgumentException(
                'El id de la actividad debe ser mayor que cero.'
            );
        }

        // Lista blanca de campos que se pueden actualizar.
        $permitidos = [
            'id_tema',
            'titulo',
            'descripcion',
            'tipo',
            'modo_tiempo',
            'tiempo_limite',
            'preguntas_por_bloque',
            'puntaje_minimo',
            'fecha_limite',
            'estado',
            'formato',
        ];

        $campos = array_intersect_key(
            $datos,
            array_flip($permitidos)
        );

        $actividadActual = null;
        if (array_key_exists('contenido_juego_texto', $datos) || array_key_exists('formato', $datos)) {
            $actividadActual = $this->obtenerPorId($idActividad);
            if ($actividadActual === null) {
                throw new InvalidArgumentException('La actividad que intentas editar no existe.');
            }
            $formato = JuegoActividad::validarFormato(
                $datos['formato'] ?? $actividadActual['formato'] ?? JuegoActividad::PREGUNTAS
            );
            $campos['formato'] = $formato;
            $campos['configuracion_juego'] = JuegoActividad::normalizarFormulario(
                $formato,
                $datos['contenido_juego_texto'] ?? '',
                $datos
            );
        }

        if (
            ($campos['formato'] ?? $actividadActual['formato'] ?? JuegoActividad::PREGUNTAS) === JuegoActividad::RULETA
            && isset($campos['configuracion_juego'])
        ) {
            $idTemaBase = isset($campos['id_tema'])
                ? $this->validarIdTema($campos['id_tema'])
                : (int) ($actividadActual['id_tema'] ?? 0);
            $campos['configuracion_juego'] = $this->validarConfiguracionRuleta(
                $idTemaBase,
                (string) $campos['configuracion_juego']
            );
        }

        // Mantiene coherente el tamaño del bloque con el modo elegido.
        if (array_key_exists('modo_tiempo', $campos)) {
            if ($campos['modo_tiempo'] === TiempoActividad::POR_BLOQUE) {
                if (
                    !array_key_exists('preguntas_por_bloque', $campos)
                    || $this->validarPreguntasPorBloque(
                        $campos['preguntas_por_bloque']
                    ) === null
                ) {
                    throw new InvalidArgumentException(
                        'Debes indicar cuántas preguntas tendrá cada bloque.'
                    );
                }
            } else {
                // Los otros modos no necesitan un tamaño de bloque.
                $campos['preguntas_por_bloque'] = null;
            }
        }

        if (
            ($campos['formato'] ?? JuegoActividad::PREGUNTAS) !== JuegoActividad::PREGUNTAS
            && ($campos['modo_tiempo'] ?? TiempoActividad::SIN_LIMITE) !== TiempoActividad::SIN_LIMITE
        ) {
            throw new InvalidArgumentException('Los juegos de esta etapa se configuran sin límite de tiempo.');
        }

        if ($campos === []) {
            throw new InvalidArgumentException(
                'No se enviaron campos válidos para actualizar.'
            );
        }

        $sets = [];
        $parametros = ['id_actividad' => $idActividad];

        foreach ($campos as $campo => $valor) {
            switch ($campo) {
                case 'id_tema':
                    $parametros[$campo] = $this->validarIdTema($valor);
                    break;

                case 'titulo':
                case 'tipo':
                    $parametros[$campo] = ValidadorDatos::texto(
                        $valor,
                        $campo
                    );
                    break;

                case 'formato':
                    $parametros[$campo] = JuegoActividad::validarFormato($valor);
                    break;

                case 'configuracion_juego':
                    $parametros[$campo] = $valor;
                    break;

                case 'descripcion':
                    $parametros[$campo] = ValidadorDatos::texto(
                        $valor,
                        $campo,
                        true
                    );
                    break;

                case 'tiempo_limite':
                    $parametros[$campo] = $this->validarEnteroOpcional(
                        $valor,
                        $campo
                    );
                    break;

                case 'preguntas_por_bloque':
                    $parametros[$campo] = $this->validarPreguntasPorBloque(
                        $valor
                    );
                    break;

                case 'modo_tiempo':
                    if (
                        !is_string($valor)
                        || !in_array($valor, TiempoActividad::MODOS, true)
                    ) {
                        throw new InvalidArgumentException(
                            'El modo de tiempo no es válido.'
                        );
                    }

                    $parametros[$campo] = $valor;
                    break;

                case 'puntaje_minimo':
                    $parametros[$campo] = $this->validarPuntajeMinimo(
                        $valor
                    );
                    break;

                case 'fecha_limite':
                    $parametros[$campo] = TiempoActividad::normalizarFechaLimite(
                        $valor
                    );
                    break;

                case 'estado':
                    $parametros[$campo] = ValidadorDatos::estado($valor);
                    break;

                default:
                    continue 2;
            }

            $sets[] = $campo . ' = :' . $campo;
        }

        if ($sets === []) {
            throw new InvalidArgumentException(
                'No se enviaron campos válidos para actualizar.'
            );
        }

        $sql = 'UPDATE actividades SET '
            . implode(', ', $sets)
            . ' WHERE id_actividad = :id_actividad';

        $imagenesNuevas = [];
        $imagenesAntiguasAEliminar = [];
        $formatoNuevo = $parametros['formato'] ?? $actividadActual['formato'] ?? JuegoActividad::PREGUNTAS;
        if ($formatoNuevo === JuegoActividad::MEMORAMA && isset($parametros['configuracion_juego'])) {
            $configuracionAnterior = $actividadActual !== null
                && ($actividadActual['formato'] ?? '') === JuegoActividad::MEMORAMA
                    ? JuegoActividad::decodificar($actividadActual['configuracion_juego'] ?? null)
                    : null;
            [$parametros['configuracion_juego'], $imagenesNuevas, $imagenesAntiguasAEliminar] = $this->prepararImagenesMemorama(
                (string) $parametros['configuracion_juego'],
                $datos['memorama_imagenes_actuales'] ?? [],
                $configuracionAnterior,
                $configuracionAnterior !== null
            );
        } elseif (
            $actividadActual !== null
            && ($actividadActual['formato'] ?? '') === JuegoActividad::MEMORAMA
            && $formatoNuevo !== JuegoActividad::MEMORAMA
        ) {
            $imagenesAntiguasAEliminar = $this->imagenesDeConfiguracion(
                JuegoActividad::decodificar($actividadActual['configuracion_juego'] ?? null)
            );
        }

        try {
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($parametros);
        } catch (Throwable $exception) {
            foreach ($imagenesNuevas as $nombre) {
                ImagenSubida::eliminar($nombre, 'memorama');
            }
            throw $exception;
        }

        foreach ($imagenesAntiguasAEliminar as $nombre) {
            ImagenSubida::eliminar($nombre, 'memorama');
        }

        return $stmt->rowCount() > 0;
    }

    /**
     * Actualiza una actividad con los datos del formulario de edición.
     *
     * Aplica las mismas reglas que crear(), incluida la conversión de
     * minutos a segundos según el modo de tiempo. No modifica el estado
     * (Activo/Inactivo): eso se hace con cambiarEstado().
     *
     * No falla si el usuario guarda sin cambiar nada.
     */
    public function actualizarDesdeFormulario(int $idActividad, array $datos): void
    {
        if ($this->obtenerPorId($idActividad) === null) {
            throw new InvalidArgumentException(
                'La actividad que intentas editar no existe.'
            );
        }

        [$modoTiempo, $tiempoLimite, $preguntasPorBloque]
            = $this->resolverTiempo($datos);

        $this->actualizar($idActividad, [
            'id_tema' => $datos['id_tema'] ?? null,
            'titulo' => $datos['titulo'] ?? null,
            'descripcion' => $datos['descripcion'] ?? null,
            'tipo' => $datos['tipo'] ?? 'Cuestionario',
            'formato' => $datos['formato'] ?? JuegoActividad::PREGUNTAS,
            'contenido_juego_texto' => $datos['contenido_juego_texto'] ?? '',
            'ruleta_max_preguntas' => $datos['ruleta_max_preguntas'] ?? JuegoActividad::RULETA_PREGUNTAS_DEFAULT,
            'memorama_imagenes_actuales' => $datos['memorama_imagenes_actuales'] ?? [],
            'modo_tiempo' => $modoTiempo,
            'tiempo_limite' => $tiempoLimite,
            'preguntas_por_bloque' => $preguntasPorBloque,
            'puntaje_minimo' => $datos['puntaje_minimo'] ?? null,
            'fecha_limite' => $datos['fecha_limite'] ?? null,
        ]);
    }

    /**
     * Cambia el estado de una actividad.
     */
    public function cambiarEstado(int $idActividad, string $estado): bool
    {
        return $this->actualizar(
            $idActividad,
            ['estado' => $estado]
        );
    }

    /**
     * Elimina una actividad.
     */
    public function eliminar(int $idActividad): bool
    {
        $actividad = $this->obtenerPorId($idActividad);
        $stmt = $this->conn->prepare(
            'DELETE FROM actividades WHERE id_actividad = :id_actividad'
        );

        $stmt->execute(['id_actividad' => $idActividad]);
        $eliminada = $stmt->rowCount() > 0;
        if ($eliminada && ($actividad['formato'] ?? '') === JuegoActividad::MEMORAMA) {
            foreach ($this->imagenesDeConfiguracion(JuegoActividad::decodificar($actividad['configuracion_juego'] ?? null)) as $nombre) {
                ImagenSubida::eliminar($nombre, 'memorama');
            }
        }

        return $eliminada;
    }

    /**
     * Cuenta las preguntas registradas en una actividad.
     */
    public function contarPreguntas(int $idActividad): int
    {
        $stmt = $this->conn->prepare(
            'SELECT COUNT(*) FROM preguntas
             WHERE id_actividad = :id_actividad'
        );

        $stmt->execute(['id_actividad' => $idActividad]);

        return (int) $stmt->fetchColumn();
    }

    /** Asegura que cada sección de la ruleta pertenezca al mismo curso y tenga preguntas jugables. */
    private function validarConfiguracionRuleta(int $idTemaBase, ?string $json): string
    {
        $config = JuegoActividad::decodificar($json);
        $secciones = is_array($config['secciones'] ?? null) ? $config['secciones'] : [];
        $idsTemas = array_values(array_unique(array_map(
            static fn(array $seccion): int => (int) ($seccion['id_tema'] ?? 0),
            array_filter($secciones, 'is_array')
        )));
        if (count($idsTemas) < 3 || count($idsTemas) > 6 || in_array(0, $idsTemas, true)) {
            throw new InvalidArgumentException('La ruleta debe tener entre 3 y 6 temas válidos.');
        }
        $cantidadMaxima = filter_var($config['max_preguntas'] ?? null, FILTER_VALIDATE_INT);
        if (
            $cantidadMaxima === false
            || $cantidadMaxima < JuegoActividad::RULETA_PREGUNTAS_MIN
            || $cantidadMaxima > JuegoActividad::RULETA_PREGUNTAS_MAX
        ) {
            throw new InvalidArgumentException('La cantidad de preguntas de la ruleta debe estar entre 10 y 20.');
        }

        $consultaCurso = $this->conn->prepare(
            "SELECT c.id_curso
             FROM temas t
             INNER JOIN modulos m ON m.id_modulo = t.id_modulo AND m.estado = 'Activo'
             INNER JOIN cursos c ON c.id_curso = m.id_curso AND c.estado = 'Activo'
             WHERE t.id_tema = ? AND t.estado = 'Activo'"
        );
        $consultaCurso->execute([$idTemaBase]);
        $idCurso = $consultaCurso->fetchColumn();
        if ($idCurso === false) {
            throw new InvalidArgumentException('El tema principal de la ruleta no está disponible.');
        }

        $marcadores = implode(',', array_fill(0, count($idsTemas), '?'));
        $consultaTemas = $this->conn->prepare(
            "SELECT t.id_tema, c.id_curso
             FROM temas t
             INNER JOIN modulos m ON m.id_modulo = t.id_modulo AND m.estado = 'Activo'
             INNER JOIN cursos c ON c.id_curso = m.id_curso AND c.estado = 'Activo'
             WHERE t.estado = 'Activo' AND t.id_tema IN ($marcadores)"
        );
        $consultaTemas->execute($idsTemas);
        $temasEncontrados = $consultaTemas->fetchAll(PDO::FETCH_KEY_PAIR);
        if (count($temasEncontrados) !== count($idsTemas)) {
            throw new InvalidArgumentException('Todos los temas de la ruleta deben estar activos.');
        }
        foreach ($temasEncontrados as $idTema => $cursoTema) {
            if ((int) $cursoTema !== (int) $idCurso) {
                throw new InvalidArgumentException('Los temas de la ruleta deben pertenecer al mismo curso.');
            }
        }

        $consultaPreguntas = $this->conn->prepare(
            "SELECT a.id_tema,
                    COUNT(p.id_pregunta) AS total
             FROM actividades a
             INNER JOIN preguntas p ON p.id_actividad = a.id_actividad AND p.estado = 'Activo'
             WHERE a.estado = 'Activo'
               AND a.id_tema IN ($marcadores)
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
             GROUP BY a.id_tema"
        );
        $consultaPreguntas->execute($idsTemas);
        $temasConPreguntas = $consultaPreguntas->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($idsTemas as $idTema) {
            if ((int) ($temasConPreguntas[$idTema] ?? 0) < 1) {
                throw new InvalidArgumentException(
                    'Cada tema de la ruleta necesita al menos una pregunta activa de opción única.'
                );
            }
        }
        if (array_sum(array_map('intval', $temasConPreguntas)) < $cantidadMaxima) {
            throw new InvalidArgumentException(
                'Los temas seleccionados deben tener al menos ' . $cantidadMaxima . ' preguntas activas de opción única en total.'
            );
        }

        return $json ?? '{}';
    }

    /**
     * Comprueba que el id_tema sea un entero positivo.
     */
    private function validarIdTema($valor): int
    {
        $idTema = filter_var($valor, FILTER_VALIDATE_INT);

        if ($idTema === false || $idTema < 1) {
            throw new InvalidArgumentException(
                'id_tema debe ser un entero mayor que cero.'
            );
        }

        return $idTema;
    }

    /**
     * Valida un entero opcional no negativo.
     */
    private function validarEnteroOpcional(
        $valor,
        string $campo
    ): ?int {
        if ($valor === null || $valor === '') {
            return null;
        }

        $numero = filter_var($valor, FILTER_VALIDATE_INT);

        if ($numero === false || $numero < 0) {
            throw new InvalidArgumentException(
                $campo . ' debe ser un entero igual o mayor que cero.'
            );
        }

        return $numero;
    }

    /**
     * Valida cuántas preguntas tendrá cada bloque.
     *
     * Permite null cuando no se usa el modo por bloques.
     */
    private function validarPreguntasPorBloque($valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $cantidad = filter_var($valor, FILTER_VALIDATE_INT);

        if (
            $cantidad === false
            || $cantidad < TiempoActividad::MIN_PREGUNTAS_BLOQUE
            || $cantidad > TiempoActividad::MAX_PREGUNTAS_BLOQUE
        ) {
            throw new InvalidArgumentException(sprintf(
                'La cantidad de preguntas por bloque debe ser un entero entre %d y %d.',
                TiempoActividad::MIN_PREGUNTAS_BLOQUE,
                TiempoActividad::MAX_PREGUNTAS_BLOQUE
            ));
        }

        return $cantidad;
    }

    /**
     * Interpreta los campos de tiempo y devuelve:
     *
     * [modo_tiempo, tiempo_limite en segundos, preguntas_por_bloque]
     *
     * sin_limite: no usa límite de tiempo.
     * total: convierte tiempo_minutos a segundos.
     * por_pregunta: utiliza tiempo_por_pregunta en segundos.
     * por_bloque: convierte tiempo_por_bloque_minutos a segundos
     *             y valida preguntas_por_bloque.
     *
     * Si no llega modo_tiempo, mantiene la compatibilidad
     * con llamadas antiguas que envían tiempo_limite en segundos.
     */
    private function resolverTiempo(array $datos): array
    {
        $modo = $datos['modo_tiempo'] ?? null;

        // Compatibilidad con llamadas antiguas.
        if ($modo === null || $modo === '') {
            $segundos = $this->validarEnteroOpcional(
                $datos['tiempo_limite'] ?? null,
                'tiempo_limite'
            );

            return ($segundos === null || $segundos === 0)
                ? [TiempoActividad::SIN_LIMITE, null, null]
                : [TiempoActividad::TOTAL, $segundos, null];
        }

        if (
            !is_string($modo)
            || !in_array($modo, TiempoActividad::MODOS, true)
        ) {
            throw new InvalidArgumentException(
                'El modo de tiempo no es válido.'
            );
        }

        if ($modo === TiempoActividad::SIN_LIMITE) {
            return [TiempoActividad::SIN_LIMITE, null, null];
        }

        // Tiempo total para toda la actividad.
        if ($modo === TiempoActividad::TOTAL) {
            $minutos = filter_var(
                $datos['tiempo_minutos'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (
                $minutos === false
                || $minutos < TiempoActividad::MIN_TOTAL_MINUTOS
                || $minutos > TiempoActividad::MAX_TOTAL_MINUTOS
            ) {
                throw new InvalidArgumentException(sprintf(
                    'La duración total debe ser un número entero de minutos entre %d y %d.',
                    TiempoActividad::MIN_TOTAL_MINUTOS,
                    TiempoActividad::MAX_TOTAL_MINUTOS
                ));
            }

            return [
                TiempoActividad::TOTAL,
                $minutos * 60,
                null
            ];
        }

        // Nuevo modo: tiempo independiente para cada bloque.
        if ($modo === TiempoActividad::POR_BLOQUE) {
            // Se admite tiempo_bloque_minutos como alias.
            $minutos = filter_var(
                $datos['tiempo_por_bloque_minutos']
                    ?? $datos['tiempo_bloque_minutos']
                    ?? null,
                FILTER_VALIDATE_INT
            );

            if (
                $minutos === false
                || $minutos < TiempoActividad::MIN_BLOQUE_MINUTOS
                || $minutos > TiempoActividad::MAX_BLOQUE_MINUTOS
            ) {
                throw new InvalidArgumentException(sprintf(
                    'La duración de cada bloque debe ser un número entero de minutos entre %d y %d.',
                    TiempoActividad::MIN_BLOQUE_MINUTOS,
                    TiempoActividad::MAX_BLOQUE_MINUTOS
                ));
            }

            $preguntasPorBloque = $this->validarPreguntasPorBloque(
                $datos['preguntas_por_bloque'] ?? null
            );

            if ($preguntasPorBloque === null) {
                throw new InvalidArgumentException(
                    'Debes indicar cuántas preguntas tendrá cada bloque.'
                );
            }

            return [
                TiempoActividad::POR_BLOQUE,
                $minutos * 60,
                $preguntasPorBloque
            ];
        }

        // Tiempo individual por pregunta.
        $segundos = filter_var(
            $datos['tiempo_por_pregunta'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            $segundos === false
            || $segundos < TiempoActividad::MIN_PREGUNTA_SEGUNDOS
            || $segundos > TiempoActividad::MAX_PREGUNTA_SEGUNDOS
        ) {
            throw new InvalidArgumentException(sprintf(
                'El tiempo por pregunta debe ser un número entero de segundos entre %d y %d.',
                TiempoActividad::MIN_PREGUNTA_SEGUNDOS,
                TiempoActividad::MAX_PREGUNTA_SEGUNDOS
            ));
        }

        return [
            TiempoActividad::POR_PREGUNTA,
            $segundos,
            null
        ];
    }

    /**
     * Valida un número decimal opcional no negativo.
     */
    private function validarDecimalOpcional(
        $valor,
        string $campo
    ): ?float {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (!is_numeric($valor) || (float) $valor < 0) {
            throw new InvalidArgumentException(
                $campo . ' debe ser un número igual o mayor que cero.'
            );
        }

        return (float) $valor;
    }

    /**
     * Valida el puntaje mínimo porcentual.
     */
    private function validarPuntajeMinimo($valor): ?float
    {
        $puntajeMinimo = $this->validarDecimalOpcional(
            $valor,
            'puntaje_minimo'
        );

        if ($puntajeMinimo !== null && $puntajeMinimo > 100) {
            throw new InvalidArgumentException(
                'El puntaje mínimo debe ser un porcentaje entre 0 y 100.'
            );
        }

        return $puntajeMinimo;
    }

    /**
     * Procesa varias imágenes para un memorama usando la misma validación que
     * ImagenSubida, sin depender de constantes o métodos inexistentes.
     */
    private function procesarVariasImagenesMemorama(
        string $campo,
        string $carpeta,
        string $etiqueta,
        int $maximo,
        int $maxBytesPorArchivo,
        int $maxBytesTotales
    ): array {
        $archivo = $_FILES[$campo] ?? null;

        if (!is_array($archivo) || !isset($archivo['name']) || !is_array($archivo['name'])) {
            return [];
        }

        $tiposPermitidos = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
        ];

        $nombres = [];
        $bytesTotales = 0;

        foreach (array_keys($archivo['name']) as $indice) {
            $nombreOriginal = $archivo['name'][$indice] ?? null;
            if (!is_string($nombreOriginal) || $nombreOriginal === '') {
                continue;
            }

            $error = $archivo['error'][$indice] ?? UPLOAD_ERR_NO_FILE;
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($error !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException($etiqueta . ' no se pudo recibir. Inténtalo de nuevo.');
            }

            $temporal = (string) ($archivo['tmp_name'][$indice] ?? '');
            if ($temporal === '' || !is_uploaded_file($temporal)) {
                throw new InvalidArgumentException('La carga del archivo no es válida.');
            }

            $extension = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
            $tamano = @filesize($temporal);
            $info = @getimagesize($temporal);

            if (
                $tamano === false
                || $tamano < 1
                || $tamano > $maxBytesPorArchivo
                || !isset($tiposPermitidos[$extension])
                || $info === false
                || ($info['mime'] ?? '') !== $tiposPermitidos[$extension]
            ) {
                throw new InvalidArgumentException(
                    $etiqueta . ' debe ser JPG, PNG, GIF o WebP y no superar ' . (int) ceil($maxBytesPorArchivo / 1024 / 1024) . ' MB.'
                );
            }

            if (count($nombres) >= $maximo) {
                throw new InvalidArgumentException('Se excedió el máximo de imágenes permitidas para el memorama.');
            }

            $bytesTotales += (int) $tamano;
            if ($bytesTotales > $maxBytesTotales) {
                throw new InvalidArgumentException('La suma total de las imágenes del memorama supera el tamaño permitido.');
            }

            $directorio = __DIR__ . '/../../public/assets/img/' . $carpeta . '/';
            if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
                throw new RuntimeException('No se pudo crear la carpeta de imágenes.');
            }

            $nombre = bin2hex(random_bytes(16)) . '.' . $extension;
            if (!move_uploaded_file($temporal, $directorio . $nombre)) {
                throw new RuntimeException('No se pudo guardar la imagen.');
            }

            $nombres[] = $nombre;
        }

        return $nombres;
    }

    /**
     * Adjunta una imagen a cada pareja de memorama y preserva las imágenes
     * existentes al editar. Devuelve JSON, archivos nuevos y archivos viejos
     * que se pueden borrar después de guardar en la base de datos.
     */
    private function prepararImagenesMemorama(
        string $json,
        $imagenesActuales,
        ?array $configuracionAnterior,
        bool $permitirMemoramaAnteriorSinImagenes
    ): array {
        $configuracion = json_decode($json, true);
        if (!is_array($configuracion) || !is_array($configuracion['items'] ?? null)) {
            throw new InvalidArgumentException('No se pudo preparar el contenido del memorama.');
        }

        $nombresAnteriores = $this->imagenesDeConfiguracion($configuracionAnterior);
        $imagenesNuevas = $this->procesarVariasImagenesMemorama(
            'memorama_imagenes',
            'memorama',
            'La imagen de la pareja',
            16,
            5 * 1024 * 1024,
            20 * 1024 * 1024
        );

        if ($imagenesNuevas === [] && $nombresAnteriores === [] && $permitirMemoramaAnteriorSinImagenes) {
            return [$json, [], []];
        }

        $usadas = [];
        try {
            $actualesPorIndice = is_array($imagenesActuales) ? $imagenesActuales : [];
            $itemsConfiguracion = array_values($configuracion['items']);
            foreach ($itemsConfiguracion as $indice => &$item) {
                $imagen = $imagenesNuevas[$indice] ?? null;
                if ($imagen === null) {
                    $imagenEnFormulario = $actualesPorIndice[$indice] ?? null;
                    if (
                        is_string($imagenEnFormulario)
                        && in_array($imagenEnFormulario, $nombresAnteriores, true)
                        && ImagenSubida::nombreValido($imagenEnFormulario)
                        && is_file(__DIR__ . '/../../public/assets/img/memorama/' . $imagenEnFormulario)
                    ) {
                        $imagen = $imagenEnFormulario;
                    }
                }
                if ($imagen === null) {
                    throw new InvalidArgumentException('Selecciona una imagen para cada pareja del memorama.');
                }
                $item['imagen'] = $imagen;
                $usadas[] = $imagen;
            }
            unset($item);

            $configuracion['items'] = $itemsConfiguracion;
            $jsonActualizado = json_encode($configuracion, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            foreach ($imagenesNuevas as $nombre) {
                ImagenSubida::eliminar($nombre, 'memorama');
            }
            throw $exception;
        }

        $antiguasAEliminar = array_values(array_diff($nombresAnteriores, $usadas));
        return [$jsonActualizado, array_values($imagenesNuevas), $antiguasAEliminar];
    }

    /** @return array<int, string> */
    private function imagenesDeConfiguracion(?array $configuracion): array
    {
        $imagenes = [];
        foreach (($configuracion['items'] ?? []) as $item) {
            $nombre = is_array($item) ? ($item['imagen'] ?? null) : null;
            if (is_string($nombre) && ImagenSubida::nombreValido($nombre)) {
                $imagenes[] = $nombre;
            }
        }
        return array_values(array_unique($imagenes));
    }
}
