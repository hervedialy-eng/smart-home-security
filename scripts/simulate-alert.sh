#!/usr/bin/env bash
# DÉVELOPPEMENT UNIQUEMENT : publie une fausse revue Frigate « personne » sur MQTT, comme
# le ferait Frigate, pour tester la chaîne alerte -> événement -> notification.
# Usage : scripts/simulate-alert.sh [caméra Frigate, défaut salon]
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
camera="${1:-salon}"

payload="$(python3 -c '
import json, sys, time
t = time.time()
print(json.dumps({"type": "new", "before": {}, "after": {
    "id": f"{t:.6f}-simu", "camera": sys.argv[1], "start_time": t, "end_time": None,
    "severity": "alert", "thumb_path": "",
    "data": {"detections": [f"{t:.6f}-d"], "objects": ["person"], "sub_labels": [], "zones": [], "audio": []},
}}))' "$camera")"

# Le mot de passe passe en argument au shell du conteneur, jamais affiché.
docker compose -f "$root/infra/compose.yaml" exec -T mosquitto \
    sh -c 'mosquitto_pub -h localhost -u frigate -P "$0" -t frigate/reviews -m "$1"' \
    "$(cat "$root/infra/secrets/frigate_mqtt_password")" "$payload"
echo "Alerte simulée publiée pour la caméra « $camera »."
