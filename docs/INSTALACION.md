# Guía de instalación de Koaly

[← Volver al README](../README.md)

Koaly ya funciona en línea en [koalicius.com](https://koalicius.com/) y para usarlo no hace falta instalar nada. Esta guía es para quien quiera **correrlo en su computadora** para desarrollar, o **instalarlo en su propio hosting**.

## Contenido

- [Requisitos](#requisitos)
- [Instalación local](#instalación-local)
- [Primeros datos](#primeros-datos)
- [Despliegue en Hostinger](#despliegue-en-hostinger)
- [Modo mantenimiento](#modo-mantenimiento)
- [Impresora de tickets](#impresora-de-tickets)
- [Cambios a la base de datos](#cambios-a-la-base-de-datos)
- [Problemas comunes](#problemas-comunes)

---

## Requisitos

- PHP 8.1 o superior con las extensiones `pdo_mysql`, `mbstring` y `openssl` (`curl` es opcional, para el filtro de lenguaje en línea).
- MariaDB 10.6+ o MySQL 8.
- Un servidor web local (XAMPP, MAMP, Laragon) o el servidor integrado de PHP.
- Una cuenta de correo con SMTP (Hostinger o Gmail) para dar de alta cajeros y recuperar contraseñas.

---

## Instalación local

### 1. Clonar el repositorio

```bash
git clone https://github.com/YukioSnwoo/Koaly.git
cd Koaly
```

### 2. Crear la base de datos e importar el esquema

Crea una base vacía con `utf8mb4` e importa [`sql/esquema.sql`](../sql/esquema.sql), desde phpMyAdmin o desde la terminal:

```bash
mysql -u root -p -e "CREATE DATABASE koaly CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p koaly < sql/esquema.sql
```

### 3. Cargar los datos base y el primer administrador

Genera el hash de una contraseña inicial:

```bash
php -r "echo password_hash('CambiaEsta123', PASSWORD_DEFAULT), PHP_EOL;"
```

Y corre esto en la base, pegando el hash donde dice `HASH_GENERADO`:

```sql
-- Los id de los roles importan: el login manda 1 → admin/, 2 → gerente/, 3 → cajero/
INSERT INTO Roles (id_rol, nombre_rol) VALUES (1, 'Administrador'), (2, 'Gerente'), (3, 'Cajero');

-- La caja busca los métodos por nombre
INSERT INTO Metodos_Pago (nombre_metodo) VALUES ('Efectivo'), ('Tarjeta Credito'), ('Transferencia'), ('Varios');

-- Los paneles traducen las categorías por este nombre exacto
INSERT INTO Categorias (nombre_categoria)
VALUES ('Abarrotes'), ('Bebidas'), ('Cuidado Personal'), ('Electronica'), ('Hogar'), ('Ropa');

-- Primer administrador: no lleva sucursal y debe cambiar la contraseña al entrar
INSERT INTO Usuarios (nombre, email, contrasena_hash, id_rol, id_sucursal, estado,
                      fecha_inicio_estado, fecha_contratacion, debe_cambiar)
VALUES ('Administrador', 'admin@ejemplo.com', 'HASH_GENERADO', 1, NULL, 'Activo',
        CURDATE(), CURDATE(), 1);
```

### 4. Configurar la conexión

Crea `admin/database.php`. Este archivo está en `.gitignore`, así que nunca se sube al repositorio:

```php
<?php
$pdo = new PDO(
    'mysql:host=localhost;dbname=koaly;charset=utf8mb4',
    'root',
    'tu_contraseña',
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);
```

### 5. Configurar el correo

Copia [`login/config_correo.ejemplo.php`](../login/config_correo.ejemplo.php) como `login/config_correo.php` y llena los datos del buzón. El archivo de ejemplo explica cómo hacerlo con Hostinger o con Gmail.

Sin este archivo se usa `mail()` del servidor, que en una computadora local casi nunca funciona.

### 6. (Opcional) Filtro de lenguaje en línea

El filtro de lenguaje ofensivo funciona sin internet. Para sumar la revisión de APIVerve, crea `private/private-API-frofanity.php` **una carpeta arriba del proyecto**, fuera de la carpeta pública:

```php
<?php
return ['APIVERVE_API_KEY' => 'tu_llave'];
```

### 7. Iniciar el servidor

Desde la carpeta del proyecto:

```bash
php -S localhost:8000
```

Abre <http://localhost:8000>, entra con `admin@ejemplo.com` y la contraseña del paso 3, y elige tu contraseña definitiva.

> [!TIP]
> Para que funcionen las fotos de perfil y las imágenes de productos, el servidor necesita permiso de escritura en `Imagenes/`.

---

## Primeros datos

La base empieza vacía. Para tener una sucursal lista para vender:

1. **Administrador:** crea una sucursal y registra a su gerente. Al asignárselo, la sucursal queda activa.
2. **Gerente:** solicita los productos del catálogo desde *Productos*. El administrador los aprueba en *Inventario global → Solicitudes*.
3. **Gerente:** da de alta las cajas y los cajeros. Cada cajero recibe por correo su contraseña temporal y el enlace del aviso de privacidad, por eso este paso necesita el correo del paso 5.
4. **Cajero:** acepta el aviso, entra con la contraseña temporal, elige la suya y abre su caja.

---

## Despliegue en Hostinger

El sitio en producción, [koalicius.com](https://koalicius.com/), está en Hostinger.

1. Sube el proyecto a `public_html/`, por Git desde hPanel o por FTP.
2. Crea la base en hPanel → *Bases de datos* e importa `sql/esquema.sql` con phpMyAdmin.
3. Crea `admin/database.php` y `login/config_correo.php` directamente en el servidor.
4. Si usas la API del filtro, pon `private/` al mismo nivel que `public_html/`, no adentro.

Las hojas de estilo y los scripts llevan la fecha del archivo en la URL (`?v=…`). Así el navegador descarga la versión nueva aunque Hostinger guarde la anterior en caché.

---

## Modo mantenimiento

Deja el sitio encendido en Hostinger pero sin que nadie pueda entrar: cualquier dirección de koalicius.com (login, admin, gerente, cajero, perfil, privacidad) muestra la pantalla de "En mantenimiento". No hace falta tocar la base, así que también sirve para correr migraciones en phpMyAdmin sin que la caja esté vendiendo a la mitad.

**Encender**

1. hPanel → *Administrador de archivos* → `public_html/mantenimiento/`.
2. *Nuevo archivo* y nómbralo `ACTIVO`, en mayúsculas y sin extensión.
3. Opcional: escribe dentro un aviso corto, por ejemplo `Volvemos el lunes a las 9:00`. Sale en la pantalla.

**Apagar (reactivar Koaly)**

- Borra `mantenimiento/ACTIVO`, o renómbralo a `ACTIVO.no` para tenerlo a la mano la próxima vez.
- Quien tenga la pantalla abierta regresa solo, en menos de 30 segundos, a la página donde estaba. Si su sesión ya venció, le pide iniciar sesión.

**Cómo funciona**

- [`.htaccess`](../.htaccess), en la raíz, revisa si existe `mantenimiento/ACTIVO`. Si existe, toda petición se responde con [`mantenimiento/index.php`](../mantenimiento/index.php); solo pasan la propia pantalla, `estilos/` y `Imagenes/koala/`.
- La pantalla responde con código 503 y sin caché, para que Hostinger no la guarde y el sitio regrese al apagarla.
- A los `fetch()` de la app les responde JSON con `success: false`: si un cajero cobra justo cuando se enciende, la venta no se registra y la caja le avisa que Koaly está en mantenimiento.
- `ACTIVO` está en `.gitignore`: el interruptor vive solo en el servidor.

> Si en el servidor ya había un `public_html/.htaccess` (Hostinger lo crea, por ejemplo, al forzar HTTPS), no lo reemplaces: pega el bloque de mantenimiento al principio del que ya existe.

---

## Impresora de tickets

La caja imprime el ticket de venta, el arqueo, el retiro y el corte. Se configura en cada computadora, desde el **menú de perfil** de la caja (arriba a la derecha) → **Impresora de tickets**. La configuración se guarda en esa computadora, no en la cuenta del cajero.

| Cómo imprimir | Navegador | Qué hace falta |
| :-- | :-- | :-- |
| Ventana de impresión del navegador | Cualquiera | Una impresora instalada en el sistema, con su driver. Es lo que viene de fábrica. |
| Directo a la térmica por cable USB | Chrome o Edge | Nada más: no lleva driver. |
| Directo a la térmica por Bluetooth | Chrome o Edge | Emparejar la impresora en los ajustes de Bluetooth del sistema. |
| Programa Koaly Impresora | **Safari** (o cualquiera) en Mac | Instalar el programa una vez (abajo) y conectar la impresora por cable USB (o por Bluetooth). |

Las tres opciones directas mandan el ticket en ESC/POS, el idioma de las térmicas genéricas de 58 y 80 mm. Así el ticket sale sin ventana de impresión. En la misma pantalla se elige el ancho del papel (58 mm = 32 columnas, 80 mm = 48) y, si en lugar de á, ñ o ¿ salen símbolos raros, la opción **sin acentos**. **Imprimir prueba** saca una regla de columnas, los acentos y un total para revisarlo.

Si la impresión directa falla (impresora apagada, sin papel o fuera de alcance), la caja avisa y abre la ventana de impresión, para que la venta no se quede sin ticket.

> **No** agregues la térmica en *Ajustes del Sistema → Impresoras y escáneres*. En Mac no tiene driver, y si macOS se queda con ella, Koaly ya no puede mandarle el ticket directo.

### Mac con Safari: programa Koaly Impresora

Safari no deja que una página web hable con USB ni con Bluetooth, ni que una página https llame a un programa local por http. Por eso, en Mac, la caja le manda el ticket a un programa pequeño que corre en la misma computadora ([`impresora-mac/`](../impresora-mac/)). El programa escucha en `https://127.0.0.1:17777` y lo pasa a la impresora. Solo usa Python 3, sin nada extra.

- **Por cable USB (recomendado).** El programa usa el backend `usb` de CUPS que trae macOS, que manda los bytes tal cual. No se agrega ninguna impresora en el sistema (macOS ya no admite colas "raw").
- **Por Bluetooth**, si no hay una por cable. Con algunas térmicas genéricas (la POS58C7, por ejemplo) la Mac solo logra mandar el primer ticket después de emparejarla; los siguientes "salen" sin error pero no llegan. Si te pasa, usa el cable.

1. **Conectar la impresora.** Por cable USB, encendida. O por Bluetooth: *Ajustes del Sistema → Bluetooth*, enciende la térmica y dale *Conectar* (si pide PIN, suele ser `0000` o `1234`).
2. **Instalar el programa.** En la Terminal, desde la carpeta del proyecto:

   ```bash
   bash impresora-mac/instalar.sh
   ```

   El instalador:
   - Copia el programa a `~/Library/Application Support/KoalyImpresora/`.
   - Crea un certificado que solo vale para `localhost` y `127.0.0.1`, y le pide a la Mac que confíe en él. Aquí la Mac te pide tu contraseña.
   - Lo deja arrancando solo al iniciar sesión.

   Al terminar muestra algo como `{"ok": true, "puerto": "USB POS-58"}` (o `"/dev/cu.POS58C7"` por Bluetooth).
3. **En la caja (Safari):** menú de perfil → *Impresora de tickets* → *Programa Koaly Impresora (Mac, sirve en Safari)*, ancho del papel, *Revisar conexión* e *Imprimir prueba*.

Detalles:
- Busca sola la impresora: primero por USB y luego entre los puertos Bluetooth (`/dev/cu.*`). En los dos casos, solo las que tienen nombre de térmica (POS, Printer, MTP, PT-210…); a una impresora de tinta nunca le manda el ticket. Para fijar una, edita `~/Library/Application Support/KoalyImpresora/config.json`: `usb` con la dirección que lista `/usr/libexec/cups/backend/usb` (por ejemplo `"usb://Printer/POS-58?serial=…"`), o `puerto_serie` (por ejemplo `"/dev/cu.POS58C7"`). Los cambios aplican desde el siguiente ticket.
- Solo acepta tickets de las páginas en `origenes` del mismo archivo (de fábrica, `https://koalicius.com` y `https://www.koalicius.com`). Si Koaly corre en otro dominio, agrégalo ahí.
- El certificado dura 800 días. Para renovarlo, o para actualizar el programa, vuelve a correr `instalar.sh`.
- Registro de lo impreso y de los errores: `~/Library/Application Support/KoalyImpresora/koaly_impresora.log`.
- Para quitarlo todo (programa, arranque y certificado): `bash impresora-mac/desinstalar.sh`.

---

## Cambios a la base de datos

- [`sql/esquema.sql`](../sql/esquema.sql) crea la base desde cero, sin datos. Ya incluye las migraciones 001 a 013 y el costo de la 015.
- Cada cambio a una base que ya existe va en una migración numerada (`sql/001_…`, `sql/002_…`) que se corre en orden desde phpMyAdmin.
- Corre la migración nueva **antes** de subir el código que la usa.
- **Catálogo de abarrotes.** [`sql/021_codigo_barras.sql`](../sql/021_codigo_barras.sql) separa la clave interna (`codigo`, el SKU `ABR-0001`) del código de barras del empaque (`codigo_barras`) y agrega la unidad de venta. Después, [`sql/022_catalogo_abarrotes.sql`](../sql/022_catalogo_abarrotes.sql) reemplaza el catálogo de prueba por 249 productos de abarrotes de México:
  - Los productos anteriores pasan a *Descontinuado*. No se borran, porque las ventas viejas los usan.
  - Cada sucursal activa recibe precio, costo y existencias inventadas, que el gerente corrige después.
  - Los 35 productos que se venden por kilo quedan como *Próximamente* hasta que exista la venta a granel.
  - 111 productos traen foto: el producto recortado sobre fondo blanco, en PNG. Salen de [Open Food Facts](https://world.openfoodfacts.org/), buscados por código de barras y revisados a mano, con licencia CC BY-SA; los créditos están en [`Imagenes/productos/CREDITOS.md`](../Imagenes/productos/CREDITOS.md). El fondo se quita con [`sql/catalogo/recortar_productos.swift`](../sql/catalogo/recortar_productos.swift), que usa el recorte de sujeto de macOS. Los demás productos salen con el ícono de producto. Hay que subir la carpeta `Imagenes/productos/` al servidor.
  - El `022` lo genera [`sql/catalogo/generar_catalogo.py`](../sql/catalogo/generar_catalogo.py) a partir de [`sql/catalogo/abarrotes.csv`](../sql/catalogo/abarrotes.csv): para cambiar el catálogo, edita el CSV y vuelve a correr `python3 sql/catalogo/generar_catalogo.py`. Antes de generar, revisa el dígito de control de cada código de barras y que ninguno se repita.
- Los volcados completos traen datos personales, por eso se guardan fuera de git (`sql/respaldos/` está en `.gitignore`).

---

## Problemas comunes

| Lo que ves | Qué revisar |
| :-- | :-- |
| "Error de conexión a la base de datos" al iniciar sesión | Los datos de `admin/database.php` y que la base esté encendida. |
| "No se pudo enviar el correo" | `login/config_correo.php`: servidor, puerto, usuario y contraseña del buzón. |
| "La cuenta no tiene una sucursal asignada" | El gerente no tiene sucursal: asígnasela en *Admin → Gerentes*. |
| Un panel avisa "Falta correr sql/0XX_….sql" | Corre esa migración en phpMyAdmin. |
| Los estilos no cambian después de subir algo | Recarga sin caché (Cmd + Shift + R o Ctrl + F5). |
| Creé `ACTIVO` y el sitio sigue abriendo normal | Que el archivo se llame exactamente `ACTIVO` y esté en `public_html/mantenimiento/`, y que `public_html/.htaccess` tenga el bloque de mantenimiento. |
| La caja dice "No se encontró el programa Koaly Impresora" | Corre `bash impresora-mac/instalar.sh`. Si ya estaba, revisa que `curl https://127.0.0.1:17777/estado` responda y lee `koaly_impresora.log`. |
| Koaly Impresora "no encuentra la impresora" | Por cable: que esté encendida y que `/usr/libexec/cups/backend/usb` la liste en la Terminal; si su nombre no parece de térmica, pon su dirección en `usb` de `config.json`. Por Bluetooth: que esté emparejada y que `ls /dev/cu.*` la muestre (si tiene otro nombre, ponlo en `puerto_serie`). |
| Por Bluetooth sale el primer ticket y los demás no | La Mac no se vuelve a enlazar con esa impresora. Conéctala por cable USB. |
| El ticket sale con símbolos raros en lugar de acentos | En *Impresora*, marca **sin acentos**: la impresora no tiene la página de códigos PC850. |
| La regla de *Imprimir prueba* se parte en dos renglones | El ancho del papel elegido no es el de la impresora: cambia entre 58 y 80 mm. |
| Borré `ACTIVO` y sigue la pantalla de mantenimiento | Recarga sin caché; si sigue, revisa que no haya quedado otro `ACTIVO` (por ejemplo, subido por FTP). |

---

[← Volver al README](../README.md)
