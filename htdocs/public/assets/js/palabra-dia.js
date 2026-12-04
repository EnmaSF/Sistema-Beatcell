(function () {
    'use strict';

    const panel = document.querySelector('[data-panel="palabra"]');
    if (!panel) return;

    /* ------------------------------------------------------------------
       Banco de palabras del curso de reparación de celulares, tablets y PC.
       Formato: [PALABRA, pista]. Sin tildes ni Ñ, entre 3 y 9 letras.
       Puedes agregar más palabras al final sin problema.
       ------------------------------------------------------------------ */
    const PALABRAS = [
        ['RAM', 'Memoria temporal donde el equipo guarda lo que está usando.'],
        ['PANTALLA', 'Componente que muestra la imagen; se daña con golpes o presión.'],
        ['BATERIA', 'Almacena la energía que alimenta el equipo.'],
        ['PLACA', 'Circuito principal donde se conectan todos los componentes.'],
        ['CHIP', 'Circuito integrado pequeño que cumple una función específica.'],
        ['FLEX', 'Cable plano flexible que une la placa con pantalla, botones o cámara.'],
        ['PUERTO', 'Entrada donde se conecta un cable o accesorio.'],
        ['DISCO', 'Unidad donde el computador guarda sus archivos de forma permanente.'],
        ['CABLE', 'Conductor que lleva señales o energía entre dos puntos.'],
        ['SOLDAR', 'Unir componentes con estaño y calor.'],
        ['ESTANO', 'Metal en aleación que se funde para soldar.'],
        ['CAUTIN', 'Herramienta con punta caliente usada para soldar.'],
        ['TESTER', 'Instrumento que mide voltaje, continuidad y resistencia.'],
        ['VOLTAJE', 'Diferencia de potencial eléctrico, medida en voltios.'],
        ['CORRIENTE', 'Flujo de electrones que circula por un conductor.'],
        ['RESISTOR', 'Componente que limita el paso de la corriente.'],
        ['DIODO', 'Componente que deja pasar la corriente en un solo sentido.'],
        ['FUSIBLE', 'Se abre ante un exceso de corriente para proteger el circuito.'],
        ['CAPACITOR', 'Componente que almacena carga eléctrica temporalmente.'],
        ['BOBINA', 'Componente enrollado que almacena energía en un campo magnético.'],
        ['CPU', 'Procesador: el cerebro que ejecuta las instrucciones del equipo.'],
        ['GPU', 'Procesador encargado de los gráficos.'],
        ['BIOS', 'Programa básico de la placa que inicia el computador.'],
        ['FIRMWARE', 'Software grabado dentro de un dispositivo para controlarlo.'],
        ['FORMATEO', 'Borrar un disco y prepararlo para instalar el sistema de nuevo.'],
        ['DRIVER', 'Programa que permite al sistema usar un componente de hardware.'],
        ['VIRUS', 'Software malicioso que daña el equipo o roba información.'],
        ['BACKUP', 'Copia de seguridad de la información antes de reparar.'],
        ['SIM', 'Tarjeta que identifica la línea del celular.'],
        ['BANDEJA', 'Pieza del celular donde se inserta la tarjeta SIM.'],
        ['ANTENA', 'Capta y envía señales de red o wifi.'],
        ['WIFI', 'Conexión inalámbrica a internet.'],
        ['BLUETOOTH', 'Conexión inalámbrica de corto alcance entre dispositivos.'],
        ['CAMARA', 'Módulo que toma fotos y graba video.'],
        ['PARLANTE', 'Reproduce el sonido del equipo.'],
        ['ALTAVOZ', 'Otro nombre del parlante.'],
        ['VIBRADOR', 'Motor pequeño que hace vibrar el celular.'],
        ['TACTIL', 'Capa de la pantalla que detecta el toque de los dedos.'],
        ['LCD', 'Tipo de pantalla de cristal líquido con luz de fondo.'],
        ['OLED', 'Pantalla cuyos píxeles emiten luz propia.'],
        ['TECLADO', 'Conjunto de teclas para escribir.'],
        ['TOUCHPAD', 'Superficie táctil de la laptop que reemplaza al mouse.'],
        ['BISAGRA', 'Pieza que permite abrir y cerrar la tapa de una laptop.'],
        ['CARCASA', 'Cubierta exterior que protege el equipo.'],
        ['TORNILLO', 'Pieza roscada que sujeta las partes del equipo.'],
        ['PINZA', 'Herramienta para sujetar piezas diminutas.'],
        ['ESPATULA', 'Herramienta plana para separar pantallas y tapas.'],
        ['COOLER', 'Ventilador que enfría el procesador.'],
        ['DISIPADOR', 'Pieza metálica que aleja el calor del procesador.'],
        ['FUENTE', 'Entrega energía a todos los componentes de un PC.'],
        ['CARGADOR', 'Accesorio que suministra energía a la batería.'],
        ['CONECTOR', 'Pieza que permite unir cables o componentes.'],
        ['SENSOR', 'Detecta cambios como luz, movimiento o huella.'],
        ['HUELLA', 'Dato biométrico que desbloquea el celular.'],
        ['MEMORIA', 'Espacio donde se guardan datos.'],
        ['SSD', 'Disco de estado sólido, más rápido que el disco mecánico.'],
        ['HDD', 'Disco duro mecánico con platos giratorios.'],
        ['HDMI', 'Puerto que transmite audio y video digital.'],
        ['REINICIO', 'Apagar y volver a encender el sistema.'],
        ['FALLA', 'Defecto que impide el funcionamiento correcto.'],
        ['HUMEDAD', 'Causa común de daño por líquidos en las placas.'],
        ['OXIDO', 'Corrosión que daña los contactos metálicos.'],
        ['ALCOHOL', 'Isopropílico: se usa para limpiar placas y contactos.'],
        ['CALOR', 'Exceso que daña componentes si no se disipa.'],
        ['ROOT', 'Acceso de administrador total en Android.'],
        ['ANDROID', 'Sistema operativo móvil de Google.'],
        ['IOS', 'Sistema operativo del iPhone.'],
        ['WINDOWS', 'Sistema operativo de Microsoft.'],
        ['LINUX', 'Sistema operativo de código abierto.'],
        ['BOOT', 'Proceso de arranque del sistema.'],
        ['SOFTWARE', 'Parte lógica del equipo: programas y sistemas.'],
        ['HARDWARE', 'Parte física del equipo.'],
        ['PIXEL', 'Punto mínimo de color de una pantalla.'],
        ['VOLTIO', 'Unidad de medida del voltaje.'],
        ['AMPERIO', 'Unidad de medida de la corriente.'],
        ['OHMIO', 'Unidad de medida de la resistencia.'],
        ['VATIO', 'Unidad de medida de la potencia.'],
        ['MASA', 'Referencia de cero voltios en un circuito.'],
        ['PINES', 'Terminales metálicas de un chip o conector.'],
        ['SOCKET', 'Zócalo de la placa donde se instala el procesador.'],
        ['RANURA', 'Espacio de la placa donde se inserta una tarjeta o memoria.'],
        ['TARJETA', 'Placa o módulo que añade una función al equipo.'],
        ['MICROSD', 'Tarjeta de memoria pequeña para celulares.'],
        ['LIMPIEZA', 'Mantenimiento que retira polvo y suciedad.'],
        ['VIDRIO', 'Cubierta frontal que protege la pantalla.'],
        ['TEMPLADO', 'Tipo de vidrio protector resistente a golpes.'],
        ['JACK', 'Conector de audio de 3.5 mm.'],
        ['CARGA', 'Proceso de recuperar la energía de la batería.'],
        ['LAPTOP', 'Computador portátil.'],
        ['TABLET', 'Dispositivo móvil de pantalla táctil, más grande que un celular.'],
        ['CELULAR', 'Teléfono móvil.'],
        ['MOUSE', 'Periférico que mueve el puntero en pantalla.'],
        ['MONITOR', 'Pantalla externa de un computador de escritorio.'],
        ['GABINETE', 'Caja que aloja los componentes de un PC.'],
        ['ENCENDIDO', 'Proceso o botón que pone en marcha el equipo.'],
        ['BOTON', 'Pieza que se presiona para encender o subir el volumen.'],
        ['CACHE', 'Memoria muy rápida y temporal.'],
        ['LICENCIA', 'Permiso legal para usar un software.'],
        ['RECOVERY', 'Modo de recuperación del celular.']
    ];

    const MAX_INTENTOS = 6;
    const FILAS_TECLADO = ['QWERTYUIOP', 'ASDFGHJKL', 'ZXCVBNM'];

    const idEstudiante = (panel.dataset.estudiante || '').trim() || 'anonimo';
    const CLAVE = 'beatcell_palabra_dia_v1_' + idEstudiante;

    const el = {
        tablero: panel.querySelector('#tablero-palabra'),
        teclado: panel.querySelector('#teclado-palabra'),
        mensaje: panel.querySelector('#mensaje-palabra'),
        pista: panel.querySelector('#pista-palabra'),
        botonPista: panel.querySelector('#boton-pista-palabra'),
        resultado: panel.querySelector('#resultado-palabra'),
        rachaActual: panel.querySelector('#racha-actual'),
        rachaMejor: panel.querySelector('#racha-mejor'),
        ganadas: panel.querySelector('#palabra-ganadas')
    };

    /* ----------------------------- Fechas ----------------------------- */
    function fechaLocal(d) {
        d = d || new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function numeroDia() {
        const d = new Date();
        return Math.floor(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()) / 86400000);
    }

    function fechaAyer() {
        const d = new Date();
        d.setDate(d.getDate() - 1);
        return fechaLocal(d);
    }

    const hoy = fechaLocal();

    /* ------------- Palabra propia de cada estudiante (determinista) ------------- */
    function hash(texto) {
        let h = 2166136261;
        for (let i = 0; i < texto.length; i++) {
            h ^= texto.charCodeAt(i);
            h = Math.imul(h, 16777619);
        }
        return h >>> 0;
    }

    function generadorAzar(semilla) {
        let a = semilla;
        return function () {
            a |= 0;
            a = (a + 0x6D2B79F5) | 0;
            let t = Math.imul(a ^ (a >>> 15), 1 | a);
            t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
            return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
        };
    }

    // Cada estudiante tiene su propio orden de palabras y su propio punto de partida.
    // La palabra del día se calcula siempre igual para ese estudiante y esa fecha,
    // así que recargar la página no la cambia.
    function palabraDeHoy() {
        const azar = generadorAzar(hash('beatcell|orden|' + idEstudiante));
        const orden = PALABRAS.map(function (_, i) { return i; });
        for (let i = orden.length - 1; i > 0; i--) {
            const j = Math.floor(azar() * (i + 1));
            const tmp = orden[i];
            orden[i] = orden[j];
            orden[j] = tmp;
        }
        const desfase = hash('beatcell|desfase|' + idEstudiante) % PALABRAS.length;
        return PALABRAS[orden[(numeroDia() + desfase) % PALABRAS.length]];
    }

    /* ----------------------------- Estado ----------------------------- */
    function datosIniciales() {
        return {
            racha: { actual: 0, mejor: 0, ultimaVictoria: null },
            ganadas: 0,
            jugadas: 0,
            dia: null,
            palabra: null,
            intentos: [],
            resultado: null
        };
    }

    function cargar() {
        try {
            const crudo = localStorage.getItem(CLAVE);
            if (crudo) return Object.assign(datosIniciales(), JSON.parse(crudo));
        } catch (e) { /* almacenamiento no disponible */ }
        return datosIniciales();
    }

    function guardar() {
        try {
            localStorage.setItem(CLAVE, JSON.stringify(datos));
        } catch (e) { /* almacenamiento no disponible */ }
    }

    const datos = cargar();

    if (datos.dia !== hoy || !datos.palabra) {
        datos.dia = hoy;
        datos.palabra = palabraDeHoy()[0];
        datos.intentos = [];
        datos.resultado = null;
        guardar();
    }

    function pistaDe(palabra) {
        const fila = PALABRAS.find(function (p) { return p[0] === palabra; });
        return fila ? fila[1] : '';
    }

    function rachaVisible() {
        const u = datos.racha.ultimaVictoria;
        return (u === hoy || u === fechaAyer()) ? datos.racha.actual : 0;
    }

    const objetivo = datos.palabra;
    const longitud = objetivo.length;
    let actual = '';
    let pistaAbierta = false;

    /* ----------------------------- Lógica ----------------------------- */
    function evaluar(intento) {
        const res = new Array(longitud).fill('ausente');
        const restantes = {};
        for (let i = 0; i < longitud; i++) {
            if (intento[i] === objetivo[i]) {
                res[i] = 'correcta';
            } else {
                restantes[objetivo[i]] = (restantes[objetivo[i]] || 0) + 1;
            }
        }
        for (let i = 0; i < longitud; i++) {
            if (res[i] !== 'correcta' && restantes[intento[i]] > 0) {
                res[i] = 'presente';
                restantes[intento[i]]--;
            }
        }
        return res;
    }

    function registrarVictoria() {
        const r = datos.racha;
        r.actual = r.ultimaVictoria === fechaAyer() ? r.actual + 1 : 1;
        r.mejor = Math.max(r.mejor, r.actual);
        r.ultimaVictoria = hoy;
        datos.ganadas++;
        datos.jugadas++;
    }

    function registrarDerrota() {
        datos.racha.actual = 0;
        datos.jugadas++;
    }

    function enviar() {
        if (datos.resultado) return;
        if (actual.length !== longitud) {
            mostrarMensaje('La palabra de hoy tiene ' + longitud + ' letras.');
            return;
        }
        datos.intentos.push(actual);
        actual = '';

        if (datos.intentos[datos.intentos.length - 1] === objetivo) {
            datos.resultado = 'ganada';
            registrarVictoria();
        } else if (datos.intentos.length >= MAX_INTENTOS) {
            datos.resultado = 'perdida';
            registrarDerrota();
        }
        guardar();
        dibujar(true);
    }

    function agregarLetra(letra) {
        if (datos.resultado || actual.length >= longitud) return;
        actual += letra;
        mostrarMensaje('');
        dibujar(false);
    }

    function borrarLetra() {
        if (datos.resultado || !actual) return;
        actual = actual.slice(0, -1);
        mostrarMensaje('');
        dibujar(false);
    }

    /* ----------------------------- Dibujo ----------------------------- */
    function mostrarMensaje(texto) {
        el.mensaje.textContent = texto;
    }

    function dibujarTablero(animarUltima) {
        el.tablero.style.setProperty('--columnas', longitud);
        el.tablero.innerHTML = '';
        for (let f = 0; f < MAX_INTENTOS; f++) {
            const fila = document.createElement('div');
            fila.className = 'pd-fila';
            const intento = datos.intentos[f];
            const evaluacion = intento ? evaluar(intento) : null;
            for (let c = 0; c < longitud; c++) {
                const celda = document.createElement('div');
                celda.className = 'pd-celda';
                if (intento) {
                    celda.textContent = intento[c];
                    celda.classList.add('pd-' + evaluacion[c]);
                    if (animarUltima && f === datos.intentos.length - 1) {
                        celda.classList.add('pd-revelar');
                        celda.style.animationDelay = (c * 90) + 'ms';
                    }
                } else if (f === datos.intentos.length && !datos.resultado && actual[c]) {
                    celda.textContent = actual[c];
                    celda.classList.add('pd-escrita');
                }
                fila.appendChild(celda);
            }
            el.tablero.appendChild(fila);
        }
        el.tablero.setAttribute('aria-label', 'Tablero de ' + MAX_INTENTOS + ' intentos para una palabra de ' + longitud + ' letras');
    }

    function estadosTeclas() {
        const prioridad = { ausente: 1, presente: 2, correcta: 3 };
        const estados = {};
        datos.intentos.forEach(function (intento) {
            const ev = evaluar(intento);
            for (let i = 0; i < intento.length; i++) {
                const previo = estados[intento[i]];
                if (!previo || prioridad[ev[i]] > prioridad[previo]) estados[intento[i]] = ev[i];
            }
        });
        return estados;
    }

    function dibujarTeclado() {
        const estados = estadosTeclas();
        el.teclado.innerHTML = '';
        FILAS_TECLADO.forEach(function (letras, indice) {
            const fila = document.createElement('div');
            fila.className = 'pd-fila-teclado';
            if (indice === 2) fila.appendChild(crearTecla('ENTER', 'Enviar', 'pd-tecla-ancha', enviar));
            letras.split('').forEach(function (letra) {
                const t = crearTecla(letra, letra, estados[letra] ? 'pd-' + estados[letra] : '', function () { agregarLetra(letra); });
                fila.appendChild(t);
            });
            if (indice === 2) fila.appendChild(crearTecla('⌫', 'Borrar', 'pd-tecla-ancha', borrarLetra));
            el.teclado.appendChild(fila);
        });
    }

    function crearTecla(texto, etiqueta, clase, accion) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'pd-tecla ' + clase;
        b.textContent = texto;
        b.setAttribute('aria-label', etiqueta);
        b.disabled = !!datos.resultado;
        b.addEventListener('click', accion);
        return b;
    }

    function dibujarEstadisticas() {
        el.rachaActual.textContent = rachaVisible();
        el.rachaMejor.textContent = datos.racha.mejor;
        el.ganadas.textContent = datos.ganadas + '/' + datos.jugadas;
    }

    function dibujarPista() {
        const visible = pistaAbierta || datos.resultado || datos.intentos.length >= 3;
        el.pista.hidden = !visible;
        el.botonPista.hidden = visible;
        el.pista.textContent = visible ? 'Pista: ' + pistaDe(objetivo) : '';
    }

    let temporizador = null;

    function dibujarResultado() {
        if (!datos.resultado) {
            el.resultado.hidden = true;
            return;
        }
        const gano = datos.resultado === 'ganada';
        el.resultado.hidden = false;
        el.resultado.className = 'pd-resultado ' + (gano ? 'pd-resultado-ok' : 'pd-resultado-fallo');
        const racha = rachaVisible();
        el.resultado.innerHTML =
            '<strong>' + (gano ? '¡Correcto! La palabra era ' : 'La palabra de hoy era ') + objetivo + '.</strong>' +
            '<span>' + pistaDe(objetivo) + '</span>' +
            '<span>' + (gano
                ? 'Racha actual: ' + racha + (racha === 1 ? ' día.' : ' días.')
                : 'Tu racha volvió a 0. Mañana puedes empezar otra.') + '</span>' +
            '<span class="pd-cuenta">Próxima palabra en <b id="cuenta-palabra">--:--:--</b></span>';
        iniciarCuenta();
    }

    function iniciarCuenta() {
        if (temporizador) clearInterval(temporizador);
        function tic() {
            const ahora = new Date();
            const manana = new Date(ahora.getFullYear(), ahora.getMonth(), ahora.getDate() + 1);
            const falta = manana - ahora;
            if (falta <= 1000) {
                location.reload();
                return;
            }
            const h = Math.floor(falta / 3600000);
            const m = Math.floor((falta % 3600000) / 60000);
            const s = Math.floor((falta % 60000) / 1000);
            const nodo = document.getElementById('cuenta-palabra');
            if (nodo) nodo.textContent = [h, m, s].map(function (n) { return String(n).padStart(2, '0'); }).join(':');
        }
        tic();
        temporizador = setInterval(tic, 1000);
    }

    function dibujar(animarUltima) {
        dibujarTablero(animarUltima);
        dibujarTeclado();
        dibujarEstadisticas();
        dibujarPista();
        if (datos.resultado && !el.resultado.innerHTML) dibujarResultado();
        if (!datos.resultado) {
            el.resultado.hidden = true;
            el.resultado.innerHTML = '';
        }
    }

    /* ----------------------------- Eventos ----------------------------- */
    el.botonPista.addEventListener('click', function () {
        pistaAbierta = true;
        dibujarPista();
    });

    document.addEventListener('keydown', function (e) {
        if (panel.hidden || e.ctrlKey || e.metaKey || e.altKey) return;
        const destino = e.target;
        if (destino && (destino.tagName === 'INPUT' || destino.tagName === 'TEXTAREA')) return;
        const enBoton = destino && destino.tagName === 'BUTTON';
        const enMiTeclado = enBoton && el.teclado.contains(destino);
        if (enBoton && !enMiTeclado) return;

        if (e.key === 'Enter') {
            e.preventDefault();
            enviar();
        } else if (e.key === 'Backspace') {
            e.preventDefault();
            borrarLetra();
        } else if (/^[a-zA-Z]$/.test(e.key)) {
            e.preventDefault();
            agregarLetra(e.key.toUpperCase());
        }
    });

    dibujar(false);
    mostrarMensaje(datos.resultado ? '' : 'Adivina la palabra técnica de hoy. Tiene ' + longitud + ' letras.');
})();
