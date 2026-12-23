// ================================================================
// SECURITY — JS de la pantalla de login
// Splash animado + validación del formulario de inicio de sesión
// ================================================================

// ── Partículas flotantes ─────────────────────────────────────
(function(){
  const container = document.getElementById('particles');
  const chars = ['⬡','⬡','⬡','◆','▸'];
  for (let i = 0; i < 14; i++) {
    const el = document.createElement('div');
    el.className = 'particle';
    el.textContent = chars[Math.floor(Math.random() * chars.length)];
    const left     = Math.random() * 100;
    const delay    = Math.random() * 12;
    const duration = 14 + Math.random() * 16;
    const size     = 0.6 + Math.random() * 1;
    el.style.cssText = `left:${left}vw;animation-delay:${delay}s;
      animation-duration:${duration}s;font-size:${size}rem;
      filter:drop-shadow(0 0 4px rgba(212,160,23,.4))`;
    container.appendChild(el);
  }
})();

// ── Splash → form ─────────────────────────────────────────────
// Duración total del splash: 6 segundos
setTimeout(() => {
  const splash = document.getElementById('splash');
  const wrap   = document.getElementById('login-wrap');
  splash.classList.add('fade-out');
  setTimeout(() => {
    splash.style.display = 'none';
    wrap.classList.add('visible');
    if (!loginBloqueado()) document.getElementById('email').focus();
  }, 700);
}, 6000);

// ── Toggle contraseña ─────────────────────────────────────────
(() => {
  const btn  = document.getElementById('toggle-pass');
  const inp  = document.getElementById('password');
  const icon = document.getElementById('eye-icon');
  const pintar = () => {
    const visible = inp.type === 'text';
    // El icono muestra el estado: ojo abierto = se ve la contraseña, ojo tachado = está oculta
    icon.className = visible ? 'ti ti-eye' : 'ti ti-eye-off';
    btn.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
    btn.title = btn.getAttribute('aria-label');
    btn.setAttribute('aria-pressed', String(visible));
  };
  // Que el clic no le quite el foco al campo (así el cursor sigue donde estaba)
  btn.addEventListener('mousedown', e => e.preventDefault());
  btn.addEventListener('click', () => {
    inp.type = inp.type === 'password' ? 'text' : 'password';
    pintar();
  });
  pintar();
})();

// ── Enter para login ──────────────────────────────────────────
document.addEventListener('keydown', e => {
  if (e.key === 'Enter') doLogin();
});

// ── Login ─────────────────────────────────────────────────────
async function doLogin() {
  if (loginBloqueado()) return;   // en el bloqueo no se envía nada
  const email    = document.getElementById('email').value.trim();
  const password = document.getElementById('password').value;
  const btn      = document.getElementById('btn-login');
  const errEl    = document.getElementById('error-msg');

  errEl.classList.remove('show');

  if (!email || !password) {
    showError('Ingresa tu correo y contraseña.');
    return;
  }

  btn.classList.add('loading');
  btn.disabled = true;

  try {
    const form = new FormData();
    form.append('action',   'login');
    form.append('email',    email);
    form.append('password', password);

    const res  = await fetch('auth_handler.php', { method: 'POST', body: form });
    const data = await res.json();

    if (data.ok) {
      // Pequeña animación antes de redirigir
      btn.style.background = 'linear-gradient(135deg,#22c55e,#16a34a)';
      btn.innerHTML = '<span class="btn-text">✓ Bienvenido</span>';
      // Marca esta pestaña/ventana como la que inició sesión. sessionStorage se borra
      // al cerrarla, así index.php sabe si es una ventana nueva y cierra la sesión.
      try { sessionStorage.setItem('security_sesion_ventana', '1'); } catch (e) {}
      setTimeout(() => { window.location.href = 'index.php'; }, 700);
    } else if (data.bloqueado) {
      // Demasiados intentos: se bloquea el formulario con cuenta regresiva
      btn.classList.remove('loading');
      bloquearLogin(data.espera_seg);
    } else {
      showError(data.error || 'Error al iniciar sesión.');
      btn.classList.remove('loading');
      btn.disabled = false;
      document.getElementById('password').select();
    }
  } catch (err) {
    showError('No se pudo conectar al servidor.');
    btn.classList.remove('loading');
    btn.disabled = false;
  }
}

