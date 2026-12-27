var mensajeEmpresa = document.getElementById('mensaje_empresa');
var contenidoEmpresa = document.getElementById('contenido_empresa');
var tituloEmpresa = document.getElementById('titulo_empresa');
var datosGenerales = document.getElementById('datos_generales');
var tablaDirecciones = document.getElementById('tabla_direcciones');
var tablaContactos = document.getElementById('tabla_contactos');
var retornoEmpresa = document.querySelector('.empresa-detalle').dataset.returnUrl || '';
var botonAgregarDireccion = document.getElementById('btn_agregar_direccion');
var botonGestionarContacto = document.getElementById('btn_gestionar_contacto');
var panelVincularContacto = document.getElementById('panel_vincular_contacto');
var selectorContactoEmpresa = document.getElementById('selector_contacto_empresa');
var botonVincularContacto = document.getElementById('btn_vincular_contacto');
var botonNuevoContacto = document.getElementById('btn_nuevo_contacto');
var estadoVincularContacto = document.getElementById('estado_vincular_contacto');
var botonAgregarEquipo = document.getElementById('btn_agregar_equipo');
var filtroDireccionEquipos = document.getElementById('filtro_direccion_equipos');
var ayudaEquipos = document.getElementById('ayuda_equipos');
var botonEditarEmpresa = document.getElementById('btn_editar_empresa');
var contenedorEmpresa = document.querySelector('.empresa-detalle');
var notasEmpresa = document.getElementById('empresa_notas');
var botonGuardarNotas = document.getElementById('btn_guardar_notas');
var estadoNotasEmpresa = document.getElementById('estado_notas_empresa');
var tokenNotasEmpresa = contenedorEmpresa.dataset.notasCsrf;
var tokenContactosEmpresa = contenedorEmpresa.dataset.contactosCsrf;
var esAdministradorEmpresa = contenedorEmpresa.dataset.isAdmin === '1';
var notasGuardadas = '';
var notasConCambios = false;
var etiquetasEstatusOportunidad = {
    preparacion: 'En preparación',
    cotizada: 'Cotizada',
    negociacion: 'En negociación',
    ganada: 'Ganada',
    perdida: 'Perdida',
    cancelada: 'Cancelada'
};
var etiquetasEstatusEquipo = {
    activo: 'Activo',
    fuera_servicio: 'Fuera de servicio',
    inactivo: 'No activo'
};

// Escapa texto antes de insertarlo en el HTML generado por las tablas.
function escaparHtmlEmpresa(valor) {
    var elemento = document.createElement('span');
    elemento.textContent = valor === null || valor === undefined ? '' : String(valor);
    return elemento.innerHTML;
}

// Convierte importes almacenados en una cantidad ordenable y visible en moneda nacional.
function formatearImporteEmpresa(valor, tipo) {
    var numero = Number(String(valor || '0').replace(/,/g, ''));
    if (tipo !== 'display') {
        return Number.isFinite(numero) ? numero : 0;
    }
    return Number.isFinite(numero)
        ? numero.toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
        : '-';
}

// Presenta decimales sin ceros sobrantes ni separadores de miles.
function formatearNumeroEquipoEmpresa(valor) {
    return DigitAppMeasure.format(valor, true) || '-';
}

// Une un valor metrológico con la unidad configurada en el registro maestro.
function formatearMedidaEquipoEmpresa(valor, unidad) {
    var numero = formatearNumeroEquipoEmpresa(valor);
    return numero === '-' ? numero : numero + ' ' + String(unidad || '').toLowerCase();
}

var columnasEquiposEmpresa = [
    { data: 'descripcion', defaultContent: '', render: DataTable.render.text() },
    { data: 'marca', defaultContent: '', render: DataTable.render.text() },
    { data: 'modelo', defaultContent: '', render: DataTable.render.text() },
    { data: 'identificacion', defaultContent: '', render: DataTable.render.text() },
    { data: 'ubicacion', defaultContent: '', render: DataTable.render.text() },
    { data: 'numero_serie', defaultContent: '', render: DataTable.render.text() },
    {
        data: 'capacidad_maxima', defaultContent: '',
        render: function (valor, tipo, fila) {
            return tipo === 'display' ? escaparHtmlEmpresa(formatearMedidaEquipoEmpresa(fila.tipo_equipo === 'pesa' ? fila.valor_nominal : valor, fila.unidad)) : Number(fila.tipo_equipo === 'pesa' ? fila.valor_nominal : valor);
        }
    },
    {
        data: 'division_real', defaultContent: '',
        render: function (valor, tipo, fila) {
            return tipo === 'display' ? escaparHtmlEmpresa(formatearMedidaEquipoEmpresa(valor, fila.unidad)) : Number(valor);
        }
    },
    {
        data: 'division_verificacion', defaultContent: '',
        render: function (valor, tipo, fila) {
            return tipo === 'display' ? escaparHtmlEmpresa(formatearMedidaEquipoEmpresa(valor, fila.unidad)) : Number(valor);
        }
    },
    { data: 'clase_exactitud', defaultContent: '', render: DataTable.render.text() },
    {
        data: 'id', orderable: false, searchable: false,
        render: function (valor, tipo) {
            if (tipo !== 'display') { return valor; }
            return '<a class="btn btn-secondary btn-sm" href="form_equipo_empresa.php?empresa_id='
                + encodeURIComponent(obtenerEmpresaId()) + '&equipo_id=' + Number(valor)
                + (retornoEmpresa ? '&return_url=' + encodeURIComponent(retornoEmpresa) : '')
                + '"><i class="bi bi-pencil" aria-hidden="true"></i> Editar</a>';
        }
    },
    {
        data: 'estatus', defaultContent: '',
        render: function (valor, tipo) {
            var etiqueta = etiquetasEstatusEquipo[valor] || valor || 'Sin estatus';
            if (tipo !== 'display') { return etiqueta; }
            return '<span class="badge empresa-equipo-estatus empresa-equipo-' + escaparHtmlEmpresa(valor)
                + '">' + escaparHtmlEmpresa(etiqueta) + '</span>';
        }
    }
];

