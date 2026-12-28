<!-- Rôle: guide de configuration, déploiement et retour arrière. Auteur: Copilot. Date: 2026-12-28. -->

# Déploiement - Balade gourmande

## Prérequis avant déploiement

1. Mettre à jour le site sur la dernière version de maintenance disponible de la branche Contao 4.13 avant
   d’installer les extensions.
2. Confirmer que PHP en production est en version 8.0 ou supérieure (prérequis de Swiss QR Bill 3.3).
3. Sauvegarder la base de données et les fichiers du site; conserver ces sauvegardes jusqu’à la fin des tests.
4. Conserver le `composer.lock` de l’hébergeur. Ne pas copier le verrou local, résolu avec Contao 4.13.58.

## Paquets et compatibilité

Contraintes à résoudre sur l’installation Cobalt :

| Paquet | Contrainte | Compatibilité pertinente |
|---|---:|---|
| `terminal42/notification_center` | `^1.6` | Notification Center 1.6, hook `sendNotificationMessage` |
| `terminal42/contao-leads` | `^1.4` | Extension Leads pour Contao 4 |
| `sprain/swiss-qr-bill` | `^3.3` | PHP 8.0 ou supérieur |
| `fpdf/fpdf` | `^1.90` | Moteur PDF requis par la sortie FPDF de Swiss QR Bill |

Résolutions locales de référence : Notification Center `1.6.18`, Leads `1.4.33`, Swiss QR Bill `3.3` et FPDF
`1.90.0`. Ne pas transférer ces versions verrouillées ni le `composer.lock` local. Le verrou local vise Contao
4.13.58; les dépendances `league/flysystem-bundle` et `psr/log` empêchent de le réutiliser avec le site Cobalt en
4.13.15. Ne pas forcer une mise à niveau ou rétrogradation. Laisser Composer résoudre les contraintes ci-dessus
avec le verrou existant de l’hébergeur; si Composer signale un conflit, arrêter et transmettre l’erreur à Cobalt.

Notification Center 1.6 utilise le hook Contao `sendNotificationMessage`. Le code ajoute les tokens de paiement,
les adresses et les alias compatibles avec le modèle HTML de l’e-mail participant.

Les paramètres de paiement sont dans `config/config.yaml`. Les valeurs `A_DEFINIR` doivent être remplacées avant
la mise en service. Tant que l’IBAN ou une donnée obligatoire du bénéficiaire est factice, le bulletin PDF n’est
pas généré; l’erreur est journalisée et Notification Center peut tout de même envoyer le message texte de paiement.

## Configuration des paramètres

Dans `config/config.yaml`, renseigner les valeurs réelles :

| Paramètre | Valeur actuelle | À renseigner |
|---|---:|---|
| `balade_gourmande.price_adult_chf` | `75` | Tarif adulte en CHF |
| `balade_gourmande.price_child_chf` | `50` (test local, à confirmer) | Tarif pour les moins de 16 ans en CHF; confirmer avant activation |
| `balade_gourmande.child_age_limit` | `16` | Âge limite enfant |
| `balade_gourmande.max_participants` | `15` | Maximum total adultes + enfants |
| `balade_gourmande.payee_iban` | `A_DEFINIR` | IBAN régulier du bénéficiaire |
| `balade_gourmande.payee_name` | `A_DEFINIR` | Nom du bénéficiaire |
| `balade_gourmande.payee_street` | `A_DEFINIR` | Rue |
| `balade_gourmande.payee_house_number` | `A_DEFINIR` | Numéro |
| `balade_gourmande.payee_postal_code` | `A_DEFINIR` | NPA |
| `balade_gourmande.payee_locality` | `A_DEFINIR` | Localité |
| `balade_gourmande.payee_country` | `CH` | Code pays ISO |
| `balade_gourmande.twint_link` | `A_DEFINIR` | Lien Twint; sinon le mail demande la saisie manuelle du montant |
| `balade_gourmande.sender_email` | `A_DEFINIR` | Adresse d’envoi autorisée par Cobalt |
| `balade_gourmande.youth_email` | `A_DEFINIR` | Adresse de réception de la Jeunesse |

