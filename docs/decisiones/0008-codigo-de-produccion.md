# 0008. Código de producción a partir del id

- Estado: Aceptada
- Fecha: 2026-12-22

## Contexto

Cada producción necesita un código corto para nombrarla en una conversación, buscarla o anotarla en papel. No se puede repetir ni cambiar, aunque la producción se edite o se anule.

La base ya le asigna a cada producción un `id` único que no cambia.

## Decisión

El código es `PM-` más el `id`, con ceros a la izquierda hasta completar al menos cuatro cifras: el 7 es PM-0007, el 1171 es PM-1171 y el 12345 es PM-12345.

Lo asigna el sistema. No se guarda aparte: se arma a partir del `id` cada vez que se muestra.

## Alternativas descartadas

- **Que la persona lo escriba:** podría repetirlo o equivocarse.
- **Un número por año o por producto:** necesita un contador aparte, y el código dejaría de coincidir con el registro si se corrige la fecha o el producto.
- **Número de lote:** ningún requerimiento lo pide y sería otro dato que llenar.
- **Código QR:** ningún requerimiento lo pide; el código se puede leer y escribir en el buscador.

## Consecuencias

Buenas:

- El código no se repite ni cambia, sin reglas adicionales.
- No hay una segunda copia que pueda contradecir al `id`.
- Buscar por código es buscar por `id`, que es rápido.

Malas:

- Puede haber saltos en la numeración: si un registro falla al guardarse, la base puede gastar ese número. Un salto no significa que se borró una producción.
- El código no dice el año ni el producto; hay que abrir el registro para verlos.
- El último número no sirve para contar cuántas producciones hay.
