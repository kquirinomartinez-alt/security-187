// ================================================================
// SECURITY 187 — Tablero de dirección · JS del tablero
// Pide /api/estado cada 30 s y pinta el resumen, los grupos y la lista de alumnos.
// ================================================================
(function () {
  'use strict';

  const ESTADOS = {
    dentro:     { txt: 'Dentro',             corto: 'Dentro' },
    salio:      { txt: 'Ya salió',           corto: 'Salió' },
    aun_no:     { txt: 'Aún no entra',       corto: 'Aún no' },
    falto:      { txt: 'Faltó',              corto: 'Faltó' },
    sin_salida: { txt: 'No registró salida', corto: 'Sin salida' },
    sin_clases: { txt: 'Sin clases hoy',     corto: 'Sin clases' },
  };
  const ORDEN = ['dentro', 'salio', 'aun_no', 'falto', 'sin_salida'];
  let datos = null, filtroEstado = '', filtroGrupo = {}, ultimaCarga = 0;

  // Crea un elemento: el('div', {class: 'x', onclick: fn}, 'texto', otroNodo)
  const el = (tag, attrs = {}, ...hijos) => {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (k === 'style') n.style.cssText = v;
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
      else n.setAttribute(k, v);
    }
    hijos.flat().forEach(h => n.append(h instanceof Node ? h : document.createTextNode(h ?? '')));
    return n;
  };
  const color = e => `var(--${e})`;

  async function cargar() {
    try {
      const r = await fetch('/api/estado', { cache: 'no-store' });
      if (r.status === 401) { location.href = '/entrar'; return; }
      const d = await r.json();
      if (!d.ok) throw new Error(d.error || 'No se pudo consultar');
      datos = d; ultimaCarga = Date.now();
      document.getElementById('aviso').replaceChildren(
        d.dia_clase ? '' : el('div', { class: 'aviso info' }, 'Hoy no es día de clases: no se marcan faltas.'));
      pintar();
    } catch (e) {
      document.getElementById('aviso').replaceChildren(
        el('div', { class: 'aviso error', role: 'alert' }, `${e.message}. Se vuelve a intentar en 30 segundos.`));
    }
  }

  function pintar() {
    if (!datos) return;
    const d = datos;
    const fecha = new Date(d.fecha + 'T12:00');
    document.getElementById('fecha').textContent = fecha.toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long' });
    document.getElementById('nota').textContent =
      `Matutino ${d.horarios.Matutino} · Vespertino ${d.horarios.Vespertino} · "Faltó" después de ${d.tolerancia} min de su hora de entrada. Se actualiza cada 30 s.`;

    // Resumen (clic = filtrar)
    const res = document.getElementById('resumen');
    res.replaceChildren(
      el('button', { class: 'tarjeta', style: '--c:var(--azul)', 'aria-pressed': String(filtroEstado === ''),
          onclick: () => { filtroEstado = ''; filtroGrupo = {}; pintar(); } },
        el('span', {}, 'Alumnos'), el('b', {}, String(d.total)), el('small', {}, 'activos')),
      ...ORDEN.map(e => el('button', { class: 'tarjeta', style: `--c:${color(e)}`, 'aria-pressed': String(filtroEstado === e),
          onclick: () => { filtroEstado = filtroEstado === e ? '' : e; filtroGrupo = {}; pintar(); } },
        el('span', {}, ESTADOS[e].txt), el('b', {}, String(d.resumen[e] || 0)),
        el('small', {}, d.total ? `${Math.round((d.resumen[e] || 0) * 100 / d.total)} %` : '0 %'))));

    // Grupos (respetan búsqueda, turno y filtros)
    const q = document.getElementById('buscar').value.trim().toLowerCase();
    const turno = document.getElementById('turno').value;
    const cont = document.getElementById('grupos');
    const tarjetas = d.grupos.filter(g => !turno || g.turno === turno).map(g => {
      const total = g.alumnos.length;
      const estadoG = filtroGrupo[g.clave] ?? filtroEstado;
      const visibles = g.alumnos.filter(a => (!estadoG || a.estado === estadoG) &&
        (!q || a.nombre.toLowerCase().includes(q) || String(a.control).includes(q)));
      if (q && !visibles.length) return null;

      const barra = el('div', { class: 'barra', role: 'img',
          'aria-label': ORDEN.map(e => `${ESTADOS[e].txt}: ${g.conteo[e]}`).join(', ') },
        ORDEN.concat('sin_clases').filter(e => g.conteo[e])
          .map(e => el('i', { style: `width:${g.conteo[e] * 100 / total}%;background:${color(e)}` })));

      const chips = el('div', { class: 'chips' },
        ORDEN.concat('sin_clases').filter(e => g.conteo[e]).map(e => el('button', { class: 'chip', style: `--c:${color(e)}`,
          'aria-pressed': String(estadoG === e),
          onclick: () => { filtroGrupo[g.clave] = estadoG === e ? '' : e; pintar(); } }, `${ESTADOS[e].corto} ${g.conteo[e]}`)));

      const lista = el('div', { class: 'lista' }, visibles.length
        ? visibles.map(a => el('div', { class: 'alumno' },
            el('div', { class: 'nom', title: a.nombre }, a.nombre),
            el('div', { class: 'ctl' }, a.control),
            el('div', { class: 'est', style: `--c:${color(a.estado)}` }, ESTADOS[a.estado].txt,
              el('small', {}, a.entrada ? `entró ${a.entrada}${a.salida ? ' · salió ' + a.salida : ''}` : ''))))
        : el('div', { class: 'vacio' }, 'Nadie en este estado.'));

      return el('section', { class: 'grupo', 'aria-label': g.clave },
        el('div', { class: 'grupo-cab' }, el('h2', {}, g.clave), el('small', {}, g.turno),
          el('span', { class: 'total' }, `${g.conteo.dentro} de ${total} dentro`)),
        barra, chips, lista);
    }).filter(Boolean);
    cont.replaceChildren(...(tarjetas.length ? tarjetas : [el('div', { class: 'cargando' }, 'Ningún grupo coincide.')]));
  }

  function reloj() {
    const ahora = new Date();
    document.getElementById('hora').textContent = ahora.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
    if (ultimaCarga) document.title = `Tablero · actualizado hace ${Math.round((Date.now() - ultimaCarga) / 1000)} s`;
  }

  document.getElementById('buscar').addEventListener('input', pintar);
  document.getElementById('turno').addEventListener('change', pintar);
  cargar(); reloj();
  setInterval(cargar, 30000);
  setInterval(reloj, 1000);
})();