if (esAdministradorEmpresa) {
    columnasEquiposEmpresa.push({
        data: 'id', orderable: false, searchable: false, className: 'admin-delete-column',
        render: function (valor, tipo, fila) {
            if (tipo !== 'display') { return valor; }
            var etiqueta = [fila.descripcion, fila.identificacion, fila.numero_serie].filter(Boolean).join(' · ') || 'el equipo';
            return '<button type="button" class="btn btn-outline-danger btn-sm" data-admin-delete data-delete-entity="equipo" data-delete-id="'
                + Number(valor) + '" data-delete-label="' + escaparHtmlEmpresa(etiqueta) + '"><i class="bi bi-trash" aria-hidden="true"></i> Eliminar</button>';
        }
    });
}

var equiposEmpresa = new DataTable('#tabla_equipos_empresa', getDataTableOptions({
    data: [],
    order: [[0, 'asc'], [3, 'asc']],
    columns: columnasEquiposEmpresa
}));

// Limita la tabla a la dirección elegida sin mostrarla como una columna repetida.
DataTable.ext.search.push(function (configuracion, datos, indice) {
    if (configuracion.nTable.id !== 'tabla_equipos_empresa' || !filtroDireccionEquipos.value) {
        return true;
    }
    var fila = equiposEmpresa.row(indice).data();
    if (filtroDireccionEquipos.value === 'sin_direccion') {
        return fila && !fila.direccion_id;
    }
    return fila && String(fila.direccion_id) === filtroDireccionEquipos.value;
});

var oportunidadesEmpresa = new DataTable('#tabla_oportunidades_empresa', getDataTableOptions({
    data: [],
    order: [[6, 'desc']],
    columns: [
        { data: 'fecha', defaultContent: '', render: DataTable.render.text() },
        {
            data: 'numero_oportunidad',
            defaultContent: '',
            render: function (valor, tipo, fila) {
                return tipo === 'display'
                    ? '<a class="entity-link fw-semibold" href="ver_oportunidad.php?id=' + Number(fila.id) + '">' + escaparHtmlEmpresa(valor || '#' + fila.id) + '</a>'
                    : (valor || '');
            }
        },
        {
            data: 'contacto',
            className: 'table-contacto-column',
            defaultContent: '',
            render: function (valor, tipo, fila) {
                if (tipo !== 'display') {
                    return valor || '';
                }
                var contactoId = Number(fila.contacto_id);
                if (!contactoId) {
                    return valor ? escaparHtmlEmpresa(valor) : '—';
                }
                return '<a class="entity-link" href="ver_contacto.php?id=' + contactoId + '">'
                    + escaparHtmlEmpresa(valor || 'Ver contacto') + '</a>';
            }
        },
        { data: 'descripcion_corta', defaultContent: '', render: DataTable.render.text() },
        { data: 'importe', defaultContent: '', render: formatearImporteEmpresa },
        {
            data: 'estatus',
            defaultContent: '',
            render: function (valor, tipo) {
                var clave = String(valor || '').toLocaleLowerCase('es-MX');
                var etiqueta = etiquetasEstatusOportunidad[clave] || valor || 'Sin estatus';
                if (tipo !== 'display') {
                    return etiqueta;
                }
                var clase = Object.prototype.hasOwnProperty.call(etiquetasEstatusOportunidad, clave)
                    ? ' op-status-' + clave
                    : '';
                return '<span class="badge op-status' + clase + '">' + escaparHtmlEmpresa(etiqueta) + '</span>';
            }
        },
        {
            data: 'created_at',
            visible: false,
            searchable: false,
            render: function (valor, tipo, fila) {
                return String(valor || '') + String(fila.id).padStart(10, '0');
            }
        }
    ]
}));

