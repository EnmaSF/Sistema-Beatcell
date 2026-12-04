document.addEventListener('submit', function (event) {
    const formulario = event.target;

    if (!(formulario instanceof HTMLFormElement)) {
        return;
    }

    const esCierreSesion = formulario.querySelector('input[name="csrf_logout"]');
    if (!esCierreSesion) {
        return;
    }

    if (!window.confirm('¿Deseas cerrar sesión?')) {
        event.preventDefault();
    }
});

(() => {
    const pagina = document.body;
    const reduceMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (!pagina.classList.contains('pagina-inicio') || reduceMovimiento) {
        return;
    }

    let x = window.innerWidth * 0.72;
    let y = window.innerHeight * 0.3;
    let destinoX = x;
    let destinoY = y;
    let velocidadX = 0;
    let velocidadY = 0;
    let frame = 0;

    const seguirLuz = () => {
        const aceleracionX = (destinoX - x) * 0.1;
        const aceleracionY = (destinoY - y) * 0.1;
        velocidadX = (velocidadX + aceleracionX) * 0.72;
        velocidadY = (velocidadY + aceleracionY) * 0.72;
        x += velocidadX;
        y += velocidadY;

        pagina.style.setProperty('--bc-pointer-x', `${x.toFixed(1)}px`);
        pagina.style.setProperty('--bc-pointer-y', `${y.toFixed(1)}px`);

        if (Math.abs(destinoX - x) < 0.25 && Math.abs(destinoY - y) < 0.25
            && Math.abs(velocidadX) < 0.04 && Math.abs(velocidadY) < 0.04) {
            x = destinoX;
            y = destinoY;
            pagina.style.setProperty('--bc-pointer-x', `${x.toFixed(1)}px`);
            pagina.style.setProperty('--bc-pointer-y', `${y.toFixed(1)}px`);
            frame = 0;
            return;
        }

        frame = window.requestAnimationFrame(seguirLuz);
    };

    const moverLuz = (evento) => {
        if (evento.pointerType === 'touch') {
            return;
        }

        destinoX = evento.clientX;
        destinoY = evento.clientY;

        if (!frame) {
            frame = window.requestAnimationFrame(seguirLuz);
        }
    };

    document.addEventListener('pointermove', moverLuz, { passive: true });
    document.addEventListener('pointerout', (evento) => {
        if (evento.relatedTarget !== null) {
            return;
        }

        destinoX = window.innerWidth * 0.72;
        destinoY = window.innerHeight * 0.3;

        if (!frame) {
            frame = window.requestAnimationFrame(seguirLuz);
        }
    }, { passive: true });

    pagina.querySelectorAll('.curso-destacado, .contador, .acceso').forEach((tarjeta) => {
        tarjeta.addEventListener('pointermove', (evento) => {
            if (evento.pointerType === 'touch') {
                return;
            }

            const limites = tarjeta.getBoundingClientRect();
            const mitadX = (evento.clientX - limites.left) / limites.width - 0.5;
            const mitadY = (evento.clientY - limites.top) / limites.height - 0.5;
            tarjeta.style.setProperty('--bc-inclinacion-x', `${(-mitadY * 5).toFixed(2)}deg`);
            tarjeta.style.setProperty('--bc-inclinacion-y', `${(mitadX * 6).toFixed(2)}deg`);
        }, { passive: true });

        tarjeta.addEventListener('pointerleave', () => {
            tarjeta.style.setProperty('--bc-inclinacion-x', '0deg');
            tarjeta.style.setProperty('--bc-inclinacion-y', '0deg');
        });
    });
})();