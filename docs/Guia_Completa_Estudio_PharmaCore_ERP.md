# Guía Completa de Estudio y Defensa Técnica — PharmaCore ERP

> **Propósito de esta guía**: Explicarte paso a paso cómo está construido el proyecto **PharmaCore ERP**, por qué se eligió cada tecnología (Laravel vs. Django, SQLite/MySQL + MongoDB, OpenXML nativo), dónde está cada archivo, qué ruta llama a qué parte del código, cómo inspeccionar la base de datos y los hashes, qué medidas de ciberseguridad reales existen y cómo puedes **probar y demostrar cada defensa en vivo**.

---

## 1. Justificación de Decisiones Tecnológicas

### 1.1 ¿Por qué Laravel 11 (PHP 8.3) y no Django (Python)?
Esta es una de las preguntas más frecuentes en una defensa de Ingeniería en Ciberseguridad. Ambos son excelentes frameworks MVC/MVT y seguros por defecto, pero **Laravel 11** se eligió por razones concretas de arquitectura, despliegue y ciberseguridad práctica:

| Criterio | Laravel 11 (Elegido) | Django (Alternativa) | Por qué ganó Laravel en PharmaCore ERP |
| :--- | :--- | :--- | :--- |
| **Bloqueo transaccional FEFO** | `DB::transaction()` + `->lockForUpdate()` nativo en Eloquent ORM. | `transaction.atomic()` + `select_for_update()`. | Eloquent permite encadenar consultas FEFO complejas (`whereDate`, `orderBy`, `lockForUpdate`) con sintaxis muy legible y auditable. |
| **Protección Anti-IDOR en rutas** | *Route Model Binding* personalizable vía Trait (`HasHashedRouteKey`). | Requiere decodificar manualmente en cada vista o escribir converters por URL. | Con un solo Trait (`use HasHashedRouteKey;`) en 9 modelos, **todas las URLs del sistema rechazan IDs numéricos (`/1`, `/2`) con HTTP 404** y registran el intento en el SOC automáticamente. |
| **Seguridad lista para producción** | Bcrypt 12 rondas, CSRF (`@csrf`), Rate Limiting (`throttle:5,1`), `Password::min(10)->mixedCase()->numbers()->symbols()`, Sanctum API y middleware global en `bootstrap/app.php`. | PBKDF2, CSRF, requiere librerías externas (`django-axes`, `django-csp`, `djangorestframework`) para rate limiting y API tokens. | Laravel trae autenticación, rate limiting, validación OWASP de contraseñas y manejo de sesiones en BD **integrados en el núcleo**, reduciendo superficie de ataque por dependencias de terceros. |
| **Despliegue ligero en AWS EC2** | Nginx + PHP 8.3-FPM consume muy poca RAM (~80–120 MB en reposo). | Gunicorn/Uvicorn + WSGI/ASGI + virtualenv. | En instancias gratuitas/educativas de AWS (`t2.micro`/`t3.micro` de 1 GB RAM), Nginx + PHP-FPM responde rápido y sin necesidad de workers Python residentes pesados. |
| **Vistas rápidas para mesón POS** | Blade compila a PHP nativo con caché en disco + Bootstrap 5.3 + Chart.js. | Django Templates (más rígido para lógica de presentación). | El mesón de farmacia exige carga instantánea sin build pesado de Node/React ni dependencias frontend complejas en producción. |

> **¿Cuándo sí habríamos usado Django?** Si el proyecto hubiera requerido modelos de *Machine Learning* en Python (por ejemplo, predicción de demanda con `scikit-learn` o `PyTorch`) integrados directamente en el mismo backend. Como PharmaCore ERP es un sistema transaccional sanitario, tributario y de ciberseguridad web, Laravel 11 es la opción más sólida y directa.

