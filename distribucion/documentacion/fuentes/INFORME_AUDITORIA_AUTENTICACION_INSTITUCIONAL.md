<!-- tipo: INFORME TÉCNICO | titulo_corto: Integración con el sistema de identificación | alcance: Institucional | destinatario: Autoridades y equipo técnico de identidad del Hospital de Clínicas -->
# Informe de auditoría: integración de S.I.G.S.M. con el sistema de identificación del Hospital

**Producto:** S.I.G.S.M. 2.0.8 · **Equipo:** Sparrows Devs · **Fecha:** 3 de diciembre de 2026

**Alcance.** El Hospital de Clínicas tiene un sistema propio para identificar y validar a su personal. Este informe determina si S.I.G.S.M. podría usarlo para que el personal ingrese con sus credenciales institucionales sin mantener una contraseña aparte.

**Estado de la información.** No contamos con documentación técnica de la plataforma del Hospital. Por eso:

- **no** se afirma que el Hospital use un protocolo determinado;
- **no** se implementó ninguna integración ficticia;
- **no** existe compatibilidad comprobada con su sistema.

Todo lo que sigue se apoya en la inspección del código de S.I.G.S.M. (versión 2.0.8, rama `version/2.0.8`) y en el conocimiento general de los protocolos evaluados.

## 1. Resumen ejecutivo

- **Mecanismo actual.** S.I.G.S.M. autentica con un mecanismo **local**: cédula y contraseña guardada con hash bcrypt en su propia base. No tiene ninguna dependencia de autenticación externa.
- **Arquitectura favorable.** La **autenticación** (quién es) y la **autorización** (qué puede hacer) ya están separadas en el código:
  - los permisos se calculan desde los roles de S.I.G.S.M. después de identificar al usuario;
  - en cada petición se revalida que la cuenta siga activa y se recargan los permisos si cambiaron.

  Esto hace técnicamente viable incorporar un proveedor de identidad externo sin tocar el modelo de permisos.
- **Cambios necesarios.** Se concentran en cuatro puntos:
  1. un punto de entrada alternativo de inicio de sesión;
  2. la validación de la respuesta del proveedor;
  3. una tabla que vincule la identidad externa con el usuario de S.I.G.S.M.;
  4. un ajuste en `AuthController` para crear la sesión a partir de un usuario ya identificado.
- **Viabilidad.** Es **teórica**, y está **confirmada por inspección del código** del lado de S.I.G.S.M. para todas las alternativas evaluadas. Ninguna está confirmada del lado del Hospital: todas quedan **pendientes de información**.
- **Recomendación.** Si el Hospital dispone de **OpenID Connect**, es la opción preferida. Si solo dispone de un directorio **LDAP o Active Directory**, la validación por LDAP es la de menor costo, con la salvedad de que la contraseña se escribe en S.I.G.S.M. (no es inicio de sesión único).

## 2. Arquitectura actual de autenticación (verificada en el código)

### 2.1 Componentes

| Componente | Ubicación | Función |
|---|---|---|
| Formulario de inicio de sesión | `index.php`, `assets/js/login.js` | Cédula (7 u 8 dígitos) y contraseña; envío por `fetch` a `procesar-login.php` |
| Validación de credenciales | `Servicios Comunes/Autenticacion/procesar-login.php` → `AuthController::iniciarSesion()` | Valida el formato, busca el usuario, verifica el hash, aplica el bloqueo por intentos y crea la sesión |
| Usuarios | Tabla `usuario` (modelo `usuarioModelo.php`) | Claves: `cedula` CHAR(8) UNIQUE y `email` UNIQUE opcional. Campos de seguridad: `contrasena` (hash bcrypt), `activo`, `intentos_fallidos`, `bloqueado_hasta`, `debe_cambiar_contrasena`, `version_permisos`, `id_area` |
| Roles y permisos | Tablas `rol`, `permiso`, `rol_permiso` (con alcance), `usuario_rol` (área, vigencia, revocación); clase `Permisos/Autorizacion.php` | 11 roles combinables, 26 permisos `modulo.recurso.accion`, alcance propio, de área o global |
| Protección de pantallas | `AuthController::protegerVista()` | Exige sesión válida y permiso; envía cabeceras anti-caché |
| Protección de operaciones | `AuthController::iniciarEndpoint()` | Exige sesión, método POST, token CSRF y el permiso declarado para cada acción; una acción no declarada se rechaza |
| Auditoría | `Servicios Comunes/Auditoria/Auditoria.php`, tabla `auditoria` (el usuario de la aplicación solo tiene SELECT/INSERT) | Inicios de sesión, fallos, bloqueos, accesos denegados y cierres |