// ── Bloqueo por intentos fallidos ──────────────────────────────
// El servidor es quien decide el bloqueo (y lo exige aunque se salten esta pantalla).
// Aquí solo se muestra: se deshabilitan los campos y se cuenta el tiempo restante.
// El instante final se guarda en este navegador para que recargar la página no lo quite.
const CLAVE_BLOQUEO = 'security_login_bloqueo';
let temporizadorBloqueo = null;
let bloqueoHasta = 0;

function loginBloqueado() { return bloqueoHasta > Date.now(); }

function formatoTiempo(seg) {
  const h = Math.floor(seg / 3600), m = Math.floor((seg % 3600) / 60), s = seg % 60;
  const dos = n => String(n).padStart(2, '0');
  return h > 0 ? `${h}:${dos(m)}:${dos(s)}` : `${dos(m)}:${dos(s)}`;
}

function habilitarCampos(si) {
  ['email', 'password', 'toggle-pass', 'btn-login'].forEach(id => {
    document.getElementById(id).disabled = !si;
  });
}

function bloquearLogin(segundos) {
  bloqueoHasta = Date.now() + Math.max(1, segundos) * 1000;
  try { localStorage.setItem(CLAVE_BLOQUEO, String(bloqueoHasta)); } catch (e) {}
  iniciarCuentaRegresiva();
}

function iniciarCuentaRegresiva() {
  const errEl = document.getElementById('error-msg');
  habilitarCampos(false);
  document.getElementById('password').value = '';
  showError('');                                   // muestra el recuadro (con su animación) una sola vez
  clearInterval(temporizadorBloqueo);
  const tic = () => {
    const resta = Math.ceil((bloqueoHasta - Date.now()) / 1000);
    if (resta <= 0) { desbloquearLogin(); return; }
    errEl.textContent = 'Demasiados intentos fallidos. Inténtalo de nuevo en ' + formatoTiempo(resta) + '.';
  };
  tic();
  temporizadorBloqueo = setInterval(tic, 1000);
}

function desbloquearLogin() {
  clearInterval(temporizadorBloqueo);
  bloqueoHasta = 0;
  try { localStorage.removeItem(CLAVE_BLOQUEO); } catch (e) {}
  habilitarCampos(true);
  document.getElementById('error-msg').classList.remove('show');
  document.getElementById('btn-login').classList.remove('loading');
  document.getElementById('email').focus();
}

// Si se recarga la página durante un bloqueo, se vuelve a bloquear lo que falte
(function () {
  let hasta = 0;
  try { hasta = parseInt(localStorage.getItem(CLAVE_BLOQUEO) || '0', 10) || 0; } catch (e) {}
  if (hasta > Date.now()) { bloqueoHasta = hasta; iniciarCuentaRegresiva(); }
  else { try { localStorage.removeItem(CLAVE_BLOQUEO); } catch (e) {} }
})();

function showError(msg) {
  const el = document.getElementById('error-msg');
  el.textContent = msg;
  el.classList.remove('show');
  // Forzar reflow para re-trigger la animación shake
  void el.offsetWidth;
  el.classList.add('show');
}
// ── Aviso de sesión cerrada por inactividad (el panel manda aquí con ?expirada=1) ──
(function () {
  if (!new URLSearchParams(location.search).has('expirada')) return;
  history.replaceState(null, '', location.pathname);   // al recargar ya no se repite el aviso
  // Se muestra cuando termina el splash y aparece el formulario
  setTimeout(() => {
    if (!loginBloqueado()) showError('Tu sesión se cerró por 15 minutos de inactividad. Inicia sesión de nuevo.');
  }, 6800);
})();