var estadosVentaEmpresa = {pendiente: 'Pendiente de planificación', planificacion: 'En planificación', en_ejecucion: 'En ejecución', parcial: 'Parcialmente atendida', completada: 'Completada', cancelada: 'Cancelada'};
var estadosServicioEmpresa = {pendiente: 'Pendiente', programada: 'Programada', en_ejecucion: 'En ejecución', completada: 'Completada', cancelada: 'Cancelada'};
var tiposServicioEmpresa = {calibracion: 'Calibración', entrega_equipo: 'Entrega de equipo del cliente', recoleccion_equipo: 'Recolección de equipo', recepcion_equipo: 'Recepción de equipo', mantenimiento_preventivo: 'Mantenimiento preventivo', ajuste: 'Ajuste', inspeccion: 'Inspección', diagnostico: 'Diagnóstico', correctivo: 'Mantenimiento correctivo'};

// Enlaza el folio visible al detalle usando únicamente el identificador numérico.
function enlaceOrdenEmpresa(pagina, idCampo, numeroCampo) {
    return {data: numeroCampo, defaultContent: '', render: function (valor, tipo, fila) {
        return tipo === 'display' ? '<a class="entity-link fw-semibold" href="' + pagina + '?id=' + Number(fila[idCampo]) + '">' + escaparHtmlEmpresa(valor || '—') + '</a>' : valor;
    }};
}

var ventasEmpresa = new DataTable('#tabla_ventas_empresa', getDataTableOptions({
    data: [],
    order: [[0, 'desc']],
    columns: [
        {data: 'fecha_generacion', defaultContent: '', render: DataTable.render.text()},
        enlaceOrdenEmpresa('ver_orden_venta.php', 'id', 'numero_venta'),
        {data: 'numero_oportunidad', defaultContent: '', render: DataTable.render.text()},
        {data: 'importe_sin_iva', defaultContent: '', render: formatearImporteEmpresa},
        {data: 'estatus', defaultContent: '', render: function (valor) { return estadosVentaEmpresa[valor] || valor || '—'; }}
    ]
}));

var serviciosEmpresa = new DataTable('#tabla_servicios_empresa', getDataTableOptions({
    data: [],
    order: [[0, 'desc']],
    columns: [
        {data: 'fecha_generacion', defaultContent: '', render: DataTable.render.text()},
        enlaceOrdenEmpresa('ver_orden_servicio.php', 'id', 'numero_servicio'),
        {data: 'numero_venta', defaultContent: '', render: DataTable.render.text()},
        {data: 'tipo', defaultContent: '', render: function (valor) { return tiposServicioEmpresa[valor] || valor || '—'; }},
        {data: 'estatus', defaultContent: '', render: function (valor) { return estadosServicioEmpresa[valor] || valor || '—'; }}
    ]
}));

applyColumnFilters(oportunidadesEmpresa);
applyColumnFilters(ventasEmpresa);
applyColumnFilters(serviciosEmpresa);
applyColumnFilters(equiposEmpresa);

// Obtiene el identificador de empresa enviado desde el directorio.
function obtenerEmpresaId() {
    var id = new URLSearchParams(window.location.search).get('id');

    return /^[1-9]\d*$/.test(id || '') ? id : null;
}

// Agrega una celda de texto sin insertar contenido HTML del usuario.
function agregarCelda(fila, valor) {
    var celda = document.createElement('td');
    celda.className = 'empresa-detail-cell';
    celda.textContent = valor || '-';
    fila.appendChild(celda);
}

// Agrega el nombre del contacto como enlace a su ficha y marca la empresa principal.
function agregarContactoEnlazado(fila, contacto) {
    var empresaId = obtenerEmpresaId();
    var celda = document.createElement('td');
    var enlace = document.createElement('a');

    celda.className = 'empresa-detail-cell table-contacto-column';
    enlace.className = 'entity-link';
    enlace.rel = 'noopener noreferrer';
    enlace.href = 'ver_contacto.php?id=' + encodeURIComponent(contacto.id)
        + '&from=empresa&empresa_id=' + encodeURIComponent(empresaId);
    enlace.textContent = contacto.nombre || '-';
    celda.appendChild(enlace);

    if (Number(contacto.es_principal) === 1) {
        var principal = document.createElement('span');
        principal.className = 'badge empresa-contact-principal';
        principal.textContent = 'Principal';
        celda.appendChild(principal);
    }

    fila.appendChild(celda);
}

// Convierte el tipo almacenado en una etiqueta legible sin alterar su valor real.
function formatearTipoDireccion(tipo) {
    var valor = tipo === null || tipo === undefined ? '' : String(tipo).trim();

    return valor ? valor.charAt(0).toUpperCase() + valor.slice(1) : '-';
}

// Une las partes disponibles de una linea de direccion sin repetir contenido.
function unirPartesDireccion(partes) {
    var valores = [];
    var valoresNormalizados = new Set();

    partes.forEach(function (parte) {
        var texto = parte === null || parte === undefined ? '' : String(parte).trim();
        var clave = texto.toLocaleLowerCase('es-MX');

        if (texto && !valoresNormalizados.has(clave)) {
            valoresNormalizados.add(clave);
            valores.push(texto);
        }
    });

    return valores.join(', ');
}

