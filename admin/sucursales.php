<?php
ob_start();
require 'header.php';
?>
<?php require 'sidebar.php'; ?>

<?php
require_once __DIR__ . '/sucursal_gerente.php';
require_once __DIR__ . '/profanity_filter.php';

$error = '';
// Sucursal cuyo formulario falló: se vuelve a mostrar abierta, con el error adentro.
$idConError = 0;

// Procesar cambios antes de enviar cualquier contenido al navegador.
// Regla: una sucursal solo está activa mientras tenga un gerente asignado.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if (!csrfValido()) {
            throw new RuntimeException(t('error.formulario_expirado'));
        }

        $nombre = trim($_POST['nombre'] ?? '');
        $direccion = trim($_POST['direccion'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $idGerenteNuevo = (int) ($_POST['id_gerente'] ?? 0);

        if ($action === 'crear') {
            if ($nombre === '' || $direccion === '') {
                throw new RuntimeException(t('suc.error_obligatorios'));
            }
            try {
                rechazarSiProfano($nombre);
            } catch (RuntimeException) {
                throw new RuntimeException(t('error.profano'));
            }
            if ($idGerenteNuevo > 0 && !gerenteAsignable($pdo, $idGerenteNuevo)) {
                throw new RuntimeException(t('error.gerente_no_disponible'));
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO Sucursales (nombre, direccion, telefono, estado, fecha_inicio_estado) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([
                $nombre,
                $direccion,
                $telefono,
                $idGerenteNuevo > 0 ? SUCURSAL_ACTIVA : SUCURSAL_INACTIVA,
                date('Y-m-d')
            ]);
            $idSucursal = (int) $pdo->lastInsertId();

            if ($idGerenteNuevo > 0) {
                $pdo->prepare("UPDATE Usuarios SET id_sucursal = ? WHERE id_usuario = ? AND id_rol = 2")
                    ->execute([$idSucursal, $idGerenteNuevo]);
            }
            $pdo->commit();

            // Se vuelve a la lista con la sucursal nueva abierta
            $_SESSION['suc_guardada'] = ['id' => $idSucursal, 'clave' => 'suc.creada'];
            header('Location: sucursales.php?id=' . $idSucursal . '#suc-' . $idSucursal);
            exit;
        }

        if ($action === 'editar') {
            $idSucursal = (int) ($_POST['id_sucursal'] ?? 0);
            $estadoSolicitado = ($_POST['estado'] ?? '') === 'Activa' ? SUCURSAL_ACTIVA : SUCURSAL_INACTIVA;

            $stmt = $pdo->prepare("
                SELECT s.estado,
                       (SELECT u.id_usuario FROM Usuarios u WHERE u.id_sucursal = s.id_sucursal AND u.id_rol = 2 LIMIT 1) AS id_gerente
                FROM Sucursales s
                WHERE s.id_sucursal = ?
            ");
            $stmt->execute([$idSucursal]);
            $actual = $stmt->fetch();

            if (!$actual) {
                throw new RuntimeException(t('suc.error_no_existe'));
            }
            if ($nombre === '' || $direccion === '') {
                throw new RuntimeException(t('suc.error_obligatorios'));
            }
            if ($idGerenteNuevo > 0 && !gerenteAsignable($pdo, $idGerenteNuevo, $idSucursal)) {
                throw new RuntimeException(t('error.gerente_no_disponible'));
            }

            $idGerenteActual = (int) ($actual['id_gerente'] ?? 0);

            if ($idGerenteNuevo === 0) {
                if ($actual['estado'] !== SUCURSAL_ACTIVA && $estadoSolicitado === SUCURSAL_ACTIVA) {
                    throw new RuntimeException(t('suc.error_activar_sin_gerente'));
                }
                $estadoFinal = SUCURSAL_INACTIVA;
            } elseif ($idGerenteNuevo !== $idGerenteActual) {
                $estadoFinal = SUCURSAL_ACTIVA;
            } else {
                $estadoFinal = $estadoSolicitado;
            }
            // "Inactiva" en el formulario agrupa Mantenimiento, Cierre_Temporal y Cierre_Definitivo:
            // si ya estaba en uno de esos, conserva el que tenía y su fecha.
            if ($estadoFinal === SUCURSAL_INACTIVA && $actual['estado'] !== SUCURSAL_ACTIVA) {
                $estadoFinal = $actual['estado'];
            }

            $fechaEstado = $actual['estado'] === $estadoFinal ? null : date('Y-m-d');

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                UPDATE Sucursales
                SET nombre = ?, direccion = ?, telefono = ?, estado = ?,
                    fecha_inicio_estado = COALESCE(?, fecha_inicio_estado)
                WHERE id_sucursal = ?
            ");
            $stmt->execute([$nombre, $direccion, $telefono, $estadoFinal, $fechaEstado, $idSucursal]);

            // Una sucursal solo puede tener un gerente responsable.
            $pdo->prepare("UPDATE Usuarios SET id_sucursal = NULL WHERE id_sucursal = ? AND id_rol = 2")->execute([$idSucursal]);
            if ($idGerenteNuevo > 0) {
                $pdo->prepare("UPDATE Usuarios SET id_sucursal = ? WHERE id_usuario = ? AND id_rol = 2")
                    ->execute([$idSucursal, $idGerenteNuevo]);
            }
            $pdo->commit();

            // De vuelta a la misma ficha, abierta y en su lugar de la lista
            $_SESSION['suc_guardada'] = ['id' => $idSucursal, 'clave' => 'suc.guardado'];
            header('Location: sucursales.php?id=' . $idSucursal . '#suc-' . $idSucursal);
            exit;
        }
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('sucursales.php: ' . $e->getMessage());
        $error = t('error.guardar');
    }

    if ($error !== '' && $action === 'editar') {
        $idConError = (int) ($_POST['id_sucursal'] ?? 0);
    }
}

// Aviso de "guardado" de la ficha que se acaba de guardar (PRG)
$guardada = $_SESSION['suc_guardada'] ?? null;
unset($_SESSION['suc_guardada']);

// Ficha que se muestra abierta al cargar: la que falló, o la de ?id= (tras guardar)
$idAbierta = $idConError ?: (isset($_GET['id']) ? (int) $_GET['id'] : 0);

// La lista incluye los indicadores que también se muestran en cada ficha.
$stmt = $pdo->query("
    SELECT s.id_sucursal, s.nombre, s.direccion, s.telefono, s.estado,
           g.id_usuario AS id_gerente, g.nombre AS gerente_nombre, g.estado AS gerente_estado,
           (SELECT COUNT(*) FROM Usuarios u WHERE u.id_sucursal = s.id_sucursal AND u.id_rol = 3) AS num_cajeros,
           (SELECT COALESCE(SUM(i.cantidad_disponible), 0) FROM Inventario_Sucursal i WHERE i.id_sucursal = s.id_sucursal) AS inventario_total,
           (SELECT COALESCE(SUM(v.total), 0) FROM Ventas v WHERE v.id_sucursal = s.id_sucursal) AS ventas_totales
    FROM Sucursales s
    LEFT JOIN Usuarios g ON g.id_sucursal = s.id_sucursal AND g.id_rol = 2
    ORDER BY s.nombre
");
$sucursales = $stmt->fetchAll();

// Gerentes libres: sirven para una sucursal nueva y para cualquier ficha (además de su gerente actual).
$gerentesLibres = $pdo->query("
    SELECT id_usuario, nombre
    FROM Usuarios
    WHERE id_rol = 2 AND estado <> 'Baja' AND id_sucursal IS NULL
    ORDER BY nombre
")->fetchAll();

// Cajeros de todas las sucursales en una sola consulta, agrupados por sucursal.
$cajerosPorSucursal = [];
foreach ($pdo->query("SELECT id_sucursal, nombre FROM Usuarios WHERE id_rol = 3 AND id_sucursal IS NOT NULL ORDER BY nombre") as $c) {
    $cajerosPorSucursal[(int) $c['id_sucursal']][] = $c['nombre'];
}
?>

<div class="page-header">
    <div>
        <h1><?= e(t('nav.sucursales')) ?></h1>
        <p><?= e(t('suc.subtitulo')) ?></p>
    </div>
    <button class="btn btn--primary" onclick="openModal('modalSucursal')"><i class="ti ti-plus"></i><?= e(t('suc.nueva')) ?></button>
</div>

<?php // Errores de "Nueva sucursal" (los de una ficha se muestran dentro de ella) ?>
<?php if ($error !== '' && $idConError === 0): ?>
    <div role="alert" style="margin-top:1rem;padding:10px 14px;border-radius:var(--radius-lg);background:var(--bg-danger);color:var(--text-danger)"><?= e($error) ?></div>
<?php endif; ?>

<div class="filters" style="margin-top:1rem">
    <input type="text" class="input" placeholder="<?= e(t('suc.buscar')) ?>" id="searchSucursal">
    <select class="select" id="filterEstado">
        <option value=""><?= e(t('suc.todos_estados')) ?></option>
        <option value="Activa"><?= e(t('estado_sucursal.Activa')) ?></option>
        <option value="Inactiva"><?= e(t('estado_sucursal.Inactiva')) ?></option>
    </select>
</div>

<div class="lista" id="tblSucursales">
    <?php if (empty($sucursales)): ?>
        <p style="color:var(--text-muted)"><?= e(t('suc.vacio')) ?></p>
    <?php else: ?>
        <?php foreach ($sucursales as $s): ?>
            <?php
            $id = (int) $s['id_sucursal'];
            $estadoVisual = $s['estado'] === 'Activa' ? 'Activa' : 'Inactiva';
            $sinGerente = !$s['gerente_nombre'];
            // Franja y etiqueta: verde activa, ámbar sin gerente, roja inactiva con gerente.
            if ($estadoVisual === 'Activa') { $clase = ''; $badge = 'badge--success'; $texto = t('estado_sucursal.Activa'); }
            elseif ($sinGerente)            { $clase = ' suc--warn'; $badge = 'badge--warning'; $texto = t('suc.sin_gerente'); }
            else                            { $clase = ' suc--bad'; $badge = 'badge--danger'; $texto = t('estado_sucursal.Inactiva'); }

            // Gerentes que se pueden elegir aquí: el actual (si no está de baja) y los libres
            $opcionesGerente = $gerentesLibres;
            if ($s['id_gerente'] !== null && $s['gerente_estado'] !== 'Baja') {
                array_unshift($opcionesGerente, ['id_usuario' => $s['id_gerente'], 'nombre' => $s['gerente_nombre']]);
            }
            $cajerosSucursal = $cajerosPorSucursal[$id] ?? [];
            ?>
            <details class="suc<?= $clase ?>" id="suc-<?= $id ?>" data-nombre="<?= e(mb_strtolower($s['nombre'])) ?>" data-estado="<?= $estadoVisual ?>"<?= $id === $idAbierta ? ' open' : '' ?>>
                <summary class="suc__fila">
                    <span class="suc__nombre">
                        <b><?= e($s['nombre']) ?></b>
                        <small><?= e($s['direccion'] ?? t('suc.sin_direccion')) ?> · <?= e(tn('suc.n_cajeros', (int) $s['num_cajeros'])) ?></small>
                    </span>
                    <span class="suc__gerente">
                        <?= e(t('comun.gerente')) ?>
                        <b><?= e($s['gerente_nombre'] ?: t('comun.sin_asignar')) ?></b>
                    </span>
                    <span class="badge <?= $badge ?>"><?= e($texto) ?></span>
                    <span class="suc__acc">
                        <span class="btn btn--sm<?= $sinGerente ? ' btn--primary' : '' ?>">
                            <span class="suc__abrir"><?= e(t($sinGerente ? 'suc.asignar_gerente' : 'suc.ver_editar')) ?></span>
                            <span class="suc__cerrar"><?= e(t('comun.cerrar')) ?></span>
                            <i class="ti ti-chevron-down" aria-hidden="true"></i>
                        </span>
                    </span>
                </summary>

                <div class="suc__detalle">
                    <?php if ($id === $idConError): ?>
                        <p class="suc__aviso suc__aviso--error" role="alert"><?= e($error) ?></p>
                    <?php elseif ($guardada && (int) $guardada['id'] === $id): ?>
                        <p class="suc__aviso suc__aviso--ok" role="status"><?= e(t($guardada['clave'])) ?></p>
                    <?php endif; ?>

                    <dl class="suc__datos">
                        <div>
                            <dt><?= e(t('suc.inventario')) ?></dt>
                            <dd><?= e(tn('comun.n_unidades', (int) $s['inventario_total'])) ?></dd>
                        </div>
                        <div>
                            <dt><?= e(t('suc.ventas_totales')) ?></dt>
                            <dd>$<?= number_format((float) $s['ventas_totales'], 2, '.', ',') ?></dd>
                        </div>
                        <div>
                            <dt><?= e(t('suc.cajeros')) ?></dt>
                            <dd>
                                <?php if ($cajerosSucursal): ?>
                                    <ul class="suc__cajeros">
                                        <?php foreach ($cajerosSucursal as $nombreCajero): ?><li><?= e($nombreCajero) ?></li><?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span class="suc__vacio"><?= e(t('suc.sin_cajeros')) ?></span>
                                <?php endif; ?>
                            </dd>
                        </div>
                    </dl>

                    <form method="POST" action="sucursales.php?id=<?= $id ?>#suc-<?= $id ?>" class="suc__form" aria-label="<?= e(t('suc.editar') . ': ' . $s['nombre']) ?>">
                        <input type="hidden" name="action" value="editar">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="id_sucursal" value="<?= $id ?>">
                        <label class="suc__campo"><span><?= e(t('comun.nombre')) ?></span>
                            <input type="text" name="nombre" class="input" value="<?= e($s['nombre']) ?>" required></label>
                        <label class="suc__campo"><span><?= e(t('comun.direccion')) ?></span>
                            <input type="text" name="direccion" class="input" value="<?= e($s['direccion'] ?? '') ?>" required></label>
                        <label class="suc__campo"><span><?= e(t('comun.telefono')) ?></span>
                            <input type="tel" name="telefono" class="input" value="<?= e($s['telefono'] ?? '') ?>"></label>
                        <label class="suc__campo"><span><?= e(t('suc.gerente_responsable')) ?></span>
                            <select name="id_gerente" class="select">
                                <option value=""><?= e(t('comun.sin_asignar')) ?></option>
                                <?php foreach ($opcionesGerente as $g): ?>
                                    <option value="<?= (int) $g['id_usuario'] ?>"<?= (int) $s['id_gerente'] === (int) $g['id_usuario'] ? ' selected' : '' ?>><?= e($g['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                        <label class="suc__campo"><span><?= e(t('comun.estado')) ?></span>
                            <select name="estado" class="select">
                                <option value="Activa"<?= $estadoVisual === 'Activa' ? ' selected' : '' ?>><?= e(t('estado_sucursal.Activa')) ?></option>
                                <option value="Inactiva"<?= $estadoVisual !== 'Activa' ? ' selected' : '' ?>><?= e(t('estado_sucursal.Inactiva')) ?></option>
                            </select></label>
                        <button type="submit" class="btn btn--primary suc__guardar"><?= e(t('suc.guardar_cambios')) ?></button>
                        <p class="suc__regla"><?= e(t('suc.regla_gerente')) ?></p>
                    </form>
                </div>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Modal: Nueva sucursal -->
<div id="modalSucursal" class="modal-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100;align-items:center;justify-content:center">
    <div style="background:var(--surface-1);border-radius:var(--radius-lg);padding:1.5rem;width:400px;max-width:90vw">
        <h2 style="font-size:16px;font-weight:500;margin:0 0 1rem"><?= e(t('suc.nueva')) ?></h2>
        <form method="POST" action="sucursales.php">
            <input type="hidden" name="action" value="crear">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <label style="display:block;margin-bottom:10px"><?= e(t('comun.nombre')) ?><input type="text" name="nombre" class="input" style="width:100%" required></label>
            <label style="display:block;margin-bottom:10px"><?= e(t('comun.direccion')) ?><input type="text" name="direccion" class="input" style="width:100%" required></label>
            <label style="display:block;margin-bottom:10px"><?= e(t('comun.telefono')) ?><input type="tel" name="telefono" class="input" style="width:100%"></label>
            <label style="display:block;margin-bottom:1rem"><?= e(t('comun.gerente')) ?>
                <select name="id_gerente" class="select" style="width:100%">
                    <option value=""><?= e(t('comun.sin_asignar')) ?></option>
                    <?php foreach ($gerentesLibres as $g): ?><option value="<?= (int) $g['id_usuario'] ?>"><?= e($g['nombre']) ?></option><?php endforeach; ?>
                </select>
                <span style="display:block;color:var(--text-muted);font-size:12px;margin-top:4px"><?= e(t('suc.nueva_sin_gerente')) ?></span>
            </label>
            <div style="display:flex;gap:8px;justify-content:flex-end">
                <button type="button" class="btn btn--ghost" onclick="closeModal('modalSucursal')"><?= e(t('comun.cancelar')) ?></button>
                <button type="submit" class="btn btn--primary"><?= e(t('comun.guardar')) ?></button>
            </div>
        </form>
    </div>
</div>

<script>
function filtrarSucursales() {
    const q = document.getElementById('searchSucursal').value.toLowerCase();
    const estado = document.getElementById('filterEstado').value;
    document.querySelectorAll('#tblSucursales .suc').forEach(card => {
        card.style.display = card.dataset.nombre.includes(q) && (!estado || card.dataset.estado === estado) ? '' : 'none';
    });
}
document.getElementById('searchSucursal')?.addEventListener('input', filtrarSucursales);
document.getElementById('filterEstado')?.addEventListener('change', filtrarSucursales);

// "Nueva sucursal" del panel llega con #nueva: abre el formulario directo.
// Espera a DOMContentLoaded porque openModal() está en admin.js, que carga en el pie.
if (location.hash === '#nueva') {
    document.addEventListener('DOMContentLoaded', () => openModal('modalSucursal'));
}
</script>

<?php require 'footer.php'; ?>