### 1.2 ¿Por qué otras decisiones clave del proyecto?
* **Motor Excel `.xlsx` propio sin dependencias externas (`App\Support\ExcelWorkbookBuilder`)**: En lugar de instalar `maatwebsite/excel` o `phpspreadsheet` (que arrastran decenas de librerías y chocaban entre PHP 8.5 local y PHP 8.3.6 en Ubuntu AWS), se construyó un generador **OpenXML `.xlsx` nativo en memoria** usando compresión DEFLATE (`gzdeflate`, `crc32`, `pack`, estándar PKWARE RFC 1951). Funciona incluso sin `ext-zip`, genera archivos multi-hoja con formatos CLP, semáforos y sanitización anti-*Formula Injection* OWASP.
* **Fijación de `"platform": {"php": "8.3.6"}` en `composer.json`**: Windows local corre PHP 8.5.10, pero AWS EC2 Ubuntu 24.04 LTS trae PHP 8.3.6 oficial. Fijar la plataforma en `composer.json` evita que Composer instale paquetes incompatibles con el servidor productivo.
* **Pinpad físico en mesón POS (sin digitar tarjetas en pantalla)**: En una farmacia presencial ningún cliente escribe los dígitos de su tarjeta en el PC del vendedor; además, no capturar PAN ni CVV reduce el alcance **PCI-DSS** a cero.

---

## 2. Arquitectura y Mapa Completo del Código (¿Dónde está cada cosa?)

Laravel sigue el patrón **MVC (Modelo – Vista – Controlador)** reforzado con **Middleware** (filtros de seguridad) y clases **Support** (utilidades criptográficas y de negocio).

```text
C:\Proyecto\farmacia-privada\
├── bootstrap/
│   └── app.php                  -> Registra rutas, trustProxies('*'), SecurityShieldMiddleware y handlers HTTP 429 / 419
├── routes/
│   ├── web.php                  -> TODAS las rutas web (login público + 8 módulos protegidos con middleware 'auth')
│   └── api.php                  -> Endpoints API REST (/api/user con Sanctum y /api/pos/procesar-venta con throttle:60,1)
├── app/
│   ├── Http/
│   │   ├── Middleware/
│   │   │   └── SecurityShieldMiddleware.php -> Escudo OWASP: cabeceras CSP/HSTS/X-Frame, revocación en vivo, licencia médica y timeout 30 min
│   │   └── Controllers/
│   │       ├── AuthController.php                 -> Login, Logout, cambio de clave OWASP, bloqueo por licencia médica
│   │       ├── PosController.php                  -> Dashboard BI, Caja POS, Switch RUT convenios, motor FEFO transaccional, Transbank
│   │       ├── InventarioController.php           -> Medicamentos, productos retail, lotes FEFO, descuentos/2x1, etiquetas 50x30, Excel .xlsx
│   │       ├── BodegaController.php               -> Solicitudes Vendedor -> Firma Digital SHA-256 Bodeguero -> Ingreso Vitrina + Excel .xlsx
│   │       ├── VisacionQfController.php           -> Bandeja en vivo Q.F., aprobación/rechazo de psicotrópicos, historial + Excel .xlsx
│   │       ├── OperacionesSanitariasController.php-> Caja Z, Boleta SII DTE 39, Nota Crédito DTE 61, Cadena Frío DS 466, Recall ISP, OC CENABAST/CSV, RAM + Excel .xlsx
│   │       ├── ClienteController.php              -> Padrón de clientes (RUT Módulo 11), sincronización Switch Convenios + Excel .xlsx
│   │       ├── AdminPersonalController.php        -> Usuarios (5 roles), turnos (Cajas 1–4), licencias/reemplazos, auditoría + Excel .xlsx
│   │       ├── SeguridadController.php            -> Dashboard SOC, campanita de alertas JSON en vivo, backups BD y descarga segura
│   │       └── ReporteDashboardController.php     -> Libro Ejecutivo Excel (.xlsx 4 hojas) y Reporte Ejecutivo PDF A4
│   ├── Models/
│   │   ├── Concerns/
│   │   │   └── HasHashedRouteKey.php -> Trait Anti-IDOR (convierte IDs en tokens HMAC-SHA256 y bloquea números planos con 404)
│   │   ├── User.php                  -> Usuarios (cast 'password' => 'hashed', $hidden = ['password'], roles y cajaAsignada())
│   │   ├── Medicamento.php, Lote.php, Venta.php, DetalleVenta.php, LibroControlado.php
│   │   ├── SolicitudBodega.php, SolicitudVisacion.php, CajaTurno.php, BitacoraTemperatura.php
│   │   ├── Cliente.php, Convenio.php, AfiliadoConvenio.php, CategoriaProducto.php
│   │   ├── OrdenCompra.php, ImportacionOc.php, Farmacovigilancia.php, TurnoPersonal.php, AusenciaReemplazo.php
│   │   ├── AuditoriaSistema.php      -> Bitácora SOC en SQL (registra usuario, IP real, navegador, dispositivo y SO)
│   │   └── AuditLog.php              -> Modelo documental NoSQL en MongoDB (colección audit_logs)
│   └── Support/
│       ├── UrlHash.php               -> Cifrado/firma HMAC-SHA256 para URLs Anti-IDOR
│       ├── RutChileno.php            -> Validador matemático Módulo 11 de RUT chileno
│       └── ExcelWorkbookBuilder.php  -> Generador nativo OpenXML (.xlsx) multi-hoja con protección OWASP
├── database/
│   ├── database.sqlite               -> Base de datos SQLite local (desarrollo Windows)
│   ├── migrations/                   -> 20 archivos de migración que construyen las 31 tablas reproducibles
│   └── seeders/DatabaseSeeder.php    -> Datos iniciales: 5 roles, 7 cuentas, medicamentos, lotes FEFO, convenios, ventas y despachos
├── resources/views/                  -> Plantillas Blade HTML + Bootstrap 5.3 + Chart.js (layouts/app.blade.php + módulos + errors/404 y 429)
├── tests/Feature/                    -> Suite automatizada PHPUnit (19 tests, 345 aserciones): PosFefoTest, SecurityAndErpTest, BodegaYAlertasTest, ExcelExportsAndUiTest
└── deploy/                           -> Scripts de despliegue a AWS EC2 Ubuntu 24.04 (deploy-aws-ubuntu.sh, subir-a-aws-ec2.ps1)
```

