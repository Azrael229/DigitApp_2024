(function () {
    'use strict';

    // Presenta coincidencias en un diálogo y devuelve la decisión del usuario.
    async function confirmarDuplicados(configuracion, coincidencias) {
        const contenido = document.createElement('div');
        const explicacion = document.createElement('p');
        explicacion.textContent = 'Revisa las coincidencias antes de guardar otro registro.';
        contenido.append(explicacion);
        const lista = document.createElement('ul');
        lista.className = 'text-start';
        coincidencias.forEach(function (item) {
            const fila = document.createElement('li');
            const enlace = document.createElement('a');
            const url = new URL(item.url, location.href);
            enlace.href = url.origin === location.origin ? url.href : '#';
            enlace.className = 'entity-link';
            enlace.textContent = item.titulo || 'Registro existente';
            fila.append(enlace, document.createTextNode(' — ' + (item.detalle || '') + ' (' + (item.motivos || []).join(', ') + ')'));
            lista.append(fila);
        });
        contenido.append(lista);
        return DigitAppFeedback.confirmContent(configuracion.titulo, contenido, 'Continuar y guardar', 'Cancelar y revisar');
    }

    // Intercepta el guardado una sola vez y permite continuar expresamente despuÃ©s del aviso.
    function protegerFormulario(configuracion) {
        var formulario = configuracion.formulario;
        var continuarConfirmado = false;
        formulario.addEventListener('submit', function (evento) {
            if (evento.defaultPrevented) {
                configuracion.boton.disabled = false;
                return;
            }
            if (continuarConfirmado) {
                continuarConfirmado = false;
                return;
            }
            if (!formulario.checkValidity()) return;
            evento.preventDefault();
            configuracion.boton.disabled = true;
            fetch(configuracion.crearUrl())
                .then(function (respuesta) {
                    if (!respuesta.ok) throw new Error('No fue posible revisar posibles duplicados.');
                    return respuesta.json();
                })
                .then(function (datos) {
                    var coincidencias = datos.coincidencias || [];
                    if (!coincidencias.length) {
                        continuarConfirmado = true;
                        formulario.requestSubmit();
                        return;
                    }
                    configuracion.boton.disabled = false;
                    confirmarDuplicados(configuracion, coincidencias).then(function (confirmado) {
                        if (!confirmado) return;
                        continuarConfirmado = true;
                        formulario.requestSubmit();
                    });
                })
                .catch(function (error) {
                    configuracion.boton.disabled = false;
                    configuracion.mostrarError(error.message);
                });
        });
    }

    window.DigitAppDuplicateWarning = {protegerFormulario: protegerFormulario};
}());
