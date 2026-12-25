# Sécurité

## Contrôles en place

| Risque | Mesure | Test |
|---|---|---|
| Accès au design / fichier d'un autre client | Propriété vérifiée sur chaque enregistrement (ID utilisateur, ou hash SHA-256 d'un jeton invité aléatoire de 256 bits en cookie HttpOnly SameSite=Lax). Même réponse 404 pour « absent » et « interdit ». | intégration |
| Référencer l'image d'un autre client dans son design | Le serveur refuse tout `fileId` qui n'appartient pas au propriétaire du design | intégration |
| Falsification du prix | Prix recalculé côté serveur à chaque calcul du panier depuis le snapshot et le produit relu ; aucun champ prix lu depuis la requête | intégration |
| Modification après paiement | Le panier pointe vers un snapshot immuable ; le brouillon continue de vivre séparément | intégration |
| CSRF | En-tête personnalisé obligatoire sur toute mutation (+ nonce WP pour les connectés) ; cookie invité SameSite=Lax | intégration |
| Fichier malveillant | Type détecté par contenu (finfo + getimagesize), liste blanche PNG/JPEG/WebP, limite de taille et de mégapixels avant décodage, **ré-encodage** (supprime EXIF/GPS et charges polyglottes) | intégration |
| SVG actif | SVG refusé en v0.1 (pas d'assainisseur fiable intégré) | intégration |
| Traversée de chemins | Chemins générés par le plugin, revalidés par expression régulière stricte avant tout accès disque | unitaire (indirect) |
| Accès direct au stockage | Dossier privé protégé (`.htaccess`, `web.config`) + sonde HTTP dans Diagnostics qui signale un stockage lisible (cas nginx) ; option `PODSTUDIO_STORAGE_DIR` hors racine web | intégration + diagnostics |
| Injection SQL | Requêtes préparées partout ; entrées typées par le schéma REST | revue |
| XSS | Le texte des designs est stocké comme donnée et échappé à l'affichage (`esc_html`) ; le studio rend le texte dans un canvas ; données de démarrage JSON encodées avec `JSON_HEX_TAG` | intégration (charge `<img onerror>` stockée sans effet) |
| Abus (stockage, coûts) | Limites horaires configurables (téléversements, créations), tailles max, rétention | revue |
| Admin | Capacité dédiée `podstudio_manage`, nonces + vérification de capacité sur chaque action, journal d'audit | intégration (client sans capacité) |
| Mises à jour | Lien signé HMAC valable 10 min, réservé aux installations licenciées ; SHA-256 du paquet vérifié avant installation | WP-CLI |

## Licence : ce qui est protégé, et ce qui ne l'est pas

**Protégé**
- Un ZIP copié ne contient que des **clés publiques** : impossible de fabriquer une autorisation valide.
- Une activation = un `install_id` aléatoire + un secret connu du seul site ; le serveur limite le nombre
  d'activations par licence, de façon **transactionnelle** (12 processus simultanés → 1 seul succès, testé).
- Un clone du site (même base, autre URL) est détecté côté plugin (`migration`) et côté serveur.
- Jeton falsifié, signé par une autre clé, algorithme `none`/`HS256`, mauvais destinataire, mauvaise
  installation : rejetés (tests).
- Révocation effective au rafraîchissement suivant (jetons de 14 jours, rafraîchis deux fois par jour).

**Non protégé — limite fondamentale (§12.1)**
Le propriétaire d'un serveur peut modifier le PHP qu'il exécute, par exemple retirer la vérification.
La licence rend une copie du ZIP *insuffisante* pour obtenir une activation, l'accès aux mises à jour et
aux futures fonctions distantes ; elle ne rend pas la copie *impossible*. Aucun chiffrement local n'est
utilisé ni présenté comme une protection.

**Mode développement** : sur un site dont le type d'environnement est `local`/`development` **et** dont
l'hôte est local (`localhost`, `*.local`, `*.test`), le studio fonctionne sans licence, avec un bandeau.

**Indisponibilité du serveur de licences** : rien n'est bloqué pendant la validité du jeton puis
7 jours de grâce ; ensuite seul le studio client est désactivé. Designs, commandes, fichiers et
administration restent toujours accessibles.

## Données personnelles

- Collecte minimale : designs, images téléversées, ID utilisateur ou hash du jeton invité. Pas d'IP en
  clair (limitation de débit sur hash salé).
- Métadonnées EXIF/GPS supprimées des images par ré-encodage.
- Rétention configurable des brouillons, paniers abandonnés et images inutilisées ; designs commandés conservés.
- Aucune donnée n'est envoyée à un tiers par l'extension. Le service de licences reçoit : URL du site,
  version de WordPress et de l'extension.
- Polices embarquées (pas d'appel à Google Fonts depuis le navigateur des clients).

## À faire avant une version commerciale

- Audit externe et test d'intrusion sur une installation de préproduction.
- Intégration avec les exporteurs/effaceurs de données personnelles de WordPress (`wp_privacy_*`).
- Assainisseur SVG audité si le SVG doit être accepté.
- Vérification de l'API Envato avec un vrai code d'achat (non testée, voir le README du service).
