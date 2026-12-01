#!/usr/bin/env python3
"""
Genera sql/022_catalogo_abarrotes.sql a partir de sql/catalogo/abarrotes.csv.

    python3 sql/catalogo/generar_catalogo.py

El CSV es un catálogo de abarrotes de México (249 productos, 19 categorías). Trae
SKU, código de barras, nombre, categoría, unidad y precio; el costo y las existencias
vienen vacíos, así que aquí se inventan valores creíbles:
  - costo: el precio menos el margen típico de la categoría (tienda de abarrotes);
  - existencias: un número entre el mínimo y el máximo de la categoría, distinto en
    cada sucursal (lo calcula el SQL con CRC32, así sale igual cada vez que se corre).
El gerente los corrige después desde su panel (precio, costo y existencias).

Antes de cargar, revisa que cada código de barras tenga bien su dígito de control y
que no se repita: si algo está mal, no genera nada.
"""

import csv
import os
import sys

CARPETA = os.path.dirname(os.path.abspath(__file__))
ENTRADA = os.path.join(CARPETA, 'abarrotes.csv')
SALIDA = os.path.join(CARPETA, '..', '022_catalogo_abarrotes.sql')

# Margen sobre el precio (costo = precio × (1 − margen)) y existencias (mín., máx.)
POR_CATEGORIA = {
    'Abarrotes básicos':            (0.15, (8, 30)),
    'Granel':                       (0.20, (10, 40)),
    'Aceites y condimentos':        (0.18, (6, 24)),
    'Enlatados y conservas':        (0.20, (8, 30)),
    'Pastas y sopas':               (0.20, (15, 45)),
    'Café, té y bebidas en polvo':  (0.18, (5, 20)),
    'Cereales':                     (0.18, (4, 15)),
    'Galletas y pan':               (0.20, (8, 30)),
    'Botanas':                      (0.25, (15, 45)),
    'Dulces y chocolates':          (0.30, (20, 60)),
    'Refrescos':                    (0.18, (24, 72)),
    'Agua y jugos':                 (0.22, (12, 48)),
    'Lácteos y huevo':              (0.12, (8, 30)),
    'Salchichonería':               (0.20, (5, 20)),
    'Limpieza del hogar':           (0.22, (5, 18)),
    'Higiene personal':             (0.25, (5, 18)),
    'Bebés':                        (0.15, (3, 10)),
    'Desechables':                  (0.30, (6, 20)),
    'Mascotas':                     (0.25, (3, 10)),
}

# Fotos: Imagenes/productos/<SKU>.png, el producto recortado sobre fondo blanco (400 × 400).
# Salen de las fotos de Open Food Facts con recortar_productos.swift (ver CREDITOS.md
# en esa carpeta). Los productos sin archivo salen con el ícono de producto.
RAIZ = os.path.normpath(os.path.join(CARPETA, '..', '..'))


def imagen_de(sku):
    ruta = f'Imagenes/productos/{sku}.png'
    return ruta if os.path.exists(os.path.join(RAIZ, ruta)) else None


def digito_valido(codigo):
    """EAN-13, EAN-8 o UPC-A: el último dígito es de control."""
    if not codigo.isdigit() or len(codigo) not in (8, 12, 13):
        return False
    cuerpo, control = [int(d) for d in codigo[:-1]], int(codigo[-1])
    suma = sum(d * (3 if i % 2 == 0 else 1) for i, d in enumerate(reversed(cuerpo)))
    return (10 - suma % 10) % 10 == control


def sql(valor):
    if valor is None:
        return 'NULL'
    if isinstance(valor, (int, float)):
        return f'{valor:.2f}' if isinstance(valor, float) else str(valor)
    return "'" + str(valor).replace('\\', '\\\\').replace("'", "''") + "'"


