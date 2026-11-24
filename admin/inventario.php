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
    date_default_timezone_set('America/Mexico_City');
    $pdo->exec("SET time_zone = '" . (new DateTimeImmutable())->format('P') . "'");
} else {
    ob_start();
    require 'header.php';
    require 'sidebar.php';
    require_once __DIR__ . '/csrf.php';
    require_once __DIR__ . '/solicitudes_comun.php';
}

$vista = ($_GET['vista'] ?? '') === 'solicitudes' ? 'solicitudes' : 'catalogo';
$error = '';
$exito = '';
$reabrir = null; // tras un error: reabre el modal con lo que el admin había escrito

/* ------------------------------------------------------------
   Solicitudes de productos del gerente: aceptar, rechazar o editar.
   El catálogo lo controla solo el admin (issue #36). Si el admin
   edita, la solicitud vuelve al gerente (estado Devuelta) con los
   cambios marcados; la lógica común está en solicitudes_comun.php.
   ------------------------------------------------------------ */
// Los errores se lanzan con una clave corta (las de solicitudes_comun.php y las
// de aquí); el texto para el admin está en lang/*.php como sol_error.<clave>.

if (!$esAjax && !empty($_SESSION['flash_inv'])) {
    $exito = $_SESSION['flash_inv'];
    unset($_SESSION['flash_inv']);
}

