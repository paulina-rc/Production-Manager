# Permisos por rol

Este documento dice qué puede hacer cada rol en Control de Producciones y quién lo decide.

## Acciones por rol

| Acción                                               | Admin | Profesor              | Administración |
| ---------------------------------------------------- | ----- | --------------------- | -------------- |
| Ver producciones                                     | Todas | Todas                 | Todas          |
| Registrar producciones                               | Sí    | Sí                    | Sí             |
| Editar y anular producciones                         | Todas | Solo las que registró | Todas          |
| Cerrar un mes                                        | Sí    | No                    | No             |
| Cambiar registros de un mes cerrado, con motivo      | Sí    | No                    | No             |
| Ver y exportar reportes                              | Sí    | No                    | Sí             |
| Ver productos, unidades y secciones                  | Sí    | Sí                    | Sí             |
| Ver los nombres de las personas con cuenta           | Sí    | Sí                    | Sí             |
| Administrar productos, unidades, secciones y cuentas | Sí    | No                    | No             |

El historial guarda el nombre y el rol de quien hizo cada cambio.

## Qué significa «las que registró»

Cada producción guarda a dos personas, que pueden ser distintas: quien la registró en el sistema y quien la procesó. Para los permisos solo cuenta quien la registró:

- Si un profesor registró una producción que procesó otra persona, puede editarla y anularla.
- Si un profesor procesó una producción que registró otra persona, puede verla, pero no editarla ni anularla.

## Qué cambia cuando un mes está cerrado

Un mes se puede cerrar cuando ya terminó, y no se vuelve a abrir. Desde ese momento:

- Profesor y Administración no pueden registrar, editar ni anular producciones con fecha de ese mes.
- Admin sí puede, pero debe escribir el motivo, que queda en el historial.
- Ver producciones y reportes sigue igual para cada rol.

## Quién decide

- **La API decide y niega por defecto.** Revisa el permiso en cada pedido; si una acción no está permitida de forma expresa, la rechaza.
- **La interfaz solo esconde** lo que la persona no puede usar. Es una ayuda, no una protección: un pedido hecho sin pasar por la pantalla recibe la misma revisión.
- **El rol y el estado de la cuenta se leen de la base en cada pedido.** Si a alguien le cambian el rol o le desactivan la cuenta, el cambio vale desde su siguiente pedido, sin esperar a que cierre la sesión.
