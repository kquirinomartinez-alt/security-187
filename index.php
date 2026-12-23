<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/ajustes.php';
require_once __DIR__ . '/includes/version.php';
require_login();  // Redirige a login.php si no hay sesión

$usuario   = usuario_sesion();
$rol       = $usuario['rol'];
$es_admin  = in_array($rol, ['admin','directivo']);
$solo_view = ($rol === 'empleado');
$es_superadmin = ($rol === 'admin');   // solo "admin" ve y gestiona Usuarios de sistema

// Foto del usuario en sesión (columna opcional: si aún no existe, simplemente no hay foto)
$foto_usuario = null;
try {
    $fq = db()->prepare('SELECT foto FROM usuarios_sistema WHERE id_usuario = ?');
    $fq->execute([(int)($usuario['id'] ?? 0)]);
    $foto_usuario = $fq->fetchColumn() ?: null;
} catch (Throwable $e) { /* la columna foto todavía no existe */ }

// Ajustes del usuario (idioma, tema, zona horaria, formatos)
$ajustes   = ajustes_usuario((int)($usuario['id'] ?? 0));
// 'auto' lo resuelve el script del <head> según el sistema operativo
$tema_attr = $ajustes['tema'] === 'claro' ? 'light' : 'dark';

// Recuerda el tema en este navegador para que la pantalla de login (aún sin usuario) lo use
setcookie('security_tema', $ajustes['tema'], ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);

// Evita que el navegador use CSS/JS viejos: el número cambia cada vez que se edita el archivo
function asset(string $ruta): string {
    return $ruta . '?v=' . (@filemtime(__DIR__ . '/' . $ruta) ?: time());
}

// Serializar permisos para pasarlos al JS
$permisos_js = json_encode([
    'rol'       => $rol,
    'esAdmin'   => $es_admin,
    'soloView'  => $solo_view,
    'esSuperAdmin' => $es_superadmin,
    'idUsuario' => (int)($usuario['id'] ?? 0),
    'modulos'   => $es_admin
        ? array_merge(['dashboard','scanner','salida_masiva','alumnos','registros','tutores','tutores_academicos','semestres','sms'],
                      $es_superadmin ? ['usuarios'] : [], ['ajustes'])
        : ['dashboard','scanner','alumnos','ajustes'],
]);
?>
<!DOCTYPE html>
<html lang="<?php echo $ajustes['idioma']; ?>" data-theme="<?php echo $tema_attr; ?>" data-pref="<?php echo $ajustes['tema']; ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SECURITY — CBTIS No. 187</title>
<link rel="icon" href="PROTOTIPO.ico?v=2" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="icon-192.png">
<link rel="apple-touch-icon" href="apple-touch-icon.png">
<script>
  // Cierre de sesión al cerrar la ventana: login.js deja una marca en sessionStorage, que el
  // navegador borra al cerrar la pestaña/ventana. Si falta (ventana nueva, navegador reabierto
  // o pestañas restauradas), se cierra la sesión del servidor y se manda al login.
  (function(){
    var ok = false;
    try { ok = sessionStorage.getItem('security_sesion_ventana') === '1'; } catch (e) {}
    if (!ok) {
      document.documentElement.style.display = 'none';   // evita ver el panel un instante
      // Logout real es por POST (ver auth_handler.php); un GET aquí ya no cerraría la sesión.
      fetch('auth_handler.php', { method: 'POST', body: new URLSearchParams({ action: 'logout' }) })
        .finally(() => location.replace('login.php'));
    }
  })();
</script>
<script>
  // Tema "automático": sigue al sistema operativo (se ejecuta antes de pintar para evitar parpadeo)
  (function(){
    var d = document.documentElement;
    if (d.dataset.pref === 'auto')
      d.dataset.theme = matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
  })();
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Space+Mono:wght@400;700&family=DM+Sans:wght@300;400;500;600&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.7.0/dist/tabler-icons.min.css">
<link rel="stylesheet" href="<?php echo asset('assets/css/styles.css'); ?>">
</head>
<body>

