document.addEventListener('click', function (e) {
    var boton = e.target.closest('[data-ruta-accion]');
    if (!boton) return;

    var contenedor = boton.closest('.ruta-detalle');
    if (!contenedor) return;

    var abrir = boton.getAttribute('data-ruta-accion') === 'abrir';
    contenedor.querySelectorAll('details.ruta-colapsable').forEach(function (d) {
        d.open = abrir;
    });
});
