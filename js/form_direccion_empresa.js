'use strict';

const formDireccionEmpresa = document.getElementById('form_direccion_empresa');
const campoCodigoPostal = document.getElementById('codigo_postal');
const campoEstado = document.getElementById('estado');
const campoTipoDireccion = document.getElementById('tipo_direccion');
const estadoPostali = document.getElementById('postali-status');
const basePostali = 'https://postali.app/api/v1/mx';
const estadosMexicanos = Array.from(campoEstado?.options || []).map((option) => option.value).filter(Boolean);
const municipiosPorEstado = new Map();
const asentamientosPorMunicipio = new Map();
const municipiosConAsentamientosTruncados = new Set();
let consultaCodigoPostalActiva = null;
let ultimoCodigoPostalConsultado = '';
let asentamientosCodigoPostal = [];
let codigoPostalConAsentamientos = '';
let estadosPostali = null;
let estadoSlugActual = '';
let municipiosEstadoActual = [];
let municipioSlugActual = '';
let asentamientosMunicipioActual = [];
let asentamientosMunicipioTruncados = false;
let estadoActualDelFormulario = '';
let actualizacionEstadoAutomatica = false;

if (formDireccionEmpresa) {
    const selectoresTerritoriales = ['municipio', 'colonia'];
    const direccionServicom = {
        tipo: 'servicom',
        alias: 'Instalaciones Servicom',
        codigo_postal: '76116',
        estado: 'Querétaro',
        municipio: 'Querétaro',
        ciudad: 'Santiago de Querétaro',
        colonia: 'Villas de Guadalupe',
        calle: 'De Guadalupe',
        numero_exterior: '65',
        numero_interior: '',
        pais: 'México',
        asenta_slug: 'villas-de-guadalupe'
    };
    let direccionServicomActiva = false;

    function normalizarTextoGeografico(valor) {
        return String(valor || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es-MX').trim();
    }

    function obtenerEstadoOficial(valor) {
        const nombre = normalizarTextoGeografico(valor);
        const alias = {
            'coahuila': 'coahuila de zaragoza', 'michoacan': 'michoacan de ocampo',
            'mexico': 'estado de mexico', 'edomex': 'estado de mexico',
            'distrito federal': 'ciudad de mexico', 'veracruz': 'veracruz de ignacio de la llave'
        };
        const buscado = alias[nombre] || nombre;
        return estadosMexicanos.find((estado) => normalizarTextoGeografico(estado) === buscado) || '';
    }

    function mostrarEstadoPostali(mensaje, tipo = 'info') {
        if (!estadoPostali) return;
        estadoPostali.textContent = mensaje;
        estadoPostali.className = `form-text${tipo === 'error' ? ' text-danger' : ''}`;
    }

    function asegurarOpcion(campo, valor, texto = valor) {
        const valorTexto = String(valor || '').trim();
        if (!campo || !valorTexto) return;
        if (!Array.from(campo.options).some((option) => option.value === valorTexto)) {
            campo.add(new Option(texto, valorTexto, false, false));
        }
    }

    function actualizarSelect(campo, valor, fuente = '') {
        if (!campo) return;
        const texto = String(valor || '').trim();
        if (texto) asegurarOpcion(campo, texto);
        campo.value = texto;
        if (fuente) campo.dataset.fuenteDireccion = fuente;
        else delete campo.dataset.fuenteDireccion;
        if (window.jQuery && jQuery.fn.select2 && jQuery(campo).hasClass('select2-hidden-accessible')) {
            jQuery(campo).trigger('change.select2');
        }
    }

    function asignarDatoPostali(id, valor, reemplazar = false) {
        const campo = document.getElementById(id);
        const texto = id === 'estado' ? obtenerEstadoOficial(valor) : String(valor ?? '').trim();
        if (!campo || !texto) return;
        if (!reemplazar && campo.value.trim() && campo.dataset.fuenteDireccion !== 'postali') return;
        if (id === 'estado') {
            actualizarSelect(campo, texto, 'postali');
            estadoActualDelFormulario = texto;
            actualizacionEstadoAutomatica = false;
        } else if (selectoresTerritoriales.includes(id)) {
            actualizarSelect(campo, texto, 'postali');
        } else {
            campo.value = texto;
            campo.dataset.fuenteDireccion = 'postali';
        }
    }

    function asignarDatoGuardado(id, valor) {
        const campo = document.getElementById(id);
        if (!campo) return;
        const texto = id === 'estado'
            ? (obtenerEstadoOficial(valor) || String(valor || '').trim())
            : String(valor || '');
        if (id === 'estado' || selectoresTerritoriales.includes(id)) actualizarSelect(campo, texto);
        else campo.value = texto;
        if (id === 'estado') estadoActualDelFormulario = texto;
    }

    async function obtenerSlugEstado(estadoNombre, slugPreferido = '') {
        if (slugPreferido) return slugPreferido;
        if (!estadosPostali) {
            const respuesta = await fetch(`${basePostali}/estados`, {headers: {Accept: 'application/json'}, mode: 'cors', credentials: 'omit'});
            if (!respuesta.ok) throw new Error('No fue posible cargar el catálogo de estados.');
            estadosPostali = (await respuesta.json()).estados || [];
        }
        const estadoOficial = obtenerEstadoOficial(estadoNombre);
        const coincidencia = estadosPostali.find((item) => obtenerEstadoOficial(item.nombre) === estadoOficial);
        if (coincidencia?.slug) return coincidencia.slug;
        return normalizarTextoGeografico(estadoOficial || estadoNombre).replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    }

    async function cargarMunicipiosEstado(estadoNombre, slugPreferido = '') {
        const estadoOficial = obtenerEstadoOficial(estadoNombre);
        if (!estadoOficial) return [];
        const slug = await obtenerSlugEstado(estadoOficial, slugPreferido);
        if (obtenerEstadoOficial(campoEstado.value) !== estadoOficial) return [];
        let municipios = municipiosPorEstado.get(slug);
        if (!municipios) {
            const respuesta = await fetch(`${basePostali}/estado/${encodeURIComponent(slug)}/municipios`, {headers: {Accept: 'application/json'}, mode: 'cors', credentials: 'omit'});
            if (!respuesta.ok) throw new Error('No fue posible cargar los municipios del estado.');
            municipios = (await respuesta.json()).municipios || [];
            municipiosPorEstado.set(slug, municipios);
        }
        if (obtenerEstadoOficial(campoEstado.value) !== estadoOficial) return [];
        estadoSlugActual = slug;
        municipiosEstadoActual = municipios;
        return municipios;
    }

    async function cargarAsentamientosMunicipio(estadoSlug, municipioSlug, estadoNombre, municipioNombre) {
        if (!estadoSlug || !municipioSlug) return [];
        const clave = `${estadoSlug}/${municipioSlug}`;
        let asentamientos = asentamientosPorMunicipio.get(clave);
        if (!asentamientos) {
            const respuesta = await fetch(`${basePostali}/municipio/${encodeURIComponent(estadoSlug)}/${encodeURIComponent(municipioSlug)}`, {headers: {Accept: 'application/json'}, mode: 'cors', credentials: 'omit'});
            if (!respuesta.ok) throw new Error('No fue posible cargar las opciones del municipio.');
            const datos = await respuesta.json();
            if (datos.truncated) municipiosConAsentamientosTruncados.add(clave);
            asentamientos = (datos.colonias || []).map((item) => ({
                ...item, estado: estadoNombre, estado_slug: estadoSlug,
                municipio: municipioNombre, municipio_slug: municipioSlug
            }));
            asentamientosPorMunicipio.set(clave, asentamientos);
        }
        if (estadoSlugActual !== estadoSlug || municipioSlugActual !== municipioSlug) return [];
        asentamientosMunicipioActual = asentamientos;
        asentamientosMunicipioTruncados = municipiosConAsentamientosTruncados.has(clave);
        if (asentamientosMunicipioTruncados) mostrarEstadoPostali('La lista del municipio es parcial; escribe para consultar más coincidencias.');
        return asentamientos;
    }

    function etiquetaOpcion(item, tipo) {
        if (tipo === 'municipio') {
            const estado = item.estado ? ` · ${item.estado}` : '';
            const total = item.total_asentamientos ? ` · ${item.total_asentamientos} asentamientos` : '';
            return `${item.nombre}${estado}${total}`;
        }
        if (tipo === 'colonia' && item.cp) return `${item.nombre} · CP ${item.cp}`;
        if (tipo === 'ciudad' && (item.municipio || item.estado)) return `${item.nombre} · ${[item.municipio, item.estado].filter(Boolean).join(', ')}`;
        return item.nombre || item.text || '';
    }

    function normalizarResultado(item, tipo) {
        const nombre = String(tipo === 'municipio'
            ? (item.municipio || item.nombre || '')
            : tipo === 'ciudad' ? (item.ciudad || item.nombre || '') : (item.nombre || '')).trim();
        return {
            id: nombre,
            text: nombre,
            nombre,
            tipo,
            cp: String(item.cp || ''),
            estado: item.estado || '',
            estado_slug: item.estado_slug || '',
            municipio: item.municipio || '',
            municipio_slug: item.municipio_slug || item.slug || '',
            ciudad: item.ciudad || '',
            asenta_slug: item.asenta_slug || '',
            contexto: etiquetaOpcion({...item, nombre}, tipo)
        };
    }

    async function buscarPostali(termino, tipo) {
        const url = new URL(`${basePostali}/search`);
        url.searchParams.set('q', termino);
        url.searchParams.set('limit', '50');
        const respuesta = await fetch(url, {headers: {Accept: 'application/json'}, mode: 'cors', credentials: 'omit'});
        if (!respuesta.ok) throw new Error('No fue posible consultar Postali.');
        const datos = await respuesta.json();
        const estadoElegido = obtenerEstadoOficial(campoEstado.value);
        const municipioElegido = normalizarTextoGeografico(document.getElementById('municipio').value);
        const ciudadElegida = normalizarTextoGeografico(document.getElementById('ciudad').value);
        const filtrados = (Array.isArray(datos.results) ? datos.results : []).filter((item) => {
            const coincideEstado = !estadoElegido || obtenerEstadoOficial(item.estado) === estadoElegido;
            const coincideMunicipio = !municipioElegido || normalizarTextoGeografico(item.municipio) === municipioElegido;
            const coincideCiudad = !ciudadElegida || !item.ciudad || normalizarTextoGeografico(item.ciudad) === ciudadElegida;
            if (!coincideEstado || (tipo === 'colonia' && !coincideMunicipio)) return false;
            if (tipo === 'colonia' && !coincideCiudad) return false;
            if (tipo === 'ciudad') return Boolean(item.ciudad) && normalizarTextoGeografico(item.ciudad).includes(normalizarTextoGeografico(termino));
            if (tipo === 'municipio') return Boolean(item.municipio) && normalizarTextoGeografico(item.municipio).includes(normalizarTextoGeografico(termino));
            return Boolean(item.nombre) && normalizarTextoGeografico(item.nombre).includes(normalizarTextoGeografico(termino));
        });
        if (tipo === 'ciudad') {
            const ciudadesUnicas = new Map();
            filtrados.forEach((item) => {
                if (!item.ciudad) return;
                const clave = `${normalizarTextoGeografico(item.estado)}|${normalizarTextoGeografico(item.municipio)}|${normalizarTextoGeografico(item.ciudad)}`;
                if (!ciudadesUnicas.has(clave)) ciudadesUnicas.set(clave, {...item, cp: '', asenta_slug: ''});
            });
            return Array.from(ciudadesUnicas.values());
        }
        if (tipo !== 'municipio') return filtrados;

        // /search devuelve un registro por asentamiento; agrupa por municipio y estado.
        const municipiosUnicos = new Map();
        filtrados.forEach((item) => {
            const clave = `${normalizarTextoGeografico(item.estado)}|${normalizarTextoGeografico(item.municipio)}`;
            if (item.estado && item.municipio && !municipiosUnicos.has(clave)) municipiosUnicos.set(clave, item);
        });
        return Array.from(municipiosUnicos.values());
    }

    async function obtenerOpciones(termino, tipo) {
        const consulta = normalizarTextoGeografico(termino);
        if (tipo === 'municipio' && campoEstado.value) {
            const municipios = await cargarMunicipiosEstado(campoEstado.value);
            const locales = municipios.filter((item) => normalizarTextoGeografico(item.nombre).includes(consulta));
            if (locales.length || consulta.length < 3) return locales.map((item) => normalizarResultado(item, tipo));
        }
        if (tipo === 'ciudad' && asentamientosMunicipioActual.length && (!asentamientosMunicipioTruncados || consulta.length < 3)) {
            const ciudades = [...new Set(asentamientosMunicipioActual.map((item) => String(item.ciudad || '').trim()).filter(Boolean))]
                .filter((nombre) => normalizarTextoGeografico(nombre).includes(consulta))
                .map((nombre) => normalizarResultado({
                    nombre,
                    municipio: document.getElementById('municipio').value,
                    municipio_slug: municipioSlugActual,
                    estado: campoEstado.value,
                    estado_slug: estadoSlugActual
                }, tipo));
            if (ciudades.length || !consulta) return ciudades;
        }
        if (tipo === 'colonia') {
            const fuente = codigoPostalConAsentamientos
                && codigoPostalConAsentamientos === campoCodigoPostal.value.trim()
                ? asentamientosCodigoPostal
                : asentamientosMunicipioActual;
            const ciudadElegida = normalizarTextoGeografico(document.getElementById('ciudad').value);
            const locales = fuente.filter((item) => {
                const coincideCiudad = !ciudadElegida || !item.ciudad || normalizarTextoGeografico(item.ciudad) === ciudadElegida;
                return coincideCiudad && normalizarTextoGeografico(item.nombre).includes(consulta);
            });
            if (locales.length || consulta.length < 3) return locales.map((item) => normalizarResultado(item, tipo));
        }
        if (consulta.length < (tipo === 'ciudad' ? 1 : 3)) return [];
        return (await buscarPostali(termino, tipo)).map((item) => normalizarResultado(item, tipo));
    }

    async function consultarCodigoPostal(codigo, opciones = {}) {
        if (!/^\d{5}$/.test(codigo)) return;
        if (consultaCodigoPostalActiva) consultaCodigoPostalActiva.abort();
        const controlador = new AbortController();
        consultaCodigoPostalActiva = controlador;
        ultimoCodigoPostalConsultado = codigo;
        mostrarEstadoPostali('Consultando el catálogo postal…');
        try {
            const respuesta = await fetch(`${basePostali}/cp/${encodeURIComponent(codigo)}`, {
                headers: {Accept: 'application/json'}, mode: 'cors', credentials: 'omit', signal: controlador.signal
            });
            if (!respuesta.ok) throw new Error(respuesta.status === 404 ? 'El CP no aparece en el catálogo.' : 'El servicio postal no está disponible.');
            const datos = await respuesta.json();
            if (campoCodigoPostal.value.trim() !== codigo) return;
            asentamientosCodigoPostal = (datos.asentamientos || []).map((item) => ({
                ...item, cp: datos.cp || codigo, estado: datos.estado || item.estado,
                municipio: datos.municipio || item.municipio, estado_slug: datos.estado_slug || item.estado_slug,
                municipio_slug: datos.municipio_slug || item.municipio_slug
            }));
            codigoPostalConAsentamientos = codigo;
            const coloniaGuardada = normalizarTextoGeografico(document.getElementById('colonia').value);
            const elegido = opciones.asentamiento
                ? asentamientosCodigoPostal.find((item) => item.asenta_slug && item.asenta_slug === opciones.asentamiento.asenta_slug)
                    || asentamientosCodigoPostal.find((item) => item.nombre === opciones.asentamiento.nombre)
                : asentamientosCodigoPostal.find((item) => normalizarTextoGeografico(item.nombre) === coloniaGuardada);
            asignarDatoPostali('estado', datos.estado, opciones.reemplazar);
            asignarDatoPostali('municipio', datos.municipio, opciones.reemplazar);
            const estadoApi = obtenerEstadoOficial(datos.estado);
            if (estadoApi && estadoApi === obtenerEstadoOficial(campoEstado.value)) {
                await cargarMunicipiosEstado(estadoApi, datos.estado_slug);
                if (datos.municipio_slug) {
                    municipioSlugActual = datos.municipio_slug;
                    await cargarAsentamientosMunicipio(estadoSlugActual, municipioSlugActual, estadoApi, datos.municipio);
                }
            }
            const ciudadesDisponibles = [...new Set(asentamientosCodigoPostal.map((item) => String(item.ciudad || '').trim()).filter(Boolean))];
            const ciudad = elegido?.ciudad || opciones.ciudadSeleccionada
                || (ciudadesDisponibles.length === 1 ? ciudadesDisponibles[0] : '');
            if (ciudad) asignarDatoPostali('ciudad', ciudad, opciones.reemplazar);
            else if (opciones.limpiarCiudadSiFalta) asignarDatoGuardado('ciudad', '');
            if (elegido) asignarDatoPostali('colonia', elegido.nombre, opciones.reemplazar);
            else if (asentamientosCodigoPostal.length === 1) asignarDatoPostali('colonia', asentamientosCodigoPostal[0].nombre, opciones.reemplazar);
            const cantidad = asentamientosCodigoPostal.length;
            mostrarEstadoPostali(cantidad > 1 && !elegido
                ? `CP encontrado con ${cantidad} colonias. Puedes seleccionar una o capturarla manualmente.`
                : 'Datos postales cargados. Ciudad/localidad solo se muestra cuando Postali proporciona el dato.');
        } catch (error) {
            if (error.name !== 'AbortError' && campoCodigoPostal.value.trim() === codigo) mostrarEstadoPostali(`${error.message} Completa los demás campos manualmente; ciudad/localidad depende de Postali.`, 'error');
        } finally {
            if (consultaCodigoPostalActiva === controlador) consultaCodigoPostalActiva = null;
        }
    }

    async function aplicarDireccionServicom() {
        if (consultaCodigoPostalActiva) consultaCodigoPostalActiva.abort();
        direccionServicomActiva = true;
        campoTipoDireccion.value = direccionServicom.tipo;
        document.getElementById('alias').value = direccionServicom.alias;
        campoCodigoPostal.value = direccionServicom.codigo_postal;
        asignarDatoPostali('estado', direccionServicom.estado, true);
        asignarDatoPostali('municipio', direccionServicom.municipio, true);
        asignarDatoPostali('ciudad', direccionServicom.ciudad, true);
        asignarDatoPostali('colonia', direccionServicom.colonia, true);
        document.getElementById('calle').value = direccionServicom.calle;
        document.getElementById('numero_exterior').value = direccionServicom.numero_exterior;
        document.getElementById('numero_interior').value = direccionServicom.numero_interior;
        document.getElementById('pais').value = direccionServicom.pais;
        await consultarCodigoPostal(direccionServicom.codigo_postal, {
            asentamiento: {nombre: direccionServicom.colonia, asenta_slug: direccionServicom.asenta_slug},
            reemplazar: true
        });
    }

    function limpiarDireccionServicomSiNoSeModifico() {
        if (!direccionServicomActiva) return;
        const valores = {
            alias: direccionServicom.alias,
            codigo_postal: direccionServicom.codigo_postal,
            estado: direccionServicom.estado,
            municipio: direccionServicom.municipio,
            ciudad: direccionServicom.ciudad,
            colonia: direccionServicom.colonia,
            calle: direccionServicom.calle,
            numero_exterior: direccionServicom.numero_exterior
        };
        Object.entries(valores).forEach(([id, valor]) => {
            const campo = document.getElementById(id);
            if (campo && normalizarTextoGeografico(campo.value) === normalizarTextoGeografico(valor)) {
                asignarDatoGuardado(id, '');
            }
        });
        direccionServicomActiva = false;
        if (consultaCodigoPostalActiva) consultaCodigoPostalActiva.abort();
        ultimoCodigoPostalConsultado = '';
        asentamientosCodigoPostal = [];
        codigoPostalConAsentamientos = '';
        estadoSlugActual = '';
        municipiosEstadoActual = [];
        municipioSlugActual = '';
        asentamientosMunicipioActual = [];
    }

    function limpiarDependientes(ids) {
        ids.forEach((id) => asignarDatoGuardado(id, ''));
    }

    function inicializarSelect2(campo, tipo) {
        jQuery(campo).select2({
            width: '100%',
            placeholder: `Escribe o selecciona ${tipo === 'municipio' ? 'un municipio o alcaldía' : tipo === 'ciudad' ? 'una ciudad o localidad' : 'una colonia'}`,
            allowClear: true,
            tags: true,
            minimumInputLength: 0,
            maximumInputLength: 150,
            createTag: (params) => {
                const texto = String(params.term || '').trim();
                if (!texto) return null;
                return {id: texto, text: `Usar “${texto}” (captura manual)`, nombre: texto, tipo, manual: true};
            },
            ajax: {
                delay: tipo === 'ciudad' ? 300 : 250,
                transport: (params, success, failure) => {
                    let activo = true;
                    obtenerOpciones(params.data.term || '', tipo)
                        .then((results) => { if (activo) success({results}); })
                        .catch((error) => { if (activo) failure(error); });
                    return {abort: () => { activo = false; }};
                },
                processResults: (datos) => datos
            },
            templateResult: (item) => {
                if (item.loading) return item.text;
                const nodo = document.createElement('span');
                nodo.textContent = item.contexto || item.text;
                return jQuery(nodo);
            },
            templateSelection: (item) => item.nombre || item.text || item.id,
            language: {
                inputTooShort: () => 'Escribe para buscar o captura el dato manualmente',
                noResults: () => 'Sin coincidencias. Puedes conservar el dato escrito.',
                searching: () => 'Buscando…'
            }
        });

        jQuery(campo).on('select2:select', async (evento) => {
            const item = evento.params.data;
            const nombre = String(item.nombre || item.text || '').trim();
            actualizarSelect(campo, nombre, item.manual ? '' : 'postali');
            if (tipo === 'municipio') {
                const estadoResultado = obtenerEstadoOficial(item.estado);
                const cambioEstado = Boolean(estadoResultado)
                    && normalizarTextoGeografico(estadoResultado) !== normalizarTextoGeografico(campoEstado.value);
                const cambio = cambioEstado
                    || normalizarTextoGeografico(nombre) !== normalizarTextoGeografico(municipioSeleccionadoAnterior);
                if (estadoResultado) {
                    actualizarSelect(campoEstado, estadoResultado, 'postali');
                    estadoActualDelFormulario = estadoResultado;
                    estadoSlugActual = item.estado_slug || '';
                    try {
                        await cargarMunicipiosEstado(estadoResultado, item.estado_slug || '');
                    } catch (error) {
                        mostrarEstadoPostali(`${error.message} Puedes completar los datos manualmente.`, 'error');
                    }
                } else if (campoEstado.value) {
                    try { await cargarMunicipiosEstado(campoEstado.value); } catch (error) { /* la captura manual sigue habilitada */ }
                }
                municipioSeleccionadoAnterior = nombre;
                municipioSlugActual = item.municipio_slug || item.slug || '';
                if (cambio) {
                    limpiarDependientes(['codigo_postal', 'ciudad', 'colonia']);
                    asentamientosCodigoPostal = [];
                    codigoPostalConAsentamientos = '';
                    asentamientosMunicipioActual = [];
                }
                if (municipioSlugActual && estadoSlugActual) {
                    try {
                        await cargarAsentamientosMunicipio(estadoSlugActual, municipioSlugActual, campoEstado.value, nombre);
                        const ciudades = [...new Set(asentamientosMunicipioActual.map((asentamiento) => String(asentamiento.ciudad || '').trim()).filter(Boolean))];
                        if (!document.getElementById('ciudad').value && ciudades.length === 1) asignarDatoPostali('ciudad', ciudades[0]);
                        mostrarEstadoPostali(ciudades.length
                            ? `Opciones de colonia de ${nombre} cargadas; ciudad/localidad se completa solo si Postali la proporciona.`
                            : `Postali no informa ciudad/localidad para ${nombre}; el campo quedará vacío. Se cargaron ${asentamientosMunicipioActual.length} colonias.`);
                    } catch (error) { mostrarEstadoPostali(`${error.message} Puedes completar los demás campos manualmente.`, 'error'); }
                } else if (item.manual) {
                    mostrarEstadoPostali('Municipio guardado. Ciudad/localidad solo se mostrará cuando Postali proporcione ese dato.');
                }
            } else if (tipo === 'ciudad') {
                const estadoResultado = obtenerEstadoOficial(item.estado);
                const cambioPadre = (estadoResultado && normalizarTextoGeografico(estadoResultado) !== normalizarTextoGeografico(campoEstado.value))
                    || (item.municipio && normalizarTextoGeografico(item.municipio) !== normalizarTextoGeografico(document.getElementById('municipio').value));
                if (cambioPadre || normalizarTextoGeografico(nombre) !== normalizarTextoGeografico(ciudadSeleccionadaAnterior)) {
                    limpiarDependientes(['codigo_postal', 'colonia']);
                    asentamientosCodigoPostal = [];
                    codigoPostalConAsentamientos = '';
                }
                if (estadoResultado) {
                    actualizarSelect(campoEstado, estadoResultado, 'postali');
                    estadoActualDelFormulario = estadoResultado;
                    estadoSlugActual = item.estado_slug || '';
                    try { await cargarMunicipiosEstado(estadoResultado, item.estado_slug || ''); }
                    catch (error) { mostrarEstadoPostali(`${error.message} Puedes completar los datos manualmente.`, 'error'); }
                }
                if (item.municipio) {
                    actualizarSelect(document.getElementById('municipio'), item.municipio, 'postali');
                    municipioSeleccionadoAnterior = item.municipio;
                    municipioSlugActual = item.municipio_slug || '';
                    if (estadoSlugActual && municipioSlugActual) {
                        try {
                            await cargarAsentamientosMunicipio(estadoSlugActual, municipioSlugActual, campoEstado.value, item.municipio);
                        } catch (error) { mostrarEstadoPostali(`${error.message} Puedes completar los datos manualmente.`, 'error'); }
                    }
                }
                actualizarSelect(campo, nombre, 'postali');
                ciudadSeleccionadaAnterior = nombre;
                if (item.cp) {
                    campoCodigoPostal.value = item.cp;
                    await consultarCodigoPostal(item.cp, {ciudadSeleccionada: nombre, reemplazar: true});
                } else if (municipioSlugActual && !asentamientosMunicipioTruncados) {
                    const codigos = [...new Set(asentamientosMunicipioActual
                        .filter((asentamiento) => normalizarTextoGeografico(asentamiento.ciudad) === normalizarTextoGeografico(nombre))
                        .map((asentamiento) => String(asentamiento.cp || '').trim()).filter(Boolean))];
                    if (codigos.length === 1) {
                        campoCodigoPostal.value = codigos[0];
                        await consultarCodigoPostal(codigos[0], {ciudadSeleccionada: nombre, reemplazar: true});
                    }
                }
            } else {
                if (item.estado) asignarDatoPostali('estado', item.estado, true);
                if (item.municipio) {
                    asignarDatoPostali('municipio', item.municipio, true);
                    municipioSeleccionadoAnterior = item.municipio;
                    municipioSlugActual = item.municipio_slug || '';
                }
                if (item.ciudad) {
                    asignarDatoPostali('ciudad', item.ciudad, true);
                    ciudadSeleccionadaAnterior = item.ciudad;
                } else {
                    asignarDatoGuardado('ciudad', '');
                    ciudadSeleccionadaAnterior = '';
                }
                if (item.cp) {
                    campoCodigoPostal.value = item.cp;
                    await consultarCodigoPostal(item.cp, {asentamiento: item, ciudadSeleccionada: item.ciudad, reemplazar: true});
                }
            }
        });

        jQuery(campo).on('select2:clear', () => {
            delete campo.dataset.fuenteDireccion;
            if (tipo === 'municipio') {
                municipioSlugActual = '';
                asentamientosMunicipioActual = [];
                municipioSeleccionadoAnterior = '';
                limpiarDependientes(['codigo_postal', 'ciudad', 'colonia']);
            } else if (tipo === 'ciudad') {
                ciudadSeleccionadaAnterior = '';
                limpiarDependientes(['codigo_postal', 'colonia']);
            } else limpiarDependientes(['codigo_postal']);
        });
    }

    let municipioSeleccionadoAnterior = '';
    let ciudadSeleccionadaAnterior = '';

    campoCodigoPostal.addEventListener('input', () => {
        const digitos = campoCodigoPostal.value.replace(/\D/g, '').slice(0, 5);
        if (campoCodigoPostal.value !== digitos) campoCodigoPostal.value = digitos;
        if (ultimoCodigoPostalConsultado && ultimoCodigoPostalConsultado !== digitos) {
            asentamientosCodigoPostal = [];
            codigoPostalConAsentamientos = '';
            ['estado', 'municipio', 'ciudad', 'colonia'].forEach((id) => {
                const campo = document.getElementById(id);
                if (campo?.dataset.fuenteDireccion === 'postali') asignarDatoGuardado(id, '');
            });
            mostrarEstadoPostali('Cambió el CP. Verifica los datos territoriales precargados.');
            ultimoCodigoPostalConsultado = '';
        }
        delete campoCodigoPostal.dataset.fuenteDireccion;
    });
    campoCodigoPostal.addEventListener('change', () => consultarCodigoPostal(campoCodigoPostal.value.trim()));
    campoCodigoPostal.addEventListener('blur', () => consultarCodigoPostal(campoCodigoPostal.value.trim()));

    if (window.jQuery && jQuery.fn.select2) {
        jQuery(campoEstado).select2({
            width: '100%', placeholder: 'Escribe o selecciona un estado', minimumResultsForSearch: 0,
            allowClear: true, language: {noResults: () => 'No se encontró un estado con ese nombre'}
        });
        selectoresTerritoriales.forEach((id) => inicializarSelect2(document.getElementById(id), id));
    }

    campoTipoDireccion.addEventListener('change', () => {
        if (campoTipoDireccion.value === direccionServicom.tipo) {
            aplicarDireccionServicom().catch((error) => {
                mostrarEstadoPostali(`${error.message} Los datos base de Instalaciones Servicom están precargados.`, 'error');
            });
        } else {
            limpiarDireccionServicomSiNoSeModifico();
        }
    });

    estadoActualDelFormulario = obtenerEstadoOficial(campoEstado.value);
    campoEstado.addEventListener('change', () => {
        if (actualizacionEstadoAutomatica) return;
        const nuevoEstado = obtenerEstadoOficial(campoEstado.value);
        if (nuevoEstado !== estadoActualDelFormulario) {
            limpiarDependientes(['codigo_postal', 'municipio', 'ciudad', 'colonia']);
            estadoSlugActual = '';
            municipioSlugActual = '';
            municipiosEstadoActual = [];
            asentamientosMunicipioActual = [];
            asentamientosCodigoPostal = [];
            codigoPostalConAsentamientos = '';
        }
        estadoActualDelFormulario = nuevoEstado;
        delete campoEstado.dataset.fuenteDireccion;
        if (nuevoEstado) cargarMunicipiosEstado(nuevoEstado).then(() => mostrarEstadoPostali(`Municipios de ${nuevoEstado} disponibles. Escribe para filtrar o captura uno manualmente.`))
            .catch((error) => mostrarEstadoPostali(`${error.message} Puedes continuar con captura manual.`, 'error'));
    });

    async function cargarDireccionParaEditar() {
        const direccionId = document.getElementById('direccion_id').value;
        const empresaId = new URLSearchParams(window.location.search).get('empresa_id');
        if (!direccionId || !empresaId) return;
        try {
            const respuesta = await fetch('../backend/empresas/query_detalle_empresa.php', {method: 'POST', body: empresaId, credentials: 'same-origin'});
            if (!respuesta.ok) throw new Error('No fue posible cargar la empresa.');
            const datos = await respuesta.json();
            const direccion = (datos.direcciones || []).find((item) => String(item.id) === String(direccionId));
            if (!direccion) throw new Error('Dirección no encontrada.');
            ['tipo_direccion', 'alias', 'calle', 'numero_exterior', 'numero_interior', 'colonia', 'municipio', 'estado', 'codigo_postal', 'pais', 'localidad', 'entre_calles', 'referencia', 'enlace_maps'].forEach((id) => {
                asignarDatoGuardado(id, direccion[id] || (id === 'pais' ? 'México' : ''));
            });
            asignarDatoGuardado('ciudad', '');
            direccionServicomActiva = direccion.tipo_direccion === direccionServicom.tipo;
            municipioSeleccionadoAnterior = direccion.municipio || '';
            ciudadSeleccionadaAnterior = direccion.ciudad || '';
            document.getElementById('es_principal').checked = Number(direccion.es_principal) === 1;
            document.getElementById('direccion_version').value = direccion.version || '';
            document.getElementById('titulo_direccion').textContent = 'Editar dirección';
            if (/^\d{5}$/.test(campoCodigoPostal.value.trim())) await consultarCodigoPostal(campoCodigoPostal.value.trim());
            if (campoEstado.value) {
                const municipios = await cargarMunicipiosEstado(campoEstado.value);
                const municipio = municipios.find((item) => normalizarTextoGeografico(item.nombre) === normalizarTextoGeografico(direccion.municipio));
                if (municipio) {
                    municipioSlugActual = municipio.slug;
                    municipioSeleccionadoAnterior = municipio.nombre;
                    await cargarAsentamientosMunicipio(estadoSlugActual, municipio.slug, campoEstado.value, municipio.nombre);
                }
            }
        } catch (error) {
            document.getElementById('titulo_direccion').textContent = 'No fue posible cargar la dirección';
            mostrarEstadoPostali('No se pudo cargar la dirección. Vuelve a la empresa e inténtalo de nuevo.', 'error');
        }
    }

    cargarDireccionParaEditar();
}
