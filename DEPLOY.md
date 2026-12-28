<!-- Rôle: guide de configuration, déploiement et retour arrière. Auteur: Copilot. Date: 2026-12-28. -->

# Déploiement - Balade gourmande

## État et prérequis

Les paquets sont verrouillés pour la branche Contao 4.13 :

| Paquet | Version verrouillée | Compatibilité pertinente |
|---|---:|---|
| `terminal42/notification_center` | `1.6.18` | Contao `~4.4`, PHP `^7.0 || ^8.0` |
| `terminal42/contao-leads` | `1.4.33` | Contao `^4.1`, PHP `^7.0 || ^8.0` |
| `sprain/swiss-qr-bill` | `3.3` | PHP `^8.0.0 || ^8.1.0` |
| `fpdf/fpdf` | `1.90.0` | Requis par la sortie PDF de Swiss QR Bill |

Aucun de ces paquets ne requiert PHP 8.3 spécifiquement. Swiss QR Bill requiert toutefois PHP 8.0 ou supérieur; la
version PHP de production doit donc être confirmée auprès de Cobalt avant le déploiement. La version locale du cœur
Contao est 4.13.58. Les bundles Contao du verrou exigent cette même version; `composer why-not
contao/core-bundle 4.13.15` signale aussi des versions incompatibles de `league/flysystem-bundle` et `psr/log`.
Ne pas tenter de rétrograder uniquement le cœur à 4.13.15. Cobalt doit préparer le serveur sur la branche 4.13
compatible avec le `composer.lock` livré.

Notification Center 1.6 utilise le hook Contao `sendNotificationMessage`. Le paquet autorise déjà les tokens
`form_*` pour le texte, les destinataires et les pièces jointes. Le code fournit donc les tokens personnalisés
`form_payment_total`, `form_payment_message`, `form_payment_instructions`, `form_sender_email`,
`form_youth_email` et `form_qr_bill_pdf` par ce hook documenté.

Les paramètres de paiement sont dans `config/config.yaml`. Les valeurs `A_DEFINIR` doivent être remplacées avant
la mise en service. Tant que l’IBAN ou une donnée obligatoire du bénéficiaire est factice, le bulletin PDF n’est
pas généré; l’erreur est journalisée et Notification Center peut tout de même envoyer le message texte de paiement.

## Configuration des paramètres

Dans `config/config.yaml`, renseigner les valeurs réelles :

| Paramètre | Valeur actuelle | À renseigner |
|---|---:|---|
| `balade_gourmande.price_adult_chf` | `75` | Tarif adulte en CHF |
| `balade_gourmande.price_child_chf` | `50` | Tarif pour les moins de 16 ans en CHF |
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

Une fois la version PHP de production connue, la fixer dans le projet avant la résolution finale :

```sh
composer config platform.php <version-php-production>
composer update --lock
composer check-platform-reqs
```

Ne pas ignorer un conflit de plateforme. Vérifier le `composer.json` et le `composer.lock` produits et les livrer
ensemble.

## Configuration backend Contao

Les formulaires et notifications Contao sont enregistrés en base de données, pas dans Git. Ils n’ont pas pu être
créés dans l’environnement local de développement, car l’accès à la base locale échoue (`root@localhost` refusé).
Effectuer les étapes suivantes dans le backend de l’instance qui contient la base cible.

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
| Menu déroulant | `bg_adults` | Facultatif, option vide au départ, valeurs `0` à `15`; placer avant le champ enfants |
| Menu déroulant | `bg_children` | Facultatif, option vide au départ, valeurs `0` à `15`; libellé « Enfants de moins de 16 ans »; placer après le champ adultes |
| Zone de texte | `bg_comments` | Libellé « Commentaires », facultatif |
| Case à cocher | `bg_privacy` | Obligatoire; consentement explicite à la protection des données |
| Captcha | — | Ajouter le champ Captcha Contao |

Ajouter avant `bg_privacy` un champ d’explication avec le lien vers la notice de confidentialité. Remplacer son lien
factice par l’URL fournie par la Jeunesse.

Les champs adultes et enfants sont sélectionnés séparément et restent facultatifs individuellement : la validation
commune refuse un total inférieur à 1 ou supérieur à 15. Le choix de créneau peut être désactivé manuellement en
retirant son option du champ `bg_slot`.

Dans les réglages de soumission du formulaire, sélectionner la page « Inscription reçue », choisir la notification
Notification Center décrite ci-dessous et désactiver l’envoi e-mail natif si celui-ci est activé, afin d’éviter des
doubles messages.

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

Exemple de corps texte :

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

**Message à la Jeunesse**

