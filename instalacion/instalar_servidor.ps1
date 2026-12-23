# ============================================================
# SECURITY 187 — Preparar una computadora como servidor
#
# Se usa cuando SECURITY se pasa a otra laptop o computadora (cambio de equipo, otra escuela).
# Deja lista la parte de Windows y conecta la Raspberry con este equipo:
#   1. Revisa XAMPP, MariaDB y la carpeta del sistema
#   2. Importa la base de datos si todavía no existe (con -RespaldoSql)
#   3. Repara las tablas de permisos de MariaDB si están dañadas (pasa seguido en XAMPP)
#   4. Crea o renueva el usuario de SOLO LECTURA del tablero, con una clave nueva al azar
#   5. Firewall: MariaDB (3306) solo acepta a la Raspberry
#   6. Instala el certificado de la Raspberry para que Chrome no diga "No seguro"
#   7. Le dice a la Raspberry la IP de este equipo y la clave nueva (por SSH con llave)
#   8. Prueba todo: gateway de SMS desde PHP y tablero leyendo la base
#
# Cómo usarlo (PowerShell COMO ADMINISTRADOR, desde la carpeta del sistema):
#   powershell -ExecutionPolicy Bypass -File .\instalacion\instalar_servidor.ps1
#   powershell -ExecutionPolicy Bypass -File .\instalacion\instalar_servidor.ps1 -RespaldoSql "D:\cbtis187.sql"
#
# Se puede correr las veces que se quiera: lo que ya está bien lo deja igual.
# Ver instalacion\MIGRACION.md para los pasos completos.
# ============================================================

param(
    [string]$Xampp        = "C:\xampp",
    [string]$IpRaspberry  = "192.168.1.50",
    [string]$UsuarioPi    = "pi",
    [string]$RespaldoSql  = "",
    [switch]$OmitirFirewall,      # si la regla ya se puso a mano o no se tiene administrador
    [switch]$OmitirRaspberry      # si la Raspberry no está conectada todavía
)

$ErrorActionPreference = "Stop"
$Sistema = Split-Path -Parent $PSScriptRoot          # carpeta seguriti
$Mysql   = Join-Path $Xampp "mysql\bin\mysql.exe"
$Php     = Join-Path $Xampp "php\php.exe"
$Config  = Join-Path $Sistema "includes\config.php"
$Cert    = Join-Path $Sistema "includes\raspberry_security187.crt"
$SqlTablero = Join-Path $Sistema "raspberry_tablero\crear_usuario_lectura.sql"
$avisos  = New-Object System.Collections.Generic.List[string]

function Paso($n, $texto) { Write-Host ""; Write-Host "[$n] $texto" -ForegroundColor Cyan }
function Bien($texto)  { Write-Host "    OK  $texto" -ForegroundColor Green }
function Aviso($texto) { Write-Host "    !!  $texto" -ForegroundColor Yellow; $avisos.Add($texto) }
function Alto($texto)  { Write-Host ""; Write-Host "ERROR: $texto" -ForegroundColor Red; exit 1 }

# Ejecuta SQL con el usuario de config.php. La clave va por variable de entorno, no en la línea de comandos.
function Invoke-Sql([string]$sql, [string]$base = "") {
    $env:MYSQL_PWD = $script:DbPass
    try {
        $argumentos = @("-u", $script:DbUser, "-N", "-B")
        if ($base) { $argumentos += $base }
        $salida = $sql | & $Mysql @argumentos 2>&1
        return @{ ok = ($LASTEXITCODE -eq 0); salida = ($salida | Out-String).Trim() }
    } finally { Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue }
}

function Get-ConfigPhp([string]$nombre) {
    $m = Select-String -Path $Config -Pattern "define\('$nombre',\s*'([^']*)'\)" | Select-Object -First 1
    if ($m) { return $m.Matches[0].Groups[1].Value } else { return $null }
}

