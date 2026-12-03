-- Selecciona la base de PoliAsesor antes de importar.
CREATE TABLE IF NOT EXISTS telegram_flujos (
 chat_id BIGINT PRIMARY KEY, datos TEXT NOT NULL, actualizado DATETIME NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS telegram_actualizaciones (
 id_update BIGINT PRIMARY KEY, respuesta TEXT NOT NULL, creado DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS avisos_pendientes (
 id_aviso BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 id_usuario INT UNSIGNED NOT NULL, id_cita INT UNSIGNED NOT NULL,
 tipo ENUM('confirmacion','cancelacion_alumno','cancelacion_asesor','recordatorio') NOT NULL,
 enviado DATETIME NULL, proximo DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY evento(id_usuario,id_cita,tipo), INDEX entrega(enviado,proximo),
 FOREIGN KEY(id_usuario) REFERENCES usuarios(id_usuario), FOREIGN KEY(id_cita) REFERENCES citas(id_cita)
) ENGINE=InnoDB;