| Champ | Valeur |
|---|---|
| Destinataires | `##form_youth_email##` |
| Adresse d’expédition | `##form_sender_email##` |
| Sujet | `Nouvelle inscription Balade gourmande - ##form_bg_lastname## ##form_bg_firstname##` |
| Pièces jointes via tokens | Laisser vide |

Corps texte conseillé : nom, prénom, téléphone, e-mail, mode de paiement, créneau, adultes, enfants, commentaires,
consentement, `##form_payment_total##` et `##form_payment_message##`. Le champ message de paiement vaut
`Balade gourmande - Nom Prénom - créneau`.

Les tokens de paiement et d’adresse sont ajoutés avant l’envoi par le hook `sendNotificationMessage` de
Notification Center 1.6.18. La pièce jointe est le chemin `form_qr_bill_pdf`; renseigner ce token uniquement sur le
message participant.

## Mail local et tests

Mailpit local est configuré par `MAILER_DSN=smtp://127.0.0.1:1025` dans `.env.local` (fichier ignoré par Git).
Le conteneur `jeunesse-gruyeres-mailpit` expose l’interface sur <http://127.0.0.1:8025>; aucun
`docker-compose.yml` n’est nécessaire. En production, utiliser le DSN SMTP fourni par Cobalt, pas Mailpit.

Résultats de tests locaux réalisés :

| Cas | Résultat |
|---|---|
| 1 adulte | 75 CHF |
| 2 adultes | 150 CHF |
| 10 adultes | 750 CHF |
| 1 adulte + 2 enfants | 175 CHF |
| Total 1 à 15 personnes | Accepté |
| Total 0 ou supérieur à 15 | Refusé par validation |
| PDF avec données de test valides | Généré, pièce jointe reconnue comme PDF |
| IBAN `A_DEFINIR` | PDF refusé, erreur journalisée, texte de paiement conservé |
| SMTP Mailpit | Messages participant et Jeunesse reçus; PDF présent sur le participant |

L’envoi réel depuis le formulaire Notification Center n’a pas pu être essayé tant que la base locale est inaccessible
et que les enregistrements backend ne sont pas créés. Après configuration, faire une inscription test, vérifier les
deux messages dans Mailpit, l’unique pièce jointe PDF du participant et le texte du message de paiement.

## Déploiement chez Cobalt

1. Confirmer la version PHP de production et l’alignement du site sur la branche Contao 4.13 correspondant au
   `composer.lock` livré.
2. Renseigner les paramètres réels dans `config/config.yaml`; remplacer chaque `A_DEFINIR`.
3. Copier les fichiers suivis par Git et fournir ensemble `composer.json` et `composer.lock`. Ne pas copier `vendor/`
   depuis le poste local.
4. Depuis la racine du projet, après sauvegarde de la base et des fichiers :

```sh
composer install --no-dev --no-interaction --optimize-autoloader
php vendor/bin/contao-setup
php vendor/bin/contao-console contao:migrate --no-interaction
php vendor/bin/contao-console cache:clear --env=prod
```

5. Dans le backend, réaliser les étapes formulaire, Leads et notifications ci-dessus, puis vérifier un envoi test et
   une exportation CSV.

Le rendu QR en PNG nécessite `ext-gd`; vérifier sa présence chez Cobalt. Sur PHP 8.3, la version 3.3 de Swiss QR
Bill émet des dépréciations PHP provenant de `utf8_decode()` dans son rendu FPDF; le PDF reste généré, mais ces
avertissements peuvent apparaître dans les journaux de développement.

## Retour arrière

1. Exporter les inscriptions Leads en CSV et sauvegarder la base. Retirer d’abord la notification du formulaire et
   désactiver le formulaire dans le backend.
2. Depuis le projet, retirer les paquets ajoutés :

```sh
composer remove terminal42/notification_center terminal42/contao-leads sprain/swiss-qr-bill fpdf/fpdf
```

3. Supprimer `src/BaladeGourmande/`, `config/config.yaml` et la ligne `/app/` ajoutée dans `.gitignore` si elle
   n’est plus nécessaire. Ne pas supprimer `config/config.yml` : `config/config.yaml` ne faisait que l’importer.
4. Recompiler et vider le cache :

```sh
php vendor/bin/contao-setup
php vendor/bin/contao-console cache:clear --env=prod
```

5. Supprimer les enregistrements de formulaire, notification et export dans le backend uniquement après avoir
   sauvegardé les données. Ne pas supprimer manuellement les tables Leads sans validation et sauvegarde de Cobalt.
6. Pour l’environnement local uniquement, retirer `MAILER_DSN` de `.env.local`; arrêter le conteneur Mailpit si
   souhaité :

```sh
docker stop jeunesse-gruyeres-mailpit
docker rm jeunesse-gruyeres-mailpit
```
