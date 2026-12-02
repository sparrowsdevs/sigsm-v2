<?php
/* Auditoría: consulta del registro de solo inserción (filtros y paginación en el servidor). */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';

$auth = new AuthController();
$auth->protegerVista('admin.auditoria.ver');
$paginaActual = 'auditoria';
$tituloPagina = 'Auditoría';
$pdo = Conexion::obtenerConexion();

// Rango validado en servidor: desde el inicio del sistema hasta hoy (fechas imposibles o invertidas se corrigen)
[$desde, $hasta] = Fechas::rangoConsulta(is_string($_GET['desde'] ?? null) ? $_GET['desde'] : null, is_string($_GET['hasta'] ?? null) ? $_GET['hasta'] : null,
    Fechas::hoy()->modify('-7 days'));
$accion = preg_replace('/[^a-z_.]/', '', (string) ($_GET['accion'] ?? ''));
$usuario = mb_substr(trim((string) ($_GET['usuario'] ?? '')), 0, 60);
$resultado = in_array($_GET['resultado'] ?? '', ['ok', 'denegado', 'error'], true) ? $_GET['resultado'] : '';
$entidad = preg_replace('/[^a-z_]/', '', (string) ($_GET['entidad'] ?? ''));
$idEntidad = mb_substr(preg_replace('/[^A-Za-z0-9_.-]/', '', (string) ($_GET['id_entidad'] ?? '')), 0, 40);
$pagina = max(1, (int) ($_GET['p'] ?? 1));