<!-- ── Sidebar ─────────────────────────────────────────────── -->
<nav id="sidebar">
  <div class="logo">
    <div class="logo-title">⬡ SECURITY 187</div>
    <div class="logo-sub">CBTIS No. 187 · v<?php echo SECURITY_VERSION; ?></div>
  </div>
  <div class="nav">
    <div class="nav-section" data-i18n="nav_principal">Principal</div>
    <div class="nav-item active" data-page="dashboard">
      <i class="ti ti-layout-dashboard"></i> <span data-i18n="nav_dashboard">Dashboard</span>
    </div>
    <div class="nav-item" data-page="scanner">
      <i class="ti ti-scan"></i> <span data-i18n="nav_scanner">Escanear</span>
    </div>
    <?php if($es_admin): ?>
    <div class="nav-item" data-page="salida_masiva">
      <i class="ti ti-door-exit"></i> <span data-i18n="nav_salida_masiva">Salida masiva</span>
    </div>
    <?php endif; ?>
    <div class="nav-section" data-i18n="nav_gestion">Gestión</div>
    <div class="nav-item" data-page="alumnos">
      <i class="ti ti-users"></i> <span data-i18n="nav_alumnos">Alumnos</span>
      <?php if($solo_view): ?><span style="margin-left:auto;font-size:.6rem;color:var(--text3);background:var(--fill2);padding:1px 5px;border-radius:4px" data-i18n="nav_ver">VER</span><?php endif; ?>
    </div>
    <?php if($es_admin): ?>
    <div class="nav-item" data-page="registros">
      <i class="ti ti-clipboard-list"></i> <span data-i18n="nav_registros">Registros</span>
    </div>
    <div class="nav-item" data-page="tutores">
      <i class="ti ti-id-badge"></i> <span data-i18n="nav_tutores">Tutores</span>
    </div>
    <div class="nav-item" data-page="tutores_academicos">
      <i class="ti ti-school"></i> <span data-i18n="nav_tutores_academicos">Tutores Académicos</span>
    </div>
    <div class="nav-item" data-page="semestres">
      <i class="ti ti-calendar-stats"></i> <span data-i18n="nav_semestres">Gestión de semestres</span>
    </div>
    <?php if($es_superadmin): ?>
    <div class="nav-item" data-page="usuarios">
      <i class="ti ti-shield-lock"></i> <span data-i18n="nav_usuarios">Usuarios de sistema</span>
    </div>
    <?php endif; ?>
    <div class="nav-section" data-i18n="nav_comunicacion">Comunicación</div>
    <div class="nav-item" data-page="sms">
      <i class="ti ti-message-2"></i> <span data-i18n="nav_sms">SMS</span>
    </div>
    <?php endif; ?>
    <div class="nav-section" data-i18n="nav_sistema">Sistema</div>
    <div class="nav-item" data-page="ajustes">
      <i class="ti ti-settings"></i> <span data-i18n="nav_ajustes">Ajustes</span>
    </div>
  </div>
  <div class="sidebar-footer">
    <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.5rem;padding:.45rem .5rem;background:var(--hover);border-radius:8px;border:1px solid var(--border)">
      <div id="sidebar-avatar" style="width:28px;height:28px;border-radius:50%;background:var(--accent);display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700;flex-shrink:0;color:#fff;overflow:hidden">
        <?php if ($foto_usuario): ?>
          <img src="<?php echo htmlspecialchars($foto_usuario); ?>" alt="" style="width:100%;height:100%;object-fit:cover">
        <?php else: ?>
          <?php echo htmlspecialchars(mb_strtoupper(mb_substr($usuario['nombre'],0,1))); ?>
        <?php endif; ?>
      </div>
      <div style="overflow:hidden;flex:1;min-width:0">
        <div style="font-size:.72rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--text)"><?php echo htmlspecialchars($usuario['nombre']); ?></div>
        <div style="font-size:.62rem;color:var(--text3)" data-i18n="rol_<?php echo htmlspecialchars($rol); ?>"><?php echo ucfirst($rol); ?></div>
      </div>
    </div>
    <span class="online-dot"></span><span style="font-size:.7rem" data-i18n="sistema_activo"> Sistema activo</span>
    <div style="margin-top:3px;font-size:.63rem;color:var(--text3)">
      <span id="sidebar-date"><?php echo date('d/m/Y H:i'); ?></span>
    </div>
    <button onclick="cerrarSesion()"
      style="margin-top:.55rem;width:100%;background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);color:var(--danger-text);border-radius:7px;padding:.35rem;font-size:.72rem;cursor:pointer;font-family:var(--sans);transition:background .15s;display:flex;align-items:center;justify-content:center;gap:.3rem"
      onmouseover="this.style.background='rgba(239,68,68,.18)'"
      onmouseout="this.style.background='rgba(239,68,68,.08)'">
      <i class="ti ti-logout" style="font-size:.85rem"></i> <span data-i18n="cerrar_sesion">Cerrar sesión</span>
    </button>
  </div>