// Construye la direccion como un bloque vertical legible con los datos disponibles.
function formatearDireccionEmpresa(direccion) {
    var listaDireccion = document.createElement('div');
    var numero = unirPartesDireccion([direccion.numero_exterior, direccion.numero_interior]);
    var lineas = [
        unirPartesDireccion([direccion.calle, numero]),
        direccion.colonia ? 'Col. ' + String(direccion.colonia).trim() : '',
        unirPartesDireccion([direccion.localidad, direccion.municipio, direccion.ciudad, direccion.estado]),
        direccion.codigo_postal ? 'C.P. ' + String(direccion.codigo_postal).trim() : ''
    ];

    listaDireccion.className = 'empresa-address-lines';
    lineas.forEach(function (linea) {
        if (!linea) {
            return;
        }

        var lineaDireccion = document.createElement('div');
        lineaDireccion.className = 'empresa-address-line';
        lineaDireccion.textContent = linea;
        listaDireccion.appendChild(lineaDireccion);
    });

    if (!listaDireccion.children.length) {
        var sinDatos = document.createElement('span');
        sinDatos.className = 'empresa-address-empty';
        sinDatos.textContent = 'Sin datos de dirección';
        listaDireccion.appendChild(sinDatos);
    }

    return listaDireccion;
}

// Convierte fechas de control al formato general AAAA-MM-DD con hora opcional.
function formatearFechaEmpresa(fecha) {
    return fecha ? DigitAppDate.dateTime(fecha) : '-';
}

// Presenta las notas almacenadas y habilita su edición directa.
function mostrarNotasEmpresa(empresa) {
    notasGuardadas = String(empresa.observaciones || '');
    notasEmpresa.value = notasGuardadas;
    notasEmpresa.disabled = false;
    notasConCambios = false;
    botonGuardarNotas.disabled = true;
    estadoNotasEmpresa.textContent = empresa.updated_at
        ? 'Última actualización: ' + formatearFechaEmpresa(empresa.updated_at)
        : 'Sin modificaciones registradas.';
    estadoNotasEmpresa.className = 'empresa-notes-status mt-2';
}

// Carga en la tabla las oportunidades vinculadas por identificador de empresa.
function mostrarOportunidadesEmpresa(oportunidades) {
    oportunidadesEmpresa.clear();
    if (oportunidades.length) {
        oportunidadesEmpresa.rows.add(oportunidades);
    }
    oportunidadesEmpresa.draw();
}

// Actualiza los listados de órdenes relacionados con la empresa.
function mostrarOrdenesEmpresa(tabla, ordenes) {
    tabla.clear().rows.add(ordenes).draw();
}

// Carga los equipos asociados y conserva el filtro externo por dirección.
function mostrarEquiposEmpresa(equipos) {
    equiposEmpresa.clear();
    if (equipos.length) {
        equiposEmpresa.rows.add(equipos);
    }
    equiposEmpresa.draw();
    ayudaEquipos.textContent = equipos.length
        ? equipos.length + (equipos.length === 1 ? ' equipo registrado.' : ' equipos registrados.')
        : 'No hay equipos registrados en esta empresa.';
}

// Llena el selector con el alias y un resumen suficiente de cada dirección.
function mostrarFiltroDireccionesEquipo(direcciones) {
    filtroDireccionEquipos.innerHTML = '<option value="">Todas las direcciones</option>'
        + '<option value="sin_direccion">Sin dirección asignada</option>';
    direcciones.forEach(function (direccion) {
        var opcion = document.createElement('option');
        var alias = direccion.alias || formatearTipoDireccion(direccion.tipo_direccion);
        var detalle = unirPartesDireccion([direccion.calle, direccion.numero_exterior, direccion.ciudad, direccion.estado]);
        opcion.value = direccion.id;
        opcion.textContent = detalle ? alias + ' — ' + detalle : alias;
        filtroDireccionEquipos.appendChild(opcion);
    });
    filtroDireccionEquipos.disabled = false;
}

// Guarda las notas y actualiza su estado sin recargar la ficha de empresa.
async function guardarNotasEmpresa() {
    var empresaId = obtenerEmpresaId();
    if (!empresaId || !notasConCambios) {
        return;
    }

    botonGuardarNotas.disabled = true;
    estadoNotasEmpresa.textContent = 'Guardando notas...';
    estadoNotasEmpresa.className = 'empresa-notes-status mt-2';

    try {
        var respuesta = await fetch('../backend/empresas/guardar_notas_empresa.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
            body: new URLSearchParams({
                empresa_id: empresaId,
                notas: notasEmpresa.value,
                csrf: tokenNotasEmpresa
            })
        });
        var datos = await respuesta.json();
        if (!respuesta.ok || datos.error) {
            throw new Error(datos.error || 'No fue posible guardar las notas.');
        }

        notasGuardadas = String(datos.notas || '');
        notasEmpresa.value = notasGuardadas;
        notasConCambios = false;
        estadoNotasEmpresa.textContent = 'Última actualización: ' + formatearFechaEmpresa(datos.updated_at);
        estadoNotasEmpresa.className = 'empresa-notes-status mt-2';
        DigitAppFeedback.notify('Notas guardadas correctamente.', 'success');
        var fechaActualizacion = document.getElementById('empresa-dato-8');
        if (fechaActualizacion) {
            fechaActualizacion.textContent = formatearFechaEmpresa(datos.updated_at);
        }
    } catch (error) {
        botonGuardarNotas.disabled = false;
        estadoNotasEmpresa.textContent = '';
        DigitAppFeedback.message(error.message);
    }
}

