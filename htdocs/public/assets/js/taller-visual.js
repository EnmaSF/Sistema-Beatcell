(() => {
    const componentes = {
        dc: { titulo:'Conector DC Input 12V / 19V', etiqueta:'Serigrafía: REV A PSU-V1.2 / J1 · entrada de alimentación', funcion:'Recibe la energía de la fuente externa y la conduce a las etapas de protección y regulación.', prueba:'Con el procedimiento indicado por el instructor, comprobar continuidad del conector y medir la tensión de entrada con el multímetro en el rango correcto.', falla:'Conector flojo, pin central dañado, soldadura agrietada o pista interrumpida.' },
        mosfet: { titulo:'MOSFET de potencia', etiqueta:'Etapa de conmutación · Q1–Q4', funcion:'Actúa como interruptor electrónico para controlar el paso de energía hacia el circuito regulador.', prueba:'Con la placa desconectada, revisar visualmente el encapsulado y comprobar posibles cortos entre terminales siguiendo el procedimiento de taller.', falla:'Cortocircuito entre terminales, sobrecalentamiento o daño por exceso de corriente.' },
        banco: { titulo:'Banco de capacitores', etiqueta:'Filtrado y estabilización · C1–C8', funcion:'Reduce el rizado de tensión y ayuda a mantener estable la alimentación del circuito.', prueba:'Con el equipo desconectado y los capacitores descargados de forma segura, revisar abultamientos, fugas y capacitancia si se cuenta con el instrumento adecuado.', falla:'Capacitor hinchado, fuga de electrolito, pérdida de capacitancia o aumento de ESR.' },
        bobinas: { titulo:'Bobinas de potencia', etiqueta:'Etapa inductiva · L1–L2', funcion:'Almacenan energía magnética durante la conmutación y ayudan a convertir la tensión a un nivel regulado.', prueba:'Inspeccionar la bobina y sus soldaduras. Con la placa desconectada, comprobar continuidad del devanado según las indicaciones del instructor.', falla:'Devanado abierto, soldadura rota o calentamiento por una sobrecarga.' },
        pwm: { titulo:'Controlador PWM', etiqueta:'Control de conmutación · IC1', funcion:'Genera la señal que regula la conmutación de los MOSFET para mantener la salida en el nivel requerido.', prueba:'Revisar alimentación, soldaduras y señales de control con el instrumental y el esquema adecuados. No medir el circuito energizado sin supervisión.', falla:'Falta de alimentación del integrado, daño del controlador o ausencia de señal de conmutación.' }
    };
    const retos = [
        { pregunta:'La placa no enciende. ¿Qué revisarías primero para comprobar si recibe alimentación?', correcta:'dc', opciones:[['dc','Conector DC'],['pwm','Controlador PWM'],['bobinas','Bobinas de potencia']], explicacion:'Correcto: primero se verifica la entrada de alimentación y el estado del conector.' },
        { pregunta:'El circuito presenta una tensión inestable y mucho rizado. ¿Qué componente revisarías?', correcta:'banco', opciones:[['mosfet','MOSFET de potencia'],['banco','Banco de capacitores'],['dc','Conector DC']], explicacion:'Correcto: los capacitores ayudan a filtrar el rizado y estabilizar la tensión.' },
        { pregunta:'La etapa de potencia se sobrecalienta y se sospecha un corto en la conmutación. ¿Qué componente revisarías?', correcta:'mosfet', opciones:[['bobinas','Bobinas de potencia'],['mosfet','MOSFET de potencia'],['pwm','Controlador PWM']], explicacion:'Correcto: los MOSFET forman parte de la etapa de conmutación; revisa posibles cortos con la placa desconectada.' },
        { pregunta:'No se observa señal de control para la conmutación. ¿Qué componente revisarías?', correcta:'pwm', opciones:[['pwm','Controlador PWM'],['banco','Banco de capacitores'],['dc','Conector DC']], explicacion:'Correcto: el controlador PWM genera la señal que gobierna la conmutación.' },
        { pregunta:'La salida no se regula correctamente y se sospecha un problema en el elemento inductivo. ¿Qué revisarías?', correcta:'bobinas', opciones:[['dc','Conector DC'],['bobinas','Bobinas de potencia'],['banco','Banco de capacitores']], explicacion:'Correcto: las bobinas participan en la transferencia y regulación de energía del convertidor.' }
    ];
    const $ = (selector) => document.querySelector(selector);
    const botonesPunto = [...document.querySelectorAll('.pcb-punto')];
    const botonesTab = [...document.querySelectorAll('.pcb-tab')];
    const botonesModo = [...document.querySelectorAll('[data-mode]')];
    const panelReto = $('.modo-reto');
    let modo = 'explorar';
    let retoActual = 0;
    let respondido = false;

    function seleccionar(id) {
        const item = componentes[id];
        if (!item) return;
        botonesPunto.forEach(b => b.classList.toggle('seleccionado', b.dataset.component === id));
        botonesTab.forEach(b => b.classList.toggle('activo', b.dataset.component === id));
        $('[data-title]').textContent = item.titulo;
        $('[data-label]').textContent = item.etiqueta;
        $('[data-function]').textContent = item.funcion;
        $('[data-test]').textContent = item.prueba;
        $('[data-failure]').textContent = item.falla;
        if (modo === 'explorar') $('[data-hint]').textContent = 'Componente seleccionado: ' + item.titulo;
    }

    function mostrarReto() {
        const reto = retos[retoActual % retos.length];
        respondido = false;
        $('[data-challenge]').textContent = reto.pregunta;
        $('[data-feedback]').textContent = '';
        $('[data-next]').classList.remove('visible');
        const opciones = $('[data-options]');
        opciones.replaceChildren();
        reto.opciones.forEach(([id, texto]) => {
            const boton = document.createElement('button');
            boton.type = 'button'; boton.className = 'reto-opcion'; boton.textContent = texto;
            boton.addEventListener('click', () => {
                if (respondido) return;
                respondido = true;
                const acierto = id === reto.correcta;
                boton.classList.add(acierto ? 'correcta' : 'incorrecta');
                $('[data-feedback]').textContent = acierto ? reto.explicacion : 'No es ese componente. Revisa la función de cada pieza e inténtalo con este caso en mente.';
                opciones.querySelectorAll('button').forEach(op => { op.disabled = true; if (op.textContent === componentes[reto.correcta] && false) op.classList.add('correcta'); });
                if (!acierto) {
                    opciones.querySelectorAll('button').forEach(op => {
                        const opcion = reto.opciones.find(([key, label]) => label === op.textContent);
                        if (opcion && opcion[0] === reto.correcta) op.classList.add('correcta');
                    });
                }
                seleccionar(reto.correcta);
                $('[data-next]').classList.add('visible');
            });
            opciones.appendChild(boton);
        });
    }

    botonesPunto.forEach(b => b.addEventListener('click', () => {
        if (modo === 'diagnostico') {
            const reto = retos[retoActual % retos.length];
            if (respondido) return;
            const acierto = b.dataset.component === reto.correcta;
            if (acierto) {
                respondido = true;
                $('[data-feedback]').textContent = reto.explicacion;
                $('[data-next]').classList.add('visible');
                seleccionar(reto.correcta);
            } else {
                $('[data-feedback]').textContent = 'Todavía no. Lee el caso y selecciona el componente que revisarías primero.';
            }
        } else seleccionar(b.dataset.component);
    }));
    botonesTab.forEach(b => b.addEventListener('click', () => seleccionar(b.dataset.component)));
    botonesModo.forEach(b => b.addEventListener('click', () => {
        modo = b.dataset.mode;
        botonesModo.forEach(op => { const activo = op === b; op.classList.toggle('activo', activo); op.setAttribute('aria-pressed', String(activo)); });
        panelReto.hidden = modo !== 'diagnostico';
        $('[data-hint]').textContent = modo === 'diagnostico' ? 'Resuelve el caso seleccionando un punto en la placa o una opción' : 'Selecciona un punto interactivo';
        if (modo === 'diagnostico') mostrarReto(); else $('[data-feedback]').textContent = '';
    }));
    $('[data-next]').addEventListener('click', () => { retoActual++; mostrarReto(); });
})();