Write-Host "SECURITY 187 - preparar este equipo como servidor" -ForegroundColor White
Write-Host "Carpeta del sistema: $Sistema"

# ── 1. Revisiones ─────────────────────────────────────────────
Paso 1 "Revisando XAMPP, MariaDB y la carpeta del sistema"
$esAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $esAdmin -and -not $OmitirFirewall) { Alto "Abre PowerShell como administrador (o usa -OmitirFirewall si la regla ya está puesta)." }
foreach ($f in @($Mysql, $Php, $Config, $SqlTablero)) { if (-not (Test-Path $f)) { Alto "No se encontró $f" } }
$script:DbUser = Get-ConfigPhp "DB_USER"
$script:DbPass = Get-ConfigPhp "DB_PASS"
$DbName        = Get-ConfigPhp "DB_NAME"
if (-not $DbUser -or -not $DbName) { Alto "No se pudieron leer DB_USER / DB_NAME de includes\config.php" }
$r = Invoke-Sql "SELECT VERSION();"
if (-not $r.ok) { Alto "MariaDB no responde. Arranca MySQL en el panel de XAMPP y vuelve a correr el script.`n$($r.salida)" }
Bien "MariaDB $($r.salida), base configurada: $DbName"
if (-not (Test-Path $Cert)) { Aviso "Falta includes\raspberry_security187.crt: el panel no podrá mandar SMS (se intenta bajar en el paso 6)." }

# La Raspberry solo acepta llaves SSH registradas. Se revisa ANTES de cambiar nada,
# para no dejar al tablero con una clave vieja si no se puede entrar a la Pi.
if (-not $OmitirRaspberry) {
    $prueba = ssh -o BatchMode=yes -o ConnectTimeout=8 "$UsuarioPi@$IpRaspberry" "echo ok" 2>$null
    if ($prueba -ne "ok") {
        $llave = Join-Path $env:USERPROFILE ".ssh\id_ed25519"
        if (-not (Test-Path "$llave.pub")) {
            New-Item -ItemType Directory -Force (Split-Path $llave) | Out-Null
            ssh-keygen -q -t ed25519 -N '""' -C "servidor-security187" -f $llave
        }
        Write-Host ""
        Write-Host "    No se pudo entrar a la Raspberry ($UsuarioPi@$IpRaspberry) con llave SSH." -ForegroundColor Yellow
        Write-Host "    Si está encendida y en la red, falta registrar la llave de este equipo (MIGRACION.md, 'Llave SSH'):" -ForegroundColor Yellow
        Write-Host ""
        Get-Content "$llave.pub"
        Write-Host ""
        Alto "No se cambió nada. Registra la llave y vuelve a correr el script (o usa -OmitirRaspberry)."
    }
    Bien "Entrada por SSH a la Raspberry"
}

