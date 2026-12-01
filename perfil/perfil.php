<?php
/**
 * Menú de perfil común de admin, gerente y cajero (esquina superior derecha):
 * botón con el nombre y un engranaje que despliega iniciales, nombre, puesto,
 * "Mi perfil", notificaciones, modo claro/oscuro, idioma y cerrar sesión.
 *
 * En "Mi perfil" el cajero y el gerente no cambian su nombre ni su correo
 * directo: mandan una solicitud que aprueba su gerente o la administración
 * (admin/solicitudes_datos.php, sql/020). La contraseña sí se cambia directo.
 *
 * Cada panel lo pinta con menuPerfil() en su barra superior y enlaza
 * perfil/perfil.css y perfil/perfil.js. Los endpoints son perfil/guardar.php
 * y perfil/notificaciones.php.
 *
 * Las notificaciones no tienen tabla propia: salen de las solicitudes de
 * producto y de datos, los turnos de caja y los productos agotados de los
 * últimos 30 días, según el rol. notificaciones_vistas_en viene de
 * sql/011_perfil.sql; sin ella el menú funciona igual, sin avisos de "nueva".
 */

require_once __DIR__ . '/../admin/csrf.php';
require_once __DIR__ . '/../admin/preferencia_idioma.php';
require_once __DIR__ . '/../admin/reglas_nombre.php';   // nombre(s) y apellidos por separado
require_once __DIR__ . '/../admin/solicitudes_datos.php';

// Fotos de perfil de antes (ya no se suben): eliminar_usuario.php borra la que quede
const PERFIL_CARPETA_FOTOS       = 'Imagenes/perfiles';
const PERFIL_DIAS_NOTIFICACIONES = 30;
const PERFIL_MAX_NOTIFICACIONES  = 30;
const PERFIL_IDIOMAS             = ['es' => 'Español', 'en' => 'English'];

function perfilTextos(): array
{
    static $textos = null;
    return $textos ??= require __DIR__ . '/textos.php';
}

/** El idioma de todo el sitio (admin/preferencia_idioma.php). */
function perfilIdioma(): string
{
    return idiomaGuardado(array_keys(perfilTextos()));
}

/** Texto del menú en el idioma elegido; {nombre} se reemplaza con $vars. */
function perfilT(string $clave, array $vars = []): string
{
    $textos = perfilTextos();
    $texto = $textos[perfilIdioma()][$clave] ?? $textos['es'][$clave] ?? $clave;
    foreach ($vars as $k => $v) {
        $texto = str_replace('{' . $k . '}', (string) $v, $texto);
    }
    return $texto;
}

