<?php
require_once __DIR__ . '/../../src/Support/ViewHelpers.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
AuthMiddleware::requireRole(['Estudiante'], '../auth/login.php');
header('Location: cursos.php');
exit;

// Identificador del estudiante para la "Palabra del día" (palabra y racha propias de cada uno).
// AJUSTA estas claves a las que use tu sistema de sesión si ninguna coincide.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$idEstudiante = $_SESSION['usuario_id']
    ?? $_SESSION['id_usuario']
    ?? $_SESSION['user_id']
    ?? $_SESSION['id']
    ?? ($_SESSION['usuario']['id'] ?? ($_SESSION['usuario']['id_usuario'] ?? 'anonimo'));
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Talleres de modalidades | BeatCell</title>
    <link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/talleres-modalidades.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/talleres-modalidades.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/memorama.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/memorama.css') ?>">
    <link rel="stylesheet" href="../../public/assets/css/palabra-dia.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/palabra-dia.css') ?>">
    <script defer src="../../public/assets/js/talleres-modalidades.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/talleres-modalidades.js') ?>"></script>
    <script defer src="../../public/assets/js/memorama.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/memorama.js') ?>"></script>
    <script defer src="../../public/assets/js/palabra-dia.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/palabra-dia.js') ?>"></script>
</head>
<body>
<?php require __DIR__ . '/_navegacion.php'; ?>
<main class="talleres-contenedor">
    <header class="talleres-encabezado">
        <p class="talleres-etiqueta">BeatCell · Aprende practicando</p>
        <h1>Talleres de modalidades</h1>
        <p>Repasa conceptos de tecnología celular con pequeños retos. Elige uno y prueba lo que sabes.</p>
    </header>

    <nav class="modalidades-pestanas" aria-label="Modalidades de práctica">
        <button class="modalidad-pestana activa" type="button" data-pestana="crucigrama" aria-selected="true">Crucigrama técnico</button>
        <button class="modalidad-pestana" type="button" data-pestana="ahorcado" aria-selected="false">Ahorcado electrónico</button>
        <button class="modalidad-pestana" type="button" data-pestana="relacionar" aria-selected="false">Relacionar conceptos</button>
        <button class="modalidad-pestana" type="button" data-pestana="anagramas" aria-selected="false">Anagramas</button>
        <button class="modalidad-pestana" type="button" data-pestana="sopa" aria-selected="false">Sopa de letras</button>
        <button class="modalidad-pestana" type="button" data-pestana="memorama" aria-selected="false">Memorama</button>
        <button class="modalidad-pestana" type="button" data-pestana="palabra" aria-selected="false">Palabra del día</button>
        <button class="modalidad-pestana" type="button" data-pestana="ruleta" aria-selected="false">Ruleta de preguntas</button>
    </nav>

    <section class="modalidad-panel" data-panel="crucigrama">
        <div class="panel-titulo">
            <div>
                <p class="panel-etiqueta">Reto 1</p>
                <h2>Crucigrama técnico</h2>
                <p>Completa las palabras usando las pistas. Cada casilla lleva una letra.</p>
            </div>
            <button class="boton-secundario" type="button" data-reiniciar="crucigrama">Reiniciar</button>
        </div>
        <div class="crucigrama-contenido">
            <div class="crucigrama-tablero" id="tablero-crucigrama" aria-label="Cuadrícula del crucigrama"></div>
            <div class="crucigrama-pistas">
                <h3>Horizontales</h3>
                <p><strong>1.</strong> Base donde se conectan los componentes del equipo.</p>
                <h3>Verticales</h3>
                <p><strong>2.</strong> Conductor que permite llevar señales o energía entre puntos.</p>
                <label class="campo-respuesta">Letra de la casilla seleccionada
                    <input id="letra-crucigrama" type="text" maxlength="1" autocomplete="off" aria-label="Letra para la casilla seleccionada">
                </label>
                <button class="boton-principal" id="comprobar-crucigrama" type="button">Comprobar respuestas</button>
                <p class="mensaje-juego" id="mensaje-crucigrama" aria-live="polite">Selecciona una casilla y escribe una letra.</p>
            </div>
        </div>
    </section>

    <section class="modalidad-panel" data-panel="ahorcado" hidden>
        <div class="panel-titulo">
            <div>
                <p class="panel-etiqueta">Reto 2</p>
                <h2>Ahorcado electrónico</h2>
                <p>Adivina el término técnico antes de quedarte sin intentos.</p>
            </div>
            <button class="boton-secundario" type="button" data-reiniciar="ahorcado">Otro reto</button>
        </div>
        <div class="ahorcado-cuerpo">
            <div class="ahorcado-estadisticas"><span>Errores: <strong id="errores-ahorcado">0</strong> de 6</span><span>Reto <strong id="numero-reto">1</strong> de 3</span></div>
            <p class="pista-ahorcado" id="pista-ahorcado">Pista: componente que permite el paso de corriente principalmente en un sentido.</p>
            <div class="palabra-ahorcado" id="palabra-ahorcado" aria-label="Palabra por adivinar"></div>
            <div class="teclado-ahorcado" id="teclado-ahorcado" aria-label="Letras disponibles"></div>
            <p class="mensaje-juego" id="mensaje-ahorcado" aria-live="polite">Elige una letra para comenzar.</p>
        </div>
    </section>

    <section class="modalidad-panel" data-panel="relacionar" hidden>
        <div class="panel-titulo">
            <div>
                <p class="panel-etiqueta">Reto 3</p>
                <h2>Relacionar conceptos</h2>
                <p>Selecciona un elemento de cada columna para unirlos con una línea. Toca un elemento ya unido para deshacer su unión.</p>
            </div>
            <button class="boton-secundario" type="button" data-reiniciar="relacionar">Reiniciar</button>
        </div>
        <div class="relacionar-tablero" id="tablero-relacionar">
            <svg class="relacionar-lineas" id="lineas-relacionar" aria-hidden="true"></svg>
            <div class="relacionar-columnas">
                <div>
                    <h3>Componente o herramienta</h3>
                    <div class="lista-relacionar" id="columna-conceptos"></div>
                </div>
                <div>
                    <h3>Función</h3>
                    <div class="lista-relacionar" id="columna-funciones"></div>
                </div>
            </div>
        </div>
        <div class="pie-juego">
            <p class="mensaje-juego" id="mensaje-relacionar" aria-live="polite">Has unido 0 de 4 parejas.</p>
            <button class="boton-principal" id="comprobar-relacionar" type="button">Comprobar resultado</button>
        </div>
    </section>

    <section class="modalidad-panel" data-panel="anagramas" hidden>
        <div class="panel-titulo">
            <div>
                <p class="panel-etiqueta">Reto 4</p>
                <h2>Anagramas</h2>
                <p>Ordena las letras para formar el término técnico que describe la pista.</p>
            </div>
            <button class="boton-secundario" type="button" data-reiniciar="anagrama">Otro reto</button>
        </div>
        <div class="anagrama-cuerpo">
            <div class="ahorcado-estadisticas"><span>Reto <strong id="numero-anagrama">1</strong> de 4</span></div>
            <p class="pista-ahorcado" id="pista-anagrama"></p>
            <div class="anagrama-respuesta" id="respuesta-anagrama" aria-label="Respuesta armada"></div>
            <div class="anagrama-fichas" id="fichas-anagrama" aria-label="Letras mezcladas"></div>
            <div class="anagrama-acciones">
                <button class="boton-secundario" id="borrar-anagrama" type="button">Borrar última</button>
                <button class="boton-principal" id="comprobar-anagrama" type="button">Comprobar</button>
            </div>
            <p class="mensaje-juego" id="mensaje-anagrama" aria-live="polite"></p>
        </div>
    </section>
    <section class="modalidad-panel" data-panel="sopa" hidden>
        <div class="panel-titulo">
            <div>
                <p class="panel-etiqueta">Reto 5</p>
                <h2>Sopa de letras</h2>
                <p>Toca la primera y la última letra de cada término. Pueden estar en horizontal, vertical o diagonal, al derecho o al revés.</p>
            </div>
            <button class="boton-secundario" type="button" data-reiniciar="sopa">Nueva sopa</button>
        </div>
        <div class="sopa-contenido">
            <div class="sopa-tablero" id="tablero-sopa" aria-label="Sopa de letras"></div>
            <div class="sopa-pistas">
                <h3>Encuentra estos términos</h3>
                <ul class="sopa-lista" id="lista-sopa"></ul>
                <p class="mensaje-juego" id="mensaje-sopa" aria-live="polite"></p>
            </div>
        </div>
    </section>
    <section class="modalidad-panel" data-panel="memorama" hidden>
        <div class="panel-titulo">
            <div>
                <p class="panel-etiqueta">Reto 6</p>
                <h2>Memorama</h2>
                <p>Memoriza las cartas, encuentra todas las parejas antes de que termine el tiempo y sube de nivel: cada uno trae más cartas.</p>
            </div>
            <button class="boton-secundario" type="button" data-reiniciar="memorama">Reiniciar</button>
        </div>
        <div class="memorama-cuerpo">
            <div class="memorama-estadisticas">
                <div class="memorama-dato">Nivel <strong id="nivel-memorama">1</strong></div>
                <div class="memorama-dato">Tiempo <strong id="tiempo-memorama">0:40</strong></div>
                <div class="memorama-dato">Intentos <strong id="intentos-memorama">0</strong></div>
            </div>
            <div class="memorama-tablero" id="tablero-memorama" aria-label="Cartas del memorama"></div>
            <div class="pie-juego">
            <p class="mensaje-juego" id="mensaje-memorama" aria-live="polite">Abre esta modalidad para cargar el reto.</p>
            <button class="boton-principal" id="iniciar-memorama" type="button">Nueva partida</button>
            </div>
        </div>
    </section>
    <section class="modalidad-panel" data-panel="palabra" data-estudiante="<?= htmlspecialchars((string) $idEstudiante, ENT_QUOTES, 'UTF-8') ?>" hidden>
        <div class="panel-titulo">
            <div>
                <p class="panel-etiqueta">Reto 7</p>
                <h2>Palabra del día</h2>
                <p>Adivina el término técnico de hoy en 6 intentos. Verde: letra bien ubicada. Amarillo: está en la palabra, pero en otra posición. Gris: no está.</p>
            </div>
        </div>
        <div class="pd-cuerpo">
            <div class="pd-estadisticas">
                <div class="pd-dato pd-dato-racha">Racha <strong id="racha-actual">0</strong></div>
                <div class="pd-dato">Mejor racha <strong id="racha-mejor">0</strong></div>
                <div class="pd-dato">Ganadas <strong id="palabra-ganadas">0/0</strong></div>
            </div>
            <div class="pd-tablero" id="tablero-palabra" role="group"></div>
            <button class="boton-secundario pd-boton-pista" id="boton-pista-palabra" type="button">Ver pista</button>
            <p class="pd-pista" id="pista-palabra" hidden></p>
            <div class="pd-teclado" id="teclado-palabra" aria-label="Teclado"></div>
            <p class="mensaje-juego" id="mensaje-palabra" aria-live="polite"></p>
            <div class="pd-resultado" id="resultado-palabra" hidden aria-live="polite"></div>
            <p class="pd-privado">Tu palabra y tu racha son solo tuyas: otros estudiantes tienen una palabra distinta y no ven tu progreso.</p>
        </div>
    </section>
    <section class="modalidad-panel" data-panel="ruleta" hidden>
        <div class="panel-titulo">
            <div>
                <p class="panel-etiqueta">Reto 8</p>
                <h2>Ruleta de preguntas</h2>
                <p>Gira la ruleta, responde preguntas de distintas áreas y trata de conservar tus tres vidas.</p>
            </div>
            <button class="boton-secundario" type="button" data-reiniciar="ruleta">Nueva partida</button>
        </div>
        <div class="ruleta-contenido">
            <div class="ruleta-zona">
                <div class="ruleta-caja">
                    <span class="ruleta-puntero" aria-hidden="true"></span>
                    <svg class="ruleta-disco" id="disco-ruleta" viewBox="-110 -110 220 220" role="img" aria-label="Ruleta con seis categorías"></svg>
                </div>
                <ul class="ruleta-leyenda" id="leyenda-ruleta" aria-label="Categorías de preguntas"></ul>
                <button class="boton-principal" id="girar-ruleta" type="button">Girar la ruleta</button>
            </div>
            <div class="ruleta-pregunta">
                <div class="ahorcado-estadisticas">
                    <span>Aciertos: <strong id="aciertos-ruleta">0</strong></span>
                    <span class="vidas-ruleta" id="vidas-ruleta" aria-label="3 de 3 vidas">♥♥♥</span>
                </div>
                <span class="ruleta-categoria" id="categoria-ruleta" hidden></span>
                <p class="ruleta-texto" id="texto-ruleta" aria-live="polite">Gira la ruleta para recibir tu primera pregunta.</p>
                <div class="ruleta-opciones" id="opciones-ruleta"></div>
                <p class="mensaje-juego" id="mensaje-ruleta" aria-live="polite">Tienes 3 vidas. Cada respuesta incorrecta te quita una.</p>
            </div>
        </div>
    </section>
    <p class="nota-talleres">Estos retos son una demostración inicial con contenido de tecnología celular. No modifican las notas ni el progreso oficial del estudiante.</p>
</main>
</body>
</html>
