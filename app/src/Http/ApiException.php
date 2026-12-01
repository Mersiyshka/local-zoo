<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Ошибка API с HTTP-статусом: 401 (не авторизован), 404 (нет такой доски/колонки
 * или она чужая), 409 (действие невозможно, например сдвиг крайней колонки).
 * ApiController превращает её в JSON-ответ {status: "error", message: ...}.
 */
final class ApiException extends \RuntimeException
{
    public function __construct(
        private readonly int $status,
        string $message,
        private readonly string $reason = 'error',
    ) {
        parent::__construct($message);
    }

    public static function unauthorized(): self
    {
        return new self(401, 'Требуется авторизация.', 'unauthorized');
    }

    public static function notFound(string $what): self
    {
        return new self(404, "{$what} не найдена.", 'not_found');
    }

    public static function conflict(string $message): self
    {
        return new self(409, $message, 'conflict');
    }

    public function status(): int
    {
        return $this->status;
    }

    /** Значение метки reason для kanban_business_errors_total. */
    public function reason(): string
    {
        return $this->reason;
    }
}