if (!$esAjax && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $idSolicitud = (int) ($_POST['id_solicitud'] ?? 0);
    $idAdmin = (int) $admin['id_usuario'];
    $imagenNueva = null; // se borra si el guardado falla

    try {
        if (!csrfValido()) {
            throw new RuntimeException(t('error.formulario_expirado'));
        }
        if (!in_array($action, ['aprobar_agregar', 'aprobar_eliminar', 'rechazar', 'editar_devolver'], true)) {
            throw new RuntimeException('accion');
        }

        // Lo que escribe el admin se valida antes de bloquear la solicitud
        if ($action === 'rechazar') {
            $motivo = trim($_POST['motivo_rechazo'] ?? '');
            if ($motivo === '') {
                throw new RuntimeException('motivo');
            }
        } elseif ($action === 'editar_devolver') {
            // El proveedor es del gerente: el admin no lo cambia
            $nuevos = leerFichaSolicitud($pdo, $_POST);
            $nota = trim($_POST['nota'] ?? '');
            if ($nota === '') {
                throw new RuntimeException('nota');
            }
        }

        $pdo->beginTransaction();

        $sol = leerSolicitudBloqueada($pdo, $idSolicitud);
        if ($sol['estado'] !== 'Pendiente') {
            throw new RuntimeException('turno');
        }
        $esEliminar = ($sol['tipo'] ?? 'Agregar') === 'Eliminar';

        if ($action === 'rechazar') {
            $stmt = $pdo->prepare("UPDATE Solicitudes_Productos SET estado = 'Rechazada', motivo_rechazo = ?, resuelto_en = NOW(), resuelto_por = ?, actualizado_en = NOW() WHERE id_solicitud = ?");
            $stmt->execute([$motivo, $idAdmin, $idSolicitud]);
            registrarHistorialSolicitud($pdo, $idSolicitud, $idAdmin, 'Admin', 'Rechazada', [], $motivo);
            $mensaje = t('sol.ok.rechazada');

        } elseif ($action === 'aprobar_eliminar') {
            if (!$esEliminar || empty($sol['id_producto'])) {
                throw new RuntimeException('no_es_eliminar');
            }
            // Baja lógica: conserva ventas e inventario históricos.
            $pdo->prepare("UPDATE Productos SET estado = 'Descontinuado', modificado_en = NOW() WHERE id_producto = ?")
                ->execute([$sol['id_producto']]);
            $stmt = $pdo->prepare("UPDATE Solicitudes_Productos SET estado = 'Aprobada', resuelto_en = NOW(), resuelto_por = ?, actualizado_en = NOW() WHERE id_solicitud = ?");
            $stmt->execute([$idAdmin, $idSolicitud]);
            registrarHistorialSolicitud($pdo, $idSolicitud, $idAdmin, 'Admin', 'Aprobada');
            $mensaje = t('sol.ok.baja');

        } elseif ($action === 'aprobar_agregar') { // el admin acepta la solicitud tal como está
            if ($esEliminar) {
                throw new RuntimeException('no_es_agregar');
            }
            [$idCreado, $reactivado] = crearProductoDesdeSolicitud($pdo, $sol);
            marcarSolicitudAprobada($pdo, $idSolicitud, $idCreado, $idAdmin);
            registrarHistorialSolicitud($pdo, $idSolicitud, $idAdmin, 'Admin', 'Aprobada');
            $mensaje = t($reactivado ? 'sol.ok.reactivado' : 'sol.ok.agregado', ['id' => $idCreado]);

        } else { // editar_devolver: los cambios regresan al gerente para que los apruebe
            if ($esEliminar) {
                throw new RuntimeException('editar_eliminar');
            }
            $imagenNueva = guardarImagenSolicitud($_FILES['imagen'] ?? []);
            if ($imagenNueva !== null) {
                $nuevos['imagen'] = $imagenNueva;
            }
            $cambios = diferenciasSolicitud($sol, $nuevos, CAMPOS_FICHA_SOLICITUD);
            if (!$cambios) {
                throw new RuntimeException('sin_cambios');
            }
            actualizarSolicitud($pdo, $idSolicitud, $cambios, 'Devuelta');
            registrarHistorialSolicitud($pdo, $idSolicitud, $idAdmin, 'Admin', 'Editada', $cambios, $nota);
            $mensaje = t('sol.ok.devuelta');
        }

        $pdo->commit();
        $_SESSION['flash_inv'] = $mensaje;
        header('Location: inventario.php?vista=solicitudes');
        exit;
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        borrarImagenSolicitud($imagenNueva);
        $clave = 'sol_error.' . $e->getMessage();
        $error = t($clave);
        if ($error === $clave) { // no era una clave: el mensaje ya viene traducido
            $error = $e->getMessage();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        borrarImagenSolicitud($imagenNueva);
        error_log('inventario.php: ' . $e->getMessage());
        $error = t('error.guardar');
    }

    if ($error !== '') {
        $vista = 'solicitudes';
        $reabrir = [
            'action' => $action,
            'id'     => $idSolicitud,
            'motivo' => (string) ($_POST['motivo_rechazo'] ?? ''),
            'nota'   => (string) ($_POST['nota'] ?? ''),
            'campos' => [
                'nombre_producto' => (string) ($_POST['nombre_producto'] ?? ''),
                'descripcion'     => (string) ($_POST['descripcion'] ?? ''),
                'id_categoria'    => (string) ($_POST['id_categoria'] ?? ''),
                'precio_sugerido' => (string) ($_POST['precio_sugerido'] ?? ''),
            ],
        ];
    }
}

// Filtros. $fSucursal solo lo usa la bandeja de solicitudes: el catálogo no depende de sucursales.
$fSucursal = $_GET['sucursal'] ?? '';
$fCategoria = $_GET['categoria'] ?? '';
$fBuscar = trim($_GET['buscar'] ?? '');
const ESTADOS_PRODUCTO = [
    'Activo'        => 'badge--success',
    'Proximamente'  => 'badge--warning',
    'Descontinuado' => 'badge--danger',
];
$fEstadoProducto = isset(ESTADOS_PRODUCTO[$_GET['estado_producto'] ?? '']) ? $_GET['estado_producto'] : '';

// Catálogo de la empresa: todos los productos que una sucursal puede manejar (tabla Productos).
// Lo que cada sucursal tiene y cuánto, lo ve su gerente; aquí no se mezcla.
function obtenerCatalogo(PDO $pdo, string $fCategoria, string $fEstado, string $fBuscar): array
{
    $sql = "
        SELECT p.id_producto, p.codigo, p.nombre AS producto, p.descripcion, p.imagen, p.precio, p.estado,
               p.creado_en, c.nombre_categoria AS categoria,
               COUNT(ip.id_sucursal) AS num_sucursales,
               MIN(ip.precio_venta) AS precio_min, MAX(ip.precio_venta) AS precio_max
        FROM Productos p
        LEFT JOIN Categorias c ON c.id_categoria = p.id_categoria
        -- Solo para contar en qué sucursales se vende: el catálogo no muestra existencias
        LEFT JOIN Inventario_Sucursal ip ON ip.id_producto = p.id_producto
        WHERE 1=1
    ";
    $params = [];

    if ($fCategoria !== '') {
        $sql .= " AND p.id_categoria = ?";
        $params[] = $fCategoria;
    }
    if ($fEstado !== '') {
        $sql .= " AND p.estado = ?";
        $params[] = $fEstado;
    }
    if ($fBuscar !== '') {
        $sql .= " AND (p.nombre LIKE ? OR p.codigo LIKE ?)";
        $like = '%' . addcslashes($fBuscar, '%_\\') . '%';
        array_push($params, $like, $like);
    }

    $sql .= " GROUP BY p.id_producto ORDER BY p.nombre";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** "$15.00" o, si las sucursales lo venden a precios distintos, "$15.00 – $18.00". */
function rangoPrecio(?string $min, ?string $max): string
{
    $fmt = fn($v) => '$' . number_format((float) $v, 2, '.', ',');
    return (float) $min === (float) $max ? $fmt($min) : $fmt($min) . ' – ' . $fmt($max);
}

function renderFilasCatalogo(array $productos, int $totalSucursales): string
{
    if (empty($productos)) {
        return '<tr><td colspan="7" style="color:var(--text-muted);text-align:center">' . e(t('inv.vacio')) . '</td></tr>';
    }

    $html = '';
    foreach ($productos as $p) {
        $badge = ESTADOS_PRODUCTO[$p['estado']] ?? 'badge--muted';

        // Miniatura, o las iniciales del producto si no tiene imagen
        if (!empty($p['imagen'])) {
            $miniatura = '<img class="cat-prod__img" src="../' . e($p['imagen']) . '" alt="" loading="lazy">';
        } else {
            $ini = '';
            foreach (array_slice(preg_split('/\s+/', trim($p['producto'])), 0, 2) as $palabra) {
                $ini .= mb_strtoupper(mb_substr($palabra, 0, 1));
            }
            $miniatura = '<span class="cat-prod__img" aria-hidden="true">' . e($ini ?: '?') . '</span>';
        }
        $detalle = e($p['codigo']) . ($p['descripcion'] ? ' · ' . e($p['descripcion']) : '');

        $num = (int) $p['num_sucursales'];
        $sucursales = $num > 0
            ? e(t('inv.n_de_sucursales', ['n' => $num, 'total' => $totalSucursales]))
            : '<span style="color:var(--text-muted)">' . e(t('inv.en_ninguna')) . '</span>';
        $precioTiendas = $num > 0
            ? rangoPrecio($p['precio_min'], $p['precio_max'])
            : '<span style="color:var(--text-muted)">—</span>';

        $html .= '<tr>'
            . '<td><div class="cat-prod">' . $miniatura
            . '<div class="cat-prod__txt"><b>' . e($p['producto']) . '</b>'
            . '<small title="' . e($p['descripcion'] ?? '') . '">' . $detalle . '</small></div></div></td>'
            . '<td style="color:var(--text-secondary)">' . e(tValor('categoria', $p['categoria'], t('comun.sin_categoria'))) . '</td>'
            . '<td class="cat-num">$' . number_format((float) $p['precio'], 2, '.', ',') . '</td>'
            . '<td class="cat-num">' . $precioTiendas . '</td>'
            . '<td>' . $sucursales . '</td>'
            . '<td style="color:var(--text-secondary);white-space:nowrap">' . ($p['creado_en'] ? e(fecha((string) $p['creado_en'], false)) : '—') . '</td>'
            . '<td><span class="badge ' . $badge . '">' . e(tValor('estado_producto', $p['estado'])) . '</span></td>'
            . '</tr>';
    }

    return $html;
}

$productos = obtenerCatalogo($pdo, $fCategoria, $fEstadoProducto, $fBuscar);
$totalSucursales = (int) $pdo->query("SELECT COUNT(*) FROM Sucursales")->fetchColumn();

if ($esAjax) {
    header('Content-Type: text/html; charset=utf-8');
    echo renderFilasCatalogo($productos, $totalSucursales);
    exit;
}

// Listados para filtros
// Todas las sucursales, no solo las activas: una inactiva (p. ej. sin gerente) conserva su
// inventario y sus solicitudes, que se listan en "Todas" y también deben poder filtrarse.
$sucursales = $pdo->query("SELECT id_sucursal, nombre, estado FROM Sucursales ORDER BY estado <> 'Activa', nombre")->fetchAll();
foreach ($sucursales as &$s) {
    $s['etiqueta'] = $s['estado'] === 'Activa' ? $s['nombre'] : $s['nombre'] . ' (' . t('estado_sucursal.Inactiva') . ')';
}
unset($s);
$categorias = $pdo->query("SELECT id_categoria, nombre_categoria FROM Categorias ORDER BY nombre_categoria")->fetchAll();

// Solicitudes que esperan al admin. El botón "Solicitudes" se pinta según cuántas hay:
// amarillo 1–3, rojo 4 o más (con 10 o más también se ilumina "Inventario global").
$totalPendientes = contarSolicitudesParaAdmin($pdo);
$claseAvisoSolicitudes = [
    'aviso'   => 'btn--aviso',
    'alerta'  => 'btn--alerta',
    'critico' => 'btn--alerta',
][nivelAvisoSolicitudes($totalPendientes)] ?? '';

$estadosSolicitud = [
    'Pendiente' => [t('sol.estado.Pendiente'), 'badge--warning'],
    'Devuelta'  => [t('sol.estado.Devuelta'), 'badge--muted'],
    'Aprobada'  => [t('sol.estado.Aprobada'), 'badge--success'],
    'Rechazada' => [t('sol.estado.Rechazada'), 'badge--danger'],
    'Cancelada' => [t('sol.estado.Cancelada'), 'badge--muted'],
];

// Bandeja de solicitudes (filtros por estado, tipo y sucursal)
if ($vista === 'solicitudes') {
    $fEstado = $_GET['estado'] ?? 'Pendiente';
    if ($fEstado !== '' && !isset($estadosSolicitud[$fEstado])) {
        $fEstado = 'Pendiente';
    }
    $fTipo = in_array($_GET['tipo'] ?? '', ['Agregar', 'Eliminar'], true) ? $_GET['tipo'] : '';

    $sql = "
        SELECT s.*, su.nombre AS sucursal, u.nombre AS solicitante, c.nombre_categoria
        FROM Solicitudes_Productos s
        INNER JOIN Sucursales su ON su.id_sucursal = s.id_sucursal
        INNER JOIN Usuarios u ON u.id_usuario = s.id_usuario
        LEFT JOIN Categorias c ON c.id_categoria = s.id_categoria
        WHERE 1=1
    ";
    $params = [];
    if ($fEstado !== '') { $sql .= " AND s.estado = ?"; $params[] = $fEstado; }
    if ($fTipo !== '')   { $sql .= " AND s.tipo = ?";   $params[] = $fTipo; }
    if ($fSucursal !== '') { $sql .= " AND s.id_sucursal = ?"; $params[] = $fSucursal; }
    $sql .= " ORDER BY (s.estado = 'Pendiente') DESC, s.creado_en DESC LIMIT 100";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $solicitudes = $stmt->fetchAll();
    $historiales = historialSolicitudes($pdo, array_column($solicitudes, 'id_solicitud'));

    // Valor legible de un campo de la ficha (también para "antes" de un cambio)
    $nombresCategoria = array_column($categorias, 'nombre_categoria', 'id_categoria');
    $valorFicha = static function (string $campo, $valor) use ($nombresCategoria): string {
        if ($valor === null || $valor === '') {
            return '—';
        }
        return match ($campo) {
            'id_categoria'    => tValor('categoria', $nombresCategoria[(int) $valor] ?? null, t('comun.sin_categoria')),
            'precio_sugerido' => '$' . number_format((float) $valor, 2),
            default           => (string) $valor,
        };
    };
    $etiquetasCampo = [];
    foreach (array_merge(CAMPOS_FICHA_SOLICITUD, CAMPOS_PROVEEDOR_SOLICITUD) as $campo) {
        $etiquetasCampo[$campo] = t('sol.campo.' . $campo);
    }
    $inicialesProducto = static function (string $nombre): string {
        $ini = '';
        foreach (array_slice(preg_split('/\s+/', trim($nombre)), 0, 2) as $palabra) {
            $ini .= mb_strtoupper(mb_substr($palabra, 0, 1));
        }
        return $ini ?: '?';
    };

    // Posibles duplicados del catálogo para cada alta pendiente
    $similares = [];
    $stmtSim = $pdo->prepare("SELECT nombre FROM Productos WHERE nombre LIKE ? LIMIT 3");
    foreach ($solicitudes as $s) {
        if ($s['estado'] === 'Pendiente' && ($s['tipo'] ?? 'Agregar') === 'Agregar') {
            $stmtSim->execute(['%' . addcslashes($s['nombre_producto'], '%_\\') . '%']);
            $similares[$s['id_solicitud']] = $stmtSim->fetchAll(PDO::FETCH_COLUMN);
        }
    }
}
?>

<div class="page-header">
    <div>
        <h1><?= e(t('nav.inventario')) ?></h1>
        <?php if ($vista === 'catalogo'): ?>
            <p><?= e(t('inv.subtitulo')) ?> <span id="inventarioActualizado" style="color:var(--text-muted);font-size:.85em"></span></p>
        <?php else: ?>
            <p><?= e(t('inv.subtitulo_solicitudes')) ?></p>
        <?php endif; ?>
    </div>
</div>

<div class="vista-tabs">
    <a href="inventario.php" class="btn btn--sm <?= $vista === 'catalogo' ? 'btn--primary is-activo' : 'btn--ghost' ?>">
        <i class="ti ti-package"></i><?= e(t('inv.tab_catalogo')) ?>
    </a>
    <a href="inventario.php?vista=solicitudes"
       class="btn btn--sm <?= $claseAvisoSolicitudes ?: ($vista === 'solicitudes' ? 'btn--primary' : 'btn--ghost') ?> <?= $vista === 'solicitudes' ? 'is-activo' : '' ?>"
       <?= $totalPendientes > 0 ? 'title="' . e(tn('inv.n_por_revisar', $totalPendientes)) . '"' : '' ?>>
        <i class="ti ti-inbox"></i><?= e(t('inv.tab_solicitudes')) ?>
        <?php if ($totalPendientes > 0): ?><span class="btn__conteo"><?= $totalPendientes ?></span><?php endif; ?>
    </a>
</div>

<?php if ($exito !== ''): ?>
    <div style="margin-top:1rem;padding:10px 14px;border-radius:var(--radius-lg);background:var(--bg-success);color:var(--text-success)"><?= htmlspecialchars($exito) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div style="margin-top:1rem;padding:10px 14px;border-radius:var(--radius-lg);background:var(--bg-danger);color:var(--text-danger)"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($vista === 'catalogo'): ?>
<div class="filters" style="margin-top:1rem">
    <form method="GET" id="formFiltrosInventario" style="display:flex;gap:8px;flex-wrap:wrap;width:100%">
        <input type="text" name="buscar" class="input" placeholder="<?= e(t('inv.buscar')) ?>" value="<?= htmlspecialchars($fBuscar) ?>" style="flex:1;min-width:160px">
        <select name="categoria" class="select">
            <option value=""><?= e(t('inv.todas_categorias')) ?></option>
            <?php foreach ($categorias as $c): ?>
                <option value="<?= $c['id_categoria'] ?>" <?= $fCategoria == $c['id_categoria'] ? 'selected' : '' ?>><?= e(tValor('categoria', $c['nombre_categoria'])) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="estado_producto" class="select">
            <option value=""><?= e(t('inv.todos_estados')) ?></option>
            <?php foreach (ESTADOS_PRODUCTO as $estado => $_): ?>
                <option value="<?= $estado ?>" <?= $fEstadoProducto === $estado ? 'selected' : '' ?>><?= e(tValor('estado_producto', $estado)) ?></option>
            <?php endforeach; ?>
        </select>
        <?php // Sin botón "Filtrar": la búsqueda, la categoría y el estado se aplican solos ?>
    </form>
</div>

<div class="table-wrap">
    <table class="table" id="tblInventario">
        <thead><tr>
            <th><?= e(t('comun.producto')) ?></th><th><?= e(t('comun.categoria')) ?></th><th class="cat-num"><?= e(t('inv.col_precio')) ?></th><th class="cat-num"><?= e(t('inv.col_precio_tiendas')) ?></th><th><?= e(t('inv.col_sucursales')) ?></th><th><?= e(t('inv.col_alta')) ?></th><th><?= e(t('comun.estado')) ?></th>
        </tr></thead>
        <tbody id="tblInventarioBody"><?= renderFilasCatalogo($productos, $totalSucursales) ?></tbody>
    </table>
</div>

<script>
(function () {
    const tbody = document.getElementById('tblInventarioBody');
    const indicador = document.getElementById('inventarioActualizado');
    const INTERVALO_MS = 8000;
    let temporizador = null;

    function urlActual() {
        const params = new URLSearchParams(new FormData(document.getElementById('formFiltrosInventario')));
        params.set('ajax', '1');
        return 'inventario.php?' + params.toString();
    }

    const form = document.getElementById('formFiltrosInventario');
    let peticion = null;

    async function refrescar() {
        // Cancela la petición anterior: solo cuenta la respuesta más reciente.
        if (peticion) peticion.abort();
        peticion = new AbortController();
        try {
            const res = await fetch(urlActual(), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: peticion.signal });
            if (!res.ok) return;
            tbody.innerHTML = await res.text();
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

    // Búsqueda en vivo: filtra mientras se escribe (con una pausa breve para no saturar).
    let espera = null;
    form.elements['buscar'].addEventListener('input', () => {
        clearTimeout(espera);
        espera = setTimeout(refrescar, 250);
    });
    form.elements['estado_producto'].addEventListener('change', refrescar);
    form.elements['categoria'].addEventListener('change', refrescar);
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        refrescar();
    });

    iniciar();
})();
</script>

<?php else: ?>
<div class="filters" style="margin-top:1rem">
    <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;width:100%" onchange="this.submit()">
        <input type="hidden" name="vista" value="solicitudes">
        <select name="estado" class="select">
            <?php foreach ($estadosSolicitud as $v => [$txt]): ?>
                <option value="<?= $v ?>" <?= $fEstado === $v ? 'selected' : '' ?>><?= e($txt) ?></option>
            <?php endforeach; ?>
            <option value="" <?= $fEstado === '' ? 'selected' : '' ?>><?= e(t('sol.filtro_todas')) ?></option>
        </select>
        <select name="tipo" class="select">
            <option value=""><?= e(t('sol.filtro_tipos')) ?></option>
            <option value="Agregar" <?= $fTipo === 'Agregar' ? 'selected' : '' ?>><?= e(t('sol.filtro_agregar')) ?></option>
            <option value="Eliminar" <?= $fTipo === 'Eliminar' ? 'selected' : '' ?>><?= e(t('sol.filtro_eliminar')) ?></option>
        </select>
        <select name="sucursal" class="select">
            <option value=""><?= e(t('comun.todas_sucursales')) ?></option>
            <?php foreach ($sucursales as $s): ?>
                <option value="<?= $s['id_sucursal'] ?>" <?= $fSucursal == $s['id_sucursal'] ? 'selected' : '' ?>><?= htmlspecialchars($s['etiqueta']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php if (empty($solicitudes)): ?>
    <div class="table-wrap solicitudes-vacio"><?= e(t('sol.vacio')) ?></div>
<?php else: ?>
<div class="solicitudes-grid">
    <?php foreach ($solicitudes as $s):
        $id = (int) $s['id_solicitud'];
        $esEliminar = ($s['tipo'] ?? 'Agregar') === 'Eliminar';
        [$textoEstado, $claseEstado] = $estadosSolicitud[$s['estado']] ?? [$s['estado'], ''];
        $edicion = ultimaEdicionSolicitud($historiales[$id] ?? []);
        // Cambios del gerente que el admin aún no revisa: la ficha va en amarillo
        $cambiosGerente = $s['estado'] === 'Pendiente' && $edicion !== null && $edicion['rol'] === 'Gerente';
    ?>
        <article class="solicitud-ficha <?= $cambiosGerente ? 'solicitud-ficha--cambios' : '' ?>" data-abrir-ficha="<?= $id ?>">
            <div class="solicitud-ficha__imagen">
                <?php if (!empty($s['imagen'])): ?>
                    <img src="../<?= htmlspecialchars($s['imagen']) ?>" alt="" loading="lazy">
                <?php else: ?>
                    <span class="solicitud-ficha__iniciales" aria-hidden="true"><?= htmlspecialchars($inicialesProducto($s['nombre_producto'])) ?></span>
                <?php endif; ?>
                <div class="solicitud-ficha__badges">
                    <span class="badge <?= $claseEstado ?>"><?= htmlspecialchars($textoEstado) ?></span>
                    <?php if ($esEliminar): ?><span class="badge badge--danger"><?= e(t('sol.tipo_eliminar')) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="solicitud-ficha__cuerpo">
                <h3 class="solicitud-ficha__nombre"><?= htmlspecialchars($s['nombre_producto']) ?></h3>
                <?php if (!$esEliminar): ?>
                    <p class="solicitud-ficha__meta">
                        <?= e(tValor('categoria', $s['nombre_categoria'], t('comun.sin_categoria'))) ?>
                        · <strong>$<?= number_format((float) $s['precio_sugerido'], 2) ?></strong>
                    </p>
                <?php endif; ?>
                <p class="solicitud-ficha__meta">
                    <i class="ti ti-building-store"></i><?= htmlspecialchars($s['sucursal']) ?> · <?= htmlspecialchars($s['solicitante']) ?>
                    · <?= e(fecha($s['creado_en'])) ?>
                </p>
                <?php if (!empty($similares[$id])): ?>
                    <p class="aviso-duplicado"><i class="ti ti-alert-triangle"></i><?= e(t('sol.posible_duplicado', ['nombres' => implode(', ', $similares[$id])])) ?></p>
                <?php endif; ?>
                <?php if ($cambiosGerente): ?>
                    <div class="chips-cambio">
                        <span class="chips-cambio__titulo"><?= e(t('sol.gerente_cambio')) ?></span>
                        <?php foreach (array_keys($edicion['cambios']) as $campo): ?>
                            <span class="chip-cambio"><?= htmlspecialchars($etiquetasCampo[$campo] ?? $campo) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php $textoNota = $cambiosGerente && !empty($edicion['nota']) ? $edicion['nota'] : ($s['justificacion'] ?? ''); ?>
                <?php if ($textoNota !== ''): ?>
                    <p class="solicitud-ficha__justificacion">“<?= htmlspecialchars($textoNota) ?>”</p>
                <?php endif; ?>
                <?php if ($s['estado'] === 'Rechazada' && !empty($s['motivo_rechazo'])): ?>
                    <p class="solicitud-ficha__meta" style="color:var(--text-danger)"><?= e(t('sol.rechazo', ['motivo' => $s['motivo_rechazo']])) ?></p>
                <?php elseif ($s['estado'] === 'Cancelada' && !empty($s['motivo_rechazo'])): ?>
                    <p class="solicitud-ficha__meta"><?= e(t('sol.motivo_gerente', ['motivo' => $s['motivo_rechazo']])) ?></p>
                <?php elseif ($s['estado'] === 'Aprobada' && !empty($s['id_producto_creado'])): ?>
                    <p class="solicitud-ficha__meta" style="color:var(--text-success)"><?= e(t('sol.en_catalogo', ['id' => (int) $s['id_producto_creado']])) ?></p>
                <?php endif; ?>
                <div class="solicitud-ficha__pie">
                    <?php if ($s['estado'] === 'Pendiente'): ?>
                        <button type="button" class="btn btn--primary btn--sm" onclick="abrirFicha(<?= $id ?>)"><i class="ti ti-eye-check"></i><?= e(t('sol.revisar')) ?></button>
                    <?php else: ?>
                        <button type="button" class="btn btn--ghost btn--sm" onclick="abrirFicha(<?= $id ?>)"><i class="ti ti-eye"></i><?= e(t('sol.ver_ficha')) ?></button>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ============================================================
     Ficha de cada solicitud. El mismo formulario sirve para ver y editar:
     en modo "ver" los campos están deshabilitados y se leen como texto.
     Lo que cambió en la última edición va en amarillo.
     ============================================================ -->
<?php foreach ($solicitudes as $s):
    $id = (int) $s['id_solicitud'];
    $esEliminar = ($s['tipo'] ?? 'Agregar') === 'Eliminar';
    [$textoEstado, $claseEstado] = $estadosSolicitud[$s['estado']] ?? [$s['estado'], ''];
    $pasos = $historiales[$id] ?? [];
    $edicion = ultimaEdicionSolicitud($pasos);
    $cambiados = $edicion['cambios'] ?? [];
    $pendiente = $s['estado'] === 'Pendiente';
    $clase = static fn (string $campo): string => isset($cambiados[$campo]) ? 'campo-cambiado' : '';
?>
<div id="ficha<?= $id ?>" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="fichaTitulo<?= $id ?>"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100;align-items:center;justify-content:center">
    <div class="ficha-admin" data-modo="ver">
        <form method="POST" action="inventario.php?vista=solicitudes" enctype="multipart/form-data"
              onsubmit="this.querySelector('[type=submit]').disabled = true;">
            <?php // La acción va en un campo oculto: el botón se deshabilita al enviar y un botón deshabilitado no manda su name/value ?>
            <input type="hidden" name="action" value="editar_devolver">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="id_solicitud" value="<?= $id ?>">

            <div class="ficha-admin__encabezado">
                <h2 id="fichaTitulo<?= $id ?>"><?= htmlspecialchars($s['nombre_producto']) ?></h2>
                <span class="badge <?= $claseEstado ?>"><?= htmlspecialchars($textoEstado) ?></span>
            </div>
            <p class="ficha-admin__meta">
                <?= htmlspecialchars($s['sucursal']) ?> · <?= htmlspecialchars($s['solicitante']) ?>
                · <?= e(fecha($s['creado_en'])) ?>
            </p>

            <?php if ($edicion !== null): ?>
                <div class="ficha-admin__aviso">
                    <strong><?= e(t($edicion['rol'] === 'Gerente' ? 'sol.cambios_gerente' : 'sol.tus_cambios')) ?></strong>
                    <?php if (!empty($edicion['nota'])): ?><p>“<?= htmlspecialchars($edicion['nota']) ?>”</p><?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="ficha-admin__cuerpo">
                <div>
                    <figure class="ficha-admin__imagen <?= $clase('imagen') ?>">
                        <?php if (!empty($s['imagen'])): ?>
                            <img src="../<?= htmlspecialchars($s['imagen']) ?>" alt="<?= htmlspecialchars($s['nombre_producto']) ?>" loading="lazy" data-vista-previa>
                        <?php else: ?>
                            <img src="" alt="" hidden data-vista-previa>
                            <span class="solicitud-ficha__iniciales" aria-hidden="true"><?= htmlspecialchars($inicialesProducto($s['nombre_producto'])) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($cambiados['imagen']['antes'])): ?>
                            <figcaption class="ficha-admin__antes">
                                <img src="../<?= htmlspecialchars($cambiados['imagen']['antes']) ?>" alt="" loading="lazy"><?= e(t('sol.antes')) ?>
                            </figcaption>
                        <?php endif; ?>
                    </figure>
                    <label class="solo-editar ficha-admin__subir">
                        <i class="ti ti-photo-up"></i><?= e(t('sol.cambiar_imagen')) ?>
                        <input type="file" name="imagen" accept="image/png,image/jpeg,image/webp" disabled data-editable>
                    </label>
                </div>

                <div class="ficha-admin__campos">
                    <label class="ficha-admin__campo <?= $clase('nombre_producto') ?>">
                        <span><?= e(t('comun.nombre')) ?></span>
                        <input type="text" name="nombre_producto" class="input" maxlength="100" required disabled data-editable
                               value="<?= htmlspecialchars($s['nombre_producto']) ?>">
                        <?php if (isset($cambiados['nombre_producto'])): ?><del><?= e(t('sol.antes_valor', ['valor' => $valorFicha('nombre_producto', $cambiados['nombre_producto']['antes'])])) ?></del><?php endif; ?>
                    </label>
                    <?php if (!$esEliminar): ?>
                        <div class="ficha-admin__fila">
                            <label class="ficha-admin__campo <?= $clase('id_categoria') ?>">
                                <span><?= e(t('comun.categoria')) ?></span>
                                <select name="id_categoria" class="select" required disabled data-editable>
                                    <?php foreach ($categorias as $c): ?>
                                        <option value="<?= (int) $c['id_categoria'] ?>" <?= (int) $s['id_categoria'] === (int) $c['id_categoria'] ? 'selected' : '' ?>><?= e(tValor('categoria', $c['nombre_categoria'])) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($cambiados['id_categoria'])): ?><del><?= e(t('sol.antes_valor', ['valor' => $valorFicha('id_categoria', $cambiados['id_categoria']['antes'])])) ?></del><?php endif; ?>
                            </label>
                            <label class="ficha-admin__campo <?= $clase('precio_sugerido') ?>">
                                <span><?= e(t('sol.precio_sugerido')) ?></span>
                                <input type="number" name="precio_sugerido" class="input" min="0.01" step="0.01" required disabled data-editable
                                       value="<?= htmlspecialchars(number_format((float) $s['precio_sugerido'], 2, '.', '')) ?>">
                                <?php if (isset($cambiados['precio_sugerido'])): ?><del><?= e(t('sol.antes_valor', ['valor' => $valorFicha('precio_sugerido', $cambiados['precio_sugerido']['antes'])])) ?></del><?php endif; ?>
                            </label>
                        </div>
                        <label class="ficha-admin__campo <?= $clase('descripcion') ?>">
                            <span><?= e(t('sol.campo.descripcion')) ?></span>
                            <textarea name="descripcion" class="input" maxlength="255" rows="2" disabled data-editable
                                      placeholder="<?= e(t('sol.sin_descripcion')) ?>"><?= htmlspecialchars($s['descripcion'] ?? '') ?></textarea>
                            <?php if (isset($cambiados['descripcion'])): ?><del><?= e(t('sol.antes_valor', ['valor' => $valorFicha('descripcion', $cambiados['descripcion']['antes'])])) ?></del><?php endif; ?>
                        </label>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$esEliminar): ?>
                <section class="ficha-admin__seccion">
                    <h3><i class="ti ti-truck"></i><?= e(t('sol.proveedor')) ?> <small><?= e(t('sol.proveedor_solo_gerente')) ?></small></h3>
                    <?php if (empty($s['proveedor_sugerido'])): ?>
                        <p class="ficha-admin__vacio"><?= e(t('sol.sin_proveedor')) ?></p>
                    <?php else: ?>
                        <dl class="ficha-admin__proveedor">
                            <?php foreach (CAMPOS_PROVEEDOR_SOLICITUD as $campo): ?>
                                <div class="<?= $clase($campo) ?>">
                                    <dt><?= e($etiquetasCampo[$campo]) ?></dt>
                                    <dd><?= htmlspecialchars($valorFicha($campo, $s[$campo] ?? null)) ?></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="ficha-admin__seccion">
                <h3><i class="ti ti-message"></i><?= e(t('sol.justificacion')) ?></h3>
                <p><?= htmlspecialchars($s['justificacion'] ?? '') ?></p>
            </section>

            <?php if ($pasos): ?>
                <section class="ficha-admin__seccion">
                    <h3><i class="ti ti-history"></i><?= e(t('sol.historial')) ?></h3>
                    <ol class="ficha-admin__historial">
                        <?php foreach ($pasos as $paso): ?>
                            <li>
                                <strong><?= htmlspecialchars($paso['autor'] ?? $paso['rol']) ?></strong>
                                <span class="ficha-admin__vacio">(<?= e(tValor('sol.rol', $paso['rol'])) ?>)</span>
                                <?= e(tValor('sol.accion', $paso['accion'])) ?>
                                · <span class="ficha-admin__vacio"><?= e(fecha($paso['creado_en'])) ?></span>
                                <?php if ($paso['cambios']): ?>
                                    <span class="ficha-admin__vacio">— <?= htmlspecialchars(implode(', ', array_map(static fn ($c) => $etiquetasCampo[$c] ?? $c, array_keys($paso['cambios'])))) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($paso['nota'])): ?><q><?= htmlspecialchars($paso['nota']) ?></q><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>

            <label class="solo-editar ficha-admin__nota">
                <span><?= e(t('sol.nota')) ?></span>
                <textarea name="nota" class="input" maxlength="500" rows="2" required disabled data-editable
                          placeholder="<?= e(t('sol.nota_ej')) ?>"></textarea>
            </label>

            <div class="ficha-admin__acciones">
                <button type="button" class="btn btn--ghost solo-ver" onclick="closeModal('ficha<?= $id ?>')"><?= e(t('comun.cerrar')) ?></button>
                <?php if ($pendiente): ?>
                    <button type="button" class="btn btn--danger solo-ver" onclick="rechazarSolicitud(this)"
                            data-id="<?= $id ?>" data-nombre="<?= htmlspecialchars($s['nombre_producto'], ENT_QUOTES) ?>">
                        <i class="ti ti-x"></i><?= e(t('comun.rechazar')) ?>
                    </button>
                    <?php if (!$esEliminar): ?>
                        <button type="button" class="btn btn--ghost solo-ver" onclick="editarFicha(<?= $id ?>)"><i class="ti ti-pencil"></i><?= e(t('comun.editar')) ?></button>
                    <?php endif; ?>
                    <button type="button" class="btn btn--primary solo-ver" onclick="confirmarSolicitud(this)"
                            data-id="<?= $id ?>" data-accion="<?= $esEliminar ? 'aprobar_eliminar' : 'aprobar_agregar' ?>"
                            data-nombre="<?= e($s['nombre_producto']) ?>"
                            data-detalle="<?= $esEliminar ? '' : e($valorFicha('id_categoria', $s['id_categoria']) . ' · ' . $valorFicha('precio_sugerido', $s['precio_sugerido'])) ?>"
                            data-imagen="<?= e($s['imagen'] ?? '') ?>"
                            data-iniciales="<?= e($inicialesProducto($s['nombre_producto'])) ?>">
                        <i class="ti ti-check"></i><?= e(t($esEliminar ? 'sol.aprobar_baja' : 'sol.aceptar')) ?>
                    </button>
                    <?php if (!$esEliminar): ?>
                        <button type="button" class="btn btn--ghost solo-editar" onclick="cancelarEdicionFicha(<?= $id ?>)"><?= e(t('sol.cancelar_edicion')) ?></button>
                        <button type="submit" class="btn btn--primary solo-editar">
                            <i class="ti ti-send"></i><?= e(t('sol.enviar_cambios')) ?>
                        </button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal: rechazar solicitud -->
