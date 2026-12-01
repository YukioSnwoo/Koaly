/*
 * Impresora térmica directa (ESC/POS) para la caja.
 *
 * Además de la ventana de impresión del navegador (que necesita el driver de la
 * impresora instalado en la computadora), la caja puede mandar el ticket directo a
 * una térmica genérica de 58 u 80 mm, sin driver:
 *   - usb:   cable USB, con WebUSB.
 *   - serie: Bluetooth ya emparejado en la computadora (aparece como puerto serie)
 *            o un adaptador USB-serie, con Web Serial.
 *   - local: el programa Koaly Impresora instalado en la Mac (impresora-mac/), que
 *            recibe los bytes en https://127.0.0.1:17777 y los manda por Bluetooth.
 *            Es el que sirve en Safari.
 * usb y serie solo existen en Chrome y Edge, y solo en https o localhost.
 *
 * El ticket llega como una lista de renglones (los arma cajero/index.php) y aquí se
 * convierte en comandos ESC/POS: texto en columnas de ancho fijo (32 en 58 mm,
 * 48 en 80 mm), negritas y letra doble. Los acentos van en la página de códigos
 * PC850; si la impresora no la tiene, la opción "sin acentos" los quita.
 *
 * La configuración es de la computadora, no del usuario: se guarda en localStorage.
 */
