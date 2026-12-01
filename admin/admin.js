/* ═══════════════════════════════════════════════════
   Koaly Admin — JavaScript
   ═══════════════════════════════════════════════════ */

/* ── Traducciones ──
   header.php deja en window.I18N las claves "js.*" de admin/lang/{idioma}.php.
   tj('clave', {n: 3}) reemplaza {n}. */
function tj(clave, vars = {}) {
  let texto = (window.I18N && window.I18N[clave]) || clave;
  for (const [k, v] of Object.entries(vars)) texto = texto.split('{' + k + '}').join(String(v));
  return texto;
}


/* ── Cursor personalizado ──
   Solo con puntero fino (mouse). Si JS falla, el cursor nativo queda
   visible porque la clase .cursor-custom no se añade al body. */
function initCustomCursor() {
  if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

  const dot = document.createElement('div');
  dot.className = 'cursor-dot';
  dot.setAttribute('aria-hidden', 'true');
  document.body.appendChild(dot);
  document.body.classList.add('cursor-custom');

  let x = window.innerWidth / 2;
  let y = window.innerHeight / 2;
  let raf = null;

  const render = () => {
    dot.style.transform = `translate3d(${x}px, ${y}px, 0) translate(-50%, -50%)`;
    raf = null;
  };

  document.addEventListener('mousemove', (e) => {
    x = e.clientX;
    y = e.clientY;
    if (!raf) raf = requestAnimationFrame(render);
  });

  const interactivo = 'a, button, input, select, textarea, label, summary, [role="button"], [data-abrir-ficha]';
  document.addEventListener('mouseover', (e) => {
    if (e.target.closest(interactivo)) dot.classList.add('is-hover');
  });
  document.addEventListener('mouseout', (e) => {
    if (e.target.closest(interactivo)) dot.classList.remove('is-hover');
  });

  render();
}


/* La barra lateral (indicador, contraer y cajón de celular) está en
   ../estilos/barra-lateral.js, común con el gerente. */


/* ── Modal helpers (generic) ── */
window.openModal = (id) => {
  const m = document.getElementById(id);
  if (!m) return;
  m.style.display = 'flex';
  // Quien abre el modal suele llenar los <select> por código (sin "change"): se redibujan
  sincronizarSelects(m);
};
window.closeModal = (id) => {
  const m = document.getElementById(id);
  if (m) m.style.display = 'none';
};

/* ── Ver / ocultar contraseña ──
   <div class="campo-contrasena"><input type="password"><button class="ver-contrasena"></div> */
document.addEventListener('click', (e) => {
  const boton = e.target.closest('.ver-contrasena');
  if (!boton) return;
  const visible = boton.getAttribute('aria-pressed') !== 'true';
  boton.previousElementSibling.type = visible ? 'text' : 'password';
  boton.setAttribute('aria-pressed', visible ? 'true' : 'false');
});

document.addEventListener('keydown', (e) => {
  if (e.key !== 'Escape') return;
  document.querySelectorAll('.modal-backdrop').forEach(m => {
    if (m.style.display === 'flex') m.style.display = 'none';
  });
});


document.addEventListener('DOMContentLoaded', () => {
  initCustomCursor();

  /* ── Date inputs default to today ── */
  document.querySelectorAll('input[type="date"]').forEach(inp => {
    if (!inp.value) inp.value = new Date().toISOString().slice(0, 10);
  });

  /* ── Simple search filter for tables ── */
  document.querySelectorAll('[data-search]').forEach(input => {
    const target = document.querySelector(input.dataset.search);
    if (!target) return;
    input.addEventListener('input', () => {
      const q = input.value.toLowerCase();
      target.querySelectorAll('tbody tr').forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
      });
    });
  });

  // Close modal on backdrop click
  document.querySelectorAll('.modal-backdrop').forEach(backdrop => {
    backdrop.addEventListener('click', (e) => {
      if (e.target === backdrop) backdrop.style.display = 'none';
    });
  });
});


/* ── Select personalizado (el mismo diseño que en el panel del gerente) ──
   Cada <select class="select"> se cambia por un botón con una lista flotante:
   palomita en la opción elegida, buscador con más de 5 opciones y teclado
   (flechas, Inicio/Fin, Enter, Escape). El <select> original queda oculto y es
   el que se envía con el formulario: el "change" se dispara igual, así que los
   onchange="this.form.submit()" de los filtros siguen funcionando.
   Si el código cambia el valor sin "change", llamar sincronizarSelects(contenedor);
   openModal() ya lo hace. */
const _selectsCustom = new Set();

