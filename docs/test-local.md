# Tester la plateforme en local (Mac, Docker Desktop)

Tout tourne sur la machine : seul `http://127.0.0.1:8080` est ouvert, rien n'est joignable
depuis le réseau. Le flux vidéo est une mire de test, aucune caméra réelle.

## 1. Démarrer

Docker Desktop doit être lancé (icône baleine dans la barre de menus).

```bash
cd smart-home-security
docker compose -f infra/compose.yaml --profile video up -d
```

Premier lancement uniquement : voir la section « Premier lancement » du README
(dépendances, base de données, admin, caméra `salon`).

## 2. Créer son propre compte administrateur

```bash
scripts/artisan.sh app:create-admin vous@example.com --name="Votre nom" --site="Domicile"
```

Le mot de passe est demandé de façon masquée (12 caractères, majuscule, chiffre, symbole).
Si le site « Domicile » existe déjà, utilisez un autre nom puis ajoutez-y la caméra :
`scripts/artisan.sh app:add-camera "Nom du site" salon --name="Salon"`.

## 3. Parcours à essayer

1. Ouvrir http://127.0.0.1:8080 et se connecter.
2. L'application impose la double authentification : « Enable 2FA », scanner le QR code
   avec une application TOTP (Google Authenticator, 1Password, Authy…), saisir le code.
3. Se déconnecter puis se reconnecter : le code à 6 chiffres est demandé.
4. **Tableau de bord** : changer le mode du site (Maison, Absence, Nuit…).
5. **Direct** : « Voir en direct » affiche la mire de test ; le badge indique
   « Mode confirmé par Frigate » quand Frigate a appliqué le mode.
6. **Événements** : vide tant que rien n'est détecté (la mire ne contient personne).
   Pour simuler une détection de personne :

    ```bash
    scripts/simulate-alert.sh
    ```

7. **Santé** : état de chaque brique (base, files, MQTT, Frigate, disque, sauvegarde).

## 4. Arrêter

```bash
docker compose -f infra/compose.yaml --profile video down        # garde les données
docker compose -f infra/compose.yaml --profile video down -v     # efface aussi la base
```

## Points connus en local

- « Espace disque : Dégradé » reflète le disque du Mac (seuil 15 % libre).
- « Sauvegarde : Inconnu » tant que le profil `backup` n'est pas lancé.
- Les captures des alertes simulées n'ont pas d'image (aucune vraie détection Frigate).
- Code 2FA refusé (« The provided two factor authentication code was invalid. ») :
  comparer le code attendu par le serveur avec celui de l'application, au même moment :

    ```bash
    scripts/artisan.sh app:check-2fa vous@exemple.com
    ```

    Code différent : l'entrée de l'application ne correspond pas à la clé du serveur
    (la supprimer, recharger la page Sécurité, rescanner). Code de la période voisine ou
    heure du serveur fausse : l'horloge de Docker dérive (redémarrer Docker Desktop).
