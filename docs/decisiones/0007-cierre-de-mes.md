# 0007. Cierre de mes sin reapertura

- Estado: Aceptada
- Fecha: 2026-12-22

## Contexto

Los reportes se entregan, pero las producciones se pueden seguir registrando, editando y anulando. Sin un límite, los totales de un mes ya entregado podrían cambiar sin que nadie lo note.

También puede aparecer un error real después de la entrega, y debe poder corregirse.

## Decisión

Admin puede cerrar un mes que ya terminó. Desde ese momento:

- Solo Admin registra, edita o anula producciones con fecha de ese mes, y debe escribir el motivo, que queda en el historial.
- El mes no se vuelve a abrir.
- Al cambiar la fecha de una producción se revisan los dos meses, el anterior y el nuevo. Si alguno está cerrado, solo Admin puede hacer el cambio, con motivo.

Ver producciones y reportes sigue igual para cada rol.

## Alternativas descartadas

- **No cerrar los meses:** un reporte entregado podría cambiar sin aviso.
- **Bloquear los cambios a todos:** un error real no se podría corregir.
- **Permitir reabrir el mes:** mientras esté abierto, se podrían cambiar varios registros sin explicar cada uno.

## Consecuencias

Buenas:

- Todo cambio en un mes cerrado tiene autor, fecha y motivo.
- Un error se puede corregir sin abrir el mes completo.
- No se puede sacar una producción de un mes cerrado, ni meterla en él, solo con cambiarle la fecha.

Malas:

- Corregir un mes cerrado siempre depende de Admin.
- Un mes cerrado por error queda cerrado, así que la pantalla debe pedir confirmación.
- Un reporte entregado todavía puede cambiar si Admin corrige un registro. El motivo queda en el historial, pero hay que volver a entregar el reporte.
