<?php
/*
 * USUARIOS FICTICIOS DEL ENTORNO DE PRUEBA (no existen en producción).
 * Los usa la semilla (semilla-v2.php) y la pantalla de login SOLO si SIGSM_ENTORNO=prueba.
 * Las áreas con ámbito se indican por nombre.
 */
return [
    'contrasena' => 'Prueba.2026!',
    'usuarios' => [
        ['clave' => 'admin', 'cedula' => '10000001', 'nombre' => 'Ana', 'apellido' => 'Administradora (Prueba)', 'area' => 'Dirección (prueba)',
         'perfil' => 'Administrador general', 'roles' => 'Administrador general', 'asignar' => [['ADMIN_GENERAL', null]]],
        ['clave' => 'solicitante', 'cedula' => '10000002', 'nombre' => 'Sofía', 'apellido' => 'Solicitante (Prueba)', 'area' => 'Enfermería Piso 8 (prueba)',
         'perfil' => 'Usuario E: solicitante (enfermería)', 'roles' => 'Solicitante + Lector de documentos', 'asignar' => [['SOLICITANTE', null], ['LECTOR_DOCUMENTOS', null]]],
        ['clave' => 'gestor', 'cedula' => '10000003', 'nombre' => 'Gabriel', 'apellido' => 'Gestor Traslados (Prueba)', 'area' => 'Servicio de Transporte (prueba)',
         'perfil' => 'Usuario F: gestor de traslados (global)', 'roles' => 'Gestor de traslados + Solicitante', 'asignar' => [['GESTOR_TRASLADOS', null], ['SOLICITANTE', null]]],
        ['clave' => 'gestora_area', 'cedula' => '10000004', 'nombre' => 'Elena', 'apellido' => 'Gestora Enlace (Prueba)', 'area' => 'Unidad de Enlace (prueba)',
         'perfil' => 'Gestora de traslados SOLO de su área', 'roles' => 'Gestor de traslados (área Enlace) + Solicitante', 'asignar' => [['GESTOR_TRASLADOS', 'Unidad de Enlace (prueba)'], ['SOLICITANTE', null]]],
        ['clave' => 'flota', 'cedula' => '10000005', 'nombre' => 'Fabián', 'apellido' => 'Flota (Prueba)', 'area' => 'Servicio de Transporte (prueba)',
         'perfil' => 'Gestor de flota', 'roles' => 'Gestor de flota', 'asignar' => [['GESTOR_FLOTA', null]]],
        ['clave' => 'chofer1', 'cedula' => '10000006', 'nombre' => 'Carlos', 'apellido' => 'Chofer Uno (Prueba)', 'area' => 'Servicio de Transporte (prueba)',
         'perfil' => 'Chofer (personal de traslado)', 'roles' => 'Personal de traslado', 'asignar' => [['PERSONAL_TRASLADO', null]]],
        ['clave' => 'chofer2', 'cedula' => '10000007', 'nombre' => 'Diego', 'apellido' => 'Chofer Dos (Prueba)', 'area' => 'Servicio de Transporte (prueba)',
         'perfil' => 'Chofer 2 (personal de traslado)', 'roles' => 'Personal de traslado', 'asignar' => [['PERSONAL_TRASLADO', null]]],
        ['clave' => 'acomp1', 'cedula' => '10000008', 'nombre' => 'Lucía', 'apellido' => 'Acompañante (Prueba)', 'area' => 'Enfermería Piso 8 (prueba)',
         'perfil' => 'Acompañante (personal de traslado)', 'roles' => 'Personal de traslado', 'asignar' => [['PERSONAL_TRASLADO', null]]],
        ['clave' => 'acomp2', 'cedula' => '10000016', 'nombre' => 'Martín', 'apellido' => 'Acompañante Dos (Prueba)', 'area' => 'Servicio de Transporte (prueba)',
         'perfil' => 'Acompañante 2 (personal de traslado)', 'roles' => 'Personal de traslado', 'asignar' => [['PERSONAL_TRASLADO', null]]],
        ['clave' => 'visor', 'cedula' => '10000009', 'nombre' => 'Valeria', 'apellido' => 'Confidencial (Prueba)', 'area' => 'Dirección (prueba)',
         'perfil' => 'Gestora con acceso confidencial', 'roles' => 'Gestor de traslados + Visor confidencial', 'asignar' => [['GESTOR_TRASLADOS', null], ['VISOR_CONFIDENCIAL', null]]],
        ['clave' => 'docs', 'cedula' => '10000010', 'nombre' => 'Daniel', 'apellido' => 'Documentos (Prueba)', 'area' => 'Dirección (prueba)',
         'perfil' => 'Usuario C: documentos + encuestas', 'roles' => 'Gestor de documentos + Analista de encuestas', 'asignar' => [['GESTOR_DOCUMENTOS', null], ['ANALISTA_ENCUESTAS', null]]],
        ['clave' => 'analista', 'cedula' => '10000011', 'nombre' => 'Andrea', 'apellido' => 'Analista (Prueba)', 'area' => 'Dirección (prueba)',
         'perfil' => 'Usuario A: solo encuestas', 'roles' => 'Analista de encuestas', 'asignar' => [['ANALISTA_ENCUESTAS', null]]],
        ['clave' => 'admin_encuestas', 'cedula' => '10000012', 'nombre' => 'Esteban', 'apellido' => 'Admin Encuestas (Prueba)', 'area' => 'Dirección (prueba)',
         'perfil' => 'Administrador de encuestas', 'roles' => 'Administrador de encuestas', 'asignar' => [['ADMIN_ENCUESTAS', null]]],
        ['clave' => 'jefa', 'cedula' => '10000013', 'nombre' => 'Julia', 'apellido' => 'Jefa Enfermería (Prueba)', 'area' => 'Enfermería Piso 8 (prueba)',
         'perfil' => 'Jefatura de enfermería (bloquea usuarios del área)', 'roles' => 'Gestor de usuarios del área + Lector de documentos', 'asignar' => [['GESTOR_USUARIOS_AREA', 'Enfermería Piso 8 (prueba)'], ['LECTOR_DOCUMENTOS', null]]],
        ['clave' => 'recorrido', 'cedula' => '10000014', 'nombre' => 'Roberto', 'apellido' => 'Recorrido (Prueba)', 'area' => 'Dirección (prueba)',
         'perfil' => 'Usuario D: recorrido completo (todos los roles)', 'roles' => 'Todos los roles', 'asignar' => 'TODOS'],
        ['clave' => 'suspendido', 'cedula' => '10000015', 'nombre' => 'Pablo', 'apellido' => 'Suspendido (Prueba)', 'area' => 'Enfermería Piso 8 (prueba)',
         'perfil' => 'Usuario suspendido (debe ser rechazado)', 'roles' => 'Solicitante (cuenta suspendida)', 'asignar' => [['SOLICITANTE', null]], 'activo' => false],
    ],
];
