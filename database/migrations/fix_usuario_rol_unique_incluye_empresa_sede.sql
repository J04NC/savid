-- La unique key original (usuario_id, rol_id) es anterior a la funcionalidad
-- "Roles por alcance" (ver add_usuario_rol_empresa_sede.sql, que agregó
-- empresa_id/sede_id sin actualizar este índice). Como resultado, asignar el
-- mismo rol a un usuario en más de una empresa fallaba con
-- "1062 Duplicate entry 'X-Y' for key 'usuario_rol.unique_usuario_rol'",
-- aunque UserAccessService::saveRoles() ya trata cada combinación
-- rol_id+empresa_id+sede_id como una asignación distinta.
--
-- Aplicado directamente en producción el 2026-12-01. Este archivo documenta
-- el cambio para reproducirlo en cualquier otro entorno.

ALTER TABLE usuario_rol
    DROP INDEX unique_usuario_rol,
    ADD UNIQUE KEY unique_usuario_rol (usuario_id, rol_id, empresa_id, sede_id);