Le bulletin est généré sans référence structurée (`NON`) et contient le texte libre
`Balade gourmande - Nom Prénom - créneau`. Fournir un IBAN régulier; un QR-IBAN nécessiterait une référence QR et
une procédure différente.

Exécuter la commande Composer dans le projet Cobalt, après sauvegardes et confirmation de la version PHP :

```sh
composer require 'terminal42/notification_center:^1.6' 'terminal42/contao-leads:^1.4' 'sprain/swiss-qr-bill:^3.3' 'fpdf/fpdf:^1.90' --with-dependencies
composer check-platform-reqs
```

Ne pas utiliser `--ignore-platform-reqs`. Cette commande met à jour le `composer.json` et le `composer.lock` de
Cobalt. Vérifier ces deux fichiers sur le serveur; ils restent propres à l’installation Cobalt et ne doivent pas
être remplacés par leurs versions locales.

## Configuration backend Contao

Les formulaires et notifications Contao sont enregistrés en base de données, pas dans Git. Effectuer les étapes
suivantes dans le backend de l’instance cible après installation des paquets et déploiement des fichiers.

### 1. Page de confirmation

1. Dans **Pages du site**, créer une page « Inscription reçue ».
2. Ajouter un article avec un texte du type : « Merci, votre inscription a bien été reçue. Vérifiez également
   votre dossier de courriers indésirables. Un courriel de confirmation définitif suivra à réception du paiement. »
3. Publier la page et noter sa page cible pour le formulaire.

### 2. Formulaire et champs

Dans **Contenu > Formulaires**, créer « Inscription Balade gourmande ». Ajouter les champs ci-dessous en gardant
exactement les noms techniques indiqués :

| Type de champ | Nom technique | Configuration |
|---|---|---|
| Champ texte | `bg_lastname` | Libellé « Nom », obligatoire |
| Champ texte | `bg_firstname` | Libellé « Prénom », obligatoire |
| Champ téléphone | `bg_phone` | Libellé « Téléphone », obligatoire |
| Champ e-mail | `bg_email` | Libellé « E-mail », obligatoire, validation e-mail |
| Menu déroulant | `bg_payment_method` | Obligatoire; valeurs `twint` / « Twint » et `bank_transfer` / « Bulletin de versement » |
| Menu déroulant | `bg_slot` | Obligatoire; valeurs et libellés `10:30`, `10:45`, `11:00`, `11:15`, `11:30`, `11:45`, `12:00`, `12:15`, `12:30` |
| Menu déroulant | `bg_adults` | Obligatoire, valeurs `0` à `15`, valeur initiale `0`; placer avant le champ enfants |
| Menu déroulant | `bg_children` | Obligatoire, valeurs `0` à `15`, valeur initiale `0`; libellé « Enfants de moins de 16 ans »; placer après le champ adultes |
| Zone de texte | `bg_comments` | Libellé « Commentaires », facultatif |
| Case à cocher | `bg_privacy` | Obligatoire; consentement explicite à la protection des données |
| Captcha | — | Ajouter le champ Captcha Contao |

Ajouter avant `bg_privacy` un champ d’explication avec le lien vers la notice de confidentialité. Remplacer son lien
factice par l’URL fournie par la Jeunesse.

Chaque menu de participants propose `0`, de sorte qu’une catégorie vide est représentée explicitement par zéro.
La validation commune refuse un total inférieur à 1 ou supérieur à 15. Le choix de créneau peut être désactivé
manuellement en retirant son option du champ `bg_slot`.

Dans les réglages de soumission du formulaire, sélectionner la page « Inscription reçue », choisir la notification
Notification Center décrite ci-dessous et désactiver l’envoi e-mail natif si celui-ci est activé, afin d’éviter des
doubles messages.

### 2.1 Page publique

Dans **Pages du site**, créer et publier « Inscription Balade gourmande » sous la page racine. Dans un article de
cette page, ajouter un élément de contenu **Formulaire** et sélectionner « Inscription Balade gourmande ». Note
l’URL publique pour effectuer l’inscription de vérification.

### 3. Leads et export CSV

