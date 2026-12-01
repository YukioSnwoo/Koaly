#!/bin/bash
# Instala Koaly Impresora en esta Mac (docs/INSTALACION.md, "Impresora de tickets").
#
#   1. Copia el programa a ~/Library/Application Support/KoalyImpresora.
#   2. Crea un certificado solo para localhost y 127.0.0.1, y le pide a la Mac que
#      confíe en él (te pide tu contraseña). Así Safari deja que koalicius.com le hable.
#   3. Lo deja corriendo al iniciar sesión (LaunchAgent) y lo arranca ya.
#
# Se puede volver a correr: actualiza el programa y renueva el certificado.
set -euo pipefail

ORIGEN="$(cd "$(dirname "$0")" && pwd)"
DESTINO="$HOME/Library/Application Support/KoalyImpresora"
ETIQUETA="com.koaly.impresora"
AGENTE="$HOME/Library/LaunchAgents/$ETIQUETA.plist"
NOMBRE_CERT="Koaly Impresora (localhost)"

PYTHON="$(command -v python3 || true)"
if [ -z "$PYTHON" ] || ! "$PYTHON" -c 'import ssl, termios' 2>/dev/null; then
    echo "Falta Python 3. Instálalo (xcode-select --install o https://www.python.org) y vuelve a correr esto." >&2
    exit 1
fi

echo "→ Copiando el programa a $DESTINO"
mkdir -p "$DESTINO"
cp "$ORIGEN/koaly_impresora.py" "$DESTINO/"
if [ ! -f "$DESTINO/config.json" ]; then
    cat > "$DESTINO/config.json" <<'JSON'
{
  "puerto_serie": null,
  "baudios": 9600,
  "origenes": ["https://koalicius.com", "https://www.koalicius.com"]
}
JSON
fi

echo "→ Creando el certificado local (800 días, solo localhost y 127.0.0.1)"
# Un certificado autofirmado que no es autoridad: con su llave solo se puede
# hacer pasar por esta misma computadora, no por otros sitios.
EXT="$(mktemp)"
trap 'rm -f "$EXT"' EXIT
cat > "$EXT" <<'CNF'
[req]
distinguished_name = dn
prompt = no
x509_extensions = ext
[dn]
CN = Koaly Impresora (localhost)
[ext]
basicConstraints = critical, CA:FALSE
keyUsage = critical, digitalSignature, keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = DNS:localhost, IP:127.0.0.1
CNF
openssl req -x509 -newkey rsa:2048 -nodes -sha256 -days 800 \
    -keyout "$DESTINO/localhost.key" -out "$DESTINO/localhost.crt" -config "$EXT" 2>/dev/null
chmod 600 "$DESTINO/localhost.key"

echo "→ Pidiendo a la Mac que confíe en el certificado (escribe tu contraseña si te la pide)"
# El anterior, si lo hay, se quita para no dejar certificados viejos
while security find-certificate -c "$NOMBRE_CERT" >/dev/null 2>&1; do
    security delete-certificate -c "$NOMBRE_CERT" >/dev/null 2>&1 || break
done
security add-trusted-cert -r trustRoot -p ssl -k "$HOME/Library/Keychains/login.keychain-db" "$DESTINO/localhost.crt"

echo "→ Dejándolo corriendo al iniciar sesión"
mkdir -p "$HOME/Library/LaunchAgents"
cat > "$AGENTE" <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>Label</key><string>$ETIQUETA</string>
    <key>ProgramArguments</key>
    <array>
        <string>$PYTHON</string>
        <string>$DESTINO/koaly_impresora.py</string>
    </array>
    <key>RunAtLoad</key><true/>
    <key>KeepAlive</key><true/>
    <key>StandardOutPath</key><string>$DESTINO/koaly_impresora.log</string>
    <key>StandardErrorPath</key><string>$DESTINO/koaly_impresora.log</string>
</dict>
</plist>
PLIST
launchctl bootout "gui/$(id -u)/$ETIQUETA" 2>/dev/null || true
launchctl bootstrap "gui/$(id -u)" "$AGENTE"

sleep 1
if curl -s --max-time 3 https://127.0.0.1:17777/estado >/dev/null; then
    echo
    echo "Listo. Koaly Impresora está corriendo:"
    curl -s https://127.0.0.1:17777/estado; echo
    echo "En la caja: Impresora → «Programa Koaly Impresora (Mac)» → Imprimir prueba."
else
    echo
    echo "El programa no respondió. Revisa $DESTINO/koaly_impresora.log" >&2
    exit 1
fi