// Agrega el acceso de edicion sin exponer la eliminacion en esta vista.
function agregarEdicionDireccion(fila, direccion) {
    var empresaId = obtenerEmpresaId();
    var celdaEditar = document.createElement('td');
    var enlaceEditar = document.createElement('a');

    enlaceEditar.className = 'btn btn-secondary btn-sm';
    enlaceEditar.href = 'form_direccion_empresa.php?empresa_id=' + empresaId + '&direccion_id=' + direccion.id
        + (retornoEmpresa ? '&return_url=' + encodeURIComponent(retornoEmpresa) : '');
    enlaceEditar.innerHTML = '<i class="bi bi-pencil" aria-hidden="true"></i> Editar';
    enlaceEditar.setAttribute('aria-label', 'Editar dirección ' + (direccion.alias || 'sin alias'));
    celdaEditar.appendChild(enlaceEditar);
    fila.appendChild(celdaEditar);
}

// Agrega la eliminación administrativa al extremo derecho de la fila de dirección.
function agregarEliminacionDireccion(fila, direccion) {
    if (!esAdministradorEmpresa) { return; }
    var celda = document.createElement('td');
    celda.className = 'admin-delete-column';
    var boton = document.createElement('button');
    boton.type = 'button';
    boton.className = 'btn btn-outline-danger btn-sm';
    boton.dataset.adminDelete = '';
    boton.dataset.deleteEntity = 'direccion';
    boton.dataset.deleteId = direccion.id;
    boton.dataset.deleteCompanyId = obtenerEmpresaId();
    boton.dataset.deleteLabel = 'la dirección ' + (direccion.alias || formatearTipoDireccion(direccion.tipo_direccion));
    boton.innerHTML = '<i class="bi bi-trash" aria-hidden="true"></i> Eliminar';
    celda.appendChild(boton);
    fila.appendChild(celda);
}

// Llena el selector con contactos vigentes, ordenados desde el registro más reciente.
function mostrarContactosDisponibles(contactos) {
    selectorContactoEmpresa.replaceChildren(new Option('Seleccionar contacto existente', ''));
    contactos.forEach(function (contacto) {
        selectorContactoEmpresa.add(new Option(contacto.nombre || 'Contacto sin nombre', contacto.id));
    });
    selectorContactoEmpresa.disabled = contactos.length === 0;
    botonVincularContacto.disabled = contactos.length === 0;
    estadoVincularContacto.textContent = contactos.length
        ? 'Selecciona un contacto existente para evitar registros duplicados.'
        : 'Todos los contactos vigentes ya están vinculados con esta empresa.';
}

// Vincula el contacto seleccionado con la empresa y actualiza la ficha completa.
async function vincularContactoEmpresa() {
    var contactoId = selectorContactoEmpresa.value;
    var empresaId = obtenerEmpresaId();
    if (!contactoId || !empresaId) { return; }
    botonVincularContacto.disabled = true;
    estadoVincularContacto.textContent = 'Vinculando contacto...';
    try {
        var respuesta = await fetch('../backend/empresas/vincular_contacto_empresa.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest'},
            body: new URLSearchParams({empresa_id: empresaId, contacto_id: contactoId, csrf: tokenContactosEmpresa})
        });
        var datos = await respuesta.json().catch(function () { return {}; });
        if (!respuesta.ok || datos.error) { throw new Error(datos.error || 'No fue posible vincular el contacto.'); }
        panelVincularContacto.classList.add('d-none');
        await cargarDetalleEmpresa();
    } catch (error) {
        botonVincularContacto.disabled = false;
        DigitAppFeedback.message(error.message);
    }
}

// Muestra los datos generales de la empresa en la tarjeta superior.
function mostrarDatosGenerales(empresa) {
    var campos = [
        ['Nombre comercial', empresa.empresa],
        ['Razón social', [empresa.razon_social, empresa.regimen_capital].filter(Boolean).join(' ')],
        ['RFC', empresa.rfc],
        ['Rol', empresa.rol],
        ['Actividad económica', empresa.actividad_economica],
        ['Teléfono', empresa.telefono_principal],
        ['Correo', empresa.email_principal],
        ['Estatus', empresa.estatus],
        ['Fecha de creación', formatearFechaEmpresa(empresa.created_at)],
        ['Última modificación', formatearFechaEmpresa(empresa.updated_at)]
    ];

    tituloEmpresa.textContent = [empresa.razon_social || empresa.empresa, empresa.regimen_capital].filter(Boolean).join(' ') || 'Empresa';
    datosGenerales.innerHTML = '';
    campos.forEach(function (campo, indice) {
        var columna = document.createElement('div');
        var campoFormulario = document.createElement('div');
        var etiqueta = document.createElement('div');
        var valor = document.createElement('span');
        columna.className = 'col-12 col-md-6 col-xl-4';
        campoFormulario.className = 'empresa-data-field';
        etiqueta.className = 'empresa-data-label';
        valor.className = 'empresa-data-value';
        valor.id = 'empresa-dato-' + indice;
        etiqueta.textContent = campo[0];
        valor.textContent = campo[1] || '-';
        campoFormulario.appendChild(etiqueta);
        campoFormulario.appendChild(valor);
        columna.appendChild(campoFormulario);
        datosGenerales.appendChild(columna);
    });
}

