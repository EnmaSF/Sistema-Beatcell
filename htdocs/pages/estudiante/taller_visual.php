<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';
AuthMiddleware::requireRole(['Estudiante'], '../auth/login.php');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Taller Visual: Diagnóstico de PCB | BeatCell</title>
    <link rel="stylesheet" href="../../public/assets/css/taller-visual.css">
    <link rel="stylesheet" href="../../public/assets/css/estudiante.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/estudiante.css') ?>">
    <script defer src="../../public/assets/js/taller-visual.js"></script>
</head>
<body>
<?php require __DIR__ . '/_navegacion.php'; ?>
<main class="taller-contenedor">
    <header class="taller-encabezado">
        <div>
            <div class="taller-etiquetas"><span>Mejora · Taller interactivo</span><span>Inspección de hardware</span></div>
            <h1>Taller Visual Interactivo: Diagnóstico en Tarjeta Madre y Fuentes Buck</h1>
            <p>Explora los componentes, conoce su función y practica cómo localizar fallas comunes en una placa electrónica.</p>
        </div>
        <div class="taller-modos" role="group" aria-label="Modo de taller">
            <button type="button" class="modo-boton activo" data-mode="explorar" aria-pressed="true">◉ Modo exploración</button>
            <button type="button" class="modo-boton" data-mode="diagnostico" aria-pressed="false">ϟ Modo reto de diagnóstico</button>
        </div>
    </header>

    <section class="taller-distribucion" aria-label="Simulación de tarjeta electrónica">
        <div class="pcb-panel">
            <div class="pcb-cabecera"><span><i></i> PCB LAYOUT · ETAPA REGULADORA DE POTENCIA (PSU-V1.2)</span><span data-hint>Selecciona un punto interactivo</span></div>
            <div class="pcb-escena">
                <img src="../../public/assets/img/taller-pcb.png" alt="Vista de una placa electrónica con cinco componentes numerados" class="pcb-imagen">
                <button class="pcb-punto punto-1 seleccionado" style="left:18%;top:49%" data-component="dc" aria-label="Componente 1: conector DC">1</button>
                <button class="pcb-punto punto-2" style="left:32%;top:21%" data-component="mosfet" aria-label="Componente 2: MOSFET">2</button>
                <button class="pcb-punto punto-3" style="left:41%;top:39%" data-component="banco" aria-label="Componente 3: banco de capacitores">3</button>
                <button class="pcb-punto punto-4" style="left:49%;top:21%" data-component="bobinas" aria-label="Componente 4: bobinas">4</button>
                <button class="pcb-punto punto-5" style="left:53%;top:50%" data-component="pwm" aria-label="Componente 5: controlador PWM">5</button>
            </div>
            <div class="pcb-lista" role="group" aria-label="Componentes de la placa">
                <button class="pcb-tab activo" data-component="dc">1. Conector DC</button>
                <button class="pcb-tab" data-component="mosfet">2. MOSFET</button>
                <button class="pcb-tab" data-component="banco">3. Banco de capacitores</button>
                <button class="pcb-tab" data-component="bobinas">4. Bobinas</button>
                <button class="pcb-tab" data-component="pwm">5. Controlador PWM</button>
            </div>
        </div>

        <aside class="ficha-panel" aria-live="polite">
            <span class="ficha-etiqueta">FICHA TÉCNICA DEL COMPONENTE</span>
            <h2 data-title>Conector DC Input 12V / 19V</h2>
            <p class="ficha-serigrafia" data-label>Serigrafía: REV A PSU-V1.2 / J1 · 12.0 VDC continuo</p>
            <section class="ficha-bloque">
                <h3>ⓘ Función en el circuito</h3>
                <p data-function>Punto de entrada principal de voltaje desde la fuente externa. Conecta la energía a las etapas de protección y regulación.</p>
            </section>
            <section class="ficha-bloque prueba">
                <h3>⌁ Procedimiento de prueba</h3>
                <p data-test>Punta negra a tierra metálica y punta roja al pin central o terminal positivo. Debe medir 12 V exactos con variación menor a 0.2 V.</p>
            </section>
            <section class="ficha-bloque falla">
                <h3>ⓘ Falla típica observada en taller</h3>
                <p data-failure>Pin central desoldado, pistas quemadas por chisporroteo o diodo supresor de transitorios en corto a tierra.</p>
            </section>
            <div class="modo-reto" hidden>
                <p class="reto-instruccion" data-challenge>La placa no enciende. ¿Qué componente revisarías primero para comprobar si recibe alimentación?</p>
                <div class="reto-opciones" data-options></div>
                <p class="reto-feedback" data-feedback role="status"></p>
                <button type="button" class="reto-siguiente" data-next>Otro caso</button>
            </div>
        </aside>
    </section>
    <p class="taller-nota"><strong>Nota de seguridad:</strong> esta simulación es educativa. Las mediciones reales deben hacerse con el equipo desconectado cuando corresponda y siguiendo las indicaciones del instructor.</p>
</main>
</body>
</html>