<div id="modalRechazar" class="modal-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:110;align-items:center;justify-content:center">
    <div style="background:var(--surface-1);border-radius:var(--radius-lg);padding:1.5rem;width:400px;max-width:90vw">
        <h2 style="font-size:16px;font-weight:600;margin:0 0 .5rem"><?= e(t('sol.rechazar_titulo')) ?></h2>
        <p style="color:var(--text-secondary);font-size:13px;margin:0 0 1rem"><?= e(t('sol.rechazar_producto')) ?> <strong id="rechazarNombre"></strong></p>
        <form method="POST" action="inventario.php?vista=solicitudes" id="formRechazar"
              onsubmit="this.querySelector('[type=submit]').disabled = true;">
            <input type="hidden" name="action" value="rechazar">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="id_solicitud" value="">
            <div style="margin-bottom:1rem">
                <label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px"><?= e(t('sol.motivo_rechazo')) ?></label>
                <textarea name="motivo_rechazo" class="input" style="width:100%;min-height:80px" required></textarea>
            </div>
            <div style="display:flex;gap:8px;justify-content:flex-end">
                <button type="button" class="btn btn--ghost" onclick="closeModal('modalRechazar')"><?= e(t('comun.cancelar')) ?></button>
                <button type="submit" class="btn btn--danger"><?= e(t('comun.rechazar')) ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: confirmar "Aceptar" (alta al catálogo) o "Aprobar baja". Se abre encima de la
     ficha y Cancelar regresa a ella; confirmarSolicitud() pone los textos de alta o de baja. -->