</nav>

<!-- ── Main ────────────────────────────────────────────────── -->
<div id="main">
  <div class="topbar">
    <div class="page-title" id="topbar-title">Dashboard</div>
    <div class="topbar-right">
      <span id="topbar-date" style="font-size:.75rem;color:var(--text3)"></span>
      <button class="btn btn-primary btn-sm" id="topbar-action" style="display:none"></button>
    </div>
  </div>

  <div id="content"><!-- páginas se inyectan aquí --></div>
</div>

<!-- ── Toast container ─────────────────────────────────────── -->
<div id="toast-container"></div>

<!-- ── Modal Alumno ─────────────────────────────────────────── -->
<div class="modal-overlay" id="modal-alumno">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title" id="modal-alumno-title">Nuevo alumno</span>
      <button class="close-btn" onclick="closeModal('modal-alumno')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="f-id">

      <!-- Foto -->
      <div style="display:flex;align-items:flex-start;gap:1.5rem;margin-bottom:1.25rem">
        <div>
          <div class="foto-preview" id="foto-preview" onclick="document.getElementById('f-foto-file').click()">
            <i class="ti ti-user-plus foto-placeholder"></i>
          </div>
          <input type="file" id="f-foto-file" accept="image/*" style="display:none">
          <div style="font-size:.68rem;color:var(--text3);margin-top:.4rem;text-align:center">Foto</div>
        </div>
        <div style="flex:1;min-width:0">
          <div class="form-grid">
            <div class="form-group">
              <label>Nombre(s) *</label>
              <input id="f-nombre" placeholder="ANA SOFÍA">
            </div>
            <div class="form-group">
              <label>Apellido paterno *</label>
              <input id="f-ap-paterno" placeholder="SALAZAR">
            </div>
            <div class="form-group">
              <label>Apellido materno *</label>
              <input id="f-ap-materno" placeholder="MEDINA">
            </div>
            <div class="form-group">
              <label>Número de control *</label>
              <input id="f-num-control" placeholder="24000000000000">
            </div>
          </div>
        </div>
      </div>

      <div class="form-grid-3">
        <div class="form-group">
          <label>Código de barras *</label>
          <input id="f-codigo" placeholder="24000000000000">
        </div>
        <div class="form-group">
          <label>Grupo *</label>
          <input id="f-grupo" placeholder="AV" autocomplete="off" list="f-grupo-lista"
            oninput="sincronizarTurno(); revisarGrupoEspecialidad(false)" onchange="revisarGrupoEspecialidad()">
          <datalist id="f-grupo-lista"></datalist>
        </div>
        <div class="form-group">
          <label>Semestre *</label>
          <select id="f-semestre"><!-- se llena desde Gestión de semestres --></select>
          <small id="f-semestre-hint" class="turno-hint"></small>
        </div>
        <div class="form-group">
          <label>Especialidad *</label>
          <select id="f-especialidad" onchange="sincronizarSemestreCB(true); revisarGrupoEspecialidad()">
            <option value="">Cargando…</option>
          </select>
        </div>
        <div class="form-group">
          <label>Turno</label>
          <select id="f-turno">
            <option value="Matutino">Matutino</option>
            <option value="Vespertino">Vespertino</option>
          </select>
          <small id="f-turno-hint" class="turno-hint"></small>
        </div>
        <div class="form-group">
          <label>Tutor/Padre de familia</label>
          <select id="f-tutor">
            <option value="">— Sin tutor —</option>
          </select>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn" onclick="closeModal('modal-alumno')">Cancelar</button>
      <button class="btn btn-primary" onclick="guardarAlumno()">
        <i class="ti ti-device-floppy"></i> Guardar
      </button>
    </div>
  </div>
