const pestanas = document.querySelectorAll('[data-pestana]');
const paneles = document.querySelectorAll('[data-panel]');

pestanas.forEach((pestana) => {
    pestana.addEventListener('click', () => {
        pestanas.forEach((otra) => {
            const activa = otra === pestana;
            otra.classList.toggle('activa', activa);
            otra.setAttribute('aria-selected', String(activa));
        });

        paneles.forEach((panel) => {
            panel.hidden = panel.dataset.panel !== pestana.dataset.pestana;
        });
    });
});

// Crucigrama: PLACA en horizontal y CABLE en vertical.
const tablero = document.getElementById('tablero-crucigrama');
const casillasActivas = new Map();
let casillaSeleccionada = null;
const letrasCorrectas = new Map([
    ['2-1', 'P'], ['2-2', 'L'], ['2-3', 'A'], ['2-4', 'C'], ['2-5', 'A'],
    ['1-3', 'C'], ['3-3', 'B'], ['4-3', 'L'], ['5-3', 'E']
]);

function dibujarCrucigrama() {
    tablero.replaceChildren();
    casillasActivas.clear();
    casillaSeleccionada = null;

    for (let fila = 1; fila <= 5; fila += 1) {
        for (let columna = 1; columna <= 5; columna += 1) {
            const clave = `${fila}-${columna}`;
            const casilla = document.createElement('button');
            casilla.type = 'button';
            casilla.className = 'casilla-crucigrama bloqueada';
            casilla.setAttribute('aria-label', 'Casilla vacía');

            if (letrasCorrectas.has(clave)) {
                casilla.className = 'casilla-crucigrama';
                casilla.setAttribute('aria-label', `Fila ${fila}, columna ${columna}`);
                casilla.addEventListener('click', () => seleccionarCasilla(clave, casilla));
                casillasActivas.set(clave, casilla);
            } else {
                casilla.disabled = true;
            }

            tablero.append(casilla);
        }
    }
}

function seleccionarCasilla(clave, casilla) {
    casillaSeleccionada = clave;
    casillasActivas.forEach((elemento) => elemento.classList.remove('seleccionada'));
    casilla.classList.add('seleccionada');
    document.getElementById('letra-crucigrama').focus();
}

document.getElementById('letra-crucigrama').addEventListener('input', (evento) => {
    if (!casillaSeleccionada) return;
    const letra = evento.target.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().slice(-1);
    casillasActivas.get(casillaSeleccionada).textContent = letra;
    evento.target.value = '';
});

document.getElementById('comprobar-crucigrama').addEventListener('click', () => {
    let correctas = 0;
    casillasActivas.forEach((casilla, clave) => {
        const acierto = casilla.textContent.toUpperCase() === letrasCorrectas.get(clave);
        casilla.classList.toggle('correcta', acierto);
        if (acierto) correctas += 1;
    });
    const mensaje = document.getElementById('mensaje-crucigrama');
    mensaje.textContent = correctas === letrasCorrectas.size
        ? '¡Muy bien! Completaste el crucigrama.'
        : `Tienes ${correctas} de ${letrasCorrectas.size} letras correctas. Sigue probando.`;
});

// Ahorcado con tres términos de tecnología celular.
const retosAhorcado = [
    { palabra: 'DIODO', pista: 'Componente que permite el paso de corriente principalmente en un sentido.' },
    { palabra: 'BATERIA', pista: 'Almacena energía y permite encender el teléfono sin estar conectado al cargador.' },
    { palabra: 'CONECTOR', pista: 'Pieza que une una flex o un cable con otra parte de la placa.' }
];
let indiceReto = 0;
let letrasElegidas = new Set();
let erroresAhorcado = 0;
let finAhorcado = false;
const alfabeto = 'ABCDEFGHIJKLMNÑOPQRSTUVWXYZ';

function iniciarAhorcado() {
    const reto = retosAhorcado[indiceReto];
    letrasElegidas = new Set();
    erroresAhorcado = 0;
    finAhorcado = false;
    document.getElementById('errores-ahorcado').textContent = '0';
    document.getElementById('numero-reto').textContent = String(indiceReto + 1);
    document.getElementById('pista-ahorcado').textContent = `Pista: ${reto.pista}`;
    document.getElementById('mensaje-ahorcado').textContent = 'Elige una letra para comenzar.';
    dibujarPalabra();
    dibujarTeclado();
}

function dibujarPalabra() {
    const contenedor = document.getElementById('palabra-ahorcado');
    contenedor.replaceChildren();
    [...retosAhorcado[indiceReto].palabra].forEach((letra) => {
        const casilla = document.createElement('span');
        casilla.className = 'letra-ahorcado';
        casilla.textContent = letrasElegidas.has(letra) || finAhorcado ? letra : '';
        contenedor.append(casilla);
    });
}

function dibujarTeclado() {
    const teclado = document.getElementById('teclado-ahorcado');
    teclado.replaceChildren();
    [...alfabeto].forEach((letra) => {
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'tecla-letra';
        boton.textContent = letra;
        boton.disabled = letrasElegidas.has(letra) || finAhorcado;
        boton.addEventListener('click', () => elegirLetra(letra));
        teclado.append(boton);
    });
}

