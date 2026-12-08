# Inventaire des versions (vérifié le 8 décembre 2026)

| Composant                  | Version épinglée               | Où                            | Support / remarque                               |
| -------------------------- | ------------------------------ | ----------------------------- | ------------------------------------------------ |
| Ubuntu (hôte VPS)          | 24.04 LTS                      | VPS                           | Mises à jour standard jusqu'en 2029              |
| Docker Engine              | ≥ 29.5.2                       | VPS                           | Correctifs `docker cp` en 29.5.1                 |
| PHP                        | 8.5 (FPM Alpine)               | `infra/docker/php/Dockerfile` | Sécurité jusqu'au 31/12/2029                     |
| Laravel                    | 13.x (13.46 au départ)         | `composer.lock`               | Sécurité jusqu'au 17/03/2028                     |
| Inertia / React            | 3.x / 19.2                     | `package.json`                | Starter kit officiel                             |
| Node.js (build uniquement) | 26 LTS                         | Dockerfile, CI                | Sécurité jusqu'en avril 2029                     |
| MySQL                      | 8.4 LTS                        | `infra/compose.yaml`          | 8.0 en fin de vie depuis avril 2026              |
| Redis                      | 8.2                            | `infra/compose.yaml`          | Sécurité jusqu'en 2030                           |
| Eclipse Mosquitto          | 2.1.4                          | `infra/compose.yaml`          | **Pas de listener WebSockets** (CVE 2.1.0–2.1.2) |
| Frigate                    | 0.18.0 (go2rtc 1.9.14 intégré) | `infra/compose.yaml`          | Détecteur OpenVINO CPU                           |
| Home Assistant             | 2026.12 (Container)            | `infra/compose.yaml`          | Core/Supervised dépréciés                        |
| nginx                      | 1.30 (unprivileged, Alpine)    | `infra/compose.yaml`          | Branche stable                                   |

Les étiquettes d'images n'ont pas encore été tirées sur un hôte réel : la première exécution
(Phase B du plan) doit confirmer chaque image puis l'épingler par digest (`image@sha256:…`).