function sincronizarSelects(raiz = document) {
  raiz.querySelectorAll('select[data-custom-init]').forEach(s => s.dispatchEvent(new Event('select-custom:sincronizar')));
}
window.sincronizarSelects = sincronizarSelects;

function _cerrarSelects(excepto) {
  _selectsCustom.forEach(inst => { if (inst !== excepto) inst.cerrar(); });
}

function initCustomSelect(select) {
  if (!select || select.dataset.customInit) return;
  select.dataset.customInit = '1';

  // Nombre accesible: el texto de su <label> (sin las opciones) o su aria-label
  let etiqueta = select.getAttribute('aria-label') || '';
  if (!etiqueta && select.labels && select.labels[0]) {
    const copia = select.labels[0].cloneNode(true);
    copia.querySelectorAll('select, option').forEach(n => n.remove());
    etiqueta = copia.textContent.replace(/\s+/g, ' ').trim();
  }

  const wrapper = document.createElement('span');
  wrapper.className = 'select-custom';
  if (select.style.width) wrapper.style.width = select.style.width;
  select.parentNode.insertBefore(wrapper, select);
  wrapper.appendChild(select);
  select.tabIndex = -1;   // el que recibe el foco es el botón

  const trigger = document.createElement('button');
  trigger.type = 'button';
  trigger.className = 'select-custom-trigger';
  trigger.setAttribute('aria-haspopup', 'listbox');
  trigger.setAttribute('aria-expanded', 'false');
  trigger.innerHTML = '<span></span><svg class="select-custom-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
  wrapper.appendChild(trigger);

  // La lista va en <body> (position: fixed) para que no la recorten modales ni tablas
  const panel = document.createElement('div');
  panel.className = 'select-custom-panel';
  panel.setAttribute('role', 'listbox');
  if (etiqueta) panel.setAttribute('aria-label', etiqueta);
  document.body.appendChild(panel);

  const necesitaBuscador = () => select.options.length > 5;
  let activo = -1;   // índice (en select.options) de la opción resaltada con el teclado
  const inst = { cerrar: () => cerrar() };

  const pintarTrigger = () => {
    const opt = select.options[select.selectedIndex];
    const texto = opt ? opt.text : tj('seleccionar');
    trigger.firstElementChild.textContent = texto;   // textContent: el texto puede traer "<"
    trigger.title = texto;
    trigger.setAttribute('aria-label', etiqueta ? etiqueta + ': ' + texto : texto);
    trigger.classList.toggle('is-placeholder', !opt || opt.value === '');
    trigger.disabled = select.disabled;
    wrapper.classList.toggle('is-disabled', select.disabled);
  };

  const items = () => Array.from(panel.querySelectorAll('.select-custom-option'))
    .filter(el => el.style.display !== 'none' && !el.classList.contains('is-disabled'));

  const resaltar = (item) => {
    panel.querySelectorAll('.is-focused').forEach(el => el.classList.remove('is-focused'));
    if (!item) { activo = -1; return; }
    item.classList.add('is-focused');
    activo = Number(item.dataset.index);
    item.scrollIntoView({ block: 'nearest' });
  };

  const elegir = (i) => {
    if (select.selectedIndex !== i) {
      select.selectedIndex = i;
      select.dispatchEvent(new Event('change', { bubbles: true }));
    }
    pintarTrigger();
    cerrar();
    trigger.focus();
  };

  const pintarPanel = () => {
    panel.innerHTML = '';
    let buscador = null;
    if (necesitaBuscador()) {
      const caja = document.createElement('div');
      caja.className = 'select-custom-search';
      buscador = document.createElement('input');
      buscador.type = 'text';
      buscador.className = 'select-custom-search-input';
      buscador.placeholder = tj('buscar');
      buscador.autocomplete = 'off';
      buscador.setAttribute('aria-label', tj('buscar_opcion'));
      caja.appendChild(buscador);
      panel.appendChild(caja);
      buscador.addEventListener('input', () => {
        const q = buscador.value.trim().toLowerCase();
        panel.querySelectorAll('.select-custom-option').forEach(el => {
          el.style.display = el.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
        resaltar(items()[0]);
      });
    }

    Array.from(select.options).forEach((opt, i) => {
      if (opt.hidden) return;   // p. ej. sucursales ocupadas en "Asignar sucursal"
      const item = document.createElement('div');
      item.className = 'select-custom-option';
      item.setAttribute('role', 'option');
      item.dataset.index = i;
      const elegida = i === select.selectedIndex;
      item.classList.toggle('is-selected', elegida);
      item.setAttribute('aria-selected', elegida ? 'true' : 'false');
      if (opt.disabled) {
        item.classList.add('is-disabled');
        item.setAttribute('aria-disabled', 'true');
      }
      const texto = document.createElement('span');
      texto.textContent = opt.text;
      item.appendChild(texto);
      if (!opt.disabled) {
        item.addEventListener('click', () => elegir(i));
        item.addEventListener('mousemove', () => { if (activo !== i) resaltar(item); });
      }
      panel.appendChild(item);
    });

    resaltar(panel.querySelector('.select-custom-option.is-selected:not(.is-disabled)') || items()[0]);
    if (buscador) requestAnimationFrame(() => buscador.focus());
  };

  const posicionar = () => {
    const r = trigger.getBoundingClientRect();
    const alto = Math.min(panel.scrollHeight || 300, 300);
    const abajo = window.innerHeight - r.bottom;
    const arriba = abajo < alto + 12 && r.top > alto + 12;
    panel.style.minWidth = r.width + 'px';
    const ancho = panel.offsetWidth || r.width;
    panel.style.left = Math.max(8, Math.min(r.left, window.innerWidth - ancho - 8)) + 'px';
    panel.style.top = (arriba ? r.top - alto - 6 : r.bottom + 6) + 'px';
  };

  const abierto = () => wrapper.classList.contains('is-open');

  const abrir = () => {
    if (select.disabled) return;
    _cerrarSelects(inst);
    pintarPanel();
    panel.classList.add('is-open');
    wrapper.classList.add('is-open');
    trigger.setAttribute('aria-expanded', 'true');
    posicionar();
    requestAnimationFrame(posicionar);
  };

  function cerrar() {
    if (!abierto()) return;
    panel.classList.remove('is-open');
    wrapper.classList.remove('is-open');
    trigger.setAttribute('aria-expanded', 'false');
  }

  trigger.addEventListener('click', (e) => {
    e.stopPropagation();
    abierto() ? cerrar() : abrir();
  });
  trigger.addEventListener('keydown', (e) => {
    if (!abierto() && ['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) {
      e.preventDefault();
      abrir();
    }
  });
  // Un clic en el texto de su <label> enfoca el <select> oculto: se pasa al botón
  select.addEventListener('focus', () => trigger.focus());

  // Teclado con la lista abierta (fase de captura: Escape no cierra también el modal)
  window.addEventListener('keydown', (e) => {
    if (!abierto()) return;
    const lista = items();
    const pos = lista.findIndex(el => Number(el.dataset.index) === activo);
    if (e.key === 'Escape') {
      e.preventDefault();
      e.stopImmediatePropagation();
      cerrar();
      trigger.focus();
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      const paso = e.key === 'ArrowDown' ? 1 : -1;
      resaltar(lista[Math.min(lista.length - 1, Math.max(0, pos + paso))]);
    } else if (e.key === 'Home' || e.key === 'End') {
      e.preventDefault();
      resaltar(e.key === 'Home' ? lista[0] : lista[lista.length - 1]);
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (activo >= 0) elegir(activo);
    } else if (e.key === 'Tab') {
      cerrar();
    }
  }, true);

  // Cambios hechos fuera del componente
  select.addEventListener('change', pintarTrigger);
  select.addEventListener('select-custom:sincronizar', pintarTrigger);
  select.form?.addEventListener('reset', () => setTimeout(pintarTrigger));
  // Se habilita/deshabilita (fichas en modo ver/editar) o cambian sus opciones
  new MutationObserver(pintarTrigger).observe(select, { attributes: true, attributeFilter: ['disabled'], childList: true });

  window.addEventListener('resize', () => { if (abierto()) posicionar(); });
  // La lista es fija en pantalla: acompaña al botón al hacer scroll (también dentro de modales)
  window.addEventListener('scroll', (e) => {
    if (!abierto() || (e.target instanceof Node && panel.contains(e.target))) return;
    const r = trigger.getBoundingClientRect();
    if (r.bottom < 0 || r.top > window.innerHeight) cerrar();
    else posicionar();
  }, { capture: true, passive: true });

  inst.wrapper = wrapper;
  inst.panel = panel;
  _selectsCustom.add(inst);
  pintarTrigger();
}

// Clic fuera de cualquier lista: se cierran todas
document.addEventListener('click', (e) => {
  if (!e.target.closest('.select-custom, .select-custom-panel')) _cerrarSelects(null);
});

// admin.js carga al final de la página: los <select> ya existen
document.querySelectorAll('select.select').forEach(initCustomSelect);