### 2.2 Contraseñas

- Hash con `password_hash(PASSWORD_DEFAULT)` (bcrypt, costo 10) y verificación con `password_verify`. Se rehashea si cambia el algoritmo por defecto.
- Contra la enumeración de cuentas:
  - un hash ficticio iguala el tiempo de respuesta cuando la cédula no existe;
  - el mensaje de error es genérico.
- Bloqueo temporal tras N intentos fallidos. Los parámetros `seguridad.login_max_intentos` y `seguridad.login_bloqueo_min` se configuran.
- Largo mínimo configurable (`seguridad.contrasena_min`, 10 por defecto). Se rechazan contraseñas triviales.
- El asistente de instalación de 2.0.8 exige 12 caracteres y 3 tipos de caracteres para el administrador principal.
- Contraseñas asignadas por la administración: cambio obligatorio en el primer ingreso (`debe_cambiar_contrasena`).
- **Recuperación:** no hay recuperación por correo electrónico.
  - Un administrador restablece la contraseña desde Administración › Usuarios.
  - Desde 2.0.8 existe además un restablecimiento **por consola**, solo con acceso al servidor: `php database/instalacion.php restablecer-contrasena CEDULA`. Es auditado y obliga a cambiar la contraseña temporal.

### 2.3 Sesiones y cookies

- Sesiones nativas de PHP: los archivos quedan en el servidor de la aplicación.
- Cookie `sigsm_sesion`:
  - `HttpOnly`;
  - `SameSite=Lax`;
  - `Secure` cuando la conexión es HTTPS, ya sea directa o declarada por un proxy de confianza con `SIGSM_CONFIAR_PROXY=1`.
- PHP: `session.use_strict_mode=1` y `use_only_cookies=1`.
- `session_regenerate_id(true)` al iniciar sesión, contra la fijación de sesión.
- Cierre por inactividad configurable (`seguridad.sesion_inactividad_min`, 30 minutos).
- **Revalidación en cada petición:**
  - si la cuenta fue suspendida, la sesión se cierra;
  - si cambiaron los roles o permisos (`version_permisos`) o venció una delegación, los permisos se recargan sin volver a iniciar sesión.
- Token CSRF por sesión, en el encabezado `X-CSRF-Token` o en el campo `csrf`.

### 2.4 APIs y servidor web

- Las operaciones son endpoints PHP que responden JSON y dependen de la **sesión de navegador**.
  - No hay API con tokens para sistemas externos.
  - No hay un punto de entrada de autenticación delegada.
- El servidor web es Apache (imagen `php:8.3-apache`), sin módulos de autenticación.
- En la instancia publicada hay un proxy inverso (Caddy) con HTTPS.
- **Dependencias externas de autenticación:** ninguna. Desde 2.0.8 tampoco hay dependencias de red en la interfaz: las fuentes se sirven localmente.

### 2.5 Acceso sin cuenta (pacientes)

El paciente no se autentica: accede con tokens de QR, uno general del repositorio y uno por documento. Ese acceso queda **fuera** de la integración institucional y no debe cambiarse.

## 3. Hallazgos técnicos relevantes para una integración

1. **El identificador de usuario es la cédula (CHAR(8)).** Un proveedor externo identifica por su propio sujeto:
   - `sub` en OIDC;
   - `NameID` en SAML;
   - `uid`, `sAMAccountName` u `objectGUID` en LDAP o Active Directory.

   Hace falta una **tabla de vínculo** (proveedor + sujeto → `id_usuario`). Para vincular cuentas automáticamente, el proveedor tiene que entregar la cédula como atributo verificable.
2. **La creación de la sesión está dentro de `iniciarSesion()`**, junto con la verificación de la contraseña. Para reutilizarla hay que extraer un método `establecerSesion(int $idUsuario)` con:
   - la regeneración del id de sesión;
   - la carga de permisos;
   - la regeneración del CSRF;
   - la auditoría.

   Así el camino local y el externo comparten exactamente el mismo código.
