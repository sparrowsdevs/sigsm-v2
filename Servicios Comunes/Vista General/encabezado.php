<?php
/*
 * <head> común de las pantallas internas (mismo diseño de V1: Montserrat / Open Sans,
 * Material Symbols, panel-gestion.css como base de componentes y navbar.css).
 * Variables: $tituloPagina, $estilosExtra (array de rutas absolutas), $paginaActual.
 */
$tituloPagina = $tituloPagina ?? 'S.I.G.S.M.';
$estilosExtra = $estilosExtra ?? [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <meta name="csrf-token" content="<?= esc(Csrf::token()) ?>">
    <title><?= esc($tituloPagina) ?> - S.I.G.S.M.</title>

    <link href="https://fonts.googleapis.com" rel="preconnect">
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&family=Open+Sans:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="/Modulo%20Ambulancias/Vista/assets/css/panel-gestion.css?v=2.0.5">
    <link rel="stylesheet" href="/Servicios%20Comunes/Vista%20General/assets/css/navbar.css">
    <link rel="stylesheet" href="/Servicios%20Comunes/Vista%20General/assets/css/componentes-v2.css?v=2.0.5">
    <?php foreach ($estilosExtra as $estilo): ?>
        <link rel="stylesheet" href="<?= esc($estilo) ?>?v=2.0.5">
    <?php endforeach; ?>
</head>
<body>
<?php require __DIR__ . '/navbar.php'; ?>
<div class="main-wrapper">
    <main class="dashboard-canvas" id="contenido">
