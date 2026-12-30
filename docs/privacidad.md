# Privacidad y datos personales

Este documento dice qué datos personales guarda Control de Producciones, para qué, quién los ve y por cuánto tiempo. Son datos del personal que usa el sistema.

La norma de referencia es la Ley 8968 de Costa Rica, Protección de la Persona frente al Tratamiento de sus Datos Personales. Este documento es un inventario; no certifica que el sistema cumpla la ley.

## Qué datos se guardan

«Todos los roles» son Admin, Profesor y Administración, siempre con la sesión iniciada.

| Dato                                            | Para qué se usa                                                                | Quién lo ve                                                                   | Cuánto se guarda                                         |
| ----------------------------------------------- | ------------------------------------------------------------------------------ | ----------------------------------------------------------------------------- | -------------------------------------------------------- |
| Nombre                                          | Identificar a la persona en los registros y el historial                       | Todos los roles                                                               | Mientras el sistema esté en uso                          |
| Correo                                          | Ingresar al sistema                                                            | Admin y la propia persona                                                     | Mientras el sistema esté en uso                          |
| Contraseña (solo el hash)                       | Comprobar la contraseña al ingresar                                            | Nadie en pantalla                                                             | Hasta que se cambia; el hash nuevo reemplaza al anterior |
| Rol                                             | Definir los permisos; en el historial, mostrar con qué rol se hizo cada cambio | El de la cuenta, Admin y la propia persona; el del historial, todos los roles | Mientras el sistema esté en uso                          |
| Si la cuenta está activa                        | Permitir o quitar el acceso, y elegir quién procesó una producción             | Todos los roles                                                               | Mientras el sistema esté en uso                          |
| Último ingreso                                  | Saber si una cuenta se usa                                                     | Admin                                                                         | Hasta el siguiente ingreso, que lo reemplaza             |
| Quién registró, procesó o anuló cada producción | Saber quién es responsable y aplicar los permisos                              | Todos los roles                                                               | Mientras el sistema esté en uso                          |
| Quién cambió cada producción, y cuándo          | Dejar rastro de cada cambio                                                    | Todos los roles                                                               | Mientras el sistema esté en uso                          |
| Quién cerró cada mes, y cuándo                  | Dejar rastro del cierre                                                        | Admin                                                                         | Mientras el sistema esté en uso                          |
| Correo e IP de los ingresos fallidos            | Frenar a quien prueba contraseñas                                              | Nadie en pantalla                                                             | 24 horas                                                 |

El hash es un texto calculado a partir de la contraseña; la contraseña nunca se guarda. «Nadie en pantalla» no significa que nadie pueda leerlo: quien administra el servidor tiene acceso a la base de datos.

## Por qué esos plazos

- **Ingresos fallidos:** los que tienen más de 24 horas se borran solos, porque solo importan los recientes. El correo se guarda sin espacios alrededor, en minúsculas y cortado a 150 caracteres, exista o no la cuenta.
- **Cuentas y autoría:** se conservan mientras el sistema esté en uso, porque los registros dependen de ellas.
- **Quien deja el colegio:** su cuenta se desactiva, no se borra. Pierde el acceso en su siguiente pedido, y su nombre sigue en los registros que hizo.

## Datos de estudiantes

El sistema no pide ni guarda datos de estudiantes. Guarda la sección, por ejemplo 10-1, pero no quiénes la integran.

La materia prima es texto libre. **Ahí no se deben escribir nombres** de estudiantes ni de otras personas. Lo mismo vale para los motivos de una anulación o de un cambio.

## Cookie de sesión

El sistema usa una cookie para reconocer a quien ya ingresó. Es necesaria: sin ella no se puede entrar. No sirve para publicidad ni para seguimiento.

## Respaldos y registro del servidor

También pueden contener estos datos:

- **Respaldos:** cada uno copia la base completa, incluidos los ingresos fallidos de ese momento. Se guardan [POR DECIDIR: plazo de los respaldos].
- **Registro del servidor:** puede contener direcciones IP, correos u otros datos que acompañen a un error. Se guarda [POR DECIDIR: plazo del registro del servidor].

Por eso, las 24 horas de los ingresos fallidos valen solo para la base en uso.

## Cómo corregir un dato

Se le pide a [POR CONFIRMAR: persona de contacto en el colegio].

Si se corrige un nombre, el cambio se ve en la cuenta y en las producciones. El historial conserva el nombre que la persona tenía al hacer cada cambio.
