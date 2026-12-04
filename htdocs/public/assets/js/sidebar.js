/* BeatCell · Sidebar del estudiante: minimizar (escritorio) y cajón (celular/tablet). */
(() => {
    const cuerpo = document.body;
    const barra = cuerpo.querySelector(':scope > .barra-estudiante');
    if (!barra) return;

    const boton = barra.querySelector('.boton-sidebar-toggle');
    const menu = cuerpo.querySelector(':scope > .sidebar-menu-boton');
    const fondo = cuerpo.querySelector(':scope > .sidebar-fondo');
    const enlaces = [...barra.querySelectorAll('.navegacion-estudiante a')];
    const botonSalir = barra.querySelector('.cuenta-estudiante button');
    const escritorio = window.matchMedia('(min-width: 1101px)');
    const clave = 'beatcell-barra-lateral-minimizada';
    let minimizada = false;

    try { minimizada = window.localStorage.getItem(clave) === 'true'; } catch (e) { /* sin almacenamiento */ }

    const pintar = () => {
        const mini = minimizada && escritorio.matches;
        cuerpo.classList.toggle('barra-lateral-minimizada', minimizada);

        if (boton) {
            const etiqueta = escritorio.matches
                ? (mini ? 'Expandir barra lateral' : 'Minimizar barra lateral')
                : 'Cerrar menú';
            boton.setAttribute('aria-label', etiqueta);
            boton.setAttribute('aria-expanded', String(escritorio.matches ? !mini : cuerpo.classList.contains('sidebar-abierto')));
            boton.title = etiqueta;
            const icono = boton.querySelector('span[aria-hidden="true"]');
            if (icono) icono.textContent = escritorio.matches && mini ? '›' : '‹';
        }

        enlaces.forEach((a) => {
            if (mini) a.title = a.textContent.trim(); else a.removeAttribute('title');
        });
        if (botonSalir) botonSalir.title = mini ? 'Cerrar sesión' : '';
    };

    const abrirMenu = (abrir) => {
        cuerpo.classList.toggle('sidebar-abierto', abrir);
        if (menu) menu.setAttribute('aria-expanded', String(abrir));
        pintar();
        if (abrir && boton) boton.focus({ preventScroll: true });
        if (!abrir && menu && !escritorio.matches) menu.focus({ preventScroll: true });
    };

    pintar();

    if (boton) {
        boton.addEventListener('click', () => {
            if (escritorio.matches) {
                minimizada = !minimizada;
                try { window.localStorage.setItem(clave, String(minimizada)); } catch (e) { /* ignorado */ }
                pintar();
            } else {
                abrirMenu(false);
            }
        });
    }

    if (menu) menu.addEventListener('click', () => abrirMenu(!cuerpo.classList.contains('sidebar-abierto')));
    if (fondo) fondo.addEventListener('click', () => abrirMenu(false));

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && cuerpo.classList.contains('sidebar-abierto')) abrirMenu(false);
    });

    const alCambiarTamano = () => {
        if (escritorio.matches) cuerpo.classList.remove('sidebar-abierto');
        pintar();
    };
    if (escritorio.addEventListener) escritorio.addEventListener('change', alCambiarTamano);
    else escritorio.addListener(alCambiarTamano);
})();