function elegirLetra(letra) {
    if (finAhorcado || letrasElegidas.has(letra)) return;
    letrasElegidas.add(letra);
    const palabra = retosAhorcado[indiceReto].palabra;

    if (!palabra.includes(letra)) erroresAhorcado += 1;
    document.getElementById('errores-ahorcado').textContent = String(erroresAhorcado);

    const gano = [...palabra].every((caracter) => letrasElegidas.has(caracter));
    if (gano) {
        finAhorcado = true;
        document.getElementById('mensaje-ahorcado').textContent = '¡Correcto! Adivinaste el término.';
    } else if (erroresAhorcado >= 6) {
        finAhorcado = true;
        document.getElementById('mensaje-ahorcado').textContent = `Se acabaron los intentos. La respuesta era ${palabra}.`;
    } else {
        document.getElementById('mensaje-ahorcado').textContent = 'Bien, sigue intentando.';
    }

    dibujarPalabra();
    dibujarTeclado();
}

document.querySelector('[data-reiniciar="ahorcado"]').addEventListener('click', () => {
    indiceReto = (indiceReto + 1) % retosAhorcado.length;
    iniciarAhorcado();
});

// Relacionar cada herramienta con su uso en el taller. Las uniones se dibujan con líneas.
const parejas = [
    { id: 'multimetro', concepto: 'Multímetro en modo diodo', funcion: 'Comprueba la caída de tensión en una unión electrónica.' },
    { id: 'termica', concepto: 'Cámara térmica', funcion: 'Ayuda a localizar componentes que se calientan de forma anormal.' },
    { id: 'fuente', concepto: 'Fuente regulable', funcion: 'Entrega voltaje y corriente controlados para revisar el consumo.' },
    { id: 'malla', concepto: 'Malla desoldadora', funcion: 'Retira el exceso de estaño de los pads de la placa.' }
];
const SVG_NS = 'http://www.w3.org/2000/svg';
const tableroRelacionar = document.getElementById('tablero-relacionar');
const capaLineas = document.getElementById('lineas-relacionar');
const columnaConceptos = document.getElementById('columna-conceptos');
const columnaFunciones = document.getElementById('columna-funciones');
let funcionesMezcladas = [];
let conceptoElegido = null;
let funcionElegida = null;
const uniones = new Map(); // id del concepto -> id de la función con la que el estudiante lo unió
let resultadosRelacionar = new Map(); // id del concepto -> true/false después de comprobar

function mezclarLista(lista) {
    const copia = [...lista];
    for (let i = copia.length - 1; i > 0; i -= 1) {
        const j = Math.floor(Math.random() * (i + 1));
        [copia[i], copia[j]] = [copia[j], copia[i]];
    }
    return copia;
}

function crearOpcionesRelacionar() {
    conceptoElegido = null;
    funcionElegida = null;
    uniones.clear();
    resultadosRelacionar = new Map();
    funcionesMezcladas = mezclarLista(parejas);
    columnaConceptos.replaceChildren();
    columnaFunciones.replaceChildren();

    parejas.forEach((pareja) => {
        columnaConceptos.append(crearOpcion(pareja.concepto, pareja.id, 'concepto'));
    });

    funcionesMezcladas.forEach((pareja) => {
        columnaFunciones.append(crearOpcion(pareja.funcion, pareja.id, 'funcion'));
    });

    actualizarOpcionesRelacionar();
    actualizarMensajeRelacionar();
    dibujarLineasRelacionar();
}

function crearOpcion(texto, id, tipo) {
    const boton = document.createElement('button');
    boton.type = 'button';
    boton.className = 'opcion-relacionar';
    boton.textContent = texto;
    boton.dataset.id = id;
    boton.dataset.tipo = tipo;
    boton.addEventListener('click', () => seleccionarRelacion(boton));
    return boton;
}

// Si el elemento ya estaba unido, se deshace esa unión.
function deshacerUnion(boton) {
    const id = boton.dataset.id;
    if (boton.dataset.tipo === 'concepto') {
        return uniones.delete(id);
    }
    for (const [conceptoId, funcionId] of uniones) {
        if (funcionId === id) return uniones.delete(conceptoId);
    }
    return false;
}

function seleccionarRelacion(boton) {
    const esConcepto = boton.dataset.tipo === 'concepto';
    const id = boton.dataset.id;

    // Tocar un elemento unido deshace su unión y lo deja listo para unirlo con otro.
    const habiaUnion = deshacerUnion(boton);
    if (habiaUnion) resultadosRelacionar = new Map();

    if (esConcepto) {
        conceptoElegido = !habiaUnion && conceptoElegido === id ? null : id;
    } else {
        funcionElegida = !habiaUnion && funcionElegida === id ? null : id;
    }

    if (conceptoElegido && funcionElegida) {
        uniones.set(conceptoElegido, funcionElegida);
        conceptoElegido = null;
        funcionElegida = null;
        resultadosRelacionar = new Map();
    }

    actualizarOpcionesRelacionar();
    actualizarMensajeRelacionar();
    dibujarLineasRelacionar();
}

function actualizarOpcionesRelacionar() {
    const funcionesUnidas = new Set(uniones.values());
    document.querySelectorAll('.opcion-relacionar').forEach((boton) => {
        const id = boton.dataset.id;
        const esConcepto = boton.dataset.tipo === 'concepto';
        const unida = esConcepto ? uniones.has(id) : funcionesUnidas.has(id);
        const seleccionada = esConcepto ? conceptoElegido === id : funcionElegida === id;
        let resultado;
        if (unida) {
            const conceptoId = esConcepto ? id : [...uniones].find(([, funcionId]) => funcionId === id)[0];
            resultado = resultadosRelacionar.get(conceptoId);
        }
        boton.classList.toggle('seleccionada', seleccionada);
        boton.classList.toggle('unida', unida && resultado === undefined);
        boton.classList.toggle('correcta', resultado === true);
        boton.classList.toggle('incorrecta', resultado === false);
        boton.setAttribute('aria-pressed', String(seleccionada));
    });
}