</div>

<!-- ── Modal Tutor ──────────────────────────────────────────── -->
<div class="modal-overlay" id="modal-tutor">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <span class="modal-title">Datos del tutor</span>
      <button class="close-btn" onclick="closeModal('modal-tutor')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="t-id">
      <div class="form-grid">
        <div class="form-group">
          <label>Nombre(s) *</label>
          <input id="t-nombre" placeholder="MARÍA GUADALUPE" oninput="aMayusculas(this)" autocapitalize="characters">
        </div>
        <div class="form-group">
          <label>Apellido paterno *</label>
          <input id="t-ap" placeholder="MARTÍNEZ" oninput="aMayusculas(this)" autocapitalize="characters">
        </div>
        <div class="form-group">
          <label>Apellido materno</label>
          <input id="t-am" placeholder="LÓPEZ" oninput="aMayusculas(this)" autocapitalize="characters">
        </div>
        <div class="form-group">
          <label>Teléfono (10 dígitos) *</label>
          <input id="t-tel" placeholder="4441234567" maxlength="10">
        </div>
        <div class="form-group">
          <label>Email</label>
          <input id="t-email" type="email" placeholder="tutor@email.com">
        </div>
        <div class="form-group">
          <label>Parentesco</label>
          <select id="t-parentesco">
            <option>Padre</option><option>Madre</option>
            <option>Tutor</option><option>Otro</option>
          </select>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn" onclick="closeModal('modal-tutor')">Cancelar</button>
      <button class="btn btn-primary" onclick="guardarTutor()">
        <i class="ti ti-device-floppy"></i> Guardar
      </button>
    </div>
  </div>
</div>

<?php if($es_admin): ?>
<!-- ── Modal Tutor académico ────────────────────────────────── -->
<div class="modal-overlay" id="modal-tutor-acad">
  <div class="modal" style="max-width:560px">
    <div class="modal-header">
      <span class="modal-title" id="modal-tutor-acad-title">Nuevo tutor académico</span>
      <button class="close-btn" onclick="closeModal('modal-tutor-acad')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="ta-id">
      <div class="form-grid">
        <div class="form-group"><label>Nombre(s) *</label><input id="ta-nombre" autocomplete="off"></div>
        <div class="form-group"><label>Apellido paterno *</label><input id="ta-ap" autocomplete="off"></div>
        <div class="form-group"><label>Apellido materno</label><input id="ta-am" autocomplete="off"></div>
        <div class="form-group"><label>Teléfono</label><input id="ta-tel" placeholder="10 dígitos" autocomplete="off"></div>
        <div class="form-group" style="grid-column:1/-1"><label>Correo electrónico</label><input id="ta-email" type="email" autocomplete="off"></div>
        <div class="form-group"><label>Estado</label>
          <select id="ta-activo"><option value="1">Activo</option><option value="0">Inactivo</option></select></div>
      </div>
      <div style="margin-top:1rem">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
          <label style="margin:0">Grupos a su cargo</label>
          <button type="button" class="btn btn-sm" onclick="agregarFilaGrupoTA()"><i class="ti ti-plus"></i> Agregar grupo</button>
        </div>
        <div style="display:grid;grid-template-columns:1fr 88px 88px 34px;gap:.5rem;font-size:.68rem;color:var(--text3);text-transform:uppercase;margin-bottom:.3rem">
          <span>Especialidad</span><span>Semestre</span><span>Grupo</span><span></span>
        </div>
        <div id="ta-grupos"></div>
        <div id="ta-grupos-vacio" style="font-size:.78rem;color:var(--text3)">Sin grupos asignados. Puedes agregarlos ahora o después.</div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn" onclick="closeModal('modal-tutor-acad')">Cancelar</button>
      <button class="btn btn-primary" onclick="guardarTutorAcad()"><i class="ti ti-device-floppy"></i> Guardar</button>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if($es_admin): ?>
