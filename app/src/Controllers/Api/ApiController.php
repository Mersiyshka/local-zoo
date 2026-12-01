<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Auth\AuthService;
use App\Controllers\AbstractController;
use App\Http\ApiException;
use App\Http\Responses\JsonResponse;
use App\Http\Validation\ValidationException;
use App\Http\Validation\Validator;
use App\Log;
use App\Metrics;
use App\Models\User;
use App\Services\BoardService;

/**
 * Общая обвязка JSON API:
 *  - параметры берутся из query string, form-data или JSON-тела — что прислали;
 *  - все методы требуют авторизации (сессия после /login) — иначе 401;
 *  - ошибки превращаются в единый формат {status: "error", message, errors?}:
 *      401 — не авторизован, 404 — нет доски/колонки (или чужая),
 *      409 — действие невозможно, 422 — ошибка валидации, 500 — сбой;
 *  - каждая неудача считается в kanban_business_errors_total{operation, reason}.
 */
abstract class ApiController extends AbstractController
{
    protected BoardService $boards;

    public function __construct()
    {
        $this->boards = new BoardService();
    }

    /**
     * @param callable(User): array<string, mixed> $action возвращает полезную нагрузку ответа
     */
    protected function respond(string $operation, callable $action, int $successStatus = 200): JsonResponse
    {
        try {
            $user = AuthService::user();
            if ($user === null) {
                throw ApiException::unauthorized();
            }

            return $this->json(['status' => 'ok'] + $action($user), $successStatus);
        } catch (ValidationException $e) {
            Metrics::businessError($operation, 'validation');

            return $this->json([
                'status'  => 'error',
                'message' => 'Ошибка валидации.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (ApiException $e) {
            Metrics::businessError($operation, $e->reason());

            return $this->json(['status' => 'error', 'message' => $e->getMessage()], $e->status());
        } catch (\Throwable $e) {
            Metrics::businessError($operation, 'db_error');
            Log::error('API request failed', ['operation' => $operation, 'exception' => $e->getMessage()]);

            return $this->json(['status' => 'error', 'message' => 'Внутренняя ошибка сервера.'], 500);
        }
    }

    /**
     * Валидация параметров запроса.
     *
     * @param array<string, string> $rules
     * @return array<string, mixed>
     */
    protected function validated(array $rules): array
    {
        return Validator::validate($this->params(), $rules);
    }

    /** @return array<string, mixed> */
    private function params(): array
    {
        $json = json_decode(file_get_contents('php://input') ?: '', true);

        return array_merge($_GET, $_POST, is_array($json) ? $json : []);
    }
}