3. **La autorización no depende de cómo se autenticó el usuario:** `Autorizacion::cargarEnSesion()` toma los roles de la base de S.I.G.S.M. Esto permite que el Hospital diga **quién es** el usuario mientras S.I.G.S.M. decide **qué puede hacer**.
4. **Bajas.** La revalidación en cada petición ya corta la sesión de un usuario suspendido en S.I.G.S.M. Falta reflejar las bajas del sistema del Hospital, por sincronización o por consulta periódica.
5. **No hay gestor de dependencias (Composer).** OIDC y SAML exigen validar firmas (JWT o XML-DSig). Hacerlo bien requiere bibliotecas mantenidas, así que habría que incorporar Composer a la construcción de la imagen. No es recomendable implementar esa criptografía a mano.
6. **Faltan extensiones de PHP.** La imagen no incluye `ldap`. Para LDAP o Active Directory habría que agregarla (`docker-php-ext-install ldap`).
7. **El cierre de sesión es solo local.** Con un proveedor externo conviene, además, el cierre iniciado por S.I.G.S.M. (*RP-initiated logout* o SLO).
8. **Cuenta de emergencia.** Conviene conservar al menos un administrador con contraseña local (*break-glass*) para cuando el proveedor del Hospital no esté disponible.

## 4. Alternativas evaluadas

### 4.1 OAuth 2.0

OAuth 2.0 es un marco de **autorización delegada**: un sistema obtiene permiso para acceder a recursos de otro. **No define por sí mismo cómo identificar al usuario.** Usar OAuth 2.0 «puro» para iniciar sesión obliga a inventar un perfil propio y es propenso a errores. Solo es aceptable si el Hospital ofrece OAuth 2.0 **con** OpenID Connect, o un *endpoint* de *userinfo* documentado y firmado.

### 4.2 OpenID Connect (OIDC)

Capa de identidad sobre OAuth 2.0.

- **Flujo recomendado:** *Authorization Code* con PKCE.
- **Validación:** S.I.G.S.M. valida el `id_token` (JWT) con las claves públicas del proveedor (JWKS), y además `iss`, `aud`, `exp`, `nonce` y `state`.
- **Ventajas:** el usuario escribe su contraseña **solo** en el sistema del Hospital, que puede aplicar segundo factor.
- **Encaje:** es el que mejor se adapta a una aplicación web como S.I.G.S.M.

### 4.3 SAML 2.0

Estándar maduro en entornos corporativos y académicos. S.I.G.S.M. actuaría como *Service Provider*:

- valida aserciones XML firmadas;
- mantiene metadatos y certificados.

Es viable, pero más complejo de implementar y de mantener que OIDC, por el procesamiento XML y la firma XML-DSig. Requiere una biblioteca específica.

### 4.4 LDAP

S.I.G.S.M. recibe usuario y contraseña en su propio formulario y los valida contra el directorio del Hospital mediante una operación *bind* sobre LDAPS o StartTLS.

- **Ventajas:**
  - implementación simple;
  - sin redirecciones;
  - permite consultar atributos como la cédula o los grupos.
- **Limitaciones:**
  - **no es inicio de sesión único**: la contraseña institucional pasa por S.I.G.S.M., que debe tratarla con cuidado (TLS obligatorio, nunca registrarla);
  - el segundo factor no es posible.

### 4.5 Active Directory

Es un caso particular de LDAP: *bind* contra el controlador de dominio, por ejemplo con `usuario@dominio`.

- **Si existe AD FS o Microsoft Entra ID:** se puede usar OIDC o SAML en lugar de LDAP, lo que es preferible.
- **Kerberos o autenticación integrada de Windows:** técnicamente posible a través de un servidor web configurado para ello. No se recomienda para esta aplicación porque los teléfonos y los equipos fuera del dominio no lo soportan.

### 4.6 Servicio institucional o API propia

Si el Hospital expone un servicio propio, por ejemplo «validar credenciales» o «validar token», la integración depende por completo de su diseño.

- **Condiciones mínimas para que sea aceptable:**
  - transporte HTTPS con autenticación del cliente (S.I.G.S.M.);
  - respuestas firmadas o verificables;
  - identificador estable del usuario;
  - estado de habilitación.
- **Riesgo principal:** un protocolo no estándar sin revisión de seguridad.

### 4.7 Autenticación delegada en un proxy inverso