<!-- ── Modal Exportar alumnos ───────────────────────────────── -->
<div class="modal-overlay" id="modal-exportar">
  <div class="modal" style="max-width:760px">
    <div class="modal-header">
      <span class="modal-title"><i class="ti ti-file-export"></i> Exportar alumnos</span>
      <button class="close-btn" onclick="closeModal('modal-exportar')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <div class="form-grid">
        <div class="form-group">
          <label>Semestre</label>
          <select id="exp-sem" onchange="vistaExportar()"><option value="0">Todos los semestres</option></select>
        </div>
        <div class="form-group">
          <label>Especialidad</label>
          <select id="exp-esp" onchange="vistaExportar()"><option value="0">Todas las especialidades</option></select>
        </div>
        <div class="form-group">
          <label>Grupo</label>
          <input id="exp-grupo" placeholder="Todos (o escribe AV, AM, BM…)" maxlength="6" autocomplete="off"
                 list="f-grupo-lista" oninput="vistaExportarPronto()">
        </div>
        <div class="form-group">
          <label>Alumnos</label>
          <select id="exp-estado" onchange="vistaExportar()">
            <option value="todos">Inscritos y dados de baja (egresados)</option>
            <option value="activos">Solo inscritos</option>
            <option value="baja">Solo dados de baja (egresados)</option>
          </select>
        </div>
      </div>
      <div class="form-group" style="margin-top:1rem">
        <label>Formato del archivo</label>
        <div class="exp-formatos" role="radiogroup">
          <label class="exp-formato"><input type="radio" name="exp-formato" value="xlsx" checked>
            <i class="ti ti-file-spreadsheet"></i><span><b>Excel</b><small>.xlsx · para abrir y revisar</small></span></label>
          <label class="exp-formato"><input type="radio" name="exp-formato" value="csv">
            <i class="ti ti-file-type-csv"></i><span><b>CSV</b><small>se puede volver a importar</small></span></label>
          <label class="exp-formato"><input type="radio" name="exp-formato" value="json">
            <i class="ti ti-braces"></i><span><b>JSON</b><small>respaldo de datos</small></span></label>
        </div>
      </div>
      <div style="font-size:.72rem;color:var(--text3);margin-top:.6rem;line-height:1.5">
        Ejemplos: <b>Semestre 6 + Programación + AV</b> = el grupo 6AV de Programación ·
        <b>Semestre 6</b> con todo lo demás en "Todos" = toda la generación de sexto.
        El archivo incluye teléfonos de los tutores: guárdalo en un lugar seguro.
      </div>
      <div id="exp-vista" style="margin-top:1rem"></div>
    </div>
    <div class="modal-footer">
      <button class="btn" onclick="closeModal('modal-exportar')">Cerrar</button>
      <button class="btn btn-primary" id="exp-btn" onclick="descargarExportacion()" disabled>
        <i class="ti ti-download"></i> Descargar
      </button>
    </div>
  </div>
</div>

<!-- ── Modal Importar alumnos ───────────────────────────────── -->
<div class="modal-overlay" id="modal-importar">
  <div class="modal" style="max-width:760px">
    <div class="modal-header">
      <span class="modal-title"><i class="ti ti-file-import"></i> Importar alumnos</span>
      <button class="close-btn" onclick="closeModal('modal-importar')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <div class="form-grid">
        <div class="form-group">
          <label>Especialidad donde se cargarán *</label>
          <select id="imp-esp"><option value="">— Elige la especialidad —</option></select>
        </div>
        <div class="form-group">
          <label>Archivo (Excel o CSV) *</label>
          <input type="file" id="imp-archivo" accept=".xlsx,.xls,.csv" onchange="leerArchivoImportar(this.files[0])">
        </div>
        <div class="form-group">
          <label>Semestre (si el archivo no lo trae)</label>
          <select id="imp-sem"><option value="">— Del archivo —</option></select>
        </div>
        <div class="form-group">
          <label>Grupo (si el archivo no lo trae)</label>
          <input id="imp-grupo" placeholder="Ej. AV" maxlength="6" autocomplete="off">
        </div>
      </div>
      <label style="display:flex;align-items:center;gap:.45rem;font-size:.8rem;color:var(--text2);margin-top:.75rem;cursor:pointer">
        <input type="checkbox" id="imp-actualizar">
        Si un número de control ya existe, actualizar sus datos (si no, se omite)
      </label>
      <div style="font-size:.72rem;color:var(--text3);margin-top:.6rem;line-height:1.5">
        Columnas que se reconocen por su encabezado: <b>Nombre</b>, <b>Apellido paterno</b>, <b>Apellido materno</b>
        (o una sola columna <b>Nombre completo</b> como "APELLIDO APELLIDO NOMBRES"), <b>Número de control</b>,
        Código de barras, Grupo, Semestre y Turno.
        <a href="#" onclick="descargarPlantillaImportar();return false" style="color:var(--accent)">Descargar plantilla</a>
      </div>
      <div id="imp-vista" style="margin-top:1rem"></div>
    </div>
    <div class="modal-footer">
      <button class="btn" onclick="closeModal('modal-importar')">Cerrar</button>
      <button class="btn btn-primary" id="imp-btn" onclick="ejecutarImportacion()" disabled>
        <i class="ti ti-upload"></i> Importar
      </button>
    </div>
  </div>
