<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Controllers\Api\BoardApiController;
use App\Controllers\Api\ColumnApiController;
use App\Controllers\BoardController;
use App\Controllers\FrontendController;
use App\Database;
use App\Log;
use App\Routing\Router;
use App\Session\DatabaseSessionHandler;

ob_start();
$rawRequestBody = file_get_contents('php://input') ?: '';

// Пароли не должны попадать в логи (а через них — в Graylog и OpenSearch)
$redact = static function (array $data): array {
    foreach (['password', 'password_confirmation'] as $secret) {
        if (array_key_exists($secret, $data)) {
            $data[$secret] = '***';
        }
    }
    return $data;
};

register_shutdown_function(function () use ($rawRequestBody, $redact): void {
    $responseBody = '';
    if (ob_get_level() > 0) {
        $responseBody = (string) ob_get_contents();
        ob_end_flush();
    }

    Log::info('HTTP request handled', [
        'method'        => $_SERVER['REQUEST_METHOD'] ?? 'GET',
        'uri'           => $_SERVER['REQUEST_URI'] ?? '/',
        'query'         => $_GET,
        'post'          => $redact($_POST),
        'request_body'  => str_contains($rawRequestBody, 'password') ? '[redacted]' : $rawRequestBody,
        'status_code'   => http_response_code(),
        'response_body' => $responseBody,
    ]);
});

Database::boot();
session_set_save_handler(new DatabaseSessionHandler(3600), true);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$router = new Router();
$router
    ->get('/', [BoardController::class, 'index'])
    ->post('/cards/create', [BoardController::class, 'createCard'])
    ->post('/cards/move', [BoardController::class, 'moveCard'])
    ->post('/cards/delete', [BoardController::class, 'deleteCard'])
    // JSON API досок и колонок (все методы требуют авторизации)
    ->get('/api/boards', [BoardApiController::class, 'index'])
    ->post('/api/boards/create', [BoardApiController::class, 'create'])
    ->post('/api/boards/edit', [BoardApiController::class, 'edit'])
    ->post('/api/boards/delete', [BoardApiController::class, 'delete'])
    ->get('/api/boards/columns', [ColumnApiController::class, 'index'])
    ->post('/api/columns/create', [ColumnApiController::class, 'create'])
    ->post('/api/columns/edit', [ColumnApiController::class, 'edit'])
    ->post('/api/columns/delete', [ColumnApiController::class, 'delete'])
    ->post('/api/columns/move', [ColumnApiController::class, 'move'])
    ->get('/login', [FrontendController::class, 'showLogin'])
    ->post('/login', [FrontendController::class, 'login'])
    ->get('/register', [FrontendController::class, 'showRegister'])
    ->post('/register', [FrontendController::class, 'register'])
    ->post('/logout', [FrontendController::class, 'logout'])
    ->get('/logout', [FrontendController::class, 'logout']);

$router->dispatch(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $_SERVER['REQUEST_URI'] ?? '/'
);
