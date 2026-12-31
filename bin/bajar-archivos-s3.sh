#!/usr/bin/env bash
# bin/bajar-archivos-s3.sh — trae de S3 lo escrito desde un instante, para una vuelta atrás
# (DOC-39, CA-53). Es el espejo de subir-archivos-s3.sh. Ver docs/ARCHIVOS-S3.md.
#
#   bash bajar-archivos-s3.sh <desde, en UTC: 2026-12-30T04:00:00Z> <carpeta de destino> <lista de la base>
#
# Se corre como www-data, nunca como root. No depende de dónde esté copiado ni del código de la
# aplicación. Solo lee del bucket, no borra ni reemplaza archivos del destino y no sigue enlaces.
# No baja miniaturas. Las credenciales son temporales y llegan en el ambiente: aquí no se escriben.

set -uo pipefail

anotar() { echo "$(date '+%Y-%m-%d %H:%M:%S %z') $*"; }
abortar() { anotar "ERROR: $*"; exit 1; }

[ $# -eq 3 ] || abortar "uso: bajar-archivos-s3.sh <desde, en UTC> <carpeta de destino> <lista de la base>"
desde=$1
destino=$2
lista=$3

quien=$(id -u) || abortar "no se pudo saber qué usuario corre el guion"
[ "$quien" != 0 ] || abortar "no se corre como root: se corre como www-data"

for variable in AWS_BUCKET AWS_DEFAULT_REGION AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY; do
    [ -n "${!variable:-}" ] || abortar "falta la variable $variable"
done

for programa in aws xargs mktemp stat; do
    command -v "$programa" >/dev/null || abortar "no se encontró el programa $programa"
done

[[ "$desde" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$ ]] ||
    abortar "el instante va en UTC, así: 2026-12-30T04:00:00Z"
desde_numero=${desde//[^0-9]/}

[[ "$destino" == /* ]] || abortar "la carpeta de destino tiene que empezar por /"
while [[ "$destino" == */ && "$destino" != / ]]; do destino=${destino%/}; done
[[ "$destino/" != */../* ]] || abortar "la carpeta de destino no puede llevar .."
[ -d "$destino" ] || abortar "la carpeta de destino no existe: $destino"

# Ni el destino ni nada de su camino puede ser un enlace: llevaría los archivos a otro sitio.
parte=$destino
while [ -n "$parte" ] && [ "$parte" != / ]; do
    [ ! -L "$parte" ] || abortar "$parte es un enlace; no se sigue"
    parte=${parte%/*}
done
[ -w "$destino" ] && [ -x "$destino" ] || abortar "no se puede escribir en $destino"
[ -f "$lista" ] && [ -r "$lista" ] || abortar "no se puede leer la lista de la base: $lista"
[ -s "$lista" ] || abortar "la lista de la base está vacía: revisar la consulta antes de seguir"

# Solo las tres carpetas, sin partes vacías, «.» ni «..», y sin caracteres de control.
ruta_valida() {
    case "$1" in documentos/* | usuarios-hc/* | cierres/*) ;; *) return 1 ;; esac
    [[ "/$1/" != *//* && "/$1/" != */../* && "/$1/" != */./* && "$1" != *[[:cntrl:]]* ]]
}

# Recorre la ruta bajo el destino, parte por parte; con «crear», hace además las carpetas que faltan.
# Falla si una parte es un enlace.
recorrer() {
    local resto=$1 crear=${2:-} actual=$destino
    while [ -n "$resto" ]; do
        actual="$actual/${resto%%/*}"
        [ ! -L "$actual" ] || return 1
        if [[ "$resto" == */* ]]; then
            resto=${resto#*/}
            if [ -n "$crear" ] && [ ! -d "$actual" ]; then
                mkdir "$actual" || return 1
            fi
        else
            resto=''
        fi
    done
}

trabajo=$(mktemp -d) || abortar "no se pudo crear una carpeta temporal"
trap 'rm -rf "$trabajo"' EXIT
: >"$trabajo/cola"

export AWS_PAGER=''
fallos=0
nuevos=0
estaban=0
en_s3=0
bytes=0

fallo() {
    anotar "ERROR: $*"
    fallos=$((fallos + 1))
}

anotar "inicio: lo escrito en el bucket desde $desde"

for carpeta in documentos usuarios-hc cierres; do
    aws s3api list-objects-v2 --bucket "$AWS_BUCKET" --prefix "$carpeta/" --region "$AWS_DEFAULT_REGION" \
        --query 'Contents[].[LastModified,Size,Key]' --output text >"$trabajo/listado" ||
        abortar "no se pudo listar $carpeta/ en S3 (aws terminó con código $?)"

    anterior=''
    while IFS=$'\t' read -r fecha tamano ruta || [ -n "$fecha" ]; do
        ruta=${ruta%$'\r'}
        # Una carpeta sin objetos sale como «None».
        [[ "${fecha%$'\r'}" == None && -z "$tamano" ]] && continue

        # Una línea que no empieza por una fecha es casi siempre el resto de un nombre partido.
        [[ "$fecha" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T ]] ||
            abortar "el listado de $carpeta/ trae una línea sin fecha: casi siempre es un objeto con un salto de línea en el nombre. Revisar en el bucket el objeto listado antes: ${anterior:-(es el primero)}"
        anterior=$ruta
        [[ "$fecha" =~ ^([0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2})(\.[0-9]+)?(Z|\+00:00)$ ]] ||
            abortar "el listado de $carpeta/ no se entiende (la fecha tiene que venir en UTC)"
        momento=${BASH_REMATCH[1]//[^0-9]/}
        [[ "$tamano" =~ ^[0-9]+$ ]] || abortar "el listado de $carpeta/ no se entiende (falta el tamaño)"
        ((10#$momento >= 10#$desde_numero)) || continue

        en_s3=$((en_s3 + 1))
        bytes=$((bytes + tamano))

        if ! ruta_valida "$ruta"; then
            fallo "ruta rechazada: $ruta"
        elif ! recorrer "$ruta"; then
            fallo "$ruta: hay un enlace en el camino; no se sigue"
        elif [ -e "$destino/$ruta" ]; then
            if [ -f "$destino/$ruta" ] && [ "$(stat -c %s "$destino/$ruta")" = "$tamano" ]; then
                estaban=$((estaban + 1))
            else
                fallo "$ruta: ya existe en el destino y no es igual; no se toca"
            fi
        elif ! recorrer "$ruta" crear; then
            fallo "$ruta: no se pudo crear su carpeta"
        else
            printf '%s\0%s\0' "$tamano" "$ruta" >>"$trabajo/cola"
            nuevos=$((nuevos + 1))
        fi
    done <"$trabajo/listado"
done

anotar "en S3: $en_s3 archivo(s), $bytes bytes; ya estaban: $estaban; por bajar: $nuevos"

# Se baja a un temporal al lado y se renombra: nunca queda un archivo a medias con su nombre.
bajar_uno() {
    local tamano=$1 ruta=$2 final="$destino/$2" temporal
    temporal=$(mktemp "${final%/*}/.bajando-XXXXXX") || { anotar "ERROR: $ruta: no se pudo escribir"; return 1; }

    if ! aws s3api get-object --bucket "$AWS_BUCKET" --key "$ruta" --region "$AWS_DEFAULT_REGION" "$temporal" >/dev/null; then
        anotar "ERROR: $ruta: no se pudo bajar"
    elif [ "$(stat -c %s "$temporal")" != "$tamano" ]; then
        anotar "ERROR: $ruta: llegó con otro tamaño que en S3"
    elif chmod 0644 "$temporal" && mv -T "$temporal" "$final"; then
        return 0
    else
        anotar "ERROR: $ruta: no se pudo guardar"
    fi

    rm -f "$temporal"
    return 1
}
export -f anotar bajar_uno
export destino

xargs -0 -r -n 2 -P "${EN_PARALELO:-8}" bash -c 'bajar_uno "$1" "$2"' _ <"$trabajo/cola" ||
    fallo "hubo bajadas que no terminaron bien"

# Lo que la base nombra tiene que estar en el destino, con su tamaño.
en_lista=0
while IFS=$'\t' read -r ruta tamano || [ -n "$ruta" ]; do
    ruta=${ruta%$'\r'}
    tamano=${tamano%$'\r'}
    [ -n "$ruta$tamano" ] || continue
    en_lista=$((en_lista + 1))

    if ! [[ "$tamano" =~ ^[0-9]+$ ]] || ! ruta_valida "$ruta"; then
        fallo "línea de la lista rechazada: $ruta"
    elif ! recorrer "$ruta"; then
        fallo "$ruta: hay un enlace en el camino; no se sigue"
    elif [ ! -f "$destino/$ruta" ]; then
        fallo "falta: $ruta"
    elif [ "$(stat -c %s "$destino/$ruta")" != "$tamano" ]; then
        fallo "otro tamaño: $ruta (la base dice $tamano bytes)"
    fi
done <"$lista"

[ "$en_lista" -gt 0 ] || fallo "la lista de la base no trae ningún archivo"

if [ "$fallos" -gt 0 ]; then
    anotar "fin: CON ERRORES ($fallos); archivos en la lista de la base: $en_lista"
    exit 1
fi

anotar "fin: bien; archivos en la lista de la base: $en_lista, todos con su tamaño"
