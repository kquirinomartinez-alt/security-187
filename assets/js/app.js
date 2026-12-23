// ================================================================
// SECURITY — Frontend JS principal
// Las variables PERMISOS, ES_ADMIN y SOLO_VIEW son definidas
// en index.php (dependen de la sesión PHP) ANTES de cargar este
// archivo. Aquí solo se consumen como variables globales.
// ================================================================

const API = 'api.php';

// ── Ajustes del usuario (idioma, tema, zona horaria, formatos) ───
// AJUSTES_INICIALES y LANG vienen de index.php / i18n.js
let AJUSTES = { idioma:'es', tema:'oscuro', formato_hora:'24', formato_fecha:'dmy',
                zona_horaria:'America/Mexico_City',
                ...(typeof AJUSTES_INICIALES !== 'undefined' ? AJUSTES_INICIALES : {}) };

const pad = n => String(n).padStart(2, '0');

/** Fecha/hora actual en la zona horaria indicada (por defecto la del sistema). */
function ahoraEnZona(zona = AJUSTES.zona_horaria, d = new Date()) {
  let parts;
  try {
    parts = new Intl.DateTimeFormat('en-CA', {
      timeZone: zona, year:'numeric', month:'2-digit', day:'2-digit',
      hour:'2-digit', minute:'2-digit', second:'2-digit', hourCycle:'h23',
    }).formatToParts(d);
  } catch (e) {            // zona inválida → usa la del navegador
    parts = new Intl.DateTimeFormat('en-CA', {
      year:'numeric', month:'2-digit', day:'2-digit',
      hour:'2-digit', minute:'2-digit', second:'2-digit', hourCycle:'h23',
    }).formatToParts(d);
  }
  const g = ty => +parts.find(x => x.type === ty).value;
  return { y:g('year'), m:g('month'), d:g('day'), h:g('hour'), mi:g('minute'), s:g('second') };
}

/** 'YYYY-MM-DD' de hoy según la zona horaria del sistema (evita el desfase de toISOString/UTC). */
function hoyYMD() {
  const n = ahoraEnZona();
  return `${n.y}-${pad(n.m)}-${pad(n.d)}`;
}

function fmtHora(h, mi, s = null, formato = AJUSTES.formato_hora) {
  const sec = s === null ? '' : ':' + pad(s);
  if (formato === '24') return `${pad(h)}:${pad(mi)}${sec}`;
  return `${pad(h % 12 || 12)}:${pad(mi)}${sec} ${h >= 12 ? t('pm') : t('am')}`;
}

function fmtFecha(y, m, d, formato = AJUSTES.formato_fecha) {
  if (formato === 'mdy') return `${pad(m)}/${pad(d)}/${y}`;
  if (formato === 'ymd') return `${y}-${pad(m)}-${pad(d)}`;
  return `${pad(d)}/${pad(m)}/${y}`;
}

// Las horas/fechas que vienen de la BD ya están en la zona del sistema: solo se reformatean.
function fmtHoraStr(hms) {
  const m = /^(\d{1,2}):(\d{2})(?::(\d{2}))?/.exec(hms || '');
  return m ? fmtHora(+m[1], +m[2]) : (hms || '—');
}
function fmtFechaStr(ymd) {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(ymd || '');
  return m ? fmtFecha(+m[1], +m[2], +m[3]) : (ymd || '—');
}
function fmtFechaHoraStr(dt) {
  const m = /^(\d{4}-\d{2}-\d{2})[ T](\d{1,2}:\d{2})/.exec(dt || '');
  return m ? `${fmtFechaStr(m[1])} ${fmtHoraStr(m[2])}` : (dt || '—');
}

function aplicarTema(pref) {
  const d = document.documentElement;
  d.dataset.pref  = pref;
  d.dataset.theme = pref === 'auto'
    ? (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark')
    : (pref === 'claro' ? 'light' : 'dark');
}
// Si el tema es "automático" y el sistema cambia de claro a oscuro, se actualiza solo
matchMedia('(prefers-color-scheme: light)').addEventListener('change', () => {
  if (AJUSTES.tema === 'auto') aplicarTema('auto');
});

/** Aplica unos ajustes ya validados por el servidor a toda la interfaz. */
function aplicarAjustes(a) {
  AJUSTES = { ...AJUSTES, ...a };
  LANG    = AJUSTES.idioma;
  aplicarTema(AJUSTES.tema);
  // El login (sin sesión) lee este mismo valor para verse con el último tema elegido
  document.cookie = `security_tema=${AJUSTES.tema}; path=/; max-age=31536000; SameSite=Lax`;
  applyI18n();
  updateClock();
  document.getElementById('topbar-title').textContent = pageTitle(currentPage);
}

// ── Navegación ──────────────────────────────────────────────────
const pages = {
  dashboard: renderDashboard,
  scanner:   renderScanner,
  salida_masiva: renderSalidaMasiva,
  alumnos:   renderAlumnos,
  registros: renderRegistros,
  tutores:   renderTutores,
  tutores_academicos: renderTutoresAcademicos,
  semestres: renderSemestres,
  usuarios:  renderUsuarios,
  sms:       renderSmsLogs,
  ajustes:   renderAjustes,
};

const pageTitle = page => (I18N[LANG]?.['title_' + page] !== undefined ? t('title_' + page) : page);

let currentPage = 'dashboard';

document.querySelectorAll('.nav-item[data-page]').forEach(el => {
  el.addEventListener('click', () => navigateTo(el.dataset.page));
});

let _ajustesTimer = null;   // reloj de vista previa en Ajustes

function navigateTo(page) {
  clearInterval(_ajustesTimer);
  aplicarTema(AJUSTES.tema);   // descarta una vista previa de tema que no se guardó
  document.querySelectorAll('.nav-item').forEach(e => e.classList.remove('active'));
  document.querySelector(`[data-page="${page}"]`)?.classList.add('active');
  document.getElementById('topbar-title').textContent = pageTitle(page);
  document.getElementById('topbar-action').style.display = 'none';
  currentPage = page;
  pages[page]?.();
}

// ── Fecha topbar ────────────────────────────────────────────────
function updateClock() {
  const n   = ahoraEnZona();
  const dia = new Intl.DateTimeFormat(LOCALES[LANG], { timeZone: AJUSTES.zona_horaria, weekday:'short' })
                .format(new Date());
  const f = fmtFecha(n.y, n.m, n.d), h = fmtHora(n.h, n.mi);
  document.getElementById('topbar-date').textContent = `${dia} ${f} · ${h}`;
  const sb = document.getElementById('sidebar-date');
  if (sb) sb.textContent = `${f} ${h}`;
}
updateClock();
setInterval(updateClock, 30000);

// ── Fetch helper ─────────────────────────────────────────────────
/** Lee la respuesta como JSON. Sesión vencida → login; respuesta rara (error de PHP) → error legible. */
async function leerJSON(res) {
  const texto = await res.text();
  if (res.status === 401) {
    let expirada = false;
    try { expirada = !!JSON.parse(texto).expirada; } catch (e) {}
    window.location.href = expirada ? 'login.php?expirada=1' : 'login.php';
    throw new Error('Sesión expirada');
  }
  try { return JSON.parse(texto); }
  catch (e) {
    const limpio = texto.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160);
    throw new Error(`El servidor respondió con un error (HTTP ${res.status}): ${limpio || 'respuesta vacía'}`);
  }
}

/** automatico = true: petición que hace el panel solo (no la persona); no cuenta como actividad de la sesión. */
async function apiGet(action, params = {}, { automatico = false } = {}) {
  const qs = new URLSearchParams({ action, ...params }).toString();
  const res = await fetch(`${API}?${qs}`, { cache: 'no-store', headers: automatico ? { 'X-Automatico': '1' } : {} });
  return leerJSON(res);
}

// Cierra sesión por POST (el logout por GET ya no funciona, ver auth_handler.php)
function cerrarSesion(destino = 'login.php') {
  fetch('auth_handler.php', { method: 'POST', body: new URLSearchParams({ action: 'logout' }) })
    .finally(() => { window.location.href = destino; });
}

// ── Cierre de sesión por inactividad ────────────────────────────
// 15 min sin mover el mouse, teclear (el lector de códigos también "teclea"), dar clic ni tocar la pantalla
// → se cierra la sesión y se manda al login. 1 min antes sale un aviso.
// La última actividad se comparte entre pestañas (localStorage): usar una mantiene viva la otra.
// El servidor aplica el mismo límite (includes/auth.php), así que no depende solo de esta página.
const INACTIVIDAD_MS   = 15 * 60 * 1000;   // debe coincidir con SESION_INACTIVIDAD_SEG de includes/auth.php
const AVISO_ANTES_MS   = 60 * 1000;
const PING_CADA_MS     = 60 * 1000;        // si hay actividad sin peticiones (solo leyendo), se avisa al servidor
const CLAVE_ACTIVIDAD  = 'security_ultima_actividad';
let _ultimaActividad = Date.now(), _ultimoPing = Date.now(), _cerrandoSesion = false;

function leerUltimaActividad() {
  let otra = 0;
  try { otra = parseInt(localStorage.getItem(CLAVE_ACTIVIDAD) || '0', 10) || 0; } catch (e) {}
  return Math.max(_ultimaActividad, otra);
}

function marcarActividad() {
  const ahora = Date.now();
  if (ahora - _ultimaActividad < 3000) return;   // como mucho una vez cada 3 s (mousemove dispara muchísimo)
  _ultimaActividad = ahora;
  try { localStorage.setItem(CLAVE_ACTIVIDAD, String(ahora)); } catch (e) {}
  document.getElementById('aviso-inactividad')?.remove();
  if (ahora - _ultimoPing > PING_CADA_MS) {
    _ultimoPing = ahora;
    apiGet('sesion_ping').catch(() => {});
  }
}
['mousemove', 'mousedown', 'keydown', 'wheel', 'touchstart', 'scroll'].forEach(ev =>
  window.addEventListener(ev, marcarActividad, { passive: true, capture: true }));

function revisarInactividad() {
  if (_cerrandoSesion) return;
  const resta = INACTIVIDAD_MS - (Date.now() - leerUltimaActividad());
  if (resta <= 0) {
    _cerrandoSesion = true;
    cerrarSesion('login.php?expirada=1');
    return;
  }
  let aviso = document.getElementById('aviso-inactividad');
  if (resta > AVISO_ANTES_MS) { aviso?.remove(); return; }
  if (!aviso) {
    aviso = document.createElement('div');
    aviso.id = 'aviso-inactividad';
    aviso.setAttribute('role', 'alert');
    aviso.style.cssText = 'position:fixed;left:50%;bottom:1.25rem;transform:translateX(-50%);z-index:9999;max-width:calc(100% - 32px);' +
      'display:flex;align-items:center;gap:.6rem;padding:.75rem 1rem;border-radius:10px;font-size:.85rem;' +
      'background:var(--bg2);color:var(--text);border:1px solid rgba(245,158,11,.5);box-shadow:0 8px 24px rgba(0,0,0,.35)';
    document.body.appendChild(aviso);
  }
  const seg = Math.ceil(resta / 1000);
  aviso.innerHTML = `<i class="ti ti-clock-exclamation" style="font-size:1.2rem;color:var(--warn-text)"></i>
    <span>Tu sesión se cerrará en <b>${Math.floor(seg / 60)}:${pad(seg % 60)}</b> por inactividad.
    Mueve el mouse o presiona una tecla para seguir.</span>`;
}
try { localStorage.setItem(CLAVE_ACTIVIDAD, String(Date.now())); } catch (e) {}   // al abrir el panel cuenta como actividad
setInterval(revisarInactividad, 1000);

async function apiPost(action, data) {
  const res = await fetch(`${API}?action=${action}`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(data),
  });
  return leerJSON(res);
}

// Si alguna petición falla y nadie la atrapó, se avisa con un mensaje en lugar de no hacer nada
window.addEventListener('unhandledrejection', e => {
  const m = e.reason && e.reason.message ? e.reason.message : 'Error inesperado';
  if (m !== 'Sesión expirada') toast(m, 'error', 6000);
});

// ── Toast ────────────────────────────────────────────────────────
function toast(msg, type = 'info', duration = 3500) {
  const icons = { success:'ti-circle-check', error:'ti-alert-circle', info:'ti-info-circle' };
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.innerHTML = `<i class="ti ${icons[type]||icons.info}"></i><span></span>`;
  el.querySelector('span').textContent = msg;   // texto plano: un mensaje con < > no se interpreta como HTML
  document.getElementById('toast-container').appendChild(el);
  setTimeout(() => el.style.opacity = '0', duration);
  setTimeout(() => el.remove(), duration + 400);
}

// ── Modal helpers ────────────────────────────────────────────────
function openModal(id)  { document.getElementById(id).classList.add('open') }
function closeModal(id) { document.getElementById(id).classList.remove('open') }

// Cerrar modal al clic fuera
document.querySelectorAll('.modal-overlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) el.classList.remove('open'); });
});

// ── Visor de foto ────────────────────────────────────────────────
// Al dar clic en la foto de un alumno se abre en grande. Se cierra con la X, con Esc o dando clic fuera.
// Los datos vienen de atributos data-* (ya escapados), nunca se arman como HTML.
// Fotos nítidas en las listas: se guardan en 1200x1600 y el navegador, al encogerlas de golpe
// a un círculo de 32 px, las deja borrosas. Al cargar cada foto chica (.foto-click) se hace una
// miniatura reduciéndola a la mitad varias veces con suavizado alto. El clic sigue abriendo la
// original en grande (data-foto). "load" no burbujea, por eso se escucha en fase de captura.
document.addEventListener('load', e => {
  const img = e.target;
  if (!(img instanceof HTMLImageElement) || !img.classList.contains('foto-click') || img.dataset.mini) return;
  const lado = Math.round(Math.max(img.clientWidth, img.clientHeight) * (window.devicePixelRatio || 1));
  const s = Math.min(img.naturalWidth, img.naturalHeight);
  if (!lado || s < lado * 2) return;                       // ya es chica: no hace falta
  try {
    // Recorte cuadrado al centro, igual que object-fit:cover
    let w = s, cv = document.createElement('canvas');
    cv.width = cv.height = w;
    cv.getContext('2d').drawImage(img, (img.naturalWidth - s) / 2, (img.naturalHeight - s) / 2, s, s, 0, 0, w, w);
    while (w > lado) {
      const nw = Math.max(lado, Math.round(w / 2));
      const nc = document.createElement('canvas');
      nc.width = nc.height = nw;
      const cx = nc.getContext('2d');
      cx.imageSmoothingEnabled = true;
      cx.imageSmoothingQuality = 'high';
      cx.drawImage(cv, 0, 0, nw, nw);
      cv = nc; w = nw;
    }
    if (!img.dataset.foto) img.dataset.foto = img.currentSrc || img.src;
    img.dataset.mini = '1';
    img.src = cv.toDataURL('image/jpeg', 0.92);
  } catch (err) { /* si el navegador no deja leer la imagen, se queda la original */ }
}, true);

function verFoto(el) {
  let visor = document.getElementById('visor-foto');
  if (!visor) {
    visor = document.createElement('div');
    visor.id = 'visor-foto';
    visor.className = 'visor-foto';
    visor.innerHTML = `
      <div class="visor-foto-caja">
        <button type="button" class="visor-foto-cerrar" aria-label="Cerrar">&times;</button>
        <img alt="">
        <div class="visor-foto-nombre"></div>
        <div class="visor-foto-dato"></div>
      </div>`;
    document.body.appendChild(visor);
    const cerrar = () => visor.classList.remove('open');
    visor.addEventListener('click', e => { if (e.target === visor) cerrar(); });
    visor.querySelector('.visor-foto-cerrar').addEventListener('click', cerrar);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') cerrar(); });
  }
  const img = visor.querySelector('img');
  img.src = el.dataset.foto || el.getAttribute('src') || '';
  img.alt = el.dataset.nombre || '';
  visor.querySelector('.visor-foto-nombre').textContent = el.dataset.nombre || '';
  visor.querySelector('.visor-foto-dato').textContent   = el.dataset.dato || '';
  visor.classList.add('open');
}

// ================================================================
// DASHBOARD
// ================================================================
async function renderDashboard() {
  const c = document.getElementById('content');
  c.innerHTML = `<div style="display:flex;align-items:center;gap:.75rem;padding:3rem;color:var(--text2)">
    <div class="spinner"></div> ${t('dash_cargando')}</div>`;

  const data = await apiGet('dashboard');

  const bars = (data.semana || []).map(d => {
    const max = Math.max(...(data.semana||[]).map(x=>x.total), 1);
    const h   = Math.round((d.total / max) * 45) || 3;
    const dia = new Date(d.fecha + 'T12:00').toLocaleDateString(LOCALES[LANG],{weekday:'short'});
    return `<div style="display:flex;flex-direction:column;align-items:center;flex:1">
      <div class="mini-bar" style="height:${h}px" title="${t('dash_registros_n', {n: d.total})}"></div>
      <div class="mini-bar-label">${dia}</div>
    </div>`;
  }).join('');

  c.innerHTML = `
  <div class="stats-grid">
    <div class="stat-card blue">
      <div class="stat-label">${t('dash_total_alumnos')}</div>
      <div class="stat-value">${data.total_alumnos || 0}</div>
      <i class="ti ti-users stat-icon"></i>
    </div>
    <div class="stat-card green">
      <div class="stat-label">${t('dash_registros_hoy')}</div>
      <div class="stat-value">${data.registros_hoy || 0}</div>
      <i class="ti ti-qrcode stat-icon"></i>
    </div>
    <div class="stat-card amber">
      <div class="stat-label">${t('dash_entradas_hoy')}</div>
      <div class="stat-value">${data.entradas_hoy || 0}</div>
      <i class="ti ti-door-enter stat-icon"></i>
    </div>
    <div class="stat-card red">
      <div class="stat-label">${t('dash_sms_enviados')}</div>
      <div class="stat-value">${data.sms_enviados_hoy || 0}</div>
      <i class="ti ti-message-2 stat-icon"></i>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem">
    <div class="card">
      <div class="card-header">
        <span class="card-title">${t('dash_actividad')}</span>
      </div>
      <div class="mini-bars">${bars}</div>
    </div>
    <div class="card">
      <div class="card-header">
        <span class="card-title">${t('dash_accesos')}</span>
      </div>
      <div style="display:flex;flex-direction:column;gap:.6rem">
        <button class="btn" onclick="navigateTo('scanner')" style="justify-content:flex-start">
          <i class="ti ti-scan"></i> ${t('dash_abrir_scanner')}
        </button>
        <button class="btn" onclick="navigateTo('alumnos')" style="justify-content:flex-start">
          <i class="ti ti-user-plus"></i> ${t('dash_nuevo_alumno')}
        </button>
        <button class="btn" onclick="navigateTo('registros')" style="justify-content:flex-start">
          <i class="ti ti-clipboard-list"></i> ${t('dash_ver_registros')}
        </button>
      </div>
    </div>
  </div>

  <div class="card" id="dentro-card" style="margin-top:1rem">
    ${htmlTarjetaDentro(data.dentro)}
  </div>`;

  // Los números cambian con cada escaneo: mientras el Dashboard esté abierto se actualiza solo cada 30 s
  clearInterval(window._dentroTimer);
  window._dentroTimer = setInterval(async () => {
    const card = document.getElementById('dentro-card');
    if (!card) { clearInterval(window._dentroTimer); return; }   // ya se cambió de pantalla
    try {
      const d = await apiGet('dashboard', {}, { automatico: true });   // no cuenta como actividad de la sesión
      if (d && d.dentro) card.innerHTML = htmlTarjetaDentro(d.dentro);
    } catch (e) { /* si falla una actualización se deja lo último que se mostró; no se llena de avisos */ }
  }, 30000);
}

// Tarjeta "Alumnos dentro de la escuela": una barra por grupo (y una del total) con el % de alumnos adentro
function htmlTarjetaDentro(d) {
  if (!d || !d.total) {
    return `<div class="card-header"><span class="card-title">${t('dash_dentro')}</span></div>
            <div class="empty-state"><i class="ti ti-users"></i><p>${t('dash_dentro_vacio')}</p></div>`;
  }
  const col = (etiqueta, g, esTotal) => {
    const pct = Math.max(0, Math.min(100, Number(g.porcentaje) || 0));
    return `<div class="dentro-col${esTotal ? ' total' : ''}" title="${escHtmlSafe(etiqueta)}: ${g.dentro} / ${g.total}">
      <div class="dentro-pct">${pct}%</div>
      <div class="dentro-track"><div class="dentro-fill" style="height:${pct}%"></div></div>
      <div class="dentro-label">${escHtmlSafe(etiqueta)}</div>
      <div class="dentro-sub">${g.dentro}/${g.total}</div>
    </div>`;
  };
  const barras = [col(t('dash_dentro_total'), d, true), ...(d.grupos || []).map(g => col(g.grupo, g, false))].join('');
  const ah = ahoraEnZona();
  const hora = fmtHora(ah.h, ah.mi);   // mismo formato (12/24 h) y zona que el reloj de arriba, según Ajustes
  return `<div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
      <span class="card-title">${t('dash_dentro')}</span>
      <span class="dentro-resumen">${t('dash_dentro_resumen', { dentro: d.dentro, total: d.total, pct: d.porcentaje })}</span>
    </div>
    <div class="dentro-chart">${barras}</div>
    <div class="dentro-hora">${t('dash_dentro_hora', { hora })}</div>`;
}

