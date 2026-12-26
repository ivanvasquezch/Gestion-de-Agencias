# Backend de Gestión de Agencias

Laravel 13 con PHP 8.5, MariaDB y Sanctum. Está implementado el primer flujo de compañías: alta administrativa en Pendiente, listado autorizado y ficha. El frontend se creará por separado. Login/logout y el superusuario inicial están implementados como una base provisional de Identity. La gestión completa de usuarios, el frontend, autorregistro, edición, transiciones y carga de archivos siguen pendientes.

## Ejecutar en Windows

El backend local se sirve con Apache de WampServer en https://gestion-agencias.test. Comprobar el arranque en https://gestion-agencias.test/up. No hace falta ejecutar artisan serve ni copiar backend dentro de www.

El VirtualHost está en C:\wamp64\bin\apache\apache2.4.71\conf\extra\httpd-vhosts.conf y su DocumentRoot apunta exclusivamente a C:/Users/Ivan Vasquez/SSWEB/Gestion-de-Agencias/backend/public. El directorio permite .htaccess y acceso local, sin listado de archivos. El archivo hosts de Windows asigna gestion-agencias.test a 127.0.0.1 y ::1. localhost conserva su configuración anterior. Los respaldos previos de Apache y hosts están en ../.tools/virtualhost-backup-20261222-225744.

APP_URL usa https://gestion-agencias.test. El origen permitido para el futuro frontend es https://gestion-agencias.test:5173; SANCTUM_STATEFUL_DOMAINS incluye ambos puertos. El frontend todavía no existe. Los entornos de pruebas conservan localhost y su configuración independiente.

Desde la raíz Gestion-de-Agencias:

```powershell
.\local\backend.cmd --version
.\local\composer.cmd --version
.\local\composer.cmd install
.\local\backend.cmd route:list --json
.\local\backend.cmd test --compact
```

Los comandos locales seleccionan PHP 8.5.13 de WampServer y Composer 2 de .tools sin cambiar el PATH global. Para atender HTTP deben estar iniciados Apache y MariaDB en WampServer. Después de cambiar .env, ejecutar .\local\backend.cmd config:clear --no-interaction.

Se comprobó HTTP real mediante el nuevo dominio: /up 200; /.env y /composer.json 404; CSRF 204, login 200, perfil 200, logout 204 y acceso posterior 401. localhost sigue respondiendo 200. Esta configuración es local; no se modificó el VPS.

### HTTPS de desarrollo

Se instaló mkcert v1.4.4 en ../.tools/mkcert.exe. El certificado de gestion-agencias.test y su clave están en ../.tools/https; la autoridad local está en ../.tools/https/ca y se confía en ella mediante el almacén Root del usuario actual de Windows. Todo ese directorio queda fuera de Git y de public, con ACL limitada al usuario actual, SYSTEM y administradores. No compartir las claves privadas ni la autoridad privada.

Apache tiene ssl_module y socache_shmcb_module habilitados en httpd.conf. El VirtualHost HTTPS y las escuchas 127.0.0.1:443 y [::1]:443 están en conf/extra/httpd-vhosts.conf. Se admiten TLS 1.2 y 1.3; el bloque Directory conserva la barra final requerida por WampServer. HTTP redirige permanentemente a HTTPS. Los respaldos anteriores a HTTPS están en ../.tools/https-backup-20261222-231221.

APP_URL=https://gestion-agencias.test, FRONTEND_URL=https://gestion-agencias.test:5173 y SESSION_SECURE_COOKIE=true en .env y su plantilla. No se modificaron .env.testing ni su plantilla. El futuro Vite deberá servir HTTPS usando el certificado local y aceptar gestion-agencias.test como host; todavía no hay frontend ni servidor en 5173.

El certificado vence el 22 de marzo de 2029, hora local. Para renovarlo, desde la raíz del proyecto, conservar la autoridad existente y ejecutar:

```powershell
$env:CAROOT = Join-Path (Get-Location).Path '.tools\https\ca'
.\.tools\mkcert.exe -cert-file .tools\https\gestion-agencias.test.pem -key-file .tools\https\gestion-agencias.test-key.pem gestion-agencias.test
```