---

## 3. Cómo Funciona una Petición HTTP Paso a Paso (Recorrido Real del Código)

Cada vez que el navegador hace clic en un botón o envía un formulario, **todas las peticiones pasan por este embudo**:

```text
Navegador -> Nginx (AWS) / PHP -> public/index.php -> bootstrap/app.php (trustProxies + SecurityShieldMiddleware)
          -> routes/web.php (middleware 'auth' / 'throttle') -> Controlador -> Modelo Eloquent -> Base de Datos
          -> Respuesta Blade / JSON / .xlsx -> SecurityShieldMiddleware (inyecta cabeceras OWASP) -> Navegador
```

### Flujo A: Inicio de Sesión (`POST /login`)
1. El usuario envía correo y contraseña desde `resources/views/auth/login.blade.php` (con token `@csrf` obligatorio).
2. `routes/web.php` aplica **`middleware('throttle:5,1')`**: máximo 5 intentos por minuto por IP. Al 6° intento, `bootstrap/app.php` intercepta `ThrottleRequestsException`, registra `BLOQUEO_FUERZA_BRUTA_429` en `AuditoriaSistema` y devuelve `resources/views/errors/429.blade.php` (HTTP 429).
3. `AuthController@login` valida formato email, busca el usuario en `users` mediante Eloquent (consulta parametrizada, inmune a SQLi) y verifica la clave con `Hash::check($request->password, $user->password)` (compara contra el hash Bcrypt `$2y$12$...`).
4. Verifica dos bloqueos de negocio/seguridad:
   * Si `$user->activo === false` -> bloquea y registra `LOGIN_BLOQUEADO`.
   * Si existe una fila vigente en `ausencias_reemplazos` tipo `LICENCIA_MEDICA` para hoy -> bloquea el acceso mostrando el reemplazante.
5. Inicia sesión (`Auth::login`), ejecuta **`$request->session()->regenerate()`** (previene *Session Fixation*), guarda `LOGIN` en `auditorias_sistema` y redirige según el rol (`pos.index`, `bodega.index`, `visacion.index` o `admin.personal.index`).

