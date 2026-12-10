# MemberFit: resumen de la documentación

El documento es una guía rápida para entender el funcionamiento del proyecto.

## 1. Objetivo

Centralizar socios, planes, pagos y asistencia; validar la vigencia en la puerta en segundos; alertar los vencimientos próximos y producir reportes mensuales de asistencia e ingresos.

## 2. Roles y permisos

Tres roles fijos, autorizados con Policies sobre el enum `Role` (lo no permitido no aparece en la interfaz y responde 403 por URL).

| Recurso / acción                         | Administrador | Recepcionista | Entrenador     |
| ---------------------------------------- | ------------- | ------------- | -------------- |
| Usuarios (crear, editar, activar)        | Sí            | —             | —              |
| Planes (crear, editar, activar)          | Sí            | Ver           | —              |
| Socios (crear, editar)                   | Sí            | Sí            | —              |
| Socios (eliminar lógicamente, restaurar) | Sí            | —             | —              |
| Ver socios y ficha                       | Todos         | Todos         | Solo asignados |
| Registrar membresía y pago               | Sí            | Sí            | —              |
| Anular membresía                         | Sí            | —             | —              |
| Listado de pagos                         | Sí            | —             | —              |
| Check-in                                 | Sí            | Sí            | —              |
| Ver asistencias                          | Todas         | Todas         | De sus socios  |
| Corregir (eliminar) asistencia           | Sí            | —             | —              |
| Alertas por vencer e indicadores         | Todos         | Todos         | De sus socios  |
| Gráficos e ingresos                      | Sí            | —             | —              |
| Reportes PDF y Excel                     | Sí            | —             | —              |
| Configurar 2FA propio                    | Sí            | Sí            | Sí             |

## 3. Requerimientos funcionales (resumen)

- **Autenticación (RF-01 a RF-05):** correo y contraseña; 2FA por código enviado al correo (vence a los 4 minutos); 2FA obligatorio para todos los roles; sin registro público.
- **Usuarios y roles (RF-06, RF-07):** el administrador gestiona usuarios y restablece contraseñas; tres roles fijos.
- **Planes (RF-08):** nombre único, duración en días, precio en COP, activo/inactivo.
- **Socios (RF-09 a RF-12):** documento único (incluso frente a eliminados), búsqueda, filtros por estado y entrenador, ficha con historial y asistencias.
- **Membresías y pagos (RF-13 a RF-15):** registro de membresía y pago en una transacción; anulación de la más reciente con motivo; listado de pagos filtrable con total.
- **Check-in (RF-16 a RF-19):** búsqueda con foco automático, resultado Permitido o Denegado inequívoco, últimas 10 asistencias del día, corrección de asistencia por el administrador.
- **Alertas y panel (RF-20 a RF-22):** socios por vencer, indicadores por rol, gráficos de asistencias (30 días) e ingresos (6 meses).
- **Entrenadores (RF-23):** solo sus socios asignados; sin pagos ni ingresos.
- **Reportes (RF-24, RF-25):** asistencia e ingresos por rango de fechas, en PDF y Excel (solo administrador).

## 4. Reglas de negocio clave

- **Vigencia (RN-01):** una membresía no anulada está vigente si `starts_on ≤ fecha ≤ ends_on` (fechas inclusivas, zona America/Bogota).
- **Fechas (RN-02):** `ends_on = starts_on + duración − 1 día`. `starts_on` es el mayor entre hoy y el día siguiente al vencimiento de la última membresía no anulada, así que las renovaciones anticipadas son continuas. No hay fechas de inicio pasadas ni manuales.
- **Pago (RN-03, RN-04):** un solo pago por membresía, por el valor total (por defecto el precio del plan, mayor que 0), con método Efectivo, Transferencia o Tarjeta. Sin abonos.
- **Estado del socio (RN-05, calculado, no almacenado):**
    - _Sin membresía:_ no tiene ninguna no anulada.
    - _Vencida:_ `ends_on < hoy`.
    - _Por vencer:_ `hoy ≤ ends_on ≤ hoy + N`.
    - _Vigente:_ `ends_on > hoy + N`.
- **Check-in (RN-06):** se permite si el socio existe, no está eliminado y está vigente. Una asistencia por socio y día; un segundo intento informa la hora del primero. Los intentos denegados no se registran.
- **Alerta (RN-07):** `N` configurable con `MEMBERSHIP_EXPIRY_ALERT_DAYS` (por defecto 7).
- **Anulación (RN-08):** solo el administrador, solo la membresía más reciente, con motivo de al menos 5 caracteres. Su pago deja de contar como ingreso; las asistencias se conservan.
- **Ingresos (RN-09):** suma de pagos de membresías no anuladas, agrupada por `paid_at`, desglosada por plan y método.
- **Métricas de asistencia (RN-10):** total, socios únicos y promedio diario.
- **Socios (RN-11):** tipo y número de documento únicos; el teléfono se guarda solo con dígitos; con registros asociados no se elimina físicamente.
- **Planes (RN-12):** nombre único, duración ≥ 1, precio > 0; con membresías solo se desactiva.
- **Entrenador (RN-13):** opcional; debe ser un usuario activo con rol Entrenador.
- **Usuarios (RN-14):** un usuario inactivo no inicia sesión; con registros solo se desactiva; el administrador no puede desactivarse a sí mismo y siempre debe quedar uno activo.

## 5. Requerimientos no funcionales (resumen)

