document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('form[data-confirmar]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      const mensaje = form.dataset.confirmar || '¿Deseas continuar?';
      if (!window.confirm(mensaje)) event.preventDefault();
    });
  });

  const buscar = document.querySelector('#buscar-actividad');
  const tipo = document.querySelector('#filtrar-tipo');
  const estado = document.querySelector('#filtrar-estado');
  const tarjetas = [...document.querySelectorAll('[data-actividad]')];
  const resumen = document.querySelector('#resultado-filtro');
  const limpiar = document.querySelector('#limpiar-filtros');
  const sinResultados = document.querySelector('#sin-resultados-actividades');

  if (!buscar || !tipo || !estado || !tarjetas.length) return;

  const normalizar = (valor) => valor
    .toLocaleLowerCase('es')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .trim();

  const filtrar = () => {
    const texto = normalizar(buscar.value);
    const tipoElegido = normalizar(tipo.value);
    const estadoElegido = estado.value;
    let visibles = 0;

    tarjetas.forEach((tarjeta) => {
      const coincideTexto = normalizar(
        `${tarjeta.dataset.titulo || ''} ${tarjeta.dataset.descripcion || ''} ${tarjeta.dataset.curso || ''}`
      ).includes(texto);
      const coincideTipo = !tipoElegido || normalizar(tarjeta.dataset.tipo || '') === tipoElegido;
      const coincideEstado = !estadoElegido || tarjeta.dataset.estado === estadoElegido;
      const mostrar = coincideTexto && coincideTipo && coincideEstado;

      tarjeta.hidden = !mostrar;
      if (mostrar) visibles++;
    });

    if (resumen) {
      resumen.textContent = visibles === 1
        ? '1 actividad'
        : `${visibles} actividades`;
      resumen.hidden = false;
    }

    if (sinResultados) sinResultados.hidden = visibles > 0;
    if (limpiar) limpiar.disabled = texto === '' && !tipoElegido && !estadoElegido;
  };

  [buscar, tipo, estado].forEach((control) => {
    control.addEventListener(control === buscar ? 'input' : 'change', filtrar);
  });

  limpiar?.addEventListener('click', () => {
    buscar.value = '';
    tipo.value = '';
    estado.value = '';
    buscar.focus();
    filtrar();
  });

  filtrar();
});
