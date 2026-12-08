#!/bin/sh
# Charge les secrets Docker (fichiers /run/secrets/*) dans les variables attendues
# par Laravel, sans jamais les afficher. Convention : VAR_FILE=/run/secrets/xxx.
set -eu

for var in $(env | sed -n 's/^\([A-Z0-9_]*\)_FILE=.*/\1/p'); do
    file_var="${var}_FILE"
    file=''
    eval "file=\${$file_var}"
    if [ -r "$file" ]; then
        value="$(cat "$file")"
        export "$var=$value"
    fi
    unset "$file_var"
done

: "${OPCACHE_VALIDATE_TIMESTAMPS:=0}"
export OPCACHE_VALIDATE_TIMESTAMPS

exec "$@"