// ================================================================
// ESCÁNER
// ================================================================
function renderScanner() {
  document.getElementById('content').innerHTML = `
  <div id="scan-section">
    <div style="text-align:center;margin-bottom:.5rem">
      <div style="font-size:.7rem;letter-spacing:.15em;color:var(--text3);text-transform:uppercase">
        ${t('scan_sistema')}
      </div>
      <h2 style="font-size:1.4rem;font-weight:600;margin-top:.25rem">${t('scan_titulo')}</h2>
    </div>

    <div class="scan-box" id="scan-box">
      <i class="ti ti-scan scan-icon" id="scan-icon"></i>
      <p style="color:var(--text2);font-size:.85rem;margin-bottom:1rem">
        ${t('scan_instruccion')}
      </p>
      <input class="scan-input" id="scan-input" placeholder="${t('scan_listo')}"
        autocomplete="off" autofocus>
    </div>

    <div class="scan-result" id="scan-result">
      <div class="scan-foto" id="sr-avatar"></div>
      <div class="scan-result-info">
        <div id="sr-tipo" class="scan-type entrada"></div>
        <h3 id="sr-nombre"></h3>
        <p id="sr-info"></p>
        <p id="sr-sms" style="margin-top:.25rem;font-size:.75rem;color:var(--success)"></p>
      </div>
    </div>

    <p style="font-size:.72rem;color:var(--text3)">
      <kbd style="background:var(--bg3);border:1px solid var(--border2);padding:1px 6px;
        border-radius:4px;font-family:var(--mono)">Enter</kbd> ${t('scan_confirmar')}
    </p>
  </div>`;

  const input = document.getElementById('scan-input');
  const box   = document.getElementById('scan-box');
  let debounce;

  input.addEventListener('input', () => {
    box.className = 'scan-box scanning';
    document.getElementById('scan-icon').className = 'ti ti-scan scan-icon';
    clearTimeout(debounce);
    debounce = setTimeout(() => {
      if (input.value.trim().length >= 6) procesarEscaneo(input.value.trim());
    }, 400);
  });

  input.addEventListener('keydown', e => {
    if (e.key === 'Enter' && input.value.trim().length >= 4) {
      clearTimeout(debounce);
      procesarEscaneo(input.value.trim());
    }
  });
}

let _scanSeq = 0;                       // número del último escaneo (para que un temporizador viejo no borre uno nuevo)
let _ultimoEscaneo = { codigo: '', t: 0 };

async function procesarEscaneo(codigo) {
  const box    = document.getElementById('scan-box');
  const result = document.getElementById('scan-result');
  const input  = document.getElementById('scan-input');

  // Antirrebote en el navegador: el mismo código en menos de 3 s es el mismo escaneo (Enter doble, lector que repite)
  const ahora = Date.now();
  if (codigo === _ultimoEscaneo.codigo && ahora - _ultimoEscaneo.t < 3000) { input.value = ''; return; }
  _ultimoEscaneo = { codigo, t: ahora };

  // Se vacía el campo YA: así el siguiente alumno puede escanear sin esperar a que termine este
  input.value = '';
  input.focus();
  const mi = ++_scanSeq;

  let data;
  try {
    data = await apiPost('escanear', { codigo });
  } catch (e) {
    data = { error: 'No se pudo conectar con el servidor' };
  }

  if (data.error) {
    _ultimoEscaneo = { codigo: '', t: 0 };       // permite reintentar enseguida
    box.className = 'scan-box error';
    document.getElementById('scan-icon').className = 'ti ti-alert-circle scan-icon';
    toast(data.error, 'error');
    setTimeout(() => { if (mi === _scanSeq) box.className = 'scan-box'; }, 2500);
    return;
  }

  box.className = 'scan-box success';
  document.getElementById('scan-icon').className = 'ti ti-circle-check scan-icon';

  const a = data.alumno;
  const nombre = `${a.nombre} ${a.apellido_paterno} ${a.apellido_materno}`;
  const initials = (a.nombre[0]||'') + (a.apellido_paterno[0]||'');

  // Foto grande para que el guardia compare la cara con quien tiene enfrente
  const avatarEl = document.getElementById('sr-avatar');
  if (a.foto) {
    avatarEl.innerHTML = `<img src="${escHtmlSafe(a.foto)}" alt="${escHtmlSafe(nombre)}" decoding="async">`;
  } else {
    avatarEl.textContent = initials.toUpperCase();
  }
  // El marco de la foto toma el color del evento: verde entrada, ámbar salida
  result.classList.remove('entrada', 'salida');
  result.classList.add(data.tipo === 'salida' ? 'salida' : 'entrada');

  const smsEl = document.getElementById('sr-sms');
  document.getElementById('sr-tipo').textContent = t('scan_' + data.tipo);
  document.getElementById('sr-tipo').className = `scan-type ${data.tipo}`;
  document.getElementById('sr-nombre').textContent = nombre;
  document.getElementById('sr-info').innerHTML =
    `${escHtmlSafe(a.especialidad)} · ${t('scan_grupo')} ${escHtmlSafe(a.grupo)} · ${t('scan_sem')} ${escHtmlSafe(a.semestre)}<br>
     <span style="font-family:var(--mono);font-size:.75rem;color:var(--text3)">${fmtHoraStr(data.hora)}</span>`;
  result.classList.add('show');

  if (data.repetido) {
    smsEl.style.color = 'var(--warn-text)';
    smsEl.textContent = t('scan_repetido');
  } else {
    toast(`${data.tipo === 'entrada' ? t('toast_entrada') : t('toast_salida')}: ${a.nombre} ${a.apellido_paterno}`,
      'success');
    if (data.sms_id) {
      // El registro ya quedó guardado; el SMS se envía aparte, sin hacer esperar al siguiente alumno
      smsEl.style.color = 'var(--text2)';
      smsEl.textContent = t('scan_sms_cola');
      apiPost('sms_procesar', { id: data.sms_id })
        .then(r => ({ ok: !!r.ok }), () => ({ ok: false }))
        .then(r => {
          if (mi !== _scanSeq) return;            // ya se está mostrando otro alumno
          smsEl.style.color = r.ok ? 'var(--success)' : 'var(--warn-text)';
          smsEl.textContent = r.ok ? t('scan_sms_ok') : t('scan_sms_fail');
        });
    } else {
      smsEl.textContent = '';
    }
  }

  setTimeout(() => {
    if (mi !== _scanSeq) return;                  // llegó otro escaneo: no tocar su pantalla
    box.className = 'scan-box';
    result.classList.remove('show');
    input.focus();
  }, 4000);
}

// ================================================================
// ALUMNOS
// ================================================================
let _alumnos = [];

async function renderAlumnos(q = '') {
  const btn = document.getElementById('topbar-action');
  if (ES_ADMIN) {
    btn.style.display = '';
    btn.innerHTML = '<i class="ti ti-user-plus"></i> Nuevo alumno';
    btn.onclick = () => abrirModalAlumno();
  } else {
    btn.style.display = 'none';
  }

  const c = document.getElementById('content');
  const readOnlyBanner = SOLO_VIEW ? `
    <div style="display:flex;align-items:center;gap:.6rem;padding:.55rem .9rem;
      background:rgba(245,158,11,.08);border:1px solid rgba(245,158,11,.2);
      border-radius:8px;margin-bottom:.9rem;font-size:.8rem;color:var(--warn-text)">
      <i class="ti ti-eye" style="font-size:1rem"></i>
      Modo lectura &mdash; solo puedes consultar los alumnos registrados.
    </div>` : '';

  c.innerHTML = `
  ${readOnlyBanner}
  <div class="card">
    <div class="card-header">
      <span class="card-title">Alumnos registrados</span>
      <div style="display:flex;gap:.5rem;flex-wrap:wrap">
        <select id="filtro-sem-alumno" onchange="recargarAlumnos()" title="Filtrar por semestre">
          <option value="">Todos los semestres</option>
        </select>
        <input placeholder="Buscar por nombre, grupo, control…" id="busq-alumno"
          style="width:240px" value="${escHtmlSafe(q)}" oninput="buscarAlumnos(this.value)">
        ${ES_ADMIN ? `<button class="btn" onclick="abrirModalImportar()" title="Cargar alumnos desde un Excel o CSV">
          <i class="ti ti-file-import"></i> Importar</button>
        <button class="btn" onclick="abrirModalExportar()" title="Descargar alumnos en Excel, CSV o JSON">
          <i class="ti ti-file-export"></i> Exportar</button>` : ''}
      </div>
    </div>
    <div id="tbl-alumnos" class="table-wrap">
      <div style="padding:2rem;text-align:center;color:var(--text2)">
        <div class="spinner" style="margin:0 auto"></div>
      </div>
    </div>
  </div>`;

  // La lista de semestres se pide de nuevo cada vez: refleja al momento los cambios de Gestión de semestres
  await cargarSemestres();
  const fs = document.getElementById('filtro-sem-alumno');
  if (fs) {
    fs.innerHTML = '<option value="">Todos los semestres</option>' + opcionesSemestre({ conConteo: true });
    if (_semAlumnosPendiente) fs.value = String(_semAlumnosPendiente);   // viene de "Ver alumnos" en Gestión de semestres
  }
  _semAlumnosPendiente = null;
  cargarTablaAlumnos(q);
}

// Buscar escribiendo: solo se repinta la TABLA (el campo conserva el cursor) y se espera a que
// termines de teclear. Si llegan respuestas desordenadas, solo se usa la de la última búsqueda.
let _alumnosSeq = 0, _busqTimer = null;
function buscarAlumnos(v) {
  clearTimeout(_busqTimer);
  _busqTimer = setTimeout(() => cargarTablaAlumnos(v), 250);
}
function recargarAlumnos() {
  cargarTablaAlumnos(document.getElementById('busq-alumno')?.value || '');
}

async function cargarTablaAlumnos(q = '') {
  const seq = ++_alumnosSeq;
  const semestre = document.getElementById('filtro-sem-alumno')?.value || '';
  const datos = await apiGet('alumnos_list', semestre ? { q, semestre } : { q });
  if (seq !== _alumnosSeq || !document.getElementById('tbl-alumnos')) return;
  if (!Array.isArray(datos)) {
    document.getElementById('tbl-alumnos').innerHTML =
      `<div class="empty-state"><i class="ti ti-alert-circle"></i><p>${escHtmlSafe(datos.error || 'No se pudo cargar')}</p></div>`;
    return;
  }
  _alumnos = datos;

  const colSpan = ES_ADMIN ? '7' : '6';
  const tbody = _alumnos.length ? _alumnos.map(a => {
    const nombre = `${a.nombre} ${a.apellido_paterno} ${a.apellido_materno}`;
    const initials = (a.nombre[0]||'') + (a.apellido_paterno[0]||'');
    // El nombre va en un atributo data-* (escapado) y no dentro del onclick: un apóstrofo o comilla ya no rompe el botón
    const safe = escHtmlSafe(nombre);
    // Clic en la foto = verla en grande
    const avatar = a.foto
      ? `<img src="${escHtmlSafe(a.foto)}" class="foto-click" data-nombre="${safe}"
           data-dato="${escHtmlSafe(a.numero_control)} · ${escHtmlSafe(a.grupo)}" title="${escHtmlSafe(t('ver_foto'))}"
           onclick="verFoto(this)" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid var(--border2)">`
      : `<div class="avatar" style="font-size:.7rem">${escHtmlSafe(initials.toUpperCase())}</div>`;
    const acciones = ES_ADMIN ? `
      <td><div class="acciones-fila">
        <button class="btn btn-sm" title="Editar" onclick="abrirModalAlumno(${a.id_alumno})">
          <i class="ti ti-edit"></i>
        </button>
        <button class="btn btn-sm btn-danger" title="Eliminar" data-nombre="${safe}" onclick="eliminarAlumno(${a.id_alumno}, this.dataset.nombre)">
          <i class="ti ti-trash"></i>
        </button>
        <button class="btn btn-sm btn-success" title="Enviar SMS" data-nombre="${safe}" onclick="abrirSMS(${a.id_alumno}, this.dataset.nombre)">
          <i class="ti ti-message-2"></i>
        </button>
      </div></td>` : '';
    return `<tr>
      <td><div style="display:flex;align-items:center;gap:.7rem">${avatar}
        <div>
          <div style="font-weight:500;font-size:.85rem">${safe}</div>
          <div style="font-size:.72rem;color:var(--text3);font-family:var(--mono)">${escHtmlSafe(a.numero_control)}</div>
        </div>
      </div></td>
      <td><span class="badge badge-gray">${escHtmlSafe(a.grupo)}</span></td>
      <td>${escHtmlSafe(a.especialidad)}</td>
      <td><span class="badge badge-blue">Sem. ${escHtmlSafe(a.semestre)}</span></td>
      <td>${a.tutor_nombre ? escHtmlSafe(a.tutor_nombre) : '<span style="color:var(--text3)">—</span>'}</td>
      <td>${a.tutor_academico ? escHtmlSafe(a.tutor_academico) : '<span style="color:var(--text3)">—</span>'}</td>
      ${acciones}
    </tr>`;
  }).join('') : `<tr><td colspan="${colSpan}">
    <div class="empty-state"><i class="ti ti-users"></i><p>No se encontraron alumnos</p></div>
  </td></tr>`;

  const accionesHeader = ES_ADMIN ? '<th>Acciones</th>' : '';
  document.getElementById('tbl-alumnos').innerHTML = `
  <table>
    <thead><tr>
      <th>Alumno</th><th>Grupo</th><th>Especialidad</th>
      <th>Semestre</th><th>Tutor</th><th>${t('col_tutor_acad')}</th>${accionesHeader}
    </tr></thead>
    <tbody>${tbody}</tbody>
  </table>`;
}

/** Escapa texto para meterlo en HTML sin que se interprete como código. */
function escHtmlSafe(t) {
  return String(t ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

// ── Turno automático según el grupo ─────────────────────────────
// Convención del plantel (la misma que aplica api.php): manda la LETRA FINAL del grupo.
//   AM, BM → Matutino   ·   AV → Vespertino   (5AV, BV, etc. también funcionan)
// Con un grupo reconocido el turno se rellena solo y el campo queda bloqueado;
// solo vuelve a poder elegirse si el grupo está vacío o no termina en M ni V.
function turnoDeGrupo(grupo) {
  const letra = String(grupo || '').trim().toUpperCase().slice(-1);
  return letra === 'V' ? 'Vespertino' : (letra === 'M' ? 'Matutino' : null);
}

function sincronizarTurno() {
  const sel   = document.getElementById('f-turno');
  const hint  = document.getElementById('f-turno-hint');
  const grupo = document.getElementById('f-grupo').value.trim().toUpperCase();
  const turno = turnoDeGrupo(grupo);
  if (turno) {
    sel.value    = turno;
    sel.disabled = true;      // un campo deshabilitado sigue dando su .value al guardar
    hint.textContent = `Automático: el grupo ${grupo} es ${turno.toLowerCase()}. Cambia el grupo para cambiar el turno.`;
  } else {
    sel.disabled = false;
    hint.textContent = grupo ? 'Grupo no reconocido (usa AM, BM o AV): elige el turno a mano.' : '';
  }
}

async function abrirModalAlumno(id = null) {
  // Cargar especialidades y tutores
  // Las especialidades se leen de la base de datos (tabla `especialidades`), no de una lista escrita a mano
  const [especialidades, tutResp] = await Promise.all([
    apiGet('especialidades_list'),
    apiGet('tutores_list'),
    cargarSemestres(),
    cargarGruposValidos(),
  ]);
  // Solo semestres activos (más el que ya tiene el alumno, si lo desactivaron después)
  const llenarSemestres = (actual = null) => {
    document.getElementById('f-semestre').innerHTML = opcionesSemestre({ soloActivos: true, incluir: actual });
  };
  llenarSemestres();

  document.getElementById('f-especialidad').innerHTML = Array.isArray(especialidades)
    ? especialidades.map(e => `<option value="${e.id_especialidad}" data-clave="${escHtmlSafe(e.clave || '')}">${escHtmlSafe(e.nombre)}</option>`).join('')
    : '';

  document.getElementById('f-tutor').innerHTML =
    `<option value="">— Sin tutor —</option>` +
    (tutResp || []).map(t =>
      `<option value="${t.id_tutor}">${escHtmlSafe(`${t.apellido_paterno} ${t.apellido_materno || ''} ${t.nombre}`.replace(/\s+/g, ' ') + ` (${t.parentesco})`)}</option>`
    ).join('');

  // Limpiar form
  ['f-id','f-nombre','f-ap-paterno','f-ap-materno','f-num-control','f-codigo','f-grupo']
    .forEach(id => document.getElementById(id).value = '');
  document.getElementById('foto-preview').innerHTML =
    '<i class="ti ti-user-plus foto-placeholder"></i>';
  document.getElementById('f-foto-file').value = '';   // olvida la foto elegida en la vez anterior
  _fotoNueva = null; _fotoPromesa = null;
  const fSem = document.getElementById('f-semestre');
  if ([...fSem.options].some(o => o.value === '4')) fSem.value = '4';   // el más común al dar de alta
  document.getElementById('f-turno').value = 'Matutino';
  document.getElementById('f-tutor').value = '';
  sincronizarTurno();   // formulario vacío: turno libre y sin nota
  sincronizarSemestreCB();   // si la primera especialidad de la lista es Componente básico, fija 1.er semestre
  _ultimoAvisoGrupo = ''; ['f-grupo', 'f-especialidad'].forEach(id => document.getElementById(id).classList.remove('campo-error'));
  document.getElementById('modal-alumno-title').textContent = 'Nuevo alumno';

  if (id) {
    document.getElementById('modal-alumno-title').textContent = 'Editar alumno';
    const a = await apiGet('alumno_get', { id });
    if (a.error) { toast(a.error, 'error'); return; }
    document.getElementById('f-id').value           = a.id_alumno;
    document.getElementById('f-nombre').value       = a.nombre;
    document.getElementById('f-ap-paterno').value   = a.apellido_paterno;
    document.getElementById('f-ap-materno').value   = a.apellido_materno;
    document.getElementById('f-num-control').value  = a.numero_control;
    document.getElementById('f-codigo').value       = a.codigo_barras;
    document.getElementById('f-grupo').value        = a.grupo;
    llenarSemestres(a.semestre);
    document.getElementById('f-semestre').value     = a.semestre;
    document.getElementById('f-turno').value        = a.turno;
    document.getElementById('f-especialidad').value = a.id_especialidad;
    document.getElementById('f-tutor').value        = a.id_tutor || '';
    sincronizarTurno();   // al editar, el turno se ajusta al grupo guardado
    sincronizarSemestreCB();   // un alumno de Componente básico guardado en otro semestre se corrige a 1
    _ultimoAvisoGrupo = ''; ['f-grupo', 'f-especialidad'].forEach(id => document.getElementById(id).classList.remove('campo-error'));
    revisarGrupoEspecialidad();   // si un alumno ya guardado no cumple la regla, se le avisa al abrirlo
    if (a.foto) {
      document.getElementById('foto-preview').innerHTML = `<img src="${escHtmlSafe(a.foto)}" alt="">`;
    }
  }

  openModal('modal-alumno');
}

// ── Foto del alumno ─────────────────────────────────────────────
// La foto se reduce en el navegador ANTES de subirla (las del celular pesan varios MB y
// hacían lento el guardado o eran rechazadas). Queda en ~1200 px, JPG de buena calidad,
// normalmente entre 200 y 500 KB (muy por debajo del límite de 2 MB).
let _fotoNueva   = null;   // data URL ya reducida, lista para enviar
let _fotoPromesa = null;   // mientras se está reduciendo

function reducirImagen(file, maxLado = 1200, calidad = 0.92) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => {
      URL.revokeObjectURL(url);
      const k = Math.min(1, maxLado / Math.max(img.naturalWidth, img.naturalHeight));
      const c = document.createElement('canvas');
      c.width  = Math.max(1, Math.round(img.naturalWidth  * k));
      c.height = Math.max(1, Math.round(img.naturalHeight * k));
      const ctx = c.getContext('2d');
      ctx.fillStyle = '#fff';                       // fondo blanco para PNG con transparencia
      ctx.fillRect(0, 0, c.width, c.height);
      ctx.drawImage(img, 0, 0, c.width, c.height);
      resolve(c.toDataURL('image/jpeg', calidad));
    };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('formato')); };
    img.src = url;
  });
}

document.getElementById('f-foto-file').addEventListener('change', function() {
  const file = this.files[0];
  _fotoNueva = null;
  if (!file) { _fotoPromesa = null; return; }
  if (!file.type.startsWith('image/')) {
    toast('El archivo no es una imagen', 'error'); this.value = ''; _fotoPromesa = null; return;
  }
  document.getElementById('foto-preview').innerHTML = '<div class="spinner" style="margin:auto"></div>';
  _fotoPromesa = reducirImagen(file)
    .then(dataUrl => {
      _fotoNueva = dataUrl;
      document.getElementById('foto-preview').innerHTML = `<img src="${dataUrl}" alt="">`;
    })
    .catch(() => {
      _fotoNueva = null;
      this.value = '';
      document.getElementById('foto-preview').innerHTML = '<i class="ti ti-user-plus foto-placeholder"></i>';
      toast('No se pudo leer la imagen. Usa JPG, PNG o WEBP.', 'error');
    });
});

