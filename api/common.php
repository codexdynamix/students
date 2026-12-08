<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

session_name('serbia_backoffice');
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Strict');
session_set_cookie_params([
    'httponly' => true,
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
    'path' => '/'
]);
session_start();

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function config(): array
{
    static $settings;
    if ($settings === null) {
        $settings = require __DIR__ . '/config.php';
        foreach (['db_host', 'db_name', 'db_user', 'db_password'] as $requiredKey) {
            if (!is_string($settings[$requiredKey] ?? null) || $settings[$requiredKey] === '') {
                respond(503, ['error' => 'Backoffice database configuration is missing. Configure api/config.local.php or the DB_* environment variables.']);
            }
        }
    }
    return $settings;
}

function database(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $settings = config();
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        $settings['db_host'],
        $settings['db_name']
    );
    $connection = new PDO($dsn, $settings['db_user'], $settings['db_password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
    return $connection;
}

function request_json(): array
{
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || strlen($rawBody) > 2_000_000) {
        respond(413, ['error' => 'Request body is missing or exceeds the 2 MB limit.']);
    }
    try {
        $payload = json_decode($rawBody, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        respond(400, ['error' => 'Request body must be valid JSON.']);
    }
    if (!is_array($payload)) {
        respond(400, ['error' => 'Request body must be a JSON object.']);
    }
    return $payload;
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        respond(405, ['error' => 'Method not allowed.']);
    }
}

function verify_csrf(array $payload): void
{
    $submittedToken = $payload['csrfToken'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !is_string($sessionToken)
        || $sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
        respond(403, ['error' => 'The security token expired. Refresh the page and try again.']);
    }
}

function require_admin(): void
{
    if (!isset($_SESSION['admin_id'], $_SESSION['csrf_token'])) {
        respond(401, ['error' => 'Administrator sign-in is required.']);
    }
}

function validate_content(array $content): void
{
    foreach (['siteInfo', 'institutions', 'programs', 'cityBudgets', 'generalInfo'] as $requiredKey) {
        if (!array_key_exists($requiredKey, $content)) {
            respond(422, ['error' => 'Site content is missing required field: ' . $requiredKey . '.']);
        }
    }
    if (!is_array($content['siteInfo']) || !is_array($content['generalInfo'])
        || !is_array($content['institutions']) || !array_is_list($content['institutions'])
        || !is_array($content['programs']) || !array_is_list($content['programs'])
        || !is_array($content['cityBudgets']) || !array_is_list($content['cityBudgets'])) {
        respond(422, ['error' => 'Site content has an invalid structure.']);
    }

    foreach (['siteInfo'] as $collection) {
        foreach ($content[$collection] as $value) {
            if (!is_string($value)) {
                respond(422, ['error' => 'Every ' . $collection . ' field must be text.']);
            }
        }
    }
    if (!is_string($content['generalInfo']['accommodation'] ?? null)) {
        respond(422, ['error' => 'General accommodation information must be text.']);
    }

    $generalSections = [
        'lifeCards' => ['number', 'title', 'text'],
        'arrivalCards' => ['stage', 'title', 'text'],
        'communityCards' => ['title'],
        'benefitsCards' => ['number', 'title', 'text']
    ];
    foreach ($generalSections as $section => $fields) {
        if (!is_array($content['generalInfo'][$section] ?? null)
            || !array_is_list($content['generalInfo'][$section])) {
            respond(422, ['error' => 'General information ' . $section . ' must be a list.']);
        }
        foreach ($content['generalInfo'][$section] as $record) {
            if (!is_array($record)) {
                respond(422, ['error' => 'Every ' . $section . ' item must be an object.']);
            }
            foreach ($fields as $field) {
                if (!is_string($record[$field] ?? null)) {
                    respond(422, ['error' => 'Every ' . $section . ' item needs text for ' . $field . '.']);
                }
            }
            if ($section === 'communityCards') {
                if (!is_array($record['paragraphs'] ?? null) || !array_is_list($record['paragraphs'])) {
                    respond(422, ['error' => 'Community card paragraphs must be a list.']);
                }
                foreach ($record['paragraphs'] as $paragraph) {
                    if (!is_string($paragraph)) {
                        respond(422, ['error' => 'Community card paragraphs must contain text.']);
                    }
                }
            }
        }
    }

    foreach (['institutions' => 'id', 'programs' => 'id', 'cityBudgets' => 'city'] as $collection => $key) {
        $seen = [];
        foreach ($content[$collection] as $entry) {
            if (!is_array($entry) || !is_string($entry[$key] ?? null) || trim($entry[$key]) === '') {
                respond(422, ['error' => 'Every ' . $collection . ' record needs a non-empty ' . $key . '.']);
            }
            if (isset($seen[$entry[$key]])) {
                respond(422, ['error' => 'Duplicate ' . $key . ' in ' . $collection . '.']);
            }
            $seen[$entry[$key]] = true;
        }
    }

    $institutionIds = [];
    foreach ($content['institutions'] as $institution) {
        foreach (['university', 'faculty', 'city', 'address', 'history', 'highlight', 'accommodation'] as $field) {
            if (!is_string($institution[$field] ?? null)) {
                respond(422, ['error' => 'Every institution needs text for ' . $field . '.']);
            }
        }
        if (!is_bool($institution['visible'] ?? null)) {
            respond(422, ['error' => 'Institution visibility must be true or false.']);
        }
        $institutionIds[$institution['id']] = true;
    }

    foreach ($content['programs'] as $program) {
        foreach (['institutionId', 'field', 'label', 'description'] as $field) {
            if (!is_string($program[$field] ?? null)) {
                respond(422, ['error' => 'Every program needs text for ' . $field . '.']);
            }
        }
        if (!isset($institutionIds[$program['institutionId']])) {
            respond(422, ['error' => 'Every program must be assigned to an existing institution.']);
        }
        if (!in_array($program['field'], ['health', 'business', 'engineering', 'science'], true)) {
            respond(422, ['error' => 'Program study field is not supported.']);
        }
        if (!is_array($program['details'] ?? null) || !array_is_list($program['details'])) {
            respond(422, ['error' => 'Program details must be a list of text items.']);
        }
        foreach ($program['details'] as $detail) {
            if (!is_string($detail)) {
                respond(422, ['error' => 'Program details must contain only text items.']);
            }
        }
        if (!is_bool($program['visible'] ?? null)) {
            respond(422, ['error' => 'Program visibility must be true or false.']);
        }
    }

    foreach ($content['cityBudgets'] as $budget) {
        foreach (['monthlyBaseline', 'apartmentRent', 'total', 'note'] as $field) {
            if (!is_string($budget[$field] ?? null)) {
                respond(422, ['error' => 'Every city estimate needs text for ' . $field . '.']);
            }
        }
    }

    $walkStrings = static function (mixed $value, int $depth = 0) use (&$walkStrings): void {
        if ($depth > 32) {
            respond(422, ['error' => 'Site content is nested too deeply.']);
        }
        if (is_string($value) && strlen($value) > 100_000) {
            respond(422, ['error' => 'A text field exceeds the 100 KB limit.']);
        }
        if (is_array($value)) {
            foreach ($value as $child) {
                $walkStrings($child, $depth + 1);
            }
        }
    };
    $walkStrings($content);
}

set_exception_handler(static function (Throwable $exception): void {
    error_log('Backoffice API error: ' . $exception->getMessage());
    respond(500, ['error' => 'The backoffice could not complete the request. Check server configuration and logs.']);
});
