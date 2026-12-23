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

## Alternativas descartadas

- **Enlace por correo:** depende de un servicio que puede fallar o no existir en el servidor.
- **Que el administrador escriba la contraseña:** podría usar una fácil de adivinar o repetir la misma para varias personas.

## Consecuencias

Buenas:

- Funciona sin servicio de correo.
- El administrador no conoce la contraseña definitiva, porque la persona la cambia al entrar.
- Una contraseña temporal olvidada en un papel o en un mensaje deja de servir a las 72 horas.

Malas:

- Depende de que haya un administrador disponible.
- El administrador ve la contraseña temporal y debe entregarla por un medio seguro, fuera del sistema.
- Si vence o se pierde antes de usarla, hay que pedir otra.
- Si el único administrador activo olvida la suya, nadie puede generarle una desde el sistema. Por eso conviene mantener dos.
