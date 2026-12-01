-- Ejecutar en phpMyAdmin (pestaña SQL) sobre la base u772860605_DATAK.
-- NO EDITAR A MANO: lo genera sql/catalogo/generar_catalogo.py a partir de sql/catalogo/abarrotes.csv.
--
-- Reemplaza el catálogo de prueba por uno de abarrotes de México: 249 productos en
-- 19 categorías, 128 con código de barras y 111 con foto (Imagenes/productos/,
-- el producto recortado sobre fondo blanco; los demás salen con el ícono de producto).
--
-- 1. Los productos de prueba pasan a Descontinuado. No se borran: las ventas, los
--    movimientos y las solicitudes de antes los siguen usando.
-- 2. Se crean las categorías que falten y los productos (codigo = SKU, ABR-0001…).
--    Los 35 que se venden por kilo quedan como Proximamente y sin existencias hasta que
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
  SELECT 'Abarrotes básicos' AS nombre
  UNION ALL SELECT 'Aceites y condimentos'
  UNION ALL SELECT 'Agua y jugos'
  UNION ALL SELECT 'Bebés'
  UNION ALL SELECT 'Botanas'
  UNION ALL SELECT 'Café, té y bebidas en polvo'
  UNION ALL SELECT 'Cereales'
  UNION ALL SELECT 'Desechables'
  UNION ALL SELECT 'Dulces y chocolates'
  UNION ALL SELECT 'Enlatados y conservas'
  UNION ALL SELECT 'Galletas y pan'
  UNION ALL SELECT 'Granel'
  UNION ALL SELECT 'Higiene personal'
  UNION ALL SELECT 'Limpieza del hogar'
  UNION ALL SELECT 'Lácteos y huevo'
  UNION ALL SELECT 'Mascotas'
  UNION ALL SELECT 'Pastas y sopas'
  UNION ALL SELECT 'Refrescos'
  UNION ALL SELECT 'Salchichonería'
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
  ('ABR-0001', '7501077400708', 'Harina de maíz Maseca 1 kg', 'Abarrotes básicos', 'pz', 26.00, 22.10, 8, 30, 'Imagenes/productos/ABR-0001.png'),
  ('ABR-0002', '7501069210032', 'Harina de trigo Tres Estrellas 1 kg', 'Abarrotes básicos', 'pz', 32.00, 27.20, 8, 30, 'Imagenes/productos/ABR-0002.png'),
  ('ABR-0003', '7501071301452', 'Arroz blanco Verde Valle 1 kg', 'Abarrotes básicos', 'pz', 42.00, 35.70, 8, 30, 'Imagenes/productos/ABR-0003.png'),
  ('ABR-0004', '7501071301742', 'Frijol negro Verde Valle 1 kg', 'Abarrotes básicos', 'pz', 52.00, 44.20, 8, 30, 'Imagenes/productos/ABR-0004.png'),
  ('ABR-0005', '7501071301049', 'Frijol peruano Verde Valle 900 g', 'Abarrotes básicos', 'pz', 55.00, 46.75, 8, 30, 'Imagenes/productos/ABR-0005.png'),
  ('ABR-0006', '7501071301155', 'Lenteja Verde Valle 500 g', 'Abarrotes básicos', 'pz', 32.00, 27.20, 8, 30, 'Imagenes/productos/ABR-0006.png'),
  ('ABR-0007', '7501071301117', 'Garbanzo Verde Valle 500 g', 'Abarrotes básicos', 'pz', 38.00, 32.30, 8, 30, 'Imagenes/productos/ABR-0007.png'),
  ('ABR-0008', '7501071301179', 'Maíz palomero Verde Valle 500 g', 'Abarrotes básicos', 'pz', 30.00, 25.50, 8, 30, 'Imagenes/productos/ABR-0008.png'),
  ('ABR-0009', NULL, 'Azúcar estándar 1 kg', 'Abarrotes básicos', 'pz', 34.00, 28.90, 8, 30, NULL),
  ('ABR-0010', NULL, 'Sal de mesa La Fina 1 kg', 'Abarrotes básicos', 'pz', 22.00, 18.70, 8, 30, NULL),
  ('ABR-0011', NULL, 'Sal de grano 1 kg', 'Abarrotes básicos', 'pz', 16.00, 13.60, 8, 30, NULL),
  ('ABR-0012', '7501005110389', 'Fécula de maíz Maizena 160 g', 'Abarrotes básicos', 'pz', 26.00, 22.10, 8, 30, 'Imagenes/productos/ABR-0012.png'),
  ('ABR-0013', '7501000665747', 'Harina para hot cakes Gamesa 500 g', 'Abarrotes básicos', 'pz', 42.00, 35.70, 8, 30, NULL),
  ('ABR-0014', '7501001030117', 'Polvo para hornear Royal 110 g', 'Abarrotes básicos', 'pz', 32.00, 27.20, 8, 30, 'Imagenes/productos/ABR-0014.png'),
  ('ABR-0015', NULL, 'Gelatina de fresa D''Gari 120 g', 'Abarrotes básicos', 'pz', 16.00, 13.60, 8, 30, NULL),
  ('ABR-0016', NULL, 'Frijol negro a granel', 'Granel', 'kg', 38.00, 30.40, 10, 40, NULL),
  ('ABR-0017', NULL, 'Frijol pinto a granel', 'Granel', 'kg', 40.00, 32.00, 10, 40, NULL),
  ('ABR-0018', NULL, 'Frijol peruano a granel', 'Granel', 'kg', 46.00, 36.80, 10, 40, NULL),
  ('ABR-0019', NULL, 'Frijol bayo a granel', 'Granel', 'kg', 42.00, 33.60, 10, 40, NULL),
  ('ABR-0020', NULL, 'Arroz a granel', 'Granel', 'kg', 30.00, 24.00, 10, 40, NULL),
  ('ABR-0021', NULL, 'Azúcar estándar a granel', 'Granel', 'kg', 30.00, 24.00, 10, 40, NULL),
  ('ABR-0022', NULL, 'Azúcar refinada a granel', 'Granel', 'kg', 34.00, 27.20, 10, 40, NULL),
  ('ABR-0023', NULL, 'Lenteja a granel', 'Granel', 'kg', 38.00, 30.40, 10, 40, NULL),
  ('ABR-0024', NULL, 'Garbanzo a granel', 'Granel', 'kg', 45.00, 36.00, 10, 40, NULL),
  ('ABR-0025', NULL, 'Haba seca a granel', 'Granel', 'kg', 55.00, 44.00, 10, 40, NULL),
  ('ABR-0026', NULL, 'Maíz pozolero a granel', 'Granel', 'kg', 42.00, 33.60, 10, 40, NULL),
  ('ABR-0027', NULL, 'Avena en hojuelas a granel', 'Granel', 'kg', 38.00, 30.40, 10, 40, NULL),
  ('ABR-0028', NULL, 'Harina de trigo a granel', 'Granel', 'kg', 26.00, 20.80, 10, 40, NULL),
  ('ABR-0029', NULL, 'Chile guajillo seco a granel', 'Granel', 'kg', 220.00, 176.00, 10, 40, NULL),
  ('ABR-0030', NULL, 'Chile de árbol seco a granel', 'Granel', 'kg', 260.00, 208.00, 10, 40, NULL),
  ('ABR-0031', '7501039121610', 'Aceite vegetal de soya Nutrioli 850 ml', 'Aceites y condimentos', 'pz', 52.00, 42.64, 6, 24, 'Imagenes/productos/ABR-0031.png'),
  ('ABR-0032', '7502223772250', 'Aceite Capullo 840 ml', 'Aceites y condimentos', 'pz', 58.00, 47.56, 6, 24, 'Imagenes/productos/ABR-0032.png'),
  ('ABR-0033', '7502223774025', 'Manteca vegetal Inca 1 kg', 'Aceites y condimentos', 'pz', 62.00, 50.84, 6, 24, 'Imagenes/productos/ABR-0033.png'),
  ('ABR-0034', '7501003340139', 'Mayonesa con jugo de limón McCormick 390 g', 'Aceites y condimentos', 'pz', 46.00, 37.72, 6, 24, 'Imagenes/productos/ABR-0034.png'),
  ('ABR-0035', '7501003340122', 'Mayonesa con jugo de limón McCormick 190 g', 'Aceites y condimentos', 'pz', 28.00, 22.96, 6, 24, 'Imagenes/productos/ABR-0035.png'),
  ('ABR-0036', '7501003335029', 'Mostaza McCormick 210 g', 'Aceites y condimentos', 'pz', 24.00, 19.68, 6, 24, 'Imagenes/productos/ABR-0036.png'),
  ('ABR-0037', '75053901', 'Salsa catsup Del Monte 320 g', 'Aceites y condimentos', 'pz', 30.00, 24.60, 6, 24, 'Imagenes/productos/ABR-0037.png'),
  ('ABR-0038', NULL, 'Salsa picante Valentina 370 ml', 'Aceites y condimentos', 'pz', 20.00, 16.40, 6, 24, NULL),
  ('ABR-0039', '7501001604103', 'Jugo sazonador Maggi 100 ml', 'Aceites y condimentos', 'pz', 38.00, 31.16, 6, 24, 'Imagenes/productos/ABR-0039.png'),
  ('ABR-0040', '7501059204102', 'Salsa tipo inglesa Maggi 100 ml', 'Aceites y condimentos', 'pz', 36.00, 29.52, 6, 24, NULL),
  ('ABR-0041', '7506306310209', 'Caldo de pollo en polvo Knorr 105 g', 'Aceites y condimentos', 'pz', 26.00, 21.32, 6, 24, NULL),
  ('ABR-0042', NULL, 'Mole poblano en pasta Doña María 235 g', 'Aceites y condimentos', 'pz', 55.00, 45.10, 6, 24, NULL),
  ('ABR-0043', NULL, 'Vinagre blanco 500 ml', 'Aceites y condimentos', 'pz', 16.00, 13.12, 6, 24, NULL),
  ('ABR-0044', '7501003301895', 'Ajo en polvo McCormick 77 g', 'Aceites y condimentos', 'pz', 45.00, 36.90, 6, 24, 'Imagenes/productos/ABR-0044.png'),
  ('ABR-0045', '7501003311429', 'Orégano McCormick 23 g', 'Aceites y condimentos', 'pz', 30.00, 24.60, 6, 24, 'Imagenes/productos/ABR-0045.png'),
  ('ABR-0046', NULL, 'Pasta de achiote La Anita 100 g', 'Aceites y condimentos', 'pz', 18.00, 14.76, 6, 24, NULL),
  ('ABR-0047', NULL, 'Pimienta negra molida en sobre 15 g', 'Aceites y condimentos', 'pz', 12.00, 9.84, 6, 24, NULL),
  ('ABR-0048', '7501045403007', 'Atún en agua Dolores 140 g', 'Enlatados y conservas', 'pz', 28.00, 22.40, 8, 30, 'Imagenes/productos/ABR-0048.png'),
  ('ABR-0049', '7501041418234', 'Atún en agua Tuny 140 g', 'Enlatados y conservas', 'pz', 26.00, 20.80, 8, 30, NULL),
  ('ABR-0050', '7501041419071', 'Atún en aceite Tuny 140 g', 'Enlatados y conservas', 'pz', 26.00, 20.80, 8, 30, 'Imagenes/productos/ABR-0050.png'),
  ('ABR-0051', NULL, 'Sardinas en salsa de tomate lata 425 g', 'Enlatados y conservas', 'pz', 40.00, 32.00, 8, 30, NULL),
  ('ABR-0052', '7501017005062', 'Chiles jalapeños en nachos La Costeña 220 g', 'Enlatados y conservas', 'pz', 22.00, 17.60, 8, 30, 'Imagenes/productos/ABR-0052.png'),
  ('ABR-0053', '7501052478319', 'Chiles chipotles Clemente Jacques 220 g', 'Enlatados y conservas', 'pz', 30.00, 24.00, 8, 30, 'Imagenes/productos/ABR-0053.png'),
  ('ABR-0054', '7501017005321', 'Elote dorado La Costeña 220 g', 'Enlatados y conservas', 'pz', 20.00, 16.00, 8, 30, 'Imagenes/productos/ABR-0054.png'),
  ('ABR-0055', '7501003124180', 'Chícharos con zanahoria Herdez 400 g', 'Enlatados y conservas', 'pz', 28.00, 22.40, 8, 30, 'Imagenes/productos/ABR-0055.png'),
  ('ABR-0056', '7501071308604', 'Frijoles refritos negros Isadora 430 g', 'Enlatados y conservas', 'pz', 28.00, 22.40, 8, 30, NULL),
  ('ABR-0057', '7501071307782', 'Frijoles refritos bayos Isadora 430 g', 'Enlatados y conservas', 'pz', 28.00, 22.40, 8, 30, 'Imagenes/productos/ABR-0057.png'),
  ('ABR-0058', '7501052420165', 'Frijoles refritos negros La Sierra 430 g', 'Enlatados y conservas', 'pz', 25.00, 20.00, 8, 30, 'Imagenes/productos/ABR-0058.png'),
  ('ABR-0059', '7501003127235', 'Salsa mexicana casera Herdez 210 g', 'Enlatados y conservas', 'pz', 24.00, 19.20, 8, 30, 'Imagenes/productos/ABR-0059.png'),
  ('ABR-0060', '7501003123435', 'Champiñones en trocitos Herdez 186 g', 'Enlatados y conservas', 'pz', 26.00, 20.80, 8, 30, 'Imagenes/productos/ABR-0060.png'),
  ('ABR-0061', '7501055908080', 'Leche evaporada Alpura 356 ml', 'Enlatados y conservas', 'pz', 26.00, 20.80, 8, 30, 'Imagenes/productos/ABR-0061.png'),
  ('ABR-0062', '7501058651662', 'Leche condensada La Lechera 325 g', 'Enlatados y conservas', 'pz', 38.00, 30.40, 8, 30, 'Imagenes/productos/ABR-0062.png'),
  ('ABR-0063', '7501052477206', 'Piña en rebanadas en almíbar Clemente Jacques 800 g', 'Enlatados y conservas', 'pz', 48.00, 38.40, 8, 30, 'Imagenes/productos/ABR-0063.png'),
  ('ABR-0064', '7501003336125', 'Mermelada de fresa McCormick 270 g', 'Enlatados y conservas', 'pz', 38.00, 30.40, 8, 30, 'Imagenes/productos/ABR-0064.png'),
  ('ABR-0065', NULL, 'Puré de tomate Del Fuerte 210 g', 'Enlatados y conservas', 'pz', 12.00, 9.60, 8, 30, NULL),
  ('ABR-0066', '7501018310028', 'Sopa de fideo La Moderna 200 g', 'Pastas y sopas', 'pz', 11.00, 8.80, 15, 45, 'Imagenes/productos/ABR-0066.png'),
  ('ABR-0067', '7501018310523', 'Sopa de codo La Moderna 200 g', 'Pastas y sopas', 'pz', 11.00, 8.80, 15, 45, 'Imagenes/productos/ABR-0067.png'),
  ('ABR-0068', '7501018310257', 'Sopa de letra La Moderna 200 g', 'Pastas y sopas', 'pz', 11.00, 8.80, 15, 45, 'Imagenes/productos/ABR-0068.png'),
  ('ABR-0069', '7501018310578', 'Sopa de caracol La Moderna 200 g', 'Pastas y sopas', 'pz', 11.00, 8.80, 15, 45, 'Imagenes/productos/ABR-0069.png'),
  ('ABR-0070', '7501018310097', 'Sopa de macarrón La Moderna 200 g', 'Pastas y sopas', 'pz', 11.00, 8.80, 15, 45, 'Imagenes/productos/ABR-0070.png'),
  ('ABR-0071', NULL, 'Espagueti La Moderna 200 g', 'Pastas y sopas', 'pz', 12.00, 9.60, 15, 45, NULL),
  ('ABR-0072', NULL, 'Sopa de estrella La Moderna 200 g', 'Pastas y sopas', 'pz', 11.00, 8.80, 15, 45, NULL),
  ('ABR-0073', '7501005129923', 'Sopa de fideo Knorr 95 g', 'Pastas y sopas', 'pz', 14.00, 11.20, 15, 45, 'Imagenes/productos/ABR-0073.png'),
  ('ABR-0074', NULL, 'Sopa instantánea Maruchan sabor pollo 64 g', 'Pastas y sopas', 'pz', 15.00, 12.00, 15, 45, NULL),
  ('ABR-0075', NULL, 'Sopa instantánea Maruchan sabor camarón con limón y habanero 64 g', 'Pastas y sopas', 'pz', 15.00, 12.00, 15, 45, NULL),
  ('ABR-0076', NULL, 'Café soluble Nescafé Clásico 42 g', 'Café, té y bebidas en polvo', 'pz', 38.00, 31.16, 5, 20, NULL),
  ('ABR-0077', NULL, 'Café soluble Nescafé Clásico 120 g', 'Café, té y bebidas en polvo', 'pz', 95.00, 77.90, 5, 20, NULL),
  ('ABR-0078', '7501052411804', 'Café soluble Legal 80 g', 'Café, té y bebidas en polvo', 'pz', 42.00, 34.44, 5, 20, 'Imagenes/productos/ABR-0078.png'),
  ('ABR-0079', '7501058634849', 'Café soluble Nescafé Dolca 170 g', 'Café, té y bebidas en polvo', 'pz', 85.00, 69.70, 5, 20, 'Imagenes/productos/ABR-0079.png'),
  ('ABR-0080', '7501058645302', 'Sustituto de crema Coffee-mate 400 g', 'Café, té y bebidas en polvo', 'pz', 75.00, 61.50, 5, 20, NULL),
  ('ABR-0081', '7506475101462', 'Chocolate de mesa Abuelita 630 g', 'Café, té y bebidas en polvo', 'pz', 95.00, 77.90, 5, 20, 'Imagenes/productos/ABR-0081.png'),
  ('ABR-0082', '7506205802157', 'Chocolate en polvo Choco Milk 400 g', 'Café, té y bebidas en polvo', 'pz', 62.00, 50.84, 5, 20, 'Imagenes/productos/ABR-0082.png'),
  ('ABR-0083', '7501005106801', 'Atole Maizena sabor fresa 47 g', 'Café, té y bebidas en polvo', 'pz', 12.00, 9.84, 5, 20, 'Imagenes/productos/ABR-0083.png'),
  ('ABR-0084', '7501005106979', 'Atole Maizena sabor vainilla 47 g', 'Café, té y bebidas en polvo', 'pz', 12.00, 9.84, 5, 20, 'Imagenes/productos/ABR-0084.png'),
  ('ABR-0085', '7501003306609', 'Té de manzanilla McCormick 20 sobres', 'Café, té y bebidas en polvo', 'pz', 28.00, 22.96, 5, 20, NULL),
  ('ABR-0086', '7501008042342', 'Cereal Corn Flakes Kellogg''s 300 g', 'Cereales', 'pz', 48.00, 39.36, 4, 15, 'Imagenes/productos/ABR-0086.png'),
  ('ABR-0087', '7501008057346', 'Cereal Zucaritas Kellogg''s 620 g', 'Cereales', 'pz', 95.00, 77.90, 4, 15, 'Imagenes/productos/ABR-0087.png'),
  ('ABR-0088', '7501059243873', 'Cereal Cheerios Miel Nestlé 480 g', 'Cereales', 'pz', 78.00, 63.96, 4, 15, 'Imagenes/productos/ABR-0088.png'),
  ('ABR-0089', '7501761810394', 'Avena Quaker 3 minutos 400 g', 'Cereales', 'pz', 38.00, 31.16, 4, 15, 'Imagenes/productos/ABR-0089.png'),
  ('ABR-0090', NULL, 'Granola a granel', 'Cereales', 'kg', 90.00, 73.80, 4, 15, NULL),
  ('ABR-0091', '7500810029183', 'Pan blanco Bimbo 620 g', 'Galletas y pan', 'pz', 56.00, 44.80, 8, 30, 'Imagenes/productos/ABR-0091.png'),
  ('ABR-0092', '7500810022061', 'Pan integral Bimbo 620 g', 'Galletas y pan', 'pz', 60.00, 48.00, 8, 30, NULL),
  ('ABR-0093', '7501000111503', 'Medias noches Bimbo 340 g', 'Galletas y pan', 'pz', 52.00, 41.60, 8, 30, 'Imagenes/productos/ABR-0093.png'),
  ('ABR-0094', '7501000111800', 'Pan tostado clásico Bimbo 210 g', 'Galletas y pan', 'pz', 38.00, 30.40, 8, 30, 'Imagenes/productos/ABR-0094.png'),
  ('ABR-0095', '7501000111855', 'Pan molido Bimbo 210 g', 'Galletas y pan', 'pz', 28.00, 22.40, 8, 30, 'Imagenes/productos/ABR-0095.png'),
  ('ABR-0096', '7501000112401', 'Mantecadas Bimbo 125 g', 'Galletas y pan', 'pz', 30.00, 24.00, 8, 30, 'Imagenes/productos/ABR-0096.png'),
  ('ABR-0097', '7501000112425', 'Donitas espolvoreadas Bimbo 105 g', 'Galletas y pan', 'pz', 28.00, 22.40, 8, 30, 'Imagenes/productos/ABR-0097.png'),
  ('ABR-0098', '7501000112784', 'Nito Bimbo 62 g', 'Galletas y pan', 'pz', 20.00, 16.00, 8, 30, 'Imagenes/productos/ABR-0098.png'),
  ('ABR-0099', '7501000153107', 'Gansito Marinela 50 g', 'Galletas y pan', 'pz', 22.00, 17.60, 8, 30, 'Imagenes/productos/ABR-0099.png'),
  ('ABR-0100', '7501000153800', 'Pingüinos Marinela 80 g', 'Galletas y pan', 'pz', 26.00, 20.80, 8, 30, 'Imagenes/productos/ABR-0100.png'),
  ('ABR-0101', '7501030427193', 'Barritas de fresa Marinela 67 g', 'Galletas y pan', 'pz', 20.00, 16.00, 8, 30, 'Imagenes/productos/ABR-0101.png'),
  ('ABR-0102', NULL, 'Galletas Príncipe Marinela 105 g', 'Galletas y pan', 'pz', 22.00, 17.60, 8, 30, NULL),
  ('ABR-0103', '75002220', 'Canelitas Marinela 60 g', 'Galletas y pan', 'pz', 18.00, 14.40, 8, 30, 'Imagenes/productos/ABR-0103.png'),
  ('ABR-0104', NULL, 'Galletas Marías Gamesa 170 g', 'Galletas y pan', 'pz', 22.00, 17.60, 8, 30, NULL),
  ('ABR-0105', '7501000664221', 'Galletas Saladitas Gamesa 186 g', 'Galletas y pan', 'pz', 26.00, 20.80, 8, 30, 'Imagenes/productos/ABR-0105.png'),
  ('ABR-0106', '7500478014569', 'Galletas Chokis Gamesa 76 g', 'Galletas y pan', 'pz', 20.00, 16.00, 8, 30, 'Imagenes/productos/ABR-0106.png'),
  ('ABR-0107', '7500478002894', 'Galletas Emperador chocolate Gamesa 171 g', 'Galletas y pan', 'pz', 30.00, 24.00, 8, 30, 'Imagenes/productos/ABR-0107.png'),
  ('ABR-0108', '7501054910084', 'Tortillas de harina Mission 10 pz 250 g', 'Galletas y pan', 'pz', 32.00, 25.60, 8, 30, 'Imagenes/productos/ABR-0108.png'),
  ('ABR-0109', '7501000157075', 'Tostadas onduladas Milpa Real 360 g', 'Galletas y pan', 'pz', 42.00, 33.60, 8, 30, 'Imagenes/productos/ABR-0109.png'),
  ('ABR-0110', NULL, 'Tortilla de maíz', 'Galletas y pan', 'kg', 24.00, 19.20, 8, 30, NULL),
  ('ABR-0111', NULL, 'Bolillo', 'Galletas y pan', 'pz', 3.50, 2.80, 8, 30, NULL),
  ('ABR-0112', '7501011101456', 'Papas Sabritas original 42 g', 'Botanas', 'pz', 20.00, 15.00, 15, 45, 'Imagenes/productos/ABR-0112.png'),
  ('ABR-0113', '7501011101463', 'Papas Sabritas adobadas 42 g', 'Botanas', 'pz', 20.00, 15.00, 15, 45, 'Imagenes/productos/ABR-0113.png'),
  ('ABR-0114', '7501011101678', 'Papas Sabritas limón 46 g', 'Botanas', 'pz', 20.00, 15.00, 15, 45, 'Imagenes/productos/ABR-0114.png'),
  ('ABR-0115', '7501011123588', 'Doritos Nacho 61 g', 'Botanas', 'pz', 20.00, 15.00, 15, 45, 'Imagenes/productos/ABR-0115.png'),
  ('ABR-0116', '7501011143586', 'Cheetos Torciditos 58 g', 'Botanas', 'pz', 18.00, 13.50, 15, 45, 'Imagenes/productos/ABR-0116.png'),
  ('ABR-0117', '7501011111028', 'Rancheritos Sabritas 60 g', 'Botanas', 'pz', 18.00, 13.50, 15, 45, 'Imagenes/productos/ABR-0117.png'),
  ('ABR-0118', '7501011110335', 'Fritos limón y sal 62 g', 'Botanas', 'pz', 18.00, 13.50, 15, 45, 'Imagenes/productos/ABR-0118.png'),
  ('ABR-0119', '7500478018628', 'Tostitos salsa verde 57 g', 'Botanas', 'pz', 20.00, 15.00, 15, 45, 'Imagenes/productos/ABR-0119.png'),
  ('ABR-0120', '7501030424536', 'Takis Fuego Barcel 56 g', 'Botanas', 'pz', 20.00, 15.00, 15, 45, 'Imagenes/productos/ABR-0120.png'),
  ('ABR-0121', '7500810024553', 'Papas Chips jalapeño Barcel 62 g', 'Botanas', 'pz', 20.00, 15.00, 15, 45, NULL),
  ('ABR-0122', '7501011143524', 'Cacahuates surtido salado Mafer 65 g', 'Botanas', 'pz', 18.00, 13.50, 15, 45, 'Imagenes/productos/ABR-0122.png'),
  ('ABR-0123', '7500478012756', 'Cacahuates Kacang sal y limón 69 g', 'Botanas', 'pz', 18.00, 13.50, 15, 45, 'Imagenes/productos/ABR-0123.png'),
  ('ABR-0124', '7501006559026', 'Palomitas para microondas Act II mantequilla extra 80 g', 'Botanas', 'pz', 18.00, 13.50, 15, 45, 'Imagenes/productos/ABR-0124.png'),
  ('ABR-0125', '7501011151079', 'Chicharrón de cerdo Sabritas 30 g', 'Botanas', 'pz', 22.00, 16.50, 15, 45, NULL),
  ('ABR-0126', NULL, 'Cacahuate tostado con sal a granel', 'Botanas', 'kg', 110.00, 82.50, 15, 45, NULL),
  ('ABR-0127', NULL, 'Chicharrón de harina a granel', 'Botanas', 'kg', 60.00, 45.00, 15, 45, NULL),
  ('ABR-0128', '7506174512248', 'Chocolate Snickers almendras 48 g', 'Dulces y chocolates', 'pz', 22.00, 15.40, 20, 60, NULL),
  ('ABR-0129', NULL, 'Chocolate Carlos V 18 g', 'Dulces y chocolates', 'pz', 10.00, 7.00, 20, 60, NULL),
  ('ABR-0130', NULL, 'Mazapán De la Rosa 28 g', 'Dulces y chocolates', 'pz', 6.00, 4.20, 20, 60, NULL),
  ('ABR-0131', NULL, 'Pulparindo De la Rosa 14 g', 'Dulces y chocolates', 'pz', 6.00, 4.20, 20, 60, NULL),
  ('ABR-0132', NULL, 'Bubulubu Ricolino 35 g', 'Dulces y chocolates', 'pz', 12.00, 8.40, 20, 60, NULL),
  ('ABR-0133', NULL, 'Paleta Payaso Ricolino 45 g', 'Dulces y chocolates', 'pz', 20.00, 14.00, 20, 60, NULL),
  ('ABR-0134', '7502226815022', 'Paleta Lucas Muecas chamoy 24 g', 'Dulces y chocolates', 'pz', 10.00, 7.00, 20, 60, 'Imagenes/productos/ABR-0134.png'),
  ('ABR-0135', '7506105606053', 'Chicles Trident menta 30.6 g', 'Dulces y chocolates', 'pz', 20.00, 14.00, 20, 60, 'Imagenes/productos/ABR-0135.png'),
  ('ABR-0136', NULL, 'Oblea con cajeta', 'Dulces y chocolates', 'pz', 8.00, 5.60, 20, 60, NULL),
  ('ABR-0137', NULL, 'Palanqueta de cacahuate', 'Dulces y chocolates', 'pz', 10.00, 7.00, 20, 60, NULL),
  ('ABR-0138', NULL, 'Paleta de caramelo', 'Dulces y chocolates', 'pz', 3.00, 2.10, 20, 60, NULL),
  ('ABR-0139', '75007614', 'Refresco Coca-Cola – 600 ml', 'Refrescos', 'pz', 21.00, 17.22, 24, 72, 'Imagenes/productos/ABR-0139.png'),
  ('ABR-0140', '7501055361540', 'Refresco Coca-Cola – 355 ml', 'Refrescos', 'pz', 19.00, 15.58, 24, 72, 'Imagenes/productos/ABR-0140.png'),
  ('ABR-0141', '7501055302925', 'Refresco Coca-Cola – 2 L', 'Refrescos', 'pz', 40.00, 32.80, 24, 72, 'Imagenes/productos/ABR-0141.png'),
  ('ABR-0142', '7501055304745', 'Refresco Coca-Cola – 3 L', 'Refrescos', 'pz', 52.00, 42.64, 24, 72, NULL),
  ('ABR-0143', '7501055320639', 'Refresco Coca-Cola sin azúcar 600 ml', 'Refrescos', 'pz', 21.00, 17.22, 24, 72, 'Imagenes/productos/ABR-0143.png'),
  ('ABR-0144', '7501031310012', 'Refresco Pepsi – 600 ml', 'Refrescos', 'pz', 18.00, 14.76, 24, 72, 'Imagenes/productos/ABR-0144.png'),
  ('ABR-0145', '7501031312405', 'Refresco Pepsi – 2 L', 'Refrescos', 'pz', 32.00, 26.24, 24, 72, NULL),
  ('ABR-0146', '7501031310098', 'Refresco Pepsi – 3 L', 'Refrescos', 'pz', 42.00, 34.44, 24, 72, NULL),
  ('ABR-0147', '7501055305629', 'Refresco Sprite 600 ml', 'Refrescos', 'pz', 20.00, 16.40, 24, 72, 'Imagenes/productos/ABR-0147.png'),
  ('ABR-0148', NULL, 'Refresco Fanta naranja 600 ml', 'Refrescos', 'pz', 20.00, 16.40, 24, 72, NULL),
  ('ABR-0149', '7501055303786', 'Refresco Fresca toronja 600 ml', 'Refrescos', 'pz', 20.00, 16.40, 24, 72, 'Imagenes/productos/ABR-0149.png'),
  ('ABR-0150', '7501055339983', 'Refresco Sidral Mundet 600 ml', 'Refrescos', 'pz', 20.00, 16.40, 24, 72, 'Imagenes/productos/ABR-0150.png'),
  ('ABR-0151', '7501031360024', 'Refresco Manzanita Sol 600 ml', 'Refrescos', 'pz', 18.00, 14.76, 24, 72, 'Imagenes/productos/ABR-0151.png'),
  ('ABR-0152', '7501071120183', 'Refresco Squirt 600 ml', 'Refrescos', 'pz', 18.00, 14.76, 24, 72, 'Imagenes/productos/ABR-0152.png'),
  ('ABR-0153', NULL, 'Refresco Jarritos tamarindo 600 ml', 'Refrescos', 'pz', 17.00, 13.94, 24, 72, NULL),
  ('ABR-0154', NULL, 'Refresco Mirinda naranja 600 ml', 'Refrescos', 'pz', 18.00, 14.76, 24, 72, NULL),
  ('ABR-0155', '7501055307906', 'Agua purificada Ciel 600 ml', 'Agua y jugos', 'pz', 12.00, 9.36, 12, 48, 'Imagenes/productos/ABR-0155.png'),
  ('ABR-0156', '7501055310883', 'Agua purificada Ciel 1 l', 'Agua y jugos', 'pz', 15.00, 11.70, 12, 48, 'Imagenes/productos/ABR-0156.png'),
  ('ABR-0157', '7501055304721', 'Agua purificada Ciel 1.5 l', 'Agua y jugos', 'pz', 18.00, 14.04, 12, 48, 'Imagenes/productos/ABR-0157.png'),
  ('ABR-0158', '7501086801046', 'Agua purificada Epura 1 l', 'Agua y jugos', 'pz', 14.00, 10.92, 12, 48, 'Imagenes/productos/ABR-0158.png'),
  ('ABR-0159', NULL, 'Agua purificada Bonafont 1.5 l', 'Agua y jugos', 'pz', 17.00, 13.26, 12, 48, NULL),
  ('ABR-0160', NULL, 'Garrafón de agua purificada 20 l (relleno)', 'Agua y jugos', 'pz', 40.00, 31.20, 12, 48, NULL),
  ('ABR-0161', NULL, 'Agua mineral Peñafiel 600 ml', 'Agua y jugos', 'pz', 18.00, 14.04, 12, 48, NULL),
  ('ABR-0162', NULL, 'Agua mineral Topo Chico 600 ml', 'Agua y jugos', 'pz', 24.00, 18.72, 12, 48, NULL),
  ('ABR-0163', '7501125104411', 'Suero oral Electrolit sabor coco 625 ml', 'Agua y jugos', 'pz', 28.00, 21.84, 12, 48, 'Imagenes/productos/ABR-0163.png'),
  ('ABR-0164', '7501125144851', 'Suero oral Electrolit sabor uva 625 ml', 'Agua y jugos', 'pz', 28.00, 21.84, 12, 48, 'Imagenes/productos/ABR-0164.png'),
  ('ABR-0165', '7501055310791', 'Bebida Powerade Ion4 lima-limón 600 ml', 'Agua y jugos', 'pz', 24.00, 18.72, 12, 48, 'Imagenes/productos/ABR-0165.png'),
  ('ABR-0166', '7501055331628', 'Néctar Del Valle guayaba 413 ml', 'Agua y jugos', 'pz', 18.00, 14.04, 12, 48, NULL),
  ('ABR-0167', '7501013103212', 'Bebida Jumex durazno 1 l', 'Agua y jugos', 'pz', 30.00, 23.40, 12, 48, 'Imagenes/productos/ABR-0167.png'),
  ('ABR-0168', '75003135', 'Bebida Boing guayaba 500 ml', 'Agua y jugos', 'pz', 17.00, 13.26, 12, 48, 'Imagenes/productos/ABR-0168.png'),
  ('ABR-0169', NULL, 'Hielo en bolsa 5 kg', 'Agua y jugos', 'pz', 30.00, 23.40, 12, 48, NULL),
  ('ABR-0170', '7501020565935', 'Leche entera Lala 1 l', 'Lácteos y huevo', 'pz', 30.00, 26.40, 8, 30, 'Imagenes/productos/ABR-0170.png'),
  ('ABR-0171', NULL, 'Leche deslactosada Lala 1 l', 'Lácteos y huevo', 'pz', 32.00, 28.16, 8, 30, NULL),
  ('ABR-0172', NULL, 'Leche Alpura Clásica 1 l', 'Lácteos y huevo', 'pz', 32.00, 28.16, 8, 30, NULL),
  ('ABR-0173', '7501295600126', 'Leche entera Santa Clara 1 l', 'Lácteos y huevo', 'pz', 36.00, 31.68, 8, 30, 'Imagenes/productos/ABR-0173.png'),
  ('ABR-0174', '7501020561159', 'Yoghurt bebible Lala fresa 220 g', 'Lácteos y huevo', 'pz', 16.00, 14.08, 8, 30, 'Imagenes/productos/ABR-0174.png'),
  ('ABR-0175', NULL, 'Yakult paquete 5 pz', 'Lácteos y huevo', 'paq', 45.00, 39.60, 8, 30, NULL),
  ('ABR-0176', '7501020511451', 'Crema Lala 450 ml', 'Lácteos y huevo', 'pz', 42.00, 36.96, 8, 30, 'Imagenes/productos/ABR-0176.png'),
  ('ABR-0177', '7501020515299', 'Media crema Lala 250 ml', 'Lácteos y huevo', 'pz', 22.00, 19.36, 8, 30, 'Imagenes/productos/ABR-0177.png'),
  ('ABR-0178', '7501055909520', 'Crema ácida Alpura 200 ml', 'Lácteos y huevo', 'pz', 25.00, 22.00, 8, 30, NULL),
  ('ABR-0179', '7501020512304', 'Queso panela Lala 200 g', 'Lácteos y huevo', 'pz', 42.00, 36.96, 8, 30, 'Imagenes/productos/ABR-0179.png'),
  ('ABR-0180', '7501020537383', 'Queso amarillo americano Lala 144 g', 'Lácteos y huevo', 'pz', 30.00, 26.40, 8, 30, 'Imagenes/productos/ABR-0180.png'),
  ('ABR-0181', '7501002615122', 'Queso crema Philadelphia 190 g', 'Lácteos y huevo', 'pz', 45.00, 39.60, 8, 30, 'Imagenes/productos/ABR-0181.png'),
  ('ABR-0182', '7501013610024', 'Mantequilla sin sal Gloria 90 g', 'Lácteos y huevo', 'pz', 28.00, 24.64, 8, 30, NULL),
  ('ABR-0183', '7501040082139', 'Margarina con sal La Villita 90 g', 'Lácteos y huevo', 'pz', 14.00, 12.32, 8, 30, 'Imagenes/productos/ABR-0183.png'),
  ('ABR-0184', NULL, 'Queso Oaxaca a granel', 'Lácteos y huevo', 'kg', 180.00, 158.40, 8, 30, NULL),
  ('ABR-0185', NULL, 'Queso fresco a granel', 'Lácteos y huevo', 'kg', 140.00, 123.20, 8, 30, NULL),
  ('ABR-0186', '7503000555011', 'Huevo blanco San Juan 12 pz', 'Lácteos y huevo', 'pz', 45.00, 39.60, 8, 30, 'Imagenes/productos/ABR-0186.png'),
  ('ABR-0187', NULL, 'Huevo blanco a granel', 'Lácteos y huevo', 'kg', 48.00, 42.24, 8, 30, NULL),
  ('ABR-0188', NULL, 'Jamón de pavo a granel', 'Salchichonería', 'kg', 150.00, 120.00, 5, 20, NULL),
  ('ABR-0189', NULL, 'Jamón de pierna a granel', 'Salchichonería', 'kg', 190.00, 152.00, 5, 20, NULL),
  ('ABR-0190', NULL, 'Salchicha de pavo a granel', 'Salchichonería', 'kg', 110.00, 88.00, 5, 20, NULL),
  ('ABR-0191', NULL, 'Queso de puerco a granel', 'Salchichonería', 'kg', 160.00, 128.00, 5, 20, NULL),
  ('ABR-0192', NULL, 'Chorizo a granel', 'Salchichonería', 'kg', 150.00, 120.00, 5, 20, NULL),
  ('ABR-0193', NULL, 'Longaniza a granel', 'Salchichonería', 'kg', 150.00, 120.00, 5, 20, NULL),
  ('ABR-0194', NULL, 'Mortadela a granel', 'Salchichonería', 'kg', 100.00, 80.00, 5, 20, NULL),
  ('ABR-0195', NULL, 'Salami a granel', 'Salchichonería', 'kg', 200.00, 160.00, 5, 20, NULL),
  ('ABR-0196', NULL, 'Queso amarillo rebanado a granel', 'Salchichonería', 'kg', 180.00, 144.00, 5, 20, NULL),
  ('ABR-0197', NULL, 'Tocino a granel', 'Salchichonería', 'kg', 250.00, 200.00, 5, 20, NULL),
  ('ABR-0198', '7501040000300', 'Jamón de pavo San Rafael 300 g', 'Salchichonería', 'pz', 62.00, 49.60, 5, 20, 'Imagenes/productos/ABR-0198.png'),
  ('ABR-0199', '7501057720345', 'Salchicha viena Zwan 500 g', 'Salchichonería', 'pz', 55.00, 44.00, 5, 20, 'Imagenes/productos/ABR-0199.png'),
  ('ABR-0200', NULL, 'Detergente en polvo Roma 1 kg', 'Limpieza del hogar', 'pz', 40.00, 31.20, 5, 18, NULL),
  ('ABR-0201', NULL, 'Detergente en polvo Foca 1 kg', 'Limpieza del hogar', 'pz', 48.00, 37.44, 5, 18, NULL),
  ('ABR-0202', NULL, 'Detergente líquido para ropa 1 l', 'Limpieza del hogar', 'pz', 40.00, 31.20, 5, 18, NULL),
  ('ABR-0203', NULL, 'Jabón de lavandería Zote rosa 400 g', 'Limpieza del hogar', 'pz', 24.00, 18.72, 5, 18, NULL),
  ('ABR-0204', NULL, 'Suavizante de telas Suavitel 850 ml', 'Limpieza del hogar', 'pz', 32.00, 24.96, 5, 18, NULL),
  ('ABR-0205', NULL, 'Blanqueador Cloralex 950 ml', 'Limpieza del hogar', 'pz', 20.00, 15.60, 5, 18, NULL),
  ('ABR-0206', NULL, 'Limpiador Pinol original 828 ml', 'Limpieza del hogar', 'pz', 32.00, 24.96, 5, 18, NULL),
  ('ABR-0207', NULL, 'Limpiador multiusos Fabuloso lavanda 1 l', 'Limpieza del hogar', 'pz', 30.00, 23.40, 5, 18, NULL),
  ('ABR-0208', NULL, 'Lavatrastes líquido 750 ml', 'Limpieza del hogar', 'pz', 32.00, 24.96, 5, 18, NULL),
  ('ABR-0209', NULL, 'Fibra para trastes', 'Limpieza del hogar', 'pz', 12.00, 9.36, 5, 18, NULL),
  ('ABR-0210', NULL, 'Esponja con fibra', 'Limpieza del hogar', 'pz', 12.00, 9.36, 5, 18, NULL),
  ('ABR-0211', NULL, 'Escoba de plástico', 'Limpieza del hogar', 'pz', 55.00, 42.90, 5, 18, NULL),
  ('ABR-0212', NULL, 'Trapeador de algodón', 'Limpieza del hogar', 'pz', 50.00, 39.00, 5, 18, NULL),
  ('ABR-0213', NULL, 'Jerga', 'Limpieza del hogar', 'pz', 18.00, 14.04, 5, 18, NULL),
  ('ABR-0214', NULL, 'Insecticida en aerosol 400 ml', 'Limpieza del hogar', 'pz', 75.00, 58.50, 5, 18, NULL),
  ('ABR-0215', NULL, 'Guantes de hule para limpieza (par)', 'Limpieza del hogar', 'pz', 30.00, 23.40, 5, 18, NULL),
  ('ABR-0216', NULL, 'Cerillos de madera (caja)', 'Limpieza del hogar', 'pz', 6.00, 4.68, 5, 18, NULL),
  ('ABR-0217', NULL, 'Veladora de vaso', 'Limpieza del hogar', 'pz', 20.00, 15.60, 5, 18, NULL),
  ('ABR-0218', NULL, 'Papel higiénico Pétalo 4 rollos', 'Higiene personal', 'paq', 36.00, 27.00, 5, 18, NULL),
  ('ABR-0219', NULL, 'Papel higiénico Regio 4 rollos', 'Higiene personal', 'paq', 42.00, 31.50, 5, 18, NULL),
  ('ABR-0220', NULL, 'Papel higiénico (rollo)', 'Higiene personal', 'pz', 9.00, 6.75, 5, 18, NULL),
  ('ABR-0221', NULL, 'Pasta dental Colgate Triple Acción 100 ml', 'Higiene personal', 'pz', 38.00, 28.50, 5, 18, NULL),
  ('ABR-0222', NULL, 'Cepillo dental', 'Higiene personal', 'pz', 22.00, 16.50, 5, 18, NULL),
  ('ABR-0223', NULL, 'Jabón de tocador 150 g', 'Higiene personal', 'pz', 20.00, 15.00, 5, 18, NULL),
  ('ABR-0224', NULL, 'Shampoo en sobre', 'Higiene personal', 'pz', 5.00, 3.75, 5, 18, NULL),
  ('ABR-0225', NULL, 'Shampoo 400 ml', 'Higiene personal', 'pz', 60.00, 45.00, 5, 18, NULL),
  ('ABR-0226', NULL, 'Desodorante en barra', 'Higiene personal', 'pz', 55.00, 41.25, 5, 18, NULL),
  ('ABR-0227', NULL, 'Toallas femeninas con alas (paquete 10 pz)', 'Higiene personal', 'paq', 35.00, 26.25, 5, 18, NULL),
  ('ABR-0228', NULL, 'Rastrillo desechable', 'Higiene personal', 'pz', 15.00, 11.25, 5, 18, NULL),
  ('ABR-0229', NULL, 'Gel para cabello 250 g', 'Higiene personal', 'pz', 30.00, 22.50, 5, 18, NULL),
  ('ABR-0230', NULL, 'Pañales etapa 3 (paquete 40 pz)', 'Bebés', 'paq', 230.00, 195.50, 3, 10, NULL),
  ('ABR-0231', NULL, 'Pañales etapa 4 (paquete 40 pz)', 'Bebés', 'paq', 250.00, 212.50, 3, 10, NULL),
  ('ABR-0232', NULL, 'Toallitas húmedas para bebé (paquete 80 pz)', 'Bebés', 'paq', 45.00, 38.25, 3, 10, NULL),
  ('ABR-0233', NULL, 'Papilla Gerber manzana 113 g', 'Bebés', 'pz', 22.00, 18.70, 3, 10, NULL),
  ('ABR-0234', NULL, 'Papilla Gerber pera 113 g', 'Bebés', 'pz', 22.00, 18.70, 3, 10, NULL),
  ('ABR-0235', NULL, 'Shampoo para bebé 200 ml', 'Bebés', 'pz', 45.00, 38.25, 3, 10, NULL),
  ('ABR-0236', NULL, 'Vasos desechables (paquete 50 pz)', 'Desechables', 'paq', 35.00, 24.50, 6, 20, NULL),
  ('ABR-0237', NULL, 'Platos desechables (paquete 25 pz)', 'Desechables', 'paq', 30.00, 21.00, 6, 20, NULL),
  ('ABR-0238', NULL, 'Cucharas desechables (paquete 50 pz)', 'Desechables', 'paq', 25.00, 17.50, 6, 20, NULL),
  ('ABR-0239', NULL, 'Tenedores desechables (paquete 50 pz)', 'Desechables', 'paq', 25.00, 17.50, 6, 20, NULL),
  ('ABR-0240', NULL, 'Servilletas de papel (paquete 250 pz)', 'Desechables', 'paq', 30.00, 21.00, 6, 20, NULL),
  ('ABR-0241', NULL, 'Bolsas para basura grandes (rollo 10 pz)', 'Desechables', 'paq', 30.00, 21.00, 6, 20, NULL),
  ('ABR-0242', NULL, 'Papel aluminio (rollo 7 m)', 'Desechables', 'pz', 30.00, 21.00, 6, 20, NULL),
  ('ABR-0243', NULL, 'Palillos de dientes (caja)', 'Desechables', 'pz', 10.00, 7.00, 6, 20, NULL),
  ('ABR-0244', NULL, 'Croquetas para perro a granel', 'Mascotas', 'kg', 45.00, 33.75, 3, 10, NULL),
  ('ABR-0245', NULL, 'Croquetas para gato a granel', 'Mascotas', 'kg', 60.00, 45.00, 3, 10, NULL),
  ('ABR-0246', NULL, 'Alimento húmedo para gato Whiskas 85 g', 'Mascotas', 'pz', 15.00, 11.25, 3, 10, NULL),
  ('ABR-0247', NULL, 'Alimento húmedo para perro Pedigree 100 g', 'Mascotas', 'pz', 16.00, 12.00, 3, 10, NULL),
  ('ABR-0248', NULL, 'Arena para gato 5 kg', 'Mascotas', 'pz', 75.00, 56.25, 3, 10, NULL),
  ('ABR-0249', NULL, 'Alpiste a granel', 'Mascotas', 'kg', 45.00, 33.75, 3, 10, NULL);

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
