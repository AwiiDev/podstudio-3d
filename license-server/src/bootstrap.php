<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'PODStudioLicense\\';
    if (str_starts_with($class, $prefix)) {
        $name = substr($class, strlen($prefix));
        // LicenseError lives next to the service that throws it.
        $file = __DIR__ . '/' . ($name === 'LicenseError' ? 'LicenseService' : $name) . '.php';
        if (preg_match('/^[A-Za-z]+$/', $name) && is_file($file)) {
            require_once $file;
        }
    }
});

function podstudio_license_service(): PODStudioLicense\LicenseService
{
    $config = PODStudioLicense\Config::fromEnv();
    $envato = $config->envatoToken && $config->envatoItem ? new PODStudioLicense\EnvatoVerifier($config->envatoToken, $config->envatoItem) : null;
    return new PODStudioLicense\LicenseService(new PODStudioLicense\Database($config), new PODStudioLicense\Signer($config), $config, $envato);
}