</div>

<!-- ── Modal Semestre ───────────────────────────────────────── -->
<div class="modal-overlay" id="modal-semestre">
  <div class="modal" style="max-width:420px">
    <div class="modal-header">
      <span class="modal-title" id="modal-semestre-title">Nuevo semestre</span>
      <button class="close-btn" onclick="closeModal('modal-semestre')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="sem-nuevo">
      <div class="form-grid">
        <div class="form-group">
          <label>Número *</label>
          <input id="sem-numero" type="number" min="1" max="12" step="1">
        </div>
        <div class="form-group">
          <label>Estado</label>
          <select id="sem-activo"><option value="1">Activo</option><option value="0">Inactivo</option></select>
        </div>
        <div class="form-group" style="grid-column:1/-1">
          <label>Nombre</label>
          <input id="sem-nombre" maxlength="40" placeholder="Ej. Séptimo semestre (vacío = automático)" autocomplete="off">
          <div style="font-size:.7rem;color:var(--text3);margin-top:.3rem">Un semestre inactivo ya no se ofrece al registrar alumnos, pero se conserva para buscar.</div>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn" onclick="closeModal('modal-semestre')">Cancelar</button>
      <button class="btn btn-primary" onclick="guardarSemestre()"><i class="ti ti-device-floppy"></i> Guardar</button>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if($es_superadmin): ?>
<!-- ── Modal Usuario de sistema ─────────────────────────────── -->
<div class="modal-overlay" id="modal-usuario">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <span class="modal-title" id="modal-usuario-title">Nuevo usuario</span>
      <button class="close-btn" onclick="closeModal('modal-usuario')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="u-id">

      <!-- Foto (clic en el recuadro para elegirla, igual que en Alumnos) -->
      <div style="display:flex;flex-direction:column;align-items:center;margin-bottom:1.1rem">
        <div class="foto-preview" id="u-foto-preview" onclick="document.getElementById('u-foto-file').click()" title="Clic para agregar o cambiar la foto">
          <i class="ti ti-user-plus foto-placeholder"></i>
        </div>
        <input type="file" id="u-foto-file" accept="xampp\htdocs\PROTOTIPO\SECURITY\imagenes" style="display:none">
        <div style="font-size:.68rem;color:var(--text3);margin-top:.4rem;text-align:center">Foto</div>
      </div>

      <div class="form-grid">
        <div class="form-group" style="grid-column:1/-1">
          <label>Nombre completo *</label>
          <input id="u-nombre" placeholder="Nombre y apellidos" autocomplete="off">
        </div>
        <div class="form-group" style="grid-column:1/-1">
          <label>Correo electrónico *</label>
          <input id="u-email" type="email" placeholder="usuario@cbtis187.edu.mx" autocomplete="off">
        </div>
        <div class="form-group">
          <label>Rol *</label>
          <select id="u-rol">
            <option value="empleado">Empleado</option>
            <option value="directivo">Directivo</option>
            <option value="admin">Administrador</option>
          </select>
        </div>
        <div class="form-group">
          <label>Estado</label>
          <select id="u-activo">
            <option value="1">Activo</option>
            <option value="0">Desactivado</option>
          </select>
        </div>
        <div class="form-group" style="grid-column:1/-1">
          <label id="u-pass-label">Contraseña *</label>
          <input id="u-pass" type="password" placeholder="Mínimo 8 caracteres" autocomplete="new-password">
          <div id="u-pass-hint" style="font-size:.7rem;color:var(--text3);margin-top:.3rem"></div>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn" onclick="closeModal('modal-usuario')">Cancelar</button>
      <button class="btn btn-primary" onclick="guardarUsuario()">
        <i class="ti ti-device-floppy"></i> Guardar
      </button>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- ── Modal SMS ─────────────────────────────────────────────── -->
