#!/usr/bin/env bash
# Génère les secrets de DÉVELOPPEMENT dans infra/secrets/ (non versionné, droits 600).
# Ne jamais réutiliser ces valeurs en production ; ne jamais les afficher ni les committer.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
dir="$root/infra/secrets"
mkdir -p "$dir"
chmod 700 "$dir"
umask 077

# od lit exactement 24 octets puis se termine : pas de SIGPIPE avec pipefail.
gen() { od -An -tx1 -N24 /dev/urandom | tr -d ' \n'; }

for name in mysql_password mysql_root_password redis_password frigate_mqtt_password laravel_mqtt_password homeassistant_mqtt_password restic_password; do
    if [ ! -s "$dir/$name" ]; then
        gen >"$dir/$name"
        echo "créé : infra/secrets/$name"
    fi
done

# Clés VAPID (Web Push) : paire ECDSA P-256, encodage base64url sans remplissage.
if [ ! -s "$dir/vapid_private_key" ]; then
    b64url() { base64 | tr -d '\n=' | tr '+/' '-_'; }
    pem="$(openssl ecparam -name prime256v1 -genkey -noout)"
    printf '%s\n' "$pem" | openssl ec -outform DER 2>/dev/null | dd bs=1 skip=7 count=32 2>/dev/null | b64url >"$dir/vapid_private_key"
    printf '%s\n' "$pem" | openssl ec -pubout -outform DER 2>/dev/null | tail -c 65 | b64url >"$dir/vapid_public_key"
    unset pem
    chmod 600 "$dir/vapid_private_key"
    echo "créé : infra/secrets/vapid_private_key et vapid_public_key"
fi

# Fichier de mots de passe Mosquitto (hachés) généré avec l'outil officiel.
if [ ! -s "$dir/mosquitto_passwd" ]; then
    : >"$dir/mosquitto_passwd"
    for user in frigate laravel homeassistant; do
        docker run --rm -v "$dir:/secrets" "eclipse-mosquitto:${MOSQUITTO_TAG:-2.1.4-alpine}" \
            mosquitto_passwd -b /secrets/mosquitto_passwd "$user" "$(cat "$dir/${user}_mqtt_password")"
    done
    echo "créé : infra/secrets/mosquitto_passwd"
fi

if [ ! -f "$root/infra/frigate/config.yml" ]; then
    cp "$root/infra/frigate/config.example.yml" "$root/infra/frigate/config.yml"
    echo "créé : infra/frigate/config.yml (flux fictif)"
fi
