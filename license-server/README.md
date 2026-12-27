# PODStudio licence service

PHP 8.2 (ext-sodium, pdo_sqlite or pdo_mysql). No Composer dependencies.

## Deployment

1. Web root = `public/` **only** (`src/`, `bin/` and `var/` must not be served). HTTPS required.
2. Environment variables (see `src/Config.php`), at minimum:
   ```
   PODSTUDIO_LS_PEPPER=<64 random characters>         # hashes the keys and signs the links; back it up
   PODSTUDIO_LS_KEY_ID=prod1
   PODSTUDIO_LS_PUBLIC_URL=https://licences.example.com
   PODSTUDIO_LS_DSN=mysql:host=…;dbname=…              # or SQLite by default (var/licenses.sqlite)
   ```
3. Signing key (once, on the server):
   ```
   php bin/keygen.php prod1 --write-plugin-key=../podstudio-3d/includes/License/public-keys.php
   ```
   The **secret** key stays in `var/keys/prod1.key`: back it up offline, never in Git or in the ZIP.
   Rotation: generate `prod2`, publish a plugin version that trusts both, then switch `KEY_ID`.
4. On the WordPress side: `define( 'PODSTUDIO_LICENSE_SERVER', 'https://licences.example.com' );`

## Administration (CLI)

```
php bin/admin.php create --max=1 --note="Customer X"   # shows the key only once
php bin/admin.php list
php bin/admin.php show <public_id>
php bin/admin.php revoke <public_id>
php bin/admin.php release <install_id>                 # frees an activation (site transfer)
```

## Updates

Put `podstudio-3d-X.Y.Z.zip` in `var/releases/`. Licensed installs see it through
`/v1/update-check`, with a signed link valid for 10 minutes and the SHA-256 that the plugin verifies.

## Envato (CodeCanyon)

With `PODSTUDIO_LS_ENVATO_TOKEN` and `PODSTUDIO_LS_ENVATO_ITEM`, an unknown purchase code is checked against
the Envato API and then saved as a licence (1 site). **Not tested against the real API**: validate with a
real purchase code before selling.

## Local development

```
# PowerShell, in license-server/
Get-Content var\dev.env | % { $k,$v = $_ -split '=',2; Set-Item "env:$k" $v }
php -S 127.0.0.1:8098 -t public
```
and in `wp-config.php`: `PODSTUDIO_LICENSE_SERVER = 'http://127.0.0.1:8098'`, `PODSTUDIO_LICENSE_ALLOW_HTTP = true`
(HTTP is only accepted on a local site).

## Tests

`php tests/run.php` starts the service on a throwaway database and checks activation, the per-site limit,
a race between 12 concurrent processes, refresh, cloning, forged tokens, transfer, revocation and
signed update links.
