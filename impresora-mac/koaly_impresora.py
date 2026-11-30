#!/usr/bin/env python3
"""
Koaly Impresora: puente entre la caja de Koaly y una térmica Bluetooth en una Mac.

Safari no puede hablar con USB ni con Bluetooth desde una página web, y tampoco deja
que una página https llame a http://localhost. Este programa escucha en
https://127.0.0.1:17777 (con un certificado local en el que la Mac confía), recibe
el ticket ya convertido a ESC/POS por cajero/impresora.js y lo escribe al puerto
serie de la impresora emparejada (/dev/cu.POS58C7, por ejemplo).

Solo usa la biblioteca estándar de Python. Lo instala y lo deja corriendo al iniciar
sesión ./instalar.sh (docs/INSTALACION.md, "Impresora de tickets").

    GET  /estado    -> {"ok": true, "puerto": "/dev/cu.POS58C7" | null}
    POST /imprimir  -> cuerpo: bytes ESC/POS. {"ok": true} o {"ok": false, "error": "..."}

Los códigos de error son los de cajero/impresora.js (impresora.error_* en cajero/lang).
"""

import glob
import json
import os
import re
import ssl
import sys
import termios
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

PUERTO_HTTPS = 17777
CARPETA = os.path.dirname(os.path.abspath(__file__))
ARCHIVO_CONFIG = os.path.join(CARPETA, 'config.json')

CONFIG_INICIAL = {
    # null: busca solo la impresora entre los puertos serie; o la ruta fija, p. ej. "/dev/cu.POS58C7"
    'puerto_serie': None,
    'baudios': 9600,
    # Páginas que pueden mandar a imprimir (las demás reciben 403)
    'origenes': ['https://koalicius.com', 'https://www.koalicius.com'],
}

# Puertos de la Mac que nunca son impresoras
PUERTOS_DEL_SISTEMA = re.compile(r'Bluetooth-Incoming-Port|debug-console|wlan-debug', re.I)
# Nombres típicos de térmicas: POS58C7, MTP-II, PT-210, Printer001, XP-58...
# (sin "58" u "80" sueltos: una bocina EDIFIER R1280DB también los trae)
PARECE_IMPRESORA = re.compile(r'pos|print|mtp|pt-?2\d\d|xp-|thermal|receipt', re.I)

BAUDIOS = {9600: termios.B9600, 19200: termios.B19200, 38400: termios.B38400, 115200: termios.B115200}
MAXIMO_TICKET = 256 * 1024
ESPERA_MAXIMA = 20          # segundos: si la impresora está apagada, abrir el puerto se queda esperando

candado = threading.Lock()  # un ticket a la vez


def log(mensaje):
    print(time.strftime('%Y-%m-%d %H:%M:%S'), mensaje, flush=True)


def leer_config():
    config = dict(CONFIG_INICIAL)
    try:
        with open(ARCHIVO_CONFIG, encoding='utf-8') as f:
            config.update(json.load(f))
    except FileNotFoundError:
        pass
    except (OSError, ValueError) as e:
        log(f'config.json no se pudo leer ({e}); se usan los valores de fábrica')
    return config


def buscar_puerto(config):
    fijo = config.get('puerto_serie')
    if fijo:
        return fijo if os.path.exists(fijo) else None
    candidatos = [p for p in sorted(glob.glob('/dev/cu.*')) if not PUERTOS_DEL_SISTEMA.search(p)]
    impresoras = [p for p in candidatos if PARECE_IMPRESORA.search(os.path.basename(p)[3:])]
    return impresoras[0] if impresoras else None


def escribir(puerto, datos, baudios):
    fd = os.open(puerto, os.O_RDWR | os.O_NOCTTY)
    try:
        attrs = termios.tcgetattr(fd)
        velocidad = BAUDIOS.get(int(baudios), termios.B9600)
        attrs[4] = attrs[5] = velocidad
        termios.tcsetattr(fd, termios.TCSANOW, attrs)
        # Por Bluetooth el búfer de la impresora es chico: pedazos con una pausa
        for i in range(0, len(datos), 512):
            os.write(fd, datos[i:i + 512])
            time.sleep(0.03)
        termios.tcdrain(fd)
    finally:
        os.close(fd)