function dibujarLineasRelacionar() {
    capaLineas.replaceChildren();
    const base = tableroRelacionar.getBoundingClientRect();
    if (!base.width) return;

    uniones.forEach((funcionId, conceptoId) => {
        const origen = columnaConceptos.querySelector(`[data-id="${conceptoId}"]`);
        const destino = columnaFunciones.querySelector(`[data-id="${funcionId}"]`);
        if (!origen || !destino) return;

        const a = origen.getBoundingClientRect();
        const b = destino.getBoundingClientRect();
        const x1 = a.right - base.left;
        const y1 = a.top + a.height / 2 - base.top;
        const x2 = b.left - base.left;
        const y2 = b.top + b.height / 2 - base.top;
        const curva = (x2 - x1) / 2;

        const grupo = document.createElementNS(SVG_NS, 'g');
        grupo.classList.add('linea-relacion');
        const resultado = resultadosRelacionar.get(conceptoId);
        if (resultado === true) grupo.classList.add('correcta');
        if (resultado === false) grupo.classList.add('incorrecta');

        const trazo = document.createElementNS(SVG_NS, 'path');
        trazo.setAttribute('d', `M ${x1} ${y1} C ${x1 + curva} ${y1}, ${x2 - curva} ${y2}, ${x2} ${y2}`);
        grupo.append(trazo);

        [[x1, y1], [x2, y2]].forEach(([cx, cy]) => {
            const punto = document.createElementNS(SVG_NS, 'circle');
            punto.setAttribute('cx', String(cx));
            punto.setAttribute('cy', String(cy));
            punto.setAttribute('r', '5');
            grupo.append(punto);
        });

        capaLineas.append(grupo);
    });
}

function actualizarMensajeRelacionar() {
    let texto = `Has unido ${uniones.size} de ${parejas.length} parejas.`;
    if (conceptoElegido && !funcionElegida) texto += ' Ahora elige su función en la columna derecha.';
    if (funcionElegida && !conceptoElegido) texto += ' Ahora elige el componente en la columna izquierda.';
    document.getElementById('mensaje-relacionar').textContent = texto;
}

document.getElementById('comprobar-relacionar').addEventListener('click', () => {
    const mensaje = document.getElementById('mensaje-relacionar');
    if (uniones.size === 0) {
        mensaje.textContent = 'Primero une al menos una pareja con una línea.';
        return;
    }

    resultadosRelacionar = new Map();
    uniones.forEach((funcionId, conceptoId) => resultadosRelacionar.set(conceptoId, conceptoId === funcionId));
    const correctas = [...resultadosRelacionar.values()].filter(Boolean).length;
    const faltan = parejas.length - uniones.size;

    if (correctas === parejas.length) {
        mensaje.textContent = '¡Excelente! Relacionaste todas las herramientas con su función.';
    } else {
        mensaje.textContent = `Tienes ${correctas} de ${parejas.length} parejas correctas.`
            + (faltan > 0 ? ` Te faltan ${faltan} por unir.` : '')
            + ' Toca un elemento en rojo para deshacer su unión y probar otra.';
    }

    actualizarOpcionesRelacionar();
    dibujarLineasRelacionar();
});

document.querySelector('[data-reiniciar="relacionar"]').addEventListener('click', crearOpcionesRelacionar);

// Las líneas se recalculan cuando cambia el tamaño del tablero (ventana, pestaña visible, texto que se ajusta).
if ('ResizeObserver' in window) {
    new ResizeObserver(dibujarLineasRelacionar).observe(tableroRelacionar);
} else {
    window.addEventListener('resize', dibujarLineasRelacionar);
}

document.querySelector('[data-reiniciar="crucigrama"]').addEventListener('click', () => {
    document.getElementById('mensaje-crucigrama').textContent = 'Selecciona una casilla y escribe una letra.';
    dibujarCrucigrama();
});

// Anagramas con términos de tecnología celular.
const retosAnagrama = [
    { palabra: 'ANTENA', pista: 'Elemento que capta y emite las señales de red del teléfono.' },
    { palabra: 'PANTALLA', pista: 'Parte del equipo que muestra la imagen y recibe los toques.' },
    { palabra: 'CARGADOR', pista: 'Accesorio que suministra energía para recargar la batería.' },
    { palabra: 'MICROFONO', pista: 'Componente que capta la voz durante una llamada.' }
];
let indiceAnagrama = 0;
let fichasAnagrama = [];
let respuestaAnagrama = [];
let anagramaResuelto = false;

function mezclarLetras(palabra) {
    const letras = [...palabra];
    let mezcla = letras;
    let intentos = 0;
    do {
        mezcla = [...letras];
        for (let i = mezcla.length - 1; i > 0; i -= 1) {
            const j = Math.floor(Math.random() * (i + 1));
            [mezcla[i], mezcla[j]] = [mezcla[j], mezcla[i]];
        }
        intentos += 1;
    } while (mezcla.join('') === palabra && intentos < 10);
    return mezcla;
}