def main():
    with open(ENTRADA, encoding='utf-8-sig', newline='') as f:
        filas = list(csv.DictReader(f))

    errores, vistos, renglones = [], set(), []
    for n, fila in enumerate(filas, start=2):
        sku, barras = fila['sku'].strip(), fila['barcode'].strip() or None
        nombre, categoria, unidad = fila['name'].strip(), fila['category'].strip(), fila['unit'].strip()
        if categoria not in POR_CATEGORIA:
            errores.append(f'renglón {n}: categoría desconocida "{categoria}"')
            continue
        if unidad not in ('pz', 'kg', 'paq'):
            errores.append(f'renglón {n}: unidad "{unidad}"')
        if barras and not digito_valido(barras):
            errores.append(f'renglón {n}: código de barras {barras} con dígito de control inválido')
        if barras and barras in vistos:
            errores.append(f'renglón {n}: código de barras {barras} repetido')
        vistos.add(barras)
        if len(nombre) > 100:
            errores.append(f'renglón {n}: nombre de más de 100 caracteres')

        precio = round(float(fila['price']), 2)
        margen, (minimo, maximo) = POR_CATEGORIA[categoria]
        costo = round(precio * (1 - margen), 2)
        renglones.append((sku, barras, nombre, categoria, unidad, precio, costo, minimo, maximo, imagen_de(sku)))

    if errores:
        sys.exit('No se generó nada:\n  ' + '\n  '.join(errores))

    categorias = sorted({r[3] for r in renglones})
    valores = ',\n'.join('  (' + ', '.join(sql(v) for v in r) + ')' for r in renglones)
    por_kilo = sum(1 for r in renglones if r[4] == 'kg')

    salida = f"""-- Ejecutar en phpMyAdmin (pestaña SQL) sobre la base u772860605_DATAK.
-- NO EDITAR A MANO: lo genera sql/catalogo/generar_catalogo.py a partir de sql/catalogo/abarrotes.csv.
--
-- Reemplaza el catálogo de prueba por uno de abarrotes de México: {len(renglones)} productos en
-- {len(categorias)} categorías, {sum(1 for r in renglones if r[1])} con código de barras y {sum(1 for r in renglones if r[9])} con foto (Imagenes/productos/,
-- el producto recortado sobre fondo blanco; los demás salen con el ícono de producto).
--
-- 1. Los productos de prueba pasan a Descontinuado. No se borran: las ventas, los
--    movimientos y las solicitudes de antes los siguen usando.
-- 2. Se crean las categorías que falten y los productos (codigo = SKU, ABR-0001…).
--    Los {por_kilo} que se venden por kilo quedan como Proximamente y sin existencias hasta que
--    exista la venta a granel; los demás, Activo.
-- 3. Cada sucursal activa recibe los productos por pieza y paquete con precio, costo
--    (precio menos el margen típico de la categoría) y existencias inventadas, y una
--    entrada "Inventario inicial" en el kardex a nombre del primer administrador.
--    El gerente los corrige después desde su panel.
--
-- Requiere sql/015 (costo) y sql/021 (codigo_barras y unidad). Se puede correr más de
-- una vez: lo que ya existe (productos o inventario de una sucursal) no se toca.

START TRANSACTION;

-- 1. Productos de prueba
UPDATE Productos SET estado = 'Descontinuado' WHERE codigo NOT LIKE 'ABR-%' AND estado <> 'Descontinuado';

-- 2. Categorías y productos
INSERT INTO Categorias (nombre_categoria)
SELECT n.nombre FROM (
{chr(10).join(('  SELECT ' if i == 0 else '  UNION ALL SELECT ') + sql(c) + (' AS nombre' if i == 0 else '') for i, c in enumerate(categorias))}
) n
WHERE NOT EXISTS (SELECT 1 FROM Categorias c WHERE c.nombre_categoria = n.nombre);

DROP TEMPORARY TABLE IF EXISTS tmp_catalogo;
CREATE TEMPORARY TABLE tmp_catalogo (
  codigo        VARCHAR(50)   NOT NULL PRIMARY KEY,
  codigo_barras VARCHAR(14)   NULL,
  nombre        VARCHAR(100)  NOT NULL,
  categoria     VARCHAR(50)   NOT NULL,
  unidad        VARCHAR(3)    NOT NULL,
  precio        DECIMAL(10,2) NOT NULL,
  costo         DECIMAL(10,2) NOT NULL,
  stock_min     INT           NOT NULL,
  stock_max     INT           NOT NULL,
  imagen        VARCHAR(255)  NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tmp_catalogo (codigo, codigo_barras, nombre, categoria, unidad, precio, costo, stock_min, stock_max, imagen) VALUES
{valores};

INSERT INTO Productos (codigo, codigo_barras, nombre, precio, unidad, imagen, id_categoria, estado)
SELECT t.codigo, t.codigo_barras, t.nombre, t.precio, t.unidad, t.imagen, c.id_categoria,
       IF(t.unidad = 'kg', 'Proximamente', 'Activo')
FROM tmp_catalogo t
JOIN Categorias c ON c.nombre_categoria = t.categoria
ON DUPLICATE KEY UPDATE codigo = Productos.codigo;   -- ya existía: no se toca

-- Fotos: si el producto ya existía (se corrió una versión anterior de este archivo), se
-- le pone la foto actual. Solo se tocan las vacías y las de Imagenes/productos/: una foto
-- que alguien haya subido aparte se respeta.
UPDATE Productos p
JOIN tmp_catalogo t ON t.codigo = p.codigo
SET p.imagen = t.imagen
WHERE (p.imagen IS NULL OR p.imagen LIKE 'Imagenes/productos/%')
  AND NOT (p.imagen <=> t.imagen);

-- 3. Inventario de cada sucursal activa (solo lo que todavía no tiene)
DROP TEMPORARY TABLE IF EXISTS tmp_inventario;
CREATE TEMPORARY TABLE tmp_inventario AS
SELECT s.id_sucursal, p.id_producto, c.nombre_categoria, t.precio, t.costo,
       t.stock_min + MOD(CRC32(CONCAT(t.codigo, '#', s.id_sucursal)), t.stock_max - t.stock_min + 1) AS stock
FROM tmp_catalogo t
JOIN Productos p ON p.codigo = t.codigo
JOIN Categorias c ON c.id_categoria = p.id_categoria
CROSS JOIN Sucursales s
WHERE s.estado = 'Activa'
  AND t.unidad <> 'kg'
  AND NOT EXISTS (SELECT 1 FROM Inventario_Sucursal i WHERE i.id_sucursal = s.id_sucursal AND i.id_producto = p.id_producto);

INSERT INTO Inventario_Sucursal (id_sucursal, id_producto, Categoria_Producto, cantidad_disponible, precio_venta, costo)
SELECT id_sucursal, id_producto, nombre_categoria, stock, precio, costo FROM tmp_inventario;

INSERT INTO Movimientos_Inventario (id_sucursal, id_producto, tipo_movimiento, cantidad, existencia_posterior, motivo_detalle, realizado_por)
SELECT t.id_sucursal, t.id_producto, 'COMPRA_PROVEEDOR', t.stock, t.stock, 'Inventario inicial (catálogo de abarrotes)', a.id_usuario
FROM tmp_inventario t
JOIN (SELECT MIN(id_usuario) AS id_usuario FROM Usuarios WHERE id_rol = 1) a ON a.id_usuario IS NOT NULL;

DROP TEMPORARY TABLE tmp_inventario;
DROP TEMPORARY TABLE tmp_catalogo;

COMMIT;
"""
    with open(SALIDA, 'w', encoding='utf-8') as f:
        f.write(salida)
    print(f'{os.path.relpath(SALIDA)}: {len(renglones)} productos, {len(categorias)} categorías, {por_kilo} por kilo')


if __name__ == '__main__':
    main()
