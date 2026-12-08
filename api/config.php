<?php
declare(strict_types=1);

$localConfigPath = __DIR__ . '/config.local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
if (!is_array($localConfig)) {
    throw new RuntimeException('The local backoffice configuration must return an array.');
}

$readConfig = static function (string $environmentName, string $configName) use ($localConfig): ?string {
    $environmentValue = getenv($environmentName);
    if ($environmentValue !== false && $environmentValue !== '') {
        return $environmentValue;
    }

    $localValue = $localConfig[$configName] ?? null;
    return is_string($localValue) && $localValue !== '' ? $localValue : null;
};

return [
    'db_host' => $readConfig('DB_HOST', 'db_host'),
    'db_name' => $readConfig('DB_NAME', 'db_name'),
    'db_user' => $readConfig('DB_USER', 'db_user'),
    'db_password' => $readConfig('DB_PASSWORD', 'db_password'),
    'setup_key' => $readConfig('BACKOFFICE_SETUP_KEY', 'setup_key')
];
