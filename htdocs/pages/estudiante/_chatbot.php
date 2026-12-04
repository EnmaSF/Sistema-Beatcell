<?php
// Burbuja del asistente. Se incluye desde _navegacion.php (no en evaluaciones en curso).
if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}
if (empty($_SESSION['csrf_chat'])) {
	$_SESSION['csrf_chat'] = bin2hex(random_bytes(32));
}
$rutaAssetsChat = __DIR__ . '/../../public/assets/';


?>
<link rel="stylesheet" href="../../public/assets/css/asistente.css?v=<?= (int) @filemtime($rutaAssetsChat . 'css/asistente.css') ?>">
<div id="chatbot" class="chatbot" data-endpoint="asistente.php" data-csrf="<?= htmlspecialchars($_SESSION['csrf_chat'], ENT_QUOTES, 'UTF-8') ?>">
	<section id="chatbot-panel" class="chatbot-panel" role="dialog" aria-label="Asistente BeatCell" hidden>
		<header class="chatbot-cabecera">
			<div class="chatbot-titulo">
				<strong>Asistente BeatCell</strong>
				<small><span class="chatbot-en-linea"></span> En línea · Apoyo académico</small>
			</div>
			<div class="chatbot-controles">
				<button type="button" id="chatbot-ampliar" aria-label="Ampliar chat" aria-pressed="false" title="Ampliar chat">□</button>
				<button type="button" id="chatbot-cerrar" aria-label="Cerrar asistente" title="Cerrar">×</button>
			</div>
		</header>
		<div id="chatbot-mensajes" class="chatbot-mensajes" aria-live="polite"></div>
		<div id="chatbot-botones" class="chatbot-botones"></div>
		<form id="chatbot-form" class="chatbot-form" autocomplete="off">
			<input type="text" id="chatbot-texto" maxlength="300" placeholder="Escribe tu pregunta…" aria-label="Mensaje">
			<button type="submit">Enviar</button>
		</form>
	</section>
	<button type="button" id="chatbot-burbuja" class="chatbot-burbuja" aria-label="Abrir asistente" aria-expanded="false">
		<svg class="chatbot-mascota" viewBox="0 0 100 100" aria-hidden="true" focusable="false">
			<ellipse cx="50" cy="94" rx="22" ry="4" fill="#11121a" opacity=".12" />
			<g class="chatbot-mascota-cuerpo">
				<g class="chatbot-mascota-brazo chatbot-mascota-brazo--saludo">
					<path d="M35 68c-7-2-12-8-17-16l-7-10c-3-4-2-8 2-10s7 0 10 4l9 12c3 4 7 6 11 8z" fill="#fff" stroke="#171923" stroke-width="4" stroke-linejoin="round" />
					<ellipse cx="35" cy="65" rx="9" ry="7" fill="#f20b37" stroke="#171923" stroke-width="4" />
				</g>
				<g class="chatbot-mascota-brazo-derecho">
					<path d="M66 65c7-3 12 0 15 7l6 12c2 4 0 8-4 9s-7-1-9-5l-6-11-8-4z" fill="#fff" stroke="#171923" stroke-width="4" stroke-linejoin="round" />
					<ellipse cx="70" cy="66" rx="8" ry="7" fill="#f20b37" stroke="#171923" stroke-width="4" />
				</g>
				<path d="M35 57c0-5 4-8 9-8h12c6 0 9 4 9 9v22c0 8-5 12-12 12h-7c-7 0-11-4-11-11z" fill="#fff" stroke="#171923" stroke-width="4" />
				<circle cx="50" cy="73" r="6" fill="#f20b37" stroke="#171923" stroke-width="3" />
			</g>
			<g class="chatbot-mascota-cabeza">
				<circle cx="21" cy="37" r="9" fill="#f20b37" stroke="#171923" stroke-width="4" />
				<circle cx="79" cy="37" r="9" fill="#f20b37" stroke="#171923" stroke-width="4" />
				<circle cx="50" cy="36" r="29" fill="#fff" stroke="#171923" stroke-width="4" />
				<path d="M59 9c10 0 18 7 20 16-7 2-15-1-19-6-2-3-3-6-1-10z" fill="#f20b37" />
				<path d="M27 35c3-8 12-12 23-12s20 4 23 12l-2 11c-5 8-13 12-21 12s-17-4-21-12z" fill="#171923" />
				<path d="M32 32c5-6 13-8 20-8" fill="none" stroke="#34343e" stroke-width="3" stroke-linecap="round" />
				<g class="chatbot-mascota-ojos" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round">
					<path d="M36 39q5-7 10 0" />
					<path d="M54 39q5-7 10 0" />
				</g>
			</g>
		</svg>
		<span id="chatbot-insignia" class="chatbot-insignia" hidden>0</span>
	</button>
</div>
<script src="../../public/assets/js/asistente.js?v=<?= (int) @filemtime($rutaAssetsChat . 'js/asistente.js') ?>" defer></script>
<link rel="stylesheet" href="../../public/assets/css/asistente-avisos.css?v=<?= (int) @filemtime($rutaAssetsChat . 'css/asistente-avisos.css') ?>">
...
<script src="../../public/assets/js/asistente-avisos.js?v=<?= (int) @filemtime($rutaAssetsChat . 'js/asistente-avisos.js') ?>" defer></script>