function iniciarAnagrama() {
    const reto = retosAnagrama[indiceAnagrama];
    fichasAnagrama = mezclarLetras(reto.palabra);
    respuestaAnagrama = [];
    anagramaResuelto = false;
    document.getElementById('numero-anagrama').textContent = String(indiceAnagrama + 1);
    document.getElementById('pista-anagrama').textContent = `Pista: ${reto.pista}`;
    document.getElementById('mensaje-anagrama').textContent = 'Toca las letras para armar la palabra.';
    dibujarAnagrama();
}

function dibujarAnagrama(estado = '') {
    const palabra = retosAnagrama[indiceAnagrama].palabra;
    const respuesta = document.getElementById('respuesta-anagrama');
    const fichas = document.getElementById('fichas-anagrama');
    respuesta.replaceChildren();
    fichas.replaceChildren();

    [...palabra].forEach((_, posicion) => {
        const casilla = document.createElement('button');
        casilla.type = 'button';
        casilla.className = 'anagrama-casilla';
        const indiceFicha = respuestaAnagrama[posicion];
        if (indiceFicha !== undefined) {
            casilla.textContent = fichasAnagrama[indiceFicha];
            casilla.classList.add('llena');
            if (estado) casilla.classList.add(estado);
            casilla.addEventListener('click', () => quitarLetraAnagrama(posicion));
        } else {
            casilla.disabled = true;
        }
        respuesta.append(casilla);
    });

    fichasAnagrama.forEach((letra, indice) => {
        const ficha = document.createElement('button');
        ficha.type = 'button';
        ficha.className = 'anagrama-ficha';
        ficha.textContent = letra;
        ficha.disabled = anagramaResuelto || respuestaAnagrama.includes(indice);
        ficha.addEventListener('click', () => agregarLetraAnagrama(indice));
        fichas.append(ficha);
    });
}

function agregarLetraAnagrama(indice) {
    if (anagramaResuelto || respuestaAnagrama.length >= fichasAnagrama.length) return;
    respuestaAnagrama.push(indice);
    document.getElementById('mensaje-anagrama').textContent = '';
    dibujarAnagrama();
}

function quitarLetraAnagrama(posicion) {
    if (anagramaResuelto) return;
    respuestaAnagrama.splice(posicion, 1);
    dibujarAnagrama();
}

document.getElementById('borrar-anagrama').addEventListener('click', () => {
    if (anagramaResuelto) return;
    respuestaAnagrama.pop();
    dibujarAnagrama();
});

document.getElementById('comprobar-anagrama').addEventListener('click', () => {
    const palabra = retosAnagrama[indiceAnagrama].palabra;
    const mensaje = document.getElementById('mensaje-anagrama');
    if (respuestaAnagrama.length < palabra.length) {
        mensaje.textContent = `Faltan ${palabra.length - respuestaAnagrama.length} letras por colocar.`;
        return;
    }
    const intento = respuestaAnagrama.map((i) => fichasAnagrama[i]).join('');
    if (intento === palabra) {
        anagramaResuelto = true;
        mensaje.textContent = '¡Correcto! Formaste el término.';
        dibujarAnagrama('correcta');
    } else {
        mensaje.textContent = 'Todavía no es esa palabra. Toca una letra para quitarla y prueba de nuevo.';
        dibujarAnagrama('incorrecta');
    }
});

document.querySelector('[data-reiniciar="anagrama"]').addEventListener('click', () => {
    indiceAnagrama = (indiceAnagrama + 1) % retosAnagrama.length;
    iniciarAnagrama();
});

// Sopa de letras de 8x8 con términos de tecnología celular.
const TAM_SOPA = 8;
const letrasRelleno = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
const palabrasSopa = [
    { palabra: 'ANTENA', pista: 'Capta y emite las señales de red del equipo.' },
    { palabra: 'PLACA', pista: 'Tarjeta principal donde se montan los componentes del teléfono.' },
    { palabra: 'DIODO', pista: 'Deja pasar la corriente principalmente en un solo sentido.' },
    { palabra: 'FLEX', pista: 'Cinta flexible que une módulos como pantalla o cámara con la placa.' },
    { palabra: 'CHIP', pista: 'Circuito integrado que procesa o controla funciones del equipo.' }
];
// Horizontal, vertical y diagonal, al derecho y al revés.
const direccionesSopa = [[0, 1], [0, -1], [1, 0], [-1, 0], [1, 1], [-1, -1], [1, -1], [-1, 1]];
let cuadriculaSopa = [];

function colocarPalabraSopa(rejilla, palabra) {
    for (let intento = 0; intento < 100; intento += 1) {
        const [df, dc] = direccionesSopa[Math.floor(Math.random() * direccionesSopa.length)];
        const fila = Math.floor(Math.random() * TAM_SOPA);
        const columna = Math.floor(Math.random() * TAM_SOPA);
        const finF = fila + df * (palabra.length - 1);
        const finC = columna + dc * (palabra.length - 1);
        if (finF < 0 || finF >= TAM_SOPA || finC < 0 || finC >= TAM_SOPA) continue;

        const cabe = [...palabra].every((letra, i) => {
            const actual = rejilla[fila + df * i][columna + dc * i];
            return actual === '' || actual === letra;
        });
        if (!cabe) continue;

        [...palabra].forEach((letra, i) => {
            rejilla[fila + df * i][columna + dc * i] = letra;
        });
        return true;
    }
    return false;
}