// ── Grupos válidos (tabla `grupos` de la base: AM, AV, BM…) ──────────────────
let _gruposValidos = [];
async function cargarGruposValidos() {
  try {
    const g = await apiGet('grupos_catalogo');
    if (Array.isArray(g) && g.length) _gruposValidos = g;
  } catch (e) { /* se conserva la última lista */ }
  if (!_gruposValidos.length) _gruposValidos = [...GRUPOS_BASE];
  const dl = document.getElementById('f-grupo-lista');
  if (dl) dl.innerHTML = _gruposValidos.map(g => `<option value="${escHtmlSafe(g)}">`).join('');
  return _gruposValidos;
}

/** Error si el grupo escrito no existe ("5AV" se revisa como "AV"). */
function errorGrupoNoExiste() {
  const grupo = document.getElementById('f-grupo').value.trim().toUpperCase();
  if (!grupo || !_gruposValidos.length) return null;
  if (_gruposValidos.includes(grupo.replace(/^\d+/, ''))) return null;
  return `El grupo "${grupo}" no existe. Grupos válidos: ${_gruposValidos.join(', ')}.`;
}

// ── Regla: el grupo BM es solo de Administración de Recursos Humanos ─────────
// Devuelve el mensaje de error, o null si el grupo y la especialidad del formulario son compatibles.
// (El servidor repite esta misma comprobación: esta solo avisa antes y al momento.)
function errorGrupoEspecialidad() {
  const grupo = document.getElementById('f-grupo').value.trim().toUpperCase();
  if (!/^\d*BM$/.test(grupo)) return null;                       // BM, 5BM...
  const sel = document.getElementById('f-especialidad');
  const op  = sel.options[sel.selectedIndex];
  if (!op || !op.value) return null;
  const clave  = (op.dataset.clave || '').toUpperCase();
  const nombre = (op.textContent || '').trim();
  if (clave === 'ARH' || nombre.toLowerCase().includes('recursos humanos')) return null;
  return `El grupo BM es solo de Administración de Recursos Humanos. "${nombre}" no puede estar en BM: cambia el grupo o la especialidad.`;
}

// ── Regla: Componente básico solo existe en primer semestre ───────────────────
// (El servidor repite la misma comprobación al guardar y al importar.)
function esComponenteBasico() {
  const sel = document.getElementById('f-especialidad');
  const op  = sel.options[sel.selectedIndex];
  if (!op || !op.value) return false;
  const clave = (op.dataset.clave || '').toUpperCase();
  return clave === 'CB' || /componente\s+b[aá]sico/i.test(op.textContent || '');
}

// Con Componente básico el semestre se fija en 1 y no se puede cambiar.
// avisar = true cuando la persona cambia la especialidad a mano.
function sincronizarSemestreCB(avisar = false) {
  const sem  = document.getElementById('f-semestre');
  const hint = document.getElementById('f-semestre-hint');
  if (!sem) return;
  if (esComponenteBasico()) {
    if (![...sem.options].some(o => o.value === '1')) {
      sem.innerHTML = opcionesSemestre({ soloActivos: true, incluir: 1 });
    }
    const antes = sem.value;
    sem.value    = '1';
    sem.disabled = true;     // deshabilitado: sigue dando su .value al guardar
    hint.textContent = antes && antes !== '1'
      ? 'Componente básico solo es de primer semestre: se cambió a Primer semestre. Guarda para corregirlo.'
      : 'Componente básico solo es de primer semestre.';
    if (avisar && antes && antes !== '1') toast('Componente básico solo es de primer semestre: el semestre se cambió a Primer semestre.', 'info', 5000);
  } else {
    sem.disabled = false;
    hint.textContent = '';
  }
}

let _ultimoAvisoGrupo = '';
// Marca en rojo los campos en conflicto y avisa con una notificación (una sola vez por cada conflicto nuevo).
// avisar = false mientras se escribe: solo se pinta en rojo (no sale un aviso por cada letra);
// el aviso sale al terminar de escribir (al salir del campo) y al intentar guardar.
function revisarGrupoEspecialidad(avisar = true) {
  const noExiste = errorGrupoNoExiste();
  const msg = noExiste || errorGrupoEspecialidad();
  document.getElementById('f-grupo').classList.toggle('campo-error', !!msg);
  document.getElementById('f-especialidad').classList.toggle('campo-error', !!msg && !noExiste);
  if (msg && avisar && msg !== _ultimoAvisoGrupo) toast(msg, 'error', 6000);
  if (avisar || !msg) _ultimoAvisoGrupo = msg || '';
  return msg;
}

let _guardandoAlumno = false;

async function guardarAlumno() {
  if (_guardandoAlumno) return;            // evita doble clic mientras se guarda
  if (_fotoPromesa) await _fotoPromesa;    // espera a que termine de reducirse la foto
  const foto_base64 = _fotoNueva;          // null = no se cambió la foto

  const payload = {
    id_alumno:        document.getElementById('f-id').value || 0,
    nombre:           document.getElementById('f-nombre').value.trim(),
    apellido_paterno: document.getElementById('f-ap-paterno').value.trim(),
    apellido_materno: document.getElementById('f-ap-materno').value.trim(),
    numero_control:   document.getElementById('f-num-control').value.trim(),
    codigo_barras:    document.getElementById('f-codigo').value.trim(),
    grupo:            document.getElementById('f-grupo').value.trim(),
    semestre:         document.getElementById('f-semestre').value,
    turno:            document.getElementById('f-turno').value,
    id_especialidad:  document.getElementById('f-especialidad').value,
    id_tutor:         document.getElementById('f-tutor').value,
    foto_base64,
  };

  if (!payload.nombre || !payload.codigo_barras || !payload.numero_control) {
    toast('Completa los campos obligatorios', 'error');
    return;
  }

  // Grupo que no existe, o BM fuera de Recursos Humanos: no se manda al servidor
  const errorGrupo = errorGrupoNoExiste() || errorGrupoEspecialidad();
  if (errorGrupo) { _ultimoAvisoGrupo = ''; revisarGrupoEspecialidad(); return; }
  if (esComponenteBasico() && payload.semestre !== '1') {
    toast('Componente básico solo es de primer semestre.', 'error'); sincronizarSemestreCB(); return;
  }

  _guardandoAlumno = true;
  const btnGuardar = document.querySelector('#modal-alumno .btn-primary');
  if (btnGuardar) btnGuardar.disabled = true;
  let res;
  try {
    res = await apiPost('alumno_save', payload);
  } catch (e) {
    res = { error: e.message };
  } finally {
    _guardandoAlumno = false;
    if (btnGuardar) btnGuardar.disabled = false;
  }
  if (res && res.ok) {
    toast(res.msg, 'success');
    closeModal('modal-alumno');
    recargarAlumnos();
  } else {
    toast((res && res.error) || 'Error al guardar', 'error');
  }
}

async function eliminarAlumno(id, nombre) {
  if (!confirm(`¿Dar de baja a ${nombre}?`)) return;
  const res = await apiPost('alumno_delete', { id });
  if (res.ok) { toast('Alumno dado de baja', 'success'); recargarAlumnos(); }
  else toast(res.error, 'error');
}

// ── Importar alumnos desde Excel / CSV ──────────────────────────
// El archivo se lee en el navegador: las columnas se reconocen por su encabezado
// (sin importar mayúsculas, acentos o espacios) y se manda al servidor solo la lista
// de alumnos. Todos quedan en la especialidad elegida en el modal.
const IMP_COLUMNAS = {
  numero_control:   ['numerodecontrol', 'numerocontrol', 'numcontrol', 'nodecontrol', 'nocontrol', 'ncontrol', 'control', 'matricula'],
  apellido_paterno: ['apellidopaterno', 'paterno', 'appaterno', 'apaterno', 'primerapellido', 'appat'],
  apellido_materno: ['apellidomaterno', 'materno', 'apmaterno', 'amaterno', 'segundoapellido', 'apmat'],
  nombre:           ['nombres', 'nombre', 'nombredelalumno'],
  nombre_completo:  ['nombrecompleto', 'nombrecompletodelalumno', 'alumno', 'apellidosynombre', 'apellidosynombres', 'nombreyapellidos'],
  codigo_barras:    ['codigodebarras', 'codigobarras', 'codbarras', 'barras', 'codigo'],
  grupo:            ['grupo', 'grp'],
  semestre:         ['semestre', 'sem'],
  turno:            ['turno'],
};
let _imp = { filas: [], archivo: '' };
let _xlsxPromesa = null;

const normEncabezado = s => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '')
  .toLowerCase().replace(/[^a-z0-9]/g, '');

/** El lector de Excel (SheetJS) solo se descarga cuando se elige un .xlsx/.xls. Los CSV se leen sin él. */
function cargarLectorExcel() {
  if (window.XLSX) return Promise.resolve(window.XLSX);
  return _xlsxPromesa ||= new Promise((ok, mal) => {
    const s = document.createElement('script');
    s.src = 'https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js';
    s.onload  = () => ok(window.XLSX);
    s.onerror = () => { _xlsxPromesa = null; s.remove();
      mal(new Error('No se pudo cargar el lector de Excel (¿sin internet?). Guarda el archivo como CSV e inténtalo de nuevo.')); };
    document.head.appendChild(s);
  });
}

/** CSV → filas. Detecta el separador (, ; o tabulador) y respeta los campos entre comillas. */
function parsearCSV(texto) {
  texto = texto.replace(/^﻿/, '');
  const muestra = texto.slice(0, 3000);
  const sep = [',', ';', '\t'].map(c => [c, muestra.split(c).length]).sort((a, b) => b[1] - a[1])[0][0];
  const filas = []; let fila = [], campo = '', comillas = false;
  for (let i = 0; i < texto.length; i++) {
    const ch = texto[i];
    if (comillas) {
      if (ch === '"') { if (texto[i + 1] === '"') { campo += '"'; i++; } else comillas = false; }
      else campo += ch;
    } else if (ch === '"') comillas = true;
    else if (ch === sep) { fila.push(campo); campo = ''; }
    else if (ch === '\n' || ch === '\r') {
      if (ch === '\r' && texto[i + 1] === '\n') i++;
      fila.push(campo); filas.push(fila); fila = []; campo = '';
    } else campo += ch;
  }
  if (campo !== '' || fila.length) { fila.push(campo); filas.push(fila); }
  return filas;
}

/** Lee el archivo y devuelve una matriz de celdas (texto). */
async function leerMatrizArchivo(file) {
  const buf = await file.arrayBuffer();
  if (/\.csv$/i.test(file.name)) {
    let texto;
    try { texto = new TextDecoder('utf-8', { fatal: true }).decode(buf); }
    catch (e) { texto = new TextDecoder('windows-1252').decode(buf); }   // CSV guardado por Excel con acentos
    return parsearCSV(texto);
  }
  const XLSX = await cargarLectorExcel();
  const libro = XLSX.read(buf, { type: 'array' });
  const hoja  = libro.Sheets[libro.SheetNames[0]];
  // raw: los números largos (número de control) llegan completos, no como 2.43E+13
  return XLSX.utils.sheet_to_json(hoja, { header: 1, raw: true, defval: '' });
}

const celdaTexto = v => (typeof v === 'number' ? (Number.isInteger(v) ? v.toFixed(0) : String(v)) : String(v ?? '')).trim();

/** Busca la fila de encabezados (puede haber títulos arriba) y qué columna es cada dato. */
function detectarColumnas(matriz) {
  for (let r = 0; r < Math.min(matriz.length, 20); r++) {
    const mapa = {};
    (matriz[r] || []).forEach((celda, c) => {
      const n = normEncabezado(celda);
      if (!n) return;
      for (const [campo, nombres] of Object.entries(IMP_COLUMNAS)) {
        if (mapa[campo] === undefined && nombres.includes(n)) { mapa[campo] = c; break; }
      }
    });
    const tieneNombre = mapa.nombre !== undefined || mapa.nombre_completo !== undefined;
    if (mapa.numero_control !== undefined && tieneNombre) {
      // Una sola columna "Nombre" sin apellidos aparte = nombre completo
      if (mapa.apellido_paterno === undefined && mapa.nombre_completo === undefined) {
        mapa.nombre_completo = mapa.nombre; delete mapa.nombre;
      }
      return { fila: r, mapa };
    }
  }
  return null;
}

/** "PEREZ LOPEZ JUAN CARLOS" o "PEREZ LOPEZ, JUAN CARLOS" → apellidos primero, como en las listas escolares. */
function separarNombreCompleto(txt) {
  const limpio = txt.replace(/\s+/g, ' ').trim();
  if (limpio.includes(',')) {
    const [apes, nom] = limpio.split(',', 2).map(s => s.trim());
    const p = apes.split(' ');
    return { apellido_paterno: p[0] || '', apellido_materno: p.slice(1).join(' '), nombre: nom };
  }
  const p = limpio.split(' ');
  if (p.length >= 3) return { apellido_paterno: p[0], apellido_materno: p[1], nombre: p.slice(2).join(' ') };
  return { apellido_paterno: p[0] || '', apellido_materno: '', nombre: p[1] || '' };
}

async function abrirModalImportar() {
  const [esps] = await Promise.all([apiGet('especialidades_list'), cargarSemestres()]);
  document.getElementById('imp-esp').innerHTML = '<option value="">— Elige la especialidad —</option>' +
    (Array.isArray(esps) ? esps.map(e => `<option value="${e.id_especialidad}">${escHtmlSafe(e.nombre)}</option>`).join('') : '');
  document.getElementById('imp-sem').innerHTML = '<option value="">— Del archivo —</option>' + opcionesSemestre({ soloActivos: true });
  document.getElementById('imp-grupo').value = '';
  document.getElementById('imp-archivo').value = '';
  document.getElementById('imp-actualizar').checked = false;
  document.getElementById('imp-vista').innerHTML = '';
  document.getElementById('imp-btn').disabled = true;
  _imp = { filas: [], archivo: '' };
  openModal('modal-importar');
}

async function leerArchivoImportar(file) {
  const vista = document.getElementById('imp-vista');
  const btn   = document.getElementById('imp-btn');
  btn.disabled = true;
  _imp = { filas: [], archivo: '' };
  if (!file) { vista.innerHTML = ''; return; }
  vista.innerHTML = `<div style="padding:1rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>`;

  let matriz;
  try { matriz = await leerMatrizArchivo(file); }
  catch (e) {
    vista.innerHTML = `<div class="empty-state"><i class="ti ti-alert-circle"></i><p>${escHtmlSafe(e.message || 'No se pudo leer el archivo.')}</p></div>`;
    return;
  }

  const det = detectarColumnas(matriz);
  if (!det) {
    vista.innerHTML = `<div class="empty-state"><i class="ti ti-table-off"></i>
      <p>No encontré los encabezados. El archivo necesita al menos una columna <b>Número de control</b>
      y una de <b>Nombre</b> (o Nombre completo). Usa la plantilla como guía.</p></div>`;
    return;
  }

  const { fila: filaEnc, mapa } = det;
  const val = (fila, campo) => mapa[campo] === undefined ? '' : celdaTexto(fila[mapa[campo]]);
  const filas = [];
  for (let r = filaEnc + 1; r < matriz.length; r++) {
    const f = matriz[r] || [];
    if (!f.some(c => celdaTexto(c) !== '')) continue;   // fila vacía
    let nombres = { nombre: val(f, 'nombre'), apellido_paterno: val(f, 'apellido_paterno'), apellido_materno: val(f, 'apellido_materno') };
    if (mapa.nombre_completo !== undefined && !nombres.apellido_paterno) nombres = separarNombreCompleto(val(f, 'nombre_completo'));
    filas.push({
      fila: r + 1,   // número de fila como lo ve la persona en Excel
      ...nombres,
      numero_control: val(f, 'numero_control'),
      codigo_barras:  val(f, 'codigo_barras'),
      grupo:          val(f, 'grupo'),
      semestre:       val(f, 'semestre').replace(/\D/g, ''),
      turno:          val(f, 'turno'),
    });
  }
  _imp = { filas, archivo: file.name };

  const etiquetas = { numero_control: 'Número de control', apellido_paterno: 'Ap. paterno', apellido_materno: 'Ap. materno',
    nombre: 'Nombre', nombre_completo: 'Nombre completo', codigo_barras: 'Código de barras', grupo: 'Grupo', semestre: 'Semestre', turno: 'Turno' };
  const encontradas = Object.keys(mapa).map(k => `<span class="badge badge-green" style="margin:.1rem .2rem .1rem 0">${etiquetas[k]}</span>`).join('');
  const faltan = ['grupo', 'semestre'].filter(k => mapa[k] === undefined)
    .map(k => `<span class="badge badge-amber" style="margin:.1rem .2rem .1rem 0">${etiquetas[k]}: usa el valor de arriba</span>`).join('');

  const muestra = filas.slice(0, 8).map(f => `<tr>
      <td style="color:var(--text3);font-family:var(--mono)">${f.fila}</td>
      <td style="font-family:var(--mono)">${escHtmlSafe(f.numero_control)}</td>
      <td>${escHtmlSafe(`${f.apellido_paterno} ${f.apellido_materno} ${f.nombre}`)}</td>
      <td>${escHtmlSafe(f.grupo || '—')}</td><td>${escHtmlSafe(f.semestre || '—')}</td></tr>`).join('');

  vista.innerHTML = `
    <div style="font-size:.8rem;margin-bottom:.5rem"><b>${filas.length}</b> alumno(s) en <b>${escHtmlSafe(file.name)}</b>
      (encabezados en la fila ${filaEnc + 1})</div>
    <div style="margin-bottom:.6rem">${encontradas}${faltan}</div>
    ${filas.length ? `<div class="table-wrap" style="max-height:260px;overflow:auto">
      <table><thead><tr><th>Fila</th><th>No. control</th><th>Alumno</th><th>Grupo</th><th>Sem.</th></tr></thead>
      <tbody>${muestra}</tbody></table></div>
      ${filas.length > 8 ? `<div style="font-size:.72rem;color:var(--text3);margin-top:.3rem">…y ${filas.length - 8} más</div>` : ''}`
      : '<div class="empty-state"><p>El archivo no tiene alumnos debajo de los encabezados.</p></div>'}`;
  btn.disabled = !filas.length;
}

let _importando = false;
async function ejecutarImportacion() {
  if (_importando || !_imp.filas.length) return;
  const espSel = document.getElementById('imp-esp');
  if (!espSel.value) { toast('Elige la especialidad donde se cargarán los alumnos', 'error'); espSel.focus(); return; }
  const espNombre = espSel.options[espSel.selectedIndex].text;
  if (!confirm(`Se cargarán ${_imp.filas.length} alumno(s) en la especialidad ${espNombre}. ¿Continuar?`)) return;

  _importando = true;
  const btn = document.getElementById('imp-btn');
  btn.disabled = true;
  btn.innerHTML = '<div class="spinner" style="width:14px;height:14px"></div> Importando…';
  let res;
  try {
    res = await apiPost('alumnos_importar', {
      id_especialidad: espSel.value,
      semestre_def:    document.getElementById('imp-sem').value,
      grupo_def:       document.getElementById('imp-grupo').value.trim(),
      actualizar:      document.getElementById('imp-actualizar').checked,
      filas:           _imp.filas,
    });
  } catch (e) { res = { error: e.message }; }
  finally {
    _importando = false;
    btn.innerHTML = '<i class="ti ti-upload"></i> Importar';
  }

  if (!res || !res.ok) { btn.disabled = false; toast((res && res.error) || 'No se pudo importar', 'error', 6000); return; }

  const errores = res.errores || [];
  const extra   = res.errores_extra ? `<div style="font-size:.72rem;color:var(--text3)">…y ${res.errores_extra} error(es) más</div>` : '';
  document.getElementById('imp-vista').innerHTML = `
    <div class="stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:.75rem">
      <div class="stat-card green"><div class="stat-label">Nuevos</div><div class="stat-value">${res.insertados}</div></div>
      <div class="stat-card blue"><div class="stat-label">Actualizados</div><div class="stat-value">${res.actualizados}</div></div>
      <div class="stat-card amber"><div class="stat-label">Ya existían (omitidos)</div><div class="stat-value">${res.omitidos}</div></div>
      <div class="stat-card red"><div class="stat-label">Con error</div><div class="stat-value">${errores.length + (res.errores_extra || 0)}</div></div>
    </div>
    <div style="font-size:.8rem;margin-bottom:.5rem">Especialidad: <b>${escHtmlSafe(res.especialidad)}</b></div>
    ${errores.length ? `<div class="table-wrap" style="max-height:220px;overflow:auto">
      <table><thead><tr><th>Fila</th><th>Motivo</th></tr></thead><tbody>
      ${errores.map(e => `<tr><td style="font-family:var(--mono)">${e.fila}</td><td>${escHtmlSafe(e.motivo)}</td></tr>`).join('')}
      </tbody></table></div>${extra}` : ''}`;
  _imp = { filas: [], archivo: '' };
  document.getElementById('imp-archivo').value = '';
  toast(`Importación terminada: ${res.insertados} nuevo(s), ${res.actualizados} actualizado(s)`, 'success', 5000);
  recargarAlumnos();
}

