(function () {
	'use strict';
	var raiz = document.getElementById('chatbot');
	if (!raiz) { return; }

	var panel = document.getElementById('chatbot-panel');
	var burbuja = document.getElementById('chatbot-burbuja');
	var cerrar = document.getElementById('chatbot-cerrar');
	var ampliar = document.getElementById('chatbot-ampliar');
	var cuerpo = document.getElementById('chatbot-mensajes');
	var botones = document.getElementById('chatbot-botones');
	var form = document.getElementById('chatbot-form');
	var campo = document.getElementById('chatbot-texto');
	var insignia = document.getElementById('chatbot-insignia');
	var endpoint = raiz.dataset.endpoint;
	var csrf = raiz.dataset.csrf;
	var iniciado = false;
	var ocupado = false;
	var panelAbierto = false;
	var temporizadorCierre = null;
	var datosIniciales = null;
	var indicadorEscritura = null;

	function pedir(datos) {
		var cuerpoPost = new URLSearchParams(datos);
		cuerpoPost.append('csrf_chat', csrf);
		return fetch(endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: cuerpoPost.toString()
		}).then(function (r) { return r.json(); });
	}

	function bajar() { cuerpo.scrollTop = cuerpo.scrollHeight; }

	function mostrarEscribiendo() {
		quitarEscribiendo();
		indicadorEscritura = document.createElement('div');
		indicadorEscritura.className = 'chatbot-msg chatbot-msg--bot chatbot-escribiendo';
		indicadorEscritura.setAttribute('role', 'status');
		indicadorEscritura.setAttribute('aria-label', 'El asistente está escribiendo');
		indicadorEscritura.innerHTML = '<span></span><span></span><span></span>';
		cuerpo.appendChild(indicadorEscritura);
		bajar();
	}

	function quitarEscribiendo() {
		if (indicadorEscritura && indicadorEscritura.parentNode) {
			indicadorEscritura.parentNode.removeChild(indicadorEscritura);
		}
		indicadorEscritura = null;
	}

	function burbujaMensaje(remitente, texto) {
		var div = document.createElement('div');
		div.className = 'chatbot-msg chatbot-msg--' + (remitente === 'Usuario' ? 'usuario' : 'bot');
		div.textContent = texto; // textContent: nunca interpreta HTML
		cuerpo.appendChild(div);
		return div;
	}

	function agregarEnlaces(enlaces) {
		if (!enlaces || !enlaces.length) { return; }
		var caja = document.createElement('div');
		caja.className = 'chatbot-enlaces';
		enlaces.forEach(function (e) {
			var a = document.createElement('a');
			a.href = e.url;
			a.textContent = e.texto;
			caja.appendChild(a);
		});
		cuerpo.appendChild(caja);
	}

	function pintarBotones(lista) {
		botones.textContent = '';
		(lista || []).forEach(function (texto) {
			var b = document.createElement('button');
			b.type = 'button';
			b.textContent = texto;
			b.addEventListener('click', function () { enviar(texto); });
			botones.appendChild(b);
		});
	}

	function pintarInsignia(n) {
		n = Math.max(0, parseInt(n, 10) || 0);
		insignia.textContent = n > 9 ? '9+' : String(n);
		insignia.hidden = n < 1;
		if (n > 0) {
			var detalle = n === 1 ? '1 actividad por vencer o vencida' : n + ' actividades por vencer o vencidas';
			insignia.title = detalle;
			burbuja.title = 'Abrir asistente: ' + detalle + '.';
			burbuja.setAttribute('aria-label', 'Abrir asistente. ' + detalle + '.');
		} else {
			insignia.removeAttribute('title');
			burbuja.title = 'Abrir asistente';
			burbuja.setAttribute('aria-label', 'Abrir asistente');
		}
	}

	function error(texto) {
		burbujaMensaje('Bot', texto || 'No se pudo conectar. Inténtalo de nuevo.');
		bajar();
	}

	function mostrarInicio(r) {
		if (!r || !r.ok) { iniciado = false; return error(r && r.error); }
		cuerpo.textContent = '';
		r.historial.forEach(function (m) { burbujaMensaje(m.remitente, m.mensaje); });
		pintarBotones(r.botones);
		pintarInsignia(r.avisos);
		bajar();
		iniciado = true;
	}

	function iniciar() {
		if (datosIniciales) {
			mostrarInicio(datosIniciales);
			datosIniciales = null;
			return Promise.resolve();
		}
		return pedir({ accion: 'iniciar' }).then(mostrarInicio).catch(function () { iniciado = false; error(); });
	}

	function enviar(texto) {
		texto = (texto || '').trim();
		if (!texto || ocupado) { return; }
		ocupado = true;
		var botonEnviar = form.querySelector('button[type="submit"]');
		if (botonEnviar) { botonEnviar.disabled = true; }
		burbujaMensaje('Usuario', texto);
		campo.value = '';
		mostrarEscribiendo();
		pedir({ accion: 'mensaje', mensaje: texto }).then(function (r) {
			quitarEscribiendo();
			if (!r.ok) { return error(r.error); }
			burbujaMensaje('Bot', r.respuesta.texto);
			agregarEnlaces(r.respuesta.enlaces);
			pintarBotones(r.respuesta.botones);
			pintarInsignia(r.avisos);
			bajar();
		}).catch(function () { quitarEscribiendo(); error(); }).then(function () {
			ocupado = false;
			if (botonEnviar) { botonEnviar.disabled = false; }
			campo.focus();
		});
	}

	function alternar(abrir) {
		panelAbierto = Boolean(abrir);
		if (temporizadorCierre) {
			window.clearTimeout(temporizadorCierre);
			temporizadorCierre = null;
		}
		burbuja.setAttribute('aria-expanded', abrir ? 'true' : 'false');
		raiz.classList.toggle('chatbot--abierto', panelAbierto);
		if (abrir) {
			panel.hidden = false;
			window.requestAnimationFrame(function () {
				window.requestAnimationFrame(function () {
					if (panelAbierto) { panel.classList.add('chatbot-panel--abierto'); }
				});
			});
			if (!iniciado) { iniciar(); }
			campo.focus();
		} else {
			panel.classList.remove('chatbot-panel--abierto');
			temporizadorCierre = window.setTimeout(function () {
				if (!panelAbierto) { panel.hidden = true; }
				temporizadorCierre = null;
			}, 240);
		}
	}

	burbuja.addEventListener('click', function () { alternar(!panelAbierto); });
	cerrar.addEventListener('click', function () { alternar(false); burbuja.focus(); });
	if (ampliar) {
		ampliar.addEventListener('click', function () {
			var grande = panel.classList.toggle('chatbot-panel--grande');
			ampliar.setAttribute('aria-pressed', grande ? 'true' : 'false');
			ampliar.setAttribute('aria-label', grande ? 'Reducir chat' : 'Ampliar chat');
			ampliar.title = grande ? 'Reducir chat' : 'Ampliar chat';
			ampliar.textContent = grande ? '▣' : '□';
		});
	}
	document.addEventListener('keydown', function (ev) {
		if (ev.key === 'Escape' && panelAbierto) { alternar(false); burbuja.focus(); }
	});
	form.addEventListener('submit', function (ev) { ev.preventDefault(); enviar(campo.value); });

	// Prepara el saludo y la insignia sin abrir el panel.
	pedir({ accion: 'iniciar' }).then(function (r) {
		if (r.ok) { datosIniciales = r; pintarInsignia(r.avisos); }
	}).catch(function () {});
})();