function perfilE(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

/**
 * Datos del usuario para el menú, o null si no existe. Si aún no se corre
 * sql/011_perfil.sql, notificaciones_vistas_en llega en null.
 */
function perfilUsuario(PDO $pdo, int $idUsuario): ?array
{
    $sql = "
        SELECT u.id_usuario, u.nombre, u.email, u.id_rol, u.estado, u.id_sucursal, %s
               s.nombre AS sucursal
        FROM Usuarios u
        LEFT JOIN Sucursales s ON s.id_sucursal = u.id_sucursal
        WHERE u.id_usuario = ?
    ";
    // Nombre(s) y apellidos por separado, o NULL si aún no se corre sql/017
    $apellidos = columnasApellidos($pdo) . ',';
    try {
        $stmt = $pdo->prepare(sprintf($sql, 'u.notificaciones_vistas_en, ' . $apellidos));
        $stmt->execute([$idUsuario]);
    } catch (PDOException $e) {
        $stmt = $pdo->prepare(sprintf($sql, 'NULL AS notificaciones_vistas_en, ' . $apellidos));
        $stmt->execute([$idUsuario]);
    }
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    return $usuario ?: null;
}

/** Datos del usuario que necesita el navegador después de guardar el perfil. */
function perfilParaJs(array $usuario): array
{
    return partesNombre($usuario) + [
        'nombre'    => $usuario['nombre'],
        'email'     => $usuario['email'],
        'iniciales' => inicialesNombre($usuario),
    ];
}

/** Avatar con las iniciales: primer nombre y primer apellido (admin/reglas_nombre.php). */
function perfilAvatar(array $usuario, string $clase): string
{
    return '<span class="perfil-avatar ' . $clase . '" data-perfil-avatar aria-hidden="true">'
        . '<span class="perfil-avatar__iniciales">' . perfilE(inicialesNombre($usuario)) . '</span>'
        . '</span>';
}

/** Quién revisa, para los textos: "tu gerente" o "la administración". */
function perfilQuienRevisa(string $revisa): string
{
    return perfilT($revisa === 'Gerente' ? 'solicitud.tu_gerente' : 'solicitud.la_administracion');
}

/**
 * Recuadro de "Mi perfil" con la solicitud de cambio de datos: la pendiente (con
 * "Cancelar solicitud") o la última rechazada, si fue en los últimos 30 días.
 * Vacío si no hay nada que mostrar. guardar.php y solicitud_datos.php lo
 * devuelven para que perfil.js lo cambie sin recargar.
 */
function perfilHtmlSolicitud(?array $s): string
{
    if ($s === null) {
        return '';
    }
    $fecha = static fn(?string $f): string => $f ? date(perfilIdioma() === 'en' ? 'm/d/Y H:i' : 'd/m/Y H:i', strtotime($f)) : '';

    if ($s['estado'] === 'Pendiente') {
        $filas = '';
        foreach (cambiosSolicitudDatos($s) as $c) {
            $filas .= '<li><span class="perfil-solicitud__campo">' . perfilE(perfilT('solicitud.campo_' . $c['campo'])) . '</span>'
                . '<span class="perfil-solicitud__antes">' . perfilE($c['antes']) . '</span>'
                . '<span class="perfil-solicitud__flecha" aria-hidden="true">→</span>'
                . '<span class="perfil-solicitud__despues">' . perfilE($c['despues']) . '</span></li>';
        }
        return '<div class="perfil-solicitud perfil-solicitud--pendiente">'
            . '<strong>' . perfilE(perfilT('solicitud.pendiente')) . '</strong>'
            . '<span class="perfil-solicitud__meta">' . perfilE(perfilT('solicitud.pendiente_meta', [
                'quien' => perfilQuienRevisa($s['revisa']), 'fecha' => $fecha($s['creado_en']),
            ])) . '</span>'
            . '<ul class="perfil-solicitud__cambios">' . $filas . '</ul>'
            . '<button type="button" class="perfil-btn perfil-btn--plano perfil-solicitud__cancelar" data-perfil-cancelar-solicitud>'
            . perfilE(perfilT('solicitud.cancelar')) . '</button>'
            . '</div>';
    }

    $reciente = $s['resuelto_en'] && strtotime($s['resuelto_en']) >= strtotime('-' . PERFIL_DIAS_NOTIFICACIONES . ' days');
    if ($s['estado'] === 'Rechazada' && $reciente) {
        return '<div class="perfil-solicitud perfil-solicitud--rechazada">'
            . '<strong>' . perfilE(perfilT('solicitud.rechazada', ['titulo' => $s['rechazo_titulo']])) . '</strong>'
            . ($s['rechazo_motivo'] ? '<p>' . nl2br(perfilE($s['rechazo_motivo'])) . '</p>' : '')
            . '<span class="perfil-solicitud__meta">' . perfilE(perfilT('solicitud.rechazada_meta', [
                'quien' => perfilQuienRevisa($s['revisa']), 'fecha' => $fecha($s['resuelto_en']),
            ])) . '</span>'
            . '</div>';
    }
    return '';
}

/* ------------------------------------------------------------
   Notificaciones
   ------------------------------------------------------------ */

function perfilDinero($n): string
{
    return '$' . number_format(abs((float) $n), 2, '.', ',');
}

function perfilCaja(array $fila): string
{
    return trim((string) ($fila['caja_nombre'] ?? '')) !== ''
        ? $fila['caja_nombre']
        : perfilT('notif.caja', ['n' => $fila['numero_caja']]);
}

function perfilResultado(array $fila): string
{
    return perfilT('resultado.' . $fila['resultado'], ['monto' => perfilDinero($fila['diferencia'])]);
}

function perfilTonoCorte(array $fila): string
{
    if ($fila['resultado'] === 'Faltante') return 'peligro';
    if ($fila['resultado'] === 'Sobrante' || (int) $fila['requiere_revision'] === 1) return 'aviso';
    return 'ok';
}

/** Ejecuta una consulta; si la tabla aún no existe en esta base, no hay notificaciones de ese tipo. */
function perfilConsultar(PDO $pdo, string $sql, array $params): array
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Para quien revisa: las solicitudes de cambio de datos que le tocan (pendientes
 * y, ya grises, las que se resolvieron) de los últimos 30 días.
 */
function perfilNotifSolicitudesDatos(PDO $pdo, string $revisa, ?int $idSucursal, string $desde, string $enlace): array
{
    [$alcance, $params] = _alcanceSolicitudDatos($revisa, $idSucursal, 'sd');
    $filas = perfilConsultar($pdo, "
        SELECT sd.nombre_antes, sd.nombre, sd.email, sd.estado, sd.creado_en AS fecha, u.id_rol, su.nombre AS sucursal
        FROM Solicitudes_Datos sd
        INNER JOIN Usuarios u ON u.id_usuario = sd.id_usuario
        LEFT JOIN Sucursales su ON su.id_sucursal = sd.id_sucursal
        WHERE $alcance AND sd.estado <> 'Cancelada' AND sd.creado_en >= ?
    ", array_merge($params, [$desde]));

    $items = [];
    foreach ($filas as $f) {
        $pendiente = $f['estado'] === 'Pendiente';
        $detalle = [];
        if ($revisa === 'Admin') {   // a la administración le llegan de varias sucursales
            $detalle[] = perfilT('rol.' . (int) $f['id_rol']) . ($f['sucursal'] ? ' · ' . $f['sucursal'] : '');
        }
        if (!$pendiente) {
            $detalle[] = perfilT('notif.datos_ya_' . strtolower($f['estado']));
        }
        $items[] = [
            'texto'   => perfilT('notif.datos_pide', ['nombre' => $f['nombre_antes'], 'que' => perfilT('notif.que_' . queCambiaSolicitudDatos($f))]),
            'detalle' => implode(' · ', $detalle),
            'tono'    => $pendiente ? 'aviso' : 'info',
            'enlace'  => $enlace,
            'fecha'   => $f['fecha'],
        ];
    }
    return $items;
}

/** Para quien pidió el cambio: sus solicitudes aprobadas o rechazadas en los últimos 30 días. */
function perfilNotifMisSolicitudesDatos(PDO $pdo, int $idUsuario, string $desde): array
{
    $filas = perfilConsultar($pdo, "
        SELECT nombre, email, estado, rechazo_titulo, rechazo_motivo, resuelto_en AS fecha
        FROM Solicitudes_Datos
        WHERE id_usuario = ? AND estado IN ('Aprobada', 'Rechazada') AND resuelto_en >= ?
    ", [$idUsuario, $desde]);

    $items = [];
    foreach ($filas as $f) {
        $que = perfilT('notif.que_' . queCambiaSolicitudDatos($f));
        $items[] = $f['estado'] === 'Aprobada'
            ? [
                'texto'   => perfilT('notif.datos_aprobada', ['que' => $que]),
                'detalle' => $f['email'] !== null ? perfilT('notif.datos_entras_con', ['email' => $f['email']]) : null,
                'tono'    => 'ok',
                'fecha'   => $f['fecha'],
            ]
            : [
                'texto'   => perfilT('notif.datos_rechazada', ['que' => $que, 'titulo' => $f['rechazo_titulo']]),
                'detalle' => $f['rechazo_motivo'],
                'tono'    => 'peligro',
                'fecha'   => $f['fecha'],
            ];
    }
    return $items;
}

/**
 * Notificaciones del usuario, de la más nueva a la más vieja:
 * [['texto', 'detalle', 'tono' (ok|peligro|aviso|info), 'enlace', 'fecha', 'nueva']].
 * Las fechas se comparan en hora de México (notificaciones.php fija la zona).
 *   Admin:   solicitudes nuevas, reenviadas o canceladas por los gerentes,
 *            cortes de caja con diferencia en cualquier sucursal y cambios
 *            de nombre o correo que le tocan (de gerentes, o de cajeros sin gerente).
 *   Gerente: respuestas del admin a sus solicitudes, cortes de sus cajeros y
 *            productos agotados en su sucursal (sql/019, una por producto y día),
 *            cambios de nombre o correo de sus cajeros y la respuesta a los suyos.
 *   Cajero:  cortes suyos que el gerente ya recibió y la respuesta a sus cambios de datos.
 */
function perfilNotificaciones(PDO $pdo, array $usuario): array
{
    $desde = (new DateTimeImmutable('-' . PERFIL_DIAS_NOTIFICACIONES . ' days'))->format('Y-m-d H:i:s');
    $items = [];

    switch ((int) $usuario['id_rol']) {
        case 1:
            $filas = perfilConsultar($pdo, "
                SELECT s.tipo, s.estado, s.nombre_producto, s.creado_en AS fecha, su.nombre AS sucursal
                FROM Solicitudes_Productos s
                INNER JOIN Sucursales su ON su.id_sucursal = s.id_sucursal
                WHERE s.creado_en >= ?
            ", [$desde]);
            foreach ($filas as $f) {
                $items[] = [
                    'texto'  => perfilT(($f['tipo'] ?? 'Agregar') === 'Eliminar' ? 'notif.sol_eliminar' : 'notif.sol_agregar',
                                        ['sucursal' => $f['sucursal'], 'producto' => $f['nombre_producto']]),
                    'tono'   => $f['estado'] === 'Pendiente' ? 'aviso' : 'info',
                    // La bandeja abre en "Por revisar"; estado vacío = todas
                    'enlace' => 'inventario.php?vista=solicitudes' . ($f['estado'] === 'Pendiente' ? '' : '&estado='),
                    'fecha'  => $f['fecha'],
                ];
            }

            $filas = perfilConsultar($pdo, "
                SELECT h.accion, h.nota, h.creado_en AS fecha, s.nombre_producto, su.nombre AS sucursal
                FROM Solicitudes_Productos_Historial h
                INNER JOIN Solicitudes_Productos s ON s.id_solicitud = h.id_solicitud
                INNER JOIN Sucursales su ON su.id_sucursal = s.id_sucursal
                WHERE h.rol = 'Gerente' AND h.accion IN ('Editada', 'Cancelada') AND h.creado_en >= ?
            ", [$desde]);
            foreach ($filas as $f) {
                $cancelada = $f['accion'] === 'Cancelada';
                $items[] = [
                    'texto'   => perfilT($cancelada ? 'notif.sol_cancelada' : 'notif.sol_reenviada',
                                         ['sucursal' => $f['sucursal'], 'producto' => $f['nombre_producto']]),
                    'detalle' => $f['nota'],
                    'tono'    => $cancelada ? 'info' : 'aviso',
                    'enlace'  => 'inventario.php?vista=solicitudes&estado=' . ($cancelada ? 'Cancelada' : 'Pendiente'),
                    'fecha'   => $f['fecha'],
                ];
            }

            $filas = perfilConsultar($pdo, "
                SELECT t.resultado, t.diferencia, t.requiere_revision, t.fecha_cierre AS fecha,
                       c.numero_caja, c.nombre AS caja_nombre, su.nombre AS sucursal
                FROM Turnos_Caja t
                INNER JOIN Cajas c ON c.id_caja = t.id_caja
                INNER JOIN Sucursales su ON su.id_sucursal = t.id_sucursal
                WHERE t.estado = 'Cerrado' AND t.requiere_revision = 1 AND t.fecha_cierre >= ?
            ", [$desde]);
            foreach ($filas as $f) {
                $items[] = [
                    'texto' => perfilT('notif.corte_diferencia', [
                        'resultado' => perfilResultado($f), 'sucursal' => $f['sucursal'], 'caja' => perfilCaja($f),
                    ]),
                    'tono'  => perfilTonoCorte($f),
                    'fecha' => $f['fecha'],
                ];
            }

            array_push($items, ...perfilNotifSolicitudesDatos($pdo, 'Admin', null, $desde, 'gerentes.php#solicitudes-datos'));
            break;

        case 2:
            $filas = perfilConsultar($pdo, "
                SELECT h.accion, h.nota, h.creado_en AS fecha, s.nombre_producto
                FROM Solicitudes_Productos_Historial h
                INNER JOIN Solicitudes_Productos s ON s.id_solicitud = h.id_solicitud
                WHERE h.rol = 'Admin' AND s.id_sucursal = ? AND h.creado_en >= ?
            ", [$usuario['id_sucursal'], $desde]);
            $porAccion = [
                'Aprobada'  => ['notif.sol_aprobada', 'ok'],
                'Rechazada' => ['notif.sol_rechazada', 'peligro'],
                'Editada'   => ['notif.sol_editada', 'aviso'],
            ];
            foreach ($filas as $f) {
                if (!isset($porAccion[$f['accion']])) continue;
                [$clave, $tono] = $porAccion[$f['accion']];
                $items[] = [
                    'texto'   => perfilT($clave, ['producto' => $f['nombre_producto']]),
                    'detalle' => $f['nota'],
                    'tono'    => $tono,
                    'enlace'  => 'productos.php#solicitudes',
                    'fecha'   => $f['fecha'],
                ];
            }

            $filas = perfilConsultar($pdo, "
                SELECT t.resultado, t.diferencia, t.requiere_revision, t.estado_revision,
                       t.efectivo_retirado + COALESCE(t.retiros_parciales, 0) AS por_entregar,
                       t.fecha_cierre AS fecha, c.numero_caja, c.nombre AS caja_nombre, u.nombre AS cajero
                FROM Turnos_Caja t
                INNER JOIN Cajas c ON c.id_caja = t.id_caja
                LEFT JOIN Usuarios u ON u.id_usuario = t.id_cajero_cierre
                WHERE t.id_sucursal = ? AND t.estado = 'Cerrado' AND t.fecha_cierre >= ?
            ", [$usuario['id_sucursal'], $desde]);
            foreach ($filas as $f) {
                $porRecibir = $f['estado_revision'] === 'Pendiente';
                $items[] = [
                    'texto'   => perfilT('notif.corte_cerrado', [
                        'cajero' => $f['cajero'] ?? '—', 'caja' => perfilCaja($f), 'resultado' => perfilResultado($f),
                    ]),
                    'detalle' => $porRecibir ? perfilT('notif.corte_por_recibir', ['monto' => perfilDinero($f['por_entregar'])]) : null,
                    'tono'    => perfilTonoCorte($f),
                    'enlace'  => $porRecibir ? 'cortes.php?ver=pendientes' : 'cortes.php?ver=todos',
                    'fecha'   => $f['fecha'],
                ];
            }

            // Productos agotados (sql/019). La fecha es la de la alerta, no la del último
            // intento: así un intento más no vuelve a encender la campanita.
            $filas = perfilConsultar($pdo, "
                SELECT a.id_producto, a.origen, a.id_venta, a.intentos, a.ultimo_intento, a.resuelta_en,
                       a.creado_en AS fecha, p.nombre AS producto, u.nombre AS cajero
                FROM Alertas_Agotados a
                INNER JOIN Productos p ON p.id_producto = a.id_producto
                LEFT JOIN Usuarios u ON u.id_usuario = a.id_cajero
                WHERE a.id_sucursal = ? AND a.creado_en >= ?
            ", [$usuario['id_sucursal'], $desde]);
            foreach ($filas as $f) {
                $cajero   = $f['cajero'] ?? perfilT('notif.un_cajero');
                $porVenta = $f['origen'] === 'Venta';
                $intentos = (int) $f['intentos'];
                $hora     = $f['ultimo_intento'] ? date('H:i', strtotime($f['ultimo_intento'])) : '';

                // "Ya se resurtió" va primero: el detalle se corta a dos renglones
                $detalle = $f['resuelta_en'] ? [perfilT('notif.agotado_resurtido')] : [];
                if ($porVenta) {
                    $detalle[] = perfilT('notif.agotado_ultima', ['cajero' => $cajero, 'venta' => $f['id_venta']]);
                    if ($intentos > 0) {
                        $detalle[] = perfilT($intentos === 1 ? 'notif.agotado_despues_1' : 'notif.agotado_despues', ['n' => $intentos, 'hora' => $hora]);
                    }
                } elseif ($intentos > 1) {
                    $detalle[] = perfilT('notif.agotado_veces', ['n' => $intentos, 'hora' => $hora]);
                }

                $items[] = [
                    'texto'   => perfilT($porVenta ? 'notif.agotado_venta' : 'notif.agotado_intento',
                                         ['producto' => $f['producto'], 'cajero' => $cajero]),
                    'detalle' => implode(' ', $detalle),
                    'tono'    => $f['resuelta_en'] ? 'info' : 'peligro',
                    'enlace'  => 'producto.php?id=' . (int) $f['id_producto'],
                    'fecha'   => $f['fecha'],
                ];
            }

            // Cambios de datos: los que piden sus cajeros y la respuesta a los suyos (sql/020)
            array_push($items, ...perfilNotifSolicitudesDatos($pdo, 'Gerente', (int) $usuario['id_sucursal'], $desde, 'cajeros.php#solicitudes-datos'));
            array_push($items, ...perfilNotifMisSolicitudesDatos($pdo, (int) $usuario['id_usuario'], $desde));
            break;

        case 3:
            $filas = perfilConsultar($pdo, "
                SELECT t.monto_recibido, t.nota_revision, t.fecha_revision AS fecha, c.numero_caja, c.nombre AS caja_nombre
                FROM Turnos_Caja t
                INNER JOIN Cajas c ON c.id_caja = t.id_caja
                WHERE t.id_cajero_cierre = ? AND t.estado_revision = 'Recibido' AND t.fecha_revision >= ?
            ", [$usuario['id_usuario'], $desde]);
            foreach ($filas as $f) {
                $items[] = [
                    'texto'   => perfilT('notif.corte_recibido', ['caja' => perfilCaja($f), 'monto' => perfilDinero($f['monto_recibido'])]),
                    'detalle' => $f['nota_revision'],
                    'tono'    => 'ok',
                    'fecha'   => $f['fecha'],
                ];
            }

            array_push($items, ...perfilNotifMisSolicitudesDatos($pdo, (int) $usuario['id_usuario'], $desde));
            break;
    }

    $vistasEn = $usuario['notificaciones_vistas_en'] ? strtotime($usuario['notificaciones_vistas_en']) : null;
    $formato = perfilIdioma() === 'en' ? 'm/d/Y H:i' : 'd/m/Y H:i';

    usort($items, fn($a, $b) => strcmp((string) $b['fecha'], (string) $a['fecha']));
    $items = array_slice($items, 0, PERFIL_MAX_NOTIFICACIONES);

    return array_map(function (array $item) use ($vistasEn, $formato) {
        $ts = strtotime((string) $item['fecha']);
        return [
            'texto'   => $item['texto'],
            'detalle' => ($item['detalle'] ?? '') !== '' ? $item['detalle'] : null,
            'tono'    => $item['tono'],
            'enlace'  => $item['enlace'] ?? null,
            'fecha'   => $ts ? date($formato, $ts) : '',
            'nueva'   => $ts && ($vistasEn === null || $ts > $vistasEn),
        ];
    }, $items);
}

/* ------------------------------------------------------------
   Vista
   ------------------------------------------------------------ */

/**
 * HTML del menú de perfil. Opciones:
 *   idioma_accion  a dónde se manda el formulario de idioma (el del panel)
 *   idioma_campos  campos ocultos extra para ese formulario (p. ej. volver)
 *   salir          ['href' => '../logout.php'] o ['onclick' => "logoutConfirmado()"]
 * Sin conexión ($pdo null o con error) el menú sale igual, sin nombre.
 */
function menuPerfil(?PDO $pdo, int $idUsuario, array $opciones): string
{
    try {
        $usuario = $pdo ? perfilUsuario($pdo, $idUsuario) : null;
    } catch (PDOException $e) {
        $usuario = null;
    }
    $usuario ??= [
        'id_usuario' => $idUsuario, 'nombre' => '—', 'email' => '', 'id_rol' => (int) ($_SESSION['id_rol'] ?? 0),
        'sucursal' => null, 'id_sucursal' => null,
    ];

    // Cajero y gerente piden el cambio de nombre o correo (admin/solicitudes_datos.php);
    // mientras tienen uno pendiente, esos campos quedan de solo lectura
    $revisa = null;
    $solicitud = null;
    if ($pdo && (int) $usuario['id_rol'] !== 1 && isset($usuario['estado'])) {
        try {
            $revisa = revisorSolicitudDatos($pdo, $usuario);
        } catch (PDOException $e) {
            $revisa = (int) $usuario['id_rol'] === 3 ? 'Gerente' : 'Admin';
        }
        $solicitud = ultimaSolicitudDatos($pdo, (int) $usuario['id_usuario']);
    }
    $bloqueado = $solicitud !== null && $solicitud['estado'] === 'Pendiente';
    $soloLectura = $bloqueado ? ' readonly' : '';

    $idioma = perfilIdioma();
    $rol = 'rol.' . (int) $usuario['id_rol'];
    // Texto que el cajero puede cambiar de idioma sin recargar (perfil.js lo vuelve a pintar)
    $txt = fn(string $clave) => '<span data-perfil-t="' . $clave . '">' . perfilE(perfilT($clave)) . '</span>';
    $salir = $opciones['salir'] ?? ['href' => '../logout.php'];
    $iconoSalir = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';
    // Ojo para ver u ocultar una contraseña (perfil.js lo maneja); el input va justo antes
    $botonVer = '<button type="button" class="perfil-ver" aria-pressed="false"'
        . ' aria-label="' . perfilE(perfilT('form.ver_contrasena')) . '" title="' . perfilE(perfilT('form.ver_contrasena')) . '" data-perfil-t-attr="form.ver_contrasena">'
        . '<svg class="perfil-ver__ojo" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>'
        . '<svg class="perfil-ver__tachado" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-6.4 0-10-7-10-7a18.45 18.45 0 0 1 5.06-5.94M9.9 5.24A9.12 9.12 0 0 1 12 5c6.4 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="2" y1="2" x2="22" y2="22"/></svg>'
        . '</button>';

    ob_start();
    ?>
<div class="perfil" data-perfil data-api="../perfil/">
    <button type="button" class="perfil-boton" id="perfilBoton" aria-haspopup="true" aria-expanded="false" aria-controls="perfilMenu"
            aria-label="<?= perfilE(perfilT('menu.abrir')) ?>" title="<?= perfilE(perfilT('menu.abrir')) ?>" data-perfil-t-attr="menu.abrir">
        <?= perfilAvatar($usuario, 'perfil-avatar--mini') ?>
        <span class="perfil-boton__nombre" data-perfil-nombre><?= perfilE($usuario['nombre']) ?></span>
        <span class="perfil-icono perfil-icono--engranaje" aria-hidden="true"></span>
        <span class="perfil-punto" data-perfil-punto hidden></span>
    </button>

    <div class="perfil-menu" id="perfilMenu" hidden>
        <div class="perfil-menu__vista" data-perfil-vista="principal">
            <div class="perfil-tarjeta">
                <?= perfilAvatar($usuario, 'perfil-avatar--grande') ?>
                <div class="perfil-tarjeta__datos">
                    <strong class="perfil-tarjeta__nombre" data-perfil-nombre><?= perfilE($usuario['nombre']) ?></strong>
                    <span class="perfil-tarjeta__puesto"><?= $txt($rol) ?><?= $usuario['sucursal'] ? ' · ' . perfilE($usuario['sucursal']) : '' ?></span>
                    <span class="perfil-tarjeta__email" data-perfil-email><?= perfilE($usuario['email']) ?></span>
                </div>
            </div>

            <div class="perfil-lista">
                <button type="button" class="perfil-item" data-perfil-editar>
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <?= $txt('menu.mi_perfil') ?>
                </button>
                <button type="button" class="perfil-item" data-perfil-ir="notificaciones">
                    <span class="perfil-icono perfil-icono--notificacion" aria-hidden="true"></span>
                    <?= $txt('menu.notificaciones') ?>
                    <span class="perfil-contador" data-perfil-contador hidden></span>
                    <svg class="perfil-item__flecha" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 6 15 12 9 18"/></svg>
                </button>
                <button type="button" class="perfil-item" role="switch" aria-checked="false" data-perfil-tema>
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                    <?= $txt('menu.tema_oscuro') ?>
                    <span class="perfil-switch" aria-hidden="true"></span>
                </button>
                <form method="POST" action="<?= perfilE($opciones['idioma_accion']) ?>" class="perfil-item perfil-item--idioma" data-perfil-idioma>
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                    <span id="perfilIdiomaTitulo" data-perfil-t="menu.idioma"><?= perfilE(perfilT('menu.idioma')) ?></span>
                    <input type="hidden" name="csrf_token" value="<?= perfilE(csrfToken()) ?>">
                    <?php foreach ($opciones['idioma_campos'] ?? [] as $nombre => $valor): ?>
                        <input type="hidden" name="<?= perfilE($nombre) ?>" value="<?= perfilE($valor) ?>">
                    <?php endforeach; ?>
                    <span class="perfil-segmentado" role="group" aria-labelledby="perfilIdiomaTitulo">
                        <?php foreach (PERFIL_IDIOMAS as $codigo => $nombre): ?>
                            <button type="submit" name="idioma" value="<?= $codigo ?>" lang="<?= $codigo ?>" title="<?= perfilE($nombre) ?>"
                                    aria-pressed="<?= $codigo === $idioma ? 'true' : 'false' ?>"><?= strtoupper($codigo) ?></button>
                        <?php endforeach; ?>
                    </span>
                </form>
                <?php // Renglones propios del panel (la caja pone "Impresora de tickets") ?>
                <?php foreach ($opciones['extras'] ?? [] as $extra): ?>
                    <button type="button" class="perfil-item" data-perfil-extra onclick="<?= perfilE($extra['onclick']) ?>">
                        <?= $extra['icono'] ?? '' ?>
                        <span<?= isset($extra['i18n']) ? ' data-i18n="' . perfilE($extra['i18n']) . '"' : '' ?>><?= perfilE($extra['texto']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="perfil-lista perfil-lista--salir">
                <?php if (isset($salir['onclick'])): ?>
                    <button type="button" class="perfil-item perfil-item--salir" onclick="<?= perfilE($salir['onclick']) ?>"><?= $iconoSalir ?><?= $txt('menu.salir') ?></button>
                <?php else: ?>
                    <a href="<?= perfilE($salir['href']) ?>" class="perfil-item perfil-item--salir"><?= $iconoSalir ?><?= $txt('menu.salir') ?></a>
                <?php endif; ?>
            </div>
        </div>

        <div class="perfil-menu__vista" data-perfil-vista="notificaciones" hidden>
            <div class="perfil-menu__cabecera">
                <button type="button" class="perfil-volver" data-perfil-ir="principal"
                        aria-label="<?= perfilE(perfilT('menu.volver')) ?>" title="<?= perfilE(perfilT('menu.volver')) ?>" data-perfil-t-attr="menu.volver">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 6 9 12 15 18"/></svg>
                </button>
                <strong data-perfil-t="menu.notificaciones"><?= perfilE(perfilT('menu.notificaciones')) ?></strong>
            </div>
            <ul class="perfil-notificaciones" data-perfil-notificaciones aria-live="polite"></ul>
        </div>
    </div>

    <dialog class="perfil-dialogo" id="perfilDialogo" aria-labelledby="perfilDialogoTitulo">
        <form class="perfil-form" data-perfil-form novalidate>
            <h2 id="perfilDialogoTitulo" data-perfil-t="form.titulo"><?= perfilE(perfilT('form.titulo')) ?></h2>
            <div class="perfil-mensaje" data-perfil-mensaje role="alert" hidden></div>

            <?php // Las iniciales salen del primer nombre y el primer apellido (no hay foto) ?>
            <div class="perfil-identidad">
                <?= perfilAvatar($usuario, 'perfil-avatar--panel') ?>
                <div class="perfil-identidad__datos">
                    <strong data-perfil-nombre><?= perfilE($usuario['nombre']) ?></strong>
                </div>
            </div>

            <?php if ($revisa !== null): ?>
                <p class="perfil-nota"><?= perfilE(perfilT('solicitud.nota', ['quien' => perfilQuienRevisa($revisa)])) ?></p>
                <div class="perfil-solicitud-caja" data-perfil-solicitud><?= perfilHtmlSolicitud($solicitud) ?></div>
            <?php endif; ?>

            <?php // Nombre(s) y apellidos por separado; guardar.php arma el completo ?>
            <?php $partes = partesNombre($usuario); ?>
            <label class="perfil-campo">
                <?= $txt('form.nombres') ?>
                <input type="text" name="nombres" maxlength="<?= NOMBRE_MAX_NOMBRES ?>" required autocomplete="given-name" value="<?= perfilE($partes['nombres']) ?>" data-perfil-dato<?= $soloLectura ?>>
            </label>
            <div class="perfil-fila">
                <label class="perfil-campo">
                    <?= $txt('form.paterno') ?>
                    <input type="text" name="apellido_paterno" maxlength="<?= NOMBRE_MAX_APELLIDO ?>" autocomplete="family-name" value="<?= perfilE($partes['apellido_paterno']) ?>" data-perfil-dato<?= $soloLectura ?>>
                </label>
                <label class="perfil-campo">
                    <?= $txt('form.materno') ?>
                    <input type="text" name="apellido_materno" maxlength="<?= NOMBRE_MAX_APELLIDO ?>" autocomplete="off" value="<?= perfilE($partes['apellido_materno']) ?>" data-perfil-dato<?= $soloLectura ?>>
                </label>
            </div>
            <?php // Basta con un apellido, pero no los dos vacíos (lo revisa guardar.php) ?>
            <small class="perfil-fila-ayuda"><?= $txt('form.apellidos_ayuda') ?></small>
            <label class="perfil-campo">
                <?= $txt('form.email') ?>
                <input type="email" name="email" maxlength="100" required autocomplete="email" value="<?= perfilE($usuario['email']) ?>" data-perfil-dato<?= $soloLectura ?>>
            </label>

            <?php // Cambiar contraseña: solo el botón; al tocarlo se despliegan los campos.
                  // Cerrarlo de nuevo borra lo escrito (perfil.js). ?>
            <button type="button" class="perfil-desplegar" id="perfilDesplegarContrasena" aria-expanded="false" aria-controls="perfilCamposContrasena" data-perfil-desplegar>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                <?= $txt('form.contrasena') ?>
                <svg class="perfil-desplegar__flecha" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="perfil-plegable" id="perfilCamposContrasena" role="group" aria-labelledby="perfilDesplegarContrasena" data-perfil-plegable="contrasena">
                <div class="perfil-plegable__recorte">
                    <div class="perfil-grupo">
                        <div class="perfil-campo">
                            <label for="perfilNueva"><?= $txt('form.nueva') ?></label>
                            <span class="perfil-contrasena">
                                <input type="password" id="perfilNueva" name="nueva" autocomplete="new-password">
                                <?= $botonVer ?>
                            </span>
                        </div>
                        <div class="perfil-campo">
                            <label for="perfilConfirmar"><?= $txt('form.confirmar') ?></label>
                            <span class="perfil-contrasena">
                                <input type="password" id="perfilConfirmar" name="confirmar" autocomplete="new-password">
                                <?= $botonVer ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <?php // La contraseña actual solo sale cuando el servidor la pide: al cambiar la contraseña o el correo ?>
            <div class="perfil-plegable" data-perfil-plegable="actual">
                <div class="perfil-plegable__recorte">
                    <div class="perfil-campo">
                        <label for="perfilActual"><?= $txt('form.actual') ?></label>
                        <span class="perfil-contrasena">
                            <input type="password" id="perfilActual" name="actual" autocomplete="current-password">
                            <?= $botonVer ?>
                        </span>
                        <small><?= $txt('form.actual_ayuda') ?></small>
                    </div>
                </div>
            </div>

            <input type="hidden" name="csrf_token" value="<?= perfilE(csrfToken()) ?>">
            <div class="perfil-form__acciones">
                <button type="button" class="perfil-btn perfil-btn--plano" data-perfil-cerrar><?= $txt('form.cancelar') ?></button>
                <button type="submit" class="perfil-btn perfil-btn--primario" data-perfil-guardar><?= $txt('form.guardar') ?></button>
            </div>
        </form>
    </dialog>

    <script type="application/json" id="perfilDatos"><?= json_encode([
        'idioma' => $idioma,
        'textos' => perfilTextos(),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</div>
    <?php
    return ob_get_clean();
}