function descargarPlantillaImportar() {
  const csv = '﻿' + [
    'Numero de control,Apellido paterno,Apellido materno,Nombre,Grupo,Semestre,Turno,Codigo de barras',
    '24000000000000,SALAZAR,MEDINA,ANA SOFÍA,AV,5,Vespertino,24000000000000',
  ].join('\r\n');
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
  a.download = 'plantilla_alumnos.csv';
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}

// ── Exportar alumnos (Excel, CSV o JSON) ────────────────────────
// Los datos los da el servidor (alumnos_exportar) y el archivo se arma aquí, sin librerías
// externas: así también funciona sin internet. Los encabezados son los mismos que reconoce
// Importar, por lo que un CSV o Excel exportado se puede volver a cargar.
const EXP_COLUMNAS = [
  ['numero_control', 'Número de control', 18], ['apellido_paterno', 'Apellido paterno', 16],
  ['apellido_materno', 'Apellido materno', 16], ['nombre', 'Nombre', 22], ['grupo', 'Grupo', 7],
  ['semestre', 'Semestre', 9], ['turno', 'Turno', 11], ['codigo_barras', 'Código de barras', 18],
  ['especialidad', 'Especialidad', 22], ['estado', 'Estado', 9], ['tutor', 'Tutor', 26],
  ['parentesco', 'Parentesco', 11], ['tutor_telefono', 'Teléfono del tutor', 15],
  ['tutor_email', 'Correo del tutor', 26], ['tutor_academico', 'Tutor académico', 26],
];
let _exp = { datos: null, filtros: null, seq: 0, timer: null };

async function abrirModalExportar() {
  const [esps] = await Promise.all([apiGet('especialidades_list'), cargarSemestres(), cargarGruposValidos()]);
  document.getElementById('exp-sem').innerHTML = '<option value="0">Todos los semestres</option>' + opcionesSemestre();
  document.getElementById('exp-esp').innerHTML = '<option value="0">Todas las especialidades</option>' +
    (Array.isArray(esps) ? esps.map(e => `<option value="${e.id_especialidad}">${escHtmlSafe(e.nombre)}</option>`).join('') : '');
  // Si en la lista de alumnos hay un semestre filtrado, se propone ese mismo
  const filtroLista = document.getElementById('filtro-sem-alumno')?.value || '';
  document.getElementById('exp-sem').value = filtroLista || '0';
  document.getElementById('exp-grupo').value = '';
  document.getElementById('exp-estado').value = 'todos';
  openModal('modal-exportar');
  vistaExportar();
}

function filtrosExportar() {
  const sem = document.getElementById('exp-sem'), esp = document.getElementById('exp-esp');
  return {
    semestre:        sem.value,
    id_especialidad: esp.value,
    grupo:           document.getElementById('exp-grupo').value.trim().toUpperCase(),
    estado:          document.getElementById('exp-estado').value,
    espNombre:       esp.value !== '0' ? esp.options[esp.selectedIndex].text : '',
  };
}

function vistaExportarPronto() { clearTimeout(_exp.timer); _exp.timer = setTimeout(vistaExportar, 300); }

/** Pide los alumnos que coinciden con los filtros y muestra cuántos son y una muestra. */
async function vistaExportar() {
  const seq   = ++_exp.seq;
  const vista = document.getElementById('exp-vista');
  const btn   = document.getElementById('exp-btn');
  const f     = filtrosExportar();
  btn.disabled = true;
  _exp.datos = null;
  if (f.grupo && !/^[A-Z0-9Ñ]{1,6}$/.test(f.grupo)) {
    vista.innerHTML = '<div class="empty-state"><p>Escribe un grupo válido (por ejemplo AV, AM o BM).</p></div>';
    return;
  }
  vista.innerHTML = '<div style="padding:1rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>';
  const { espNombre, ...params } = f;
  let res;
  try { res = await apiGet('alumnos_exportar', params); } catch (e) { res = { error: e.message }; }
  if (seq !== _exp.seq) return;   // llegó una respuesta vieja: ya se pidió otra
  if (!res || !res.ok) {
    vista.innerHTML = `<div class="empty-state"><i class="ti ti-alert-circle"></i><p>${escHtmlSafe((res && res.error) || 'No se pudo consultar')}</p></div>`;
    return;
  }
  _exp.datos = res.alumnos; _exp.filtros = f;
  const al = res.alumnos;
  if (!al.length) {
    vista.innerHTML = '<div class="empty-state"><i class="ti ti-users-minus"></i><p>Ningún alumno coincide con esa selección.</p></div>';
    return;
  }
  // Resumen por grupo (ej. "6AV Programación: 21") para confirmar que es lo que se quiere guardar
  const grupos = {};
  al.forEach(a => { const k = `${a.semestre}${String(a.grupo).replace(/^\d+/, '')} ${a.especialidad}`; grupos[k] = (grupos[k] || 0) + 1; });
  const bajas = al.filter(a => a.estado === 'Baja').length;
  const chips = Object.entries(grupos).map(([g, n]) =>
    `<span class="badge badge-blue" style="margin:.1rem .25rem .1rem 0">${escHtmlSafe(g)}: ${n}</span>`).join('');
  const muestra = al.slice(0, 6).map(a => `<tr>
      <td style="font-family:var(--mono)">${escHtmlSafe(a.numero_control)}</td>
      <td>${escHtmlSafe(`${a.apellido_paterno} ${a.apellido_materno} ${a.nombre}`)}</td>
      <td>${escHtmlSafe(`${a.semestre}${String(a.grupo).replace(/^\d+/, '')}`)}</td>
      <td>${a.estado === 'Baja' ? '<span class="badge badge-gray">Baja</span>' : '<span class="badge badge-green">Activo</span>'}</td></tr>`).join('');
  vista.innerHTML = `
    <div style="font-size:.82rem;margin-bottom:.45rem"><b>${al.length}</b> alumno(s)${bajas ? ` · ${bajas} dado(s) de baja` : ''}</div>
    <div style="margin-bottom:.6rem">${chips}</div>
    <div class="table-wrap" style="max-height:220px;overflow:auto">
      <table><thead><tr><th>No. control</th><th>Alumno</th><th>Grupo</th><th>Estado</th></tr></thead>
      <tbody>${muestra}</tbody></table></div>
    ${al.length > 6 ? `<div style="font-size:.72rem;color:var(--text3);margin-top:.3rem">…y ${al.length - 6} más</div>` : ''}`;
  btn.disabled = false;
}

/** Nombre del archivo según lo elegido: alumnos_6AV_Programacion_2026-11-29.xlsx */
function nombreArchivoExportar(f, ext) {
  const limpio = s => String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9]+/g, '_').replace(/^_|_$/g, '');
  const partes = ['alumnos'];
  if (f.semestre !== '0' && f.grupo) partes.push(`${f.semestre}${f.grupo.replace(/^\d+/, '')}`);
  else if (f.semestre !== '0') partes.push(`${f.semestre}o_semestre`);
  else if (f.grupo) partes.push(`grupo_${f.grupo}`);
  else partes.push('todos');
  if (f.espNombre) partes.push(limpio(f.espNombre));
  if (f.estado === 'baja') partes.push('egresados');
  else if (f.estado === 'activos') partes.push('inscritos');
  const d = new Date(), dos = n => String(n).padStart(2, '0');
  partes.push(`${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`);
  return partes.join('_') + '.' + ext;
}

function descargarExportacion() {
  if (!_exp.datos || !_exp.datos.length) return;
  const formato = document.querySelector('input[name="exp-formato"]:checked')?.value || 'xlsx';
  const f = _exp.filtros, al = _exp.datos;
  let blob;
  if (formato === 'json') {
    const { espNombre, ...filtros } = f;
    blob = new Blob([JSON.stringify({ sistema: 'SECURITY 187', exportado: new Date().toISOString(), filtros, total: al.length, alumnos: al }, null, 2)],
                    { type: 'application/json' });
  } else if (formato === 'csv') {
    const celda = v => { const s = v == null ? '' : String(v); return /[",\r\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s; };
    const lineas = [EXP_COLUMNAS.map(c => celda(c[1])).join(',')]
      .concat(al.map(a => EXP_COLUMNAS.map(c => celda(a[c[0]])).join(',')));
    blob = new Blob(['﻿' + lineas.join('\r\n')], { type: 'text/csv;charset=utf-8' });   // BOM: Excel lee bien los acentos
  } else {
    blob = crearXlsx(al, 'Alumnos');
  }
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = nombreArchivoExportar(f, formato);
  document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 2000);
  toast(`Descargado: ${a.download} (${al.length} alumno(s))`, 'success', 5000);
}

/** Excel (.xlsx) mínimo: una hoja con encabezado en negritas, filtro, fila fija y todo como texto
 *  (el número de control no se convierte en 2.43E+13 ni pierde el 0 inicial). */
function crearXlsx(filas, hoja) {
  const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
                                  .replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F]/g, '');
  const col = i => { let s = ''; i++; while (i) { const m = (i - 1) % 26; s = String.fromCharCode(65 + m) + s; i = Math.floor((i - 1) / 26); } return s; };
  const ultima = col(EXP_COLUMNAS.length - 1), total = filas.length + 1;
  const celdaTxt = (ref, v, s) => `<c r="${ref}" t="inlineStr"${s ? ` s="${s}"` : ''}><is><t xml:space="preserve">${esc(v)}</t></is></c>`;
  const filasXml = [`<row r="1">${EXP_COLUMNAS.map((c, i) => celdaTxt(col(i) + 1, c[1], 1)).join('')}</row>`]
    .concat(filas.map((a, r) => `<row r="${r + 2}">${EXP_COLUMNAS.map((c, i) => {
      const ref = col(i) + (r + 2), v = a[c[0]];
      return c[0] === 'semestre' && v !== null && v !== '' ? `<c r="${ref}" s="2"><v>${Number(v)}</v></c>` : celdaTxt(ref, v, 2);
    }).join('')}</row>`)).join('');
  const sheet = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<dimension ref="A1:${ultima}${total}"/>
<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>
<sheetFormatPr defaultRowHeight="15"/>
<cols>${EXP_COLUMNAS.map((c, i) => `<col min="${i + 1}" max="${i + 1}" width="${c[2]}" customWidth="1"/>`).join('')}</cols>
<sheetData>${filasXml}</sheetData>
<autoFilter ref="A1:${ultima}${total}"/>
</worksheet>`;
  const archivos = {
    '[Content_Types].xml': `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>`,
    '_rels/.rels': `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>`,
    'xl/workbook.xml': `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="${esc(hoja)}" sheetId="1" r:id="rId1"/></sheets>
<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">'${esc(hoja)}'!$A$1:$${ultima}$${total}</definedName></definedNames>
</workbook>`,
    'xl/_rels/workbook.xml.rels': `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>`,
    'xl/styles.xml': `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<numFmts count="1"><numFmt numFmtId="164" formatCode="@"/></numFmts>
