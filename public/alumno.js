// Área del alumno: búsqueda y orden del historial, autollenado del docente.
(function () {
    var tabla = document.getElementById('tabla-historial');
    if (tabla) {
        var cuerpo = tabla.tBodies[0];
        var filas = Array.prototype.slice.call(cuerpo.rows);
        var buscar = document.getElementById('buscar');
        var orden = document.getElementById('orden');
        var vacio = document.getElementById('vacio-historial');

        function pintar() {
            var q = (buscar.value || '').trim().toLowerCase();
            var modo = orden.value;
            filas.sort(function (a, b) {
                if (modo === 'materia') return a.dataset.materia.localeCompare(b.dataset.materia, 'es');
                var ka = a.dataset.fecha + ' ' + a.dataset.hora, kb = b.dataset.fecha + ' ' + b.dataset.hora;
                return modo === 'viejo' ? (ka < kb ? -1 : ka > kb ? 1 : 0) : (ka < kb ? 1 : ka > kb ? -1 : 0);
            });
            var visibles = 0;
            filas.forEach(function (f) {
                var ok = !q || f.dataset.texto.indexOf(q) !== -1;
                f.hidden = !ok;
                if (ok) visibles++;
                cuerpo.appendChild(f);
            });
            if (vacio) {
                vacio.hidden = visibles > 0;
                vacio.textContent = filas.length ? 'Sin resultados para tu búsqueda.' : 'Aún no hay sesiones registradas.';
            }
        }
        buscar.addEventListener('input', pintar);
        orden.addEventListener('change', pintar);
    }

    var materia = document.getElementById('f-materia');
    var docente = document.getElementById('f-docente');
    if (materia && docente) {
        materia.addEventListener('change', function () {
            var op = materia.options[materia.selectedIndex];
            docente.value = op ? (op.getAttribute('data-docente') || '') : '';
        });
    }
})();
