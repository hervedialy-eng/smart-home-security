#!/bin/bash
# Test de restauration NON destructif : restaure le dernier dump dans une base
# temporaire « smarthome_restore_test », vérifie les tables clés, puis la supprime.
# Ne touche jamais la base de production.
set -euo pipefail
umask 077

export RESTIC_REPOSITORY="${RESTIC_REPOSITORY:-/backup-repo}"
export RESTIC_PASSWORD_FILE="${RESTIC_PASSWORD_FILE:-/run/secrets/restic_password}"
db=smarthome_restore_test
export MYSQL_PWD
MYSQL_PWD="$(cat /run/secrets/mysql_root_password)"

mysql --host=mysql --user=root -e "DROP DATABASE IF EXISTS \`$db\`; CREATE DATABASE \`$db\`;"
trap 'mysql --host=mysql --user=root -e "DROP DATABASE IF EXISTS \`$db\`;"' EXIT

restic dump latest --tag db smarthome.sql | mysql --host=mysql --user=root "$db"

for table in users sites cameras events audit_logs; do
    count="$(mysql --host=mysql --user=root -N -e "SELECT COUNT(*) FROM \`$db\`.\`$table\`;")"
    echo "$table : $count ligne(s)"
done

echo "Restauration testée avec succès (base temporaire supprimée)."
