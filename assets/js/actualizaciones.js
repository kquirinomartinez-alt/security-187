// ================================================================
// SECURITY — Ajustes → Actualizaciones (solo administrador)
// app.js llama a montarActualizaciones() al pintar Ajustes.
// ================================================================
Object.assign(I18N.es, {
  act_titulo: 'Actualizaciones', act_desc: 'Busca e instala versiones nuevas de SECURITY publicadas por el equipo.',
  act_instalada: 'Versión instalada', act_buscar: 'Buscar actualizaciones', act_buscando: 'Buscando…',
  act_revisado: 'Última revisión: {f}', act_al_dia: 'Tienes la versión más reciente.', act_ninguna: 'Todavía no hay versiones publicadas.',
  act_nueva: 'Versión {v} disponible', act_sin_notas: 'Esta versión no trae notas.', act_boton: 'Actualizar a la {v}',
  act_modificados: 'Estos archivos se cambiaron a mano en este equipo. Se reemplazarán; tus cambios quedan en el respaldo:',
  act_conf_t: 'Actualizar a la versión {v}', act_conf_1: 'Se guarda un respaldo de los archivos y de la base de datos.',
  act_conf_2: 'Mientras se instala, no se podrá escanear ni entrar al sistema en ningún equipo.',
  act_conf_3: 'Si algo falla, se regresa solo a la versión {a}.',
  act_conf_n: 'Hazlo cuando no estén entrando ni saliendo alumnos.', act_cancelar: 'Cancelar', act_ok: 'Actualizar',
  act_p_buscando: 'Revisando la versión publicada…', act_p_descargando: 'Descargando…', act_p_comprobando: 'Comprobando el archivo…',
  act_p_respaldando: 'Guardando respaldo…', act_p_instalando: 'Instalando…', act_p_base: 'Actualizando la base de datos…',
  act_p_probando: 'Probando que todo abra…', act_p_listo: 'Listo', act_p_error: 'No se instaló', act_no_cierres: 'No apagues la computadora.',
  act_lista: 'SECURITY se actualizó a la versión {v}.', act_recargar: 'Abrir la versión nueva', act_regresada: 'Se regresó a la versión {v}.',
  act_regresar: 'Regresar a la versión {v}', act_reg_t: 'Regresar a la versión {v}',
  act_reg_1: 'Se regresan los archivos de la versión anterior.', act_reg_2: 'Los alumnos, registros y SMS se conservan.', act_reg_ok: 'Regresar',
  act_medias: 'La última actualización se interrumpió. Regresa a la versión anterior y vuelve a intentarlo.',
  act_perdida: 'Se perdió la conexión con el servidor. Espera un minuto y recarga la página para ver en qué versión quedó.',
});
Object.assign(I18N.en, {
  act_titulo: 'Updates', act_desc: 'Find and install new SECURITY versions published by the team.',
  act_instalada: 'Installed version', act_buscar: 'Check for updates', act_buscando: 'Checking…',
  act_revisado: 'Last checked: {f}', act_al_dia: 'You have the latest version.', act_ninguna: 'No versions have been published yet.',
  act_nueva: 'Version {v} available', act_sin_notas: 'This version has no notes.', act_boton: 'Update to {v}',
  act_modificados: 'These files were edited by hand on this computer. They will be replaced; your changes stay in the backup:',
  act_conf_t: 'Update to version {v}', act_conf_1: 'The files and the database are backed up first.',
  act_conf_2: 'While it installs, nobody can scan or use the system on any computer.',
  act_conf_3: 'If something fails, it goes back to version {a} by itself.',
  act_conf_n: 'Do this when students are not coming in or leaving.', act_cancelar: 'Cancel', act_ok: 'Update',
  act_p_buscando: 'Checking the published version…', act_p_descargando: 'Downloading…', act_p_comprobando: 'Verifying the file…',
  act_p_respaldando: 'Saving backup…', act_p_instalando: 'Installing…', act_p_base: 'Updating the database…',
  act_p_probando: 'Testing that everything opens…', act_p_listo: 'Done', act_p_error: 'Not installed', act_no_cierres: 'Do not turn off the computer.',
  act_lista: 'SECURITY was updated to version {v}.', act_recargar: 'Open the new version', act_regresada: 'Went back to version {v}.',
  act_regresar: 'Go back to version {v}', act_reg_t: 'Go back to version {v}',
  act_reg_1: 'The files of the previous version are restored.', act_reg_2: 'Students, records and SMS are kept.', act_reg_ok: 'Go back',
  act_medias: 'The last update was interrupted. Go back to the previous version and try again.',
  act_perdida: 'The connection to the server was lost. Wait a minute and reload the page to see which version is installed.',
});

