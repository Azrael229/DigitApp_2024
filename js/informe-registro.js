// Gestiona el registro persistente del informe usando el formulario metrológico existente.
const registroInforme = (() => {
    const form = document.getElementById('form_informe');
    const orden = document.getElementById('informe-orden');
    const equipo = document.getElementById('informe-equipo-orden');
    const estado = document.getElementById('estado-registro-informe');
    const guardar = document.getElementById('informe-guardar');
    const enviar = document.getElementById('informe-enviar');
    const aprobar = document.getElementById('informe-aprobar');
    const editarAprobado = document.getElementById('informe-editar-aprobado');
    const api = '../backend/informes_metrologicos/api.php';
    let actual = null;
    let equipos = [];
    let ocupado = false;
    let cambiosPendientes = false;
    let modoEdicionAprobada = false;
    let tokenEdicionAprobada = '';
    let firmaMaestros = '';
    const esAdministrador = form.dataset.rol === 'administrador';
    let soloConsulta = new URL(window.location.href).searchParams.get('modo') === 'consulta';
    const authModalElement = document.getElementById('informe-admin-auth-modal');
    let authModal = null;
    const authForm = document.getElementById('informe-admin-auth-form');
    const authPassword = document.getElementById('informe-admin-password');
    const authError = document.getElementById('informe-admin-auth-error');
    const authSubmit = document.getElementById('informe-admin-auth-submit');

    // Envía solicitudes del módulo con la protección de sesión compartida.
    async function solicitar(action, campos = null) {
        const datos = campos ? new URLSearchParams({ ...campos, action, csrf: form.dataset.csrf }) : null;
        const consulta = new URL(api, window.location.href);
        consulta.searchParams.set('action', action);
        const respuesta = await fetch(datos ? api : consulta, datos ? { method: 'POST', body: datos } : {});
        const json = await respuesta.json();
        if (!respuesta.ok) throw new Error(json.error || 'No fue posible consultar el informe.');
        return json;
    }

    // Muestra valores de lectura junto a los controles originales sin alterar el formulario.
    function presentarConsulta(activa) {
        form.classList.toggle('informe-modo-consulta', activa);
        form.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), select, textarea').forEach(control => {
            let texto = control.nextElementSibling;
            if (!texto?.classList.contains('informe-valor-consulta')) {
                texto = document.createElement('span');
                texto.className = 'informe-valor-consulta';
                control.insertAdjacentElement('afterend', texto);
            }
            const valor = control.tagName === 'SELECT' ? control.selectedOptions[0]?.textContent : control.value;
            texto.textContent = valor?.trim() || '—';
        });
    }

    // Presenta el estado y limita las acciones cuando el informe está aprobado.
    function mostrarEstado() {
        const aprobado = actual?.estado === 'aprobado';
        const pendiente = actual?.estado === 'pendiente_aprobacion';
        const bloqueado = (aprobado || soloConsulta) && !modoEdicionAprobada;
        estado.textContent = actual ? (aprobado ? (modoEdicionAprobada ? 'Aprobado · edición administrativa' : 'Aprobado') : pendiente ? 'Pendiente de aprobación' : 'En edición') : 'Nuevo informe';
        estado.className = `badge app-page-header-status ${aprobado ? 'text-bg-success' : pendiente ? 'text-bg-warning' : 'text-bg-secondary'}`;
        orden.disabled = Boolean(actual);
        equipo.disabled = Boolean(actual) || !orden.value;
        selectEmpresa.disabled = true;
        selectEquipo.disabled = true;
        selectDireccion.disabled = bloqueado || !selectDireccion.value;
        form.querySelectorAll('input, select, textarea, button').forEach((control) => {
            if (control.matches('#informe-aprobar, #informe-guardar, #informe-enviar, #informe-editar-aprobado, #informe-imprimir-registro, #informe-ver-pdf, #informe-enviar-documento')) return;
            if (bloqueado && !control.disabled) { control.disabled = true; control.dataset.bloqueadoRegistro = '1'; }
            else if (!bloqueado && control.dataset.bloqueadoRegistro) { control.disabled = false; delete control.dataset.bloqueadoRegistro; }
        });
        presentarConsulta(bloqueado);
        if (aprobado) {
            selectContacto.disabled = true;
            selectDireccion.disabled = true;
        }
        guardar.hidden = bloqueado;
        enviar.hidden = !actual || !soloConsulta || aprobado || modoEdicionAprobada;
        enviar.disabled = pendiente;
        // La aprobación sigue reservada a administradores e informes pendientes.
        if (aprobar) {
            aprobar.hidden = !actual || !bloqueado || aprobado || modoEdicionAprobada;
            aprobar.disabled = !pendiente;
            aprobar.title = pendiente ? '' : 'Envía primero el informe para aprobación.';
        }
        const editarConsulta = document.getElementById('informe-editar-consulta');
        editarConsulta.hidden = !actual || aprobado || !soloConsulta;
        if (editarAprobado) editarAprobado.hidden = !actual || !aprobado || !esAdministrador || modoEdicionAprobada;
        // La consulta permite ver el PDF sin habilitar el envío por correo.
        for (const id of ['informe-ver-pdf']) {
            const boton = document.getElementById(id);
            boton.hidden = !actual || !bloqueado || modoEdicionAprobada;
            boton.disabled = false;
            boton.dataset.documentoId = actual?.id || '';
        }
        if (actual) {
            editarConsulta.href = `informe.php?id=${encodeURIComponent(actual.id)}`;
        }
    }

    // Confirma el guardado en consulta sin abandonar el informe.
    async function mostrarConfirmacionGuardado(ordenId, mensaje) {
        await DigitAppFeedback.saved(mensaje);
    }

    // Abre el diálogo para solicitar la contraseña del administrador.
    async function iniciarEdicionAprobada() {
        if (!authModalElement || !window.bootstrap || !actual) {
            estado.textContent = 'No fue posible abrir la autorización de edición.';
            return;
        }
        authModal ||= bootstrap.Modal.getOrCreateInstance(authModalElement);
        authPassword.value = '';
        authPassword.classList.remove('is-invalid');
        authError.textContent = '';
        authModal.show();
        authPassword.focus();
    }

    // Valida la contraseña en el servidor y obtiene una autorización temporal de un solo uso.
    async function autorizarEdicionAprobada(event) {
        event.preventDefault();
        if (ocupado || !actual || !authPassword.value) return;
        ocupado = true;
        authSubmit.disabled = true;
        try {
            const respuesta = await solicitar('authorize_edit', {
                id: actual.id, version: actual.version, admin_password: authPassword.value,
            });
            tokenEdicionAprobada = respuesta.token;
            modoEdicionAprobada = true;
            cambiosPendientes = false;
            authModal.hide();
            mostrarEstado();
        } catch (error) {
            authError.textContent = error.message;
            authPassword.classList.add('is-invalid');
        } finally {
            authPassword.value = '';
            authSubmit.disabled = false;
            ocupado = false;
        }
    }

    // Filtra los equipos disponibles según la orden seleccionada.
    function cargarEquipos() {
        equipo.replaceChildren(new Option('Seleccionar equipo', ''));
        equipos.filter((item) => String(item.orden_servicio_id) === orden.value).forEach((item) => {
            const opcion = new Option([item.descripcion, item.marca, item.modelo, item.identificacion].filter(Boolean).join(' · '), item.id);
            if (item.informe_id && String(actual?.id || '') !== String(item.informe_id)) opcion.disabled = true;
            equipo.add(opcion);
        });
        equipo.disabled = !orden.value || Boolean(actual);
    }

    // Carga empresa y equipo maestros de la orden antes de capturar las mediciones.
    async function seleccionarOrigen() {
        const item = equipos.find((registro) => String(registro.id) === equipo.value);
        const option = orden.options[orden.selectedIndex];
        if (!item || !option?.dataset.empresa) return;
        selectEmpresa.value = option.dataset.empresa;
        if (window.jQuery && jQuery.fn.select2) jQuery(selectEmpresa).trigger('change.select2');
        await seleccionarEmpresa();
        const ficha = equiposEmpresa.find((registro) => String(registro.id) === String(item.empresa_equipo_id));
        const direccionOrden = option.dataset.direccion || ficha?.direccion_id;
        const contactoOrden = option.dataset.contacto;
        if (direccionOrden && [...selectDireccion.options].some((opcion) => opcion.value === String(direccionOrden))) {
            selectDireccion.value = String(direccionOrden);
            inputDireccionIdInforme.value = selectDireccion.value;
            cargarEquiposDireccion();
        }
        if (contactoOrden && [...selectContacto.options].some((opcion) => opcion.value === String(contactoOrden))) {
            selectContacto.value = String(contactoOrden);
            actualizarContactoSeleccionado();
        }
        if (!selectEquipo.querySelector(`option[value="${Number(item.empresa_equipo_id)}"]`)) {
            selectEquipo.add(new Option(etiquetaEquipo(ficha || item), item.empresa_equipo_id));
        }
        selectEquipo.value = String(item.empresa_equipo_id);
        cargarEquipoSeleccionado();
    }

    // Recupera un informe guardado y repone sus campos de captura y resultados.
    async function abrir(id) {
        const respuesta = await fetch(`${api}?action=get&id=${encodeURIComponent(id)}`);
        const json = await respuesta.json();
        if (!respuesta.ok) throw new Error(json.error || 'No fue posible abrir el informe.');
        const { report } = json;
        actual = report;
        cambiosPendientes = false;
        form.dataset.registro = String(report.id);
        orden.value = String(report.orden_servicio_id);
        cargarEquipos();
        equipo.value = String(report.orden_servicio_equipo_id);
        await seleccionarOrigen();
        const maestros = report.maestros;
        firmaMaestros = JSON.stringify(maestros || null);
        // La consulta usa la ficha vigente hasta aprobar y la fotografía después.
        if (maestros?.empresa) {
            const nombre = [maestros.empresa.razon_social || maestros.empresa.empresa, maestros.empresa.regimen_capital].filter(Boolean).join(' ');
            inputEmpresa.value = nombre;
            if (selectEmpresa.selectedOptions[0]) selectEmpresa.selectedOptions[0].textContent = nombre;
        }
        const fichaGuardada = maestros?.equipo || report.datos_informe.equipo;
        if (fichaGuardada) {
            decimalesInstrumento = Math.max(...[fichaGuardada.capacidad_maxima, fichaGuardada.division_real, fichaGuardada.division_verificacion].map(decimalesDatoEquipo));
            inputDescripcion.value = fichaGuardada.descripcion || '';
            inputMarca.value = fichaGuardada.marca || '';
            inputModelo.value = fichaGuardada.modelo || '';
            inputIdentificacion.value = fichaGuardada.identificacion || '';
            inputSerie.value = fichaGuardada.numero_serie || '';
            inputUbicacion.value = fichaGuardada.ubicacion || '';
            inputUnidad.value = fichaGuardada.unidad || '';
            inputMax.value = normalizarDecimalEquipo(fichaGuardada.capacidad_maxima);
            inputD.value = normalizarDecimalEquipo(fichaGuardada.division_real);
            inputE.value = normalizarDecimalEquipo(fichaGuardada.division_verificacion);
            document.querySelectorAll('.unidad-instrumento').forEach((control) => { control.checked = control.value === inputUnidad.value; });
        }
        const contacto = String(report.datos_informe.contacto_id || '');
        const direccion = String(report.datos_informe.direccion_id || '');
        if (maestros?.direccion && direccion) {
            if (![...selectDireccion.options].some(option => option.value === direccion)) {
                const option = new Option(formatearDireccionInforme(maestros.direccion), direccion);
                option.dataset.id = direccion;
                selectDireccion.add(option);
            } else {
                selectDireccion.querySelector(`option[value="${Number(direccion)}"]`).textContent = formatearDireccionInforme(maestros.direccion);
            }
        }
        if (direccion && [...selectDireccion.options].some((option) => option.value === direccion)) {
            selectDireccion.value = direccion;
            inputDireccionIdInforme.value = direccion;
        }
        if (maestros?.contacto && contacto && ![...selectContacto.options].some(option => option.value === contacto)) {
            const option = new Option(maestros.contacto.nombre || 'Contacto', contacto);
            option.dataset.nombre = maestros.contacto.nombre || '';
            option.dataset.correo = maestros.contacto.correo || '';
            selectContacto.add(option);
        }
        if (contacto && [...selectContacto.options].some((option) => option.value === contacto)) selectContacto.value = contacto;
        actualizarContactoSeleccionado();
        if (maestros?.contacto) {
            inputContacto.value = maestros.contacto.nombre || '';
            inputCorreo.value = maestros.contacto.correo || '';
            const option = selectContacto.selectedOptions[0];
            if (option) {
                option.textContent = maestros.contacto.nombre || 'Contacto';
                option.dataset.nombre = maestros.contacto.nombre || '';
                option.dataset.correo = maestros.contacto.correo || '';
            }
        }
        inputFecha.value = report.fecha_informe;
        inputFolio.value = report.folio || '';
        document.getElementById('informe-header-folio').textContent = report.folio || '';
        const datosVista = {...report.datos_informe};
        // Los informes antiguos ya usaban el índice cero para su lectura inicial.
        for (const fase of ['inicial', 'final']) {
            const prefijo = fase + '_exactitud';
            const tarjeta = document.querySelector(`[data-prueba="${prefijo}"]`);
            tarjeta.dataset.sinCeroHistorico = datosVista[prefijo + '_indicacion_0'] ? '' : '1';
            if (datosVista[prefijo + '_puntos'] || !datosVista[prefijo + '_carga_0']) continue;
            datosVista[prefijo + '_puntos'] = '5';
        }
        Object.entries(datosVista).forEach(([name, value]) => {
            const control = form.elements.namedItem(name);
            if (!control || typeof value !== 'string') return;
            if (control.type === 'checkbox') control.checked = value === '1';
            else if (control.matches('[id$="_exactitud_carga_0"]')) control.value = '0';
            else control.value = control.matches('[data-medida-bascula]') ? DigitAppMeasure.format(value) : value;
        });
        document.querySelectorAll('[data-prueba$="_exactitud"]').forEach(actualizarPuntosExactitud);
        document.querySelectorAll('.prueba-no-aplica').forEach((control) => actualizarNoAplica(control.closest('.prueba-card')));
        actualizarParametros();
        evaluarInspeccion(false);
        evaluarTodasLasPruebas(false);
        mostrarEstado();
        // Recupera automáticamente el archivo si una aprobación anterior no pudo archivarlo.
        if (report.estado === 'aprobado' && !report.pdf_archivado && esAdministrador) {
            try {
                await solicitar('archivar_pdf', {id: report.id});
                report.pdf_archivado = true;
            } catch (error) {
                DigitAppFeedback.message('El informe está aprobado, pero no se pudo archivar el PDF. ' + error.message, 'warning');
            }
        }
    }

    // Actualiza solo los datos maestros visibles sin borrar mediciones sin guardar.
    async function actualizarMaestros() {
        if (!actual || actual.estado === 'aprobado' || ocupado) return;
        const id = actual.id;
        const respuesta = await fetch(`${api}?action=get&id=${encodeURIComponent(id)}`, { cache: 'no-store' });
        const json = await respuesta.json();
        if (!respuesta.ok || actual?.id !== id || ocupado) return;
        const report = json.report;
        if (report.estado === 'aprobado') {
            await abrir(id);
            soloConsulta = true;
            mostrarEstado();
            return;
        }
        const maestros = report.maestros;
        if (!maestros) return;
        const firma = JSON.stringify(maestros);
        if (firma === firmaMaestros) return;
        firmaMaestros = firma;
        const nombre = [maestros.empresa.razon_social || maestros.empresa.empresa, maestros.empresa.regimen_capital].filter(Boolean).join(' ');
        inputEmpresa.value = nombre;
        if (selectEmpresa.selectedOptions[0]) selectEmpresa.selectedOptions[0].textContent = nombre;
        if (maestros.contacto && String(maestros.contacto.id) === selectContacto.value) {
            inputContacto.value = maestros.contacto.nombre || '';
            inputCorreo.value = maestros.contacto.correo || '';
            const option = selectContacto.selectedOptions[0];
            if (option) {
                option.textContent = maestros.contacto.nombre || 'Contacto';
                option.dataset.nombre = maestros.contacto.nombre || '';
                option.dataset.correo = maestros.contacto.correo || '';
            }
        }
        if (maestros.direccion && String(maestros.direccion.id) === selectDireccion.value) {
            selectDireccion.selectedOptions[0].textContent = formatearDireccionInforme(maestros.direccion);
        }
        const instrument = maestros.equipo;
        inputDescripcion.value = instrument.descripcion || '';
        inputMarca.value = instrument.marca || '';
        inputModelo.value = instrument.modelo || '';
        inputIdentificacion.value = instrument.identificacion || '';
        inputSerie.value = instrument.numero_serie || '';
        inputUbicacion.value = instrument.ubicacion || '';
        inputUnidad.value = instrument.unidad || '';
        const precision = Math.max(...[instrument.capacidad_maxima, instrument.division_real, instrument.division_verificacion].map(decimalesDatoEquipo));
        decimalesInstrumento = precision;
        inputMax.value = normalizarDecimalEquipo(instrument.capacidad_maxima, precision);
        inputD.value = normalizarDecimalEquipo(instrument.division_real, precision);
        inputE.value = normalizarDecimalEquipo(instrument.division_verificacion, precision);
        inputClase.value = instrument.clase_exactitud || '';
        document.querySelectorAll('.unidad-instrumento').forEach(control => { control.checked = control.value === inputUnidad.value; });
        actualizarParametros();
        evaluarTodasLasPruebas(false);
        presentarConsulta((soloConsulta || actual?.estado === 'aprobado') && !modoEdicionAprobada);
    }

    // Guarda un borrador, lo envía o aplica una decisión administrativa.
    async function ejecutar(action) {
        if (ocupado) return;
        if (action === 'send') {
            if (!actual || !soloConsulta || actual.estado !== 'borrador') return;
            ocupado = true;
            try {
                const respuesta = await solicitar('enviar_guardado', {id: actual.id, version: actual.version});
                await abrir(respuesta.id);
                await mostrarConfirmacionGuardado(actual.orden_servicio_id, 'El informe se envió para aprobación.');
            } catch (error) { DigitAppFeedback.message(error.message); }
            finally { ocupado = false; }
            return;
        }
        if (action === 'approve' && cambiosPendientes) {
            estado.textContent = 'Envía los cambios para aprobación antes de aprobar.';
            return;
        }
        if (['save', 'send'].includes(action) && (!orden.value || !equipo.value)) {
            estado.textContent = 'Selecciona una orden y su equipo';
            return;
        }
        if (action === 'send' && !validarInforme()) return;
        const datos = {};
        if (['save', 'send'].includes(action)) {
            for (const [key, value] of new FormData(form)) {
                if (/^(inspeccion_[1-6]_(estado|observacion|resultado)|(?:inicial|final)_(?:repetibilidad|excentricidad|exactitud)_[a-z0-9_]+|cierre_servicio)$/.test(key)) {
                    const control = form.elements.namedItem(key);
                    datos[key] = control?.matches('[data-medida-bascula]') || (control?.readOnly && /^[-+]?\d[\d .]*$/.test(value))
                        ? DigitAppMeasure.compact(value) : value;
                }
            }
            datos.contacto_id = selectContacto.value || '';
            datos.direccion_id = selectDireccion.value || '';
        }
        ocupado = true;
        try {
            const campos = { id: actual?.id || '', version: actual?.version || '', orden_id: orden.value,
                equipo_id: equipo.value, fecha: inputFecha.value, datos: JSON.stringify(datos) };
            if (modoEdicionAprobada) {
                const motivo = await DigitAppFeedback.prompt('Indica el motivo de la nueva versión.');
                if (!motivo || !motivo.trim()) return;
                campos.admin_edit_token = tokenEdicionAprobada;
                campos.motivo_revision = motivo.trim();
            }
            const respuesta = await solicitar(action, campos);
            if (action === 'approve') {
                DigitAppFeedback.flash(respuesta.advertencia || 'Informe aprobado correctamente.', respuesta.advertencia ? 'warning' : 'success');
            }
            if (action === 'send' || action === 'save') soloConsulta = true;
            if (modoEdicionAprobada) {
                modoEdicionAprobada = false;
                tokenEdicionAprobada = '';
            }
            await abrir(respuesta.id);
            const url = new URL(window.location.href);
            url.searchParams.set('id', respuesta.id);
            if (action === 'send' || action === 'save') url.searchParams.set('modo', 'consulta');
            window.history.replaceState(null, '', url);
            if (action === 'approve') {
                location.reload();
                return;
            }
            if (action === 'save' || action === 'send') {
                const mensaje = action === 'send'
                    ? 'El informe se envió para aprobación y permanece pendiente de aprobación.'
                    : 'Los cambios del informe se guardaron correctamente.';
                await mostrarConfirmacionGuardado(actual?.orden_servicio_id || orden.value, mensaje);
            }
        } catch (error) { DigitAppFeedback.message(error.message); }
        finally { ocupado = false; }
    }

    // Inicializa las opciones y abre el registro solicitado desde el listado.
    async function iniciar() {
        try {
            const datos = await solicitar('orders');
            equipos = datos.equipment;
            datos.orders.forEach((item) => {
                const option = new Option(`${item.numero_servicio} · ${item.empresa} · ${item.numero_venta}`, item.id);
                option.dataset.empresa = item.empresa_id;
                option.dataset.direccion = item.entrega_direccion_id || '';
                option.dataset.contacto = item.entrega_contacto_id || '';
                orden.add(option);
            });
            const parametros = new URL(window.location.href).searchParams;
            const id = parametros.get('id');
            if (id) await abrir(id);
            else if (parametros.has('orden') && parametros.has('equipo')) {
                orden.value = parametros.get('orden');
                cargarEquipos();
                equipo.value = parametros.get('equipo');
                if (!orden.value || !equipo.value) throw new Error('La orden o el equipo indicado no está disponible.');
                await seleccionarOrigen();
                mostrarEstado();
            } else mostrarEstado();
        } catch (error) { DigitAppFeedback.message(error.message); }
    }

    orden.addEventListener('change', () => { cargarEquipos(); selectEmpresa.value = ''; if (window.jQuery && jQuery.fn.select2) jQuery(selectEmpresa).trigger('change.select2'); seleccionarEmpresa(); });
    equipo.addEventListener('change', () => seleccionarOrigen().then(mostrarEstado).catch((error) => { DigitAppFeedback.message(error.message); }));
    form.addEventListener('input', () => { cambiosPendientes = true;  });
    form.addEventListener('change', () => { cambiosPendientes = true;  });
    guardar.addEventListener('click', () => ejecutar('save'));
    enviar.addEventListener('click', () => ejecutar('send'));
    aprobar?.addEventListener('click', () => ejecutar('approve'));
    editarAprobado?.addEventListener('click', iniciarEdicionAprobada);
    authForm?.addEventListener('submit', autorizarEdicionAprobada);
    window.addEventListener('focus', () => actualizarMaestros().catch(() => {}));
    window.setInterval(() => {
        if (!document.hidden) actualizarMaestros().catch(() => {});
    }, 30000);
    document.addEventListener('DOMContentLoaded', () => {
        window.DigitAppMasterSync?.subscribe(() => actualizarMaestros().catch(() => {}));
    });
    iniciar();
    return { abrir };
})();