<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>
<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/><bgColor indexed="64"/></patternFill></fill></fills>
<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>
<border><left style="thin"><color rgb="FFD0D5DD"/></left><right style="thin"><color rgb="FFD0D5DD"/></right><top style="thin"><color rgb="FFD0D5DD"/></top><bottom style="thin"><color rgb="FFD0D5DD"/></bottom><diagonal/></border></borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
<xf numFmtId="164" fontId="1" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>
<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/></cellXfs>
<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>`,
    'xl/worksheets/sheet1.xml': sheet,
  };
  return new Blob([zipSinCompresion(archivos)],
                  { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
}

/** ZIP sin compresión (método "store"): es lo único que necesita un .xlsx para abrir en Excel. */
function zipSinCompresion(archivos) {
  const enc = new TextEncoder();
  const crcTabla = zipSinCompresion._t ||= Array.from({ length: 256 }, (_, n) => {
    let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1; return c >>> 0;
  });
  const crc32 = b => { let c = 0xFFFFFFFF; for (let i = 0; i < b.length; i++) c = crcTabla[(c ^ b[i]) & 0xFF] ^ (c >>> 8); return (c ^ 0xFFFFFFFF) >>> 0; };
  const partes = [], central = []; let offset = 0;
  const u16 = (v, a, i) => a.setUint16(i, v, true), u32 = (v, a, i) => a.setUint32(i, v, true);
  for (const [nombre, texto] of Object.entries(archivos)) {
    const nom = enc.encode(nombre), datos = enc.encode(texto), crc = crc32(datos);
    const loc = new DataView(new ArrayBuffer(30));
    u32(0x04034b50, loc, 0); u16(20, loc, 4); u16(0x0800, loc, 6); u16(0, loc, 8); u16(0, loc, 10); u16(0x21, loc, 12);
    u32(crc, loc, 14); u32(datos.length, loc, 18); u32(datos.length, loc, 22); u16(nom.length, loc, 26); u16(0, loc, 28);
    partes.push(new Uint8Array(loc.buffer), nom, datos);
    const cen = new DataView(new ArrayBuffer(46));
    u32(0x02014b50, cen, 0); u16(20, cen, 4); u16(20, cen, 6); u16(0x0800, cen, 8); u16(0, cen, 10); u16(0, cen, 12); u16(0x21, cen, 14);
    u32(crc, cen, 16); u32(datos.length, cen, 20); u32(datos.length, cen, 24); u16(nom.length, cen, 28);
    u16(0, cen, 30); u16(0, cen, 32); u16(0, cen, 34); u16(0, cen, 36); u32(0, cen, 38); u32(offset, cen, 42);
    central.push(new Uint8Array(cen.buffer), nom);
    offset += 30 + nom.length + datos.length;
  }
  const tamCentral = central.reduce((s, p) => s + p.length, 0);
  const fin = new DataView(new ArrayBuffer(22));
  u32(0x06054b50, fin, 0); u16(0, fin, 4); u16(0, fin, 6);
  u16(Object.keys(archivos).length, fin, 8); u16(Object.keys(archivos).length, fin, 10);
  u32(tamCentral, fin, 12); u32(offset, fin, 16); u16(0, fin, 20);
  return new Blob([...partes, ...central, new Uint8Array(fin.buffer)]);
}

// ================================================================
// SALIDA MASIVA
// ================================================================
const SM_MAX_MOTIVO = 120;
let _sm = { alumnos: [], sel: new Set(), enviando: false };

async function renderSalidaMasiva() {
  const c = document.getElementById('content');
  const opt = (v, txt) => `<option value="${v}">${txt}</option>`;
  c.innerHTML = `
  <div class="card">
    <div class="card-header">
      <span class="card-title"><i class="ti ti-door-exit"></i> ${t('sm_titulo')}</span>
    </div>
    <p class="grupo-ayuda" style="margin-top:0">${t('sm_desc')}</p>

    <div class="sm-filtros">
      <div class="form-group">
        <label>${t('sm_especialidad')}</label>
        <select id="sm-esp" onchange="previsualizarSalidaMasiva()">${opt('0', t('sm_todas'))}</select>
      </div>
      <div class="form-group">
        <label>${t('sm_semestre')}</label>
        <select id="sm-sem" onchange="previsualizarSalidaMasiva()">${opt('0', t('sm_todos'))}</select>
      </div>
      <div class="form-group">
        <label>${t('sm_grupo')}</label>
        <select id="sm-grupo" onchange="previsualizarSalidaMasiva()">
          ${opt('', t('sm_todos'))}${opt('A', 'A')}${opt('B', 'B')}
        </select>
      </div>
      <div class="form-group">
        <label>${t('sm_turno')}</label>
        <select id="sm-turno" onchange="previsualizarSalidaMasiva()">
          ${opt('', t('sm_todos'))}${opt('Matutino', t('sm_matutino'))}${opt('Vespertino', t('sm_vespertino'))}
        </select>
      </div>
    </div>

    <div id="sm-resumen"></div>
    <div id="sm-tabla" class="table-wrap">
      <div style="padding:2rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>
    </div>

    <div class="sm-motivo">
      <div class="form-group">
        <label for="sm-motivo-txt">${t('sm_motivo')}</label>
        <textarea id="sm-motivo-txt" rows="3" maxlength="${SM_MAX_MOTIVO}"
          placeholder="${t('sm_motivo_ph')}" oninput="actualizarMotivoSM()"></textarea>
        <div class="sm-contador" id="sm-contador"></div>
      </div>
      <div class="form-group">
        <label>${t('sm_sms_vista')}</label>
        <div class="sms-msg-preview" id="sm-vista">—</div>
      </div>
    </div>

    <div id="sm-progreso" class="sm-progreso" style="display:none"></div>
    <div class="sm-acciones">
      <button class="btn btn-danger" id="sm-btn" onclick="ejecutarSalidaMasiva()" disabled>
        <i class="ti ti-door-exit"></i> ${t('sm_btn')}
      </button>
    </div>
  </div>`;

  actualizarMotivoSM();
  // Especialidades desde la BD (misma tabla que usa el formulario de alumnos)
  const [esps] = await Promise.all([apiGet('especialidades_list'), cargarSemestres()]);
  document.getElementById('sm-sem').innerHTML = opt('0', t('sm_todos')) + opcionesSemestre({ conConteo: true });
  if (Array.isArray(esps)) {
    document.getElementById('sm-esp').innerHTML = opt('0', t('sm_todas')) +
      esps.map(e => opt(e.id_especialidad, escHtmlSafe(e.nombre))).join('');
  }
  previsualizarSalidaMasiva();
}

async function previsualizarSalidaMasiva() {
  const params = {
    id_especialidad: document.getElementById('sm-esp').value,
    semestre:        document.getElementById('sm-sem').value,
    grupo:           document.getElementById('sm-grupo').value,
    turno:           document.getElementById('sm-turno').value,
  };
  const data = await apiGet('salida_masiva_preview', params);
  if (!data || data.error) { toast((data && data.error) || 'Error', 'error'); return; }
  _sm.alumnos = data.alumnos;
  _sm.resumen = data.resumen;
  // Por defecto quedan marcados todos los que siguen dentro
  _sm.sel = new Set(data.alumnos.filter(a => a.estado === 'dentro').map(a => a.id_alumno));
  pintarSalidaMasiva();
}

function pintarSalidaMasiva() {
  const r = _sm.resumen || { total: 0, dentro: 0, salio: 0, falto: 0, sin_tutor: 0 };
  const dentroN = _sm.alumnos.filter(a => a.estado === 'dentro').length;
  const todos   = dentroN > 0 && _sm.sel.size === dentroN;

  document.getElementById('sm-resumen').innerHTML = `
    <div class="stats-grid">
      <div class="stat-card blue"><div class="stat-label">${t('reg_total')}</div><div class="stat-value">${r.total}</div><i class="ti ti-users stat-icon"></i></div>
      <div class="stat-card green"><div class="stat-label">${t('sm_dentro')}</div><div class="stat-value">${r.dentro}</div><i class="ti ti-door-enter stat-icon"></i></div>
      <div class="stat-card amber"><div class="stat-label">${t('sm_ya_salio')}</div><div class="stat-value">${r.salio}</div><i class="ti ti-door-exit stat-icon"></i></div>
      <div class="stat-card red"><div class="stat-label">${t('sm_falto')}</div><div class="stat-value">${r.falto}</div><i class="ti ti-user-x stat-icon"></i></div>
    </div>`;

  const estados = {
    dentro: ['badge-green', t('sm_dentro')],
    salio:  ['badge-amber', t('sm_ya_salio')],
    falto:  ['badge-red',   t('sm_falto')],
  };
  const filas = _sm.alumnos.map(a => {
    const puede  = a.estado === 'dentro';
    const nombre = `${a.apellido_paterno} ${a.apellido_materno} ${a.nombre}`;
    const [clase, texto] = estados[a.estado];
    const tutor = puede && !a.tiene_tutor ? `<span class="badge badge-gray">${t('sm_sin_tutor')}</span>` : '';
    return `<tr class="${puede ? '' : 'sm-inactivo'}">
      <td style="width:34px"><input type="checkbox" ${puede ? '' : 'disabled'} ${_sm.sel.has(a.id_alumno) ? 'checked' : ''}
        onchange="toggleSM(${a.id_alumno}, this.checked)"></td>
      <td><div style="font-weight:500;font-size:.85rem">${escHtmlSafe(nombre)}</div>
          <div style="font-size:.72rem;color:var(--text3);font-family:var(--mono)">${escHtmlSafe(a.numero_control)}</div></td>
      <td><span class="badge badge-gray">${a.semestre}${escHtmlSafe(a.grupo)}</span></td>
      <td style="font-size:.8rem;color:var(--text2)">${escHtmlSafe(a.especialidad)}</td>
      <td style="font-size:.8rem;color:var(--text2)">${escHtmlSafe(a.turno)}</td>
      <td><span class="badge ${clase}">${texto}</span> ${tutor}</td>
    </tr>`;
  }).join('') || `<tr><td colspan="6"><div class="empty-state"><i class="ti ti-users-minus"></i><p>${t('sm_vacio')}</p></div></td></tr>`;

  document.getElementById('sm-tabla').innerHTML = `
    <table>
      <thead><tr>
        <th><input type="checkbox" title="${t('sm_seleccionar')}" ${todos ? 'checked' : ''} ${dentroN ? '' : 'disabled'}
          onchange="toggleTodosSM(this.checked)"></th>
        <th>${t('reg_alumno')}</th><th>${t('reg_grupo')}</th>
        <th>${t('sm_especialidad')}</th><th>${t('sm_turno')}</th><th>${t('sm_estado')}</th>
      </tr></thead>
      <tbody>${filas}</tbody>
    </table>`;
  actualizarMotivoSM();
}

function toggleSM(id, marcado) {
  marcado ? _sm.sel.add(id) : _sm.sel.delete(id);
  pintarSalidaMasiva();
}
function toggleTodosSM(marcado) {
  _sm.sel = marcado ? new Set(_sm.alumnos.filter(a => a.estado === 'dentro').map(a => a.id_alumno)) : new Set();
  pintarSalidaMasiva();
}

/** Contador de caracteres, vista previa del SMS y estado del botón. */
function actualizarMotivoSM() {
  const txt = document.getElementById('sm-motivo-txt');
  if (!txt) return;
  const motivo = txt.value.trim();
  document.getElementById('sm-contador').textContent = t('sm_caracteres', { n: txt.value.length, max: SM_MAX_MOTIVO });

  const ej = _sm.alumnos.find(a => _sm.sel.has(a.id_alumno));
  const nombre = ej ? `${ej.nombre} ${ej.apellido_paterno} ${ej.apellido_materno}` : 'NOMBRE DEL ALUMNO';
  const n = ahoraEnZona();
  document.getElementById('sm-vista').textContent =
    `CBTIS 187: ${nombre} salió de la escuela el ${pad(n.d)}/${pad(n.m)}/${n.y} a las ${pad(n.h)}:${pad(n.mi)}. Motivo: ${motivo || '…'}`;

  document.getElementById('sm-btn').disabled = _sm.enviando || motivo.length < 5 || _sm.sel.size === 0;
}

async function ejecutarSalidaMasiva() {
  const motivo = document.getElementById('sm-motivo-txt').value.trim();
  if (motivo.length < 5)  { toast(t('sm_motivo_req'), 'error'); return; }
  if (_sm.sel.size === 0) { toast(t('sm_nadie'), 'error'); return; }
  if (!confirm(t('sm_confirmar', { n: _sm.sel.size, m: motivo }))) return;

  _sm.enviando = true;
  const btn  = document.getElementById('sm-btn');
  const prog = document.getElementById('sm-progreso');
  btn.disabled = true;
  prog.style.display = '';
  prog.innerHTML = `<div class="spinner" style="width:16px;height:16px"></div> <span>…</span>`;

  let res;
  try {
    res = await apiPost('salida_masiva', {
      id_especialidad: document.getElementById('sm-esp').value,
      semestre:        document.getElementById('sm-sem').value,
      grupo:           document.getElementById('sm-grupo').value,
      turno:           document.getElementById('sm-turno').value,
      motivo,
      ids: [..._sm.sel],
    });
  } catch (e) { res = { ok: false, error: e.message }; }

  if (!res.ok) {
    _sm.enviando = false;
    prog.style.display = 'none';
    toast(res.error || 'Error', 'error');
    actualizarMotivoSM();
    return;
  }

  // Las salidas ya quedaron guardadas; los SMS se mandan uno por uno para no saturar el módem
  let ok = 0, fail = 0;
  for (let i = 0; i < res.sms_ids.length; i++) {
    prog.innerHTML = `<div class="spinner" style="width:16px;height:16px"></div>
      <span>${t('sm_enviando', { a: i + 1, b: res.sms_ids.length })}</span>`;
    try {
      const r = await apiPost('sms_procesar', { id: res.sms_ids[i] });
      r.ok ? ok++ : fail++;
    } catch (e) { fail++; }
  }

  // Después, el aviso a cada tutor académico de los grupos que salieron
  const idsTA = res.sms_tutores_ids || [];
  let okTA = 0;
  for (let i = 0; i < idsTA.length; i++) {
    prog.innerHTML = `<div class="spinner" style="width:16px;height:16px"></div>
      <span>${t('sm_enviando_ta', { a: i + 1, b: idsTA.length })}</span>`;
    try {
      const r = await apiPost('sms_procesar', { id: idsTA[i] });
      if (r.ok) okTA++;
    } catch (e) { /* se cuenta como no enviado */ }
  }

  _sm.enviando = false;
  prog.innerHTML = `<i class="ti ti-circle-check" style="color:var(--success);font-size:1.1rem"></i>
    <span><strong>${t('sm_listo', { n: res.registrados, h: fmtHoraStr(res.hora) })}</strong><br>
    ${t('sm_resultado_sms', { ok, fail, nt: res.sin_tutor })}<br>
    ${idsTA.length ? t('sm_resultado_ta', { ok: okTA, b: idsTA.length }) : t('sm_sin_ta')}</span>`;
  toast(t('sm_listo', { n: res.registrados, h: fmtHoraStr(res.hora) }), 'success');
  document.getElementById('sm-motivo-txt').value = '';
  previsualizarSalidaMasiva();
}

// ================================================================
// REGISTROS
// ================================================================
async function renderRegistros() {
  const hoy = hoyYMD();   // fecha de hoy en la zona horaria del sistema (no en UTC)
  const c   = document.getElementById('content');
  c.innerHTML = `
  <!-- ── Asistencia por grupo ─────────────────────────────── -->
  <div class="card" style="margin-bottom:1.25rem">
    <div class="card-header">
      <span class="card-title"><i class="ti ti-users-group"></i> ${t('reg_asist_titulo')}</span>
    </div>
    <div class="grupo-busqueda">
      <div class="grupo-filtro"><label>${t('reg_especialidad')}</label>
        <select id="sel-esp" onchange="cambiarFiltroGrupo()"><option value="">${t('reg_todas')}</option></select></div>
      <div class="grupo-filtro"><label>${t('reg_semestre')}</label>
        <select id="sel-sem" onchange="cambiarFiltroGrupo()"><option value="">${t('reg_todos')}</option></select></div>
      <div class="grupo-filtro"><label>${t('reg_grupo')}</label>
        <select id="sel-grp" onchange="cambiarFiltroGrupo()"><option value="">${t('reg_todos')}</option></select></div>
      <div class="grupo-filtro"><label>${t('reg_turno')}</label>
        <select id="sel-turno" onchange="cambiarFiltroGrupo()"><option value="">${t('reg_todos')}</option></select></div>
      <div class="grupo-filtro"><label>${t('reg_fecha')}</label>
        <input type="date" id="fecha-grupo" value="${hoy}" onchange="buscarGrupo()"></div>
      <button class="btn" onclick="limpiarFiltrosGrupo()" title="${t('reg_limpiar')}">
        <i class="ti ti-filter-off"></i> ${t('reg_limpiar')}
      </button>
    </div>
    <div class="grupo-ayuda">${t('reg_asist_ayuda')}</div>
    <div id="res-grupo"></div>
  </div>

  <!-- ── Registros del día ────────────────────────────────── -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">${t('reg_titulo')}</span>
      <input type="date" id="fecha-filtro" value="${hoy}"
        onchange="cargarRegistros(this.value)">
    </div>
    <div id="tbl-registros" class="table-wrap">
      <div style="padding:2rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>
    </div>
  </div>`;

  cargarRegistros(hoy);
  cargarAtajosGrupos();
}

// ── Asistencia por grupo ────────────────────────────────────────
let _asistGrupo = null;   // último resultado, para filtrar por estado sin volver a consultar

let _gruposDisp = [];   // combinaciones que existen: especialidad + semestre + grupo + turno
let _espCatalogo = [];  // TODAS las especialidades de la base de datos
const TURNOS_BASE = ['Matutino', 'Vespertino'];
const GRUPOS_BASE = ['AM', 'AV', 'BM'];   // grupos de la escuela: siempre visibles

/** Carga el catálogo completo de especialidades y los grupos existentes, y llena las listas. */
async function cargarAtajosGrupos() {
  if (!document.getElementById('sel-esp')) return;
  const [grupos, esps] = await Promise.all([apiGet('grupos_list'), apiGet('especialidades_list'), cargarSemestres()]);
  _gruposDisp  = Array.isArray(grupos) ? grupos : [];
  _espCatalogo = Array.isArray(esps)   ? esps   : [];
  llenarFiltrosGrupo();
}

/**
 * Las listas se filtran entre sí: solo muestran opciones que existen con lo que ya elegiste
 * (ej. si eliges Programación + Vespertino, en Grupo solo salen los grupos de ese turno).
 */
function llenarFiltrosGrupo() {
  const sel = {
    esp:   document.getElementById('sel-esp'),
    sem:   document.getElementById('sel-sem'),
    grp:   document.getElementById('sel-grp'),
    turno: document.getElementById('sel-turno'),
  };
  if (!sel.esp) return;
  const val = { esp: sel.esp.value, sem: sel.sem.value, grp: sel.grp.value, turno: sel.turno.value };
  const campo = { esp: g => String(g.id_especialidad), sem: g => String(g.semestre),
                  grp: g => g.grupo, turno: g => g.turno };

  // Siempre se muestran: todas las especialidades de la base, los semestres del catálogo, los grupos
  // AM/AV/BM y los turnos Matutino/Vespertino. Si en la base hay otros grupos, también salen.
  const opciones = k => {
    if (k === 'esp') {
      return _espCatalogo.map(e => [String(e.id_especialidad), e.nombre])
        .sort((a, b) => a[1].localeCompare(b[1], 'es'));
    }
    if (k === 'sem') return numerosSemestre().map(n => [String(n), String(n)]);

    const mapa = new Map();
    if (k === 'turno') TURNOS_BASE.forEach(tn => mapa.set(tn, tn));
    if (k === 'grp')   GRUPOS_BASE.forEach(gr => mapa.set(gr, gr));
    _gruposDisp.filter(g => Object.keys(campo).every(o => o === k || !val[o] || campo[o](g) === val[o]))
      .forEach(g => { if (!mapa.has(campo[k](g))) mapa.set(campo[k](g), k === 'esp' ? g.especialidad : campo[k](g)); });
    return [...mapa.entries()].sort((a, b) => String(a[1]).localeCompare(String(b[1]), 'es', { numeric: true }));
  };

  const etiqueta = { esp: v => v, sem: v => `${t('reg_sem')} ${v}`, grp: v => v, turno: v => v };
  const vacio    = { esp: t('reg_todas'), sem: t('reg_todos'), grp: t('reg_todos'), turno: t('reg_todos') };
  Object.keys(sel).forEach(k => {
    const ops = opciones(k);
    sel[k].innerHTML = `<option value="">${vacio[k]}</option>` +
      ops.map(([v, txt]) => `<option value="${escHtmlSafe(v)}">${escHtmlSafe(etiqueta[k](txt))}</option>`).join('');
    sel[k].value = ops.some(([v]) => v === val[k]) ? val[k] : '';   // conserva la selección si sigue siendo válida
  });
}

function cambiarFiltroGrupo() {
  llenarFiltrosGrupo();
  buscarGrupo();
}

function limpiarFiltrosGrupo() {
  ['sel-esp', 'sel-sem', 'sel-grp', 'sel-turno'].forEach(id => { document.getElementById(id).value = ''; });
  llenarFiltrosGrupo();
  buscarGrupo();
}

async function buscarGrupo() {
  const filtros = {
    id_especialidad: document.getElementById('sel-esp').value,
    semestre:        document.getElementById('sel-sem').value,
    grupo:           document.getElementById('sel-grp').value,
    turno:           document.getElementById('sel-turno').value,
  };
  const fecha = document.getElementById('fecha-grupo').value || hoyYMD();
  const res   = document.getElementById('res-grupo');

  if (!Object.values(filtros).some(Boolean)) { res.innerHTML = ''; _asistGrupo = null; return; }
  res.innerHTML = `<div style="padding:2rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>`;

  const params = { fecha };
  Object.entries(filtros).forEach(([k, v]) => { if (v) params[k] = v; });
  const data = await apiGet('asistencia_grupo', params);
  if (data.error) {
    _asistGrupo = null;
    res.innerHTML = `<div class="empty-state"><i class="ti ti-search-off"></i><p>${escHtmlSafe(data.error)}</p></div>`;
    return;
  }
  _asistGrupo = data;
  pintarAsistenciaGrupo('todos');
}

/** Línea con el tutor académico de cada grupo mostrado en Asistencia por grupo. */
function barraTutorAcad(lista) {
  if (!lista || !lista.length) return '';
  const items = lista.slice(0, 6).map(g => {
    const tut = g.tutor
      ? `${escHtmlSafe(g.tutor.nombre)}${g.tutor.telefono ? ` · <span style="font-family:var(--mono)">${escHtmlSafe(g.tutor.telefono)}</span>` : ''}`
      : `<span style="color:var(--warn-text)">${t('reg_sin_tutor_acad')}</span>`;
    return `<span style="margin-right:1.2rem;white-space:nowrap"><strong>${escHtmlSafe(g.etiqueta)}</strong>: ${tut}</span>`;
  }).join('');
  const mas = lista.length > 6 ? `<span style="color:var(--text3)">+${lista.length - 6}</span>` : '';
  return `<div style="display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;padding:.55rem .9rem;margin:.2rem 0 .9rem;
    background:var(--bg3, rgba(255,255,255,.03));border:1px solid var(--border2);border-radius:8px;font-size:.8rem">
    <i class="ti ti-school" style="font-size:1rem;color:var(--text2)"></i>
    <span style="color:var(--text3)">${t('reg_tutor_acad')}:</span> ${items}${mas}</div>`;
}

function pintarAsistenciaGrupo(filtro) {
  const d   = _asistGrupo;
  const res = document.getElementById('res-grupo');
  if (!d) return;

  const r   = d.resumen;
  const f   = d.filtros;
  const etiquetaFiltros = [
    f.semestre ? `${t('reg_sem')} ${f.semestre}` : null,
    f.grupo ? `${t('reg_grupo')} ${f.grupo}` : null,
    f.turno,
    f.especialidad,
  ].filter(Boolean).join(' · ');

  if (!d.alumnos.length) {
    res.innerHTML = `<div class="empty-state"><i class="ti ti-users-minus"></i>
      <p>${t('reg_sin_grupo')}${etiquetaFiltros ? ` (${escHtmlSafe(etiquetaFiltros)})` : ''}</p></div>`;
    return;
  }

  const tarjeta = (clave, color, icono, valor, texto) => `
    <div class="stat-card ${color} stat-click ${filtro === clave ? 'activa' : ''}"
         onclick="pintarAsistenciaGrupo('${clave}')">
      <div class="stat-label">${texto}</div>
      <div class="stat-value">${valor}</div>
      <i class="ti ${icono} stat-icon"></i>
    </div>`;

  const estados = {
    dentro: ['badge-green', 'ti-door-enter', t('reg_dentro')],
    salio:  ['badge-amber', 'ti-door-exit',  t('reg_salio')],
    falto:  ['badge-red',   'ti-user-x',     t('reg_falto')],
  };

  const lista = d.alumnos.filter(a => filtro === 'todos' || a.estado === filtro);
  const filas = lista.map(a => {
    const nombre   = `${a.apellido_paterno} ${a.apellido_materno} ${a.nombre}`;
    const iniciales = ((a.nombre[0] || '') + (a.apellido_paterno[0] || '')).toUpperCase();
    const avatar = a.foto
      ? `<img src="${escHtmlSafe(a.foto)}" class="foto-click" data-nombre="${escHtmlSafe(nombre)}"
           data-dato="${escHtmlSafe(a.numero_control)}" title="${escHtmlSafe(t('ver_foto'))}" onclick="verFoto(this)"
           style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid var(--border2)">`
      : `<div class="avatar" style="font-size:.7rem">${escHtmlSafe(iniciales)}</div>`;
    const [clase, icono, texto] = estados[a.estado];
    return `<tr>
      <td><div style="display:flex;align-items:center;gap:.7rem">${avatar}
        <div>
          <div style="font-weight:500;font-size:.85rem">${escHtmlSafe(nombre)}</div>
          <div style="font-size:.72rem;color:var(--text3);font-family:var(--mono)">${escHtmlSafe(a.numero_control)}</div>
        </div></div></td>
      <td><span class="badge ${clase}"><i class="ti ${icono}"></i> ${texto}</span></td>
      <td style="font-family:var(--mono);font-size:.82rem">${a.primera_entrada ? fmtHoraStr(a.primera_entrada) : '—'}</td>
      <td style="font-family:var(--mono);font-size:.82rem">${a.ultima_salida ? fmtHoraStr(a.ultima_salida) : '—'}</td>
    </tr>`;
  }).join('') || `<tr><td colspan="4"><div class="empty-state"><i class="ti ti-clipboard-x"></i><p>${t('reg_vacio')}</p></div></td></tr>`;

  res.innerHTML = `
    <div class="grupo-titulo">
      <span>${t('reg_resultado_de')} <strong>${escHtmlSafe(etiquetaFiltros)}</strong>
        · ${fmtFechaStr(d.fecha)} · ${t('reg_alumnos_n', { n: r.total })}</span>
    </div>
    ${barraTutorAcad(d.tutores_academicos)}
    <div class="stats-grid">
      ${tarjeta('todos', 'blue',  'ti-users',      r.total,  t('reg_total'))}
      ${tarjeta('dentro','green', 'ti-door-enter', r.dentro, t('reg_dentro'))}
      ${tarjeta('salio', 'amber', 'ti-door-exit',  r.salio,  t('reg_salio'))}
      ${tarjeta('falto', 'red',   'ti-user-x',     r.falto,  t('reg_falto'))}
    </div>
    <div class="table-wrap">
      <table>
        <thead><tr>
          <th>${t('reg_alumno')}</th><th>${t('reg_estado')}</th>
          <th>${t('reg_primera_entrada')}</th><th>${t('reg_ultima_salida')}</th>
        </tr></thead>
        <tbody>${filas}</tbody>
      </table>
    </div>`;
}

async function cargarRegistros(fecha) {
  const data = await apiGet('registros_list', { fecha });
  if (!Array.isArray(data)) { toast(data.error || 'No se pudieron cargar los registros', 'error'); return; }
  const tbody = data.length ? data.map(r => `
    <tr>
      <td><div style="display:flex;align-items:center;gap:.7rem">
        ${r.foto ? `<img src="${escHtmlSafe(r.foto)}" class="foto-click" data-nombre="${escHtmlSafe(r.alumno_nombre)}"
            data-dato="${escHtmlSafe(r.grupo)}" title="${escHtmlSafe(t('ver_foto'))}" onclick="verFoto(this)"
            style="width:30px;height:30px;border-radius:50%;object-fit:cover">` :
          `<div class="avatar" style="font-size:.7rem">${escHtmlSafe((r.alumno_nombre||'?')[0])}</div>`}
        <span style="font-size:.85rem;font-weight:500">${escHtmlSafe(r.alumno_nombre)}</span>
      </div></td>
      <td><span class="badge badge-gray">${escHtmlSafe(r.grupo)}</span></td>
      <td><span class="badge ${r.tipo_evento==='entrada'?'badge-green':'badge-amber'}">
        ${t('scan_' + r.tipo_evento)}
      </span></td>
      <td style="font-family:var(--mono);font-size:.82rem">${r.hora_entrada ? fmtHoraStr(r.hora_entrada) : '—'}</td>
      <td style="font-family:var(--mono);font-size:.82rem">${r.hora_salida ? fmtHoraStr(r.hora_salida) : '—'}</td>
      <td style="font-size:.78rem;color:var(--text2)">${escHtmlSafe(r.dispositivo || t('reg_lector'))}</td>
    </tr>
  `).join('') : `<tr><td colspan="6">
    <div class="empty-state"><i class="ti ti-clipboard-x"></i>
    <p>${t('reg_vacio')}</p></div></td></tr>`;

  document.getElementById('tbl-registros').innerHTML = `
  <table>
    <thead><tr>
      <th>${t('reg_alumno')}</th><th>${t('reg_grupo')}</th><th>${t('reg_evento')}</th>
      <th>${t('reg_hora_entrada')}</th><th>${t('reg_hora_salida')}</th><th>${t('reg_dispositivo')}</th>
    </tr></thead>
    <tbody>${tbody}</tbody>
  </table>`;
}

// ================================================================
// TUTORES
// ================================================================
async function renderTutores() {
  const btn = document.getElementById('topbar-action');
  btn.style.display = '';
  btn.innerHTML = '<i class="ti ti-plus"></i> Nuevo tutor';
  btn.onclick = () => abrirModalTutor();

  const c = document.getElementById('content');
  c.innerHTML = `<div class="card">
    <div class="card-header"><span class="card-title">Tutores / Padres de familia</span>
      <span id="tut-conteo" style="font-size:.75rem;color:var(--text3)"></span></div>
    <div class="grupo-busqueda" style="margin-bottom:1rem">
      <div class="grupo-filtro"><label>Especialidad</label>
        <select id="tut-esp" onchange="cambiarFiltroTutores()"><option value="">Todas</option></select></div>
      <div class="grupo-filtro"><label>Grupo</label>
        <select id="tut-grp" onchange="cargarTablaTutores()"><option value="">Todos</option></select></div>
      <div class="grupo-filtro"><label>Turno</label>
        <select id="tut-turno" onchange="cambiarFiltroTutores()">
          <option value="">Todos</option><option value="Matutino">Matutino</option><option value="Vespertino">Vespertino</option>
        </select></div>
      <button class="btn" onclick="limpiarFiltrosTutores()"><i class="ti ti-filter-off"></i> Limpiar</button>
    </div>
    <div id="tbl-tutores" class="table-wrap">
      <div style="padding:2rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>
    </div>
  </div>`;

  const [esps, grupos] = await Promise.all([apiGet('especialidades_list'), apiGet('grupos_list')]);
  _tutGrupos = Array.isArray(grupos) ? grupos : [];
  if (Array.isArray(esps)) {
    document.getElementById('tut-esp').innerHTML = '<option value="">Todas</option>' +
      esps.map(e => `<option value="${e.id_especialidad}">${escHtmlSafe(e.nombre)}</option>`).join('');
  }
  llenarGruposTutores();
  cargarTablaTutores();
}