### Flujo B: Venta POS con Motor FEFO y Psicotrópicos (`POST /pos/procesar-venta`)
1. La caja envía los ítems escaneados, el RUT/convenio validado y el medio de pago a `PosController@procesarVenta`.
2. **Barrera Sanitaria ISP**: Si algún producto tiene `es_controlado = true` y el usuario es `vendedor`, el backend exige un `solicitud_visacion_id` en estado `APROBADA` (firmada por un Q.F. en `/visacion-qf`). Si intenta saltarse el frontend, el servidor responde HTTP 422.
3. **Transacción ACID + Bloqueo Pesimista**: Todo el descuento ocurre dentro de `DB::transaction()`:
   * Busca lotes del medicamento con `stock_vitrina > 0`, `bloqueado_recall_isp = false`, `fecha_vencimiento >= today()`, ordenados por **`orderBy('fecha_vencimiento', 'asc')`** (regla **FEFO**: sale primero el que vence antes).
   * Aplica **`->lockForUpdate()`**: bloquea las filas en base de datos hasta que termine la venta, impidiendo que dos cajas vendan la misma última unidad al mismo tiempo (*Race Condition*).
4. Calcula descuentos selectivos por vademécum (`convenio_medicamento`), descuentos FEFO/2×1, tasas Transbank (`1.49%` débito / `2.29%` crédito + `19%` IVA) y crea `Venta`, `DetalleVenta` (con `lote_id` exacto) y `LibroControlado` si aplica. Marca la visación como `PROCESADA` para que no pueda reutilizarse.

### Flujo C: Reposición Bodega → Vitrina con Firma Digital SHA-256
1. **Vendedor** en `/inventario` envía `POST /bodega/solicitar` → `BodegaController@solicitarDesdeVendedor` crea un registro en `solicitudes_bodega` (`estado = 'PENDIENTE_BODEGA'`, folio `BOD-XXXX`).
2. **Encargado de Bodega** en `/bodega` (que hace polling cada 4s a `GET /bodega/pendientes-json`) aprueba vía `POST /bodega/{solicitud}/aprobar` → `BodegaController@aprobarYFirmar`:
   * Dentro de `DB::transaction()` + `lockForUpdate()`, descuenta `stock_bodega`, genera la firma `FIRMA-BOD-XXXXXXXX` y el sello criptográfico **`hash('sha256', folio|lote|cantidad|rut_bodeguero)`**, y cambia el estado a `DESPACHADA_BODEGA`.
3. **Vendedor** recibe físicamente la caja y pulsa *"Agregar a Vitrina"* (`POST /bodega/{solicitud}/recibir-vitrina`) → `BodegaController@confirmarRecepcionVitrina` suma `stock_vitrina` y cierra la solicitud como `RECIBIDA_VITRINA`.

### Flujo D: Protección Anti-IDOR en URLs (ej. `GET /operaciones/boleta-sii/{venta}`)
1. Los 9 modelos sensibles (`User`, `Venta`, `Lote`, `Medicamento`, `CajaTurno`, `OrdenCompra`, `ImportacionOc`, `SolicitudVisacion`, `SolicitudBodega`) usan el trait `HasHashedRouteKey`.
2. Cuando Laravel genera un enlace (`route('operaciones.boleta', $venta)`), llama a `UrlHash::encode($id, Venta::class)` que concatena 10 bytes de firma **HMAC-SHA256** + el ID empaquetado y lo codifica en Base64 URL-safe (ej. `/operaciones/boleta-sii/xK9pQ2mN7vR4sT1w`).
3. Si un atacante edita la URL y escribe `/operaciones/boleta-sii/1` o altera 1 letra del token, `UrlHash::decode()` detecta `ctype_digit($token)` o falla `hash_equals()`, registra automáticamente `URL_ALTERADA_404` en `auditorias_sistema` (visible en el SOC) y aborta con **HTTP 404**.

### Flujo E: Campanita de Alertas en Vivo y Exportación Excel `.xlsx`
* **Alertas en vivo**: En `layouts/app.blade.php` (solo para `admin` y `superadmin`), un script consulta periódicamente `GET /admin/seguridad/alertas-json` → `SeguridadController@alertasJson`, que agrupa riesgos FEFO (≤30d / ≤60d), stock crítico, solicitudes de bodega pendientes y eventos SOC de las últimas 24h, mostrando la campanita y ventanas emergentes (*Toasts*) con botón directo a `/inventario?filtro=fefo#seccion-descuentos-fefo`.
* **Excel `.xlsx`**: Cualquiera de las 8 rutas `*/exportar-excel` valida el rol (RBAC), consulta los datos, registra `EXPORTAR_EXCEL` en auditoría y construye el libro multi-hoja en memoria con `ExcelWorkbookBuilder::download()`.

---

