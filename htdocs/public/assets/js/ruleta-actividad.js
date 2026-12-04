(function () {
    const configNodo = document.getElementById('configuracion-juego');
    const ruleta = document.getElementById('disco-ruleta');
    const formulario = document.getElementById('formulario-juego');
    if (!configNodo || !ruleta || !formulario) return;

    const config = JSON.parse(configNodo.textContent);
    const secciones = Array.isArray(config.secciones) ? config.secciones : [];
    if (secciones.length < 3 || secciones.length > 6) return;

    const svgNs = 'http://www.w3.org/2000/svg';
    const token = formulario.querySelector('[name="csrf_token"]').value;
    const botonGirar = document.getElementById('girar-ruleta');
    const botonGuardar = document.getElementById('calificar-juego');
    const etiqueta = document.getElementById('categoria-ruleta');
    const textoPregunta = document.getElementById('texto-ruleta');
    const imagenPregunta = document.getElementById('imagen-pregunta-ruleta');
    const opciones = document.getElementById('opciones-ruleta');
    const mensaje = document.getElementById('mensaje-ruleta');
    const corazones = document.getElementById('vidas-ruleta');
    const aciertos = document.getElementById('aciertos-ruleta');
    const preguntasRespondidas = document.getElementById('preguntas-respondidas-ruleta');
    const contadorMaximo = document.getElementById('max-preguntas-ruleta');
    const leyenda = document.getElementById('leyenda-ruleta');
    const maxPreguntas = Number(config.max_preguntas || 10);
    let angulo = 0;
    let girando = false;
    let respondiendo = false;
    let preguntaActiva = false;

    function punto(radio, grados) {
        const rad = (grados * Math.PI) / 180;
        return [radio * Math.sin(rad), -radio * Math.cos(rad)];
    }

    function dibujar() {
        ruleta.replaceChildren();
        leyenda.replaceChildren();
        const paso = 360 / secciones.length;

        secciones.forEach((seccion, indice) => {
            const [x1, y1] = punto(100, indice * paso);
            const [x2, y2] = punto(100, (indice + 1) * paso);
            const sector = document.createElementNS(svgNs, 'path');
            sector.setAttribute('d', `M 0 0 L ${x1} ${y1} A 100 100 0 0 1 ${x2} ${y2} Z`);
            sector.setAttribute('fill', seccion.color);
            sector.setAttribute('stroke', '#fff');
            sector.setAttribute('stroke-width', '2');
            ruleta.appendChild(sector);

            const [tx, ty] = punto(64, (indice + 0.5) * paso);
            const icono = document.createElementNS(svgNs, 'text');
            icono.setAttribute('x', tx);
            icono.setAttribute('y', ty);
            icono.setAttribute('text-anchor', 'middle');
            icono.setAttribute('dominant-baseline', 'central');
            icono.setAttribute('font-size', '22');
            icono.textContent = seccion.icono;
            ruleta.appendChild(icono);

            const item = document.createElement('li');
            const puntoColor = document.createElement('span');
            puntoColor.className = 'punto-ruleta';
            puntoColor.style.background = seccion.color;
            item.append(puntoColor, `${seccion.icono} ${seccion.nombre}`);
            leyenda.appendChild(item);
        });

        const aro = document.createElementNS(svgNs, 'circle');
        aro.setAttribute('r', '100');
        aro.setAttribute('fill', 'none');
        aro.setAttribute('stroke', '#14213d');
        aro.setAttribute('stroke-width', '3');
        ruleta.appendChild(aro);
        const centro = document.createElementNS(svgNs, 'circle');
        centro.setAttribute('r', '13');
        centro.setAttribute('fill', '#fff');
        centro.setAttribute('stroke', '#14213d');
        centro.setAttribute('stroke-width', '3');
        ruleta.appendChild(centro);
    }

    async function enviar(datos) {
        const respuesta = await fetch(window.location.href, {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: datos.toString()
        }).then((r) => r.json());
        if (!respuesta.ok) throw new Error(respuesta.error || 'No se pudo completar la acción.');
        return respuesta;
    }

    function pintarVidas(cantidad) {
        corazones.textContent = '♥'.repeat(cantidad) + '♡'.repeat(3 - cantidad);
        corazones.setAttribute('aria-label', `${cantidad} de 3 vidas`);
    }

    function terminar(vidas, limiteAlcanzado) {
        botonGirar.disabled = true;
        botonGuardar.hidden = false;
        botonGuardar.textContent = 'Guardar resultado';
        mensaje.textContent = vidas <= 0
            ? `Se acabaron las vidas. Terminaste con ${aciertos.textContent} aciertos. Guarda tu resultado.`
            : limiteAlcanzado
                ? `Llegaste al límite de ${maxPreguntas} preguntas con ${aciertos.textContent} aciertos. Guarda tu resultado.`
                : `Completaste las preguntas disponibles con ${aciertos.textContent} aciertos. Guarda tu resultado.`;
    }

    function dibujarPregunta(datos, indiceCategoria) {
        const categoria = secciones[indiceCategoria];
        preguntaActiva = true;
        etiqueta.textContent = `${categoria.icono} ${categoria.nombre}`;
        etiqueta.style.background = categoria.color;
        etiqueta.hidden = false;
        textoPregunta.textContent = datos.pregunta;
        imagenPregunta.hidden = !datos.imagen;
        imagenPregunta.removeAttribute('src');
        if (datos.imagen) imagenPregunta.src = datos.imagen;
        opciones.replaceChildren();

        datos.opciones.forEach((opcion) => {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'opcion-ruleta';
            boton.dataset.idOpcion = String(opcion.id);
            boton.setAttribute('aria-label', opcion.texto || 'Opción con imagen');
            if (opcion.imagen) {
                const imagen = document.createElement('img');
                imagen.src = opcion.imagen;
                imagen.alt = '';
                boton.appendChild(imagen);
            }
            if (opcion.texto) {
                const respuestaTexto = document.createElement('span');
                respuestaTexto.textContent = opcion.texto;
                boton.appendChild(respuestaTexto);
            }
            boton.addEventListener('click', () => responder(boton));
            opciones.appendChild(boton);
        });
        mensaje.textContent = `Salió ${categoria.nombre}. Elige la respuesta correcta.`;
    }

    function animar(indiceCategoria, datos) {
        const paso = 360 / secciones.length;
        const desfase = (Math.random() - 0.5) * paso * 0.6;
        const objetivo = ((-(indiceCategoria + 0.5) * paso - desfase) % 360 + 360) % 360;
        const actual = ((angulo % 360) + 360) % 360;
        angulo += 360 * 5 + ((objetivo - actual + 360) % 360);
        const reducido = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const duracion = reducido ? 300 : 4000;
        ruleta.style.transitionDuration = `${duracion}ms`;
        ruleta.style.transform = `rotate(${angulo}deg)`;
        window.setTimeout(() => {
            girando = false;
            dibujarPregunta(datos, indiceCategoria);
        }, duracion + 100);
    }

    async function girar() {
        if (girando || respondiendo || preguntaActiva || botonGirar.disabled) return;
        girando = true;
        botonGirar.disabled = true;
        mensaje.textContent = 'La ruleta está girando…';
        try {
            const datos = await enviar(new URLSearchParams({ajax: 'ruleta_girar', csrf_token: token}));
            animar(Number(datos.indice_categoria), datos);
        } catch (error) {
            girando = false;
            botonGirar.disabled = false;
            mensaje.textContent = error.message;
        }
    }

    async function responder(botonElegido) {
        if (!preguntaActiva || respondiendo) return;
        respondiendo = true;
        opciones.querySelectorAll('button').forEach((boton) => { boton.disabled = true; });
        try {
            const datos = await enviar(new URLSearchParams({
                ajax: 'ruleta_responder',
                csrf_token: token,
                opcion: botonElegido.dataset.idOpcion
            }));
            const correcta = String(datos.opcion_correcta);
            opciones.querySelectorAll('button').forEach((boton) => {
                if (boton.dataset.idOpcion === correcta) boton.classList.add('correcta');
            });
            if (!datos.correcta) botonElegido.classList.add('incorrecta');
            pintarVidas(Number(datos.vidas));
            aciertos.textContent = String(datos.aciertos);
            preguntasRespondidas.textContent = String(datos.preguntas_respondidas);
            preguntaActiva = false;
            let texto = datos.correcta ? '¡Correcto!' : 'Respuesta incorrecta.';
            if (datos.explicacion) texto += ` ${datos.explicacion}`;
            if (datos.terminado) {
                terminar(Number(datos.vidas), Boolean(datos.limite_alcanzado));
            } else {
                texto += ' Gira la ruleta para la siguiente pregunta.';
                botonGirar.disabled = false;
            }
            mensaje.textContent = texto;
        } catch (error) {
            opciones.querySelectorAll('button').forEach((boton) => { boton.disabled = false; });
            mensaje.textContent = error.message;
        } finally {
            respondiendo = false;
        }
    }

    botonGirar.addEventListener('click', girar);
    contadorMaximo.textContent = String(maxPreguntas);
    pintarVidas(3);
    dibujar();
})();
