# Ajouter des caméras (webcam du Mac, téléphone, caméra réseau)

La page **Caméras** de la plateforme (menu de gauche, réservée aux administrateurs) permet
d'ajouter, modifier, activer, désactiver et supprimer des caméras. À chaque changement, la
plateforme régénère la configuration de Frigate et de go2rtc, la fait valider par Frigate,
puis Frigate redémarre (environ 30 secondes). Le haut de la page indique le résultat.

Rien n'est à écrire à la main dans `infra/frigate/config.yml` : ce fichier est réécrit par la
plateforme. La partie fixe (MQTT, détecteur, durées de conservation) est dans
`infra/frigate/base.yml`.

## Avant de commencer (une seule fois, après avoir récupéré cette version)

Dans le Terminal, dans le dossier du projet :

```bash
cd ~/Desktop/PROJET/smart-home-security
git pull
docker compose -f infra/compose.yaml --profile video up -d   # recrée Frigate avec l'accès aux caméras
npm run build                                                # nouvelle page Caméras
scripts/artisan.sh migrate --force                           # nouvelles colonnes « caméra »
```

Les tâches en arrière-plan (synchronisation Frigate) passent par le conteneur `worker` : il
doit être démarré, ce qui est le cas avec la commande `up -d` ci-dessus.

---

## 1. La webcam du Mac

Docker ne peut pas lire la webcam du Mac. Le script `scripts/webcam-mac.sh` la diffuse en
local (outils gratuits **ffmpeg** et **MediaMTX**). Elle n'est visible que depuis le Mac
lui-même : ni le Wi-Fi ni Internet n'y ont accès.

1. **Homebrew** doit être installé. Pour vérifier, tapez `brew --version` dans le Terminal.
   Si la commande est inconnue, suivez les instructions de https://brew.sh (copier la ligne
   proposée dans le Terminal, puis suivre les messages).
2. Ouvrez une **nouvelle fenêtre de Terminal** (⌘N) et lancez :

    ```bash
    cd ~/Desktop/PROJET/smart-home-security
    scripts/webcam-mac.sh
    ```

    Le premier lancement installe ffmpeg et MediaMTX (quelques minutes).

3. macOS demande si **Terminal** peut accéder à la caméra : cliquez sur **Autoriser**.
   Si rien ne s'affiche ou si l'accès a été refusé : Réglages Système → Confidentialité et
   sécurité → Caméra → activez **Terminal**, puis relancez le script.
4. Quand le message « Webcam diffusée sur rtsp://127.0.0.1:8554/webcam-mac » apparaît,
   **laissez cette fenêtre ouverte** (la fermer coupe la webcam). Le voyant vert de la
   webcam s'allume.
5. Dans la plateforme : **Caméras → Ajouter une caméra**
    - Nom : par exemple `Webcam Mac`
    - Source vidéo : **Webcam du Mac**
    - Cliquez sur **Ajouter**.
6. Attendez environ 30 secondes, cliquez sur **Actualiser** : le haut de la page doit
   indiquer « Configuration acceptée par Frigate ». Allez ensuite dans **Direct** :
   la caméra apparaît, cliquez sur « Voir en direct ».

Pour arrêter la webcam : dans la fenêtre du script, appuyez sur **Ctrl + C**.

Si le Mac a plusieurs caméras (iPhone en « Caméra de continuité », par exemple) :
`scripts/webcam-mac.sh --list` affiche leurs numéros, puis `WEBCAM_INDEX=1 scripts/webcam-mac.sh`
choisit la caméra n° 1.

---

## 2. Un téléphone comme caméra

Le téléphone et le Mac doivent être **sur le même Wi-Fi**. Une application transforme le
téléphone en caméra réseau (flux « RTSP »). Elle affiche une adresse qui commence par
`rtsp://` : c'est elle qu'il faut copier dans la plateforme.

### Android : application « IP Webcam » (gratuite, Play Store)

1. Installez **IP Webcam** (éditeur Pavel Khlebovich) depuis le Play Store.
2. Ouvrez-la, descendez tout en bas et touchez **Démarrer le serveur** (« Start server »).
   Acceptez les autorisations caméra et micro.
3. L'écran affiche une adresse comme `http://192.168.1.42:8080`. Notez les chiffres
   (`192.168.1.42` et `8080`).
