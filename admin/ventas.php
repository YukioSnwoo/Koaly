<?php
$esAjax = isset($_GET['ajax']);

if ($esAjax) {
    session_start();
    if (!isset($_SESSION['id_usuario']) || $_SESSION['id_rol'] !== 1) {
        http_response_code(403);
        exit;
    }
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/i18n.php';
    // Hora de México, como header.php: sin esto el refresco usaría la hora del servidor (UTC)
    // y las ventas de la noche se pasarían al día siguiente.
    date_default_timezone_set('America/Mexico_City');
    $pdo->exec("SET time_zone = '" . (new DateTimeImmutable())->format('P') . "'");
} else {
    require 'header.php';
    require 'sidebar.php';
}

require_once __DIR__ . '/metricas_ventas.php';

// Filtros: la sucursal es un id o vacío; la fecha, un día real AAAA-MM-DD (si no, hoy).
// Validarlos evita que se pinten tal cual en la página (XSS) y los errores con ?x[]=.
$fSucursal = $_GET['sucursal'] ?? '';
$fSucursal = is_string($fSucursal) && ctype_digit($fSucursal) ? $fSucursal : '';
$fFecha = $_GET['fecha'] ?? '';
$dFecha = is_string($fFecha) ? DateTimeImmutable::createFromFormat('!Y-m-d', $fFecha) : false;
$fFecha = $dFecha && $dFecha->format('Y-m-d') === $fFecha ? $fFecha : date('Y-m-d');

/** Condición del día (por rango, para usar el índice de fecha_hora) y de la sucursal. */
function condicionVentas(string $fFecha, string $fSucursal): array
{
    $desde = new DateTimeImmutable($fFecha);
    $where = 'v.fecha_hora >= ? AND v.fecha_hora < ?';
    $params = [$desde->format('Y-m-d 00:00:00'), $desde->modify('+1 day')->format('Y-m-d 00:00:00')];
    if ($fSucursal !== '') {
        $where .= ' AND v.id_sucursal = ?';
        $params[] = (int) $fSucursal;
    }
    return [$where, $params];
}

/** KPIs con las mismas reglas que Reportes y el panel (venta neta, sin IVA). */
function obtenerStatsVentas(PDO $pdo, string $fFecha, string $fSucursal): array
{
    [$where, $params] = condicionVentas($fFecha, $fSucursal);
    $m = metricasVentas($pdo, $where, $params);
    return [
        'total_ventas' => $m['venta_neta'],
        'ticket_promedio' => $m['ticket'],
        'num_transacciones' => $m['num_ventas'],
    ];
}

function obtenerVentas(PDO $pdo, string $fFecha, string $fSucursal): array
{
    $sql = "SELECT v.id_venta, s.nombre AS sucursal,
                   u.nombre AS cajero, v.fecha_hora, mp.nombre_metodo, v.total
            FROM Ventas v
            INNER JOIN Sucursales s ON s.id_sucursal = v.id_sucursal
            INNER JOIN Usuarios u ON u.id_usuario = v.id_cajero
            INNER JOIN Metodos_Pago mp ON mp.id_metodo_pago = v.id_metodo_pago
            WHERE ";
    [$where, $params] = condicionVentas($fFecha, $fSucursal);
    $sql .= $where . " ORDER BY v.fecha_hora DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function renderFilasVentas(array $ventas): string
{
    if (empty($ventas)) {
        return '<tr><td colspan="6" style="color:var(--text-muted);text-align:center">' . e(t('ventas.vacio')) . '</td></tr>';
    }

    $html = '';
    foreach ($ventas as $v) {
        $html .= '<tr>'
            . '<td>#' . str_pad((string) $v['id_venta'], 5, '0', STR_PAD_LEFT) . '</td>'
            . '<td style="color:var(--text-secondary)">' . htmlspecialchars($v['sucursal']) . '</td>'
            . '<td style="color:var(--text-secondary)">' . htmlspecialchars($v['cajero']) . '</td>'
            . '<td style="color:var(--text-secondary)">' . date('H:i', strtotime($v['fecha_hora'])) . '</td>'
            . '<td style="color:var(--text-secondary)">' . e(tValor('metodo_pago', $v['nombre_metodo'])) . '</td>'
            . '<td style="text-align:right">$' . number_format((float) $v['total'], 2) . '</td>'
            . '</tr>';
    }

    return $html;
}

$stats = obtenerStatsVentas($pdo, $fFecha, $fSucursal);
$ventas = obtenerVentas($pdo, $fFecha, $fSucursal);

if ($esAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'total_ventas' => number_format($stats['total_ventas'], 0, '.', ','),
        'ticket_promedio' => number_format($stats['ticket_promedio'], 0, '.', ','),
        'num_transacciones' => (int) $stats['num_transacciones'],
        'filas' => renderFilasVentas($ventas),
    ]);
    exit;
}

