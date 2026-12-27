#!/usr/bin/env bash
# bin/subir-archivos-s3.sh — una pasada: sube a S3 los archivos de Documenta (DOC-39, CA-47).
# Corre en el VPS por cron cada noche, y a mano en el corte. Ver docs/ARCHIVOS-S3.md.
# Solo sube: nunca borra en el bucket. La llave no va aquí: la CLI la lee de
# ~/.aws/credentials del usuario que corre la pasada.

set -uo pipefail
cd "$(dirname "$0")/.." || exit 1

anotar() { echo "$(date '+%Y-%m-%d %H:%M:%S %z') $*"; }
abortar() { anotar "ERROR: $*"; exit 1; }

[ -n "${AWS_BUCKET:-}" ] || abortar "falta la variable AWS_BUCKET"
[ -n "${AWS_DEFAULT_REGION:-}" ] || abortar "falta la variable AWS_DEFAULT_REGION"

for programa in aws flock; do
    command -v "$programa" >/dev/null || abortar "no se encontró el programa $programa"
done

base=storage/app/private
[ -d "$base" ] && [ -r "$base" ] && [ -x "$base" ] || abortar "no se puede leer $base"

# Candado: el sistema lo suelta solo cuando el proceso termina, aunque muera.
exec 9>>storage/logs/subir-archivos-s3.lock || abortar "no se puede abrir el candado"
flock -n 9 || abortar "no se pudo tomar el candado (hay otra pasada en marcha); esta no arranca"

anotar "inicio de la pasada"
fallos=0

for carpeta in documentos usuarios-hc cierres; do
    origen="$base/$carpeta"

    # Un enlace a un destino que no está (un volumen sin montar) no es una carpeta vacía.
    if [ -L "$origen" ] && [ ! -e "$origen" ]; then
        anotar "$carpeta: ERROR (es un enlace a un destino que no existe o no se puede leer)"
        fallos=$((fallos + 1))
        continue
    fi

    # Se salta solo si de verdad está vacía: si no se puede recorrer, aws lo dirá.
    # -L: sigue las carpetas que sean enlaces simbólicos, como hace `aws s3 sync`.
    if [ ! -e "$origen" ] || { hallado=$(find -L "$origen" -type f -print -quit 2>/dev/null) && [ -z "$hallado" ]; }; then
        anotar "$carpeta: sin archivos, se salta"
        continue
    fi

    if aws s3 sync "$origen" "s3://$AWS_BUCKET/$carpeta" --region "$AWS_DEFAULT_REGION" --only-show-errors; then
        anotar "$carpeta: bien"
    else
        anotar "$carpeta: ERROR (aws terminó con código $?)"
        fallos=$((fallos + 1))
    fi
done

if [ "$fallos" -gt 0 ]; then
    anotar "fin de la pasada: CON ERRORES en $fallos carpeta(s)"
    exit 1
fi

anotar "fin de la pasada: bien"
