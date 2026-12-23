# 0005. Excel en el navegador y PDF desde la impresión

- Estado: Aceptada
- Fecha: 2026-12-22

## Contexto

Admin y Administración necesitan sacar los reportes a Excel y PDF. Los archivos deben tener los mismos totales que la pantalla y nunca sumar unidades distintas.

La versión 1 los generaba en PHP con PhpSpreadsheet y Dompdf. En la versión 2 no se instala ninguna librería de PHP en el servidor.

## Decisión

- **Excel:** se genera en el navegador con los datos del reporte.
- **PDF:** sale de la opción de imprimir del navegador, donde la persona elige guardar como PDF. El reporte tiene estilos propios para impresión, que quitan el menú y los botones.

## Alternativas descartadas

- **Generar los archivos en PHP:** exige librerías en el servidor y arma el reporte por segunda vez, con el riesgo de que no coincida con la pantalla.

## Consecuencias

Buenas:

- Los archivos salen de los mismos datos que ve la persona, así que los totales coinciden.
- El servidor no gasta memoria ni tiempo en generarlos.
- El mismo estilo sirve para imprimir en papel y para guardar el PDF.

Malas:

- El PDF depende del navegador de cada persona: pueden variar los márgenes, los cortes de página y el encabezado que agrega el navegador.
- Guardar el PDF toma más pasos que un botón de descarga, sobre todo en el celular.
- Hay que probar la impresión en Chrome, Edge, Firefox y Safari.