Después reiniciar Apache desde WampServer. En otro usuario de Windows habrá que instalar la confianza local correspondiente. Si el navegador estaba abierto durante la instalación, cerrarlo y volverlo a abrir si aún muestra un aviso de certificado.

Verificación realizada: cadena y nombre TLS válidos mediante Node con la CA local explícita y rejectUnauthorized=true; autoridad presente en Cert:\CurrentUser\Root; /up 200; archivos privados 404; redirección HTTP 301; cookies Secure; CORS y ciclo CSRF/login/perfil/logout correctos; localhost HTTP 200. El curl de Windows exigió un punto de revocación que esta CA de desarrollo no publica; no se desactivaron las validaciones de Windows ni del cliente para completar la prueba TLS.

## Bases locales

MariaDB escucha en 127.0.0.1:3307. ga_local usa ga_dev y ga_pruebas usa ga_test, con permisos exclusivos sobre su base. Ambas tienen 19 tablas y 13 migraciones aplicadas. Se aplicaron primero en desarrollo y se validaron después en pruebas. ga_modelo_local conserva sus 10 tablas de referencia. No importar datos/modelo.sql en las bases de Laravel.

Existe únicamente el superusuario inicial autorizado. Por autorización del usuario se ejecutó CompanySeeder en ga_local para pruebas manuales: COM-000001 (Compañía de ejemplo 1) y COM-000002 (Compañía de ejemplo 2), ambas en PENDING, país US y sin identificación fiscal. Se usó la lógica de alta con auditoría y asignación normal de códigos, ahora trasladada a CompanyServiceImpl.registerCompany. Se comprobaron por HTTPS listado y ambas fichas con respuesta 200 y acceso posterior al logout 401. No repetir el seeder para consultar los datos: cada ejecución agrega dos compañías más. Las bases ga_pruebas y ga_modelo_local no se modificaron en esta carga. Las credenciales se guardan exclusivamente en .env y .env.testing, excluidos de Git. Las migraciones usan UUID nativos, datetime(6), índices y restricciones equivalentes al modelo, y conexión UTC.

Los archivos .env.example y .env.testing.example son plantillas sin secretos. Los entornos privados contienen APP_KEY y COMPANY_TAX_KEY, distintas por entorno. COMPANY_TAX_KEY se reserva a la identidad fiscal y debe conservarse estable; las plantillas públicas la dejan vacía. El arranque de otro equipo requiere preparar esas claves y sus credenciales locales.

## API de compañías

| API | Método y ruta | Resultado |
|---|---|---|
| API-01.01.01-001 | POST /api/v1/companies | Alta administrativa en PENDING, UUID/código, auditoría transaccional y respuesta 201 con ETag |
| API-01.01.01-003 | GET /api/v1/companies | Listado paginado, búsqueda y filtros restringidos al ámbito autorizado |
| API-01.01.01-004 | GET /api/v1/companies/{companyId} | Ficha con ETag; un recurso ajeno responde 404 |

Las rutas requieren autenticación Sanctum. Las pruebas usan cuentas ficticias únicamente en ga_pruebas. Login/logout funcionan y se creó solo la cuenta inicial autorizada en desarrollo; todavía no hay una pantalla de acceso. Las identidades de la aplicación son distintas de los usuarios de MariaDB.

El adaptador local de permisos usa cuenta habilitada, is_superadmin para el alta global y membresía admin habilitada para el acceso de compañía. Los tokens, si se usan, deben tener las abilities de cada operación. Este adaptador no sustituye al futuro módulo completo de permisos. CORS y Sanctum admiten cookies del origen exacto https://gestion-agencias.test:5173 con protección CSRF.

El POST requiere Idempotency-Key con UUID. El mismo actor, clave y contenido recuperan el resultado original sin repetir compañía ni auditoría. Si cambia el contenido devuelve 409. La configuración local inicial rechaza claves caducadas tras 24 horas; la retención y limpieza para el piloto siguen pendientes de decisión.

