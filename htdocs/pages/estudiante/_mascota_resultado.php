<?php
$estadoMascotaAprobado = ($resultado['estado'] ?? '') === 'Aprobado';
$usuarioResultado = is_array($_SESSION['usuario'] ?? null) ? $_SESSION['usuario'] : [];
$nombreResultado = trim((string) ($usuarioResultado['nombres'] ?? '') . ' ' . (string) ($usuarioResultado['apellidos'] ?? ''));
$nombreResultado = $nombreResultado !== '' ? $nombreResultado : 'estudiante';
// El mensaje de la mascota se muestra siempre que haya un resultado; solo se marca como "nuevo"
// cuando el estudiante acaba de enviar la actividad (así no desaparece al volver a abrir el resultado).
$resultadoRecienGuardado = in_array($reaccionChatbot ?? '', ['celebrar', 'animar'], true);
$mostrarMensajeResultado = true;
$claseMascotaResultado = $estadoMascotaAprobado ? 'aprobado' : 'animo';
?>
<aside class="resultado-mascota-panel resultado-mascota-panel--<?= $claseMascotaResultado ?><?= $resultadoRecienGuardado ? ' resultado-mascota-panel--nuevo' : '' ?>">
	<div class="resultado-mascota-ilustracion">
		<svg viewBox="0 0 112 100" role="img" aria-label="Mascota de BeatCell <?= $estadoMascotaAprobado ? 'celebrando el resultado' : 'animándote a seguir practicando' ?>" focusable="false">
			<ellipse cx="50" cy="94" rx="22" ry="4" fill="#11121a" opacity=".12" />
			<g class="resultado-mascota-figura">
				<g class="resultado-mascota-brazos-arriba">
					<g class="resultado-mascota-brazo-arriba resultado-mascota-brazo-arriba--izquierdo">
						<path d="M38 68c-8-4-13-10-17-18l-5-11c-2-4 0-8 4-9 4-2 7 0 9 4l5 10c2 4 5 6 10 8z" fill="#fff" stroke="#171923" stroke-width="4" stroke-linejoin="round" />
						<ellipse cx="38" cy="66" rx="8" ry="7" fill="#f20b37" stroke="#171923" stroke-width="4" />
						<circle cx="18" cy="29" r="7" fill="#f20b37" stroke="#171923" stroke-width="4" />
					</g>
					<g class="resultado-mascota-brazo-arriba resultado-mascota-brazo-arriba--derecho">
						<g transform="translate(100 0) scale(-1 1)">
							<path d="M38 68c-8-4-13-10-17-18l-5-11c-2-4 0-8 4-9 4-2 7 0 9 4l5 10c2 4 5 6 10 8z" fill="#fff" stroke="#171923" stroke-width="4" stroke-linejoin="round" />
							<ellipse cx="38" cy="66" rx="8" ry="7" fill="#f20b37" stroke="#171923" stroke-width="4" />
							<circle cx="18" cy="29" r="7" fill="#f20b37" stroke="#171923" stroke-width="4" />
						</g>
					</g>
				</g>
				<g class="resultado-mascota-brazos-actuales">
					<g class="resultado-mascota-brazo-izquierdo">
						<g transform="translate(100 0) scale(-1 1)">
							<path d="M66 65c7-3 12 0 15 7l6 12c2 4 0 8-4 9s-7-1-9-5l-6-11-8-4z" fill="#fff" stroke="#171923" stroke-width="4" stroke-linejoin="round" />
							<ellipse cx="70" cy="66" rx="8" ry="7" fill="#f20b37" stroke="#171923" stroke-width="4" />
						</g>
					</g>
					<g class="resultado-mascota-brazo-pulgar">
						<path d="M62 69Q80 74 92 64" fill="none" stroke="#171923" stroke-width="13" stroke-linecap="round" />
						<path d="M62 69Q80 74 92 64" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" />
						<g class="resultado-mascota-pulgar">
							<rect x="93" y="35" width="8" height="21" rx="4" fill="#f20b37" stroke="#171923" stroke-width="4" />
							<rect x="88" y="50" width="18" height="17" rx="7" fill="#f20b37" stroke="#171923" stroke-width="4" />
						</g>
					</g>
				</g>
				<path d="M35 57c0-5 4-8 9-8h12c6 0 9 4 9 9v22c0 8-5 12-12 12h-7c-7 0-11-4-11-11z" fill="#fff" stroke="#171923" stroke-width="4" />
				<circle cx="50" cy="73" r="6" fill="#f20b37" stroke="#171923" stroke-width="3" />
				<circle cx="21" cy="37" r="9" fill="#f20b37" stroke="#171923" stroke-width="4" />
				<circle cx="79" cy="37" r="9" fill="#f20b37" stroke="#171923" stroke-width="4" />
				<circle cx="50" cy="36" r="29" fill="#fff" stroke="#171923" stroke-width="4" />
				<path d="M59 9c10 0 18 7 20 16-7 2-15-1-19-6-2-3-3-6-1-10z" fill="#f20b37" />
				<path d="M27 35c3-8 12-12 23-12s20 4 23 12l-2 11c-5 8-13 12-21 12s-17-4-21-12z" fill="#171923" />
				<path d="M32 32c5-6 13-8 20-8" fill="none" stroke="#34343e" stroke-width="3" stroke-linecap="round" />
				<g fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round">
					<path d="M36 39q5-7 10 0" />
					<path d="M54 39q5-7 10 0" />
				</g>
			</g>
			<path class="resultado-mascota-destello" d="M104 14l2 5 5 2-5 2-2 5-2-5-5-2 5-2z" fill="#ffc83d" stroke="#171923" stroke-width="1.5" stroke-linejoin="round" />
		</svg>
	</div>
	<?php if ($mostrarMensajeResultado): ?>
		<div class="resultado-mascota-mensaje resultado-mascota-mensaje--<?= $claseMascotaResultado ?>" role="status" aria-live="polite">
			<strong><?= $estadoMascotaAprobado ? '¡Lo hiciste genial!' : '¡Sigue adelante!' ?></strong>
			<p><?php if ($estadoMascotaAprobado): ?>¡Felicidades, <?= e($nombreResultado) ?>! Lo hiciste muy bien. Sigue esforzándote; cada intento te acerca a tu meta. ¡Vamos por más!<?php else: ?>¡No te desanimes, <?= e($nombreResultado) ?>! Equivocarse también es parte de aprender. Repasa con calma y vuelve a intentarlo: ¡tú puedes!<?php endif; ?></p>
		</div>
	<?php endif; ?>
</aside>