<div id="modalConfirmarSolicitud" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="confirmarTitulo"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.35);z-index:110;align-items:center;justify-content:center">
    <div class="confirmar-solicitud">
        <img src="../Imagenes/koala/koala-pensando.png" alt="" class="confirmar-solicitud__koala">
        <h2 id="confirmarTitulo" data-alta="<?= e(t('sol.aceptar_titulo')) ?>" data-baja="<?= e(t('sol.aprobar_baja_titulo')) ?>"></h2>
        <p class="confirmar-solicitud__mensaje" data-alta="<?= e(t('sol.aceptar_confirmar')) ?>" data-baja="<?= e(t('sol.aprobar_baja_confirmar')) ?>"></p>
        <div class="confirmar-solicitud__producto">
            <div class="confirmar-solicitud__imagen">
                <img src="" alt="" hidden>
                <span class="solicitud-ficha__iniciales" aria-hidden="true"></span>
            </div>
            <div class="confirmar-solicitud__texto">
                <strong></strong>
                <span></span>
            </div>
        </div>
        <form method="POST" action="inventario.php?vista=solicitudes"
              onsubmit="this.querySelector('[type=submit]').disabled = true;">
            <input type="hidden" name="action" value="">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="id_solicitud" value="">
            <div class="confirmar-solicitud__acciones">
                <button type="button" class="btn btn--ghost" onclick="closeModal('modalConfirmarSolicitud')"><?= e(t('comun.cancelar')) ?></button>
                <button type="submit" class="btn">
                    <i class="ti ti-check"></i><span data-alta="<?= e(t('sol.aceptar_boton')) ?>" data-baja="<?= e(t('sol.aprobar_baja')) ?>"></span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Modo "ver": campos deshabilitados (se leen como texto). Modo "editar": se pueden cambiar.
