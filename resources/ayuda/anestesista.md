Evaluaciones (`/anestesista`): indicadores (evaluaciones pendientes, completadas, cuestionarios recibidos, ASA III o superior) y la lista de evaluaciones sin cerrar de las cirugías que tiene asignadas.

Evaluación preanestésica: desde la lista se abre el formulario de cada cirugía, que muestra los datos de la cirugía y el cuestionario que respondió el paciente en su portal. Se carga la clasificación ASA, el tipo de anestesia, observaciones para el equipo y observaciones para el paciente. Una evaluación guardada se puede editar o eliminar. Solo el anestesista asignado a la cirugía (o un administrador) puede cargarla; también se ve en la solapa Evaluación anestésica del expediente.

Cuestionario preanestésico (`/admin/cuestionario`): el anestesista define qué se le pregunta al paciente antes de anestesiarlo. Se organiza en versiones, cada una con preguntas y sus opciones de respuesta, todo en una sola pantalla. Una versión se puede editar solo mientras es la vigente y ningún paciente la respondió; una vez respondida queda congelada, porque cambiarla alteraría lo que ya se le preguntó a ese paciente. Para cambiar algo se publica una versión nueva, que copia la anterior entera para poder ajustarla. Cada cambio queda registrado en la auditoría con su autor.

Pacientes (`/pacientes`) es el padrón con la ficha de cada paciente.

Agenda (`/cirujano/agenda`): las cirugías en las que el anestesista está asignado, en vista de mes, semana o día. Historial de cirugías (`/cirujano/historial`): todas sus cirugías registradas, con fecha y hora, paciente, procedimiento, quirófano y estado. Desde las dos se abre el expediente de cada cirugía.

En el expediente, el anestesista también puede agregar estudios prequirúrgicos y adjuntar resultados, cargar materiales y pedidos de hemoderivados, y requerir implante, hemoderivados o hisopado SAMR desde el menú de tres puntos.