## 4. Base de Datos: ¿Cuál es, dónde está, cómo revisarla y qué está hasheado?

### 4.1 Qué motor se usa en cada entorno y dónde está guardado
| Entorno | Motor de BD | Ubicación exacta | Configuración |
| :--- | :--- | :--- | :--- |
| **Desarrollo Local (Tu PC Windows)** | **SQLite 3** | `C:\Proyecto\farmacia-privada\database\database.sqlite` | `.env` -> `DB_CONNECTION=sqlite` |
| **Pruebas Automatizadas (`php artisan test`)** | **SQLite en RAM** | Memoria temporal `:memory:` (se crea y destruye al terminar) | `phpunit.xml` -> `DB_DATABASE=:memory:` |
| **Producción Cloud (AWS EC2 `98.90.234.28`)** | **MySQL 8.0** | Servidor local en EC2 (`127.0.0.1:3306`), BD `farmacia`, usuario `farmacia_user` | `/var/www/farmacia-privada/.env` -> `DB_CONNECTION=mysql` |
| **Auditoría NoSQL (Opcional/Híbrida)** | **MongoDB** | `127.0.0.1:27017`, BD `farmacia_audit`, colección `audit_logs` | `app/Models/AuditLog.php` (con guardia `extension_loaded('mongodb')`) |

La base de datos tiene **31 tablas en total**: **22 tablas de dominio** (`users`, `rols`, `turnos_personal`, `ausencias_reemplazos`, `medicamentos`, `categorias_productos`, `lotes`, `clientes`, `convenios`, `convenio_medicamento`, `afiliados_convenio`, `ventas`, `detalle_ventas`, `libro_controlados`, `solicitudes_visacion`, `solicitudes_bodega`, `aperturas_cierres_caja`, `bitacora_temperatura`, `proveedores_ordenes`, `importaciones_oc`, `farmacovigilancia_reclamos`, `auditorias_sistema`) + **9 tablas de infraestructura Laravel** (`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`, `password_reset_tokens`, `migrations`).

### 4.2 Cómo revisar tú mismo la base de datos y comprobar que las claves están hasheadas

#### Opción 1: Desde tu PC Windows con `php artisan tinker` (la más rápida)
Abre PowerShell en `C:\Proyecto\farmacia-privada` y ejecuta:
```powershell
php artisan tinker --execute="App\Models\User::all(['id','email','rol','password'])->each(fn($u)=>dump($u->id.' | '.$u->email.' | '.$u->rol.' | '.$u->getRawOriginal('password')));"
```
Verás que **todas** las contraseñas comienzan por **`$2y$12$...`** (Bcrypt con 12 rondas de costo y salt aleatorio único por usuario). Nunca existe ninguna contraseña en texto plano.

#### Opción 2: Inspeccionar tablas y registros SQLite con Python (sin instalar nada extra)
```powershell
python -c "import sqlite3; c=sqlite3.connect(r'C:\Proyecto\farmacia-privada\database\database.sqlite'); print([r[0] for r in c.execute('SELECT name FROM sqlite_master WHERE type=\"table\" ORDER BY name')])"
```
También puedes abrir `C:\Proyecto\farmacia-privada\database\database.sqlite` visualmente con **DB Browser for SQLite** o la extensión **SQLite Viewer** en VS Code.

#### Opción 3: Revisar MySQL en vivo en tu servidor AWS EC2 (vía SSH)
```bash
sudo mysql -e "USE farmacia; SHOW TABLES; SELECT id, email, rol, LEFT(password, 25) AS hash_bcrypt FROM users;"
```

### 4.3 ¿Qué está hasheado/cifrado y qué NO (y por qué)?
* **Hasheado irreversiblemente (Bcrypt 12 rondas)**: `users.password` (`BCRYPT_ROUNDS=12` en `.env` + cast `'password' => 'hashed'` en `User.php`). Además `$hidden = ['password', 'remember_token']` impide que jamás salga en respuestas JSON.
* **Firmado criptográficamente (HMAC-SHA256)**: Todos los identificadores de URL en `UrlHash.php` usando `APP_KEY` como llave secreta.
* **Sellado con Hash de Integridad (SHA-256)**: Los despachos firmados de bodega (`solicitudes_bodega.hash_integridad`) y el pie del Reporte Z.
* **Sesiones y Cookies protegidas**: Cookies `HttpOnly` (inaccesibles desde JavaScript contra robo XSS), `SameSite=Lax` (anti-CSRF) y token CSRF por sesión.
* **Por qué NO se hashean nombres, lotes ni montos**: Un hash es irreversible (no se puede ordenar por `fecha_vencimiento`, ni buscar por RUT/nombre, ni emitir una Boleta SII). Esos datos se protegen con **control de acceso RBAC**, **consultas parametrizadas**, **cabecera `Cache-Control: no-store`** y **respaldos autenticados**.