- **Seguridad (RNF-01):** hash por defecto de Laravel, CSRF, sesiones del framework, todo el panel autenticado.
- **Autorización (RNF-02):** Policies o `canAccess` en cada recurso, con al menos una prueba de 403 por recurso restringido.
- **Integridad (RNF-03):** membresía y pago en una transacción con `lockForUpdate` sobre el socio; índice único para la asistencia diaria.
- **Rendimiento (RNF-04):** tablas paginadas (25) y objetivo de check-in en menos de 1 s con 5.000 socios y 100.000 asistencias en local.
- **Usabilidad (RNF-05):** panel responsive; check-in operable solo con teclado; resultado por color, icono y texto.
- **Calidad (RNF-06, RNF-09):** tipos en PHP, Pint sin errores; reglas de negocio solo en Actions, modelos y scopes.
- **Pruebas (RNF-07):** al menos un caso Pest por cada RN-01 a RN-14.
- **Localización (RNF-08):** español (es-CO), America/Bogota, fechas dd/mm/aaaa, valores en COP.
- **Exportaciones (RNF-11):** archivos en disco privado, descargables solo por quien los generó; neutralización de valores que empiezan con `=`, `+`, `-` o `@`.

## 6. Modelo de datos

Tablas en plural y snake_case, clave primaria `id`, llaves foráneas con `restrict`, fechas en America/Bogota.

| Tabla         | Columnas principales                                                                                                                                                           |
| ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `users`       | `name`, `email` (único), `password`, `role`, `phone`, `is_active`, `has_email_authentication`                                                                                  |
| `plans`       | `name` (único), `description`, `duration_days`, `price`, `is_active`                                                                                                           |
| `members`     | `document_type`, `document_number` (único con el tipo), `first_name`, `last_name`, `phone`, `email`, `birth_date`, contacto de emergencia, `notes`, `trainer_id`, `deleted_at` |
| `memberships` | `member_id`, `plan_id`, `created_by`, `starts_on`, `ends_on`, `cancelled_at`, `cancellation_reason`                                                                            |
| `payments`    | `membership_id` (único), `amount`, `method`, `paid_at`                                                                                                                         |
| `attendances` | `member_id`, `checked_in_by`, `attended_on` (único con `member_id`), `checked_in_at`                                                                                           |

## 7. Decisiones aprobadas

| ID    | Decisión                                                                                               |
| ----- | ------------------------------------------------------------------------------------------------------ |
| DP-01 | Roles con enum y Policies, sin paquetes de permisos.                                                   |
| DP-02 | 2FA por código al correo (`EmailAuthentication` de Filament), obligatorio para todos los roles.        |
| DP-03 | Pago único por membresía, valor editable mayor que 0, sin abonos.                                      |
| DP-04 | Fechas inclusivas, inicio automático y renovaciones continuas.                                         |
| DP-05 | Una asistencia por socio y día; los intentos denegados no se registran.                                |
| DP-06 | Umbral de alerta de 7 días, configurable.                                                              |
| DP-07 | Entrenador asignado opcional, con vista de solo lectura de sus socios.                                 |
| DP-08 | Excel con la exportación nativa de Filament (en cola).                                                 |
| DP-09 | PDF con `barryvdh/laravel-dompdf`.                                                                     |
| DP-10 | Tema propio del panel con Tailwind CSS 4.                                                              |
| DP-11 | Reportes como listados con filtros y exportación; Excel = listado filtrado, PDF = listado más resumen. |
| DP-12 | Base de datos de pruebas MySQL dedicada.                                                               |
| DP-13 | Proyecto base sin Starter Kit.                                                                         |
| DP-14 | Nombre del proyecto: MemberFit.                                                                        |
| DP-15 | Correo del 2FA: log en desarrollo, Mailtrap Email Sandbox para capturas, fakes de Laravel en pruebas.  |
| DP-16 | La lógica del código se documenta en español para facilitar el mantenimiento y la escalabilidad.       |

## 8. Restricciones y límites conocidos

- El 2FA obligatorio es global al panel (no por rol); el panel debe ser el único punto de entrada.
- El código por correo es una garantía menor que TOTP si el correo del usuario está comprometido, y exige un servicio de correo operativo.
- La exportación nativa a Excel corre en cola (requiere worker), incluye todos los registros de la consulta sin aplicar Policies por registro y exige disco privado.
- MySQL no ofrece restricciones de exclusión de rangos: la continuidad de fechas se garantiza en la aplicación.
- El check-in es manual: no controla un torniquete ni valida identidad física.
- Sin recuperación de contraseña por correo: el administrador restablece las contraseñas.
- Un gimnasio por instalación, sin multi-sede. No se registran membresías con fecha pasada.
- Sin despliegue en línea: la entrega es el repositorio con README y capturas.
- Los datos de demostración son ficticios; el MVP no declara cumplimiento de la Ley 1581 de 2012 y no almacena datos clínicos.

## 9. Decisiones de implementación

- Anular: «más reciente» es la de mayor vencimiento entre las no anuladas.
- El listado de pagos y las exportaciones muestran solo pagos que cuentan como ingreso.
- Los listados de pagos y asistencias abren con el mes actual como rango.
- PDF de asistencia: exige las dos fechas. PDF de ingresos: admite rango abierto. Tope de 1.000 filas por PDF (`config('memberfit.report_pdf_max_rows')`).
- El entrenador no ve historial de membresías ni pagos (RF-23).
- Dompdf se ejecuta con `enable_javascript`, `enable_remote` y `enable_php` apagados.

## 10. Pruebas

Pruebas Pest sobre MySQL dedicado, con `RefreshDatabase` y fechas controladas con `travelTo`. Cobertura por área: autenticación y 2FA, autorización por rol, usuarios/planes/socios, estado y vigencia (fechas de borde), membresías y pagos, check-in, alertas y panel, reportes, y estilo con Pint. Un criterio solo se considera cumplido con evidencia de ejecución (`php artisan test`).