function generarRejillaSopa() {
    for (let intento = 0; intento < 200; intento += 1) {
        const rejilla = Array.from({ length: TAM_SOPA }, () => Array(TAM_SOPA).fill(''));
        if (palabrasSopa.every((item) => colocarPalabraSopa(rejilla, item.palabra))) return rejilla;
    }
    // Respaldo poco probable: cada palabra en su propia fila.
    const respaldo = Array.from({ length: TAM_SOPA }, () => Array(TAM_SOPA).fill(''));
    palabrasSopa.forEach((item, fila) => {
        [...item.palabra].forEach((letra, i) => { respaldo[fila][i] = letra; });
    });
    return respaldo;
}
let inicioSopa = null;
const TOTAL_COLORES_SOPA = 8; // debe coincidir con las clases .color-sopa-N del CSS
let halladasSopa = new Map(); // palabra -> número de color
let celdasHalladasSopa = new Map(); // "fila-columna" -> número de color

function iniciarSopa() {
    cuadriculaSopa = generarRejillaSopa();
    for (let f = 0; f < TAM_SOPA; f += 1) {
        for (let c = 0; c < TAM_SOPA; c += 1) {
            if (!cuadriculaSopa[f][c]) {
                cuadriculaSopa[f][c] = letrasRelleno[Math.floor(Math.random() * letrasRelleno.length)];
            }
        }
    }
    inicioSopa = null;
    halladasSopa = new Map();
    celdasHalladasSopa = new Map();
    document.getElementById('mensaje-sopa').textContent = `Encuentra los ${palabrasSopa.length} términos. Toca la primera letra para empezar.`;
    dibujarListaSopa();
    dibujarSopa();
}

function dibujarListaSopa() {
    const lista = document.getElementById('lista-sopa');
    lista.replaceChildren();
    palabrasSopa.forEach((item) => {
        const elemento = document.createElement('li');
        const hallada = halladasSopa.has(item.palabra);
        elemento.classList.toggle('hallada', hallada);
        if (hallada) elemento.classList.add(`color-sopa-${halladasSopa.get(item.palabra)}`);
        if (hallada) {
            const palabra = document.createElement('strong');
            palabra.textContent = item.palabra;
            elemento.append(palabra);
        }
        const pista = document.createElement('span');
        pista.textContent = `${item.pista} (${item.palabra.length} letras)`;
        elemento.append(pista);
        lista.append(elemento);
    });
}

function dibujarSopa() {
    const tableroSopa = document.getElementById('tablero-sopa');
    tableroSopa.replaceChildren();
    cuadriculaSopa.forEach((fila, f) => {
        fila.forEach((letra, c) => {
            const celda = document.createElement('button');
            celda.type = 'button';
            celda.className = 'celda-sopa';
            celda.textContent = letra;
            celda.setAttribute('aria-label', `Fila ${f + 1}, columna ${c + 1}, letra ${letra}`);
            if (celdasHalladasSopa.has(`${f}-${c}`)) {
                celda.classList.add('encontrada', `color-sopa-${celdasHalladasSopa.get(`${f}-${c}`)}`);
            }
            if (inicioSopa && inicioSopa.f === f && inicioSopa.c === c) celda.classList.add('inicio');
            celda.addEventListener('click', () => elegirCeldaSopa(f, c));
            tableroSopa.append(celda);
        });
    });
}

function elegirCeldaSopa(f, c) {
    const mensaje = document.getElementById('mensaje-sopa');

    if (!inicioSopa) {
        inicioSopa = { f, c };
        mensaje.textContent = 'Ahora toca la última letra de la palabra.';
        dibujarSopa();
        return;
    }

    if (inicioSopa.f === f && inicioSopa.c === c) {
        inicioSopa = null;
        mensaje.textContent = 'Selección cancelada. Toca la primera letra de otro término.';
        dibujarSopa();
        return;
    }

    const df = f - inicioSopa.f;
    const dc = c - inicioSopa.c;
    if (!(df === 0 || dc === 0 || Math.abs(df) === Math.abs(dc))) {
        inicioSopa = { f, c };
        mensaje.textContent = 'Las palabras van en línea recta. Esta letra queda como nuevo inicio; toca la última letra.';
        dibujarSopa();
        return;
    }

    const pasos = Math.max(Math.abs(df), Math.abs(dc));
    const pasoF = Math.sign(df);
    const pasoC = Math.sign(dc);
    const celdas = [];
    for (let i = 0; i <= pasos; i += 1) {
        celdas.push({ f: inicioSopa.f + pasoF * i, c: inicioSopa.c + pasoC * i });
    }

    const texto = celdas.map((celda) => cuadriculaSopa[celda.f][celda.c]).join('');
    const reverso = [...texto].reverse().join('');
    const hallada = palabrasSopa.find((item) => !halladasSopa.has(item.palabra) && (item.palabra === texto || item.palabra === reverso));
    inicioSopa = null;

    if (hallada) {
        // Cada palabra encontrada recibe un color distinto, tanto en la cuadrícula como en la lista.
        const colorSopa = halladasSopa.size % TOTAL_COLORES_SOPA;
        halladasSopa.set(hallada.palabra, colorSopa);
        celdas.forEach((celda) => {
            const clave = `${celda.f}-${celda.c}`;
            if (!celdasHalladasSopa.has(clave)) celdasHalladasSopa.set(clave, colorSopa);
        });
        mensaje.textContent = halladasSopa.size === palabrasSopa.length
            ? '¡Excelente! Encontraste todos los términos.'
            : `¡Encontraste ${hallada.palabra}! Te faltan ${palabrasSopa.length - halladasSopa.size}.`;
    } else {
        mensaje.textContent = 'Esa selección no corresponde a un término pendiente. Prueba otra vez.';
    }

    dibujarListaSopa();
    dibujarSopa();
}