function modoFicha(id, editar) {
    const caja = document.querySelector('#ficha' + id + ' .ficha-admin');
    caja.dataset.modo = editar ? 'editar' : 'ver';
    caja.querySelectorAll('[data-editable]').forEach(c => { c.disabled = !editar; });
    // El único envío de la ficha es "Enviar cambios"; se reactiva cada vez que se abre
    caja.querySelectorAll('[type=submit]').forEach(b => { b.disabled = !editar; });
    return caja;
}

function abrirFicha(id) {
    const caja = document.querySelector('#ficha' + id + ' .ficha-admin');
    caja.querySelector('form').reset();
    modoFicha(id, false);
    const vista = caja.querySelector('[data-vista-previa]');
    if (vista && vista.dataset.original !== undefined) {
        vista.src = vista.dataset.original;
        vista.hidden = vista.dataset.original === '';
        const iniciales = vista.parentElement.querySelector('.solicitud-ficha__iniciales');
        if (iniciales) iniciales.hidden = !vista.hidden;
    }
    openModal('ficha' + id);
}

function editarFicha(id) {
    modoFicha(id, true).querySelector('[name="nombre_producto"]').focus();
}

function cancelarEdicionFicha(id) {
    abrirFicha(id);
}

function rechazarSolicitud(btn) {
    const f = document.getElementById('formRechazar');
    f.reset();
    f.querySelector('[type=submit]').disabled = false;
    f.querySelector('[name="id_solicitud"]').value = btn.dataset.id;
    document.getElementById('rechazarNombre').textContent = btn.dataset.nombre;
    closeModal('ficha' + btn.dataset.id);
    openModal('modalRechazar');
}

