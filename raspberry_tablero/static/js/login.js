// ================================================================
// SECURITY 187 — Tablero de dirección · JS de la pantalla de inicio de sesión
// Pantalla de carga, ojo de la contraseña, botón "cargando" y cuenta regresiva del bloqueo.
// El servidor manda los segundos de bloqueo en <body data-espera="...">.
// ================================================================
(function () {
  'use strict';

  var email = document.getElementById('email');
  var pass = document.getElementById('password');
  var ojo = document.getElementById('toggle-pass');
  var btn = document.getElementById('btn-login');
  var errEl = document.getElementById('error-msg');
  var espera = parseInt(document.body.dataset.espera || '0', 10) || 0;
  var bloqueoHasta = Date.now() + espera * 1000;   // segundos → milisegundos

  function bloqueado() { return bloqueoHasta > Date.now(); }

  function enfocar() {
    if (bloqueado()) return;
    (email.value ? pass : email).focus();
  }

  function mostrarError(msg) {
    errEl.textContent = msg;
    errEl.classList.remove('show');
    void errEl.offsetWidth;            // reinicia la animación de sacudida
    errEl.classList.add('show');
  }

  function habilitar(si) {
    [email, pass, ojo, btn].forEach(function (el) { el.disabled = !si; });
  }

  // ── Partículas flotantes (igual que SECURITY) ──
  var contenedor = document.getElementById('particles');
  var chars = ['⬡', '⬡', '⬡', '◆', '▸'];
  for (var i = 0; i < 14; i++) {
    var p = document.createElement('div');
    p.className = 'particle';
    p.textContent = chars[Math.floor(Math.random() * chars.length)];
    p.style.left = (Math.random() * 100) + 'vw';
    p.style.animationDelay = (Math.random() * 12) + 's';
    p.style.animationDuration = (14 + Math.random() * 16) + 's';
    p.style.fontSize = (0.6 + Math.random()) + 'rem';
    contenedor.appendChild(p);
  }

  // ── Pantalla de carga → formulario (6 s, como SECURITY) ──
  var splash = document.getElementById('splash');
  var wrap = document.getElementById('login-wrap');
  if (splash) {
    setTimeout(function () {
      splash.classList.add('fade-out');
      setTimeout(function () { splash.style.display = 'none'; wrap.classList.add('visible'); enfocar(); }, 700);
    }, 6000);
  } else {
    enfocar();
  }

  // ── Mostrar / ocultar contraseña ──
  ojo.addEventListener('mousedown', function (e) { e.preventDefault(); });   // no le quita el foco al campo
  ojo.addEventListener('click', function () {
    var visible = pass.type === 'password';
    pass.type = visible ? 'text' : 'password';
    ojo.setAttribute('aria-pressed', String(visible));
    ojo.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
    ojo.title = ojo.getAttribute('aria-label');
  });

  // ── Enviar: revisa campos vacíos y pone el botón en "cargando" ──
  document.getElementById('form-login').addEventListener('submit', function (e) {
    if (bloqueado()) { e.preventDefault(); return; }
    if (!email.value.trim() || !pass.value) {
      e.preventDefault();
      mostrarError('Ingresa tu correo y contraseña.');
      return;
    }
    btn.classList.add('loading');
    btn.disabled = true;               // solo el botón: los campos deshabilitados no se enviarían
  });

  // ── Bloqueo por intentos fallidos: el servidor decide; aquí solo se cuenta el tiempo ──
  if (bloqueado()) {
    var dos = function (n) { return String(n).padStart(2, '0'); };
    var temporizador = null;
    var tic = function () {
      var resta = Math.ceil((bloqueoHasta - Date.now()) / 1000);
      if (resta <= 0) {
        clearInterval(temporizador);
        habilitar(true);
        errEl.classList.remove('show');
        enfocar();
        return;
      }
      errEl.textContent = 'Demasiados intentos fallidos. Inténtalo de nuevo en ' +
        dos(Math.floor(resta / 60)) + ':' + dos(resta % 60) + '.';
    };
    habilitar(false);
    pass.value = '';
    errEl.classList.add('show');
    tic();
    temporizador = setInterval(tic, 1000);
  }
})();