// Llena la tabla con las direcciones asociadas a la empresa.
function mostrarDirecciones(direcciones) {
    tablaDirecciones.innerHTML = '';
    if (!direcciones.length) {
        var filaVacia = document.createElement('tr');
        agregarCelda(filaVacia, 'Sin direcciones registradas');
        filaVacia.cells[0].colSpan = esAdministradorEmpresa ? 5 : 4;
        tablaDirecciones.appendChild(filaVacia);
        return;
    }

    direcciones.forEach(function (direccion) {
        var fila = document.createElement('tr');
        var celdaDireccion = document.createElement('td');
        fila.className = 'empresa-detail-row';
        agregarCelda(fila, formatearTipoDireccion(direccion.tipo_direccion));
        agregarCelda(fila, direccion.alias || '—');
        celdaDireccion.className = 'empresa-detail-cell empresa-address-cell';
        celdaDireccion.appendChild(formatearDireccionEmpresa(direccion));
        fila.appendChild(celdaDireccion);
        agregarEdicionDireccion(fila, direccion);
        agregarEliminacionDireccion(fila, direccion);
        tablaDirecciones.appendChild(fila);
    });
}

// Llena la tabla con los contactos vinculados a la empresa.
function mostrarContactos(contactos) {
    tablaContactos.innerHTML = '';
    if (!contactos.length) {
        var filaVacia = document.createElement('tr');
        agregarCelda(filaVacia, 'Sin contactos registrados');
        filaVacia.cells[0].colSpan = 7;
        tablaContactos.appendChild(filaVacia);
        return;
    }

    contactos.forEach(function (contacto) {
        var fila = document.createElement('tr');
        fila.className = 'empresa-detail-row';
        agregarContactoEnlazado(fila, contacto);
        agregarCelda(fila, contacto.celular);
        agregarCelda(fila, contacto.correo);
        agregarCelda(fila, contacto.departamento);
        agregarCelda(fila, contacto.puesto);
        agregarCelda(fila, Number(contacto.activo) === 1 ? 'Activo' : 'Inactivo');
        var celdaEditar = document.createElement('td');
        var enlaceEditar = document.createElement('a');
        enlaceEditar.className = 'btn btn-secondary btn-sm';
        enlaceEditar.href = 'form_contacto.php?id=' + encodeURIComponent(contacto.id)
            + '&empresa_id=' + encodeURIComponent(obtenerEmpresaId()) + '&from=empresa'
            + (retornoEmpresa ? '&return_url=' + encodeURIComponent(retornoEmpresa) : '');
        enlaceEditar.innerHTML = '<i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden"> Editar contacto</span>';
        celdaEditar.appendChild(enlaceEditar);
        fila.appendChild(celdaEditar);
        tablaContactos.appendChild(fila);
    });
}