---

## 5. Resumen de Medidas de Seguridad Implementadas (OWASP Top 10:2021)

| Amenaza OWASP | Defensa Real en PharmaCore ERP | Archivo Exacto |
| :--- | :--- | :--- |
| **A01: Broken Access Control / IDOR** | RBAC estricto de 5 roles en cada controlador + Tokens HMAC-SHA256 en URLs (`HasHashedRouteKey`). | `app/Support/UrlHash.php`, `app/Models/Concerns/HasHashedRouteKey.php`, Controladores |
| **A02: Cryptographic Failures** | Contraseñas Bcrypt cost 12 (`$2y$12$`), `APP_KEY` AES-256, sellos SHA-256 en firmas de Bodega. | `app/Models/User.php`, `BodegaController.php`, `.env` |
| **A03: Injection (SQLi, XSS, Formula)** | Eloquent/PDO parametrizado (0 SQL concatenado), escape Blade `{{ }}`, `strip_tags` en CSV y prefijo `'` en celdas `=,+,-,@` en Excel `.xlsx`. | `ExcelWorkbookBuilder.php`, `OperacionesSanitariasController.php`, vistas `.blade.php` |
| **A05: Security Misconfiguration** | Cabeceras HTTP: `CSP`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cache-Control: no-store`, `HSTS` (en HTTPS) y `APP_DEBUG=false` en AWS. | `app/Http/Middleware/SecurityShieldMiddleware.php` |
| **A07: Auth & Brute Force** | `throttle:5,1` en `/login` con vista `429`, política de claves OWASP (mín. 10 chars, may/min/num/símbolo), regeneración de sesión, timeout 30 min y revocación inmediata por deshabilitación o licencia médica. | `bootstrap/app.php`, `AuthController.php`, `SecurityShieldMiddleware.php` |
| **A08: Integrity & Path Traversal** | Anulación contable por Nota de Crédito DTE 61 (nunca `DELETE` de ventas) y validación `basename()` + regex estricta al descargar backups. | `OperacionesSanitariasController.php`, `SeguridadController.php` |
| **A09: Logging & Monitoring** | Dashboard SOC (`/admin/seguridad`), campanita de alertas en vivo, detección de IPs sospechosas, `trustProxies('*')` para IP real detrás de Nginx/AWS y backups descargables. | `SeguridadController.php`, `AuditoriaSistema.php` |

---

## 6. Pruebas Realizadas y Cómo Corroborar la Seguridad Tú Mismo

### 6.1 Pruebas Automatizadas Ya Ejecutadas (`php artisan test`)
Ejecuta en PowerShell dentro de `C:\Proyecto\farmacia-privada`:
```powershell
php artisan test
```
Resultado verificado: **19 tests y 345 aserciones aprobadas (0 fallos)** distribuidos en 4 suites:
1. `tests/Feature/PosFefoTest.php`: Salto multi-lote FEFO exacto y bloqueo de psicotrópicos sin firma del Q.F.
2. `tests/Feature/SecurityAndErpTest.php`: Lote vencido/Recall bloqueado (422), Switch RUT por vademécum, tarifas Transbank, Nota de Crédito DTE 61 con reintegro FEFO, RBAC, bloqueo por cuenta deshabilitada/licencia médica, **fuerza bruta HTTP 429 al 6° intento**, payloads **SQLi y XSS**, cuadratura Caja Z y **Anti-IDOR + cabeceras OWASP**.
3. `tests/Feature/BodegaYAlertasTest.php`: Flujo completo Vendedor → Firma Digital Bodeguero → Vitrina, aislamiento RBAC del Bodeguero y JSON de alertas FEFO/SOC.
4. `tests/Feature/ExcelExportsAndUiTest.php`: Integridad binaria ZIP (`PK\x03\x04`) y XML de los **8 libros `.xlsx`**, neutralización de payload **`=CMD|' /C calc'!A0`**, RBAC en exportaciones y HTTP 200 en vistas rediseñadas.

### 6.2 Pruebas Prácticas en Vivo (Para Demostrar al Profesor en 5 Minutos)

1. **Verificar Cabeceras OWASP por consola (`curl`)**:
   ```powershell
   curl.exe -I http://98.90.234.28/login
   ```
   *Qué mostrar*: Aparecen `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Content-Security-Policy`, `Referrer-Policy` y `Permissions-Policy`.

2. **Demostrar Anti-IDOR en vivo**:
   * Inicia sesión como `admin@farmacia.cl`, abre cualquier Boleta SII o Etiqueta (verás una URL hasheada tipo `/inventario/etiqueta-50x30/aB3xK9...`).
   * Cambia manualmente el final por `/1` (ej. `/inventario/etiqueta-50x30/1`).
   * *Resultado*: Bloqueo inmediato con pantalla **404 Anti-IDOR** y alerta instantánea registrada en `/admin/seguridad` con tu IP y navegador.

3. **Demostrar Anti-Fuerza Bruta (HTTP 429)**:
   * En `/login` ingresa 6 veces seguidas una contraseña errónea.
   * *Resultado*: Al 6° intento se bloquea la IP por 60 segundos con la pantalla roja **429 Escudo Anti-Fuerza Bruta** y queda registrado en el Monitor SOC.

4. **Demostrar Aislamiento RBAC por Rol**:
   * Entra con `bodeguero@farmacia.cl` (`BodegaFefo#2026!`) e intenta escribir manualmente `/admin/personal`, `/clientes` o `/dashboard/exportar-excel` en la barra de direcciones.
   * *Resultado*: El servidor redirige de vuelta a `/bodega` con advertencia RBAC y registra `ACCESO_DENEGADO_RBAC` en el SOC.