let _actInstalando = false;
window.addEventListener('beforeunload', e => { if (_actInstalando) e.preventDefault(); });

async function montarActualizaciones(caja) {
  if (!PERMISOS.esSuperAdmin || !caja) return;
  const E = escHtmlSafe;
  const fecha = v => new Date(v).toLocaleString(LOCALES[LANG], { dateStyle: 'medium', timeStyle: 'short' });
  const vivo = () => document.body.contains(caja);
  let estado = null;

  caja.innerHTML = `
    <div class="card-header">
      <span class="card-title"><i class="ti ti-refresh"></i> ${t('act_titulo')}</span>
      <span class="scope-badge scope-sistema"><i class="ti ti-building"></i> ${t('aj_alcance_sistema')}</span>
    </div>
    <p class="ajuste-desc">${t('act_desc')}</p>
    <div class="act-fila">
      <div><span class="act-suave">${t('act_instalada')}</span><strong class="act-version" id="act-version">…</strong></div>
      <button class="btn" id="act-buscar"><i class="ti ti-refresh"></i> <span>${t('act_buscar')}</span></button>
    </div>
    <div id="act-aviso" role="status"></div>
    <div id="act-anterior"></div>`;
  const $ = id => caja.querySelector('#' + id);
  const aviso = (tipo, texto) => { $('act-aviso').innerHTML = `<p class="act-msg ${tipo}">${E(texto)}</p>`; };

  const cargarEstado = async () => {
    estado = await apiGet('act_estado');
    if (!vivo()) return;
    if (estado.error) { aviso('mal', estado.error); return; }
    $('act-version').textContent = estado.version;
    $('act-anterior').innerHTML = estado.anterior
      ? `<button class="act-enlace" id="act-regresar">${E(t('act_regresar', { v: estado.anterior.version }))}</button>` : '';
    $('act-regresar')?.addEventListener('click', confirmarRegreso);
    if (estado.interrumpida) aviso('mal', t('act_medias'));
  };

  const buscar = async automatico => {
    const b = $('act-buscar');
    b.disabled = true; b.querySelector('span').textContent = t('act_buscando');
    let r;
    try { r = await apiGet('act_buscar', automatico ? { auto: 1 } : {}, { automatico }); }
    catch (e) { r = { error: e.message }; }
    if (!vivo()) return;
    b.disabled = false; b.querySelector('span').textContent = t('act_buscar');
    if (r.error) { if (!automatico) aviso('mal', r.error); return; }   // la revisión automática no molesta si no hay internet
    const revisado = `<span class="act-suave">${E(t('act_revisado', { f: fecha(r.hora * 1000) }))}</span>`;
    if (!r.hay_nueva) {
      $('act-aviso').innerHTML = `<p class="act-msg">${t(r.publicada ? 'act_al_dia' : 'act_ninguna')} ${revisado}</p>`;
      return;
    }
    const p = r.publicada;
    // Las notas se muestran como texto: nada de lo escrito en GitHub se interpreta como HTML
    $('act-aviso').innerHTML = `
      <div class="act-nueva">
        <h4>${E(t('act_nueva', { v: p.version }))}</h4>
        <span class="act-suave">${E(fecha(p.fecha))} · ${(p.tamano / 1048576).toFixed(1)} MB</span>
        <div class="act-notas">${E(p.notas.replace(/^#+\s*/gm, '').replace(/^\s*[-*]\s+/gm, '• ').trim() || t('act_sin_notas'))}</div>
        ${r.modificados.length ? `<div class="act-msg ojo">${t('act_modificados')}<br><code>${r.modificados.map(E).join('<br>')}</code></div>` : ''}
        <button class="btn btn-primary" id="act-instalar"><i class="ti ti-download"></i> ${E(t('act_boton', { v: p.version }))}</button>
      </div>`;
    $('act-instalar').addEventListener('click', () => confirmarInstalar(p.version));
  };

  // Ventana de confirmación con el mismo aspecto que las demás
  const confirmar = (titulo, puntos, nota, boton, alAceptar) => {
    const m = document.createElement('div');
    m.className = 'modal-overlay open';
    m.innerHTML = `<div class="modal" style="max-width:480px" role="dialog" aria-modal="true" aria-label="${E(titulo)}">
      <div class="modal-header"><span class="modal-title">${E(titulo)}</span></div>
      <div class="modal-body"><ul class="act-puntos">${puntos.map(p => `<li>${E(p)}</li>`).join('')}</ul>${nota ? `<p class="act-msg ojo">${E(nota)}</p>` : ''}</div>
      <div class="modal-footer"><button class="btn" data-no>${t('act_cancelar')}</button><button class="btn btn-primary" data-si>${E(boton)}</button></div></div>`;
    m.addEventListener('click', e => {
      if (e.target === m || e.target.closest('[data-no]')) m.remove();
      else if (e.target.closest('[data-si]')) { m.remove(); alAceptar(); }
    });
    m.addEventListener('keydown', e => { if (e.key === 'Escape') m.remove(); });
    document.body.appendChild(m);
    m.querySelector('[data-no]').focus();
  };

  const confirmarInstalar = v => confirmar(t('act_conf_t', { v }),
    [t('act_conf_1'), t('act_conf_2'), t('act_conf_3', { a: estado.version })], t('act_conf_n'), t('act_ok'), () => instalar(v));

  const confirmarRegreso = () => confirmar(t('act_reg_t', { v: estado.anterior.version }), [t('act_reg_1'), t('act_reg_2')], '', t('act_reg_ok'), async () => {
    let r;
    try { r = await apiPost('act_regresar', {}); } catch (e) { r = { error: e.message }; }
    if (r.ok) terminado(t('act_regresada', { v: r.version })); else aviso('mal', r.error);
  });

  const terminado = texto => {
    $('act-anterior').innerHTML = '';
    $('act-buscar').disabled = true;
    $('act-aviso').innerHTML = `<div class="act-nueva"><h4>${E(texto)}</h4>
      <button class="btn btn-primary" id="act-recargar">${t('act_recargar')}</button></div>`;
    $('act-recargar').addEventListener('click', () => location.reload());
  };

  const instalar = async v => {
    _actInstalando = true;
    // Pantalla completa: mientras se instala no se debe usar nada más
    const capa = document.createElement('div');
    capa.className = 'modal-overlay open';
    capa.innerHTML = `<div class="modal act-progreso" role="alertdialog" aria-modal="true"><strong id="act-paso">${t('act_p_buscando')}</strong>
      <div class="act-barra"><i style="width:3%"></i></div><span class="act-suave">${t('act_no_cierres')}</span></div>`;
    document.body.appendChild(capa);
    const inicio = Date.now() / 1000 - 5;
    const reloj = setInterval(async () => {
      marcarActividad();   // que la sesión no se cierre por inactividad a media instalación
      try {
        const p = await apiGet('act_progreso', {}, { automatico: true });
        if (!p.paso || p.hora < inicio) return;      // todavía es el de la vez anterior
        capa.querySelector('#act-paso').textContent = t('act_p_' + p.paso);
        capa.querySelector('.act-barra i').style.width = p.pct + '%';
      } catch (e) { /* mientras se cambian los archivos puede fallar una consulta */ }
    }, 700);
    let r;
    try { r = await apiPost('act_instalar', { version: v }); }
    catch (e) { r = { error: t('act_perdida') }; }
    clearInterval(reloj);
    capa.remove();
    _actInstalando = false;
    if (r.ok) terminado(t('act_lista', { v: r.version }));
    else aviso('mal', r.error || t('act_perdida'));
  };

  $('act-buscar').addEventListener('click', () => buscar(false));
  try { await cargarEstado(); if (vivo() && !estado.error && !estado.interrumpida) buscar(true); }
  catch (e) { if (vivo()) aviso('mal', e.message); }
}