Un proxy delante de S.I.G.S.M. autentica contra el Hospital y entrega a la aplicación la identidad en una cabecera. Ejemplos:

- `oauth2-proxy`;
- Apache con `mod_auth_openidc` (OIDC) o `mod_auth_mellon` (SAML).

**Pros y contras:**

- **Ventaja:** casi no requiere código criptográfico en la aplicación.
- **Condiciones de seguridad indispensables:**
  - S.I.G.S.M. **solo** debe ser accesible a través del proxy (red y firewall);
  - el proxy debe **eliminar** cualquier cabecera de identidad que envíe el cliente;
  - la aplicación debe aceptar la cabecera solo desde el proxy, con un mecanismo análogo a `SIGSM_CONFIAR_PROXY`.

  Si falla cualquiera de estas condiciones, cualquiera podría hacerse pasar por otro usuario.
- **Complejidad del cierre de sesión:** hay dos sesiones, la del proxy y la de S.I.G.S.M.

## 5. Escenario propuesto de integración

El ejemplo usa OIDC; el esquema es análogo para SAML.

```
 Usuario            S.I.G.S.M.                         Sistema de identificación del Hospital
   |  1. abre S.I.G.S.M. |                                            |
   |-------------------->|                                            |
   |  2. «Ingresar con cuenta institucional»                          |
   |                     |-- 3. redirige con state, nonce, PKCE ----->|
   |<------------------------------------------------------------------|
   |  4. se identifica con el mecanismo del Hospital (y su 2.º factor) |
   |------------------------------------------------------------------>|
   |                     |<-- 5. vuelve con un código de un solo uso --|
   |                     |-- 6. canjea el código por tokens (TLS) --->|
   |                     |<-- id_token firmado -----------------------|
   |                     | 7. valida firma (JWKS), iss, aud, exp,     |
   |                     |    nonce y state                           |
   |                     | 8. busca el vínculo (proveedor, sub) →     |
   |                     |    usuario de S.I.G.S.M. activo            |
   |                     | 9. aplica SUS roles y permisos (RBAC)      |
   |                     | 10. crea la sesión (id nuevo, CSRF,        |
   |                     |     auditoría «auth.login.externo»)        |
   |<-- 11. accede ------|                                            |
```

**Autenticación y autorización:**

- **Autenticación** (pasos 3 a 7): la resuelve el Hospital. S.I.G.S.M. solo verifica que la respuesta sea auténtica y esté dirigida a él.
- **Autorización** (pasos 8 y 9): la resuelve **siempre** S.I.G.S.M., con sus roles, alcances y auditoría.

**Reglas de seguridad propuestas:**

- Un usuario institucional que **no** tiene vínculo, o cuyo usuario de S.I.G.S.M. está suspendido, **no** ingresa. Ve un mensaje para solicitar el alta.
- **Nunca** se otorgan permisos administrativos por pertenecer al directorio del Hospital.
  - Si se decide crear cuentas automáticamente (*just-in-time*), nacen **sin roles** o con un único rol de lectura acordado con el Hospital.
  - Los roles `ADMIN_GENERAL` y los permisos `admin.*` se asignan **solo** dentro de S.I.G.S.M., por otro administrador, con la regla vigente de que nadie se asigna roles a sí mismo.
- Si se usan grupos del Hospital para sugerir roles, la correspondencia (grupo → rol) se configura en S.I.G.S.M. y excluye los roles administrativos.
- La cuenta local de emergencia se mantiene y su uso queda auditado.
- Las bajas en el Hospital deben suspender el acceso. Se proponen tres mecanismos:
  - vida máxima de la sesión con reautenticación;
  - sincronización periódica de usuarios deshabilitados;
  - consulta al proveedor (*introspection*) si existe.

## 6. Modificaciones necesarias en S.I.G.S.M.