La creación conserva PENDING, no crea cuentas para el contacto, no asigna administradores y no envía notificaciones de activación. Las consultas autorizadas quedan auditadas. Los intentos rechazados se registran por ruta, traza y código sin payloads fiscales. La instantánea del alta se almacena cifrada y la deduplicación fiscal usa COMPANY_TAX_KEY.

En la revisión 0.1.2 pasaron cuatro pruebas de listado con 20 aserciones en ga_pruebas, sin migraciones. La suite completa queda pendiente de repetir.

CompanyController depende de Services/Companies/CompanyService por constructor; AppServiceProvider lo vincula con CompanyServiceImpl. registerCompany recibe datos validados y devuelve un resultado con data/warnings; searchCompanies recibe filtros y devuelve LengthAwarePaginator; getCompany devuelve Company. Las tres operaciones reciben actor y traceId explícitos. Request/Response están en Domain/Companies y Domain/Identity; permanecen en los controladores, sin FormRequest ni JsonResource en el servicio. CompanyDetails comparte la representación con la instantánea auditada. Se actualizaron seeder y procesos de concurrencia y se retiraron las tres acciones de compañías sustituidas. Modelos y esquema permanecen iguales. Antes de 0.1.2, la suite completa pasó con 141 pruebas y 632 aserciones, y pasó el ciclo HTTPS de login, perfil, listado, paginación, fichas y logout.

## Alcance inicial de validaciones