// Todas las sucursales: las inactivas también tienen ventas que se pueden consultar
$sucursales = $pdo->query("SELECT id_sucursal, nombre, estado FROM Sucursales ORDER BY estado <> 'Activa', nombre")->fetchAll();
?>

<div class="page-header">
    <div>
        <h1><?= e(t('nav.ventas')) ?></h1>
        <p><?= e(t('ventas.subtitulo')) ?> <span id="ventasActualizado" style="color:var(--text-muted);font-size:.85em"></span></p>
    </div>
</div>

<div class="stats-grid stats-grid--3" style="margin-top:1rem">
    <div class="stat-card">
        <p class="stat-card__label"><?= e(t('ventas.kpi_ventas')) ?></p>
        <p class="stat-card__value">$<span id="ventasHoyValor"><?= number_format($stats['total_ventas'], 0, '.', ',') ?></span></p>
    </div>
    <div class="stat-card">
        <p class="stat-card__label"><?= e(t('ventas.kpi_ticket')) ?></p>
        <p class="stat-card__value">$<span id="ticketPromedioValor"><?= number_format($stats['ticket_promedio'], 0, '.', ',') ?></span></p>
    </div>
    <div class="stat-card">
        <p class="stat-card__label"><?= e(t('ventas.kpi_transacciones')) ?></p>
        <p class="stat-card__value"><span id="transaccionesHoyValor"><?= $stats['num_transacciones'] ?></span></p>
    </div>
</div>

<div class="filters">
    <form method="GET" id="formFiltrosVentas" style="display:flex;gap:8px;flex-wrap:wrap;width:100%">
        <select name="sucursal" class="select">
            <option value=""><?= e(t('comun.todas_sucursales')) ?></option>
            <?php foreach ($sucursales as $s): ?>
                <option value="<?= $s['id_sucursal'] ?>" <?= $fSucursal == $s['id_sucursal'] ? 'selected' : '' ?>><?= htmlspecialchars($s['estado'] === 'Activa' ? $s['nombre'] : $s['nombre'] . ' (' . t('estado_sucursal.Inactiva') . ')') ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="fecha" class="input" value="<?= e($fFecha) ?>" max="<?= date('Y-m-d') ?>">
        <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('comun.filtrar')) ?></button>
    </form>
</div>

<div class="table-wrap">
    <table class="table">
        <thead><tr>
            <th><?= e(t('ventas.col_folio')) ?></th><th><?= e(t('comun.sucursal')) ?></th><th><?= e(t('comun.cajero')) ?></th><th><?= e(t('ventas.col_hora')) ?></th><th><?= e(t('ventas.col_pago')) ?></th><th><?= e(t('ventas.col_total')) ?></th>
        </tr></thead>
        <tbody id="tblVentasBody"><?= renderFilasVentas($ventas) ?></tbody>
    </table>
</div>

<script>
(function () {
    const tbody = document.getElementById('tblVentasBody');
    const indicador = document.getElementById('ventasActualizado');
    const valorVentasHoy = document.getElementById('ventasHoyValor');
    const valorTicketPromedio = document.getElementById('ticketPromedioValor');
    const valorTransacciones = document.getElementById('transaccionesHoyValor');
    const INTERVALO_MS = 8000;
    let temporizador = null;

    function urlActual() {
        const params = new URLSearchParams(new FormData(document.getElementById('formFiltrosVentas')));
        params.set('ajax', '1');
        return 'ventas.php?' + params.toString();
    }

    async function refrescar() {
        try {
            const res = await fetch(urlActual(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) return;
            const datos = await res.json();
            tbody.innerHTML = datos.filas;
            valorVentasHoy.textContent = datos.total_ventas;
            valorTicketPromedio.textContent = datos.ticket_promedio;
            valorTransacciones.textContent = datos.num_transacciones;
            if (indicador) {
                const ahora = new Date();
                indicador.textContent = '· ' + tj('actualizado', { hora: ahora.toLocaleTimeString(document.documentElement.lang) });
            }
        } catch (e) {
            // Silencioso: se reintenta en el siguiente ciclo
        }
    }

    function iniciar() {
        detener();
        temporizador = setInterval(refrescar, INTERVALO_MS);
    }

    function detener() {
        if (temporizador) clearInterval(temporizador);
        temporizador = null;
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            detener();
        } else {
            refrescar();
            iniciar();
        }
    });

    iniciar();
})();
</script>

<?php require 'footer.php'; ?>
