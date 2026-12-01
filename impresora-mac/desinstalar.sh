#!/bin/bash
# Quita Koaly Impresora de esta Mac: el programa, el arranque al iniciar sesión y el certificado.
set -uo pipefail

DESTINO="$HOME/Library/Application Support/KoalyImpresora"
ETIQUETA="com.koaly.impresora"

launchctl bootout "gui/$(id -u)/$ETIQUETA" 2>/dev/null
rm -f "$HOME/Library/LaunchAgents/$ETIQUETA.plist"
while security find-certificate -c "Koaly Impresora (localhost)" >/dev/null 2>&1; do
    security delete-certificate -c "Koaly Impresora (localhost)" >/dev/null 2>&1 || break
done
rm -rf "$DESTINO"
echo "Koaly Impresora se quitó de esta Mac."