4. L'adresse à saisir dans la plateforme est :
   `rtsp://192.168.1.42:8080/h264_pcm.sdp` (remplacez par vos chiffres).
   Si vous avez défini un identifiant et un mot de passe dans l'application :
   `rtsp://identifiant:motdepasse@192.168.1.42:8080/h264_pcm.sdp`.
   Si le mot de passe contient le signe `@`, écrivez `%40` à sa place.

### iPhone : application « RTSP & RTMP Cam – OctoStream » (gratuite, App Store)

1. Installez **RTSP & RTMP Cam – OctoStream** depuis l'App Store.
2. Ouvrez-la, choisissez le mode **RTSP**, de préférence en **720p** et en **paysage**,
   puis démarrez la diffusion. Autorisez l'accès à la caméra et au réseau local.
3. L'application affiche l'adresse du flux, de la forme `rtsp://192.168.1.42:…/…`.
   Copiez-la exactement.
4. L'iPhone doit rester **déverrouillé, application ouverte** : iOS coupe la caméra quand
   l'application passe en arrière-plan. Branchez-le sur le secteur.

### Ajouter le téléphone dans la plateforme

1. **Caméras → Ajouter une caméra**
    - Nom : par exemple `Téléphone salon`
    - Source vidéo : **Caméra réseau ou téléphone (RTSP)**
    - Adresse du flux : l'adresse `rtsp://…` du téléphone
    - Cliquez sur **Ajouter**.
2. Attendez environ 30 secondes, **Actualiser**, puis **Direct**.

Le mot de passe éventuel contenu dans l'adresse est **chiffré** dans la base et n'est plus
jamais affiché (il apparaît sous la forme `••••`). Pour le changer, modifiez la caméra et
saisissez la nouvelle adresse complète ; laisser le champ vide conserve l'adresse actuelle.

---

## Activer, désactiver, supprimer

- **Désactiver** arrête la caméra dans Frigate (plus d'analyse ni d'enregistrement) sans
  rien effacer. Elle disparaît de la page Direct.
- **Supprimer** n'est possible que pour une caméra sans événement enregistré : supprimer
  une caméra effacerait ses preuves. Dans ce cas, désactivez-la.

## Si ça ne marche pas

| Ce que vous voyez                                                 | Que faire                                                                                                                                                                                             |
| ----------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| « 502 Bad Gateway » juste après `up -d`                           | nginx garde l'ancienne adresse du conteneur app recréé : `docker compose -f infra/compose.yaml restart nginx`.                                                                                        |
| « Frigate est injoignable »                                       | Frigate n'est pas démarré : `docker compose -f infra/compose.yaml --profile video up -d`, puis **Resynchroniser**.                                                                                    |
| « Frigate a refusé la configuration »                             | Le message indique la ligne en cause. Vérifiez l'adresse saisie, puis **Resynchroniser**.                                                                                                             |
| Le haut de la page reste sur « Mise à jour de Frigate en cours… » | Le conteneur `worker` ne tourne pas : relancez la commande `up -d` ci-dessus.                                                                                                                         |
| La caméra reste noire dans **Direct** (webcam)                    | La fenêtre de `scripts/webcam-mac.sh` est-elle ouverte et sans message d'erreur ?                                                                                                                     |
| La caméra reste noire (téléphone)                                 | Même Wi-Fi ? Application ouverte et écran allumé ? Ouvrez l'adresse `rtsp://…` dans VLC sur le Mac (Fichier → Ouvrir un réseau) : si VLC n'affiche rien, le problème vient du téléphone ou du Wi-Fi.  |
| Rien ne va                                                        | `scripts/artisan.sh app:frigate-sync --show` affiche la configuration générée (mots de passe masqués) ; `docker compose -f infra/compose.yaml logs frigate --tail 50` affiche les erreurs de Frigate. |

## Ce qui change techniquement

- Frigate est relié à un réseau Docker `cameras` qui lui permet de joindre les caméras
  (téléphone sur le Wi-Fi, webcam du Mac via `host.docker.internal`). **Aucun port n'est
  publié** : seul nginx reste exposé, sur 127.0.0.1.
- La webcam du Mac passe par MediaMTX lié à `127.0.0.1:8554` sur le Mac (pas sur le réseau).
- En production, les caméras ne seront joignables que par le tunnel WireGuard (AGENTS.md).