let _tutGrupos = [];   // combinaciones especialidad + semestre + grupo + turno que existen
let _tutSeq = 0;
let _tutLista = [];    // tutores que se ven en la tabla (para los botones de SMS y borrar)

/** Grupos de la lista: los de siempre (AM, AV, BM) más los que existen con la especialidad y turno elegidos. */
function llenarGruposTutores() {
  const sel = document.getElementById('tut-grp');
  if (!sel) return;
  const esp = document.getElementById('tut-esp').value, turno = document.getElementById('tut-turno').value;
  const set = new Set(GRUPOS_BASE.filter(g => !turno || turnoDeGrupo(g) === turno));
  _tutGrupos.filter(g => (!esp || String(g.id_especialidad) === esp) && (!turno || g.turno === turno))
    .forEach(g => set.add(g.grupo));
  const actual = sel.value;
  const ops = [...set].sort((a, b) => a.localeCompare(b, 'es'));
  sel.innerHTML = '<option value="">Todos</option>' + ops.map(g => `<option value="${escHtmlSafe(g)}">${escHtmlSafe(g)}</option>`).join('');
  sel.value = ops.includes(actual) ? actual : '';
}

function cambiarFiltroTutores() { llenarGruposTutores(); cargarTablaTutores(); }
function limpiarFiltrosTutores() {
  ['tut-esp', 'tut-grp', 'tut-turno'].forEach(id => { document.getElementById(id).value = ''; });
  cambiarFiltroTutores();
}

async function cargarTablaTutores() {
  const filtros = {
    id_especialidad: document.getElementById('tut-esp').value,
    grupo:           document.getElementById('tut-grp').value,
    turno:           document.getElementById('tut-turno').value,
  };
  const params = {};
  Object.entries(filtros).forEach(([k, v]) => { if (v) params[k] = v; });
  const hayFiltro = Object.keys(params).length > 0;
  const seq = ++_tutSeq;
  const data = await apiGet('tutores_list', params);
  if (seq !== _tutSeq || !document.getElementById('tbl-tutores')) return;   // llegó tarde: ya se pidió otra búsqueda
  if (!Array.isArray(data)) {
    document.getElementById('tbl-tutores').innerHTML =
      `<div class="empty-state"><i class="ti ti-alert-circle"></i><p>${escHtmlSafe(data.error || 'No se pudo cargar')}</p></div>`;
    return;
  }

  const tbody = data.length ? data.map(t => `<tr>
    <td style="font-weight:500">${escHtmlSafe(`${t.apellido_paterno} ${t.apellido_materno || ''} ${t.nombre}`.replace(/\s+/g, ' '))}</td>
    <td><span class="badge badge-blue">${escHtmlSafe(t.parentesco)}</span></td>
    <td style="font-family:var(--mono);font-size:.8rem">${escHtmlSafe(t.telefono)}</td>
    <td style="font-size:.82rem;color:var(--text2)">${escHtmlSafe(t.email || '—')}</td>
    <td style="font-size:.78rem">${(t.alumnos || []).length
      ? t.alumnos.map(a => `<div>${escHtmlSafe(a)}</div>`).join('')
      : '<span style="color:var(--text3)">—</span>'}</td>
    <td style="white-space:nowrap">
      <button class="btn btn-sm" title="Editar" onclick="abrirModalTutor(${t.id_tutor})">
        <i class="ti ti-edit"></i>
      </button>
      ${ES_ADMIN ? `<button class="btn btn-sm" title="Enviar SMS" onclick="abrirSmsTutor(${t.id_tutor})">
        <i class="ti ti-message"></i>
      </button>
      <button class="btn btn-sm btn-danger" title="Borrar" onclick="eliminarTutor(${t.id_tutor})">
        <i class="ti ti-trash"></i>
      </button>` : ''}
    </td>
  </tr>`).join('') : `<tr><td colspan="6">
    <div class="empty-state"><i class="ti ti-id-badge"></i>
      <p>${hayFiltro ? 'Ningún tutor tiene alumnos con esos filtros' : 'Sin tutores registrados'}</p></div>
  </td></tr>`;

  _tutLista = data;
  document.getElementById('tut-conteo').textContent = `${data.length} tutor(es)${hayFiltro ? ' con esos filtros' : ''}`;
  document.getElementById('tbl-tutores').innerHTML = `
  <table>
    <thead><tr>
      <th>Nombre completo</th><th>Parentesco</th><th>Teléfono</th><th>Email</th>
      <th>${hayFiltro ? 'Alumnos (del filtro)' : 'Alumnos a cargo'}</th><th>Acciones</th>
    </tr></thead>
    <tbody>${tbody}</tbody>
  </table>`;
}

/** Pasa a MAYÚSCULAS lo que se escribe (aunque el teclado esté en minúsculas) sin mover el cursor. */
function aMayusculas(el) {
  const ini = el.selectionStart, fin = el.selectionEnd;
  const v = el.value.toLocaleUpperCase('es-MX');
  if (v !== el.value) { el.value = v; try { el.setSelectionRange(ini, fin); } catch (e) { /* sin cursor */ } }
}

async function abrirModalTutor(id = null) {
  ['t-id','t-nombre','t-ap','t-am','t-tel','t-email'].forEach(x => document.getElementById(x).value = '');
  document.getElementById('t-parentesco').value = 'Madre';

  if (id) {
    const data = await apiGet('tutores_list');
    const t = Array.isArray(data) ? data.find(x => x.id_tutor == id) : null;
    if (t) {
      document.getElementById('t-id').value          = t.id_tutor;
      document.getElementById('t-nombre').value      = String(t.nombre).toLocaleUpperCase('es-MX');
      document.getElementById('t-ap').value          = String(t.apellido_paterno).toLocaleUpperCase('es-MX');
      document.getElementById('t-am').value          = String(t.apellido_materno || '').toLocaleUpperCase('es-MX');
      document.getElementById('t-tel').value         = t.telefono;
      document.getElementById('t-email').value       = t.email || '';
      document.getElementById('t-parentesco').value  = t.parentesco;
    }
  }
  openModal('modal-tutor');
}

async function guardarTutor() {
  const payload = {
    id_tutor:         document.getElementById('t-id').value || 0,
    nombre:           document.getElementById('t-nombre').value.trim().toLocaleUpperCase('es-MX'),
    apellido_paterno: document.getElementById('t-ap').value.trim().toLocaleUpperCase('es-MX'),
    apellido_materno: document.getElementById('t-am').value.trim().toLocaleUpperCase('es-MX'),
    telefono:         document.getElementById('t-tel').value.trim(),
    email:            document.getElementById('t-email').value.trim(),
    parentesco:       document.getElementById('t-parentesco').value,
  };
  if (!payload.nombre || !payload.telefono) {
    toast('Nombre y teléfono son obligatorios', 'error'); return;
  }
  let res;
  try { res = await apiPost('tutor_save', payload); } catch (e) { res = { error: e.message }; }
  if (res.ok) {
    toast('Tutor guardado', 'success'); closeModal('modal-tutor');
    if (document.getElementById('tbl-tutores')) cargarTablaTutores(); else renderTutores();   // conserva los filtros
  }
  else toast(res.error || 'Error', 'error');
}

async function eliminarTutor(id) {
  const t = _tutLista.find(x => x.id_tutor == id);
  const nombre = t ? `${t.nombre} ${t.apellido_paterno}` : 'este tutor';
  if (!confirm(`¿Borrar a ${nombre}?\n\nNo se puede deshacer. Si todavía es tutor de algún alumno activo, el sistema no lo dejará borrar.`)) return;
  let res;
  try { res = await apiPost('tutor_delete', { id }); } catch (e) { res = { error: e.message }; }
  if (res.ok) { toast(res.msg || 'Tutor eliminado', 'success'); cargarTablaTutores(); }
  else toast(res.error || 'No se pudo borrar', 'error', 7000);
}

function abrirSmsTutor(id) {
  const t = _tutLista.find(x => x.id_tutor == id);
  if (!t) return;
  abrirSmsDirecto({ accion: 'tutor_sms', id, titulo: 'Enviar SMS al tutor',
    para: `${t.nombre} ${t.apellido_paterno} ${t.apellido_materno || ''} (${t.parentesco})`, telefono: t.telefono });
}

// ── SMS escrito a mano (tutores y tutores académicos) ─────────────
let _smsDirecto = null;   // { accion, id }

function abrirSmsDirecto({ accion, id, titulo, para, telefono }) {
  _smsDirecto = { accion, id };
  document.getElementById('smsd-titulo').textContent = titulo;
  document.getElementById('smsd-para').textContent   = para.trim();
  document.getElementById('smsd-tel').textContent    = telefono || '';
  document.getElementById('smsd-mensaje').value      = 'CBTIS 187: ';
  contarSmsDirecto();
  openModal('modal-sms-directo');
  setTimeout(() => { const t = document.getElementById('smsd-mensaje'); t.focus(); t.setSelectionRange(t.value.length, t.value.length); }, 50);
}

function contarSmsDirecto() {
  document.getElementById('smsd-cuenta').textContent = `${document.getElementById('smsd-mensaje').value.length} / 459`;
}

async function enviarSmsDirecto() {
  if (!_smsDirecto) return;
  const mensaje = document.getElementById('smsd-mensaje').value.trim();
  if (!mensaje || mensaje === 'CBTIS 187:') { toast('Escribe el mensaje', 'error'); return; }
  const btn = document.getElementById('smsd-enviar');
  btn.disabled = true;
  btn.innerHTML = '<i class="ti ti-loader-2"></i> Enviando…';
  let res;
  try { res = await apiPost(_smsDirecto.accion, { id: _smsDirecto.id, mensaje }); } catch (e) { res = { error: e.message }; }
  btn.disabled = false;
  btn.innerHTML = '<i class="ti ti-send"></i> Enviar SMS';
  if (res.ok) { toast('SMS enviado', 'success'); closeModal('modal-sms-directo'); }
  else toast(res.error || 'No se pudo enviar el SMS', 'error', 7000);
}

// ================================================================
// TUTORES ACADÉMICOS  (un tutor por grupo: ej. 6AV Programación)
// ================================================================
let _tutAcad = { tutores: [], sin_tutor: [] };

async function renderTutoresAcademicos() {
  const btn = document.getElementById('topbar-action');
  btn.style.display = '';
  btn.innerHTML = '<i class="ti ti-user-plus"></i> Nuevo tutor académico';
  btn.onclick = () => abrirModalTutorAcad();

  const c = document.getElementById('content');
  c.innerHTML = `<div id="ta-sin-tutor"></div>
  <div class="card">
    <div class="card-header"><span class="card-title">Tutores académicos</span></div>
    <div id="tbl-tutores-acad" class="table-wrap">
      <div style="padding:2rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>
    </div>
  </div>`;

  const [data, esps] = await Promise.all([apiGet('tutores_academicos_list'), apiGet('especialidades_list'),
                                          cargarSemestres(), cargarGruposValidos()]);
  if (Array.isArray(esps)) _espCatalogo = esps;
  if (!data || data.error) {
    document.getElementById('tbl-tutores-acad').innerHTML =
      `<div class="empty-state"><i class="ti ti-alert-circle"></i><p>${escHtmlSafe((data && data.error) || 'No se pudo cargar')}</p></div>`;
    return;
  }
  _tutAcad = data;

  // Aviso: grupos con alumnos y sin tutor (clic = asignarles uno)
  const sin = data.sin_tutor || [];
  document.getElementById('ta-sin-tutor').innerHTML = sin.length ? `
    <div class="card" style="margin-bottom:1rem;border-color:rgba(245,158,11,.35)">
      <div style="display:flex;align-items:center;gap:.5rem;font-size:.85rem;font-weight:500;margin-bottom:.6rem;color:var(--warn-text)">
        <i class="ti ti-alert-triangle"></i> ${sin.length} ${sin.length === 1 ? 'grupo sin tutor académico' : 'grupos sin tutor académico'}
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:.5rem">
        ${sin.map((g, i) => `<button class="btn btn-sm" onclick="abrirModalTutorAcad(null, ${i})" title="Asignar tutor">
          <i class="ti ti-plus"></i> ${escHtmlSafe(g.etiqueta)} <span style="color:var(--text3)">(${g.alumnos})</span></button>`).join('')}
      </div>
    </div>` : '';

  const filas = data.tutores.length ? data.tutores.map(tt => {
    const grupos = tt.grupos.length
      ? tt.grupos.map(g => `<span class="badge badge-blue" style="margin:.1rem .25rem .1rem 0">${escHtmlSafe(g.etiqueta)}</span>`).join('')
      : '<span style="color:var(--text3);font-size:.8rem">Sin grupos</span>';
    const contacto = [tt.telefono, tt.email].filter(Boolean).map(escHtmlSafe).join(' · ');
    return `<tr>
      <td><div style="font-weight:500;font-size:.85rem">${escHtmlSafe(tt.nombre_completo)}</div>
          <div style="font-size:.72rem;color:var(--text3)">${contacto || '—'}</div></td>
      <td>${grupos}</td>
      <td style="font-family:var(--mono);font-size:.85rem">${tt.alumnos}</td>
      <td>${tt.activo ? '<span class="badge badge-green">Activo</span>' : '<span class="badge badge-gray">Inactivo</span>'}</td>
      <td style="white-space:nowrap">
        <button class="btn btn-sm" title="Editar" onclick="abrirModalTutorAcad(${tt.id_tutor_academico})"><i class="ti ti-edit"></i></button>
        <button class="btn btn-sm" ${tt.telefono ? `title="Enviar mensaje" onclick="abrirSmsTutorAcad(${tt.id_tutor_academico})"`
          : 'title="Sin teléfono: agrégalo con el botón de editar" disabled'}><i class="ti ti-message"></i></button>
        <button class="btn btn-sm btn-danger" title="Eliminar" onclick="eliminarTutorAcad(${tt.id_tutor_academico})"><i class="ti ti-trash"></i></button>
      </td>
    </tr>`;
  }).join('') : `<tr><td colspan="5"><div class="empty-state"><i class="ti ti-school"></i>
    <p>Aún no hay tutores académicos. Crea el primero y asígnale sus grupos.</p></div></td></tr>`;

  document.getElementById('tbl-tutores-acad').innerHTML = `
  <table>
    <thead><tr><th>Tutor</th><th>Grupos a su cargo</th><th>Alumnos</th><th>Estado</th><th>Acciones</th></tr></thead>
    <tbody>${filas}</tbody>
  </table>`;
}

function opcionesGrupoTA(sel) {
  // Solo los grupos válidos de la base (tabla `grupos`); el ya asignado se muestra aunque no esté
  const set = new Set(_gruposValidos.length ? _gruposValidos : GRUPOS_BASE);
  if (sel) set.add(sel);
  return [...set].sort().map(g => `<option value="${escHtmlSafe(g)}"${g === sel ? ' selected' : ''}>${escHtmlSafe(g)}</option>`).join('');
}

function agregarFilaGrupoTA(g = {}) {
  const fila = document.createElement('div');
  fila.className = 'ta-fila';
  fila.style.cssText = 'display:grid;grid-template-columns:1fr 88px 88px 34px;gap:.5rem;margin-bottom:.5rem;align-items:center';
  const esps = _espCatalogo.map(e =>
    `<option value="${e.id_especialidad}"${String(e.id_especialidad) === String(g.id_especialidad) ? ' selected' : ''}>${escHtmlSafe(e.nombre)}</option>`).join('');
  const sems = numerosSemestre({ soloActivos: true, incluir: g.semestre })
    .map(n => `<option value="${n}"${n == g.semestre ? ' selected' : ''}>${n}</option>`).join('');
  fila.innerHTML = `<select class="ta-esp">${esps}</select>
    <select class="ta-sem">${sems}</select>
    <select class="ta-grp">${opcionesGrupoTA(g.grupo)}</select>
    <button type="button" class="btn btn-sm btn-danger" title="Quitar" onclick="quitarFilaGrupoTA(this)"><i class="ti ti-x"></i></button>`;
  document.getElementById('ta-grupos').appendChild(fila);
  actualizarVacioTA();
}

function quitarFilaGrupoTA(btn) { btn.parentElement.remove(); actualizarVacioTA(); }
function actualizarVacioTA() {
  document.getElementById('ta-grupos-vacio').style.display =
    document.querySelectorAll('#ta-grupos .ta-fila').length ? 'none' : '';
}

function abrirModalTutorAcad(id = null, presetSinTutor = null) {
  const tt = id ? _tutAcad.tutores.find(x => x.id_tutor_academico == id) : null;
  document.getElementById('modal-tutor-acad-title').textContent = tt ? 'Editar tutor académico' : 'Nuevo tutor académico';
  document.getElementById('ta-id').value     = tt ? tt.id_tutor_academico : '';
  document.getElementById('ta-nombre').value = tt ? tt.nombre : '';
  document.getElementById('ta-ap').value     = tt ? tt.apellido_paterno : '';
  document.getElementById('ta-am').value     = tt ? (tt.apellido_materno || '') : '';
  document.getElementById('ta-tel').value    = tt ? (tt.telefono || '') : '';
  document.getElementById('ta-email').value  = tt ? (tt.email || '') : '';
  document.getElementById('ta-activo').value = tt ? String(tt.activo) : '1';
  document.getElementById('ta-grupos').innerHTML = '';
  if (tt) tt.grupos.forEach(g => agregarFilaGrupoTA(g));
  else if (presetSinTutor !== null && _tutAcad.sin_tutor[presetSinTutor]) agregarFilaGrupoTA(_tutAcad.sin_tutor[presetSinTutor]);
  actualizarVacioTA();
  openModal('modal-tutor-acad');
}

async function guardarTutorAcad() {
  const grupos = [...document.querySelectorAll('#ta-grupos .ta-fila')].map(f => ({
    id_especialidad: f.querySelector('.ta-esp').value,
    semestre:        f.querySelector('.ta-sem').value,
    grupo:           f.querySelector('.ta-grp').value,
  }));
  const payload = {
    id_tutor_academico: document.getElementById('ta-id').value || 0,
    nombre:           document.getElementById('ta-nombre').value.trim(),
    apellido_paterno: document.getElementById('ta-ap').value.trim(),
    apellido_materno: document.getElementById('ta-am').value.trim(),
    telefono:         document.getElementById('ta-tel').value.trim(),
    email:            document.getElementById('ta-email').value.trim(),
    activo:           document.getElementById('ta-activo').value === '1',
    grupos,
  };
  if (!payload.nombre || !payload.apellido_paterno) { toast('Nombre y apellido paterno son obligatorios', 'error'); return; }
  const res = await apiPost('tutor_academico_save', payload);
  if (res.ok) {
    toast(res.msg || 'Guardado', 'success');
    closeModal('modal-tutor-acad');
    renderTutoresAcademicos();
  } else toast(res.error || 'Error al guardar', 'error');
}

function abrirSmsTutorAcad(id) {
  const tt = _tutAcad.tutores.find(x => x.id_tutor_academico == id);
  if (!tt) return;
  const grupos = tt.grupos.map(g => g.etiqueta).join(', ');
  abrirSmsDirecto({ accion: 'tutor_academico_sms', id, titulo: 'Enviar mensaje al tutor académico',
    para: tt.nombre_completo + (grupos ? ` · ${grupos}` : ''), telefono: tt.telefono });
}

async function eliminarTutorAcad(id) {
  const tt = _tutAcad.tutores.find(x => x.id_tutor_academico == id);
  if (!confirm(`¿Eliminar al tutor académico ${tt ? tt.nombre_completo : ''}? Sus grupos quedarán sin tutor.`)) return;
  const res = await apiPost('tutor_academico_delete', { id });
  if (res.ok) { toast(res.msg || 'Eliminado', 'success'); renderTutoresAcademicos(); }
  else toast(res.error || 'Error al eliminar', 'error');
}

// ================================================================
// GESTIÓN DE SEMESTRES
// Catálogo que llena TODAS las listas de "Semestre" (formulario y búsqueda
// de alumnos, asistencia por grupo, salida masiva, tutores académicos).
// Cada pantalla vuelve a pedirlo al abrirse, así los cambios se ven al momento.
// ================================================================
let _semestres = [];               // [{ numero, nombre, activo, alumnos }]
let _semSinCatalogo = [];          // alumnos con un semestre que no está dado de alta
let _semAlumnosPendiente = null;   // semestre a filtrar al abrir Alumnos desde "Ver alumnos"

async function cargarSemestres() {
  try {
    const d = await apiGet('semestres_list');
    if (d && Array.isArray(d.semestres)) {
      _semestres = d.semestres;
      _semSinCatalogo = d.sin_catalogo || [];
    }
  } catch (e) { /* se conserva la última lista conocida */ }
  if (!_semestres.length) {   // sin respuesta del servidor: los 6 de siempre
    _semestres = [1, 2, 3, 4, 5, 6].map(n => ({ numero: n, nombre: `Semestre ${n}`, activo: 1, alumnos: 0 }));
  }
  return _semestres;
}

