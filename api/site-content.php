<?php
declare(strict_types=1);
require __DIR__ . '/common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $record = database()->query('SELECT content_json FROM site_content WHERE id = 1')->fetch();
    if (!is_array($record)) {
        respond(200, ['content' => null]);
    }
    try {
        $content = json_decode($record['content_json'], true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        error_log('Stored backoffice content is invalid JSON.');
        respond(500, ['error' => 'Saved site content is invalid. Restore a valid backup or contact the administrator.']);
    }
    respond(200, ['content' => $content]);
}

require_method('PUT');
require_admin();
$payload = request_json();
verify_csrf($payload);
$content = $payload['content'] ?? null;
if (!is_array($content)) {
    respond(400, ['error' => 'A content object is required.']);
}
validate_content($content);
$json = json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$statement = database()->prepare(
    'INSERT INTO site_content (id, content_json) VALUES (1, :content_json)
     ON DUPLICATE KEY UPDATE content_json = VALUES(content_json), updated_at = CURRENT_TIMESTAMP'
);
$statement->execute(['content_json' => $json]);
respond(200, ['saved' => true]);
