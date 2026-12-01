<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Http\Responses\JsonResponse;
use App\Models\BoardColumn;
use App\Models\User;

/**
 * API колонок доски.
 *
 *   GET  /api/boards/columns  board_id                        → {columns: [...]} по возрастанию position
 *   POST /api/columns/create  board_id, title                 → {column}   201 (встаёт в конец)
 *   POST /api/columns/edit    board_id, column_id, title      → {column}
 *   POST /api/columns/delete  board_id, column_id             → {}         (позиции правее сдвигаются)
 *   POST /api/columns/move    board_id, column_id, direction=left|right
 *                                                             → {columns: [...]} новый порядок
 */
final class ColumnApiController extends ApiController
{
    public function index(): JsonResponse
    {
        return $this->respond('list_columns', function (User $user): array {
            $data = $this->validated(['board_id' => 'required|int']);

            return ['columns' => $this->list($user, (int) $data['board_id'])];
        });
    }

    public function create(): JsonResponse
    {
        return $this->respond('create_column', function (User $user): array {
            $data = $this->validated([
                'board_id' => 'required|int',
                'title'    => 'required|max:120',
            ]);
            $column = $this->boards->createColumn($user, (int) $data['board_id'], (string) $data['title']);

            return ['column' => self::serialize($column)];
        }, 201);
    }

    public function edit(): JsonResponse
    {
        return $this->respond('edit_column', function (User $user): array {
            $data = $this->validated([
                'board_id'  => 'required|int',
                'column_id' => 'required|int',
                'title'     => 'required|max:120',
            ]);
            $column = $this->boards->editColumn(
                $user,
                (int) $data['board_id'],
                (int) $data['column_id'],
                (string) $data['title'],
            );

            return ['column' => self::serialize($column)];
        });
    }

    public function delete(): JsonResponse
    {
        return $this->respond('delete_column', function (User $user): array {
            $data = $this->validated([
                'board_id'  => 'required|int',
                'column_id' => 'required|int',
            ]);
            $this->boards->deleteColumn($user, (int) $data['board_id'], (int) $data['column_id']);

            return [];
        });
    }

    public function move(): JsonResponse
    {
        return $this->respond('move_column', function (User $user): array {
            $data = $this->validated([
                'board_id'  => 'required|int',
                'column_id' => 'required|int',
                'direction' => 'required|in:left,right',
            ]);
            $columns = $this->boards->moveColumn(
                $user,
                (int) $data['board_id'],
                (int) $data['column_id'],
                (string) $data['direction'],
            );

            return ['columns' => $columns->map(self::serialize(...))->all()];
        });
    }

    /** @return list<array<string, mixed>> */
    private function list(User $user, int $boardId): array
    {
        return $this->boards->columns($user, $boardId)->map(self::serialize(...))->all();
    }

    /** @return array<string, mixed> */
    private static function serialize(BoardColumn $column): array
    {
        return [
            'id'          => (int) $column->id,
            'board_id'    => (int) $column->board_id,
            'title'       => (string) $column->title,
            'position'    => (int) $column->position,
            'cards_count' => (int) ($column->cards_count ?? 0),
        ];
    }
}