Dans les réglages du formulaire :

1. Activer **Enregistrer les données avec Leads**.
2. Laisser **Formulaire maître** vide : ce formulaire est le maître.
3. Définir le libellé du menu, par exemple « Inscriptions Balade gourmande ».
4. Définir le libellé d’une inscription, par exemple `##created## - ##bg_lastname## ##bg_firstname##`.
5. Pour chaque champ à conserver, activer **Enregistrer le champ avec Leads**. Inclure nom, prénom, téléphone,
   e-mail, mode de paiement, créneau, adultes, enfants, commentaires et consentement. Ne pas enregistrer le Captcha.

Dans la configuration des exports du formulaire maître, créer un export de type **CSV**, activer l’en-tête et
sélectionner les champs à exporter. CSV est fourni par Leads; aucun paquet Excel supplémentaire n’est nécessaire.
Les inscriptions sont ensuite consultables depuis l’entrée Leads du backend et exportables depuis cet écran.

### 4. Passerelle et notifications Notification Center

Dans **Notification Center > Passerelles**, créer une passerelle **E-mail** utilisant l’envoi e-mail normal de
Contao. Ne pas utiliser la passerelle **Queue** : le PDF temporaire est joint pendant l’envoi synchrone.

Dans **Notification Center > Notifications**, créer une notification de type formulaire Contao (`core_form`).
Ajouter deux messages publiés, chacun avec la passerelle E-mail et la langue `fr`.

**Message participant**

| Champ | Valeur |
|---|---|
| Destinataires | `##form_bg_email##` |
| Adresse d’expédition | `##form_sender_email##` |
| Sujet | `Inscription Balade gourmande - ##form_bg_slot##` |
| Pièces jointes via tokens | `##form_qr_bill_pdf##` |
| Format | Texte et HTML |

Corps texte de secours :

```text
Bonjour ##form_bg_firstname##,

Nous avons reçu votre inscription pour le ##form_bg_slot##.
Nombre d’adultes : ##form_bg_adults##
Nombre d’enfants de moins de 16 ans : ##form_bg_children##
Montant à payer : ##form_payment_total##

##form_payment_instructions##

Un courriel de confirmation définitif suivra à réception du paiement.
Vérifiez également votre dossier de courriers indésirables.
```

Le corps HTML peut utiliser le modèle fourni par la Jeunesse. Notification Center 1.6 traite les conditions
Contao `{if ...}{else}{endif}`. Le code fournit les alias `form_firstname`, `form_slot`, `form_adults`,
`form_children` et `form_payment_method`, ainsi que les tokens `total_amount`, `twint_instructions`,
`payment_iban`, `payment_beneficiary`, `payment_message`, `contact_email`, `price_adult` et `price_child`.
`payment_pdf_available` vaut vrai si le PDF a été créé et attaché. Dans le modèle HTML :

1. Utiliser `{if form_payment_method=="twint"}` et `{if form_payment_method=="bank_transfer"}` pour afficher le
   bloc de paiement correspondant. `##twint_instructions##` fournit le lien Twint configuré ou le montant à saisir.
2. Le modèle HTML local conserve le texte « bulletin QR joint » même si sa génération échoue, conformément au choix
   de la Jeunesse. Dans ce cas, le message texte conserve l’IBAN, le montant et la référence, mais le HTML peut
   laisser croire qu’un PDF est joint. Ce point doit être accepté ou corrigé avant la mise en service.
3. Remplacer les tarifs écrits en dur par `##price_adult##` et `##price_child##`.
4. Les tokens de champ Contao gardent leur nom complet, par exemple `##form_bg_comments##`.

**Message à la Jeunesse**

| Champ | Valeur |
|---|---|
| Destinataires | `##form_youth_email##` |
| Adresse d’expédition | `##form_sender_email##` |
| Sujet | `Nouvelle inscription Balade gourmande - ##form_bg_lastname## ##form_bg_firstname##` |
| Pièces jointes via tokens | Laisser vide |

