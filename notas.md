# Notas del proyecto

Lista de funciones por rol y estado de lo que se fue pidiendo.
*Actualizado el 20 de noviembre de 2026.*

---

## Lo que ya hace el sistema

### Alumno (Asistencia)
- Historial de asistencia con próximos eventos y mensajes de sus docentes.
- Código de pase de lista de 4 dígitos que vale 5 minutos.
- Riesgo de asistencia por materia y unidad (Seguro / Advertencia / Crítico) y
  materias con derecho a examen.
- Reportar inasistencia o retardo de un día específico, con motivo y foto o
  PDF del comprobante.
- Historial de justificantes con el estado y el comentario del docente.

### Docente (Asistencia y Alumnado)
- Historial de sus clases.
- Calendario académico: agendar y borrar exámenes, cierres y entregas.
- Reubicar una clase a otra aula con caja ESP32.
- Lista de alumnos por grupo con porcentaje de asistencia.
- Alumnos en riesgo, con opción de mandarles un mensaje.
- Revisar justificantes y aprobarlos o rechazarlos con comentario.
- Autorizar con su tarjeta a un alumno que no tiene código vigente.

### Administrador (Docentes, Clases y Cajas ESP32)
- Alta y edición de docentes con matrícula automática por año.
- Clases filtradas por carrera, grupo y plan de estudios, con detección de
  empalmes del docente e inscripción automática del grupo.
- Periodo del cuatrimestre (inicio y cierre).
- Cajas ESP32: una por aula, con password de 5 dígitos, última conexión, IP y
  total de lecturas, más el historial de reubicaciones.
- Sin pestaña pero disponibles: usuarios (alumnos), inscripciones, planes de
  estudio, pase de lista e historial global con exportación a CSV.

### Caja ESP32
- Pase de lista con tarjeta o matrícula más el código de 4 dígitos.
- Pase por hora: una clase de 2 horas tiene 2 pases, con 10 minutos de
  tolerancia antes del retardo y falta automática al cerrar el bloque.
- Alta de tarjeta con `D` y cambio de tarjeta con `A`, las dos con PIN.
- `B` borra, `*` cancela, `#` confirma.

---

## Lo que se pidió y cómo quedó

| Pedido | Estado |
|---|---|
| Que el alumno justifique una falta de un día específico con motivo y foto | Hecho (Asistencia → Reportar) |
| Que el docente vea sus grupos y la lista de alumnos del día | Hecho (Alumnado) |
| Que el docente acepte o rechace justificantes con un comentario | Hecho (Alumnado → Justificantes) |
| Porcentaje de asistencia por alumno y aviso bajo el 80 % | Hecho |
| Que el docente marque un día como inhábil y no cuente | Hecho en `pase_lista.php`, pero hoy solo el administrador puede abrir esa página |
| Que la caja pase lista según la hora de la clase | Hecho: cada hora es un pase y solo acepta lecturas en horario |
| Que el docente pueda cambiar de salón y usar la caja de otra aula | Hecho con *Reubicar Clase* |
| Calificaciones por parcial | Programado en `historial_docente.php`, pero sin enlace en el menú |

---

## Pendientes

- Volver a poner en el menú del docente el marcado de días inhábiles, que hoy
  solo está en `pase_lista.php`.
- Decidir si se reactivan las calificaciones o se borra `historial_docente.php`.
- Actualizar `verificacion.php`, que todavía pide `migracion_v2.sql`.
- Borrar los archivos que ya no se usan (dashboards, `api/telegram_helper.php`
  y el prototipo en Node.js).
- Quitar la clave del WiFi del programa de la caja antes de publicar el
  repositorio.