/** Números de semestre del catálogo. soloActivos: para asignar; incluir: un número que debe aparecer aunque esté inactivo. */
function numerosSemestre({ soloActivos = false, incluir = null } = {}) {
  const nums = _semestres.filter(s => !soloActivos || s.activo).map(s => Number(s.numero));
  const extra = Number(incluir);
  if (extra && !nums.includes(extra)) nums.push(extra);
  return nums.sort((a, b) => a - b);
}

/** <option> de semestres con su nombre (y cuántos alumnos tiene, si conConteo). */
function opcionesSemestre({ soloActivos = false, incluir = null, conConteo = false } = {}) {
  return numerosSemestre({ soloActivos, incluir }).map(n => {
    const s = _semestres.find(x => Number(x.numero) === n);
    let txt = s ? s.nombre : `Semestre ${n}`;
    if (s && !s.activo) txt += ' (inactivo)';
    if (conConteo && s) txt += ` · ${s.alumnos}`;
    return `<option value="${n}">${escHtmlSafe(txt)}</option>`;
  }).join('');
}

async function renderSemestres() {
  const btn = document.getElementById('topbar-action');
  btn.style.display = '';
  btn.innerHTML = '<i class="ti ti-plus"></i> Nuevo semestre';
  btn.onclick = () => abrirModalSemestre();

  const c = document.getElementById('content');
  c.innerHTML = `<div style="padding:2rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>`;
  await cargarSemestres();
  if (currentPage !== 'semestres') return;

  const total = _semestres.reduce((s, x) => s + x.alumnos, 0);
  const aviso = _semSinCatalogo.length ? `
    <div class="card" style="margin-bottom:1rem;border-color:rgba(245,158,11,.35)">
      <div style="display:flex;align-items:center;gap:.5rem;font-size:.85rem;color:var(--warn-text)">
        <i class="ti ti-alert-triangle"></i>
        Hay alumnos en semestres que no están en el catálogo:
        ${_semSinCatalogo.map(s => `<b>${s.semestre}º</b> (${s.alumnos})`).join(', ')}.
        Agrégalos con “Nuevo semestre” para poder buscarlos y editarlos.
      </div>
    </div>` : '';

  const filas = _semestres.length ? _semestres.map(s => `<tr>
      <td><span class="badge badge-blue" style="font-family:var(--mono)">${s.numero}º</span></td>
      <td style="font-weight:500">${escHtmlSafe(s.nombre)}</td>
      <td style="font-family:var(--mono)">${s.alumnos}</td>
      <td>${s.activo ? '<span class="badge badge-green">Activo</span>' : '<span class="badge badge-gray">Inactivo</span>'}</td>
      <td>
        <button class="btn btn-sm" onclick="verAlumnosSemestre(${s.numero})" title="Ver alumnos de este semestre"><i class="ti ti-users"></i></button>
        <button class="btn btn-sm" onclick="abrirModalSemestre(${s.numero})" title="Editar"><i class="ti ti-edit"></i></button>
        <button class="btn btn-sm btn-danger" onclick="eliminarSemestre(${s.numero})" title="Eliminar"><i class="ti ti-trash"></i></button>
      </td>
    </tr>`).join('') : `<tr><td colspan="5"><div class="empty-state"><i class="ti ti-calendar"></i>
      <p>No hay semestres. Agrega el primero con “Nuevo semestre”.</p></div></td></tr>`;

  c.innerHTML = `${aviso}
  <div class="card" style="margin-bottom:1.25rem">
    <div class="card-header">
      <span class="card-title"><i class="ti ti-arrow-big-up-lines"></i> Cambio de periodo</span>
    </div>
    <p class="grupo-ayuda" style="margin-top:0">
      Pasa a los alumnos activos al siguiente semestre activo (1º → 2º, 2º → 3º…). Úsalo al iniciar un nuevo periodo:
      la búsqueda de alumnos por semestre, la asistencia y la salida masiva quedan actualizadas al momento.
    </p>
    <div class="grupo-busqueda">
      <div class="grupo-filtro"><label>Pasar alumnos de</label>
        <select id="sem-av-desde" onchange="vistaAvanceSemestres()">
          <option value="0">Todos los semestres</option>${opcionesSemestre({ soloActivos: true, conConteo: true })}
        </select></div>
      <label style="display:flex;align-items:center;gap:.4rem;font-size:.8rem;color:var(--text2);cursor:pointer">
        <input type="checkbox" id="sem-av-egresar" onchange="vistaAvanceSemestres()">
        Dar de baja a los del último semestre (egresados)
      </label>
      <button class="btn btn-primary" onclick="avanzarSemestres()"><i class="ti ti-arrow-big-up-lines"></i> Pasar al siguiente semestre</button>
    </div>
    <div id="sem-av-vista" class="grupo-ayuda" style="margin-bottom:0"></div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title">Semestres</span>
      <span style="font-size:.75rem;color:var(--text3)">${total} alumnos activos</span>
    </div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Número</th><th>Nombre</th><th>Alumnos</th><th>Estado</th><th>Acciones</th></tr></thead>
        <tbody>${filas}</tbody>
      </table>
    </div>
  </div>`;
  vistaAvanceSemestres();
}

/** Plan del cambio de periodo, calculado con el catálogo (mismo orden y reglas que api.php). */
function planAvanceSemestres(desde, egresar) {
  const activos = _semestres.filter(s => s.activo).sort((a, b) => a.numero - b.numero);
  if (!activos.length) return [];
  const ultimo  = activos[activos.length - 1].numero;
  const origen  = desde ? activos.filter(s => s.numero === desde) : [...activos].reverse();
  return origen.map(s => {
    if (s.numero === ultimo) return { de: s.numero, a: egresar ? 'baja' : null, n: s.alumnos };
    // Los de Componente básico no avanzan: se quedan en su semestre (cb)
    const cb = s.cb || 0;
    return { de: s.numero, a: activos.find(x => x.numero > s.numero).numero, n: s.alumnos - cb, cb };
  });
}

/** Texto de una línea del plan (en pantalla y en la confirmación). */
function textoPasoAvance(p, html) {
  const cb = p.cb ? ` (${p.cb} de Componente básico se quedan en ${p.de}º)` : '';
  if (p.a === 'baja') return html ? `${p.de}º → <b style="color:var(--danger-text)">baja (egresados)</b>: ${p.n}` : `${p.de}º → baja (egresados): ${p.n}`;
  if (p.a === null)   return `${p.de}º: ${p.n} se quedan${html ? ' (es el último semestre)' : ''}`;
  return `${p.de}º → ${p.a}º: ${p.n}${cb}`;
}

function vistaAvanceSemestres() {
  const el = document.getElementById('sem-av-vista');
  if (!el) return;
  const plan = planAvanceSemestres(Number(document.getElementById('sem-av-desde').value),
                                   document.getElementById('sem-av-egresar').checked);
  el.innerHTML = plan.length ? plan.map(p => textoPasoAvance(p, true)).join(' &nbsp;·&nbsp; ') : 'No hay semestres activos.';
}

async function avanzarSemestres() {
  const desde   = Number(document.getElementById('sem-av-desde').value);
  const egresar = document.getElementById('sem-av-egresar').checked;
  const plan    = planAvanceSemestres(desde, egresar);
  const mueve   = plan.filter(p => p.a !== null).reduce((s, p) => s + p.n, 0);
  if (!mueve) { toast('No hay alumnos que cambiar con esa selección', 'info'); return; }

  const lineas = plan.map(p => '  ' + textoPasoAvance(p, false)).join('\n');
  const egreso = plan.find(p => p.a === 'baja' && p.n > 0);
  const avisoExcel = egreso ? `\n\nAntes se descargará un Excel con los ${egreso.n} alumno(s) de ${egreso.de}º semestre que se dan de baja.` : '';
  if (!confirm(`Se cambiará el semestre de ${mueve} alumno(s):\n\n${lineas}${avisoExcel}\n\nEsto no se puede deshacer automáticamente. ¿Continuar?`)) return;

  // Respaldo de los egresados ANTES de darlos de baja. Si no se puede descargar, no se toca nada.
  if (egreso && !(await exportarEgresados(egreso.de))) return;

  const res = await apiPost('semestres_avanzar', { desde, egresar });
  if (res.ok) {
    const partes = [`${res.movidos} alumno(s) cambiados de semestre`];
    if (res.egresados) partes.push(`${res.egresados} dado(s) de baja como egresados`);
    if (res.cb_se_quedan) partes.push(`${res.cb_se_quedan} de Componente básico se quedan en su semestre`);
    toast(partes.join(' · '), 'success', 5000);
    renderSemestres();
  } else toast(res.error || 'No se pudo cambiar de semestre', 'error', 6000);
}

/** Descarga en Excel a los alumnos activos del semestre que va a egresar (mismas columnas que Exportar). */
async function exportarEgresados(semestre) {
  let res;
  try { res = await apiGet('alumnos_exportar', { semestre, estado: 'activos' }); } catch (e) { res = { error: e.message }; }
  if (!res || !res.ok) {
    toast(`No se pudo exportar a los de ${semestre}º: ${(res && res.error) || 'error'}. No se cambió ningún semestre.`, 'error', 7000);
    return false;
  }
  if (!res.alumnos.length) return true;   // nadie que respaldar
  const al = res.alumnos.map(a => ({ ...a, estado: 'Egresado' }));
  const a = document.createElement('a');
  a.href = URL.createObjectURL(crearXlsx(al, 'Egresados'));
  a.download = nombreArchivoExportar({ semestre: String(semestre), grupo: '', espNombre: '', estado: 'baja' }, 'xlsx');
  document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 2000);
  toast(`Descargado: ${a.download} (${al.length} alumno(s))`, 'success', 5000);
  return true;
}

function verAlumnosSemestre(n) {
  _semAlumnosPendiente = n;
  navigateTo('alumnos');
}

function abrirModalSemestre(numero = null) {
  const s = numero ? _semestres.find(x => x.numero === numero) : null;
  const siguiente = _semestres.reduce((m, x) => Math.max(m, x.numero), 0) + 1;
  document.getElementById('modal-semestre-title').textContent = s ? `Editar ${s.numero}º semestre` : 'Nuevo semestre';
  document.getElementById('sem-nuevo').value    = s ? '' : '1';
  document.getElementById('sem-numero').value   = s ? s.numero : Math.min(siguiente, 12);
  document.getElementById('sem-numero').disabled = !!s;   // el número es la clave: no se cambia al editar
  document.getElementById('sem-nombre').value   = s ? s.nombre : '';
  document.getElementById('sem-activo').value   = s ? String(s.activo) : '1';
  openModal('modal-semestre');
}

async function guardarSemestre() {
  const payload = {
    nuevo:  document.getElementById('sem-nuevo').value === '1',
    numero: Number(document.getElementById('sem-numero').value),
    nombre: document.getElementById('sem-nombre').value.trim(),
    activo: document.getElementById('sem-activo').value === '1',
  };
  if (!Number.isInteger(payload.numero) || payload.numero < 1 || payload.numero > 12) {
    toast('El número de semestre debe ser del 1 al 12', 'error'); return;
  }
  const res = await apiPost('semestre_save', payload);
  if (res.ok) {
    toast(res.msg || 'Guardado', 'success');
    closeModal('modal-semestre');
    renderSemestres();
  } else toast(res.error || 'Error al guardar', 'error');
}

async function eliminarSemestre(numero) {
  const s = _semestres.find(x => x.numero === numero);
  if (!confirm(`¿Eliminar el ${s ? s.nombre : numero + 'º semestre'} del catálogo?`)) return;
  const res = await apiPost('semestre_delete', { numero });
  if (res.ok) { toast(res.msg || 'Eliminado', 'success'); renderSemestres(); }
  else toast(res.error || 'Error al eliminar', 'error', 6000);
}

// ================================================================
// USUARIOS DE SISTEMA (solo rol admin)
// ================================================================
let _usuarios = [];
const ROL_BADGE = { admin: 'badge-red', directivo: 'badge-blue', empleado: 'badge-gray' };

async function renderUsuarios() {
  if (!PERMISOS.esSuperAdmin) { navigateTo('dashboard'); return; }

  const btn = document.getElementById('topbar-action');
  btn.style.display = '';
  btn.innerHTML = '<i class="ti ti-user-plus"></i> Nuevo usuario';
  btn.onclick = () => abrirModalUsuario();

  const c = document.getElementById('content');
  c.innerHTML = `<div class="card">
    <div class="card-header"><span class="card-title">Usuarios de sistema</span></div>
    <div id="tbl-usuarios" class="table-wrap">
      <div style="padding:2rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>
    </div>
  </div>`;

  const data = await apiGet('usuarios_list');
  if (!Array.isArray(data)) {
    document.getElementById('tbl-usuarios').innerHTML =
      `<div class="empty-state"><i class="ti ti-alert-circle"></i><p>${escHtmlSafe(data.error || 'No se pudo cargar')}</p></div>`;
    return;
  }
  _usuarios = data;

  const tbody = data.length ? data.map(u => {
    const esYo   = u.id_usuario == PERMISOS.idUsuario;
    const nombre = escHtmlSafe(u.nombre);
    const ini    = escHtmlSafe((u.nombre || '?').trim().charAt(0).toUpperCase());
    const estado = u.activo == 1
      ? '<span class="badge badge-green">Activo</span>'
      : '<span class="badge badge-gray">Desactivado</span>';
    return `<tr>
      <td><div style="display:flex;align-items:center;gap:.7rem">
        <div class="avatar" style="font-size:.7rem">${u.foto
          ? `<img src="${escHtmlSafe(u.foto)}" alt="" class="foto-click" data-nombre="${nombre}"
               data-dato="${escHtmlSafe(t('rol_' + u.rol))}" title="${escHtmlSafe(t('ver_foto'))}" onclick="verFoto(this)">`
          : ini}</div>
        <div>
          <div style="font-weight:500;font-size:.85rem">${nombre}${esYo ? ' <span class="badge badge-amber" style="margin-left:.3rem">Tú</span>' : ''}</div>
          <div style="font-size:.72rem;color:var(--text3)">${escHtmlSafe(u.email)}</div>
        </div>
      </div></td>
      <td><span class="badge ${ROL_BADGE[u.rol] || 'badge-gray'}">${t('rol_' + u.rol)}</span></td>
      <td>${estado}</td>
      <td style="font-size:.8rem;color:var(--text2)">${u.ultimo_acceso ? fmtFechaHoraStr(u.ultimo_acceso) : '—'}</td>
      <td>
        <button class="btn btn-sm" onclick="abrirModalUsuario(${u.id_usuario})"><i class="ti ti-edit"></i></button>
        ${esYo ? '' : `<button class="btn btn-sm btn-danger" onclick="eliminarUsuario(${u.id_usuario})"><i class="ti ti-trash"></i></button>`}
      </td>
    </tr>`;
  }).join('') : `<tr><td colspan="5">
    <div class="empty-state"><i class="ti ti-shield-lock"></i><p>Sin usuarios registrados</p></div>
  </td></tr>`;

  document.getElementById('tbl-usuarios').innerHTML = `
  <table>
    <thead><tr>
      <th>Usuario</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th>Acciones</th>
    </tr></thead>
    <tbody>${tbody}</tbody>
  </table>`;
}

// ── Foto del usuario de sistema (misma lógica que la foto del alumno) ──
let _uFotoNueva   = null;   // data URL ya reducida, lista para enviar
let _uFotoPromesa = null;   // mientras se está reduciendo

document.getElementById('u-foto-file')?.addEventListener('change', function() {
  const file = this.files[0];
  _uFotoNueva = null;
  if (!file) { _uFotoPromesa = null; return; }
  if (!file.type.startsWith('image/')) {
    toast('El archivo no es una imagen', 'error'); this.value = ''; _uFotoPromesa = null; return;
  }
  const prev = document.getElementById('u-foto-preview');
  prev.innerHTML = '<div class="spinner" style="margin:auto"></div>';
  _uFotoPromesa = reducirImagen(file)
    .then(dataUrl => {
      _uFotoNueva = dataUrl;
      prev.innerHTML = `<img src="${dataUrl}" alt="">`;
    })
    .catch(() => {
      _uFotoNueva = null;
      this.value = '';
      prev.innerHTML = '<i class="ti ti-user-plus foto-placeholder"></i>';
      toast('No se pudo leer la imagen. Usa JPG, PNG o WEBP.', 'error');
    });
});

function abrirModalUsuario(id = null) {
  const u = id ? _usuarios.find(x => x.id_usuario == id) : null;
  const esYo = u && u.id_usuario == PERMISOS.idUsuario;

  document.getElementById('modal-usuario-title').textContent = u ? 'Editar usuario' : 'Nuevo usuario';
  document.getElementById('u-id').value     = u ? u.id_usuario : '';
  document.getElementById('u-nombre').value = u ? u.nombre : '';
  document.getElementById('u-email').value  = u ? u.email : '';
  document.getElementById('u-rol').value    = u ? u.rol : 'empleado';
  document.getElementById('u-activo').value = u ? String(u.activo == 1 ? 1 : 0) : '1';
  document.getElementById('u-pass').value   = '';
  document.getElementById('u-pass-label').textContent = u ? 'Nueva contraseña' : 'Contraseña *';
  document.getElementById('u-pass-hint').textContent  = u ? 'Déjala vacía para conservar la contraseña actual.' : '';

  // Foto: se muestra la actual (si tiene) y se olvida cualquier foto elegida antes
  document.getElementById('u-foto-file').value = '';
  _uFotoNueva = null; _uFotoPromesa = null;
  document.getElementById('u-foto-preview').innerHTML = (u && u.foto)
    ? `<img src="${escHtmlSafe(u.foto)}" alt="">`
    : '<i class="ti ti-user-plus foto-placeholder"></i>';

  // Tu propia cuenta: no puedes quitarte el rol admin ni desactivarte
  document.getElementById('u-rol').disabled    = !!esYo;
  document.getElementById('u-activo').disabled = !!esYo;
  openModal('modal-usuario');
}

async function guardarUsuario() {
  if (_uFotoPromesa) await _uFotoPromesa;   // espera a que termine de reducirse la foto
  const payload = {
    id_usuario: document.getElementById('u-id').value || 0,
    nombre:     document.getElementById('u-nombre').value.trim(),
    email:      document.getElementById('u-email').value.trim(),
    rol:        document.getElementById('u-rol').value,
    activo:     document.getElementById('u-activo').value === '1',
    password:   document.getElementById('u-pass').value,
    foto_base64: _uFotoNueva,               // null = no se cambió la foto
  };
  if (!payload.nombre || !payload.email) { toast('Nombre y correo son obligatorios', 'error'); return; }
  if (!payload.id_usuario && payload.password.length < 8) {
    toast('La contraseña debe tener al menos 8 caracteres', 'error'); return;
  }
  const res = await apiPost('usuario_save', payload);
  if (res.ok) {
    toast(res.msg || 'Usuario guardado', 'success');
    closeModal('modal-usuario');
    if (res.foto && payload.id_usuario == PERMISOS.idUsuario) {
      const av = document.getElementById('sidebar-avatar');
      if (av) av.innerHTML = `<img src="${escHtmlSafe(res.foto)}" alt="" style="width:100%;height:100%;object-fit:cover">`;
    }
    renderUsuarios();
  } else toast(res.error || 'Error al guardar', 'error');
}

async function eliminarUsuario(id) {
  const u = _usuarios.find(x => x.id_usuario == id);
  if (!confirm(`¿Eliminar al usuario ${u ? u.nombre : ''}? Esta acción no se puede deshacer.`)) return;
  const res = await apiPost('usuario_delete', { id });
  if (res.ok) { toast(res.msg || 'Usuario eliminado', res.desactivado ? 'info' : 'success'); renderUsuarios(); }
  else toast(res.error || 'Error al eliminar', 'error');
}

// ================================================================
// SMS
// ================================================================
async function renderSmsLogs() {
  const c = document.getElementById('content');
  c.innerHTML = `
  <div class="card" id="gateway-status-card" style="margin-bottom:1rem">
    <div style="display:flex;align-items:center;gap:.75rem">
      <div class="spinner" style="width:14px;height:14px"></div>
      <span style="font-size:.85rem;color:var(--text2)">Consultando estado del gateway Raspberry Pi…</span>
    </div>
  </div>
  <div class="card">
    <div class="card-header"><span class="card-title">Historial de mensajes SMS</span>
      <span id="sms-sync" style="font-size:.72rem;color:var(--text3)"></span></div>
    <div class="sms-leyenda">
      <span><span class="badge badge-amber">En cola</span> todavía no sale</span>
      <span><span class="badge badge-blue">Enviado</span> Telcel lo recibió</span>
      <span><span class="badge badge-green">Entregado ✓✓</span> llegó al celular del tutor</span>
      <span><span class="badge badge-red">No entregado</span> la red no pudo entregarlo</span>
      <span><span class="badge badge-red">Fallido</span> no salió del módem</span>
    </div>
    <div id="tbl-sms" class="table-wrap">
      <div style="padding:2rem;text-align:center"><div class="spinner" style="margin:0 auto"></div></div>
    </div>
  </div>`;

  // Consultar estado del gateway en paralelo (no bloquea la tabla)
  cargarEstadoGateway();

  if (!await pintarTablaSms()) return;

  // Reportes de entrega: se piden al gateway SIN hacer esperar a la tabla; si cambió algo, se repinta
  const sync = document.getElementById('sms-sync');
  if (sync) sync.textContent = 'Revisando entregas…';
  let r;
  try { r = await apiGet('sms_reportes', {}, { automatico: true }); } catch (e) { r = { ok: false }; }
  const el = document.getElementById('sms-sync');
  if (!el) return;                                   // ya se cambió de pantalla
  if (r && r.ok) {
    el.textContent = r.actualizados ? `${r.actualizados} reporte(s) de entrega nuevo(s)` : 'Entregas al día';
    if (r.actualizados) pintarTablaSms();
  } else {
    el.textContent = 'Sin reportes de entrega (gateway sin conexión)';
  }
}

