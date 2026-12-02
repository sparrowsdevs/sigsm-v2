<?php
/* V1 → V2: endpoint reemplazado por Modulo Administracion/Controlador/procesar-usuarios.php (con RBAC y CSRF). */
declare(strict_types=1);
require_once __DIR__ . '/../Seguridad/Http.php';
Http::json(false, 'Este servicio fue reemplazado. Use la pantalla de Administración de usuarios.', [], 410);
