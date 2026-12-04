/* Mensajes compartidos: conserva la tipografia y el comportamiento de los formularios. */
(() => {
  const area = document.createElement('div');
  area.className = 'bc-toast-area';
  area.setAttribute('aria-live', 'polite');
  document.body.appendChild(area);

  function aviso(texto, tipo = 'info') {
    const item = document.createElement('div');
    item.className = 'bc-toast' + (tipo === 'error' ? ' bc-toast--error' : tipo === 'success' ? ' bc-toast--success' : '');
    item.setAttribute('role', tipo === 'error' ? 'alert' : 'status');
    item.textContent = texto;
    area.appendChild(item);
    setTimeout(() => item.remove(), 4500);
  }

  window.alert = (texto) => aviso(String(texto), 'error');

  const dialog = document.createElement('dialog');
  dialog.className = 'bc-dialog';
  dialog.innerHTML = '<div class="bc-dialog__body"><div class="bc-dialog__icon" aria-hidden="true">?</div><h2 id="bc-dialog-title">Confirmar acción</h2><p id="bc-dialog-text"></p><div class="bc-dialog__actions"><button type="button" class="bc-dialog__cancel">Cancelar</button><button type="button" class="bc-dialog__ok">Continuar</button></div></div>';
  document.body.appendChild(dialog);

  let resolver = null;

  const cerrar = valor => {
    if (!dialog.open) return;
    dialog.close();
    if (resolver) {
      resolver(valor);
      resolver = null;
    }
  };

  dialog.querySelector('.bc-dialog__cancel').addEventListener('click', () => cerrar(false));
  dialog.querySelector('.bc-dialog__ok').addEventListener('click', () => cerrar(true));
  dialog.addEventListener('cancel', e => {
    e.preventDefault();
    cerrar(false);
  });

  function confirmar(texto) {
    document.getElementById('bc-dialog-text').textContent = texto;
    dialog.showModal();
    return new Promise(resolve => resolver = resolve);
  }

  const permitidos = new WeakSet();

  document.addEventListener('submit', async e => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || permitidos.has(form)) return;

    const mensaje = form.dataset.confirmar || '';
    if (!mensaje) return;

    e.preventDefault();
    const boton = e.submitter;
    if (await confirmar(mensaje)) {
      permitidos.add(form);
      form.requestSubmit(boton || undefined);
      permitidos.delete(form);
    }
  }, true);
})();
