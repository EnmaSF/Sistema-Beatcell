/**
 * Avisos periódicos del Asistente BeatCell.
 * Muestra nubes de texto cortas junto a la mascota para llamar la atención del alumno.
 * Es independiente de asistente.js: solo usa #chatbot, #chatbot-burbuja y #chatbot-panel.
 */
(function () {
	'use strict';

	var raiz = document.getElementById('chatbot');
	var burbuja = document.getElementById('chatbot-burbuja');
	var panel = document.getElementById('chatbot-panel');
	if (!raiz || !burbuja || !panel) return;

	// ---- Configuración -------------------------------------------------------
	var CONFIG = {
		primerAviso: 8000,      // ms hasta el primer aviso tras cargar la página
		intervaloMin: 40000,    // ms mínimos entre avisos
		intervaloMax: 75000,    // ms máximos entre avisos
		duracion: 7000,         // ms que permanece visible cada nube
		maxPorSesion: 6,        // tope de avisos por sesión del navegador
		maxDescartes: 2         // si el alumno cierra la nube N veces, no se vuelve a mostrar
	};

	var MENSAJES = [
		'¡Hola! ¿Cómo estás? 👋',
		'¿Necesitas mi ayuda?',
		'¿Dudas con la actividad?',
		'¿Te ayudo con el curso?',
		'¡Ánimo, vas muy bien! 💪',
		'¿Quieres repasar un tema?',
		'Estoy aquí si me necesitas 😊'
	];

	// ---- Estado (persistido por sesión) ---------------------------------------
	var CLAVE = 'beatcell_avisos';
	var estado = leerEstado();
	var ultimo = -1;
	var temporizador = null;
	var temporizadorOcultar = null;

	function leerEstado() {
		try {
			var guardado = JSON.parse(sessionStorage.getItem(CLAVE));
			if (guardado && typeof guardado === 'object') {
				return { mostrados: guardado.mostrados | 0, descartes: guardado.descartes | 0 };
			}
		} catch (e) { /* sin storage: seguimos en memoria */ }
		return { mostrados: 0, descartes: 0 };
	}

	function guardarEstado() {
		try { sessionStorage.setItem(CLAVE, JSON.stringify(estado)); } catch (e) { /* ignorar */ }
	}

	// ---- Construcción de la nube ----------------------------------------------
	var aviso = document.createElement('div');
	aviso.className = 'chatbot-aviso';
	aviso.setAttribute('role', 'status');
	aviso.setAttribute('aria-live', 'polite');

	var texto = document.createElement('button');
	texto.type = 'button';
	texto.className = 'chatbot-aviso-texto';

	var cerrar = document.createElement('button');
	cerrar.type = 'button';
	cerrar.className = 'chatbot-aviso-cerrar';
	cerrar.setAttribute('aria-label', 'Cerrar aviso');
	cerrar.textContent = '×';

	aviso.appendChild(texto);
	aviso.appendChild(cerrar);
	raiz.appendChild(aviso);

	// ---- Lógica ---------------------------------------------------------------
	function panelAbierto() {
		return !panel.hidden;
	}

	function puedeMostrar() {
		return !document.hidden &&
			!panelAbierto() &&
			estado.mostrados < CONFIG.maxPorSesion &&
			estado.descartes < CONFIG.maxDescartes;
	}

	function agotado() {
		return estado.mostrados >= CONFIG.maxPorSesion || estado.descartes >= CONFIG.maxDescartes;
	}

	function elegirMensaje() {
		var i;
		do {
			i = Math.floor(Math.random() * MENSAJES.length);
		} while (i === ultimo && MENSAJES.length > 1);
		ultimo = i;
		return MENSAJES[i];
	}

	function programar(ms) {
		clearTimeout(temporizador);
		if (agotado()) return;
		temporizador = setTimeout(mostrar, ms);
	}

	function programarSiguiente() {
		var espera = CONFIG.intervaloMin + Math.random() * (CONFIG.intervaloMax - CONFIG.intervaloMin);
		programar(espera);
	}

	function mostrar() {
		if (!puedeMostrar()) {
			// Pestaña en segundo plano o chat abierto: reintenta más tarde.
			if (!agotado()) programar(15000);
			return;
		}

		texto.textContent = elegirMensaje();
		aviso.classList.add('is-visible');

		burbuja.classList.remove('chatbot-burbuja--llamando');
		void burbuja.offsetWidth; // reinicia la animación
		burbuja.classList.add('chatbot-burbuja--llamando');

		estado.mostrados += 1;
		guardarEstado();

		clearTimeout(temporizadorOcultar);
		temporizadorOcultar = setTimeout(function () {
			ocultar();
			programarSiguiente();
		}, CONFIG.duracion);
	}

	function ocultar() {
		clearTimeout(temporizadorOcultar);
		aviso.classList.remove('is-visible');
		burbuja.classList.remove('chatbot-burbuja--llamando');
	}

	// ---- Eventos --------------------------------------------------------------
	// Clic en la nube: abre el chat (reutiliza la lógica de asistente.js).
	texto.addEventListener('click', function () {
		ocultar();
		burbuja.click();
	});

	// Cerrar con la X: cuenta como descarte.
	cerrar.addEventListener('click', function () {
		estado.descartes += 1;
		guardarEstado();
		ocultar();
		programarSiguiente();
	});

	// Si abre el chat desde la mascota, quitamos la nube y pausamos los avisos.
	burbuja.addEventListener('click', function () {
		ocultar();
		clearTimeout(temporizador);
		// Cuando cierre el chat, el siguiente aviso tarda un intervalo completo.
		var vigilar = setInterval(function () {
			if (!panelAbierto()) {
				clearInterval(vigilar);
				programarSiguiente();
			}
		}, 1000);
	});

	// Esc cierra la nube sin contarla como descarte.
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && aviso.classList.contains('is-visible')) {
			ocultar();
			programarSiguiente();
		}
	});

	// ---- Inicio ---------------------------------------------------------------
	programar(CONFIG.primerAviso);
})();
