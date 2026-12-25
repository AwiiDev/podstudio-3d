# Limites connues (v0.2.0-dev)

## Réalisme

- Le rendu photo réaliste (plis, ombres, déformation, teinte) est calculé depuis **la photo fournie** : sa qualité
  dépend de la photo. Idéal : photo studio, produit blanc ou clair, fond uni ou PNG transparent, éclairage doux.
- Détection du fond sans IA : remplissage depuis les bords + plus grand objet connexe. Fonctionne sur fond uni ;
  sur un fond chargé ou un produit de la même couleur que le fond, utiliser « Détourer (IA) » ou un PNG transparent.
- La teinte des variantes s'applique aux photos de produits clairs. Pour un produit déjà coloré, désactiver
  « Teinter les photos » et fournir une photo par couleur (non géré : une seule photo par vue aujourd'hui).
- Photos servies par un CDN sans en-têtes CORS : affichées sans effets de réalisme (le navigateur interdit la lecture des pixels).
- **3D par IA** : les modèles générés à partir de photos (Meshy, Stability SF3D) sont bons mais pas parfaits sur les
  vêtements (plis inventés, dos approximatif). Le rendu photo 2D reste le plus fidèle. Aucun appel réel n'a encore été
  fait : le mécanisme complet (tâche, attente, GLB, médiathèque, projection) a été testé avec le fournisseur simulé.
- Le T-shirt 3D généré en code n'apparaît plus que si un T-shirt n'a ni photo ni modèle.
- **360° avec 4 photos** : les angles entre deux photos sont reconstruits (corps en ellipses par rangée, manches en
  demi-tubes). Fidèle aux 4 angles photographiés, approximatif entre eux (plis, manches, photos de côté prises de
  trois quarts). Zéro déformation : séquence 360° de 24 à 72 photos réelles, modèle GLB ou génération IA.
- Séquence 360° : les photos doivent venir du même appareil fixe (même cadrage) ; l'angle affiché saute de photo en
  photo (pas d'interpolation).
- Le design enroulé suit une forme reconstruite : le placement exact sur les côtés peut différer de quelques mm.
- Découpage d'une planche de vues : conçu pour les planches de maquettes sur fond uni ou damier ; les vues qui se
  touchent ou se chevauchent doivent être séparées à la main.

## IA

- Adaptateurs **Stability AI, remove.bg, OpenAI, Meshy : jamais appelés avec une vraie clé**. Utiliser « Tester les
  connexions » puis un essai de chaque opération avant de les ouvrir aux clients.
- Les coûts affichés sont des estimations saisies par le marchand, pas des factures.
- La génération d'images n'empêche pas à elle seule la contrefaçon : liste de mots interdits configurable et règles
  de contenu des fournisseurs.

## Studio

- Pas de bibliothèque de cliparts (aucune ressource sous licence vérifiée) ; les 5 879 icônes Tabler (MIT) en tiennent lieu.
- Groupes : un seul niveau (pas de groupe dans un groupe). Dessin à main levée limité à 4 000 points par trait.
- La pipette utilise l'API EyeDropper : Chrome et Edge uniquement (le bouton est masqué ailleurs).
- Emojis 3D : images de 256 px, nettes jusqu'à ~4 cm (avertissement au-delà, style plat vectoriel conseillé).
  Recherche d'emojis par nom anglais uniquement.
- Points de broderie estimés d'après la surface couverte : un devis de digitaliseur reste plus précis.
- Texte courbe : l'édition se fait dans le panneau (pas d'édition directe sur la toile pour le texte courbe).
- SVG non accepté. Pinch-zoom non géré sur mobile.

## Fichiers d'impression

- Générés dans le navigateur ; le serveur vérifie format, dimensions, ratio et hache le fichier, mais ne peut pas
  prouver que le contenu correspond au document. Canvas limité (~16,7 Mpx sur iOS) : résolution réduite signalée.
- Les effets lueur/néon/ombre produisent des semi-transparences : à valider avec l'imprimeur (DTG/DTF).
- PNG RVB uniquement : pas de CMJN, pas de PDF.

## Commerce et compatibilité

- Aucun connecteur Printful/Printify (export manuel ZIP + manifeste).
- Testé sur : WordPress 7.1.3 fr_FR, WooCommerce 11.2.1, PHP 8.2, MariaDB 10.4, Apache/XAMPP Windows, thème
  Twenty Twenty-Five, checkout blocs, commandes classiques et HPOS, Chromium (desktop 1440 px et mobile 390 px).
  Non testés : checkout classique, autres thèmes, Safari/Firefox réels, WPML/Polylang, cache, CDN, nginx.

## Licence

- Vérification Envato non testée contre l'API réelle. Administration du service en CLI uniquement.