// Consulta y muestra la empresa solicitada junto con sus registros relacionados.
async function cargarDetalleEmpresa() {
    var empresaId = obtenerEmpresaId();
    if (!empresaId) {
        mensajeEmpresa.classList.add('d-none');
        DigitAppFeedback.message('No se indicó una empresa para consultar.');
        return;
    }

    try {
        var respuesta = await fetch('../backend/empresas/query_detalle_empresa.php', {method: 'POST', body: empresaId});
        var datos = await respuesta.json();
            if (datos.error) {
                throw new Error(datos.error);
            }
            mostrarDatosGenerales(datos.empresa);
            mostrarNotasEmpresa(datos.empresa);
            mostrarDirecciones(datos.direcciones || []);
            mostrarContactos(datos.contactos || []);
            mostrarContactosDisponibles(datos.contactos_disponibles || []);
            mostrarFiltroDireccionesEquipo(datos.direcciones || []);
            mostrarEquiposEmpresa(datos.equipos || []);
            mostrarOportunidadesEmpresa(datos.oportunidades || []);
            mostrarOrdenesEmpresa(ventasEmpresa, datos.ordenes_venta || []);
            mostrarOrdenesEmpresa(serviciosEmpresa, datos.ordenes_servicio || []);
            var nuevaOportunidad = document.getElementById('btn_nueva_oportunidad_empresa');
            if (nuevaOportunidad) { nuevaOportunidad.href = 'form_oportunidad.php?empresa_id=' + encodeURIComponent(datos.empresa.id_e); }
            botonAgregarDireccion.href = 'form_direccion_empresa.php?empresa_id=' + datos.empresa.id_e
                + (retornoEmpresa ? '&return_url=' + encodeURIComponent(retornoEmpresa) : '');
            botonAgregarDireccion.classList.remove('disabled');
            botonAgregarDireccion.removeAttribute('aria-disabled');
            botonNuevoContacto.href = 'form_contacto.php?empresa_id=' + encodeURIComponent(datos.empresa.id_e)
                + (retornoEmpresa ? '&return_url=' + encodeURIComponent(retornoEmpresa) : '');
            botonGestionarContacto.disabled = false;
            botonAgregarEquipo.href = 'form_equipo_empresa.php?empresa_id=' + encodeURIComponent(datos.empresa.id_e)
                + (retornoEmpresa ? '&return_url=' + encodeURIComponent(retornoEmpresa) : '');
            botonAgregarEquipo.classList.remove('disabled');
            botonAgregarEquipo.removeAttribute('aria-disabled');
            if (!(datos.direcciones || []).length && !(datos.equipos || []).length) {
                ayudaEquipos.textContent = 'Puedes registrar equipos aunque todavía no tengan una dirección asignada.';
            }
            botonEditarEmpresa.href = 'form_empresa.php?id=' + datos.empresa.id_e
                + (retornoEmpresa ? '&return_url=' + encodeURIComponent(retornoEmpresa) : '');
            botonEditarEmpresa.classList.remove('disabled');
            botonEditarEmpresa.removeAttribute('aria-disabled');
            mensajeEmpresa.classList.add('d-none');
            contenidoEmpresa.classList.remove('d-none');
            oportunidadesEmpresa.columns.adjust();
            equiposEmpresa.columns.adjust();
    } catch (error) {
        mensajeEmpresa.classList.add('d-none');
        DigitAppFeedback.message(error.message || 'No fue posible cargar la información de la empresa.');
    }
}

// Marca cambios pendientes y evita guardar cuando el contenido no cambió.
notasEmpresa.addEventListener('input', function () {
    notasConCambios = notasEmpresa.value !== notasGuardadas;
    botonGuardarNotas.disabled = !notasConCambios;
    estadoNotasEmpresa.textContent = notasConCambios ? 'Cambios sin guardar.' : 'Sin cambios pendientes.';
    estadoNotasEmpresa.className = 'empresa-notes-status mt-2';
});

botonGuardarNotas.addEventListener('click', guardarNotasEmpresa);

botonGestionarContacto.addEventListener('click', function () {
    panelVincularContacto.classList.toggle('d-none');
});

selectorContactoEmpresa.addEventListener('change', function () {
    botonVincularContacto.disabled = !selectorContactoEmpresa.value;
});

botonVincularContacto.addEventListener('click', vincularContactoEmpresa);

filtroDireccionEquipos.addEventListener('change', function () {
    equiposEmpresa.draw();
});

// Recalcula la tabla visible después de cambiar de pestaña.
document.querySelectorAll('#empresa-historial-tabs [data-bs-toggle="tab"]').forEach(function (boton) {
    boton.addEventListener('click', function () {
        window.setTimeout(function () {
            var tabla = {'empresa-oportunidades-tab': oportunidadesEmpresa, 'empresa-ventas-tab': ventasEmpresa, 'empresa-servicios-tab': serviciosEmpresa}[boton.id];
            tabla.columns.adjust();
        }, 0);
    });
});

// Advierte antes de abandonar la ficha cuando existen notas sin guardar.
window.addEventListener('beforeunload', function (evento) {
    if (!notasConCambios) {
        return;
    }
    evento.preventDefault();
    evento.returnValue = '';
});

cargarDetalleEmpresa();
window.DigitAppMasterSync?.subscribe(() => {
    if (!notasConCambios) { cargarDetalleEmpresa(); }
});


