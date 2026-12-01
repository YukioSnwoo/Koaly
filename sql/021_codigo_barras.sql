-- Ejecutar en phpMyAdmin (pestaña SQL) sobre la base u772860605_DATAK.
-- Código de barras y unidad de venta de cada producto.
--
-- codigo         sigue siendo la clave interna (SKU), obligatoria y única: ABR-0001.
-- codigo_barras  el EAN-13 / EAN-8 / UPC impreso en el empaque, el que lee el escáner.
--                Opcional (el bolillo, la tortilla o el granel no traen) y único.
--                La caja encuentra el producto por cualquiera de los dos. El gerente
--                lo ve pero no lo edita.
-- unidad         pz, kg o paq. Por ahora todo se vende en enteros: los productos por
--                kilo se cargan como Proximamente hasta que exista la venta a granel.
--
-- Va antes de sql/022_catalogo_abarrotes.sql. Se puede correr más de una vez.

ALTER TABLE Productos
  ADD COLUMN IF NOT EXISTS codigo_barras VARCHAR(14) NULL AFTER codigo,
  ADD COLUMN IF NOT EXISTS unidad ENUM('pz', 'kg', 'paq') NOT NULL DEFAULT 'pz' AFTER precio;

ALTER TABLE Productos
  ADD UNIQUE INDEX IF NOT EXISTS uq_productos_codigo_barras (codigo_barras);
