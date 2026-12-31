#!/usr/bin/env bash
# bin/subir-archivos-s3.sh — una pasada: sube a S3 los archivos de Documenta (DOC-39, CA-47).
# En el VPS la corre root, por cron cada noche y a mano en el corte, desde una copia suya
# fuera de la carpeta web: lee la carpeta de Documenta en DOCUMENTA_DIR. Ver docs/ARCHIVOS-S3.md.
# Solo sube (nunca borra en el bucket), no sigue ningún enlace y no escribe en la carpeta web.
# Si todo subió, publica la señal de la que cuelga la alarma de la pasada (CA-55).
# La llave no va aquí: la CLI la lee de ~/.aws/credentials de quien corre la pasada.

set -uo pipefail

anotar() { echo "$(date '+%Y-%m-%d %H:%M:%S %z') $*"; }
abortar() { anotar "ERROR: $*"; exit 1; }

[ -n "${DOCUMENTA_DIR:-}" ] || abortar "falta la variable DOCUMENTA_DIR"
[ -n "${AWS_BUCKET:-}" ] || abortar "falta la variable AWS_BUCKET"
[ -n "${AWS_DEFAULT_REGION:-}" ] || abortar "falta la variable AWS_DEFAULT_REGION"

for programa in aws flock; do
    command -v "$programa" >/dev/null || abortar "no se encontró el programa $programa"
done

[[ "$DOCUMENTA_DIR" == /* ]] || abortar "DOCUMENTA_DIR tiene que empezar por /"
[ -d "$DOCUMENTA_DIR" ] || abortar "DOCUMENTA_DIR no es una carpeta: $DOCUMENTA_DIR"
[ -f "$DOCUMENTA_DIR/artisan" ] || abortar "DOCUMENTA_DIR no tiene el archivo artisan (no es Documenta): $DOCUMENTA_DIR"

# La web puede escribir ahí: un enlace en el camino llevaría la pasada a otro sitio.
base="$DOCUMENTA_DIR"
for parte in storage app private; do
    base="$base/$parte"
    [ ! -L "$base" ] || abortar "$base es un enlace; no se sigue"
done
[ -d "$base" ] && [ -r "$base" ] && [ -x "$base" ] || abortar "no se puede leer $base"

# Candado sobre este mismo guion: el sistema lo suelta cuando el proceso termina, aunque muera.
exec 9<"$0" || abortar "no se puede abrir el candado"
flock -n 9 || abortar "no se pudo tomar el candado (hay otra pasada en marcha); esta no arranca"

anotar "inicio de la pasada"
fallos=0

for carpeta in documentos usuarios-hc cierres; do
    origen="$base/$carpeta"

    # Un enlace no se sigue, y tampoco es una carpeta vacía.
    if [ -L "$origen" ]; then
        anotar "$carpeta: ERROR (es un enlace; no se sigue)"
        fallos=$((fallos + 1))
        continue
    fi

    if [ ! -e "$origen" ]; then
        anotar "$carpeta: sin archivos, se salta"
        continue
    fi

    # No se anota el nombre del enlace: lo pone quien lo creó.
    enlaces=$(find "$origen" -type l -print -quit 2>/dev/null)

    if [ -n "$enlaces" ]; then
        anotar "$carpeta: ERROR (tiene enlaces dentro; no se siguen y lo que hay detrás no se sube)"
    # Se salta solo si de verdad está vacía: si no se puede recorrer, aws lo dirá.
    elif hallado=$(find "$origen" -type f -print -quit 2>/dev/null) && [ -z "$hallado" ]; then
        anotar "$carpeta: sin archivos, se salta"
        continue
    fi

    if aws s3 sync "$origen" "s3://$AWS_BUCKET/$carpeta" --region "$AWS_DEFAULT_REGION" --only-show-errors --no-follow-symlinks; then
        if [ -n "$enlaces" ]; then
            anotar "$carpeta: lo demás se subió"
            fallos=$((fallos + 1))
        else
            anotar "$carpeta: bien"
        fi
    else
        anotar "$carpeta: ERROR (aws terminó con código $?)"
        fallos=$((fallos + 1))
    fi
done

if [ "$fallos" -gt 0 ]; then
    anotar "fin de la pasada: CON ERRORES en $fallos carpeta(s)"
    exit 1
fi

# La señal va solo si no falló ninguna carpeta: la alarma salta cuando deja de llegar. Si no se puede
# publicar, los archivos ya subieron: se anota y la pasada sigue siendo correcta.
# Con límite de tiempo (si se pasa, código 124): una CLI colgada retendría el candado y la noche
# siguiente no habría pasada. SENAL_LIMITE solo la cambian las pruebas.
timeout -k 10 "${SENAL_LIMITE:-60}" aws cloudwatch put-metric-data --namespace Documenta --metric-name PasadaCorrecta --value 1 --region "$AWS_DEFAULT_REGION" ||
    anotar "señal de la pasada: ERROR (no se pudo publicar; aws terminó con código $?)"

anotar "fin de la pasada: bien"
