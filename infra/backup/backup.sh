#!/bin/bash
# Sauvegarde chiffrée (restic) : base MySQL, configurations Frigate et Home Assistant,
# captures Frigate. Les enregistrements vidéo continus ne sont pas inclus (volume).
#
# Secrets lus depuis /run/secrets (jamais en argument de commande ni dans les journaux).
# Écrit un état JSON lu par la supervision Laravel : /backup-status/status.json.
set -euo pipefail
umask 077

export RESTIC_REPOSITORY="${RESTIC_REPOSITORY:-/backup-repo}"
export RESTIC_PASSWORD_FILE="${RESTIC_PASSWORD_FILE:-/run/secrets/restic_password}"
status_dir="${BACKUP_STATUS_DIR:-/backup-status}"
interval="${BACKUP_INTERVAL_SECONDS:-86400}"

write_status() {
    # $1 : true/false, $2 : identifiant d'instantané (ou vide), $3 : durée en secondes
    local tmp
    tmp="$(mktemp "$status_dir/.status.XXXXXX")"
    printf '{"ok":%s,"finished_at":"%s","snapshot":"%s","duration_seconds":%s}\n' \
        "$1" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$2" "$3" >"$tmp"
    chmod 0644 "$tmp"
    mv -f "$tmp" "$status_dir/status.json"
}

run_backup() {
    local started snapshot
    started="$(date +%s)"

    if ! restic cat config >/dev/null 2>&1; then
        restic init
    fi

    # Mot de passe MySQL passé par variable d'environnement au seul processus mysqldump.
    MYSQL_PWD="$(cat /run/secrets/mysql_password)" mysqldump \
        --host=mysql --user=smarthome --single-transaction --routines --triggers \
        --no-tablespaces --set-gtid-purged=OFF smarthome \
        | restic backup --stdin --stdin-filename smarthome.sql --tag db --quiet

    local paths=()
    for path in /sources/frigate-config /sources/homeassistant /sources/frigate-media/clips; do
        [ -d "$path" ] && paths+=("$path")
    done
    if [ "${#paths[@]}" -gt 0 ]; then
        restic backup "${paths[@]}" --tag files --quiet
    fi

    restic forget --keep-daily 7 --keep-weekly 4 --keep-monthly 6 --prune --quiet
    # Contrôle d'intégrité des métadonnées à chaque passage, et d'un échantillon des données.
    restic check --read-data-subset=2% --quiet

    snapshot="$(restic snapshots --tag db --latest 1 --json | grep -o '"short_id":"[a-f0-9]*"' | head -n 1 | cut -d'"' -f4 || true)"
    write_status true "$snapshot" "$(( $(date +%s) - started ))"
    echo "Sauvegarde réussie (instantané ${snapshot:-?})."
}

if [ "${1:-}" = "--loop" ]; then
    # Chaque passage tourne dans un processus séparé : set -e y reste pleinement actif.
    while true; do
        "$0" --once || echo "Sauvegarde en échec." >&2
        sleep "$interval"
    done
fi

started="$(date +%s)"
on_exit() {
    local rc=$?
    if [ "$rc" -ne 0 ]; then
        write_status false "" "$(( $(date +%s) - started ))"
    fi
}
trap on_exit EXIT

run_backup