// "Aceptar" y "Aprobar baja" se confirman en una modal propia encima de la ficha
function confirmarSolicitud(btn) {
    const modal = document.getElementById('modalConfirmarSolicitud');
    const d = btn.dataset;
    const tipo = d.accion === 'aprobar_eliminar' ? 'baja' : 'alta';
    modal.querySelectorAll('[data-alta]').forEach(el => { el.textContent = el.dataset[tipo]; });

    const imagen = modal.querySelector('.confirmar-solicitud__imagen img');
    const iniciales = modal.querySelector('.confirmar-solicitud__imagen span');
    imagen.hidden = !d.imagen;
    imagen.src = d.imagen ? '../' + d.imagen : '';
    iniciales.hidden = !!d.imagen;
    iniciales.textContent = d.iniciales;
    modal.querySelector('.confirmar-solicitud__texto strong').textContent = d.nombre;
    const detalle = modal.querySelector('.confirmar-solicitud__texto span');
    detalle.textContent = d.detalle;
    detalle.hidden = !d.detalle;

    const f = modal.querySelector('form');
    f.querySelector('[name="action"]').value = d.accion;
    f.querySelector('[name="id_solicitud"]').value = d.id;
    const enviar = f.querySelector('[type=submit]');
    enviar.disabled = false;
    enviar.classList.toggle('btn--primary', tipo === 'alta');
    enviar.classList.toggle('btn--danger', tipo === 'baja');

    openModal('modalConfirmarSolicitud');
    enviar.focus();
}

