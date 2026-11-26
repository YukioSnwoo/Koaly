/* ============================================================
 * barra-lateral.js — Barra lateral común del admin y el gerente
 * (estilos/barra-lateral.css; marcado en admin/sidebar.php y
 * gerente/header.php).
 * - Indicador: el bloque morado se desliza al enlace bajo el cursor
 *   o con foco y regresa a la página activa al salir.
 * - Escritorio: «Contraer» la deja en solo íconos; se recuerda en
 *   localStorage y cada header.php la aplica antes de pintar.
 * - Celular: el botón ☰ (que se vuelve ✕) abre un cajón debajo de la
 *   barra superior. Se cierra con el fondo oscuro, con Esc, al elegir
 *   una página o al agrandar la ventana.
 * ============================================================ */
const CLAVE_BARRA_CONTRAIDA = 'koaly-barra';

function initBarraLateral() {
    const boton = document.getElementById('botonMenu');
    const fondo = document.getElementById('barraLateralFondo');
    const barra = document.getElementById('barraLateral');
    if (!boton || !barra) return;

    const nav = barra.querySelector('.sidebar-nav');
    const indicador = barra.querySelector('.sidebar-indicador');
    const enlaces = [...barra.querySelectorAll('.sidebar-link')];
    const activo = barra.querySelector('.sidebar-link.active');
    const escritorio = window.matchMedia('(min-width: 901px)');
    const raiz = document.documentElement;

    // Cambios que no deben animarse (cargar, volver con «Atrás»): la clase quita
    // todas las transiciones de la barra y se retira dos cuadros después.
    const sinAnimar = (cambio) => {
        raiz.classList.add('barra-sin-animacion');
        cambio();
        requestAnimationFrame(() => requestAnimationFrame(() => raiz.classList.remove('barra-sin-animacion')));
    };

    // --- Indicador deslizante
    enlaces.forEach((a, i) => a.style.setProperty('--i', i)); // escalonado al abrir en celular
    const moverIndicador = (enlace) => {
        if (!indicador) return;
        indicador.hidden = !enlace; // páginas fuera del menú (p. ej. producto.php): sin indicador
        if (!enlace) return;
        // Medida exacta (con fracciones de píxel): offsetTop/offsetHeight redondean
        // y el bloque quedaba 1 px corrido respecto al enlace.
        const r = enlace.getBoundingClientRect();
        const top = r.top - nav.getBoundingClientRect().top + nav.scrollTop;
        indicador.style.transform = `translateY(${top}px)`;
        indicador.style.height = r.height + 'px';
        enlaces.forEach(a => a.classList.toggle('con-indicador', a === enlace));
    };
    if (nav) {
        // El CSS ya pinta la página activa por su cuenta (sin .lista); aquí el
        // indicador toma su lugar sin moverse ni cambiar de color.
        sinAnimar(() => {
            moverIndicador(activo);
            nav.classList.add('lista');
        });
        enlaces.forEach(a => {
            a.addEventListener('mouseenter', () => moverIndicador(a));
            a.addEventListener('focus', () => moverIndicador(a));
        });
        nav.addEventListener('mouseleave', () => moverIndicador(activo));
        nav.addEventListener('focusout', (e) => { if (!nav.contains(e.relatedTarget)) moverIndicador(activo); });
    }

    // --- Contraer a solo íconos (escritorio)
    const contraer = document.getElementById('botonContraer');
    const contraida = () => raiz.classList.contains('barra-contraida');
    const marcarContraer = () => {
        if (!contraer) return;
        const texto = contraida() ? contraer.dataset.textoExpandir : contraer.dataset.textoContraer;
        contraer.setAttribute('aria-pressed', contraida() ? 'true' : 'false');
        contraer.setAttribute('aria-label', texto);
        contraer.querySelector('.sidebar-texto').textContent = texto;
    };
    marcarContraer();
    if (contraer) {
        contraer.addEventListener('click', () => {
            raiz.classList.toggle('barra-contraida');
            try { localStorage.setItem(CLAVE_BARRA_CONTRAIDA, contraida() ? 'contraida' : 'abierta'); } catch (e) {}
            marcarContraer();
            ocultarTip();
        });
    }

    // Nombre del enlace junto al ícono cuando la barra está contraída
    let tip = null;
    const mostrarTip = (el) => {
        if (!contraida() || !escritorio.matches) return;
        if (!tip) {
            tip = document.createElement('span');
            tip.className = 'sidebar-tip';
            tip.setAttribute('aria-hidden', 'true'); // los enlaces ya tienen su texto
            document.body.appendChild(tip);
        }
        const r = el.getBoundingClientRect();
        tip.textContent = el.dataset.titulo;
        tip.style.top = (r.top + r.height / 2) + 'px';
        tip.style.left = (barra.getBoundingClientRect().right + 8) + 'px';
        tip.hidden = false;
    };
    function ocultarTip() { if (tip) tip.hidden = true; }
    barra.querySelectorAll('[data-titulo]').forEach(el => {
        el.addEventListener('mouseenter', () => mostrarTip(el));
        el.addEventListener('focus', () => mostrarTip(el));
        el.addEventListener('mouseleave', ocultarTip);
        el.addEventListener('blur', ocultarTip);
    });

    // --- Cajón en celular
    const barraSuperior = boton.closest('header');
    const abierta = () => document.body.classList.contains('sidebar-abierta');
    const poner = (abrir) => {
        if (abrir && barraSuperior) {
            raiz.style.setProperty('--alto-barra', barraSuperior.getBoundingClientRect().bottom + 'px');
        }
        document.body.classList.toggle('sidebar-abierta', abrir);
        boton.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        const etiqueta = abrir ? boton.dataset.textoCerrar : boton.dataset.textoAbrir;
        if (etiqueta) {
            boton.setAttribute('aria-label', etiqueta);
            boton.title = etiqueta;
        }
        if (abrir) {
            const actual = activo || enlaces[0];
            if (actual) actual.focus();
        }
    };

    boton.addEventListener('click', () => poner(!abierta()));
    if (fondo) fondo.addEventListener('click', () => poner(false));
    // Al elegir una página el cajón se queda abierto mientras carga la siguiente
    // (que ya llega cerrada): cerrarlo con animación justo al navegar se veía
    // como un salto. Solo se cierra si el enlace se abre en otra pestaña.
    enlaces.forEach(a => a.addEventListener('click', (e) => {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) poner(false);
    }));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && abierta()) { poner(false); boton.focus(); }
    });
    escritorio.addEventListener('change', (e) => { if (e.matches) poner(false); });

    // «Atrás»/«Adelante» restauran la página tal como se dejó (bfcache): con el
    // indicador sobre el enlace que se pulsó y, en celular, con el cajón abierto.
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        sinAnimar(() => {
            moverIndicador(activo);
            if (abierta()) poner(false);
            ocultarTip();
        });
    });
}
document.addEventListener('DOMContentLoaded', initBarraLateral);