(function () {
    'use strict';

    const CLAVE_CONFIG = 'koaly-impresora';
    const CONFIG_INICIAL = { modo: 'navegador', ancho: 80, sinAcentos: false, baudios: 9600, dispositivo: null };
    const COLUMNAS = { 58: 32, 80: 48 };     // letra A (12×24 puntos): 384 y 576 puntos de ancho
    const SPP = '00001101-0000-1000-8000-00805f9b34fb';   // puerto serie por Bluetooth clásico
    const URL_LOCAL = 'https://127.0.0.1:17777';            // impresora-mac/koaly_impresora.py

    const ESC = 0x1b, GS = 0x1d, FS = 0x1c, LF = 0x0a;

    class ErrorImpresora extends Error {
        constructor(codigo, detalle = '') {
            super(detalle || codigo);
            this.codigo = codigo;
        }
    }

    const hayNavegador = typeof navigator !== 'undefined';
    const soporta = (modo) => modo === 'navegador'
        || (modo === 'usb' && hayNavegador && 'usb' in navigator)
        || (modo === 'serie' && hayNavegador && 'serial' in navigator)
        || (modo === 'local' && typeof fetch === 'function');

    /* ---------- Configuración ---------- */
    function leerConfig() {
        try {
            const guardada = JSON.parse(localStorage.getItem(CLAVE_CONFIG) || 'null');
            const config = { ...CONFIG_INICIAL, ...(guardada || {}) };
            if (!COLUMNAS[config.ancho]) config.ancho = CONFIG_INICIAL.ancho;
            return config;
        } catch (e) {
            return { ...CONFIG_INICIAL };
        }
    }

    function guardarConfig(cambios) {
        const anterior = leerConfig();
        const config = { ...anterior, ...cambios };
        // Otro modo u otra velocidad: la conexión abierta ya no sirve
        if (conexion && (config.modo !== anterior.modo || config.baudios !== anterior.baudios)) desconectar();
        try { localStorage.setItem(CLAVE_CONFIG, JSON.stringify(config)); } catch (e) { /* sin almacenamiento: dura lo que la página */ }
        return config;
    }

    /* ---------- Texto a bytes (PC850) ---------- */
    const PC850 = {
        'Ç': 0x80, 'ü': 0x81, 'é': 0x82, 'â': 0x83, 'ä': 0x84, 'à': 0x85, 'ç': 0x87, 'ê': 0x88,
        'ë': 0x89, 'è': 0x8a, 'ï': 0x8b, 'î': 0x8c, 'ì': 0x8d, 'Ä': 0x8e, 'É': 0x90, 'ô': 0x93,
        'ö': 0x94, 'ò': 0x95, 'û': 0x96, 'ù': 0x97, 'Ö': 0x99, 'Ü': 0x9a, '£': 0x9c, '×': 0x9e,
        'á': 0xa0, 'í': 0xa1, 'ó': 0xa2, 'ú': 0xa3, 'ñ': 0xa4, 'Ñ': 0xa5, 'ª': 0xa6, 'º': 0xa7,
        '¿': 0xa8, '¡': 0xad, '«': 0xae, '»': 0xaf, 'Á': 0xb5, 'Â': 0xb6, 'À': 0xb7, 'Ê': 0xd2,
        'Ë': 0xd3, 'È': 0xd4, 'Í': 0xd6, 'Î': 0xd7, 'Ï': 0xd8, 'Ó': 0xe0, 'Ô': 0xe2, 'Ò': 0xe3,
        'Ú': 0xe9, 'Û': 0xea, 'Ù': 0xeb, '°': 0xf8, '·': 0xfa,
    };
    // Signos que no están en la impresora: su equivalente en ASCII
    const EQUIVALENTES = {
        '−': '-', '–': '-', '—': '-', '‘': "'", '’': "'", '“': '"', '”': '"', '…': '...',
        '€': 'EUR', ' ': ' ', ' ': ' ', '•': '*',
    };

    // Un carácter impreso ocupa una columna: se normaliza antes de medir y cortar
    function normalizar(texto, sinAcentos) {
        let limpio = '';
        for (const c of String(texto ?? '').normalize('NFC')) {
            if (c.charCodeAt(0) < 0x80) { limpio += c; continue; }
            if (EQUIVALENTES[c] !== undefined) { limpio += EQUIVALENTES[c]; continue; }
            if (!sinAcentos && PC850[c] !== undefined) { limpio += c; continue; }
            if (c === '¿' || c === '¡') continue;                       // sin acentos: se omiten
            const base = c.normalize('NFD').replace(/[̀-ͯ]/g, '');
            limpio += (base.length === 1 && base.charCodeAt(0) < 0x80) ? base : '?';
        }
        return limpio;
    }

    // Texto ya normalizado: un byte por carácter
    const bytesDe = (texto) => Array.from(texto, c => c.charCodeAt(0) < 0x80 ? c.charCodeAt(0) : PC850[c]);

    /* ---------- Acomodo en columnas ---------- */
    // Corta en palabras; una palabra más larga que el renglón (una URL) se parte
    function cortar(texto, ancho) {
        const renglones = [];
        for (const parrafo of texto.split('\n')) {
            let actual = '';
            for (let palabra of parrafo.split(/\s+/).filter(Boolean)) {
                while (palabra.length > ancho) {
                    if (actual) { renglones.push(actual); actual = ''; }
                    renglones.push(palabra.slice(0, ancho));
                    palabra = palabra.slice(ancho);
                }
                if (!actual) actual = palabra;
                else if (actual.length + 1 + palabra.length <= ancho) actual += ' ' + palabra;
                else { renglones.push(actual); actual = palabra; }
            }
            renglones.push(actual);
        }
        return renglones;
    }

    // Izquierda y derecha en el mismo renglón; si no caben, la izquierda se corta
    // y la derecha va al final del último pedazo (o abajo, alineada a la derecha)
    function columnas(izq, der, ancho, sangria = 0) {
        const pre = ' '.repeat(sangria);
        const util = ancho - sangria;
        if (!der) return cortar(izq, util).map(r => pre + r);
        if (der.length >= util) return [...(izq ? cortar(izq, util).map(r => pre + r) : []), der.padStart(ancho)];

        const pedazos = izq ? cortar(izq, util) : [''];
        const ultimo = pedazos.pop();
        const salida = pedazos.map(r => pre + r);
        if (ultimo.length + 1 + der.length <= util) {
            salida.push(pre + ultimo + ' '.repeat(util - ultimo.length - der.length) + der);
        } else {
            salida.push(pre + ultimo, der.padStart(ancho));
        }
        return salida;
    }

    /* ---------- Renglones a ESC/POS ---------- */
    // Mismos nombres de estilo que las clases del ticket en HTML
    const NEGRITA = ['marca', 'sucursal', 'titulo-ticket', 'destacado', 'total', 'gracias'];
    const CON_ESPACIO_ANTES = ['gracias', 'opciones', 'aviso-privacidad'];

    function bytesTicket(renglones, config = leerConfig()) {
        const ancho = COLUMNAS[config.ancho] || COLUMNAS[80];
        const sinAcentos = !!config.sinAcentos;
        const salida = [];
        const poner = (...b) => { for (const x of b) salida.push(x); };
        const texto = (t) => poner(...bytesDe(t), LF);

        const estilo = (nombre, alineacion) => {
            poner(ESC, 0x61, alineacion);                                    // ESC a: 0 izq, 1 centro
            poner(ESC, 0x45, NEGRITA.includes(nombre) ? 1 : 0);              // ESC E: negrita
            // GS !: 0x11 doble ancho y alto (marca), 0x01 doble alto (total, sin perder columnas)
            poner(GS, 0x21, nombre === 'marca' ? 0x11 : nombre === 'total' ? 0x01 : 0x00);
        };

        // ESC @ reinicia; FS . apaga el modo chino de muchas clónicas; ESC t 2 = PC850
        poner(ESC, 0x40, FS, 0x2e, ESC, 0x74, sinAcentos ? 0 : 2);

        for (const r of renglones) {
            const n = (t) => normalizar(t, sinAcentos);
            switch (r.tipo) {
                case 'linea':
                    estilo('', 0);
                    texto('-'.repeat(ancho));
                    break;
                case 'centro':
                case 'marca': {
                    const nombre = r.tipo === 'marca' ? 'marca' : (r.estilo || '');
                    if (CON_ESPACIO_ANTES.includes(nombre)) poner(LF);
                    estilo(nombre, 1);
                    cortar(n(r.texto), nombre === 'marca' ? Math.floor(ancho / 2) : ancho).forEach(texto);
                    break;
                }
                case 'fila':
                    estilo(r.estilo || '', 0);
                    columnas(n(r.izq), n(r.der), ancho, r.estilo === 'sub' ? 2 : 0).forEach(texto);
                    break;
                case 'producto':
                    estilo('destacado', 0);
                    cortar(n(r.nombre), ancho).forEach(texto);
                    estilo('', 0);
                    columnas(n(r.izq), n(r.der), ancho, 2).forEach(texto);
                    break;
                case 'firma':
                    estilo('', 1);
                    poner(LF, LF, LF);
                    texto('_'.repeat(ancho - 6));
                    cortar(n(r.texto), ancho).forEach(texto);
                    break;
            }
        }

        // Papel suficiente para cortar a mano; GS V 1 corta si la impresora tiene cuchilla
        estilo('', 0);
        poner(ESC, 0x64, 4, GS, 0x56, 0x01);
        return new Uint8Array(salida);
    }

    /* ---------- Conexión ---------- */
    let conexion = null;   // { modo, nombre, enviar(bytes), cerrar() }

    const pausa = (ms) => new Promise(r => setTimeout(r, ms));

    async function abrirUsb(dispositivo) {
        try {
            if (!dispositivo.opened) await dispositivo.open();
            if (dispositivo.configuration === null) await dispositivo.selectConfiguration(1);
        } catch (e) {
            throw new ErrorImpresora('usb_ocupada', e.message);
        }

        // La interfaz con salida "bulk"; primero la de clase impresora (7)
        const opciones = [];
        for (const interfaz of dispositivo.configuration.interfaces) {
            for (const alterna of interfaz.alternates) {
                const salida = alterna.endpoints.find(e => e.direction === 'out' && e.type === 'bulk');
                if (salida) opciones.push({ interfaz, alterna, salida });
            }
        }
        opciones.sort((a, b) => (b.alterna.interfaceClass === 7) - (a.alterna.interfaceClass === 7));
        if (!opciones.length) throw new ErrorImpresora('usb_sin_salida');

        const { interfaz, alterna, salida } = opciones[0];
        try {
            if (!interfaz.claimed) await dispositivo.claimInterface(interfaz.interfaceNumber);
            if (interfaz.alternates.length > 1) {
                await dispositivo.selectAlternateInterface(interfaz.interfaceNumber, alterna.alternateSetting);
            }
        } catch (e) {
            // En Windows el driver de impresora del sistema se queda con ella
            throw new ErrorImpresora('usb_ocupada', e.message);
        }

        return {
            modo: 'usb',
            confirmada: true,   // el navegador la abrió: está conectada
            nombre: dispositivo.productName || `USB ${hex(dispositivo.vendorId)}:${hex(dispositivo.productId)}`,
            dispositivo,
            async enviar(bytes) {
                for (let i = 0; i < bytes.length; i += 4096) {
                    const r = await dispositivo.transferOut(salida.endpointNumber, bytes.subarray(i, i + 4096));
                    if (r.status !== 'ok') throw new ErrorImpresora('envio', r.status);
                }
            },
            async cerrar() {
                try { await dispositivo.close(); } catch (e) { /* ya estaba cerrada */ }
            },
        };
    }

    async function abrirSerie(puerto, baudios) {
        if (!puerto.writable) {
            try {
                await puerto.open({ baudRate: Number(baudios) || 9600 });
            } catch (e) {
                if (e.name !== 'InvalidStateError') throw new ErrorImpresora('serie_ocupada', e.message);   // ya abierto: sirve
            }
        }
        const info = puerto.getInfo();
        return {
            modo: 'serie',
            // Un adaptador USB-serie existe solo si está conectado; un puerto Bluetooth, aunque esté apagada
            confirmada: !!info.usbVendorId,
            nombre: info.bluetoothServiceClassId ? 'Bluetooth'
                : info.usbVendorId ? `USB ${hex(info.usbVendorId)}:${hex(info.usbProductId)}`
                : 'Puerto serie',
            puerto,
            async enviar(bytes) {
                const escritor = puerto.writable.getWriter();
                try {
                    // Por Bluetooth el búfer de la impresora es chico: pedazos con una pausa
                    for (let i = 0; i < bytes.length; i += 512) {
                        await escritor.write(bytes.subarray(i, i + 512));
                        await pausa(30);
                    }
                } finally {
                    escritor.releaseLock();
                }
            },
            async cerrar() {
                try { await puerto.close(); } catch (e) { /* ya estaba cerrado */ }
            },
        };
    }

    // El programa local: se pregunta si está corriendo y si ve la impresora
    async function abrirLocal() {
        const pedir = async (ruta, opciones = {}) => {
            let respuesta;
            try {
                respuesta = await fetch(URL_LOCAL + ruta, { cache: 'no-store', signal: AbortSignal.timeout(25000), ...opciones });
            } catch (e) {
                throw new ErrorImpresora('local_sin_programa', e.message);
            }
            const datos = await respuesta.json().catch(() => ({}));
            if (!respuesta.ok || !datos.ok) throw new ErrorImpresora(datos.error === 'origen' ? 'local_sin_programa' : (datos.error || 'envio'));
            return datos;
        };

        const estado = await pedir('/estado', { signal: AbortSignal.timeout(3000) });
        if (!estado.puerto) throw new ErrorImpresora('local_sin_impresora');
        return {
            modo: 'local',
            nombre: estado.puerto.replace(/^\/dev\/(cu|tty)\./, ''),
            // Por USB la Mac solo la ve si está conectada y prendida; por Bluetooth el
            // puerto sigue ahí aunque esté apagada, así que no se puede confirmar
            confirmada: estado.tipo === 'usb',
            async enviar(bytes) {
                await pedir('/imprimir', { method: 'POST', headers: { 'Content-Type': 'application/octet-stream' }, body: bytes });
            },
            async cerrar() { /* nada que cerrar: cada ticket es una petición */ },
        };
    }

    const hex = (n) => (n ?? 0).toString(16).padStart(4, '0');

    function identidad(modo, objeto) {
        if (modo === 'usb') {
            return { vendorId: objeto.vendorId, productId: objeto.productId, serialNumber: objeto.serialNumber || null };
        }
        const { usbVendorId = null, usbProductId = null, bluetoothServiceClassId = null } = objeto.getInfo();
        return { usbVendorId, usbProductId, bluetoothServiceClassId };
    }

    const mismaIdentidad = (a, b) => !!a && !!b && Object.keys(a).every(k => a[k] === b[k]);

    // Pide elegir la impresora (necesita un clic del usuario) y se conecta
    async function elegir() {
        const config = leerConfig();
        if (config.modo === 'navegador') return null;
        if (!soporta(config.modo)) throw new ErrorImpresora('sin_soporte');
        if (config.modo === 'local') {
            await desconectar();
            conexion = await abrirLocal();
            return conexion.nombre;
        }

        let objeto;
        try {
            objeto = config.modo === 'usb'
                ? await navigator.usb.requestDevice({ filters: [] })
                : await navigator.serial.requestPort({ allowedBluetoothServiceClassIds: [SPP] });
        } catch (e) {
            if (e.name === 'NotFoundError' || e.name === 'AbortError') throw new ErrorImpresora('cancelado');
            throw new ErrorImpresora('sin_soporte', e.message);
        }

        await desconectar();
        conexion = config.modo === 'usb' ? await abrirUsb(objeto) : await abrirSerie(objeto, config.baudios);
        guardarConfig({ dispositivo: identidad(config.modo, objeto) });
        return conexion.nombre;
    }

    // Sin clic: vuelve a abrir la que ya se había elegido en esta computadora.
    // Si ya se está abriendo (al cargar la caja y al imprimir a la vez), se espera esa.
    let abriendo = null;
    function reconectar() {
        if (!abriendo) abriendo = abrirElegida().finally(() => { abriendo = null; });
        return abriendo;
    }

    async function abrirElegida() {
        const config = leerConfig();
        if (config.modo === 'navegador' || !soporta(config.modo)) return null;
        if (conexion && conexion.modo === config.modo) return conexion.nombre;
        if (config.modo === 'local') {
            conexion = await abrirLocal();
            return conexion.nombre;
        }

        const permitidos = config.modo === 'usb' ? await navigator.usb.getDevices() : await navigator.serial.getPorts();
        const objeto = permitidos.find(p => mismaIdentidad(config.dispositivo, identidad(config.modo, p)))
            || (permitidos.length === 1 ? permitidos[0] : null);
        if (!objeto) return null;

        conexion = config.modo === 'usb' ? await abrirUsb(objeto) : await abrirSerie(objeto, config.baudios);
        return conexion.nombre;
    }

    async function desconectar() {
        const anterior = conexion;
        conexion = null;
        if (anterior) await anterior.cerrar();
    }

    async function imprimir(renglones) {
        const config = leerConfig();
        if (!soporta(config.modo) || config.modo === 'navegador') throw new ErrorImpresora('sin_soporte');
        if (!(await reconectar())) throw new ErrorImpresora('sin_elegir');
        try {
            await conexion.enviar(bytesTicket(renglones, config));
        } catch (e) {
            // Se apagó o se desconectó: la próxima vez se vuelve a abrir
            await desconectar();
            throw e instanceof ErrorImpresora ? e : new ErrorImpresora('envio', e.message);
        }
    }

    // Si se desconecta el cable o se apaga, se olvida la conexión (no la impresora elegida)
    if (hayNavegador) {
        navigator.usb?.addEventListener('disconnect', (e) => { if (conexion?.dispositivo === e.device) conexion = null; });
        navigator.serial?.addEventListener('disconnect', (e) => { if (conexion?.puerto === e.target) conexion = null; });
    }

    globalThis.Impresora = {
        COLUMNAS,
        ErrorImpresora,
        soporta,
        leerConfig,
        guardarConfig,
        elegir,
        reconectar,
        desconectar,
        imprimir,
        bytesTicket,
        conectada: () => conexion ? conexion.nombre : null,
        confirmada: () => !!conexion?.confirmada,
    };
})();