/** Etiqueta y color de cada estado de un SMS. "Leído" no existe: el SMS no tiene confirmación de lectura. */
const SMS_ESTADOS = {
  pendiente:    ['En cola',      'badge-amber'],
  enviado:      ['Enviado',      'badge-blue'],
  entregado:    ['Entregado ✓✓', 'badge-green'],
  no_entregado: ['No entregado', 'badge-red'],
  fallido:      ['Fallido',      'badge-red'],
};

async function pintarTablaSms() {
  const data = await apiGet('sms_logs');
  const tbl  = document.getElementById('tbl-sms');
  if (!tbl) return false;
  if (!Array.isArray(data)) {
    tbl.innerHTML = `<div class="empty-state"><i class="ti ti-alert-circle"></i><p>${escHtmlSafe(data.error || 'No se pudo cargar')}</p></div>`;
    return false;
  }

  const tbody = data.length ? data.map(s => {
    const [txt, clase] = SMS_ESTADOS[s.estado] || [s.estado, 'badge-gray'];
    const extra = s.estado === 'entregado' && s.entregado_en
      ? `<div class="sms-entrega">a las ${escHtmlSafe(fmtFechaHoraStr(s.entregado_en))}</div>`
      : s.estado === 'enviado' && s.reporte_codigo !== null && s.reporte_codigo !== undefined
      ? '<div class="sms-entrega">la red sigue intentando</div>' : '';
    return `<tr>
      <td style="font-size:.82rem;font-weight:500">${escHtmlSafe(s.alumno_nombre)}</td>
      <td style="font-family:var(--mono);font-size:.75rem">${escHtmlSafe(s.telefono)}</td>
      <td><span class="badge badge-blue">${escHtmlSafe(s.tipo)}</span></td>
      <td style="font-size:.78rem;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="${escHtmlSafe(s.mensaje)}">${escHtmlSafe(s.mensaje)}</td>
      <td><span class="badge ${clase}">${escHtmlSafe(txt)}</span>${extra}</td>
      <td style="font-size:.75rem;color:var(--text2)">${fmtFechaHoraStr(s.enviado_en)}</td>
    </tr>`;
  }).join('') : `<tr><td colspan="6">
    <div class="empty-state"><i class="ti ti-message-off"></i><p>Sin mensajes enviados</p></div>
  </td></tr>`;

  tbl.innerHTML = `
  <table>
    <thead><tr>
      <th>Alumno / destinatario</th><th>Teléfono</th><th>Tipo</th><th>Mensaje</th><th>Estado</th><th>Fecha</th>
    </tr></thead>
    <tbody>${tbody}</tbody>
  </table>`;
  return true;
}

async function cargarEstadoGateway() {
  const card = document.getElementById('gateway-status-card');
  if (!card) return; // el usuario ya cambió de página

  try {
    const status = await apiGet('gateway_status');

    if (status.en_linea) {
      card.innerHTML = `
        <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
          <span style="width:8px;height:8px;border-radius:50%;background:var(--success);box-shadow:0 0 6px var(--success)"></span>
          <span style="font-size:.85rem;font-weight:600;color:var(--success)">Gateway Raspberry Pi en línea</span>
          ${status.señal != null ? `<span class="badge badge-blue">Señal: ${status.señal}%</span>` : ''}
          ${status.sim ? `<span class="badge badge-green">SIM detectada</span>` : ''}
          ${PERMISOS.esSuperAdmin ? `<button class="btn btn-sm" style="margin-left:auto" id="btn-reiniciar-pi"
              title="Reiniciar la Raspberry Pi" onclick="reiniciarRaspberry()"><i class="ti ti-refresh"></i> Reiniciar Raspberry</button>
            <button class="btn btn-sm btn-danger" id="btn-apagar-pi"
              title="Apagar la Raspberry Pi" onclick="apagarRaspberry()"><i class="ti ti-power"></i> Apagar Raspberry</button>` : ''}
        </div>`;
    } else {
      card.innerHTML = `
        <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
          <span style="width:8px;height:8px;border-radius:50%;background:var(--danger)"></span>
          <span style="font-size:.85rem;font-weight:600;color:var(--danger)">Gateway Raspberry Pi sin conexión</span>
          <span style="font-size:.78rem;color:var(--text3)">${escHtmlSafe(status.error || 'Verifica que la Pi esté encendida y en la red')}</span>
        </div>`;
    }
  } catch (e) {
    card.innerHTML = `
      <div style="display:flex;align-items:center;gap:.75rem">
        <span style="width:8px;height:8px;border-radius:50%;background:var(--text3)"></span>
        <span style="font-size:.85rem;color:var(--text3)">No se pudo verificar el estado del gateway</span>
      </div>`;
  }
}


async function apagarRaspberry() {
  if (!confirm('¿Apagar la Raspberry Pi?\n\n' +
      '• Dejarán de salir los SMS desde TODAS las computadoras.\n' +
      '• El tablero de dirección dejará de funcionar.\n' +
      '• Para volver a prenderla hay que desconectar y conectar su cable de corriente.')) return;
  const btn = document.getElementById('btn-apagar-pi');
  if (btn) { btn.disabled = true; btn.innerHTML = '<i class="ti ti-loader-2"></i> Apagando…'; }
  let res;
  try { res = await apiPost('gateway_apagar', {}); } catch (e) { res = { error: e.message }; }
  const card = document.getElementById('gateway-status-card');
  if (res.ok) {
    toast('La Raspberry se está apagando', 'success');
    if (card) card.innerHTML = `
      <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
        <span style="width:8px;height:8px;border-radius:50%;background:var(--text3)"></span>
        <span style="font-size:.85rem;font-weight:600;color:var(--text2)">Raspberry Pi apagándose</span>
        <span style="font-size:.78rem;color:var(--text3)">Espera a que su luz verde deje de parpadear antes de desconectarla.
          Para prenderla otra vez, conecta su cable de corriente.</span>
      </div>`;
  } else {
    toast(res.error || 'No se pudo apagar la Raspberry', 'error', 7000);
    if (btn) { btn.disabled = false; btn.innerHTML = '<i class="ti ti-power"></i> Apagar Raspberry'; }
  }
}

async function reiniciarRaspberry() {
  if (!confirm('¿Reiniciar la Raspberry Pi?\n\n' +
      '• Durante 1 o 2 minutos no saldrán SMS desde ninguna computadora.\n' +
      '• El tablero de dirección también se detendrá ese tiempo.\n' +
      '• Después vuelve sola, no hay que tocar nada.')) return;
  const btn = document.getElementById('btn-reiniciar-pi');
  if (btn) { btn.disabled = true; btn.innerHTML = '<i class="ti ti-loader-2"></i> Reiniciando…'; }
  let res;
  try { res = await apiPost('gateway_reiniciar', {}); } catch (e) { res = { error: e.message }; }
  if (!res.ok) {
    toast(res.error || 'No se pudo reiniciar la Raspberry', 'error', 7000);
    if (btn) { btn.disabled = false; btn.innerHTML = '<i class="ti ti-refresh"></i> Reiniciar Raspberry'; }
    return;
  }
  toast('La Raspberry se está reiniciando', 'success');
  const card = document.getElementById('gateway-status-card');
  if (card) card.innerHTML = `
    <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
      <div class="spinner" style="width:14px;height:14px"></div>
      <span style="font-size:.85rem;font-weight:600;color:var(--text2)">Raspberry Pi reiniciándose…</span>
      <span style="font-size:.78rem;color:var(--text3)" id="pi-reinicio-txt">Espera 1–2 minutos; el estado se actualiza solo.</span>
    </div>`;
  // Se revisa cada 15 s hasta que vuelva (máximo 4 minutos); se detiene si cambias de pantalla
  const inicio = Date.now();
  await new Promise(r => setTimeout(r, 25000));
  while (Date.now() - inicio < 240000 && document.getElementById('pi-reinicio-txt')) {
    let st = null;
    try { st = await apiGet('gateway_status', {}, { automatico: true }); } catch (e) { /* aún no responde */ }
    if (st && st.en_linea) { toast('La Raspberry ya está en línea otra vez', 'success'); cargarEstadoGateway(); return; }
    await new Promise(r => setTimeout(r, 15000));
  }
  if (document.getElementById('pi-reinicio-txt')) cargarEstadoGateway();
}

function abrirSMS(id_alumno, nombre) {
  document.getElementById('sms-id-alumno').value = id_alumno;
  document.getElementById('sms-alumno-nombre').textContent = nombre;
  actualizarPreviewSMS(nombre);
  openModal('modal-sms');
}

function actualizarPreviewSMS(nombre) {
  const tipo = document.getElementById('sms-tipo').value;
  const manual = document.getElementById('sms-mensaje').value.trim();
  const ahora = ahoraEnZona();
  const hora  = `${pad(ahora.h)}:${pad(ahora.mi)}`;
  const n = nombre || document.getElementById('sms-alumno-nombre').textContent;
  const fecha = `${pad(ahora.d)}/${pad(ahora.m)}/${ahora.y}`;
  const msgs = {
    entrada:  `CBTIS 187: ${n} ingresó a la escuela el ${fecha} a las ${hora}.`,
    salida:   `CBTIS 187: ${n} salió de la escuela el ${fecha} a las ${hora}.`,
    ausencia: `CBTIS 187: ${n} no asistió a clases el ${fecha}.`,
    alerta:   `CBTIS 187 ALERTA: Se requiere su presencia para ${n}. Contacte a la dirección.`,
  };
  document.getElementById('sms-preview').textContent = manual || msgs[tipo] || '';
  if (!manual) document.getElementById('sms-mensaje').value = '';
}

async function enviarSMS() {
  const id    = document.getElementById('sms-id-alumno').value;
  const tipo  = document.getElementById('sms-tipo').value;
  const msg   = document.getElementById('sms-mensaje').value.trim() ||
                document.getElementById('sms-preview').textContent;

  let res;
  try { res = await apiPost('sms_enviar', { id_alumno: id, tipo, mensaje: msg }); } catch (e) { res = { error: e.message }; }
  if (res.ok) {
    toast('SMS enviado correctamente', 'success');
    closeModal('modal-sms');
  } else {
    toast(res.error || 'Error al enviar SMS', 'error');
  }
}


// ================================================================
// AJUSTES
// ================================================================
async function renderAjustes() {
  const c = document.getElementById('content');
  c.innerHTML = `<div style="padding:3rem"><div class="spinner"></div></div>`;
  aplicarTema(AJUSTES.tema);   // descarta cualquier vista previa de tema que no se haya guardado

  let info;
  try {
    info = await apiGet('ajustes_get');
    if (info.error) throw new Error(info.error);
  } catch (e) {
    toast(t('aj_sin_migracion'), 'error', 6000);
    info = { ajustes: AJUSTES, zonas: [AJUSTES.zona_horaria], puede_zona: false };
  }

  const zonas    = info.zonas;
  const puedeZ   = !!info.puede_zona;
  const guardado = { ...AJUSTES, ...info.ajustes };
  const borrador = { ...guardado };
  const CAMPOS   = ['idioma', 'tema', 'formato_hora', 'formato_fecha', 'zona_horaria'];

  const zonaLabel = id => {
    let off = '';
    try {
      off = new Intl.DateTimeFormat('en', { timeZone: id, timeZoneName:'shortOffset' })
              .formatToParts(new Date()).find(p => p.type === 'timeZoneName').value;
    } catch (e) {}
    return `${ZONA_LABELS[id]?.[LANG] || id} (${off.replace('GMT','UTC')})`;
  };
  const opt = (v, sel, txt) => `<option value="${v}" ${sel === v ? 'selected' : ''}>${txt}</option>`;
  const sistemaClaro = () => matchMedia('(prefers-color-scheme: light)').matches;
  const badge = (tipo) => tipo === 'sistema'
    ? `<span class="scope-badge scope-sistema"><i class="ti ti-building"></i> ${t('aj_alcance_sistema')}</span>`
    : `<span class="scope-badge scope-usuario"><i class="ti ti-user"></i> ${t('aj_alcance_usuario')}</span>`;

  // Cada opción de tema muestra una miniatura del panel y una línea que explica qué hace
  const mini = (modo) => `<div class="tm tm-${modo}"><i class="tm-side"></i><div class="tm-main"><b></b><u></u><u></u></div></div>`;
  const miniAuto = `<div class="tm-auto">${mini('dark')}<div class="tm-auto-claro">${mini('light')}</div></div>`;
  const temaOpt = (v, thumb, nombre, desc) => `
    <button type="button" class="theme-opt ${borrador.tema === v ? 'selected' : ''}" data-tema="${v}"
            role="radio" aria-checked="${borrador.tema === v}">
      <div class="theme-swatch">${thumb}</div>
      <span class="theme-name"><i class="ti ti-circle-check-filled theme-check"></i>${nombre}</span>
      <span class="theme-desc">${desc}</span>
    </button>`;

  c.innerHTML = `
  <div class="ajustes-wrap">

    <section class="card">
      <div class="card-header">
        <span class="card-title"><i class="ti ti-palette"></i> ${t('aj_apariencia')}</span>${badge('usuario')}
      </div>
      <p class="ajuste-desc">${t('aj_apariencia_desc')}</p>
      <div class="theme-options" role="radiogroup" aria-label="${t('aj_apariencia')}">
        ${temaOpt('oscuro', mini('dark'),  t('aj_tema_oscuro'), t('aj_tema_oscuro_desc'))}
        ${temaOpt('claro',  mini('light'), t('aj_tema_claro'),  t('aj_tema_claro_desc'))}
        ${temaOpt('auto',   miniAuto,      t('aj_tema_auto'),   t('aj_tema_auto_desc'))}
      </div>
      <p class="tema-estado" id="aj-tema-estado"></p>
    </section>

    <section class="card">
      <div class="card-header">
        <span class="card-title"><i class="ti ti-language"></i> ${t('aj_idioma')}</span>${badge('usuario')}
      </div>
      <p class="ajuste-desc">${t('aj_idioma_desc')}</p>
      <div class="form-group" style="max-width:280px">
        <select id="aj-idioma">${Object.entries(IDIOMAS).map(([k, n]) => opt(k, borrador.idioma, n)).join('')}</select>
        <span class="ajuste-nota">${t('aj_idioma_nota')}</span>
      </div>
    </section>

    <section class="card">
      <div class="card-header">
        <span class="card-title"><i class="ti ti-clock"></i> ${t('aj_fecha_hora')}</span>
      </div>
      <p class="ajuste-desc">${t('aj_fecha_hora_desc')}</p>

      <div class="ajuste-sub">
        <h4>${t('aj_zona')}</h4>${badge('sistema')}
      </div>
      <div class="form-group" style="max-width:420px">
        <select id="aj-zona" ${puedeZ ? '' : 'disabled'}>
          ${zonas.map(z => opt(z, borrador.zona_horaria, zonaLabel(z))).join('')}
        </select>
        <span class="ajuste-nota">${puedeZ ? t('aj_zona_nota') : t('aj_zona_solo_admin')}</span>
      </div>

      <div class="ajuste-sub">
        <h4>${t('aj_formatos')}</h4>${badge('usuario')}
      </div>
      <div class="form-grid">
        <div class="form-group">
          <label>${t('aj_formato_hora')}</label>
          <select id="aj-fhora">
            ${opt('24', borrador.formato_hora, t('aj_hora_24'))}${opt('12', borrador.formato_hora, t('aj_hora_12'))}
          </select>
        </div>
        <div class="form-group">
          <label>${t('aj_formato_fecha')}</label>
          <select id="aj-ffecha">
            ${opt('dmy', borrador.formato_fecha, t('aj_fecha_dmy'))}${opt('mdy', borrador.formato_fecha, t('aj_fecha_mdy'))}${opt('ymd', borrador.formato_fecha, t('aj_fecha_ymd'))}
          </select>
        </div>
        <div class="form-group full">
          <label>${t('aj_vista_previa')}</label>
          <div class="reloj-preview" id="aj-preview"></div>
        </div>
      </div>
    </section>

    ${PERMISOS.esSuperAdmin ? '<section class="card" id="aj-actualizaciones"></section>' : ''}

    <div class="ajustes-actions">
      <span class="ajustes-estado" id="aj-estado"></span>
      <button class="btn" id="aj-reset"><i class="ti ti-arrow-back-up"></i> ${t('aj_restablecer')}</button>
      <button class="btn btn-primary" id="aj-save"><i class="ti ti-device-floppy"></i> ${t('aj_guardar')}</button>
    </div>
  </div>`;

  if (PERMISOS.esSuperAdmin) montarActualizaciones(document.getElementById('aj-actualizaciones'));

  // Texto bajo las opciones de tema: qué tema se está viendo y si es solo vista previa
  const pintarEstadoTema = () => {
    const efectivo = borrador.tema === 'auto' ? (sistemaClaro() ? 'claro' : 'oscuro') : borrador.tema;
    const nombre   = efectivo === 'claro' ? t('aj_tema_claro') : t('aj_tema_oscuro');
    const sinGuardar = borrador.tema !== guardado.tema;
    document.getElementById('aj-tema-estado').innerHTML =
      `<i class="ti ${efectivo === 'claro' ? 'ti-sun' : 'ti-moon'}"></i> ` +
      `${t('aj_tema_en_uso')}: <strong>${nombre}</strong>` +
      (borrador.tema === 'auto' ? ` <span class="tema-auto-nota">(${t('aj_tema_auto_nota')})</span>` : '') +
      (sinGuardar ? ` · <span class="tema-previa">${t('aj_tema_previa')}</span>` : '');
  };

  // Habilita "Guardar" solo si hay cambios y avisa cuáles están pendientes
  const actualizarEstado = () => {
    const sucio = CAMPOS.some(k => borrador[k] !== guardado[k]);
    document.getElementById('aj-save').disabled  = !sucio;
    document.getElementById('aj-reset').disabled = !sucio;
    const est = document.getElementById('aj-estado');
    est.className = 'ajustes-estado' + (sucio ? ' pendiente' : '');
    est.innerHTML = sucio
      ? `<i class="ti ti-point-filled"></i> ${t('aj_cambios_pendientes')}`
      : `<i class="ti ti-check"></i> ${t('aj_todo_guardado')}`;
    pintarEstadoTema();
  };

  // Vista previa del reloj con los valores del borrador (se actualiza cada segundo)
  const pintarPreview = () => {
    const n = ahoraEnZona(borrador.zona_horaria);
    document.getElementById('aj-preview').innerHTML =
      `${fmtHora(n.h, n.mi, n.s, borrador.formato_hora)}
       <small>${fmtFecha(n.y, n.m, n.d, borrador.formato_fecha)} · ${zonaLabel(borrador.zona_horaria)}</small>`;
  };
  pintarPreview();
  clearInterval(_ajustesTimer);
  _ajustesTimer = setInterval(pintarPreview, 1000);

  // El tema se ve al instante (vista previa); solo se conserva al guardar
  c.querySelectorAll('.theme-opt').forEach(b => b.addEventListener('click', () => {
    borrador.tema = b.dataset.tema;
    c.querySelectorAll('.theme-opt').forEach(x => {
      x.classList.toggle('selected', x === b);
      x.setAttribute('aria-checked', x === b);
    });
    aplicarTema(borrador.tema);
    actualizarEstado();
  }));
  document.getElementById('aj-idioma').addEventListener('change', e => { borrador.idioma = e.target.value; actualizarEstado(); });
  document.getElementById('aj-zona').addEventListener('change',   e => { borrador.zona_horaria = e.target.value; pintarPreview(); actualizarEstado(); });
  document.getElementById('aj-fhora').addEventListener('change',  e => { borrador.formato_hora = e.target.value; pintarPreview(); actualizarEstado(); });
  document.getElementById('aj-ffecha').addEventListener('change', e => { borrador.formato_fecha = e.target.value; pintarPreview(); actualizarEstado(); });
  document.getElementById('aj-reset').addEventListener('click', renderAjustes);
  actualizarEstado();

  document.getElementById('aj-save').addEventListener('click', async () => {
    const res = await apiPost('ajustes_save', borrador);
    if (res.ok) {
      aplicarAjustes(res.ajustes);
      toast(t('aj_guardado'), 'success');
      renderAjustes();      // vuelve a pintar la página con el idioma/tema nuevos
    } else {
      const sinTablas = /doesn't exist|1146|no existe/i.test(res.error || '');
      toast(sinTablas ? t('aj_sin_migracion') : (res.error || t('aj_error')), 'error', 6000);
    }
  });
}

// ── Arranque ────────────────────────────────────────────────────
aplicarAjustes({});   // aplica idioma y tema guardados al cargar
renderDashboard();