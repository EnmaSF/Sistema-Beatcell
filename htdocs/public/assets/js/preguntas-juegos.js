/**
 * Editor de juegos como pregunta (gestión de preguntas).
 * Tipos: relacionar, memorama, ahorcado y sopa_letras. Cada fila envía juego[a][N], juego[b][N]
 * y, en memorama, una imagen opcional juego[imagen][N] (se sube aparte, como las demás imágenes).
 */
(function () {
    'use strict';

    const RUTA_IMAGENES = '../../public/assets/img/preguntas/';

    const TIPOS = {
        relacionar: {
            etiqueta: 'Parejas para relacionar',
            ayuda: 'Cada fila es una pareja correcta (entre 2 y 6). El estudiante verá los conceptos a la izquierda y las parejas mezcladas.',
            a: 'Concepto', b: 'Pareja correcta', min: 2, max: 6, inicial: 3, imagen: false
        },
        memorama: {
            etiqueta: 'Parejas del memorama',
            ayuda: 'Cada fila genera dos cartas (entre 2 y 8 parejas). La carta A puede llevar una imagen además del texto.',
            a: 'Carta A (texto)', b: 'Carta B (texto)', min: 2, max: 8, inicial: 4, imagen: true
        },
        ahorcado: {
            etiqueta: 'Palabra del ahorcado',
            ayuda: 'Una pregunta es una palabra (3 a 20 letras). El estudiante ve la pista y la longitud, y tiene 6 errores.',
            a: 'Palabra', b: 'Pista', min: 1, max: 1, inicial: 1, imagen: false
        },
        anagrama: {
            etiqueta: 'Palabras del anagrama',
            ayuda: 'Entre 1 y 5 palabras (3 a 15 letras, sin espacios). El estudiante recibe las letras mezcladas y debe ordenarlas; la pista es opcional.',
            a: 'Palabra', b: 'Pista (opcional)', min: 1, max: 5, inicial: 2, imagen: false
        },
        crucigrama: {
            etiqueta: 'Palabras del crucigrama',
            ayuda: 'Entre 3 y 8 palabras (3 a 12 letras, sin espacios) con su pista. El crucigrama se arma al guardar cruzando las palabras por letras en común; si no logra armarse, cambia alguna palabra.',
            a: 'Palabra', b: 'Pista (definición)', min: 3, max: 8, inicial: 4, imagen: false
        },
        sopa_letras: {
            etiqueta: 'Términos de la sopa de letras',
            ayuda: 'Entre 3 y 8 términos de 3 a 16 letras. La rejilla se genera al guardar; la pista es opcional pero recomendable.',
            a: 'Término', b: 'Pista (opcional)', min: 3, max: 8, inicial: 4, imagen: false
        }
    };

    // Juegos con varios aciertos: el total de la pregunta = aciertos posibles × puntos por acierto.
    const USA_PUNTOS = ['relacionar', 'memorama', 'sopa_letras', 'anagrama', 'crucigrama'];

    let tipoActual = null;
    let contador = 0;

    function el(id) { return document.getElementById(id); }

    function campo(etiqueta, nombre, valor, maximo) {
        const columna = document.createElement('div');
        columna.className = 'col-md-6';
        const label = document.createElement('label');
        label.className = 'form-label small fw-bold';
        label.textContent = etiqueta;
        const input = document.createElement('input');
        input.type = 'text';
        input.name = nombre;
        input.maxLength = maximo;
        input.className = 'form-control';
        input.value = valor || '';
        label.appendChild(input);
        label.className = 'form-label small fw-bold w-100';
        input.className = 'form-control fw-normal';
        columna.appendChild(label);
        return columna;
    }

    function crearFila(config, datos) {
        const clave = contador++;
        const fila = document.createElement('div');
        fila.className = 'border p-3 rounded bg-white mb-2 fila-juego';

        const fila1 = document.createElement('div');
        fila1.className = 'row g-2';
        fila1.append(
            campo(config.a, 'juego[a][' + clave + ']', datos.a, 120),
            campo(config.b, 'juego[b][' + clave + ']', datos.b, 120)
        );
        fila.appendChild(fila1);

        if (config.imagen) {
            const bloque = document.createElement('div');
            bloque.className = 'mt-2';
            if (datos.imagen) {
                const actual = document.createElement('div');
                actual.className = 'mb-2 d-flex align-items-center gap-2';
                const vista = document.createElement('img');
                vista.src = RUTA_IMAGENES + encodeURIComponent(datos.imagen);
                vista.alt = 'Imagen actual de la carta A';
                vista.className = 'img-thumbnail';
                vista.style.maxHeight = '60px';
                const oculto = document.createElement('input');
                oculto.type = 'hidden';
                oculto.name = 'juego[imagen_actual][' + clave + ']';
                oculto.value = datos.imagen;
                const quitar = document.createElement('button');
                quitar.type = 'button';
                quitar.className = 'btn btn-sm btn-outline-secondary';
                quitar.textContent = 'Quitar imagen';
                quitar.addEventListener('click', () => actual.remove());
                actual.append(vista, oculto, quitar);
                bloque.appendChild(actual);
            }
            const etiqueta = document.createElement('label');
            etiqueta.className = 'form-label small text-muted';
            etiqueta.textContent = 'Imagen para la carta A (opcional):';
            const archivo = document.createElement('input');
            archivo.type = 'file';
            archivo.name = 'juego[imagen][' + clave + ']';
            archivo.accept = 'image/*';
            archivo.className = 'form-control form-control-sm';
            bloque.append(etiqueta, archivo);
            fila.appendChild(bloque);
        }

        if (config.max > 1) {
            const eliminar = document.createElement('button');
            eliminar.type = 'button';
            eliminar.className = 'btn btn-sm btn-outline-danger mt-2';
            eliminar.innerHTML = '<i class="bi bi-trash"></i> Quitar fila';
            eliminar.addEventListener('click', () => { fila.remove(); actualizarBoton(); });
            fila.appendChild(eliminar);
        }
        el('filas-juego').appendChild(fila);
    }

    /** Recalcula el total mostrado en el campo Puntos (solo lectura en estos juegos). */
    function recalcularPuntos() {
        if (!tipoActual || USA_PUNTOS.indexOf(tipoActual) === -1) return;
        const campoTotal = el('puntos');
        const campoAcierto = el('juego-puntos-acierto');
        const resumen = el('resumen-puntos-juego');
        if (!campoAcierto) return;
        const filas = Array.from(document.querySelectorAll('#filas-juego .fila-juego')).filter(function (fila) {
            return Array.from(fila.querySelectorAll('input[type="text"]')).some(function (i) { return i.value.trim() !== ''; });
        }).length;
        const porAcierto = Math.max(1, parseInt(campoAcierto.value, 10) || 1);
        const total = Math.max(1, filas * porAcierto);
        if (campoTotal) campoTotal.value = String(total);
        if (resumen) {
            resumen.textContent = filas + (filas === 1 ? ' acierto posible' : ' aciertos posibles') +
                ' × ' + porAcierto + ' = ' + total + ' puntos en total';
        }
    }

    function actualizarBoton() {
        recalcularPuntos();
        const config = TIPOS[tipoActual];
        const boton = el('btn-agregar-fila-juego');
        if (!config || !boton) return;
        boton.style.display = config.max > 1 ? 'inline-block' : 'none';
        boton.disabled = document.querySelectorAll('#filas-juego .fila-juego').length >= config.max;
    }

    window.EditorJuegoPregunta = {
        esJuego: function (tipo) { return Object.prototype.hasOwnProperty.call(TIPOS, tipo); },

        /** Muestra el editor del tipo indicado (o lo oculta con null). filas: [{a,b,imagen}] al editar. */
        mostrar: function (tipo, filas, puntosAcierto) {
            const contenedor = el('contenedor-juego-pregunta');
            if (!contenedor) return;
            const campoTotal = el('puntos');
            const bloquePuntos = el('bloque-puntos-acierto');
            if (!tipo || !TIPOS[tipo]) {
                contenedor.style.display = 'none';
                el('filas-juego').replaceChildren();
                tipoActual = null;
                if (bloquePuntos) bloquePuntos.style.display = 'none';
                if (campoTotal) { campoTotal.readOnly = false; campoTotal.title = ''; }
                return;
            }
            tipoActual = tipo;
            const usaPuntos = USA_PUNTOS.indexOf(tipo) !== -1;
            if (bloquePuntos) bloquePuntos.style.display = usaPuntos ? 'flex' : 'none';
            if (el('juego-puntos-acierto')) el('juego-puntos-acierto').value = String(puntosAcierto > 0 ? puntosAcierto : 1);
            if (campoTotal) {
                campoTotal.readOnly = usaPuntos;
                campoTotal.title = usaPuntos ? 'Se calcula con los puntos por acierto' : '';
            }
            const config = TIPOS[tipo];
            contenedor.style.display = 'block';
            el('label-juego').textContent = config.etiqueta;
            el('ayuda-juego').textContent = config.ayuda;
            el('filas-juego').replaceChildren();
            const iniciales = Array.isArray(filas) && filas.length ? filas : Array.from({ length: config.inicial }, () => ({}));
            iniciales.forEach((datos) => crearFila(config, datos));
            actualizarBoton();
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        const boton = el('btn-agregar-fila-juego');
        if (!boton) return;
        const filasJuego = el('filas-juego');
        if (filasJuego) filasJuego.addEventListener('input', recalcularPuntos);
        if (el('juego-puntos-acierto')) el('juego-puntos-acierto').addEventListener('input', recalcularPuntos);
        boton.addEventListener('click', function () {
            if (tipoActual && TIPOS[tipoActual]) {
                crearFila(TIPOS[tipoActual], {});
                actualizarBoton();
            }
        });
    });
})();
