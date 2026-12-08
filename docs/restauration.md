# Sauvegarde et restauration

Le conteneur `backup` (profil Compose `backup`) sauvegarde chaque nuit, avec restic 0.18 :

| Contenu                                           | Source                | Étiquette restic |
| ------------------------------------------------- | --------------------- | ---------------- |
| Base MySQL (dump cohérent `--single-transaction`) | conteneur `mysql`     | `db`             |
| Configuration Frigate                             | volume, lecture seule | `files`          |
| Configuration Home Assistant                      | volume, lecture seule | `files`          |
| Clips Frigate                                     | volume, lecture seule | `files`          |

Rétention : 7 sauvegardes quotidiennes, 4 hebdomadaires, 6 mensuelles. Chaque passage vérifie
un échantillon de 2 % des données. Le mot de passe restic est un secret Docker
(`restic_password`) : **sans lui, la sauvegarde est illisible**. Il doit être conservé hors du
serveur (coffre de mots de passe du porteur), jamais dans Git ni dans une conversation.

## Démarrer

```bash
docker compose -f infra/compose.yaml --profile backup up -d backup
docker compose -f infra/compose.yaml --profile backup run --rm backup --once   # passage immédiat
```

La page **Santé** (administrateurs) affiche la date et le résultat du dernier passage ; une
sauvegarde en échec ou plus vieille que `BACKUP_MAX_AGE_HOURS` déclenche une alerte.

## Tester la restauration (non destructif)

À faire après la mise en service, puis chaque mois :

```bash
docker compose -f infra/compose.yaml --profile backup run --rm --entrypoint /usr/local/bin/restore-test.sh backup
```

Le script restaure le dernier dump dans une base temporaire `smarthome_restore_test`, compte les
lignes des tables clés, puis supprime cette base. La production n'est jamais touchée.

## Restauration réelle (accord explicite du porteur requis)

Restaurer la production est une opération destructive : elle ne se fait qu'avec l'accord écrit
du porteur, application arrêtée, après une sauvegarde supplémentaire de l'état courant.

1. `docker compose -f infra/compose.yaml stop app worker scheduler frigate-listener`
2. Lister les instantanés : `restic snapshots` (dans le conteneur `backup`).
3. Base : `restic dump <instantané> --tag db smarthome.sql | mysql --host=mysql --user=root smarthome`
4. Fichiers : `restic restore <instantané> --tag files --target /restore` puis recopier les
   dossiers voulus.
5. Redémarrer, vérifier la page Santé et le journal d'audit.

## Limites connues

- Le dépôt restic est un volume local du serveur : une panne du disque ou du VPS emporte aussi
  les sauvegardes. Une copie hors site (stockage objet chiffré) est à décider : elle implique une
  dépense et un accord du porteur.
- Les enregistrements continus de Frigate ne sont pas sauvegardés (volume trop important) ;
  seuls les clips d'événements le sont.