<div class="modal-overlay" id="modal-sms">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <span class="modal-title">Enviar SMS al tutor</span>
      <button class="close-btn" onclick="closeModal('modal-sms')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="sms-id-alumno">
      <div class="form-group" style="margin-bottom:1rem">
        <label>Alumno</label>
        <div id="sms-alumno-nombre" style="font-weight:600;font-size:.9rem;color:var(--text);padding:.4rem 0"></div>
      </div>
      <div class="form-group" style="margin-bottom:1rem">
        <label>Tipo de mensaje</label>
        <select id="sms-tipo" onchange="actualizarPreviewSMS()">
          <option value="entrada">Entrada a plantel</option>
          <option value="salida">Salida de plantel</option>
          <option value="ausencia">Ausencia</option>
          <option value="alerta">Alerta general</option>
        </select>
      </div>
      <div class="form-group">
        <label>Mensaje personalizado</label>
        <textarea id="sms-mensaje" rows="3" oninput="document.getElementById('sms-preview').textContent=this.value" placeholder="El mensaje se genera automáticamente…"></textarea>
        <div class="sms-msg-preview" id="sms-preview">—</div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn" onclick="closeModal('modal-sms')">Cancelar</button>
      <button class="btn btn-success" onclick="enviarSMS()">
        <i class="ti ti-send"></i> Enviar SMS
      </button>
    </div>
  </div>
</div>

<!-- ── Modal SMS escrito a mano (tutores y tutores académicos) ── -->
<div class="modal-overlay" id="modal-sms-directo">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <span class="modal-title" id="smsd-titulo">Enviar SMS</span>
      <button class="close-btn" onclick="closeModal('modal-sms-directo')"><i class="ti ti-x"></i></button>
    </div>
    <div class="modal-body">
      <div class="form-group" style="margin-bottom:1rem">
        <label>Para</label>
        <div id="smsd-para" style="font-weight:600;font-size:.9rem;color:var(--text);padding:.4rem 0 0"></div>
        <div id="smsd-tel" style="font-family:var(--mono);font-size:.78rem;color:var(--text3)"></div>
      </div>
      <div class="form-group">
        <label>Mensaje</label>
        <textarea id="smsd-mensaje" rows="4" maxlength="459" oninput="contarSmsDirecto()"></textarea>
        <div style="display:flex;justify-content:space-between;font-size:.72rem;color:var(--text3);margin-top:.3rem">
          <span>Sale desde la SIM de la Raspberry. Los acentos se quitan al enviar.</span>
          <span id="smsd-cuenta">0 / 459</span>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn" onclick="closeModal('modal-sms-directo')">Cancelar</button>
      <button class="btn btn-success" id="smsd-enviar" onclick="enviarSmsDirecto()">
        <i class="ti ti-send"></i> Enviar SMS
      </button>
    </div>
  </div>
</div>

<script>
  // Ajustes del usuario inyectados desde PHP (idioma, tema, zona horaria, formatos)
  const AJUSTES_INICIALES = <?php echo json_encode($ajustes, JSON_UNESCAPED_UNICODE); ?>;
  // Permisos de sesión inyectados desde PHP (dependen del usuario logueado)
  const PERMISOS = <?php echo $permisos_js; ?>;
  const ES_ADMIN  = PERMISOS.esAdmin;
  const SOLO_VIEW = PERMISOS.soloView;
</script>
<script src="<?php echo asset('assets/js/i18n.js'); ?>"></script>
<?php if ($es_superadmin): ?>
<script src="<?php echo asset('assets/js/actualizaciones.js'); ?>"></script>
<?php endif; ?>
<script src="<?php echo asset('assets/js/app.js'); ?>"></script>
</body>
</html>