5. **Demostrar SQL Injection & XSS**:
   * En el Switch RUT del POS ingresa `' OR 1=1 --` -> responde limpiamente `SIN_CONVENIO` (0 errores SQL).
   * Crea un medicamento con nombre `<script>alert('XSS')</script>` -> en pantalla se muestra como texto inofensivo sin ejecutar JavaScript.

6. **Pruebas Externas Adicionales que Puedes Correr (Pentesting Académico)**:
   * **OWASP ZAP (Baseline Scan)**: `docker run -t ghcr.io/zaproxy/zaproxy:stable zap-baseline.py -t http://98.90.234.28/login` — valida cabeceras, cookies `HttpOnly`/`SameSite` y ausencia de fugas de información.
   * **Nikto**: `nikto -h http://98.90.234.28` — verifica que no haya archivos `.env` ni directorios expuestos en Nginx.
   * **Prueba de Concurrencia FEFO**: Disparar 20 compras simultáneas sobre un lote con 8 unidades (`cURL Multi` o `k6` / `JMeter`) — confirma exactamente 8 HTTP 200 y 12 HTTP 422 (0 sobreventas).

---

## 7. Credenciales Rápidas de Estudio (Local y AWS `http://98.90.234.28/login`)

| Rol RBAC | Correo | Contraseña | Módulo Inicial |
| :--- | :--- | :--- | :--- |
| **Super Administrador** | `superadmin@farmacia.cl` | `SuperFarma#2026!` | `/admin/personal` (Acceso total + gestión de Admins) |
| **Administrador General** | `admin@farmacia.cl` | `AdminFarma#2026!` | `/admin/personal` (Dashboard BI, SOC, RRHH, Bodega) |
| **Químico Farmacéutico (D.T.)** | `qf@farmacia.cl` | `QuimicoDT#2026!` | `/visacion-qf` (Visación en vivo, DS 466, Recall ISP) |
| **Encargado de Bodega FEFO** | `bodeguero@farmacia.cl` | `BodegaFefo#2026!` | `/bodega` (Firmas SHA-256, Inventario FEFO, Excel) |
| **Vendedor Caja POS** | `vendedor@farmacia.cl` | `CajaPos#2026!` | `/pos` (Caja POS, Clientes, Mi Caja Z, Consulta Stock) |