| # | Modificación | Archivos o componentes |
|---|---|---|
| 1 | Tabla `identidad_externa` (id_usuario, proveedor, sujeto, fecha de vínculo, último uso; UNIQUE(proveedor, sujeto)), en una migración nueva con reversión | `database/migraciones/0008_*.sql` |
| 2 | Extraer `establecerSesion(int $idUsuario)` de `iniciarSesion()`, sin cambiar el comportamiento local | `AuthController.php` |
| 3 | Endpoints `sso-inicio.php` (redirección con state, nonce y PKCE) y `sso-retorno.php` (validación y vínculo) | `Servicios Comunes/Autenticacion/` |
| 4 | Biblioteca de validación OIDC o SAML y Composer en la construcción de la imagen; o la extensión `ldap` para la alternativa LDAP | `Dockerfile`, `composer.json` |
| 5 | Configuración por variables de entorno: emisor, client_id, secreto o certificado, URL de retorno, atributo de la cédula, modo (solo externo, mixto) | `configuracion.php` |
| 6 | Botón «Ingresar con cuenta institucional» y mensajes; opción de ocultar el formulario local salvo para la cuenta de emergencia | `index.php`, `login.js` |
| 7 | Administración de vínculos: vincular, desvincular y ver el último uso; auditoría | `Modulo Administracion` |
| 8 | Cierre de sesión coordinado (*RP-initiated logout* o SLO) | `logout.php` |
| 9 | Sincronización de bajas (tarea programada o *webhook*, según lo que ofrezca el Hospital) | Script de consola |
| 10 | Pruebas: firma inválida, token vencido, `aud` o `nonce` ajenos, usuario sin vínculo, usuario suspendido, intento de escalar a administrador | `pruebas/` |

**Sin cambios:**

- el modelo de roles y permisos;
- la auditoría (solo nuevos tipos de evento);
- los accesos de pacientes por QR.

## 7. Información que falta del Hospital

Lista técnica para solicitar. **No** se piden contraseñas reales ni datos personales: para las pruebas alcanza con cuentas de prueba del Hospital.

1. Nombre del sistema de identificación y área o persona responsable.
2. Tecnología o protocolo:
   - OIDC;
   - SAML 2.0;
   - LDAP o Active Directory;
   - AD FS o Entra ID;
   - CAS;
   - servicio propio;
   - otro.
3. Documentación técnica disponible y condiciones de uso.
4. *Endpoints* o servicios disponibles:
   - *discovery* (`.well-known/openid-configuration`) o metadatos SAML;
   - servidor LDAP y puerto con TLS.
5. Entorno de pruebas (preproducción) y cuentas de prueba.
6. Identificador único y **estable** de cada usuario, y si se puede obtener la **cédula** como atributo verificado.
7. Atributos que pueden compartirse: nombre, apellido, correo, servicio o área, grupos. Política de minimización de datos.
8. Mecanismo de validación de respuestas:
   - algoritmo de firma;
   - publicación y rotación de claves o certificados;
   - vigencia de los tokens.
9. Método de cierre de sesión: SLO o *end_session_endpoint*.
10. Cómo se informan los usuarios deshabilitados y con qué demora (sincronización, *introspection*, eventos).
11. Procedimiento de altas y bajas del personal, y quién las autoriza.
12. Requisitos de red:
    - acceso de S.I.G.S.M. al proveedor (IP, firewall, VPN);
    - certificados de la CA interna.
13. Registro de S.I.G.S.M. como aplicación cliente: quién lo hace, datos requeridos (URL de retorno) y entrega segura del secreto o certificado.
14. Requisitos de seguridad del Hospital: segundo factor, auditoría, retención de registros.
15. Contacto del equipo técnico responsable y canal para coordinar pruebas.

## 8. Preguntas para el equipo técnico del Hospital

1. ¿Qué producto o protocolo usan hoy para identificar al personal en sus aplicaciones web?
2. ¿Pueden registrar a S.I.G.S.M. como aplicación cliente (OIDC) o *Service Provider* (SAML) en un entorno de pruebas?
3. ¿Qué atributo identifica de forma única y permanente a una persona? ¿Pueden incluir la cédula?
4. ¿Disponen de grupos o roles institucionales que convenga consultar? (S.I.G.S.M. no los usaría para otorgar permisos administrativos.)
5. ¿Cómo se entera una aplicación de que una persona fue dada de baja?
6. ¿Exigen segundo factor? ¿Lo aplica el proveedor?
7. ¿Hay restricciones para que el servidor de S.I.G.S.M. se comunique con el proveedor?
8. ¿Qué vigencia de sesión y qué política de cierre de sesión esperan?
9. ¿Hay una política institucional sobre el uso de cuentas locales de emergencia?
10. ¿Qué requisitos de auditoría o de protección de datos personales aplican a la integración?