// Consulta y carga los documentos administrativos de la empresa actual.
(function iniciarDocumentosAdministrativos() {
    var form = document.getElementById('form_documentos_empresa');
    if (!form) return;
    var id = obtenerEmpresaId();
    var body = document.getElementById('tabla_documentos_empresa');
    var status = document.getElementById('estado_documentos_empresa');
    var endpoint = '../backend/documentos/administrativos_empresa.php';
    var csrf = form.dataset.csrf || '';
    var input = document.getElementById('archivo_documento_empresa');
    var zone = document.getElementById('zona_documento_empresa');
    var choose = document.getElementById('elegir_documento_empresa');
    var selection = document.getElementById('seleccion_documento_empresa');
    var pending = [];
    var uploading = false;
    // Interpreta respuestas del servidor sin mostrar HTML ni detalles internos.
    async function leerRespuestaDocumental(response) {
        var data;
        try { data = await response.json(); }
        catch (error) {
            if (response.status === 401 || response.status === 403 || response.redirected) {
                throw new Error('Tu sesión terminó o no tienes permiso. Inicia sesión nuevamente.');
            }
            throw new Error('El servidor no respondió correctamente (HTTP ' + response.status + '). Intenta de nuevo.');
        }
        if (!response.ok) throw new Error(data.error || 'Error del servidor (HTTP ' + response.status + ').');
        return data;
    }
    // Muestra cada archivo pendiente con su extensión y su control para retirarlo.
    function mostrarArchivos() {
        selection.replaceChildren();
        selection.hidden = !pending.length;
        pending.forEach(function (item) {
            var row = document.createElement('div');
            row.className = 'empresa-file-selection';
            var name = document.createElement('span');
            name.className = 'empresa-file-name';
            name.textContent = item.file.name + (item.message ? ' · ' + item.message : '');
            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm empresa-file-remove';
            remove.textContent = 'Quitar';
            remove.disabled = uploading;
            remove.setAttribute('aria-label', 'Quitar ' + item.file.name);
            // Quita solo este archivo pendiente.
            remove.addEventListener('click', function () {
                pending = pending.filter(function (entry) { return entry !== item; });
                mostrarArchivos();
            });
            row.append(name, remove);
            selection.appendChild(row);
        });
    }
    // Acumula selecciones sin repetir el mismo nombre, tamaño y fecha.
    function agregarArchivos(files) {
        if (uploading) return;
        Array.from(files).forEach(function (file) {
            if (!pending.some(function (entry) {
                return entry.file.name === file.name && entry.file.size === file.size && entry.file.lastModified === file.lastModified;
            })) pending.push({file: file, message: ''});
        });
        input.value = '';
        status.textContent = '';
        mostrarArchivos();
    }
    // Abre el explorador desde un botón con estilos del proyecto.
    choose.addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () { agregarArchivos(input.files); });
    // Evita que el navegador navegue al archivo soltado y conserva la selección.
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(function (type) {
        zone.addEventListener(type, function (event) {
            event.preventDefault();
            event.stopPropagation();
            if (type === 'dragenter' || type === 'dragover') zone.classList.add('is-dragging');
            else if (type === 'drop' || !zone.contains(event.relatedTarget)) zone.classList.remove('is-dragging');
            if (type === 'drop') {
                agregarArchivos(event.dataTransfer.files);
            }
        });
    });
    // Actualiza la tabla desde el almacenamiento privado autorizado.
    async function cargarLista() {
        try {
            var response = await fetch(endpoint + '?empresa_id=' + encodeURIComponent(id));
            var data = await leerRespuestaDocumental(response);
            if (data.csrf) csrf = data.csrf;
            body.replaceChildren();
            if (!data.documentos.length) {
                var empty = body.insertRow(); var cell = empty.insertCell();
                cell.colSpan = 4; cell.textContent = 'No hay documentos administrativos.';
            }
            data.documentos.forEach(function (doc) {
                var row = body.insertRow();
                row.insertCell().textContent = doc.nombre;
                row.insertCell().textContent = doc.fecha || '—';
                row.insertCell().textContent = (doc.bytes / 1024).toFixed(1) + ' KB';
                var link = document.createElement('a');
                link.className = 'btn btn-secondary btn-sm';
                link.textContent = 'Ver / descargar';
                link.href = endpoint + '?accion=ver&empresa_id=' + encodeURIComponent(id) + '&nombre=' + encodeURIComponent(doc.nombre);
                link.target = '_blank'; link.rel = 'noopener';
                row.insertCell().appendChild(link);
            });
        } catch (error) {
            status.textContent = 'No se pudo preparar la carga. ' + error.message + ' Recarga la página para reintentar.';
        }
    }
    // Envía cada archivo por separado y conserva los que fallen para reintentar.
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        var button = form.querySelector('button[type=submit]');
        if (!pending.length) { status.textContent = 'Selecciona archivos antes de cargar.'; return; }
        if (!csrf) {
            status.textContent = 'No se puede cargar porque no se pudo validar la sesión. Recarga la página o inicia sesión nuevamente.';
            return;
        }
        if (uploading) return;
        uploading = true;
        button.disabled = true;
        choose.disabled = true;
        mostrarArchivos();
        var saved = 0;
        try {
            for (var item of pending.slice()) {
                item.message = 'Cargando';
                mostrarArchivos();
                try {
                    var data = new FormData();
                    data.append('archivo', item.file);
                    data.append('csrf', csrf);
                    var response = await fetch(endpoint + '?accion=cargar&empresa_id=' + encodeURIComponent(id), {method: 'POST', body: data});
                    var result = await leerRespuestaDocumental(response);
                    if (!result.ok) throw new Error('No se pudo confirmar la carga.');
                    pending = pending.filter(function (entry) { return entry !== item; });
                    saved++;
                } catch (error) { item.message = error.message || 'Error de carga'; }
            }
            if (saved) await cargarLista();
            status.textContent = saved + ' archivo(s) cargado(s).' + (pending.length ? ' No se pudieron cargar: ' + pending.map(function (item) { return item.file.name + ': ' + item.message; }).join(' · ') : '');
        } finally {
            uploading = false;
            button.disabled = false;
            choose.disabled = false;
            mostrarArchivos();
        }
    });
    if (id) cargarLista();
})();
