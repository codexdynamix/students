<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

$localConfigPath = __DIR__ . '/config.local.php';
if (is_file($localConfigPath)) {
    ob_start();
    try {
        $localConfig = require $localConfigPath;
        $configOutput = ob_get_clean();
    } catch (Throwable $exception) {
        ob_end_clean();
        throw $exception;
    }
    if ($configOutput !== '') {
        throw new RuntimeException('The local backoffice configuration must not produce output.');
    }
} else {
    $localConfig = [];
}

if (!is_array($localConfig)) {
    throw new RuntimeException('The local backoffice configuration must return an array.');
}

$readConfig = static function (string $environmentName, string $configName) use ($localConfig): ?string {
    $localValue = $localConfig[$configName] ?? null;
    if (is_string($localValue) && $localValue !== '') {
        return $localValue;
    }

    $environmentValue = getenv($environmentName);
    return $environmentValue !== false && $environmentValue !== '' ? $environmentValue : null;
};

return [
    'db_host' => $readConfig('DB_HOST', 'db_host'),
    'db_name' => $readConfig('DB_NAME', 'db_name'),
    'db_user' => $readConfig('DB_USER', 'db_user'),
    'db_password' => $readConfig('DB_PASSWORD', 'db_password'),
    'setup_key' => $readConfig('BACKOFFICE_SETUP_KEY', 'setup_key')
];
