<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\ApiException;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\User;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Collection;

/**
 * Бизнес-логика досок и колонок. Все методы работают только с досками
 * текущего пользователя: чужая доска для него «не существует» (404, а не 403),
 * чтобы по ответу нельзя было перебором узнать, какие id заняты.
 *
 * Инвариант позиций колонок: на каждой доске позиции — 0, 1, 2, ... без дыр
 * и повторов. Его поддерживают create / delete / move, всё внутри транзакции
 * с блокировкой строки доски (SELECT ... FOR UPDATE), чтобы два параллельных
 * запроса не выдали двум колонкам одну позицию.
 */
final class BoardService
{
    public const DEFAULT_COLUMNS = ['Бэклог', 'В процессе', 'Сделано'];

    /** @return Collection<int, Board> */
    public function boards(User $user): Collection
    {
        return Board::where('owner_id', $user->id)
            ->withCount('columns')
            ->orderBy('id')
            ->get();
    }

    public function board(User $user, int $boardId): Board
    {
        $board = Board::where('owner_id', $user->id)->find($boardId);
        if ($board === null) {
            throw ApiException::notFound('Доска');
        }

        return $board;
    }

    /** Первая доска пользователя; если досок нет — создаёт стартовую. */
    public function firstOrCreateBoard(User $user): Board
    {
        return Board::where('owner_id', $user->id)->orderBy('id')->first()
            ?? $this->createBoard($user, 'Моя доска', null);
    }

    /** Новая доска сразу получает три стандартные колонки — на пустую нельзя добавить карточку. */
    public function createBoard(User $user, string $title, ?string $description): Board
    {
        return Capsule::connection()->transaction(function () use ($user, $title, $description): Board {
            $board = Board::create([
                'title'       => $title,
                'description' => $description,
                'owner_id'    => $user->id,
            ]);

            foreach (self::DEFAULT_COLUMNS as $position => $columnTitle) {
                BoardColumn::create([
                    'board_id' => $board->id,
                    'title'    => $columnTitle,
                    'position' => $position,
                ]);
            }

            return $board->loadCount('columns');
        });
    }

    public function editBoard(User $user, int $boardId, string $title, ?string $description): Board
    {
        $board = $this->board($user, $boardId);
        $board->title = $title;
        $board->description = $description;
        $board->save();

        return $board->loadCount('columns');
    }

    /** Колонки и карточки удаляются каскадно (ON DELETE CASCADE в миграциях). */
    public function deleteBoard(User $user, int $boardId): void
    {
        $this->board($user, $boardId)->delete();
    }

    /** @return Collection<int, BoardColumn> */
    public function columns(User $user, int $boardId): Collection
    {
        $board = $this->board($user, $boardId);

        return BoardColumn::where('board_id', $board->id)
            ->withCount('cards')
            ->orderBy('position')
            ->get();
    }

    public function column(User $user, int $boardId, int $columnId): BoardColumn
    {
        $board = $this->board($user, $boardId);
        $column = BoardColumn::where('board_id', $board->id)->find($columnId);
        if ($column === null) {
            throw ApiException::notFound('Колонка');
        }

        return $column;
    }

    /** Новая колонка встаёт в конец доски. */
    public function createColumn(User $user, int $boardId, string $title): BoardColumn
    {
        return Capsule::connection()->transaction(function () use ($user, $boardId, $title): BoardColumn {
            $board = $this->lockBoard($user, $boardId);
            $position = (int) BoardColumn::where('board_id', $board->id)->count();

            return BoardColumn::create([
                'board_id' => $board->id,
                'title'    => $title,
                'position' => $position,
            ])->loadCount('cards');
        });
    }

    public function editColumn(User $user, int $boardId, int $columnId, string $title): BoardColumn
    {
        $column = $this->column($user, $boardId, $columnId);
        $column->title = $title;
        $column->save();

        return $column->loadCount('cards');
    }

    /** После удаления позиции колонок правее сдвигаются на одну влево — без дыр. */
    public function deleteColumn(User $user, int $boardId, int $columnId): void
    {
        Capsule::connection()->transaction(function () use ($user, $boardId, $columnId): void {
            $board = $this->lockBoard($user, $boardId);
            $column = $this->column($user, $board->id, $columnId);
            $position = (int) $column->position;

            $column->delete();
            BoardColumn::where('board_id', $board->id)
                ->where('position', '>', $position)
                ->decrement('position');
        });
    }

    /**
     * Сдвиг колонки на одну позицию: меняется местами с соседней слева или справа.
     * Крайнюю колонку дальше края не сдвинуть — 409.
     *
     * @return Collection<int, BoardColumn> новый порядок всех колонок доски
     */
    public function moveColumn(User $user, int $boardId, int $columnId, string $direction): Collection
    {
        Capsule::connection()->transaction(function () use ($user, $boardId, $columnId, $direction): void {
            $board = $this->lockBoard($user, $boardId);
            $column = $this->column($user, $board->id, $columnId);
            $targetPosition = (int) $column->position + ($direction === 'left' ? -1 : 1);

            $neighbour = BoardColumn::where('board_id', $board->id)
                ->where('position', $targetPosition)
                ->first();
            if ($neighbour === null) {
                throw ApiException::conflict(
                    $direction === 'left' ? 'Колонка уже первая.' : 'Колонка уже последняя.'
                );
            }

            $neighbour->position = $column->position;
            $neighbour->save();
            $column->position = $targetPosition;
            $column->save();
        });

        return $this->columns($user, $boardId);
    }

    private function lockBoard(User $user, int $boardId): Board
    {
        $board = Board::where('owner_id', $user->id)->lockForUpdate()->find($boardId);
        if ($board === null) {
            throw ApiException::notFound('Доска');
        }

        return $board;
    }
}
