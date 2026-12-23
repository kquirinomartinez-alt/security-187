<?php
// Tema de la pantalla de acceso: antes de iniciar sesión no se sabe quién es el usuario,
// así que se usa el último tema guardado en este navegador (cookie que escribe el panel).
require_once __DIR__ . '/includes/version.php';
$pref = $_COOKIE['security_tema'] ?? 'oscuro';
if (!in_array($pref, ['oscuro', 'claro', 'auto'], true)) $pref = 'oscuro';
$tema_attr = $pref === 'claro' ? 'light' : 'dark';
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?php echo $tema_attr; ?>" data-pref="<?php echo $pref; ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SECURITY — Iniciar sesión</title>
<link rel="icon" href="PROTOTIPO.ico?v=2" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="icon-192.png">
<link rel="apple-touch-icon" href="apple-touch-icon.png">
<script>
  // Tema "automático": sigue al sistema operativo (antes de pintar, para evitar parpadeo)
  (function(){
    var d = document.documentElement, mq = matchMedia('(prefers-color-scheme: light)');
    function aplicar(){ if (d.dataset.pref === 'auto') d.dataset.theme = mq.matches ? 'light' : 'dark'; }
    aplicar();
    mq.addEventListener('change', aplicar);
  })();
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Mono:wght@400;700&family=DM+Sans:wght@300;400;500;600&display=swap">
<link rel="stylesheet" href="assets/css/login.css?v=<?php echo @filemtime(__DIR__ . '/assets/css/login.css'); ?>">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.7.0/dist/tabler-icons.min.css">
</head>
<body>

<!-- Fondo -->
<div class="bg-grid"></div>
<div class="bg-glow"></div>

<!-- Partículas flotantes de hexágonos -->
<div id="particles"></div>

<!-- ── SPLASH ─────────────────────────────────────────────── -->
<div id="splash">

  <div style="display:flex;flex-direction:column;align-items:center;gap:1.25rem">

    <!-- Hexágono animado SVG -->
    <div class="hex-wrap">
      <svg class="hex-svg" viewBox="0 0 140 140" xmlns="http://www.w3.org/2000/svg">
        <!-- Anillo exterior girando -->
        <circle class="hex-ring" cx="70" cy="70" r="66"/>

        <!-- Relleno del hexágono -->
        <polygon class="hex-fill"
          points="70,14 116,42 116,98 70,126 24,98 24,42"/>

        <!-- Contorno del hexágono con trazo animado -->
        <polygon class="hex-path"
          points="70,14 116,42 116,98 70,126 24,98 24,42"/>

        <!-- Puntos en vértices (aparecen al terminar el trazo) -->
        <circle class="hex-dot" cx="70"  cy="14"  r="3" style="animation-delay:2.1s"/>
        <circle class="hex-dot" cx="116" cy="42"  r="3" style="animation-delay:2.2s"/>
        <circle class="hex-dot" cx="116" cy="98"  r="3" style="animation-delay:2.3s"/>
        <circle class="hex-dot" cx="70"  cy="126" r="3" style="animation-delay:2.4s"/>
        <circle class="hex-dot" cx="24"  cy="98"  r="3" style="animation-delay:2.5s"/>
        <circle class="hex-dot" cx="24"  cy="42"  r="3" style="animation-delay:2.6s"/>

        <!-- Símbolo central -->
        <text class="hex-char" x="70" y="90" text-anchor="middle">⬡</text>
      </svg>
    </div>

    <div class="splash-title">SECURITY 187</div>
    <div class="splash-sub">Control de acceso escolar — CBTIS 187</div>

    <div class="splash-bars">
      <div class="splash-bar"></div>
      <div class="splash-bar"></div>
      <div class="splash-bar"></div>
      <div class="splash-bar"></div>
      <div class="splash-bar"></div>
      <div class="splash-bar"></div>
      <div class="splash-bar"></div>
    </div>

    <div class="splash-progress">
      <div class="splash-progress-bar"></div>
    </div>
  </div>
</div>

<!-- ── LOGIN FORM ─────────────────────────────────────────── -->
<div id="login-wrap">
  <div class="login-card">

    <!-- Logo -->
    <div class="card-logo">
      <div class="card-hex">⬡</div>
      <div class="card-title">SECURITY 187</div>
      <div class="card-sub">CBTIS No. 187 · Sistema de acceso escolar</div>
    </div>

    <div class="divider"></div>

    <!-- Formulario -->
    <div class="form-group">
      <label>Correo institucional</label>
      <div class="input-wrap">
        <i class="ti ti-mail"></i>
        <input type="email" id="email" placeholder="usuario@cbtis187.edu.mx" autocomplete="email">
      </div>
    </div>

    <div class="form-group">
      <label>Contraseña</label>
      <div class="input-wrap">
        <i class="ti ti-lock"></i>
        <input type="password" id="password" placeholder="••••••••" autocomplete="current-password">
        <button type="button" class="toggle-pass" id="toggle-pass" tabindex="-1">
          <i class="ti ti-eye-off" id="eye-icon"></i>
        </button>
      </div>
    </div>

    <div class="error-msg" id="error-msg"></div>

    <button class="btn-login" id="btn-login" onclick="doLogin()">
      <span class="btn-text">Iniciar sesión</span>
      <div class="btn-spinner"></div>
    </button>

    <div class="login-footer">
      <span>v<?php echo SECURITY_VERSION; ?> &nbsp;·&nbsp; Todos los accesos son registrados</span>
    </div>
  </div>
</div>

<script src="assets/js/login.js?v=<?php echo @filemtime(__DIR__ . '/assets/js/login.js'); ?>"></script>
</body>
</html>
