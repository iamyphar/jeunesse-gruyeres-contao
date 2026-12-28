# Configuration backend Contao — Balade gourmande

Guide interne à suivre une fois le déploiement serveur effectué par Cobalt (`DEPLOY.md`).

## 1. Page de confirmation

1. Dans **Pages du site**, créer une page **« Inscription reçue »**.
2. Ajouter un article avec un texte du type :
   > Merci, votre inscription a bien été reçue. Vérifiez également votre dossier de courriers indésirables. Un courriel de confirmation définitif suivra à réception du paiement.
3. Publier la page.

## 2. Formulaire « Inscription Balade gourmande »

Dans **Contenu > Formulaires**, créer le formulaire avec les champs suivants (conserver exactement les noms techniques) :

| Type de champ | Nom technique | Configuration |
|---|---|---|
| Champ texte | `bg_lastname` | Libellé « Nom », obligatoire |
| Champ texte | `bg_firstname` | Libellé « Prénom », obligatoire |
| Champ téléphone | `bg_phone` | Libellé « Téléphone », obligatoire |
| Champ e-mail | `bg_email` | Libellé « E-mail », obligatoire, validation e-mail |
| Menu déroulant | `bg_payment_method` | Obligatoire ; valeurs `twint` / « Twint » et `bank_transfer` / « Bulletin de versement » |
| Menu déroulant | `bg_slot` | Obligatoire ; valeurs et libellés `10:30`, `10:45`, `11:00`, `11:15`, `11:30`, `11:45`, `12:00`, `12:15`, `12:30` |
| Menu déroulant | `bg_adults` | Obligatoire, valeurs `0` à `15`, valeur initiale `0` ; placer **avant** `bg_children` |
| Menu déroulant | `bg_children` | Obligatoire, valeurs `0` à `15`, valeur initiale `0` ; libellé « Moins de 16 ans » ; placer **après** `bg_adults` |
| Zone de texte | `bg_comments` | Libellé « Commentaires », facultatif |
| Explication | — | Lien vers la notice de confidentialité (à placer avant `bg_privacy`) |
| Case à cocher | `bg_privacy` | Obligatoire ; consentement à la protection des données |
| Captcha | — | Champ Captcha Contao |

**Réglages de soumission du formulaire :**
- Page de redirection : **« Inscription reçue »**.
- Notification Notification Center : sélectionner la notification créée à l'étape 4.
- Désactiver l'envoi d'e-mail natif de Contao pour éviter les doublons.

### Page publique
Dans **Pages du site**, créer et publier la page **« Inscription Balade gourmande »**, puis y ajouter un élément de contenu **Formulaire** pointant vers ce formulaire.

## 3. Enregistrement Leads et export CSV

Dans les réglages du formulaire :
1. Activer **Enregistrer les données avec Leads**.
2. Laisser **Formulaire maître** vide.
3. Libellé du menu : `Inscriptions Balade gourmande`.
4. Libellé d'une inscription : `##created## - ##bg_lastname## ##bg_firstname##`.
5. Sur chaque champ (sauf Captcha), activer **Enregistrer le champ avec Leads**.

Dans la configuration des exports du formulaire maître :
- Créer un export de type **CSV**, activer l'en-tête et sélectionner les champs à exporter.

## 4. Passerelle et notifications (Notification Center)

### Passerelle
Dans **Notification Center > Passerelles**, créer une passerelle **E-mail** utilisant l'envoi e-mail standard de Contao (ne **pas** utiliser Queue : le PDF temporaire est joint de façon synchrone).

### Notification `core_form`
Dans **Notification Center > Notifications**, créer une notification de type **Formulaire Contao** (`core_form`) contenant deux messages publiés (langue `fr`, passerelle E-mail).

#### Message Participant
| Champ | Valeur |
|---|---|
| Destinataires | `##form_bg_email##` |
| Adresse d'expédition | `##form_sender_email##`|
| Sujet | `Inscription Balade gourmande - ##form_bg_slot##` |
| Pièces jointes via tokens | `##form_qr_bill_pdf##` |
| Format | Texte et HTML |

- Coller la version **HTML compatible TinyMCE / Mailpit** (tons `#ff4636`) en mode source `<>`.
- Coller la version **texte brut** correspondante.
- Vérifier la présence des tokens `##price_adult##`, `##price_child##`, `##form_bg_comments##` et de la condition `{if payment_pdf_available}...{else}...{endif}`.

#### Message Jeunesse (notification interne)
| Champ | Valeur |
|---|---|
| Destinataires | `##form_youth_email##` |
| Adresse d'expédition | `##form_sender_email##` |
| Sujet | `Nouvelle inscription Balade gourmande - ##form_bg_lastname## ##form_bg_firstname##` |
| Pièces jointes via tokens | *(laisser vide)* |
| Format | Texte et HTML |

- Utiliser la condition `{if form_payment_method=="twint"}Twint{else}Virement bancaire (bulletin QR){endif}` pour l'affichage lisible du mode de paiement.
- Inclure nom/prénom, téléphone (`##form_bg_phone##`), e-mail (`##form_bg_email##`), créneau, adultes, moins de 16 ans, commentaires (`##form_bg_comments##`), consentement (`##form_consent##` / `##form_bg_privacy##`), `##form_payment_total##` et `##form_payment_message##`.

## 5. Checklist de recette après mise en ligne

- [ ] Soumission valide avec **Bulletin de versement** : entrée Leads complète, 2 e-mails reçus, PDF joint lisible, montant et message QR corrects.
- [ ] Soumission valide avec **Twint** : entrée Leads complète, 2 e-mails reçus avec les bonnes instructions Twint.
- [ ] Soumission invalide (**16 personnes** ou **0 personne**) : refusée avec message d'erreur, aucun lead ni e-mail.
- [ ] Export **CSV** depuis Leads : en-têtes présents, toutes les colonnes bien remplies.
- [ ] Vérification des aperçus HTML et texte dans la boîte de réception (et dossier indésirables).