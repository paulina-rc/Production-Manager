# 0002. Vite con varias páginas

- Estado: Aceptada
- Fecha: 2026-12-22

## Contexto

Las pantallas del sistema son sobre todo formularios, tablas y reportes. Deben funcionar en celular y computadora, y usarse completas con teclado.

Además, cada pull request debe pasar una revisión de formato, errores y compilación. El servidor del colegio todavía no se conoce, así que no se puede contar con que tenga Node.

## Decisión

Las pantallas se hacen con HTML, CSS y JavaScript, en varias páginas, y se compilan con Vite. Vite se usa solo en la computadora de desarrollo y en la revisión automática. Al servidor se suben los archivos ya compilados.

## Alternativas descartadas

- **React:** no hace falta para formularios y tablas, y suma una librería que habría que aprender y actualizar.
- **Páginas sin compilar:** se publican más fácil, pero quedan sin revisión de formato ni de errores.

## Consecuencias

Buenas:

- El servidor no necesita Node: entrega archivos HTML, CSS y JavaScript comunes.
- Los errores de compilación aparecen antes de publicar.
- Cada pantalla es una página con su propia dirección, así que los botones de atrás y adelante del navegador funcionan sin código adicional.

Malas:

- Hay que compilar antes de publicar. Un cambio hecho directamente en el servidor se pierde en la siguiente publicación.
- Para desarrollar hay que tener Node instalado.
- Sin React, actualizar lo que se ve en pantalla se programa a mano.