document.querySelector('[data-reiniciar="sopa"]').addEventListener('click', iniciarSopa);

// Ruleta de preguntas (estilo "Preguntados") con temas de tecnología celular.
// En cada pregunta, la primera opción es la correcta; se mezclan al mostrarlas.
const categoriasRuleta = [
    { nombre: 'Placa', icono: '🔌', color: '#2563eb' },
    { nombre: 'Taller', icono: '🛠️', color: '#ea580c' },
    { nombre: 'Energía', icono: '🔋', color: '#ca8a04' },
    { nombre: 'Pantalla', icono: '📱', color: '#16a34a' },
    { nombre: 'Señal', icono: '📶', color: '#9333ea' },
    { nombre: 'Software', icono: '💾', color: '#db2777' }
];
const preguntasRuleta = {
    Placa: [
        { texto: '¿Qué componente permite el paso de corriente principalmente en un solo sentido?', opciones: ['Diodo', 'Resistencia', 'Bobina', 'Fusible'], explicacion: 'El diodo conduce en un sentido y bloquea el contrario.' },
        { texto: '¿Qué componente almacena carga de forma temporal para filtrar y estabilizar voltajes en la placa?', opciones: ['Capacitor', 'Diodo', 'Antena', 'Conector'], explicacion: 'Los capacitores amortiguan variaciones de voltaje y filtran ruido.' },
        { texto: '¿Dónde se guardan de forma permanente las fotos y las aplicaciones del teléfono?', opciones: ['Memoria de almacenamiento (flash)', 'Cristal oscilador', 'Regulador de voltaje', 'Micrófono'], explicacion: 'La memoria flash conserva los datos aunque el equipo esté apagado.' }
    ],
    Taller: [
        { texto: '¿Qué herramienta se usa para medir voltaje, resistencia y continuidad?', opciones: ['Multímetro', 'Malla desoldadora', 'Pinza de punta fina', 'Lupa'], explicacion: 'El multímetro es la herramienta básica de medición en el diagnóstico.' },
        { texto: '¿Qué se usa para retirar el exceso de estaño de los pads de una placa?', opciones: ['Malla desoldadora', 'Cámara térmica', 'Fuente regulable', 'Multímetro'], explicacion: 'La malla absorbe el estaño fundido al calentarla con el cautín.' },
        { texto: '¿Qué herramienta ayuda a localizar componentes que se calientan de forma anormal?', opciones: ['Cámara térmica', 'Pinza antiestática', 'Malla desoldadora', 'Cable USB'], explicacion: 'Los puntos calientes suelen indicar un cortocircuito.' }
    ],
    Energía: [
        { texto: '¿Qué equipo entrega voltaje y corriente controlados para revisar el consumo de un teléfono?', opciones: ['Fuente regulable', 'Cautín', 'Lupa', 'Cámara térmica'], explicacion: 'La fuente regulable permite alimentar el equipo y ver cuánta corriente consume.' },
        { texto: 'Si una batería de ion de litio está inflada, ¿qué se debe hacer?', opciones: ['Dejar de usarla y reemplazarla con cuidado', 'Seguir cargándola con normalidad', 'Perforarla para liberar la presión', 'Guardarla en el congelador'], explicacion: 'Una batería inflada es un riesgo de incendio: no debe cargarse, perforarse ni presionarse.' },
        { texto: '¿Qué circuito se encarga de controlar la carga de la batería en la placa?', opciones: ['IC de carga', 'Sensor de proximidad', 'Vibrador', 'Altavoz'], explicacion: 'El IC de carga regula la corriente y el voltaje con que se recarga la batería.' }
    ],
    Pantalla: [
        { texto: '¿Qué pieza conecta la pantalla con la placa del teléfono?', opciones: ['Cable flex', 'Antena', 'Batería', 'Bandeja SIM'], explicacion: 'El flex lleva las señales de imagen y de toque entre la pantalla y la placa.' },
        { texto: '¿Qué parte de la pantalla detecta el toque de los dedos?', opciones: ['Digitalizador táctil', 'Bocina', 'Cámara frontal', 'Conector de carga'], explicacion: 'El digitalizador reconoce la posición del toque y la envía al procesador.' },
        { texto: '¿Qué tecnología de pantalla enciende cada píxel por sí mismo, sin luz trasera?', opciones: ['OLED', 'LCD', 'Retroiluminación', 'Tinta electrónica'], explicacion: 'En una pantalla OLED cada píxel emite su propia luz, por eso logra negros profundos.' }
    ],
    Señal: [
        { texto: '¿Qué componente capta y emite las señales de red del teléfono?', opciones: ['Antena', 'Diodo', 'Vibrador', 'Micrófono'], explicacion: 'La antena convierte señales eléctricas en ondas y al revés para comunicarse con la red.' },
        { texto: '¿Qué tarjeta identifica al usuario en la red del operador móvil?', opciones: ['SIM', 'Tarjeta microSD', 'Tarjeta gráfica', 'Memoria RAM'], explicacion: 'La SIM guarda la identidad del abonado para conectarse a la red.' },
        { texto: '¿Qué significa 5G?', opciones: ['Quinta generación de redes móviles', 'Cinco gigabytes de datos', 'Cinco gigahercios de procesador', 'Cinco antenas en el equipo'], explicacion: '5G es la quinta generación de la tecnología de redes móviles.' }
    ],
    Software: [
        { texto: '¿Para qué sirve una actualización del sistema operativo?', opciones: ['Corregir fallas y mejorar funciones y seguridad', 'Aumentar la capacidad de la batería', 'Cambiar la pantalla por una nueva', 'Duplicar la memoria RAM'], explicacion: 'Las actualizaciones corrigen errores y vulnerabilidades, y pueden añadir funciones.' },
        { texto: '¿Qué conviene hacer antes de restablecer un teléfono a valores de fábrica?', opciones: ['Hacer una copia de seguridad', 'Quitar la batería', 'Desoldar el procesador', 'Apagar la pantalla'], explicacion: 'El restablecimiento borra los datos del usuario, así que antes hay que respaldarlos.' },
        { texto: '¿Qué es el firmware?', opciones: ['Software básico que controla el hardware del equipo', 'Un tipo de batería', 'Una herramienta de soldadura', 'Un cable de datos'], explicacion: 'El firmware es el software de bajo nivel que hace funcionar el hardware.' }
    ]
};