El usuario aprobó iniciar con US. El catálogo inicial admite LLC y Corp, regiones postales, ZIP, teléfonos normalizados y EIN cuando se proporciona. Ciudad y condado se admiten como texto. No se consulta un padrón de direcciones ni el registro fiscal. Fuentes de formato: [IRS, EIN](https://www.irs.gov/forms-pubs/about-form-ss-4) y [USPS, regiones y ZIP](https://pe.usps.com/text/pub28/pub28apb.htm). Quedan pendientes los catálogos completos y los demás países.

El alta puede vincular un logotipo previamente cargado en almacenamiento privado, propio, vigente y sin vincular. Se comprueban bytes, tamaño, MIME y extensión. El endpoint de carga todavía no está implementado.

## Pruebas y trazabilidad

La base anterior aportó 99 pruebas y 423 aserciones: 27 de migraciones, 6 de la base inicial (incluidas dos de ejemplo de Laravel), 53 HTTP de compañías, 9 de políticas y 4 de concurrencia con procesos separados. Las últimas 66 se vinculan a los criterios CA aplicables y a contratos/alta-ejemplo.json. La relación detallada está en ../docs/04-trazabilidad.md. Esto no certifica los 54 escenarios completos ni sus integraciones.

```powershell
.\local\backend.cmd test --compact tests/Feature/Companies
```

La suite comprueba el destino ga_pruebas con ga_test en localhost:3307 antes de ejecutar operaciones. Las pruebas de integración reconstruyen esa base y revierten sus datos temporales. ga_local y ga_modelo_local quedan fuera de ese ciclo. Se verificaron también rollback y reaplicación de las migraciones en ga_pruebas.

## Autenticación provisional y evolución de Identity

Este alcance fue autorizado expresamente: inicio de sesión, cierre de sesión y una sola cuenta inicial de superusuario. No es la especificación definitiva de Gestión de Usuarios. Los endpoints, datos de perfil, políticas y proceso de provisión pueden adaptarse cuando se apruebe ese módulo. No se añadieron CRUD de usuarios, invitaciones, recuperación de contraseña, verificación de correo, MFA ni administración de roles.

| Método | Endpoint | Comportamiento |
|---|---|---|
| GET | /sanctum/csrf-cookie | Preparar cookies y CSRF; 204 |
| POST | /login | Validar email/password e iniciar sesión web; 200 con perfil mínimo |
| GET | /api/v1/user | Consultar id, name, email e is_superadmin del usuario actual; 200 o 401 |
| POST | /logout | Cerrar la sesión web actual e invalidar sus datos; 204 |

La futura SPA debe conservar cookies y usar gestion-agencias.test en ambos puertos. Primero solicitar CSRF y luego enviar X-XSRF-TOKEN con el valor decodificado de la cookie XSRF-TOKEN en login/logout y escrituras. No se envuelve esta sesión web en tokens personales. El cierre actual no administra todos los dispositivos ni revoca tokens personales; ese alcance queda para el módulo futuro.

Se usa el guard web y el proveedor Eloquent de Laravel, con acciones separadas StartSession y EndSession. SessionController solo adapta HTTP. Esto permite evolucionar Identity sin mezclar la autenticación con las acciones de compañías. EnsureAccountEnabled consulta el estado vigente para las rutas protegidas. La cuenta deshabilitada no puede iniciar sesión y una sesión existente se bloquea cuando se deshabilita la cuenta.

Los errores de credenciales incorrectas, correo inexistente o cuenta deshabilitada son uniformes, sin revelar cuál ocurrió. Las peticiones se limitan inicialmente a 5 por minuto para email/IP y 30 por IP. El login rota el identificador y CSRF; el logout invalida sesión, datos y CSRF. El perfil y los errores se responden con Cache-Control no-store. Estos límites y el perfil actual son decisiones provisionales, no el contrato definitivo del módulo de usuarios.

Para Postman, usar directamente POST https://gestion-agencias.test/login con Accept: application/json, cookies y CSRF. Se observó que iniciar por HTTP produce 301 y puede convertirse en GET al seguir la redirección. GET /login y GET /logout responden 405 con METHOD_NOT_ALLOWED y Allow: POST, en lugar de la etiqueta incorrecta INTERNAL_ERROR. Se añadieron dos regresiones para ambos endpoints; pasaron las 26 pruebas de SessionTest (142 aserciones) y el ciclo HTTPS real de login, perfil, listado de dos compañías y logout.

### Superusuario inicial

Se creó únicamente la cuenta de aplicación superadmin. Su correo y contraseña están en el archivo local privado ../.tools/superusuario-inicial.json, excluido de Git y restringido al usuario actual de Windows, SYSTEM y administradores. La contraseña no aparece en documentación o salida de comandos y en users está hasheada. Esta cuenta es distinta del root de MariaDB. No se marcó su correo como verificado y no se enviaron correos.

La inicialización se implementa como acción BootstrapSuperuser y comando de consola local:

```powershell
.\local\backend.cmd identity:bootstrap-superuser
```

El comando solicita los datos de forma interactiva y oculta la contraseña; la automatización también admite un archivo JSON privado mediante --credentials-file. Solo se permiten ga_local/ga_dev en local o ga_pruebas/ga_test en testing, en 127.0.0.1:3307. Usa exclusión mutua y una transacción. Rechaza crear otro superusuario aunque el existente esté deshabilitado y no promueve ni cambia cuentas existentes. Ya se ejecutó para este equipo: repetirlo no sirve para cambiar la contraseña.

### Verificación del alcance actual

Antes de 0.1.2 pasaron 141 pruebas y 632 aserciones: 99 de la base anterior, 37 de Identity (26 de sesión y 11 de inicialización) y 5 directas del servicio de compañías. Estas últimas prueban uso sin sesión HTTP, repetición idempotente, paginación explícita y permisos del actor frente a una identidad ambiental distinta. Las pruebas están aisladas en ga_pruebas y no certifican todos los criterios de aceptación pendientes. También se comprobó HTTPS real: CSRF 204, login/perfil/listado/fichas 200, paginación en página 2, ETag e identificadores API conservados, logout 204 y acceso posterior 401. ga_local conserva dos compañías, un usuario y 13 migraciones. No se ejecutó el seeder ni se cambió el esquema durante esta migración.

## Siguiente trabajo

Preparar la interfaz del primer flujo y especificar el módulo de Gestión de Usuarios; después continuar con autorregistro, edición y transiciones según el contrato y las decisiones funcionales pendientes. No ejecutar el seeder de demostración durante pruebas manuales de datos reales: está reservado a ejemplos locales, requiere un superadministrador existente y utiliza la misma operación transaccional CompanyService.registerCompany del alta. Se ejecutó posteriormente, por autorización expresa del usuario, para cargar las dos compañías de ejemplo descritas en Bases locales.
