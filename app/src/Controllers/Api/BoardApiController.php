<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Http\Responses\JsonResponse;
use App\Models\Board;
use App\Models\User;

/**
 * API досок.
 *
 *   GET  /api/boards                                  → {boards: [...]}
 *   POST /api/boards/create  title, description?      → {board}       201
 *   POST /api/boards/edit    board_id, title, description? → {board}
 *   POST /api/boards/delete  board_id                 → {}
 */
final class BoardApiController extends ApiController
{
    public function index(): JsonResponse
    {
        return $this->respond('list_boards', fn (User $user): array => [
            'boards' => $this->boards->boards($user)->map(self::serialize(...))->all(),
        ]);
    }

    public function create(): JsonResponse
    {
        return $this->respond('create_board', function (User $user): array {
            $data = $this->validated([
                'title'       => 'required|max:150',
                'description' => 'max:1000',
            ]);
            $board = $this->boards->createBoard($user, (string) $data['title'], self::nullable($data['description'] ?? null));

            return ['board' => self::serialize($board)];
        }, 201);
    }

    public function edit(): JsonResponse
    {
        return $this->respond('edit_board', function (User $user): array {
            $data = $this->validated([
                'board_id'    => 'required|int',
                'title'       => 'required|max:150',
                'description' => 'max:1000',
            ]);
            $board = $this->boards->editBoard(
                $user,
                (int) $data['board_id'],
                (string) $data['title'],
                self::nullable($data['description'] ?? null),
            );

            return ['board' => self::serialize($board)];
        });
    }

    public function delete(): JsonResponse
    {
        return $this->respond('delete_board', function (User $user): array {
            $data = $this->validated(['board_id' => 'required|int']);
            $this->boards->deleteBoard($user, (int) $data['board_id']);

            return [];
        });
    }

    /** @return array<string, mixed> */
    private static function serialize(Board $board): array
    {
        return [
            'id'            => (int) $board->id,
            'title'         => (string) $board->title,
            'description'   => $board->description,
            'columns_count' => (int) ($board->columns_count ?? 0),
            'created_at'    => $board->created_at?->toIso8601String(),
            'updated_at'    => $board->updated_at?->toIso8601String(),
        ];
    }

    private static function nullable(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