const VIDAS_RULETA = 3;
const DURACION_GIRO_MS = 4000;
const discoRuleta = document.getElementById('disco-ruleta');
const botonGirarRuleta = document.getElementById('girar-ruleta');
const mensajeRuleta = document.getElementById('mensaje-ruleta');
const etiquetaCategoriaRuleta = document.getElementById('categoria-ruleta');
let anguloRuleta = 0;
let girandoRuleta = false;
let preguntaRuleta = null; // pregunta en pantalla que espera respuesta
let aciertosRuleta = 0;
let vidasRuleta = VIDAS_RULETA;
let terminoRuleta = false;
let partidaRuleta = 0;
let usadasRuleta = new Map(); // categoría -> índices de preguntas ya hechas

function puntoRuleta(radio, grados) {
    const radianes = (grados * Math.PI) / 180;
    return [(radio * Math.sin(radianes)).toFixed(2), (-radio * Math.cos(radianes)).toFixed(2)];
}

function dibujarRuleta() {
    discoRuleta.replaceChildren();
    const paso = 360 / categoriasRuleta.length;

    categoriasRuleta.forEach((categoria, i) => {
        const [x1, y1] = puntoRuleta(100, i * paso);
        const [x2, y2] = puntoRuleta(100, (i + 1) * paso);
        const sector = document.createElementNS(SVG_NS, 'path');
        sector.setAttribute('d', `M 0 0 L ${x1} ${y1} A 100 100 0 0 1 ${x2} ${y2} Z`);
        sector.setAttribute('fill', categoria.color);
        sector.setAttribute('stroke', '#fff');
        sector.setAttribute('stroke-width', '2');
        discoRuleta.append(sector);

        const [tx, ty] = puntoRuleta(64, (i + 0.5) * paso);
        const icono = document.createElementNS(SVG_NS, 'text');
        icono.setAttribute('x', tx);
        icono.setAttribute('y', ty);
        icono.setAttribute('text-anchor', 'middle');
        icono.setAttribute('dominant-baseline', 'central');
        icono.setAttribute('font-size', '22');
        icono.textContent = categoria.icono;
        discoRuleta.append(icono);
    });

    const aro = document.createElementNS(SVG_NS, 'circle');
    aro.setAttribute('r', '100');
    aro.setAttribute('fill', 'none');
    aro.setAttribute('stroke', '#14213d');
    aro.setAttribute('stroke-width', '3');
    discoRuleta.append(aro);

    const centro = document.createElementNS(SVG_NS, 'circle');
    centro.setAttribute('r', '13');
    centro.setAttribute('fill', '#fff');
    centro.setAttribute('stroke', '#14213d');
    centro.setAttribute('stroke-width', '3');
    discoRuleta.append(centro);
}

function dibujarLeyendaRuleta() {
    const leyenda = document.getElementById('leyenda-ruleta');
    leyenda.replaceChildren();
    categoriasRuleta.forEach((categoria) => {
        const elemento = document.createElement('li');
        const punto = document.createElement('span');
        punto.className = 'punto-ruleta';
        punto.style.background = categoria.color;
        elemento.append(punto, `${categoria.icono} ${categoria.nombre}`);
        leyenda.append(elemento);
    });
}

function quedanPreguntasRuleta(nombre) {
    return usadasRuleta.get(nombre).size < preguntasRuleta[nombre].length;
}

function actualizarMarcadorRuleta() {
    document.getElementById('aciertos-ruleta').textContent = String(aciertosRuleta);
    const vidas = document.getElementById('vidas-ruleta');
    vidas.textContent = '♥'.repeat(vidasRuleta) + '♡'.repeat(VIDAS_RULETA - vidasRuleta);
    vidas.setAttribute('aria-label', `${vidasRuleta} de ${VIDAS_RULETA}`);
}

