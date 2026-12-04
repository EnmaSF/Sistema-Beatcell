/**
 * Juegos dentro de una pregunta (relacionar, memorama, ahorcado y sopa de letras).
 * Cada juego guarda su estado en el campo oculto respuestas[ID]; el puntaje lo calcula el servidor.
 * Los botones son type="button" para no enviar el formulario de la actividad.
 */
(function () {
    'use strict';

    // En actividad.php existe el formulario; en la vista previa de gestión no (se monta con window.BeatCellJuegos.montar).
    const formulario = document.getElementById('form-actividad');

    function crear(etiqueta, clase, texto) {
        const nodo = document.createElement(etiqueta);
        if (clase) nodo.className = clase;
        if (texto !== undefined) nodo.textContent = texto;
        return nodo;
    }

    async function consultarServidor(datos) {
        const cuerpo = new URLSearchParams(datos);
        cuerpo.set('token', formulario.querySelector('[name="token"]').value);
        const respuesta = await fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: cuerpo.toString(),
            credentials: 'same-origin'
        });
        let json;
        try { json = await respuesta.json(); } catch (_) { throw new Error('No se pudo comprobar la jugada.'); }
        if (!json.ok) throw new Error(json.error || 'No se pudo comprobar la jugada.');
        return json;
    }

    /**
     * Monta un juego dentro de `raiz`.
     * opciones (solo vista previa): { config, consultar } para no depender del servidor.
     */
    function iniciar(raiz, opciones) {
        const config = opciones && opciones.config
            ? opciones.config
            : JSON.parse(raiz.querySelector('[data-juego-config]').textContent);
        const consultar = opciones && opciones.consultar ? opciones.consultar : consultarServidor;
        const area = raiz.querySelector('[data-juego-area]');
        const mensaje = raiz.querySelector('[data-juego-mensaje]');
        const oculto = raiz.querySelector('[data-juego-respuesta]');
        const idPregunta = raiz.dataset.idPregunta;

        // Cambia el valor y avisa al formulario para que habilite el botón de enviar.
        function guardar(valor) {
            oculto.value = valor;
            oculto.dispatchEvent(new Event('input', { bubbles: true }));
            oculto.dispatchEvent(new Event('change', { bubbles: true }));
        }

        const juegos = { relacionar, memorama, ahorcado, sopa_letras: sopa, anagrama, crucigrama };
        const juego = juegos[raiz.dataset.tipo];
        if (juego) juego();

        // ---------------------------------------------------------- relacionar
        // Dos columnas: se toca un concepto y su pareja y se dibuja una línea de color entre ambos.
        function relacionar() {
            const COLORES = ['#2864c5', '#d34b4b', '#23945a', '#e08a00', '#8a3ffc', '#0f9db0'];
            const svgNs = 'http://www.w3.org/2000/svg';
            const elegidas = {};        // indice del concepto -> token de la pareja
            const botonesIzq = new Map(); // indice -> botón
            const botonesDer = new Map(); // token -> botón
            let pendiente = null;       // { lado: 'izq' | 'der', clave }

            const caja = crear('div', 'juego-relacionar-doble');
            const lienzo = document.createElementNS(svgNs, 'svg');
            lienzo.setAttribute('class', 'juego-relacionar-lineas');
            lienzo.setAttribute('aria-hidden', 'true');
            const colIzq = crear('div', 'juego-relacionar-col');
            const colDer = crear('div', 'juego-relacionar-col');

            function crearBoton(texto, lado, clave) {
                const boton = crear('button', 'juego-relacionar-item', texto);
                boton.type = 'button';
                boton.addEventListener('click', () => tocar(lado, clave));
                return boton;
            }

            config.izquierda.forEach((fila) => {
                const boton = crearBoton(fila.texto, 'izq', fila.indice);
                botonesIzq.set(fila.indice, boton);
                colIzq.appendChild(boton);
            });
            config.opciones.forEach((opcion) => {
                const boton = crearBoton(opcion.texto, 'der', opcion.token);
                botonesDer.set(opcion.token, boton);
                colDer.appendChild(boton);
            });
            caja.append(lienzo, colIzq, colDer);

            const limpiar = crear('button', 'juego-sopa-deshacer', 'Borrar todas las líneas');
            limpiar.type = 'button';
            limpiar.addEventListener('click', () => {
                Object.keys(elegidas).forEach((k) => delete elegidas[k]);
                pendiente = null;
                refrescar();
            });
            area.append(caja, limpiar);

            // Cada concepto conserva su color mientras exista; así se distinguen las líneas.
            function colorDe(indice) {
                const posicion = config.izquierda.findIndex((fila) => fila.indice === indice);
                return COLORES[posicion % COLORES.length];
            }

            function tocar(lado, clave) {
                const indiceIzq = lado === 'izq' ? clave : null;
                const tokenDer = lado === 'der' ? clave : null;

                if (pendiente === null) {
                    // Si ya estaba unido, se desune y queda listo para unirse de nuevo.
                    if (lado === 'izq' && elegidas[clave] !== undefined) delete elegidas[clave];
                    if (lado === 'der') {
                        const dueno = Object.keys(elegidas).find((k) => elegidas[k] === clave);
                        if (dueno !== undefined) delete elegidas[dueno];
                    }
                    pendiente = { lado, clave };
                } else if (pendiente.lado === lado) {
                    pendiente = pendiente.clave === clave ? null : { lado, clave };
                } else {
                    const izq = lado === 'izq' ? indiceIzq : pendiente.clave;
                    const der = lado === 'der' ? tokenDer : pendiente.clave;
                    // Una pareja solo puede pertenecer a un concepto.
                    Object.keys(elegidas).forEach((k) => { if (elegidas[k] === der) delete elegidas[k]; });
                    elegidas[izq] = der;
                    pendiente = null;
                }
                refrescar();
            }

            function dibujar() {
                lienzo.replaceChildren();
                const base = caja.getBoundingClientRect();
                if (base.width === 0) return; // tarjeta oculta: se vuelve a dibujar al mostrarse
                lienzo.setAttribute('viewBox', '0 0 ' + base.width + ' ' + base.height);
                Object.keys(elegidas).forEach((k) => {
                    const a = botonesIzq.get(Number(k));
                    const b = botonesDer.get(elegidas[k]);
                    if (!a || !b) return;
                    const ra = a.getBoundingClientRect();
                    const rb = b.getBoundingClientRect();
                    const x1 = ra.right - base.left;
                    const y1 = ra.top + ra.height / 2 - base.top;
                    const x2 = rb.left - base.left;
                    const y2 = rb.top + rb.height / 2 - base.top;
                    const medio = (x1 + x2) / 2;
                    const linea = document.createElementNS(svgNs, 'path');
                    linea.setAttribute('d', 'M ' + x1 + ' ' + y1 + ' C ' + medio + ' ' + y1 + ', ' + medio + ' ' + y2 + ', ' + x2 + ' ' + y2);
                    linea.setAttribute('fill', 'none');
                    linea.setAttribute('stroke', colorDe(Number(k)));
                    linea.setAttribute('stroke-width', '4');
                    linea.setAttribute('stroke-linecap', 'round');
                    lienzo.appendChild(linea);
                });
            }

            function refrescar() {
                const total = config.izquierda.length;
                const hechas = Object.keys(elegidas).length;
                const tokensUsados = new Map(Object.keys(elegidas).map((k) => [elegidas[k], Number(k)]));

                botonesIzq.forEach((boton, indice) => {
                    const unido = elegidas[indice] !== undefined;
                    boton.style.setProperty('--color-par', unido ? colorDe(indice) : '');
                    boton.classList.toggle('unido', unido);
                    boton.classList.toggle('activo', pendiente !== null && pendiente.lado === 'izq' && pendiente.clave === indice);
                    boton.setAttribute('aria-pressed', String(unido));
                });
                botonesDer.forEach((boton, token) => {
                    const dueno = tokensUsados.get(token);
                    boton.style.setProperty('--color-par', dueno !== undefined ? colorDe(dueno) : '');
                    boton.classList.toggle('unido', dueno !== undefined);
                    boton.classList.toggle('activo', pendiente !== null && pendiente.lado === 'der' && pendiente.clave === token);
                    boton.setAttribute('aria-pressed', String(dueno !== undefined));
                });
                limpiar.disabled = hechas === 0;
                mensaje.textContent = hechas + ' de ' + total + ' conceptos unidos.' +
                    (pendiente ? ' Ahora toca su pareja en la otra columna.' : '');
                guardar(hechas > 0 ? JSON.stringify(elegidas) : '');
                dibujar();
            }

            // Redibuja al cambiar el tamaño o al mostrarse la tarjeta (modo "por pregunta").
            if (window.ResizeObserver) new ResizeObserver(dibujar).observe(caja);
            window.addEventListener('resize', dibujar);
            refrescar();
        }

        // ------------------------------------------------------------- memorama
        function memorama() {
            const tablero = crear('div', 'juego-memorama');
            // 4 columnas (3 si hay pocas cartas): quedan filas completas y ordenadas.
            if (config.cartas.length <= 6) tablero.dataset.pocas = '1';
            let primera = null;
            let bloqueado = false;
            let encontradas = 0;
            const botones = new Map();

            config.cartas.forEach((carta) => {
                const boton = crear('button', 'juego-carta');
                boton.type = 'button';
                boton.setAttribute('aria-label', 'Carta sin voltear');
                const frente = crear('span', 'juego-carta-frente');
                if (carta.imagen) {
                    const imagen = document.createElement('img');
                    imagen.src = carta.imagen;
                    imagen.alt = '';
                    frente.appendChild(imagen);
                }
                if (carta.texto) frente.appendChild(crear('span', 'juego-carta-texto', carta.texto));
                boton.append(crear('span', 'juego-carta-dorso', '?'), frente);
                boton.addEventListener('click', () => voltear(carta.id, boton));
                botones.set(carta.id, boton);
                tablero.appendChild(boton);
            });
            area.appendChild(tablero);
            mensaje.textContent = '0 de ' + config.total + ' parejas encontradas.';

            async function voltear(id, boton) {
                if (bloqueado || boton.classList.contains('volteada') || boton.classList.contains('encontrada')) return;
                boton.classList.add('volteada');
                boton.setAttribute('aria-label', 'Carta: ' + boton.textContent.replace('?', '').trim());
                if (primera === null) { primera = id; return; }

                const idPrimera = primera;
                primera = null;
                bloqueado = true;
                try {
                    const datos = await consultar({
                        ajax: 'juego_memorama', id_pregunta: idPregunta, primera: idPrimera, segunda: id
                    });
                    if (datos.correcta) {
                        [idPrimera, id].forEach((carta) => {
                            botones.get(carta).classList.add('encontrada');
                            botones.get(carta).disabled = true;
                        });
                        encontradas = datos.encontradas;
                        mensaje.textContent = datos.completo
                            ? '¡Encontraste todas las parejas!'
                            : encontradas + ' de ' + datos.total + ' parejas encontradas.';
                    } else {
                        mensaje.textContent = 'No son pareja. Inténtalo de nuevo.';
                        await new Promise((resolver) => window.setTimeout(resolver, 900));
                        [idPrimera, id].forEach((carta) => botones.get(carta).classList.remove('volteada'));
                    }
                    guardar('jugado');
                } catch (error) {
                    [idPrimera, id].forEach((carta) => {
                        if (!botones.get(carta).classList.contains('encontrada')) botones.get(carta).classList.remove('volteada');
                    });
                    mensaje.textContent = error.message;
                } finally {
                    bloqueado = false;
                }
            }
        }

        // ------------------------------------------------------------- ahorcado
        function ahorcado() {
            const palabra = crear('div', 'juego-palabra');
            palabra.setAttribute('aria-live', 'polite');
            const pista = crear('p', 'juego-pista', 'Pista: ' + config.pista);
            const errores = crear('p', 'juego-errores');
            const teclado = crear('div', 'juego-teclado');
            let progreso = Array(config.longitud).fill('_');
            let terminado = false;
            let enCurso = false;

            function pintar(numErrores) {
                palabra.textContent = progreso.join(' ');
                errores.textContent = 'Errores: ' + numErrores + ' de ' + config.max_errores + '  ' +
                    '♥'.repeat(config.max_errores - numErrores) + '♡'.repeat(numErrores);
            }

            'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('').forEach((letra) => {
                const tecla = crear('button', 'juego-tecla', letra);
                tecla.type = 'button';
                tecla.addEventListener('click', async () => {
                    if (terminado || enCurso) return;
                    enCurso = true;
                    try {
                        const datos = await consultar({ ajax: 'juego_ahorcado', id_pregunta: idPregunta, letra });
                        tecla.disabled = true;
                        tecla.classList.add(datos.acierto ? 'acierto' : 'error');
                        progreso = datos.progreso;
                        pintar(datos.errores);
                        if (datos.terminado) {
                            terminado = true;
                            teclado.querySelectorAll('button').forEach((boton) => { boton.disabled = true; });
                            mensaje.textContent = datos.ganado
                                ? '¡Adivinaste la palabra!'
                                : 'Se acabaron los intentos. La palabra era: ' + datos.progreso.join('');
                        } else {
                            mensaje.textContent = datos.acierto ? '¡Bien! Esa letra está.' : 'Esa letra no está.';
                        }
                        guardar('jugado');
                    } catch (error) {
                        mensaje.textContent = error.message;
                    } finally {
                        enCurso = false;
                    }
                });
                teclado.appendChild(tecla);
            });

            pintar(0);
            area.append(pista, palabra, errores, teclado);
        }

        // ------------------------------------------------------------- anagrama
        // Se tocan las letras mezcladas para formar la palabra; tocar una letra puesta la devuelve.
        function anagrama() {
            const respuestas = {};

            function actualizar() {
                const conLetras = Object.keys(respuestas).filter((k) => respuestas[k] !== '');
                const completas = config.palabras.filter((p) => (respuestas[p.indice] || '').length === p.longitud).length;
                mensaje.textContent = completas + ' de ' + config.palabras.length + ' palabras completas.';
                const valor = {};
                conLetras.forEach((k) => { valor[k] = respuestas[k]; });
                guardar(conLetras.length ? JSON.stringify(valor) : '');
            }

            config.palabras.forEach((p) => {
                const bloque = crear('div', 'juego-anagrama-bloque');
                bloque.appendChild(crear('p', 'juego-pista',
                    p.pista ? 'Pista: ' + p.pista : 'Palabra de ' + p.longitud + ' letras'));
                const zonaRespuesta = crear('div', 'juego-fichas');
                const zonaLetras = crear('div', 'juego-fichas');
                const borrar = crear('button', 'juego-sopa-deshacer', 'Borrar');
                borrar.type = 'button';
                let armada = []; // posiciones (en p.letras) elegidas, en orden

                const fichas = p.letras.map((letra, posicion) => {
                    const ficha = crear('button', 'juego-ficha', letra);
                    ficha.type = 'button';
                    ficha.addEventListener('click', () => {
                        if (armada.includes(posicion) || armada.length >= p.longitud) return;
                        armada.push(posicion);
                        pintar();
                    });
                    zonaLetras.appendChild(ficha);
                    return ficha;
                });

                function pintar() {
                    zonaRespuesta.replaceChildren();
                    for (let k = 0; k < p.longitud; k++) {
                        const posicion = armada[k];
                        const lleno = posicion !== undefined;
                        const hueco = crear('button', 'juego-ficha juego-ficha-hueco', lleno ? p.letras[posicion] : '');
                        hueco.type = 'button';
                        hueco.setAttribute('aria-label', lleno ? 'Quitar la letra ' + p.letras[posicion] : 'Espacio vacío');
                        if (lleno) {
                            hueco.addEventListener('click', () => {
                                armada = armada.filter((x) => x !== posicion);
                                pintar();
                            });
                        } else {
                            hueco.disabled = true;
                        }
                        zonaRespuesta.appendChild(hueco);
                    }
                    fichas.forEach((ficha, posicion) => { ficha.disabled = armada.includes(posicion); });
                    borrar.disabled = armada.length === 0;
                    respuestas[p.indice] = armada.map((x) => p.letras[x]).join('');
                    actualizar();
                }

                borrar.addEventListener('click', () => { armada = []; pintar(); });
                bloque.append(zonaRespuesta, zonaLetras, borrar);
                area.appendChild(bloque);
                pintar();
            });
        }

        // ----------------------------------------------------------- crucigrama
        function crucigrama() {
            const celdas = new Map(); // "fila,col" -> { input, dirs: Set, numero }
            let direccion = 'h';

            config.palabras.forEach((p) => {
                for (let k = 0; k < p.longitud; k++) {
                    const fila = p.fila + (p.dir === 'v' ? k : 0);
                    const col = p.col + (p.dir === 'h' ? k : 0);
                    const clave = fila + ',' + col;
                    const entrada = celdas.get(clave) || { input: null, dirs: new Set(), numero: null, fila, col };
                    entrada.dirs.add(p.dir);
                    if (k === 0) entrada.numero = p.numero;
                    celdas.set(clave, entrada);
                }
            });

            const envoltura = crear('div', 'juego-cruci-envoltura');
            const tabla = crear('div', 'juego-cruci');
            tabla.style.setProperty('--columnas', String(config.columnas));
            envoltura.appendChild(tabla);

            function enfocar(fila, col) {
                const destino = celdas.get(fila + ',' + col);
                if (!destino) return false;
                destino.input.focus();
                destino.input.select();
                return true;
            }

            function mover(entrada, paso) {
                const df = direccion === 'v' ? paso : 0;
                const dc = direccion === 'h' ? paso : 0;
                enfocar(entrada.fila + df, entrada.col + dc);
            }

            function actualizar() {
                const valor = {};
                let escritas = 0;
                celdas.forEach((entrada, clave) => {
                    if (entrada.input.value) { valor[clave] = entrada.input.value; escritas++; }
                });
                mensaje.textContent = 'Letras escritas: ' + escritas + ' de ' + celdas.size + '.';
                guardar(escritas ? JSON.stringify(valor) : '');
            }

            for (let fila = 0; fila < config.filas; fila++) {
                for (let col = 0; col < config.columnas; col++) {
                    const entrada = celdas.get(fila + ',' + col);
                    if (!entrada) {
                        tabla.appendChild(crear('div', 'juego-cruci-vacia'));
                        continue;
                    }
                    const caja = crear('div', 'juego-cruci-celda');
                    const input = document.createElement('input');
                    input.type = 'text';
                    input.maxLength = 1;
                    input.autocomplete = 'off';
                    input.autocapitalize = 'characters';
                    input.spellcheck = false;
                    input.className = 'juego-cruci-input';
                    input.setAttribute('aria-label', 'Casilla fila ' + (fila + 1) + ', columna ' + (col + 1));
                    entrada.input = input;
                    if (entrada.numero !== null) caja.appendChild(crear('span', 'juego-cruci-numero', String(entrada.numero)));
                    caja.appendChild(input);
                    tabla.appendChild(caja);

                    input.addEventListener('focus', () => {
                        if (entrada.dirs.size === 1) direccion = [...entrada.dirs][0];
                    });
                    input.addEventListener('click', () => {
                        // Una casilla que cruza dos palabras cambia de sentido al tocarla de nuevo.
                        if (entrada.dirs.size === 2 && document.activeElement === input && input.dataset.tocada === '1') {
                            direccion = direccion === 'h' ? 'v' : 'h';
                        }
                        input.dataset.tocada = '1';
                    });
                    input.addEventListener('blur', () => { input.dataset.tocada = ''; });
                    input.addEventListener('input', () => {
                        const letra = (input.value.match(/\p{L}/u) || [''])[0].toUpperCase();
                        input.value = letra;
                        if (letra) mover(entrada, 1);
                        actualizar();
                    });
                    input.addEventListener('keydown', (evento) => {
                        const flechas = { ArrowLeft: [0, -1, 'h'], ArrowRight: [0, 1, 'h'], ArrowUp: [-1, 0, 'v'], ArrowDown: [1, 0, 'v'] };
                        if (flechas[evento.key]) {
                            evento.preventDefault();
                            const [df, dc, dir] = flechas[evento.key];
                            if (enfocar(entrada.fila + df, entrada.col + dc)) direccion = dir;
                        } else if (evento.key === 'Backspace' && input.value === '') {
                            evento.preventDefault();
                            mover(entrada, -1);
                        }
                    });
                }
            }

            function listaPistas(titulo, dir) {
                const bloque = crear('div', 'juego-cruci-pistas');
                bloque.appendChild(crear('h4', '', titulo));
                const lista = crear('ol', '');
                config.palabras.filter((p) => p.dir === dir).sort((a, b) => a.numero - b.numero).forEach((p) => {
                    const item = crear('li', '');
                    const boton = crear('button', 'juego-cruci-pista', p.numero + '. ' + p.pista + ' (' + p.longitud + ')');
                    boton.type = 'button';
                    boton.addEventListener('click', () => {
                        direccion = p.dir;
                        enfocar(p.fila, p.col);
                    });
                    item.appendChild(boton);
                    lista.appendChild(item);
                });
                bloque.appendChild(lista);
                return bloque;
            }

            const pistas = crear('div', 'juego-cruci-listas');
            pistas.append(listaPistas('Horizontales', 'h'), listaPistas('Verticales', 'v'));
            area.append(envoltura, pistas);
            mensaje.textContent = 'Letras escritas: 0 de ' + celdas.size + '.';
        }

        // ---------------------------------------------------------------- sopa
        // Cada palabra se valida en el servidor; al acertar se pinta con un color distinto.
        function sopa() {
            const COLORES = ['#fca5a5', '#fcd34d', '#86efac', '#93c5fd', '#c4b5fd', '#f9a8d4', '#fdba74', '#5eead4'];
            const filas = config.rejilla;
            const tabla = crear('div', 'juego-sopa');
            tabla.style.setProperty('--columnas', String(filas[0] ? filas[0].length : 0));
            const celdas = [];
            let inicio = null;
            let ocupado = false;
            let terminada = false;

            const lista = crear('ul', 'juego-sopa-terminos');
            const itemsLista = config.terminos.map((texto, indice) => {
                const li = crear('li', 'juego-sopa-termino', texto);
                li.dataset.indice = String(indice);
                lista.appendChild(li);
                return li;
            });

            filas.forEach((fila, r) => {
                celdas[r] = [];
                fila.forEach((letra, c) => {
                    const celda = crear('button', 'juego-sopa-celda', letra);
                    celda.type = 'button';
                    celda.addEventListener('click', () => elegir(r, c));
                    celdas[r][c] = celda;
                    tabla.appendChild(celda);
                });
            });
            area.append(lista, tabla);
            mensaje.textContent = '0 de ' + config.total + ' términos encontrados.';

            function linea(a, b) {
                const dr = b.r - a.r;
                const dc = b.c - a.c;
                if (dr === 0 && dc === 0) return null;
                if (dr !== 0 && dc !== 0 && Math.abs(dr) !== Math.abs(dc)) return null;
                const pasos = Math.max(Math.abs(dr), Math.abs(dc));
                const celdasLinea = [];
                for (let i = 0; i <= pasos; i++) {
                    celdasLinea.push({ r: a.r + Math.sign(dr) * i, c: a.c + Math.sign(dc) * i });
                }
                return celdasLinea;
            }

            function limpiarInicio() {
                if (inicio) celdas[inicio.r][inicio.c].classList.remove('inicio');
                inicio = null;
            }

            async function elegir(r, c) {
                if (ocupado || terminada) return;
                if (inicio === null) {
                    inicio = { r, c };
                    celdas[r][c].classList.add('inicio');
                    return;
                }
                const cadena = linea(inicio, { r, c });
                limpiarInicio();
                if (cadena === null) {
                    mensaje.textContent = 'Marca en línea recta: horizontal, vertical o diagonal.';
                    return;
                }

                ocupado = true;
                try {
                    const datos = await consultar({
                        ajax: 'juego_sopa', id_pregunta: idPregunta, seleccion: JSON.stringify(cadena)
                    });
                    if (datos.correcta) {
                        const color = COLORES[datos.indice % COLORES.length];
                        cadena.forEach((p) => {
                            const celda = celdas[p.r][p.c];
                            celda.classList.add('encontrada');
                            celda.style.background = color;
                            celda.style.borderColor = color;
                        });
                        const li = itemsLista[datos.indice];
                        if (li) {
                            li.classList.add('encontrado');
                            li.style.setProperty('--color-termino', color);
                        }
                        terminada = datos.completo;
                        mensaje.textContent = datos.completo
                            ? '¡Encontraste todos los términos!'
                            : '¡Correcto! ' + datos.encontradas + ' de ' + datos.total + ' términos encontrados.';
                    } else {
                        mensaje.textContent = 'Esa selección no es un término. Inténtalo de nuevo.';
                        cadena.forEach((p) => celdas[p.r][p.c].classList.add('error'));
                        window.setTimeout(() => cadena.forEach((p) => celdas[p.r][p.c].classList.remove('error')), 600);
                    }
                    guardar('jugado');
                } catch (error) {
                    mensaje.textContent = error.message;
                } finally {
                    ocupado = false;
                }
            }
        }
    }

    window.BeatCellJuegos = { montar: iniciar };
    if (formulario) {
        document.querySelectorAll('[data-juego-pregunta]').forEach((raiz) => iniciar(raiz));
    }
})();