// Toda la tarjeta abre la ficha, no solo el botón "Revisar" (que se queda para el teclado)
document.querySelectorAll('[data-abrir-ficha]').forEach(tarjeta => {
    tarjeta.addEventListener('click', (e) => {
        if (e.target.closest('button, a') || window.getSelection().toString() !== '') return;
        abrirFicha(tarjeta.dataset.abrirFicha);
    });
});

// Vista previa de la imagen nueva en la ficha
document.querySelectorAll('.ficha-admin [name="imagen"]').forEach(input => {
    input.addEventListener('change', () => {
        const vista = input.closest('.ficha-admin').querySelector('[data-vista-previa]');
        if (!vista || !input.files[0]) return;
        if (vista.dataset.original === undefined) vista.dataset.original = vista.hidden ? '' : vista.getAttribute('src');
        vista.src = URL.createObjectURL(input.files[0]);
        vista.hidden = false;
        const iniciales = vista.parentElement.querySelector('.solicitud-ficha__iniciales');
        if (iniciales) iniciales.hidden = true;
    });
});

<?php if ($reabrir !== null): ?>
// Un error al guardar reabre el modal con lo que el admin había escrito.
document.addEventListener('DOMContentLoaded', () => {
    const r = <?= json_encode($reabrir, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    if (r.action === 'rechazar') {
        const boton = document.querySelector('[onclick="rechazarSolicitud(this)"][data-id="' + r.id + '"]');
        if (!boton) return;
        rechazarSolicitud(boton);
        document.querySelector('#formRechazar [name="motivo_rechazo"]').value = r.motivo;
    } else if (document.getElementById('ficha' + r.id)) {
        abrirFicha(r.id);
        if (r.action === 'editar_devolver') {
            const caja = modoFicha(r.id, true);
            Object.entries(r.campos).forEach(([nombre, valor]) => {
                const campo = caja.querySelector('[name="' + nombre + '"]');
                if (campo) campo.value = valor;
            });
            caja.querySelector('[name="nota"]').value = r.nota;
            sincronizarSelects(caja);   // la categoría se llenó por código
        }
    }
});
<?php endif; ?>
</script>

<?php endif; ?>

<?php require 'footer.php'; ?>