Corps texte et HTML : nom, prénom, téléphone (`##form_bg_phone##`), e-mail (`##form_bg_email##`), mode de paiement,
créneau, adultes, enfants, commentaires, `##form_payment_total##` et `##form_payment_message##`. Le consentement
est conservé dans Leads mais n’est pas envoyé à la Jeunesse, conformément au choix fait pour le message interne.
Le champ message de paiement vaut
`Balade gourmande - Nom Prénom - créneau`.

Les tokens de paiement et d’adresse sont ajoutés avant l’envoi par le hook `sendNotificationMessage` de
Notification Center 1.6.18. La pièce jointe est le chemin `form_qr_bill_pdf`; renseigner ce token uniquement sur le
message participant. Vérifier que le destinataire du message Jeunesse est bien `##form_youth_email##` et que son
corps contient téléphone, e-mail, commentaires et `##form_payment_message##`.

## Mail local et tests

Mailpit local est configuré par `MAILER_DSN=smtp://127.0.0.1:1025` dans `.env.local` (fichier ignoré par Git).
Le conteneur `jeunesse-gruyeres-mailpit` expose l’interface sur <http://127.0.0.1:8025>; aucun
`docker-compose.yml` n’est nécessaire. En production, utiliser le DSN SMTP fourni par Cobalt, pas Mailpit.

Tests de bout en bout effectués sur `http://jeunesse-gruyeres.localhost/accueil`, avec Mailpit local. Le tarif enfant
était configuré à 50 CHF pour ces tests et reste à confirmer :

| Cas | Résultat |
|---|---|
| 1 adulte, 0 enfant | Leads et deux e-mails; 75 CHF; PDF ouvert, QR décodé avec montant et message corrects |
| 2 adultes, 1 enfant | Leads avec les 10 champs, dont `bg_privacy`; deux e-mails; 200 CHF; PDF/QR vérifiés |
| 15 adultes, 0 enfant | Accepté; deux e-mails; 1’125 CHF; PDF/QR vérifiés |
| 15 adultes, 1 enfant | Refusé; aucun nouveau lead ni e-mail; journal `Inscription refusée`; message prévu : total entre 1 et 15 |
| IBAN volontairement invalide | Lead créé, deux e-mails envoyés sans PDF; IBAN, montant et référence présents dans le texte participant; exception `InvalidQrBillDataException` journalisée |
| Calculs isolés, 1 / 2 / 10 adultes | 75 / 150 / 750 CHF |

Le parcours Twint et l’export CSV n’ont pas été rejoués dans cette série. En cas d’échec PDF, le texte de secours et
les logs ont été vérifiés; le HTML local affiche toutefois encore « bulletin QR joint » sans condition.

## Déploiement chez Cobalt

Les étapes ci-dessous s’exécutent depuis le serveur Cobalt. Remplacer les chemins et noms entre chevrons par les
valeurs de l’hébergement; ne jamais remplacer le verrou Composer de Cobalt par le verrou local.

1. Confirmer la branche Contao 4.13 à jour et PHP 8.0 ou supérieur. Se placer dans la racine du projet et créer
   les sauvegardes :

```sh
cd <racine-du-projet-contao>
mysqldump --single-transaction --routines --triggers --user=<utilisateur-bdd> --password <base-de-donnees> > <repertoire-sauvegarde>/jeunesse-avant.sql
tar -czf <repertoire-sauvegarde>/jeunesse-fichiers-avant.tar.gz --exclude=vendor -C <repertoire-parent> <nom-du-projet>
```

La commande `mysqldump` demande le mot de passe de manière interactive. Vérifier que les deux fichiers de
sauvegarde existent et ne sont pas vides.

2. Depuis le clone Git de livraison, copier uniquement les fichiers applicatifs listés ci-dessous, sans `vendor/`,
   `composer.json` ni `composer.lock` :

```sh
cp -a <repertoire-livraison>/src/BaladeGourmande src/
mkdir -p src/Resources/contao/config
cp <repertoire-livraison>/src/Resources/contao/config/config.php src/Resources/contao/config/config.php
cp <repertoire-livraison>/config/config.yaml config/config.yaml
```

