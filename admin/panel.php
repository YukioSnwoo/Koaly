<?php require 'header.php'; ?>
<?php require 'sidebar.php'; ?>

<?php
// Mismo umbral de "stock bajo" que el panel del gerente
require_once __DIR__ . '/../gerente/includes/productos.php';

// Rango de hoy (sin DATE() sobre la columna, para que use el índice de fecha_hora)
$inicioHoy = date('Y-m-d 00:00:00');
$finHoy = date('Y-m-d 00:00:00', strtotime('tomorrow'));

// Stats
$numSucursales = $pdo->query("SELECT COUNT(*) FROM Sucursales WHERE estado = 'Activa'")->fetchColumn();
$numGerentes = $pdo->query("SELECT COUNT(*) FROM Usuarios WHERE id_rol = 2 AND estado <> 'Baja'")->fetchColumn();

// Stock bajo: productos activos en sucursales activas, por debajo del umbral del gerente.
// El aviso cuenta productos distintos y la lista muestra cada producto en cada sucursal.
$stmt = $pdo->prepare("
    SELECT p.nombre AS producto, s.nombre AS sucursal, i.cantidad_disponible AS cantidad, i.id_producto
    FROM Inventario_Sucursal i
    JOIN Productos p  ON p.id_producto = i.id_producto AND p.estado = 'Activo'
    JOIN Sucursales s ON s.id_sucursal = i.id_sucursal AND s.estado = 'Activa'
    WHERE i.cantidad_disponible < ?
    ORDER BY i.cantidad_disponible, p.nombre, s.nombre
");
$stmt->execute([STOCK_UMBRAL_BAJO]);
$filasStockBajo = $stmt->fetchAll();
$bajoStock = count(array_unique(array_column($filasStockBajo, 'id_producto')));
$LIMITE_STOCK = 8;

$ventasHoy = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM Ventas WHERE fecha_hora >= ? AND fecha_hora < ?");
$ventasHoy->execute([$inicioHoy, $finHoy]);
$totalVentas = $ventasHoy->fetchColumn();

// Sucursales con gerente (sin contar a los dados de baja) y ventas del día
$sucursales = $pdo->prepare("
    SELECT s.id_sucursal, s.nombre, s.estado,
           g.nombre AS gerente_nombre,
           COALESCE(v.total_ventas, 0) AS ventas_hoy
    FROM Sucursales s
    LEFT JOIN Usuarios g ON g.id_sucursal = s.id_sucursal AND g.id_rol = 2 AND g.estado <> 'Baja'
    LEFT JOIN (
        SELECT id_sucursal, SUM(total) AS total_ventas
        FROM Ventas WHERE fecha_hora >= ? AND fecha_hora < ?
        GROUP BY id_sucursal
    ) v ON v.id_sucursal = s.id_sucursal
    ORDER BY s.nombre
");
$sucursales->execute([$inicioHoy, $finHoy]);
$listaSucursales = $sucursales->fetchAll();
?>

<div class="page-header">
    <div>
        <h1><?= e(t('nav.panel')) ?></h1>
        <p><?= e(t('panel.subtitulo')) ?></p>
    </div>
</div>

<?php
// Ticket de corte: las sucursales con más ventas primero; el resto se suma en una sola línea.
$ordenadas = $listaSucursales;
// Empate en ventas (p. ej. temprano, sin ventas): las activas primero, para que la gráfica no abra una cerrada.
usort($ordenadas, fn($a, $b) => [(float) $b['ventas_hoy'], $b['estado'] === 'Activa'] <=> [(float) $a['ventas_hoy'], $a['estado'] === 'Activa']);
$lineasTicket = array_slice($ordenadas, 0, 6);
$restantes = array_slice($ordenadas, 6);
$sinGerente = count(array_filter($listaSucursales, fn($s) => !$s['gerente_nombre']));
// Inactivas que sí tienen gerente (las que no tienen ya salen en "sin gerente")
$inactivas = count(array_filter($listaSucursales, fn($s) => $s['gerente_nombre'] && $s['estado'] !== 'Activa'));
$pendientes = $bajoStock + $sinGerente + $inactivas;

// Gráfica de ganancias de una sucursal (la dibuja graficas.js); por defecto, la que más vendió hoy
require_once __DIR__ . '/metricas_ventas.php';
$idsSucursal = array_map('intval', array_column($listaSucursales, 'id_sucursal'));
$idGrafica = (int) ($_GET['sucursal'] ?? 0);
if (!in_array($idGrafica, $idsSucursal, true)) {
    $idGrafica = $idsSucursal ? (int) $ordenadas[0]['id_sucursal'] : 0;
}
$diasGrafica = ($_GET['dias'] ?? '') === '30' ? 30 : 7;
$graficas = null;
if ($idGrafica > 0) {
    $hastaGrafica = new DateTimeImmutable('today');
    $desdeGrafica = $hastaGrafica->modify('-' . ($diasGrafica - 1) . ' days');
    $tendencia = serieTendencia($pdo, $desdeGrafica, $hastaGrafica,
        'v.id_sucursal = ? AND v.fecha_hora >= ? AND v.fecha_hora < ?',
        [$idGrafica, $desdeGrafica->format('Y-m-d 00:00:00'), $hastaGrafica->modify('+1 day')->format('Y-m-d 00:00:00')],
        explode(',', t('panel.dias_cortos')), explode(',', t('panel.meses_cortos')));
    $graficas = [
        'textos'    => ['venta' => t('panel.grafica_venta'), 'ganancia' => t('panel.grafica_ganancia')],
        'tendencia' => $tendencia,
    ];
}
?>

<div class="hero">
    <div class="ticket">
        <div class="ticket__top">
            <b><?= e(t('panel.corte')) ?></b>
            <span><?= fecha(time()) ?></span>
        </div>
        <?php if (empty($listaSucursales)): ?>
            <p class="ticket__vacio"><?= e(t('panel.sin_sucursales')) ?></p>
        <?php else: ?>
            <?php foreach ($lineasTicket as $s): ?>
                <div class="ticket__row"><?= htmlspecialchars($s['nombre']) ?><i></i><em>$<?= number_format((float) $s['ventas_hoy'], 0, '.', ',') ?></em></div>
            <?php endforeach; ?>
            <?php if ($restantes): ?>
                <div class="ticket__row"><?= e(tn('panel.otras', count($restantes))) ?><i></i><em>$<?= number_format(array_sum(array_column($restantes, 'ventas_hoy')), 0, '.', ',') ?></em></div>
            <?php endif; ?>
        <?php endif; ?>
        <div class="ticket__total">
            <span><?= e(t('panel.total_dia')) ?><small><?= e(t('panel.iva_incluido')) ?></small></span>
            <b>$<?= number_format((float) $totalVentas, 0, '.', ',') ?></b>
        </div>
    </div>

    <div class="pend">
        <p class="section-title"><?= e(t('panel.para_atender')) ?></p>
        <?php if ($bajoStock > 0): ?>
            <details class="pend__it pend__it--lista">
                <summary>
                    <span class="pend__ic pend__ic--danger"><i class="ti ti-alert-triangle"></i></span>
                    <span class="pend__txt"><b><?= e(tn('panel.bajo_stock', $bajoStock)) ?></b><small><?= e(t('panel.bajo_stock_ayuda', ['n' => STOCK_UMBRAL_BAJO])) ?></small></span>
                    <span class="btn btn--sm"><?= e(t('panel.ver')) ?></span>
                </summary>
                <ul class="pend__filas">
                    <?php foreach (array_slice($filasStockBajo, 0, $LIMITE_STOCK) as $f): ?>
                        <li>
                            <span><?= e($f['producto']) ?><small><?= e($f['sucursal']) ?></small></span>
                            <em class="<?= (int) $f['cantidad'] < STOCK_UMBRAL_CRITICO ? 'is-critico' : '' ?>"><?= e(tn('panel.unidades', (int) $f['cantidad'])) ?></em>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($filasStockBajo) > $LIMITE_STOCK): ?>
                    <p class="pend__mas"><?= e(tn('panel.stock_mas', count($filasStockBajo) - $LIMITE_STOCK)) ?></p>
                <?php endif; ?>
            </details>
        <?php endif; ?>
        <?php if ($sinGerente > 0): ?>
            <a class="pend__it" href="gerentes.php">
                <span class="pend__ic pend__ic--warn"><i class="ti ti-user-off"></i></span>
                <span class="pend__txt"><b><?= e(tn('panel.sin_gerente', $sinGerente)) ?></b><small><?= e(tn('panel.sin_gerente_ayuda', $sinGerente)) ?></small></span>
                <span class="btn btn--primary btn--sm"><?= e(t('panel.asignar')) ?></span>
            </a>
        <?php endif; ?>
        <?php if ($inactivas > 0): ?>
            <a class="pend__it" href="sucursales.php">
                <span class="pend__ic pend__ic--warn"><i class="ti ti-building-store"></i></span>
                <span class="pend__txt"><b><?= e(tn('panel.inactivas', $inactivas)) ?></b><small><?= e(t('panel.inactivas_ayuda')) ?></small></span>
                <span class="btn btn--sm"><?= e(t('panel.ver')) ?></span>
            </a>
        <?php endif; ?>
        <?php if ($pendientes === 0): ?>
            <div class="pend__it pend__it--ok">
                <span class="pend__ic pend__ic--ok"><i class="ti ti-check"></i></span>
                <span class="pend__txt"><b><?= e(t('panel.en_orden')) ?></b><small><?= e(t('panel.en_orden_ayuda')) ?></small></span>
            </div>
        <?php endif; ?>
        <div class="pend__mini">
            <div class="stat-card"><p class="stat-card__label"><?= e(t('panel.sucursales_activas')) ?></p><p class="stat-card__value"><?= $numSucursales ?></p></div>
            <div class="stat-card"><p class="stat-card__label"><?= e(t('panel.gerentes_registrados')) ?></p><p class="stat-card__value"><?= $numGerentes ?></p></div>
        </div>
    </div>
</div>

<?php if ($graficas): ?>
<section class="grafica-panel">
    <div class="grafica-panel__cabecera">
        <h2 class="section-title"><?= e(t('panel.grafica_titulo')) ?></h2>
        <form method="GET" class="grafica-panel__filtros" onchange="this.submit()">
            <select name="sucursal" class="select" aria-label="<?= e(t('panel.grafica_sucursal')) ?>">
                <?php foreach ($listaSucursales as $s): ?>
                    <option value="<?= (int) $s['id_sucursal'] ?>" <?= (int) $s['id_sucursal'] === $idGrafica ? 'selected' : '' ?>><?= htmlspecialchars($s['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="dias" class="select" aria-label="<?= e(t('panel.grafica_periodo')) ?>">
                <option value="7" <?= $diasGrafica === 7 ? 'selected' : '' ?>><?= e(t('panel.grafica_7')) ?></option>
                <option value="30" <?= $diasGrafica === 30 ? 'selected' : '' ?>><?= e(t('panel.grafica_30')) ?></option>
            </select>
        </form>
    </div>
    <?php if (array_sum($graficas['tendencia']['neta']) <= 0): ?>
        <p class="grafica-panel__aviso"><?= e(t('panel.grafica_sin_ventas')) ?></p>
    <?php else: ?>
        <?php if (!array_filter($graficas['tendencia']['utilidad'], fn($v) => $v !== null)): ?>
            <p class="grafica-panel__aviso"><?= e(t('panel.grafica_sin_costo')) ?></p>
        <?php endif; ?>
        <div class="grafica-panel__lienzo"><canvas id="graficaTendencia" role="img" aria-label="<?= e(t('panel.grafica_titulo')) ?>"></canvas></div>
        <script type="application/json" id="datosGraficas"><?= json_encode($graficas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
        <script src="../gerente/js/vendor/chart.umd.min.js"></script>
        <script src="graficas.js?v=<?= filemtime(__DIR__ . '/graficas.js') ?>"></script>
    <?php endif; ?>
</section>
<?php endif; ?>

<div class="panel-acciones">
    <a href="sucursales.php#nueva" class="btn btn--primary"><i class="ti ti-plus"></i><?= e(t('suc.nueva')) ?></a>
    <a href="gerentes.php#nuevo" class="btn btn--primary"><i class="ti ti-user-plus"></i><?= e(t('ger.registrar')) ?></a>
</div>

<?php require 'footer.php'; ?>
