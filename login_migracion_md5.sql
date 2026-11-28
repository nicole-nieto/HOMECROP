-- Normaliza contraseñas de texto plano a MD5 en la BD login_2019.
-- ADVERTENCIA: MD5 no es seguro para producción. Considera migrar a password_hash()/bcrypt.
-- Ejecuta esto UNA VEZ en tu MySQL:
--   USE login_2019;
--   SOURCE login_migracion_md5.sql;

UPDATE usuarios
SET password = MD5(password)
WHERE password NOT REGEXP '^[0-9a-f]{32}$';