$w = ['a.fecha_hora >= :d', 'a.fecha_hora < DATE_ADD(:h, INTERVAL 1 DAY)'];
$p = [':d' => $desde, ':h' => $hasta];
if ($accion !== '') {
    $w[] = 'a.accion LIKE :ac';
    $p[':ac'] = $accion . '%';
}
if ($usuario !== '') {
    $w[] = "(CONCAT(u.nombre, ' ', u.apellido) LIKE :us OR u.cedula = :usc)";
    $p[':us'] = '%' . $usuario . '%';
    $p[':usc'] = $usuario;
}
if ($resultado !== '') {
    $w[] = 'a.resultado = :r';
    $p[':r'] = $resultado;
}
if ($entidad !== '') {
    $w[] = 'a.entidad = :en';
    $p[':en'] = $entidad;
}
if ($idEntidad !== '') {
    $w[] = 'a.id_entidad = :ie';
    $p[':ie'] = $idEntidad;
}
$cond = implode(' AND ', $w);
$total = $pdo->prepare("SELECT COUNT(*) FROM auditoria a LEFT JOIN usuario u ON u.id_usuario = a.id_usuario WHERE $cond");
$total->execute($p);
$total = (int) $total->fetchColumn();
$c = $pdo->prepare("SELECT a.*, CONCAT(u.nombre, ' ', u.apellido) AS usuario FROM auditoria a LEFT JOIN usuario u ON u.id_usuario = a.id_usuario
                     WHERE $cond ORDER BY a.id_auditoria DESC LIMIT 50 OFFSET " . (($pagina - 1) * 50));
$c->execute($p);
$filas = $c->fetchAll();
$paginas = max(1, (int) ceil($total / 50));
$filtrosUrl = ['desde' => $desde, 'hasta' => $hasta, 'accion' => $accion, 'usuario' => $usuario, 'resultado' => $resultado, 'entidad' => $entidad, 'id_entidad' => $idEntidad];
$enlace = static fn (int $n) => '?' . http_build_query(array_filter($filtrosUrl + ['p' => $n]));

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Auditoría</h1>
        <p class="page-subtitle">Registro de solo inserción: inicios de sesión, accesos denegados, cambios de datos, permisos y lecturas de información confidencial.</p>
    </div>
</div>
<section class="table-section">
    <form class="filtros-linea" method="get" id="filtrosAuditoria" data-filtro-vivo="resultadosAuditoria">
        <div class="form-group"><label class="form-label" for="aDesde">Desde</label><input class="form-control" type="date" id="aDesde" name="desde" value="<?= esc($desde) ?>" <?= Fechas::atributos() ?>></div>
        <div class="form-group"><label class="form-label" for="aHasta">Hasta</label><input class="form-control" type="date" id="aHasta" name="hasta" value="<?= esc($hasta) ?>" <?= Fechas::atributos() ?>></div>
        <div class="form-group"><label class="form-label" for="aAccion">Acción (prefijo)</label><input class="form-control" type="search" autocomplete="off" id="aAccion" name="accion" value="<?= esc($accion) ?>" placeholder="auth., solicitud., confidencial."></div>
        <div class="form-group"><label class="form-label" for="aUsuario">Usuario</label><input class="form-control" type="search" autocomplete="off" id="aUsuario" name="usuario" value="<?= esc($usuario) ?>" placeholder="Nombre o cédula"></div>
        <div class="form-group"><label class="form-label" for="aRes">Resultado</label><select class="form-control" id="aRes" name="resultado"><option value="">Todos</option><?php foreach (['ok' => 'Correcto', 'denegado' => 'Denegado', 'error' => 'Error'] as $k => $t): ?><option value="<?= $k ?>"<?= $resultado === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="form-group acciones-filtro"><button class="btn btn-primary solo-sin-js" type="submit">Filtrar</button><a class="btn btn-outline-sm" href="auditoria.php" data-limpiar-filtros="filtrosAuditoria">Limpiar filtros</a></div>
    </form>
    <div id="resultadosAuditoria">
    <div class="table-responsive"><table class="data-table">
        <thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Acción</th><th>Entidad</th><th>Detalle</th><th>Resultado</th><th>Origen</th></tr></thead>
        <tbody>
        <?php foreach ($filas as $f): ?>
            <tr>
                <td class="mono"><?= esc(substr($f['fecha_hora'], 0, 19)) ?></td>
                <td><?= esc($f['usuario'] ?? '—') ?></td>
                <td class="mono"><?= esc($f['accion']) ?></td>
                <td class="mono"><?= esc(trim(($f['entidad'] ?? '') . ' ' . ($f['id_entidad'] ?? ''))) ?: '—' ?></td>
                <td class="texto-pequeno" style="max-width:420px;word-break:break-word">
                    <?php if ($f['motivo']): ?><p><?= esc($f['motivo']) ?></p><?php endif; ?>
                    <?php if ($f['antes']): ?><p><strong>Antes:</strong> <span class="mono"><?= esc($f['antes']) ?></span></p><?php endif; ?>
                    <?php if ($f['despues']): ?><p><strong>Después:</strong> <span class="mono"><?= esc($f['despues']) ?></span></p><?php endif; ?>
                </td>
                <td><span class="badge <?= $f['resultado'] === 'ok' ? 'badge-success' : ($f['resultado'] === 'denegado' ? 'badge-warning' : 'badge-error') ?>"><?= esc($f['resultado']) ?></span></td>
                <td class="mono texto-pequeno"><?= esc($f['ip'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($filas === []): ?><tr><td class="tabla-vacia" colspan="7"><span class="material-symbols-outlined">policy</span><p>Sin registros para los filtros elegidos.</p></td></tr><?php endif; ?>
        </tbody></table></div>
    <div class="table-footer"><p class="text-muted text-sm"><?= $total ?> registro(s)</p>
        <div class="paginacion-servidor"><?php if ($pagina > 1): ?><a href="<?= esc($enlace($pagina - 1)) ?>">Anterior</a><?php endif; ?><span class="actual"><?= $pagina ?> / <?= $paginas ?></span><?php if ($pagina < $paginas): ?><a href="<?= esc($enlace($pagina + 1)) ?>">Siguiente</a><?php endif; ?></div></div>
    </div>
</section>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
