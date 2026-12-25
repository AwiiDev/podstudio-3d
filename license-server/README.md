# Service de licences PODStudio

PHP 8.2 (ext-sodium, pdo_sqlite ou pdo_mysql). Aucune dépendance Composer.

## Déploiement

1. Racine web = `public/` **uniquement** (`src/`, `bin/`, `var/` ne doivent pas être servis). HTTPS obligatoire.
2. Variables d'environnement (voir `src/Config.php`) — au minimum :
   ```
   PODSTUDIO_LS_PEPPER=<64 caractères aléatoires>     # hache les clés et signe les liens ; à sauvegarder
   PODSTUDIO_LS_KEY_ID=prod1
   PODSTUDIO_LS_PUBLIC_URL=https://licences.exemple.com
   PODSTUDIO_LS_DSN=mysql:host=…;dbname=…              # ou SQLite par défaut (var/licenses.sqlite)
   ```
3. Clé de signature (une fois, sur le serveur) :
   ```
   php bin/keygen.php prod1 --write-plugin-key=../podstudio-3d/includes/License/public-keys.php
   ```
   La clé **secrète** reste dans `var/keys/prod1.key` : à sauvegarder hors ligne, jamais dans Git ni dans le ZIP.
   Rotation : générer `prod2`, publier une version du plugin qui fait confiance aux deux, puis basculer `KEY_ID`.
4. Côté WordPress : `define( 'PODSTUDIO_LICENSE_SERVER', 'https://licences.exemple.com' );`

## Administration (CLI)

```
php bin/admin.php create --max=1 --note="Client X"   # affiche la clé une seule fois
php bin/admin.php list
php bin/admin.php show <public_id>
php bin/admin.php revoke <public_id>
php bin/admin.php release <install_id>               # libère une activation (transfert de site)
```

## Mises à jour

Déposer `podstudio-3d-X.Y.Z.zip` dans `var/releases/`. Les installations licenciées le voient via
`/v1/update-check` avec un lien signé valable 10 minutes et le SHA-256 que l'extension vérifie.

## Envato (CodeCanyon)

Avec `PODSTUDIO_LS_ENVATO_TOKEN` et `PODSTUDIO_LS_ENVATO_ITEM`, un code d'achat inconnu est vérifié auprès
de l'API Envato puis enregistré comme licence (1 site). **Non testé contre l'API réelle** : valider avec un
vrai code d'achat avant la mise en vente.

## Développement local

```
# PowerShell, dans license-server/
Get-Content var\dev.env | % { $k,$v = $_ -split '=',2; Set-Item "env:$k" $v }
php -S 127.0.0.1:8098 -t public
```
et dans `wp-config.php` : `PODSTUDIO_LICENSE_SERVER = 'http://127.0.0.1:8098'`, `PODSTUDIO_LICENSE_ALLOW_HTTP = true`
(HTTP n'est accepté que sur un site local).

## Tests

`php tests/run.php` — démarre le service sur une base jetable et vérifie activation, limite par site,
course de 12 processus concurrents, rafraîchissement, clonage, jetons falsifiés, transfert, révocation,
liens de mise à jour signés.
