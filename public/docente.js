// Área del docente: búsqueda/orden de tablas, ventana de mensaje y comentario al rechazar.
(function () {
    var tabla = document.getElementById('tabla-ordenable');
    if (tabla) {
        var cuerpo = tabla.tBodies[0], filas = Array.prototype.slice.call(cuerpo.rows);
        var buscar = document.getElementById('buscar-tabla'), orden = document.getElementById('orden-tabla'), vacio = document.getElementById('vacio-tabla');
        var textoVacio = vacio ? vacio.textContent : '';
        var original = filas.slice();
        function pintar() {
            var q = (buscar.value || '').trim().toLowerCase(), m = orden.value;
            var lista = original.slice();
            if (m === 'az' || m === 'za') {
                lista.sort(function (a, b) { var r = a.dataset.clave.localeCompare(b.dataset.clave, 'es'); return m === 'za' ? -r : r; });
            } else if (m === 'nuevo') {
                lista.sort(function (a, b) { return b.dataset.num.localeCompare(a.dataset.num, 'es', { numeric: true }); });
            }
            var visibles = 0, porMateria = m.indexOf('m:') === 0 ? m.slice(2) : null;
            lista.forEach(function (f) {
                var ok = (!q || f.dataset.texto.indexOf(q) !== -1) && (porMateria === null || (f.dataset.materia || '') === porMateria);
                f.hidden = !ok; if (ok) visibles++;
                cuerpo.appendChild(f);
            });
            if (vacio) { vacio.hidden = visibles > 0; vacio.textContent = filas.length ? 'Sin resultados para tu búsqueda.' : textoVacio; }
        }
        buscar.addEventListener('input', pintar);
        orden.addEventListener('change', pintar);
    }

    var dlg = document.getElementById('dlg-mensaje');
    if (dlg && dlg.showModal) {
        document.querySelectorAll('.js-mensaje').forEach(function (b) {
            b.addEventListener('click', function () {
                document.getElementById('m-para').value = b.dataset.para;
                document.getElementById('m-nombre').textContent = 'Para: ' + b.dataset.nombre + ' (' + b.dataset.para + ')';
                document.getElementById('m-cuerpo').value = b.dataset.texto;
                dlg.showModal();
            });
        });
        document.getElementById('m-cancelar').addEventListener('click', function () { dlg.close(); });
    }

    var caja = document.getElementById('caja-comentario'), rech = document.getElementById('btn-rechazar');
    if (caja && rech) {
        var area = caja.querySelector('textarea');
        if (!area.value) caja.hidden = true;
        rech.addEventListener('click', function (e) {
            if (caja.hidden || area.value.trim().length < 5) {
                e.preventDefault(); caja.hidden = false; area.focus();
            }
        });
    }
})();