Ne pas faire de `git pull` dans la racine du projet Cobalt : actualiser le clone de livraison séparé, puis copier
uniquement les chemins ci-dessus. Ne pas remplacer le `composer.json` de l’hébergeur; ajouter les dépendances avec
Composer à l’étape suivante. Ne pas copier `.env.local` ni le `composer.lock` du clone.

3. Renseigner dans `config/config.yaml` les valeurs listées dans « Configuration des paramètres », puis résoudre les
   dépendances sur l’installation Cobalt :

```sh
composer require 'terminal42/notification_center:^1.6' 'terminal42/contao-leads:^1.4' 'sprain/swiss-qr-bill:^3.3' 'fpdf/fpdf:^1.90' --with-dependencies
composer check-platform-reqs
```

Si Composer échoue ou propose de retirer/mettre à niveau le cœur Contao, arrêter le déploiement et transmettre
l’erreur à Cobalt. Ne pas forcer la résolution.

4. Préparer Contao et examiner les migrations avant de les appliquer :

```sh
php vendor/bin/contao-setup
php vendor/bin/contao-console contao:migrate --dry-run
```

Si le résultat annonce des suppressions de tables ou de colonnes, ne pas ajouter `--with-deletes` sans approbation
explicite de Cobalt et vérification de la sauvegarde. Sinon, exécuter :

```sh
php vendor/bin/contao-console contao:migrate --no-interaction
php vendor/bin/contao-console cache:clear --env=prod
```

5. Dans le backend, réaliser toutes les étapes de « Configuration backend Contao », y compris la page publique,
   Leads, les messages participant/Jeunesse et leur liaison au formulaire. Remplacer les paramètres temporaires
   avant d’activer l’inscription.

6. Vérifier après déploiement :
   - les versions installées par `composer show terminal42/notification_center terminal42/contao-leads sprain/swiss-qr-bill fpdf/fpdf`;
   - la page publique, le Captcha, les champs et la redirection vers « Inscription reçue »;
   - une inscription test : entrée Leads complète, deux e-mails au bon destinataire, montant et message corrects,
     pièce jointe PDF lisible et QR vérifié;
   - un export CSV avec en-têtes et les champs attendus;
   - l’absence d’erreur de génération PDF dans les logs Contao.

Le rendu QR en PNG nécessite `ext-gd`; vérifier sa présence chez Cobalt. Sur PHP 8.3, Swiss QR Bill 3.3 peut
émettre des dépréciations PHP provenant de `utf8_decode()` dans son rendu FPDF; vérifier les logs après l’essai.

## Retour arrière complet

1. Désactiver le formulaire et retirer sa notification du backend. Exporter les inscriptions Leads en CSV, puis
   mettre le site en maintenance.
2. Restaurer la base enregistrée avant déploiement (cette opération supprime les changements de base intervenus
   depuis la sauvegarde) :

```sh
cd <racine-du-projet-contao>
mysql --user=<utilisateur-bdd> --password <base-de-donnees> < <repertoire-sauvegarde>/jeunesse-avant.sql
```

La commande demande le mot de passe de manière interactive. Restaurer aussi les fichiers du site depuis
`jeunesse-fichiers-avant.tar.gz` si d’autres fichiers suivis ont été modifiés.

3. Supprimer le code et la configuration propres à cette fonctionnalité :

```sh
rm -rf src/BaladeGourmande
rm -f src/Resources/contao/config/config.php config/config.yaml
```

Ne pas supprimer `src/Resources/contao/config` ni `config/config.yml` s’ils contiennent d’autres fichiers; le premier
ne doit être retiré que s’il est vide, et `config/config.yaml` ne faisait qu’importer le second.

4. Depuis la racine du projet, retirer les paquets installés puis recompiler et vider le cache :

```sh
composer remove terminal42/notification_center terminal42/contao-leads sprain/swiss-qr-bill fpdf/fpdf --with-dependencies
php vendor/bin/contao-setup
php vendor/bin/contao-console cache:clear --env=prod
```

5. Vérifier que le site fonctionne, que les paquets ne sont plus installés et que la page de formulaire a disparu.
   Ne pas supprimer manuellement les tables Leads ni les données restaurées depuis la sauvegarde.
