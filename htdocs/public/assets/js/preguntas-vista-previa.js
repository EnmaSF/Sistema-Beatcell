/**
 * Vista previa de un juego tal como lo vería el estudiante (gestión de preguntas).
 * Usa los datos del formulario SIN guardar. Reutiliza juego-pregunta.js, y en lugar del servidor
 * simula las comprobaciones en el navegador (el docente conoce las respuestas).
 * El crucigrama y la sopa de letras se generan de nuevo en cada vista previa.
 */
(function () {
    'use strict';

    const RUTA_IMAGENES = '../../public/assets/img/preguntas/';
    const ETIQUETAS = {
        relacionar: 'Relacionar conceptos', memorama: 'Memorama', ahorcado: 'Ahorcado electrónico',
        sopa_letras: 'Sopa de letras', anagrama: 'Anagramas', crucigrama: 'Crucigrama'
    };
    const INSTRUCCIONES = {
        relacionar: 'Toca un concepto de la izquierda y su pareja de la derecha para unirlos con una línea.',
        memorama: 'Voltea las cartas de dos en dos y encuentra todas las parejas.',
        ahorcado: 'Adivina la palabra eligiendo letras. Tienes 6 errores.',
        sopa_letras: 'Encuentra los términos en la rejilla (pueden estar en cualquier dirección). Toca la primera y la última letra de cada uno.',
        anagrama: 'Toca las letras en orden para formar cada palabra.',
        crucigrama: 'Completa el crucigrama con ayuda de las pistas.'
    };
    const CON_PUNTOS_ACIERTO = ['relacionar', 'memorama', 'sopa_letras', 'anagrama', 'crucigrama'];
    const LIMITES = { relacionar: [2, 6], memorama: [2, 8], ahorcado: [1, 1], sopa_letras: [3, 8], anagrama: [1, 5], crucigrama: [3, 8] };

    const el = (id) => document.getElementById(id);
    const azar = (n) => Math.floor(Math.random() * n);
    const mezclar = (lista) => {
        const copia = lista.slice();
        for (let i = copia.length - 1; i > 0; i--) {
            const j = azar(i + 1);
            [copia[i], copia[j]] = [copia[j], copia[i]];
        }
        return copia;
    };
    const normalizar = (texto) => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^A-Za-z]/g, '').toUpperCase();

    let modal = null;
    let urlsTemporales = [];

    // ------------------------------------------------------------ lectura del editor
    function leerFilas() {
        return Array.from(document.querySelectorAll('#filas-juego .fila-juego')).map((fila) => {
            const campo = (prefijo) => fila.querySelector('input[name^="' + prefijo + '"]');
            const archivo = fila.querySelector('input[type="file"]');
            const actual = campo('juego[imagen_actual]');
            let imagen = null;
            if (archivo && archivo.files && archivo.files[0]) {
                imagen = URL.createObjectURL(archivo.files[0]);
                urlsTemporales.push(imagen);
            } else if (actual && actual.value) {
                imagen = RUTA_IMAGENES + encodeURIComponent(actual.value);
            }
            return {
                a: (campo('juego[a]') ? campo('juego[a]').value : '').trim(),
                b: (campo('juego[b]') ? campo('juego[b]').value : '').trim(),
                imagen: imagen
            };
        }).filter((f) => f.a !== '' || f.b !== '');
    }

    // ------------------------------------------------------------ generadores locales
    function generarSopa(palabras) {
        const tam = Math.max(10, Math.min(18, Math.max.apply(null, palabras.map((p) => p.length)) + 2));
        const dirs = [[0, 1], [1, 0], [1, 1], [1, -1], [0, -1], [-1, 0], [-1, -1], [-1, 1]];
        for (let intento = 0; intento < 200; intento++) {
            const g = Array.from({ length: tam }, () => Array(tam).fill(''));
            const ubicaciones = [];
            let ok = true;
            for (const pal of palabras) {
                let colocada = false;
                for (let t = 0; t < 300 && !colocada; t++) {
                    const d = dirs[azar(dirs.length)];
                    const r = azar(tam), c = azar(tam);
                    const fr = r + d[0] * (pal.length - 1), fc = c + d[1] * (pal.length - 1);
                    if (fr < 0 || fr >= tam || fc < 0 || fc >= tam) continue;
                    let cabe = true;
                    for (let k = 0; k < pal.length; k++) {
                        const celda = g[r + d[0] * k][c + d[1] * k];
                        if (celda !== '' && celda !== pal[k]) { cabe = false; break; }
                    }
                    if (!cabe) continue;
                    const cadena = [];
                    for (let k = 0; k < pal.length; k++) {
                        g[r + d[0] * k][c + d[1] * k] = pal[k];
                        cadena.push([r + d[0] * k, c + d[1] * k]);
                    }
                    ubicaciones.push(cadena);
                    colocada = true;
                }
                if (!colocada) { ok = false; break; }
            }
            if (ok) {
                const abc = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
                for (let r = 0; r < tam; r++) for (let c = 0; c < tam; c++) if (g[r][c] === '') g[r][c] = abc[azar(26)];
                return { rejilla: g, ubicaciones: ubicaciones };
            }
        }
        return null;
    }

    function cabeCrucigrama(celdas, usos, palabra, fila, col, dir) {
        const df = dir === 'v' ? 1 : 0, dc = dir === 'h' ? 1 : 0, largo = palabra.length;
        if (celdas[(fila - df) + ',' + (col - dc)] || celdas[(fila + df * largo) + ',' + (col + dc * largo)]) return false;
        let cruces = 0;
        for (let k = 0; k < largo; k++) {
            const r = fila + df * k, c = col + dc * k, clave = r + ',' + c;
            if (celdas[clave]) {
                if (celdas[clave] !== palabra[k] || (usos[clave] && usos[clave][dir])) return false;
                cruces++;
            } else if (celdas[(r + dc) + ',' + (c + df)] || celdas[(r - dc) + ',' + (c - df)]) {
                return false;
            }
        }
        return cruces >= 1;
    }

    function generarCrucigrama(palabras) {
        const total = palabras.length;
        for (let intento = 0; intento < 400; intento++) {
            const orden = mezclar(Array.from({ length: total }, (_, i) => i)).sort((a, b) => palabras[b].length - palabras[a].length);
            const celdas = {}, usos = {}, colocadas = [];
            let ok = true;
            for (let pos = 0; pos < orden.length; pos++) {
                const idx = orden[pos], pal = palabras[idx];
                const candidatos = [];
                if (pos === 0) {
                    candidatos.push([0, 0, 'h']);
                } else {
                    colocadas.forEach((l) => {
                        const otra = palabras[l.indice];
                        for (let i = 0; i < pal.length; i++) for (let j = 0; j < otra.length; j++) {
                            if (pal[i] !== otra[j]) continue;
                            const f = l.dir === 'h' ? l.fila - i : l.fila + j;
                            const c = l.dir === 'h' ? l.col + j : l.col - i;
                            const d = l.dir === 'h' ? 'v' : 'h';
                            if (cabeCrucigrama(celdas, usos, pal, f, c, d)) candidatos.push([f, c, d]);
                        }
                    });
                }
                if (!candidatos.length) { ok = false; break; }
                const elegido = candidatos[azar(candidatos.length)];
                for (let k = 0; k < pal.length; k++) {
                    const clave = (elegido[0] + (elegido[2] === 'v' ? k : 0)) + ',' + (elegido[1] + (elegido[2] === 'h' ? k : 0));
                    celdas[clave] = pal[k];
                    (usos[clave] = usos[clave] || {})[elegido[2]] = true;
                }
                colocadas.push({ indice: idx, fila: elegido[0], col: elegido[1], dir: elegido[2] });
            }
            if (!ok) continue;
            const minF = Math.min.apply(null, colocadas.map((l) => l.fila));
            const minC = Math.min.apply(null, colocadas.map((l) => l.col));
            let maxF = 0, maxC = 0;
            colocadas.forEach((l) => {
                l.fila -= minF; l.col -= minC;
                const largo = palabras[l.indice].length;
                maxF = Math.max(maxF, l.fila + (l.dir === 'v' ? largo - 1 : 0));
                maxC = Math.max(maxC, l.col + (l.dir === 'h' ? largo - 1 : 0));
            });
            if (maxF >= 20 || maxC >= 20) continue;
            colocadas.sort((a, b) => a.fila - b.fila || a.col - b.col);
            const numeros = {};
            let siguiente = 1;
            colocadas.forEach((l) => {
                const clave = l.fila + ',' + l.col;
                if (!numeros[clave]) numeros[clave] = siguiente++;
                l.numero = numeros[clave];
            });
            return { filas: maxF + 1, columnas: maxC + 1, palabras: colocadas };
        }
        return null;
    }

    // ------------------------------------------------------------ construcción de cada juego
    /** Devuelve { config, consultar, comprobar } o { error } si faltan datos. */
    function construir(tipo, filas) {
        const [minimo, maximo] = LIMITES[tipo];
        const validas = filas.filter((f) => tipo === 'ahorcado' || tipo === 'anagrama' || tipo === 'sopa_letras' || tipo === 'crucigrama'
            ? f.a !== '' : f.a !== '' && f.b !== '');
        if (validas.length < minimo) {
            return { error: minimo === 1 ? 'Completa la palabra para ver la vista previa.'
                : 'Completa al menos ' + minimo + ' filas para ver la vista previa.' };
        }
        if (validas.length > maximo) return { error: 'Este juego admite como máximo ' + maximo + ' filas.' };

        if (tipo === 'relacionar') {
            const izquierda = validas.map((f, i) => ({ indice: i, texto: f.a }));
            const opciones = mezclar(validas.map((f, i) => ({ token: 'p' + i, texto: f.b })));
            return {
                config: { izquierda: izquierda, opciones: opciones },
                comprobar: (valor) => {
                    const envio = JSON.parse(valor || '{}');
                    const aciertos = validas.filter((_, i) => envio[i] === 'p' + i).length;
                    return { aciertos: aciertos, total: validas.length };
                }
            };
        }

        if (tipo === 'memorama') {
            const cartas = mezclar(validas.flatMap((f, i) => [
                { pareja: i, texto: f.a, imagen: f.imagen }, { pareja: i, texto: f.b, imagen: null }
            ])).map((c, id) => Object.assign({ id: id }, c));
            const encontradas = new Set();
            const cartasHalladas = new Set();
            return {
                config: { cartas: cartas.map((c) => ({ id: c.id, texto: c.texto, imagen: c.imagen })), total: validas.length },
                consultar: async (datos) => {
                    const a = cartas[Number(datos.primera)], b = cartas[Number(datos.segunda)];
                    if (!a || !b || cartasHalladas.has(a.id) || cartasHalladas.has(b.id)) throw new Error('Una de las cartas ya fue encontrada.');
                    const correcta = a.pareja === b.pareja;
                    if (correcta) { encontradas.add(a.pareja); cartasHalladas.add(a.id); cartasHalladas.add(b.id); }
                    return { ok: true, correcta: correcta, encontradas: encontradas.size, total: validas.length, completo: encontradas.size >= validas.length };
                }
            };
        }

        if (tipo === 'ahorcado') {
            const palabra = normalizar(validas[0].a);
            if (palabra.length < 3 || palabra.length > 20) return { error: 'La palabra debe tener entre 3 y 20 letras.' };
            const letras = new Set();
            let errores = 0;
            return {
                config: { pista: validas[0].b || '(sin pista)', longitud: palabra.length, max_errores: 6 },
                consultar: async (datos) => {
                    const letra = normalizar(String(datos.letra));
                    if (letra.length !== 1 || letras.has(letra)) throw new Error('Ya elegiste esa letra.');
                    letras.add(letra);
                    const acierto = palabra.indexOf(letra) !== -1;
                    if (!acierto) errores++;
                    const ganado = palabra.split('').every((x) => letras.has(x));
                    const terminado = ganado || errores >= 6;
                    return {
                        ok: true, acierto: acierto, errores: errores, terminado: terminado, ganado: ganado,
                        progreso: palabra.split('').map((x) => (letras.has(x) || (terminado && !ganado)) ? x : '_')
                    };
                }
            };
        }

        if (tipo === 'anagrama') {
            const palabras = validas.map((f) => normalizar(f.a));
            if (palabras.some((p) => p.length < 3 || p.length > 15)) return { error: 'Cada palabra debe tener entre 3 y 15 letras (sin espacios).' };
            return {
                config: {
                    palabras: palabras.map((p, i) => {
                        let letras = p.split('');
                        for (let t = 0; t < 20; t++) { letras = mezclar(letras); if (letras.join('') !== p) break; }
                        return { indice: i, pista: validas[i].b, letras: letras, longitud: p.length };
                    })
                },
                comprobar: (valor) => {
                    const envio = JSON.parse(valor || '{}');
                    return { aciertos: palabras.filter((p, i) => normalizar(envio[i] || '') === p).length, total: palabras.length };
                }
            };
        }

        if (tipo === 'sopa_letras') {
            const palabras = validas.map((f) => normalizar(f.a));
            if (palabras.some((p) => p.length < 3 || p.length > 16)) return { error: 'Cada término debe tener entre 3 y 16 letras (sin espacios).' };
            if (new Set(palabras).size !== palabras.length) return { error: 'No puede haber palabras repetidas.' };
            const sopa = generarSopa(palabras);
            if (!sopa) return { error: 'No se pudo armar la sopa con esas palabras.' };
            const encontradas = new Set();
            return {
                config: {
                    rejilla: sopa.rejilla, total: palabras.length,
                    terminos: palabras.map((p, i) => (validas[i].b ? validas[i].b + ' ' : '') + '(' + p.length + ' letras)')
                },
                consultar: async (datos) => {
                    const seleccion = JSON.parse(datos.seleccion).map((p) => [p.r, p.c]);
                    const inversa = seleccion.slice().reverse();
                    const igual = (a, b) => a.length === b.length && a.every((p, k) => p[0] === b[k][0] && p[1] === b[k][1]);
                    const indice = sopa.ubicaciones.findIndex((u, i) => !encontradas.has(i) && (igual(seleccion, u) || igual(inversa, u)));
                    if (indice !== -1) encontradas.add(indice);
                    return {
                        ok: true, correcta: indice !== -1, indice: indice === -1 ? null : indice,
                        encontradas: encontradas.size, total: palabras.length, completo: encontradas.size >= palabras.length
                    };
                }
            };
        }

        if (tipo === 'crucigrama') {
            const palabras = validas.map((f) => normalizar(f.a));
            if (palabras.some((p) => p.length < 3 || p.length > 12)) return { error: 'Cada palabra debe tener entre 3 y 12 letras (sin espacios).' };
            if (validas.some((f) => f.b === '')) return { error: 'Cada palabra del crucigrama necesita una pista.' };
            if (new Set(palabras).size !== palabras.length) return { error: 'No puede haber palabras repetidas.' };
            const cruci = generarCrucigrama(palabras);
            if (!cruci) return { error: 'No se pudo armar el crucigrama con esas palabras. Prueba con palabras que compartan más letras.' };
            return {
                config: {
                    filas: cruci.filas, columnas: cruci.columnas,
                    palabras: cruci.palabras.map((l) => ({
                        numero: l.numero, fila: l.fila, col: l.col, dir: l.dir,
                        longitud: palabras[l.indice].length, pista: validas[l.indice].b
                    }))
                },
                comprobar: (valor) => {
                    const envio = JSON.parse(valor || '{}');
                    const aciertos = cruci.palabras.filter((l) => {
                        const esperada = palabras[l.indice];
                        for (let k = 0; k < esperada.length; k++) {
                            const clave = (l.fila + (l.dir === 'v' ? k : 0)) + ',' + (l.col + (l.dir === 'h' ? k : 0));
                            if (normalizar(envio[clave] || '') !== esperada[k]) return false;
                        }
                        return true;
                    }).length;
                    return { aciertos: aciertos, total: palabras.length };
                }
            };
        }
        return { error: 'Este tipo de pregunta no tiene vista previa.' };
    }

    // ------------------------------------------------------------ ventana
    function limpiar() {
        urlsTemporales.forEach((u) => URL.revokeObjectURL(u));
        urlsTemporales = [];
    }

    function abrir() {
        const tipo = el('tipo').value;
        if (!ETIQUETAS[tipo]) return;
        limpiar();

        const enunciado = el('pregunta').value.trim();
        el('vp-tipo').textContent = ETIQUETAS[tipo];
        el('vp-enunciado').textContent = enunciado || '(Escribe el enunciado de la pregunta)';
        el('vp-resultado').hidden = true;
        el('vp-resultado').textContent = '';
        const contenedor = el('vp-juego');
        contenedor.replaceChildren();

        const juego = construir(tipo, leerFilas());
        const botonComprobar = el('vp-comprobar');
        botonComprobar.hidden = true;
        botonComprobar.onclick = null;

        if (juego.error) {
            const aviso = document.createElement('div');
            aviso.className = 'alert alert-warning mb-0';
            aviso.textContent = juego.error;
            contenedor.appendChild(aviso);
        } else {
            const puntosPorAcierto = Math.max(1, parseInt((el('juego-puntos-acierto') || {}).value, 10) || 1);
            const raiz = document.createElement('div');
            raiz.className = 'juego-pregunta';
            raiz.dataset.tipo = tipo;
            raiz.dataset.idPregunta = '0';
            const instruccion = document.createElement('p');
            instruccion.className = 'juego-instruccion';
            instruccion.textContent = INSTRUCCIONES[tipo];
            raiz.appendChild(instruccion);
            if (CON_PUNTOS_ACIERTO.indexOf(tipo) !== -1) {
                const puntos = document.createElement('p');
                puntos.className = 'juego-puntos';
                puntos.textContent = 'Cada acierto vale ' + puntosPorAcierto + (puntosPorAcierto === 1 ? ' punto.' : ' puntos.');
                raiz.appendChild(puntos);
            }
            const area = document.createElement('div');
            area.className = 'juego-area';
            area.dataset.juegoArea = '';
            const mensaje = document.createElement('p');
            mensaje.className = 'juego-mensaje';
            mensaje.setAttribute('role', 'status');
            mensaje.dataset.juegoMensaje = '';
            const oculto = document.createElement('input');
            oculto.type = 'hidden';
            oculto.dataset.juegoRespuesta = '';
            raiz.append(area, mensaje, oculto);
            contenedor.appendChild(raiz);

            window.BeatCellJuegos.montar(raiz, { config: juego.config, consultar: juego.consultar });

            if (juego.comprobar) {
                botonComprobar.hidden = false;
                botonComprobar.onclick = () => {
                    const r = juego.comprobar(oculto.value);
                    const total = r.total * puntosPorAcierto;
                    const salida = el('vp-resultado');
                    salida.hidden = false;
                    salida.textContent = 'Así se calificaría: ' + r.aciertos + ' de ' + r.total + ' aciertos = ' +
                        (r.aciertos * puntosPorAcierto) + ' de ' + total + ' puntos.';
                };
            }
        }

        if (!modal) modal = new bootstrap.Modal(el('modalVistaPrevia'));
        modal.show();
    }

    document.addEventListener('DOMContentLoaded', function () {
        const boton = el('btn-vista-previa');
        if (!boton || !el('modalVistaPrevia')) return;
        boton.addEventListener('click', abrir);
        el('vp-reiniciar').addEventListener('click', abrir);
        el('modalVistaPrevia').addEventListener('hidden.bs.modal', function () {
            el('vp-juego').replaceChildren();
            limpiar();
        });
        document.querySelectorAll('[data-vp-dispositivo]').forEach(function (b) {
            b.addEventListener('click', function () {
                el('vp-escenario').dataset.dispositivo = b.dataset.vpDispositivo;
                document.querySelectorAll('[data-vp-dispositivo]').forEach(function (o) {
                    o.classList.toggle('activo', o === b);
                });
            });
        });
    });
})();