def imprimir(datos):
    config = leer_config()
    puerto = buscar_puerto(config)
    if not puerto:
        return 'local_sin_impresora'

    resultado = {}

    def trabajo():
        try:
            escribir(puerto, datos, config.get('baudios', 9600))
            resultado['ok'] = True
        except OSError as e:
            resultado['error'] = e

    with candado:
        hilo = threading.Thread(target=trabajo, daemon=True)
        hilo.start()
        hilo.join(ESPERA_MAXIMA)
    if hilo.is_alive():
        log(f'{puerto}: no respondió en {ESPERA_MAXIMA} s')
        return 'envio'
    if 'error' in resultado:
        log(f'{puerto}: {resultado["error"]}')
        return 'serie_ocupada'
    log(f'{puerto}: {len(datos)} bytes impresos')
    return None


class Manejador(BaseHTTPRequestHandler):
    server_version = 'KoalyImpresora/1'

    def origen_permitido(self):
        origen = self.headers.get('Origin')
        if origen is None:
            return True, None  # curl o el propio sistema: no es una página web
        return origen in leer_config().get('origenes', []), origen

    def responder(self, codigo, cuerpo, origen=None):
        datos = json.dumps(cuerpo).encode()
        self.send_response(codigo)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(datos)))
        self.send_header('Cache-Control', 'no-store')
        if origen:
            self.send_header('Access-Control-Allow-Origin', origen)
            self.send_header('Vary', 'Origin')
        self.end_headers()
        self.wfile.write(datos)

    def do_OPTIONS(self):
        permitido, origen = self.origen_permitido()
        self.send_response(204 if permitido else 403)
        if permitido and origen:
            self.send_header('Access-Control-Allow-Origin', origen)
            self.send_header('Access-Control-Allow-Methods', 'GET, POST')
            self.send_header('Access-Control-Allow-Headers', 'Content-Type')
            # Chrome pide permiso explícito para que una página pública llame a la propia computadora
            self.send_header('Access-Control-Allow-Private-Network', 'true')
            self.send_header('Access-Control-Max-Age', '600')
            self.send_header('Vary', 'Origin')
        self.send_header('Content-Length', '0')
        self.end_headers()

    def do_GET(self):
        permitido, origen = self.origen_permitido()
        if not permitido:
            return self.responder(403, {'ok': False, 'error': 'origen'})
        if self.path != '/estado':
            return self.responder(404, {'ok': False}, origen)
        puerto = buscar_puerto(leer_config())
        self.responder(200, {'ok': True, 'puerto': puerto}, origen)

    def do_POST(self):
        permitido, origen = self.origen_permitido()
        if not permitido:
            return self.responder(403, {'ok': False, 'error': 'origen'})
        if self.path != '/imprimir':
            return self.responder(404, {'ok': False}, origen)
        largo = int(self.headers.get('Content-Length') or 0)
        if not 0 < largo <= MAXIMO_TICKET:
            return self.responder(400, {'ok': False, 'error': 'envio'}, origen)
        error = imprimir(self.rfile.read(largo))
        if error:
            return self.responder(503, {'ok': False, 'error': error}, origen)
        self.responder(200, {'ok': True}, origen)

    def log_message(self, formato, *args):
        pass  # solo se registran los tickets (log())


def main():
    certificado = os.path.join(CARPETA, 'localhost.crt')
    llave = os.path.join(CARPETA, 'localhost.key')
    contexto = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    try:
        contexto.load_cert_chain(certificado, llave)
    except (OSError, ssl.SSLError) as e:
        sys.exit(f'Falta el certificado local ({e}). Corre instalar.sh.')

    servidor = ThreadingHTTPServer(('127.0.0.1', PUERTO_HTTPS), Manejador)
    servidor.socket = contexto.wrap_socket(servidor.socket, server_side=True)
    log(f'Koaly Impresora escuchando en https://127.0.0.1:{PUERTO_HTTPS} '
        f'(impresora: {buscar_puerto(leer_config()) or "no encontrada"})')
    servidor.serve_forever()


if __name__ == '__main__':
    main()
