# Déploiement — Module Inscription Balade gourmande

Ce document décrit les opérations techniques à effectuer sur l'hébergement (fichiers, dépendances Composer, variables d'environnement et migrations Contao).
La configuration fonctionnelle dans le backend Contao (formulaire, page de confirmation, Leads, Notification Center) sera réalisée par mes soins une fois le déploiement terminé.

## 1. Prérequis et sauvegardes

1. Vérifier que **PHP >= 8.0** est actif en CLI et en Web, avec l'extension **`ext-gd`** (requise par `sprain/swiss-qr-bill` pour générer le QR code).
2. S'assurer que le site tourne sur une version de maintenance récente de **Contao 4.13** (peut être avec l'option `--no-security-blocking` vu que la version 4.13 n'est plus maintenue).
3. Effectuer une sauvegarde complète avant toute modification

> **Important :** Ne pas remplacer le `composer.json` ni le `composer.lock` du serveur par ceux du dépôt Git de livraison (ils ont été résolus sur une autre version mineure de Contao).

## 2. Copie des fichiers applicatifs

Depuis le dépôt / archive de livraison, copier **uniquement** les fichiers suivants :

```sh
cp -a jeunesse-gruyeres/src/BaladeGourmande src/
mkdir -p src/Resources/contao/config
cp jeunesse-gruyeres/src/Resources/contao/config/config.php src/Resources/contao/config/config.php
```

Dans `config/config.yaml`, ajouter le bloc `parameters:` suivant **sans écraser** les sections `doctrine:` et `contao:` existantes :

```yaml
parameters:
    balade_gourmande.price_adult_chf: '%env(BG_PRICE_ADULT_CHF)%'
    balade_gourmande.price_child_chf: '%env(BG_PRICE_CHILD_CHF)%'
    balade_gourmande.child_age_limit: '%env(BG_CHILD_AGE_LIMIT)%'
    balade_gourmande.max_participants: '%env(BG_MAX_PARTICIPANTS)%'
    balade_gourmande.payee_iban: '%env(BG_PAYEE_IBAN)%'
    balade_gourmande.payee_name: '%env(BG_PAYEE_NAME)%'
    balade_gourmande.payee_street: '%env(BG_PAYEE_STREET)%'
    balade_gourmande.payee_house_number: '%env(BG_PAYEE_HOUSE_NUMBER)%'
    balade_gourmande.payee_postal_code: '%env(BG_PAYEE_POSTAL_CODE)%'
    balade_gourmande.payee_locality: '%env(BG_PAYEE_LOCALITY)%'
    balade_gourmande.payee_country: 'CH'
    balade_gourmande.twint_link: '%env(BG_TWINT_LINK)%'
    balade_gourmande.email: '%env(BG_EMAIL)%'
```

## 3. Variables d'environnement (`.env.local`)

Ajouter les variables suivantes dans `.env.local` (fichier non versionné sur le serveur). Ne pas écraser `DATABASE_URL` ni `MAILER_DSN` existants.

```env
BG_PRICE_ADULT_CHF=75
BG_PRICE_CHILD_CHF=50
BG_CHILD_AGE_LIMIT=16
BG_MAX_PARTICIPANTS=15
BG_PAYEE_IBAN="CH4580808004212846937"
BG_PAYEE_NAME="Jeunesse de Gruyères"
BG_PAYEE_STREET="Case postale"
BG_PAYEE_HOUSE_NUMBER="18"
BG_PAYEE_POSTAL_CODE="1663"
BG_PAYEE_LOCALITY="Pringy"
BG_TWINT_LINK="A_DEFINIR"
BG_EMAIL="inscription@jeunesse-gruyeres.ch"
```

## 4. Installation des dépendances Composer

Exécuter depuis la racine du projet Contao en laissant Composer résoudre avec le `composer.lock` existant :

```sh
composer require \
  'terminal42/notification_center:^1.6' \
  'terminal42/contao-leads:^1.4' \
  'sprain/swiss-qr-bill:^3.3' \
  'fpdf/fpdf:^1.90' \
  --with-dependencies

composer check-platform-reqs
```

> Ne pas utiliser `--ignore-platform-reqs`. Si Composer propose de rétrograder ou de retirer des paquets du cœur Contao, interrompre l'opération et me transmettre la sortie d'erreur.

## 5. Setup, migrations et cache

```sh
prod contao:migrate --dry-run
```

Si aucune suppression de table/colonne inattendue n'est annoncée, appliquer les migrations et vider le cache :

```sh
prod contao:migrate --no-interaction
ptod cache:clear --env=prod
```

## 6. Retour arrière (si nécessaire)

1. Restaurer la base de données depuis la sauvegarde

2. Supprimer les fichiers ajoutés et retirer uniquement le bloc `parameters:` de `config/config.yaml` (ne pas supprimer `config/config.yaml` en entier) ainsi que les lignes `BG_*` de `.env.local` :

```sh
rm -rf src/BaladeGourmande
rm -f src/Resources/contao/config/config.php
```

3. Retirer les dépendances Composer et reconstruire le cache :

```sh
composer remove \
  terminal42/notification_center \
  terminal42/contao-leads \
  sprain/swiss-qr-bill \
  fpdf/fpdf \
  --with-dependencies

prod cache:clear --env=prod
```