function iniciarRuleta() {
    partidaRuleta += 1;
    usadasRuleta = new Map(categoriasRuleta.map((categoria) => [categoria.nombre, new Set()]));
    aciertosRuleta = 0;
    vidasRuleta = VIDAS_RULETA;
    preguntaRuleta = null;
    girandoRuleta = false;
    terminoRuleta = false;
    dibujarRuleta();
    dibujarLeyendaRuleta();
    actualizarMarcadorRuleta();
    etiquetaCategoriaRuleta.hidden = true;
    document.getElementById('texto-ruleta').textContent = 'Gira la ruleta para recibir tu primera pregunta.';
    document.getElementById('opciones-ruleta').replaceChildren();
    mensajeRuleta.textContent = `Tienes ${VIDAS_RULETA} vidas. Cada respuesta incorrecta te quita una.`;
    botonGirarRuleta.disabled = false;
}

function girarRuleta() {
    if (girandoRuleta || preguntaRuleta || terminoRuleta) return;

    const disponibles = categoriasRuleta
        .map((categoria, i) => i)
        .filter((i) => quedanPreguntasRuleta(categoriasRuleta[i].nombre));
    const indice = disponibles[Math.floor(Math.random() * disponibles.length)];

    // El sector elegido debe quedar bajo el puntero (arriba), con un pequeño desfase para que se vea natural.
    const paso = 360 / categoriasRuleta.length;
    const desfase = (Math.random() - 0.5) * paso * 0.6;
    const objetivo = ((-(indice + 0.5) * paso - desfase) % 360 + 360) % 360;
    const actual = ((anguloRuleta % 360) + 360) % 360;
    anguloRuleta += 360 * 5 + ((objetivo - actual + 360) % 360);

    const reducido = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const duracion = reducido ? 300 : DURACION_GIRO_MS;
    const partida = partidaRuleta;

    girandoRuleta = true;
    botonGirarRuleta.disabled = true;
    mensajeRuleta.textContent = 'Girando la ruleta…';
    discoRuleta.style.transitionDuration = `${duracion}ms`;
    discoRuleta.style.transform = `rotate(${anguloRuleta}deg)`;

    window.setTimeout(() => {
        if (partida !== partidaRuleta) return; // se reinició la partida mientras giraba
        girandoRuleta = false;
        mostrarPreguntaRuleta(indice);
    }, duracion + 100);
}

function mostrarPreguntaRuleta(indiceCategoria) {
    const categoria = categoriasRuleta[indiceCategoria];
    const lista = preguntasRuleta[categoria.nombre];
    const usadas = usadasRuleta.get(categoria.nombre);
    const pendientes = lista.map((pregunta, i) => i).filter((i) => !usadas.has(i));
    const elegida = pendientes[Math.floor(Math.random() * pendientes.length)];
    usadas.add(elegida);

    const pregunta = lista[elegida];
    preguntaRuleta = { ...pregunta, correcta: pregunta.opciones[0] };

    etiquetaCategoriaRuleta.textContent = `${categoria.icono} ${categoria.nombre}`;
    etiquetaCategoriaRuleta.style.background = categoria.color;
    etiquetaCategoriaRuleta.hidden = false;
    document.getElementById('texto-ruleta').textContent = pregunta.texto;

    const contenedor = document.getElementById('opciones-ruleta');
    contenedor.replaceChildren();
    mezclarLista(pregunta.opciones).forEach((opcion) => {
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'opcion-ruleta';
        boton.textContent = opcion;
        boton.addEventListener('click', () => responderRuleta(boton, opcion));
        contenedor.append(boton);
    });
    mensajeRuleta.textContent = `Salió ${categoria.nombre}. Elige la respuesta correcta.`;
}

function responderRuleta(boton, opcion) {
    if (!preguntaRuleta) return;
    const acierto = opcion === preguntaRuleta.correcta;

    document.querySelectorAll('.opcion-ruleta').forEach((otra) => {
        otra.disabled = true;
        if (otra.textContent === preguntaRuleta.correcta) otra.classList.add('correcta');
    });

    if (acierto) {
        aciertosRuleta += 1;
    } else {
        boton.classList.add('incorrecta');
        vidasRuleta -= 1;
    }

    let texto = `${acierto ? '¡Correcto!' : 'Respuesta incorrecta.'} ${preguntaRuleta.explicacion}`;
    preguntaRuleta = null;
    actualizarMarcadorRuleta();

    const quedan = categoriasRuleta.some((categoria) => quedanPreguntasRuleta(categoria.nombre));
    if (vidasRuleta <= 0) {
        terminoRuleta = true;
        texto += ` Te quedaste sin vidas con ${aciertosRuleta} aciertos. Pulsa "Nueva partida" para intentarlo otra vez.`;
    } else if (!quedan) {
        terminoRuleta = true;
        texto += ` ¡Completaste todas las preguntas con ${aciertosRuleta} aciertos! Pulsa "Nueva partida" para jugar de nuevo.`;
    } else {
        texto += ' Gira la ruleta para la siguiente pregunta.';
        botonGirarRuleta.disabled = false;
    }
    mensajeRuleta.textContent = texto;
}

botonGirarRuleta.addEventListener('click', girarRuleta);
document.querySelector('[data-reiniciar="ruleta"]').addEventListener('click', iniciarRuleta);

dibujarCrucigrama();
iniciarAhorcado();
crearOpcionesRelacionar();
iniciarAnagrama();
iniciarSopa();
iniciarRuleta();