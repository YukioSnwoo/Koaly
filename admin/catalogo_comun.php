<?php
/**
 * catalogo_comun.php — Lo del catálogo de productos que usan la caja y el gerente.
 *
 * Código de barras (sql/021): Productos.codigo es la clave interna (SKU, ABR-0001) y
 * Productos.codigo_barras el EAN impreso en el empaque, el que lee el escáner. Viene
 * del catálogo (sql/022): la caja busca por él y el gerente lo ve, pero no lo edita.
 */

/**
 * p.codigo_barras para los SELECT, o NULL si todavía no se corre sql/021_codigo_barras.sql
 * (así las páginas siguen funcionando mientras tanto).
 */
function columnaCodigoBarras(PDO $pdo): string
{
    static $columna = null;
    return $columna ??= $pdo->query("SHOW COLUMNS FROM Productos LIKE 'codigo_barras'")->fetch() !== false
        ? 'p.codigo_barras'
        : 'NULL';
}