## 9. Matriz de viabilidad

**Categorías de viabilidad:**

- **T:** teórica.
- **C:** confirmada por inspección del código de S.I.G.S.M.
- **P:** pendiente de información del Hospital.
- **I:** integración implementada y probada.

Hoy **ninguna** alternativa está en la categoría **I**.

| Alternativa | Requisitos del Hospital | Modificaciones en S.I.G.S.M. | Complejidad | Ventajas | Limitaciones | Riesgos | Viabilidad |
|---|---|---|---|---|---|---|---|
| OpenID Connect | Proveedor OIDC, registro del cliente, *discovery*/JWKS, atributo de identidad estable | Ítems 1 a 8 y 10 de la sección 6; biblioteca OIDC (Composer) | Media | Inicio de sesión único real; segundo factor del Hospital; estándar actual | Requiere salida de red al proveedor y gestión del secreto | Validación incompleta del token (mitigación: biblioteca mantenida y pruebas negativas) | T · C · **P** |
| OAuth 2.0 (sin OIDC) | Servidor de autorización y *userinfo* documentado | Igual que OIDC, más un perfil propio | Media-alta | Reutiliza infraestructura existente | No es un protocolo de autenticación | Confundir autorización con identidad | T · C · **P** (solo con OIDC o *userinfo* firmado) |
| SAML 2.0 | IdP SAML, intercambio de metadatos y certificados | Ítems 1 a 8 y 10; biblioteca SAML (XML-DSig) | Alta | Muy difundido en entornos institucionales; SLO | Mantenimiento de certificados; XML complejo | Ataques de firma XML si la biblioteca o la configuración son débiles | T · C · **P** |
| LDAP | Servidor LDAP con TLS, cuenta de servicio de solo lectura, atributo de cédula | Ítems 1, 2, 5, 6, 7 y 10; extensión `ldap` | Baja-media | Simple; sin redirecciones; consulta de atributos | No es inicio de sesión único; sin segundo factor | La contraseña institucional pasa por S.I.G.S.M. (exige TLS y no registrarla nunca) | T · C · **P** |
| Active Directory | Controlador de dominio accesible (LDAPS) o AD FS/Entra ID | Como LDAP, o como OIDC/SAML si hay AD FS/Entra | Baja-media | Frecuente en hospitales; con AD FS permite inicio de sesión único | Integración de Windows no apta para teléfonos | Igual que LDAP | T · C · **P** |
| Servicio o API propia | Especificación, transporte seguro, respuestas verificables | Depende del diseño | Indeterminada | Se adapta a lo que exista | Sin estándar; sin bibliotecas | Protocolo propio sin revisión de seguridad | T · **P** |
| Proxy inverso con autenticación | Proxy compatible con el protocolo del Hospital; control de la red | Ítems 1, 2, 7 y 8; aceptar la cabecera solo del proxy | Media (infraestructura) | Casi sin criptografía en la aplicación | Dos sesiones; depende de la topología de red | Suplantación por cabecera si S.I.G.S.M. es accesible sin pasar por el proxy | T · C · **P** |

## 10. Conclusiones y recomendaciones

1. **Viabilidad de la integración.** S.I.G.S.M. **puede** integrarse con un proveedor de identidad externo sin cambiar su modelo de autorización. Su diseño ya separa la identidad de los permisos y revalida la cuenta en cada petición. Esto está **confirmado por inspección del código**; la compatibilidad con el sistema del Hospital **no está comprobada**.
2. **Recomendación según lo que exista en el Hospital:**
   - si hay **OIDC**, o AD FS o Entra ID con OIDC: usar OIDC;
   - si solo hay **SAML**: usar SAML;
   - si solo hay un **directorio**: usar LDAP o Active Directory con TLS, aceptando que no es inicio de sesión único.
3. **Reglas de autorización no negociables:**
   - los permisos administrativos **nunca** se derivan del proveedor externo;
   - las cuentas sin vínculo no ingresan;
   - se conserva una cuenta local de emergencia auditada.
4. **Próximo paso:** solicitar al Hospital la información de la sección 7 y un entorno de pruebas. Con esa información:
   - se elige la alternativa;
   - se estima el esfuerzo con precisión;
   - se implementa en una rama propia, con las pruebas negativas de la sección 6, antes de cualquier uso con usuarios reales.
