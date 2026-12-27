# 0004. Contraseña temporal generada por un administrador

- Estado: Aceptada
- Fecha: 2026-12-22

## Contexto

Quien olvida su contraseña necesita recuperar el acceso. El sistema guarda solo el hash, así que nadie puede decirle cuál era.

Lo común es enviar un enlace por correo, pero el servidor del colegio todavía no se conoce y puede no tener un servicio de correo. Los usuarios son personal del colegio y habrá dos personas con el rol Admin.

## Decisión

La persona le pide ayuda a un administrador, que genera una contraseña temporal en el sistema. Esa contraseña:

- se muestra una sola vez;
- vence en 72 horas;
- se debe cambiar al entrar.

El sistema siempre conserva al menos un administrador activo: no deja desactivar al último.

Si ningún administrador puede entrar, la recuperación se hace en el servidor. Quien tiene acceso a él corre este comando, que sirve para cualquier cuenta con rol Admin:

```bash
php backend/create-admin.php --email=persona@example.com --recover
```

El comando genera una contraseña temporal con las mismas reglas, también de 72 horas, reactiva la cuenta si estaba inactiva y sube `session_version`, lo que cierra todas sus sesiones. Los pasos están en [Levantar la API en local](../api/setup-local.md#recuperar-el-acceso-de-un-administrador).

## Alternativas descartadas

- **Enlace por correo:** depende de un servicio que puede fallar o no existir en el servidor.
- **Que el administrador escriba la contraseña:** podría usar una fácil de adivinar o repetir la misma para varias personas.

## Consecuencias

Buenas:

- Funciona sin servicio de correo.
- El administrador no conoce la contraseña definitiva, porque la persona la cambia al entrar.
- Una contraseña temporal olvidada en un papel o en un mensaje deja de servir a las 72 horas.
- El sistema no queda bloqueado si ningún administrador puede entrar: se recupera desde el servidor.

Malas:

- Depende de que haya un administrador disponible.
- El administrador ve la contraseña temporal y debe entregarla por un medio seguro, fuera del sistema.
- Si vence o se pierde antes de usarla, hay que pedir otra.
- Si el único administrador activo olvida la suya, nadie puede generarle una desde el sistema y hay que recuperarla en el servidor. Por eso conviene mantener dos.
- Quien tenga acceso al servidor puede tomar la cuenta de cualquier administrador. Ese acceso debe tenerlo solo el personal de confianza.
- La recuperación por el servidor no deja registro de quién la hizo: en la cuenta solo se nota que cambiaron `updated_at` y `session_version`. Se acepta por ahora.