# ── 2. Base de datos ──────────────────────────────────────────
Paso 2 "Base de datos $DbName"
$existe = (Invoke-Sql "SHOW DATABASES LIKE '$DbName';").salida
if ($existe -eq $DbName) {
    $n = (Invoke-Sql "SELECT COUNT(*) FROM alumnos;" $DbName).salida
    Bien "Ya existe ($n alumnos). No se importa nada."
    if ($RespaldoSql) { Aviso "Se ignoró -RespaldoSql porque la base ya existe (no se sobreescribe nada)." }
} elseif ($RespaldoSql) {
    if (-not (Test-Path $RespaldoSql)) { Alto "No existe el respaldo $RespaldoSql" }
    Write-Host "    Importando $RespaldoSql ..."
    $r = Invoke-Sql "CREATE DATABASE ``$DbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
    if (-not $r.ok) { Alto $r.salida }
    $env:MYSQL_PWD = $DbPass
    try { cmd /c "`"$Mysql`" -u $DbUser $DbName < `"$RespaldoSql`""; $codigo = $LASTEXITCODE } finally { Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue }
    if ($codigo -ne 0) { Alto "Falló la importación del respaldo." }
    Bien "Importada ($((Invoke-Sql 'SELECT COUNT(*) FROM alumnos;' $DbName).salida) alumnos)"
} else {
    Alto "La base $DbName no existe. Vuelve a correr con -RespaldoSql `"ruta\del\respaldo.sql`""
}

# ── 3. Tablas de permisos de MariaDB ──────────────────────────
Paso 3 "Revisando las tablas de permisos de MariaDB"
foreach ($t in @("user", "db", "tables_priv", "columns_priv")) {
    $c = (Invoke-Sql "CHECK TABLE mysql.$t;").salida
    if ($c -match "error|corrupt|crashed") {
        $r = Invoke-Sql "REPAIR TABLE mysql.$t;"
        Aviso "mysql.$t estaba dañada y se reparó. Si phpMyAdmin falla, revisa los permisos de 'pma'."
    }
}
# phpMyAdmin necesita este permiso; si la reparación lo borró, se repone (no hace daño si ya está)
if ((Invoke-Sql "SELECT COUNT(*) FROM mysql.user WHERE user='pma';").salida -ne "0" -and (Invoke-Sql "SHOW DATABASES LIKE 'phpmyadmin';").salida) {
    Invoke-Sql "GRANT SELECT, INSERT, UPDATE, DELETE ON phpmyadmin.* TO 'pma'@'localhost';" | Out-Null
}
Bien "Tablas de permisos revisadas"

# ── 4. Usuario de solo lectura del tablero ────────────────────
Paso 4 "Usuario de solo lectura 'tablero' para la Raspberry ($IpRaspberry)"
if ($OmitirRaspberry) {
    Aviso "Se omitió el usuario del tablero: la clave nueva tiene que llegar a la Raspberry. Vuelve a correr el script con la Pi conectada."
} else {
$letras = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'
$bytes = New-Object byte[] 28
[Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
$ClaveTablero = -join ($bytes | ForEach-Object { $letras[$_ % $letras.Length] })   # solo letras y números: no rompe SQL ni sed
$sql = (Get-Content $SqlTablero -Raw -Encoding UTF8) -replace 'CAMBIA_ESTA_CLAVE', $ClaveTablero -replace '192\.168\.1\.50', $IpRaspberry -replace 'cbtis187\.', "$DbName."
# Si el usuario ya existía, se le pone la clave nueva
$sql = $sql -replace 'FLUSH PRIVILEGES;', "ALTER USER 'tablero'@'$IpRaspberry' IDENTIFIED BY '$ClaveTablero';`nFLUSH PRIVILEGES;"
$r = Invoke-Sql $sql
if (-not $r.ok) { Alto "No se pudo crear el usuario del tablero:`n$($r.salida)" }
$permisos = (Invoke-Sql "SHOW GRANTS FOR 'tablero'@'$IpRaspberry';").salida -split "`n"
if (($permisos | Where-Object { $_ -match 'INSERT|UPDATE|DELETE|ALL PRIVILEGES' }).Count -gt 0) { Alto "El usuario tablero tiene permisos de escritura: revisa crear_usuario_lectura.sql" }
Bien "Usuario listo con clave nueva ($($permisos.Count) permisos, todos de solo lectura)"
}

# ── 5. Firewall ───────────────────────────────────────────────
Paso 5 "Firewall de Windows: MariaDB solo para la Raspberry"
if ($OmitirFirewall) {
    Aviso "Se omitió el firewall (-OmitirFirewall)."
} else {
    $mysqld = Join-Path $Xampp "mysql\bin\mysqld.exe"
    # Reglas que crea Windows al arrancar MariaDB por primera vez: abiertas a toda la red
    Get-NetFirewallApplicationFilter -Program $mysqld -ErrorAction SilentlyContinue | Get-NetFirewallRule |
        Where-Object { $_.Direction -eq 'Inbound' -and $_.DisplayName -ne 'MariaDB solo para la Raspberry' } |
        ForEach-Object { if ($_.Enabled -eq 'True') { Disable-NetFirewallRule -Name $_.Name; Write-Host "    Apagada la regla abierta: $($_.DisplayName)" } }
    Get-NetFirewallRule -DisplayName 'MariaDB solo para la Raspberry' -ErrorAction SilentlyContinue | Remove-NetFirewallRule
    New-NetFirewallRule -DisplayName 'MariaDB solo para la Raspberry' -Direction Inbound -Program $mysqld -Protocol TCP `
        -LocalPort 3306 -RemoteAddress $IpRaspberry -Action Allow -Profile Any | Out-Null
    Bien "Puerto 3306 abierto solo para $IpRaspberry"
}

# ── 6. Certificado de la Raspberry ────────────────────────────
Paso 6 "Certificado de la Raspberry"
if (-not $OmitirRaspberry) {
    try {
        $tmp = Join-Path $env:TEMP "security187_cert.crt"
        Invoke-WebRequest -UseBasicParsing -TimeoutSec 8 "http://$IpRaspberry/certificado.crt" -OutFile $tmp
        $nuevo = New-Object Security.Cryptography.X509Certificates.X509Certificate2 $tmp
        $actual = if (Test-Path $Cert) { (New-Object Security.Cryptography.X509Certificates.X509Certificate2 $Cert).Thumbprint } else { "" }
        if ($nuevo.Thumbprint -ne $actual) {
            Copy-Item $tmp $Cert -Force
            Aviso "Se copió el certificado de la Raspberry a includes\ (no coincidía o faltaba). Huella: $($nuevo.Thumbprint)"
        }
        Remove-Item $tmp -ErrorAction SilentlyContinue
    } catch { Aviso "No se pudo bajar el certificado de http://$IpRaspberry/certificado.crt ($($_.Exception.Message))" }
}
if (Test-Path $Cert) {
    $huella = (New-Object Security.Cryptography.X509Certificates.X509Certificate2 $Cert).Thumbprint
    if (Get-ChildItem Cert:\CurrentUser\Root | Where-Object Thumbprint -eq $huella) {
        Bien "Ya está instalado como de confianza"
    } else {
        Write-Host "    Windows va a preguntar si instalas el certificado SECURITY187: responde 'Sí'." -ForegroundColor Yellow
        Import-Certificate -FilePath $Cert -CertStoreLocation Cert:\CurrentUser\Root | Out-Null
        Bien "Instalado. Reinicia Chrome (chrome://restart) para que ya no diga 'No seguro'."
    }
}

# ── 7. Avisarle a la Raspberry ────────────────────────────────
Paso 7 "Conectando la Raspberry con este equipo"
$MiIp = $null
try { $MiIp = (Find-NetRoute -RemoteIPAddress $IpRaspberry -ErrorAction Stop | Where-Object IPAddress | Select-Object -First 1).IPAddress } catch { }
if (-not $MiIp) { Alto "Este equipo no tiene ruta hacia $IpRaspberry. ¿Está en la misma red que la Raspberry?" }
Write-Host "    IP de este equipo: $MiIp"
$origen = (Get-NetIPAddress -IPAddress $MiIp -ErrorAction SilentlyContinue).PrefixOrigin
if ($origen -eq 'Dhcp') { Aviso "La IP $MiIp la da el router y puede cambiar: resérvala en el router para este equipo." }

if ($OmitirRaspberry) {
    Aviso "Se omitió la Raspberry: cuando esté conectada, vuelve a correr el script sin -OmitirRaspberry."
} else {
    # Las instrucciones (con la clave) viajan por la entrada estándar de ssh, nunca en la línea de comandos.
    # PowerShell 5.1 antepone una marca BOM y manda fines de línea de Windows: se quitan antes de bash.
    # awk toma la clave de una variable de entorno para que no aparezca en la lista de procesos de la Pi.
    $guion = @"
export CLAVE='$ClaveTablero'
f=/etc/systemd/system/tablero.service
cp -p `$f /root/tablero.service.antes_migracion
sed -i 's|^Environment=DB_HOST=.*|Environment=DB_HOST=$MiIp|' `$f
awk '/^Environment=DB_PASS=/{print "Environment=DB_PASS=" ENVIRON["CLAVE"]; next} {print}' `$f > `$f.tmp && cat `$f.tmp > `$f && rm `$f.tmp
unset CLAVE
systemctl daemon-reload && systemctl restart tablero && sleep 3
systemctl is-active tablero
"@
    $estado = $guion | ssh -o BatchMode=yes "$UsuarioPi@$IpRaspberry" "sed '1s/^\xEF\xBB\xBF//' | tr -d '\r' | sudo bash -s"
    if (($estado | Select-Object -Last 1) -ne "active") { Alto "El tablero no arrancó en la Raspberry. Revisa: ssh $UsuarioPi@$IpRaspberry 'sudo journalctl -u tablero -n 30'" }
    Bien "Tablero de la Raspberry apuntando a $MiIp con la clave nueva"
}
$ClaveTablero = $null

# ── 8. Pruebas ────────────────────────────────────────────────
Paso 8 "Probando"
if (-not $OmitirRaspberry) {
    $py = "import re,pymysql`nenv=dict(re.findall(r'^Environment=(\w+)=(.*)`$',open('/etc/systemd/system/tablero.service').read(),re.M))`n" +
          "try:`n c=pymysql.connect(host=env['DB_HOST'],user=env['DB_USER'],password=env['DB_PASS'],database=env['DB_NAME'],connect_timeout=5);cur=c.cursor();cur.execute('SELECT COUNT(*) FROM alumnos');print('ok',cur.fetchone()[0])`n" +
          "except Exception as e: print('error',e)"
    $res = ($py | ssh -o BatchMode=yes "$UsuarioPi@$IpRaspberry" "sudo python3 -") | Select-Object -Last 1
    if ($res -like "ok*") { Bien "La Raspberry lee la base de este equipo ($($res.Split(' ')[1]) alumnos)" } else { Aviso "La Raspberry no pudo leer la base: $res" }
}
$tmpPhp = Join-Path $env:TEMP "security187_prueba_gateway.php"
$inc = ($Sistema -replace '\\', '/') + "/includes"
"<?php require '$inc/config.php'; require_once '$inc/sms.php'; `$r = verificar_gateway_raspberry(); echo !empty(`$r['en_linea']) ? 'ok señal ' . (`$r['señal'] ?? '?') : 'error ' . (`$r['error'] ?? '');" |
    Set-Content -Encoding UTF8 $tmpPhp
$gw = & $Php $tmpPhp 2>&1 | Out-String
Remove-Item $tmpPhp -ErrorAction SilentlyContinue
if ($gw -match "ok señal") { Bien "Gateway de SMS en línea desde PHP ($($gw.Trim()))" } else { Aviso "El panel no ve el gateway: $($gw.Trim())" }

# ── Resumen ───────────────────────────────────────────────────
Write-Host ""
if ($avisos.Count -eq 0) {
    Write-Host "Listo: este equipo ya es el servidor de SECURITY 187." -ForegroundColor Green
} else {
    Write-Host "Terminó con $($avisos.Count) aviso(s):" -ForegroundColor Yellow
    $avisos | ForEach-Object { Write-Host "  - $_" -ForegroundColor Yellow }
}
$htdocs = (Join-Path $Xampp "htdocs").TrimEnd('\') + '\'
$web = if ($Sistema.StartsWith($htdocs, [StringComparison]::OrdinalIgnoreCase)) { $Sistema.Substring($htdocs.Length) -replace '\\', '/' } else { "(la carpeta no está dentro de htdocs)" }
Write-Host "Tablero: https://$IpRaspberry   -   Panel: http://localhost/$web/"
