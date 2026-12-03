{{-- Al escribir la cédula (o salir del campo) se muestra el nombre; el servidor revalida al guardar. --}}
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const bloque = document.querySelector('[data-asignado]');
        const entrada = bloque.querySelector('input');
        const texto = bloque.querySelector('[data-asignado-nombre]');

        const buscar = async () => {
            const cedula = entrada.value.replace(/[^0-9A-Za-z]/g, '');
            texto.textContent = cedula === '' ? '' : 'Buscando…';
            if (cedula === '') { return; }

            try {
                const respuesta = await fetch(bloque.dataset.consulta, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': bloque.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ cedula }),
                });
                const datos = respuesta.ok ? await respuesta.json() : null;
                texto.textContent = datos === null ? 'No pudimos buscarla. Vuelve a intentarlo.'
                    : (datos.nombre ?? 'No hay una persona de campo activa de este componente con esa cédula.');
                // CCTV-15: su nodo, solo si «Nodo que atiende» está vacío y el nodo está en la lista.
                const nodo = document.getElementById('nodo_id');
                if (datos?.nodo && nodo.value === '' && [...nodo.options].some(o => o.value === String(datos.nodo.id))) {
                    nodo.value = String(datos.nodo.id);
                }
            } catch {
                texto.textContent = 'No pudimos buscarla. Revisa la conexión.';
            }
        };

        entrada.addEventListener('change', buscar);
        if (entrada.value !== '' && texto.textContent.trim() === '') { buscar(); }
    });
</script>
