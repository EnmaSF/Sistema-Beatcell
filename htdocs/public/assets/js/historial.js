document.addEventListener('DOMContentLoaded', () => {
  const filtro = document.querySelector('[data-filtro-historial]');
  const filas = [...document.querySelectorAll('[data-fila-historial]')];
  const resumen = document.querySelector('[data-resumen-historial]');
  const sinResultados = document.querySelector('[data-sin-resultados]');

  if (!filtro || !filas.length) return;

  const normalizar = (valor) => valor
    .toLocaleLowerCase('es')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .trim();

  const filtrar = () => {
    const texto = normalizar(filtro.value);
    let visibles = 0;

    filas.forEach((fila) => {
      const mostrar = normalizar(fila.textContent).includes(texto);
      fila.hidden = !mostrar;
      if (mostrar) visibles++;
    });

    if (sinResultados) sinResultados.hidden = visibles > 0;
    if (resumen) {
      resumen.textContent = visibles === 1
        ? '1 resultado'
        : `${visibles} resultados`;
      resumen.hidden = texto === '';
    }
  };

  filtro.addEventListener('input', filtrar);
});
