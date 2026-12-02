/**
 * Ficha de Usuario HC (DOC-26, UHC-08).
 *
 * 1. «Sin documento»: el número de documento se oculta, se vacía y se deshabilita para que no viaje.
 *    El servidor ya lo dibuja oculto al volver con errores; esto solo lo mantiene al cambiar el tipo.
 * 2. Aviso de coincidencias (solo al crear): mientras se escribe, pregunta al servidor por POST
 *    (los datos personales nunca van en la URL) y pone el aviso en el contenedor. Si falla, calla:
 *    nunca bloquea crear.
 */

const CODIGO_SIN_DOCUMENTO = 'SD';
const CAMPOS = ['primer_nombre', 'primer_apellido', 'alias', 'tipo_documento', 'numero_documento', 'numero_ficha'];

function iniciarDocumento(form) {
    const tipo = form.querySelector('[name="tipo_documento"]');
    const bloque = form.querySelector('[data-numero-documento]');
    const numero = bloque?.querySelector('input');

    if (!tipo || !bloque || !numero) {
        return;
    }

    const aplicar = () => {
        const sin = tipo.value === CODIGO_SIN_DOCUMENTO;
        bloque.classList.toggle('hidden', sin);
        // Deshabilitado no viaja al servidor. No se vacía: si fue un clic equivocado y se vuelve
        // a otro tipo, el número escrito sigue ahí.
        numero.disabled = sin;
    };

    tipo.addEventListener('change', aplicar);
    aplicar();
}

// Corregir (UHC-13): la fecha de fallecimiento solo se muestra, y solo viaja, con «Fallecida».
function iniciarEstadoVital(form) {
    const estado = form.querySelector('[name="estado_vital"]');
    const bloque = form.querySelector('[data-fecha-fallecimiento]');
    const fecha = bloque?.querySelector('input');
    // La causa (DOC-26 v1.3) va en su propia fila; solo existe con el permiso de la caracterización.
    const causa = form.querySelector('[data-causa-fallecimiento]');

    if (!estado || !bloque || !fecha) {
        return;
    }

    const aplicar = () => {
        const fallecida = estado.value === 'fallecida';
        bloque.classList.toggle('hidden', !fallecida);
        causa?.classList.toggle('hidden', !fallecida);
        fecha.disabled = !fallecida;
    };

    estado.addEventListener('change', aplicar);
    aplicar();
}

function iniciarCoincidencias(form) {
    const url = form.dataset.coincidenciasUrl;
    const destino = form.querySelector('[data-coincidencias]');

    if (!url || !destino) {
        return;
    }

    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    let espera = null;
    let peticion = null;

    const valor = (nombre) => (form.elements[nombre]?.value ?? '').trim();

    const hayAlgoUtil = () => (valor('primer_nombre') !== '' && valor('primer_apellido') !== '')
        || valor('alias') !== ''
        || (valor('numero_documento') !== '' && valor('tipo_documento') !== CODIGO_SIN_DOCUMENTO)
        || valor('numero_ficha') !== '';

    const consultar = async () => {
        peticion?.abort();

        if (!hayAlgoUtil()) {
            destino.innerHTML = '';
            return;
        }

        const control = new AbortController();
        peticion = control;
        const datos = new FormData();
        // Con «Sin documento» el número oculto tampoco viaja en el aviso.
        const sinDocumento = valor('tipo_documento') === CODIGO_SIN_DOCUMENTO;
        CAMPOS.forEach((nombre) => datos.append(nombre, nombre === 'numero_documento' && sinDocumento ? '' : valor(nombre)));

        try {
            const respuesta = await fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token ?? '', Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                body: datos,
                signal: control.signal,
            });

            // Una redirección (sesión vencida, inicio de sesión) no es un aviso: no se pinta.
            if (respuesta.ok && !respuesta.redirected && peticion === control) {
                destino.innerHTML = await respuesta.text();
            }
        } catch {
            // 419, 429 o sin red: sin aviso, crear sigue funcionando.
        }
    };

    CAMPOS.forEach((nombre) => {
        form.elements[nombre]?.addEventListener('input', () => {
            clearTimeout(espera);
            espera = setTimeout(consultar, 400);
        });
        form.elements[nombre]?.addEventListener('change', () => {
            clearTimeout(espera);
            espera = setTimeout(consultar, 400);
        });
    });

    // Al volver con errores, el formulario ya trae datos: avisar sin esperar a que escriba.
    if (hayAlgoUtil()) {
        consultar();
    }
}

// Doble clic en «Guardar»: el segundo envío crearía otra ficha igual (con «Sin documento» no hay
// nada único que lo detenga). Si el navegador frena el envío por un campo inválido, no hay
// evento submit y el botón sigue activo.
function iniciarEnvioUnico(form) {
    form.addEventListener('submit', (evento) => {
        if (form.dataset.enviando === '1') {
            evento.preventDefault();
            return;
        }
        form.dataset.enviando = '1';
        form.querySelectorAll('button[type="submit"]').forEach((boton) => {
            boton.disabled = true;
            boton.setAttribute('aria-busy', 'true');
        });
    });

    // Al volver con «atrás», el navegador puede restaurar la página desde su caché con el botón apagado.
    window.addEventListener('pageshow', () => {
        delete form.dataset.enviando;
        form.querySelectorAll('button[type="submit"]').forEach((boton) => {
            boton.disabled = false;
            boton.removeAttribute('aria-busy');
        });
    });
}

/**
 * Visor de la foto (UHC-09): la miniatura y «Ver en grande» abren la foto en un modal.
 *    La imagen grande se pide solo al abrir la primera vez (cada vista queda en la auditoría).
 *    Se cierra con la ✕, con Esc o con un clic en el fondo oscuro.
 */
function iniciarVisorFoto(form) {
    const visor = form.querySelector('[data-foto-visor]');
    const grande = visor?.querySelector('[data-foto-grande]');

    if (!visor || !grande || typeof visor.showModal !== 'function') {
        return;
    }

    form.querySelectorAll('[data-foto-abrir]').forEach((boton) => {
        boton.addEventListener('click', () => {
            if (!grande.getAttribute('src')) {
                grande.src = grande.dataset.src;
            }
            visor.showModal();
        });
    });

    visor.querySelector('[data-foto-cerrar]')?.addEventListener('click', () => visor.close());

    // El clic en el fondo llega al propio <dialog>; un clic sobre la foto llega a sus hijos.
    visor.addEventListener('click', (evento) => {
        if (evento.target === visor) {
            visor.close();
        }
    });
}

document.querySelectorAll('[data-usuario-hc-form]').forEach((form) => {
    iniciarDocumento(form);
    iniciarEstadoVital(form);
    iniciarCoincidencias(form);
    iniciarEnvioUnico(form);
    iniciarVisorFoto(form);
});
