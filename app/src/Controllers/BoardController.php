<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthService;
use App\Http\Responses\AbstractResponse;
use App\Log;
use App\Metrics;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Card;
use App\Models\User;
use App\Services\BoardService;

/**
 * Страница доски и операции с карточками (HTML-формы, ответ — редирект на доску).
 * Доски и колонки фронт меняет через JSON API (Controllers\Api), см. public/assets/board.js.
 * Всё доступно только авторизованному пользователю и только для его собственных досок.
 */
final class BoardController extends AbstractController
{
    private BoardService $boards;

    public function __construct()
    {
        $this->boards = new BoardService();
    }

    public function index(): ?AbstractResponse
    {
        $user = AuthService::user();
        if ($user === null) {
            return $this->redirect('/login');
        }

        // Демонстрация работы кастомной сессии в PostgreSQL
        $_SESSION['page_views'] = ((int) ($_SESSION['page_views'] ?? 0)) + 1;
        $flashMessage = $_SESSION['flash'] ?? null;
        $flashType = $_SESSION['flash_type'] ?? 'info';
        unset($_SESSION['flash'], $_SESSION['flash_type']);

        $dbError = null;
        $board = null;
        $boards = [];
        $columns = [];

        $start = microtime(true);
        try {
            $board = $this->currentBoard($user);
            $boards = $this->boards->boards($user);
            $columns = BoardColumn::with('cards')
                ->where('board_id', $board->id)
                ->orderBy('position')
                ->get();
        } catch (\Throwable $e) {
            Metrics::businessError('load_board', 'db_error');
            $dbError = $e->getMessage();
            Log::error('Failed to load board', ['exception' => $dbError]);
        } finally {
            Metrics::observeDbQuery('select', microtime(true) - $start);
        }

        $this->render('board', [
            'board'        => $board,
            'boards'       => $boards,
            'columns'      => $columns,
            'dbError'      => $dbError,
            'pageViews'    => $_SESSION['page_views'],
            'sessionId'    => session_id(),
            'flashMessage' => $flashMessage,
            'flashType'    => $flashType,
        ]);

        return null;
    }

    public function createCard(): AbstractResponse
    {
        $user = AuthService::user();
        if ($user === null) {
            return $this->redirect('/login');
        }

        $title = trim((string) $this->input('title', ''));
        $description = trim((string) $this->input('description', ''));
        $columnId = (int) $this->input('column_id', 0);

        if ($title === '' || mb_strlen($title) > 200 || $columnId <= 0) {
            Metrics::businessError('create_card', 'validation');
            return $this->back('Укажите название карточки (от 1 до 200 символов).', 'error');
        }

        $start = microtime(true);
        try {
            $column = $this->ownedColumn($user, $columnId);
            if ($column === null) {
                Metrics::businessError('create_card', 'not_found');
                return $this->back('Колонка не найдена.', 'error');
            }

            Card::create([
                'column_id'   => $column->id,
                'title'       => $title,
                'description' => $description !== '' ? $description : null,
                'position'    => (int) $column->cards()->count(),
            ]);

            Metrics::cardCreated();
            Metrics::noteCreated();
            Log::info('Card created', ['column' => $column->title]);

            return $this->back("Карточка «{$title}» добавлена в «{$column->title}».", 'info', (int) $column->board_id);
        } catch (\Throwable $e) {
            Metrics::businessError('create_card', 'db_error');
            Log::error('Failed to create card', ['exception' => $e->getMessage()]);

            return $this->back('Ошибка БД при создании карточки.', 'error');
        } finally {
            Metrics::observeDbQuery('insert', microtime(true) - $start);
        }
    }

    public function moveCard(): AbstractResponse
    {
        $user = AuthService::user();
        if ($user === null) {
            return $this->redirect('/login');
        }

        $cardId = (int) $this->input('card_id', 0);
        $targetColumnId = (int) $this->input('target_column_id', 0);

        $start = microtime(true);
        try {
            $card = $this->ownedCard($user, $cardId);
            $targetColumn = $this->ownedColumn($user, $targetColumnId);

            // Переносить можно только в пределах одной доски
            if ($card === null || $targetColumn === null
                || (int) $card->column->board_id !== (int) $targetColumn->board_id) {
                Metrics::businessError('move_card', 'not_found');
                return $this->back('Карточка или колонка не найдена.', 'error');
            }

            $boardId = (int) $targetColumn->board_id;
            if ((int) $card->column_id === (int) $targetColumn->id) {
                return $this->back("Карточка уже в «{$targetColumn->title}».", 'info', $boardId);
            }

            $card->column_id = $targetColumn->id;
            $card->position = (int) $targetColumn->cards()->count();
            $card->save();

            Metrics::cardMoved((string) $targetColumn->title);

            return $this->back("Карточка перенесена в «{$targetColumn->title}».", 'info', $boardId);
        } catch (\Throwable $e) {
            Metrics::businessError('move_card', 'db_error');
            Log::error('Failed to move card', ['exception' => $e->getMessage()]);

            return $this->back('Ошибка БД при переносе карточки.', 'error');
        } finally {
            Metrics::observeDbQuery('update', microtime(true) - $start);
        }
    }

    public function deleteCard(): AbstractResponse
    {
        $user = AuthService::user();
        if ($user === null) {
            return $this->redirect('/login');
        }

        $cardId = (int) $this->input('card_id', 0);

        $start = microtime(true);
        try {
            $card = $this->ownedCard($user, $cardId);
            if ($card === null) {
                Metrics::businessError('delete_card', 'not_found');
                return $this->back('Карточка не найдена — возможно, её уже удалили.', 'error');
            }

            $title = (string) $card->title;
            $boardId = (int) $card->column->board_id;
            $card->delete();
            Metrics::cardDeleted();

            return $this->back("Карточка «{$title}» удалена.", 'info', $boardId);
        } catch (\Throwable $e) {
            Metrics::businessError('delete_card', 'db_error');
            Log::error('Failed to delete card', ['exception' => $e->getMessage()]);

            return $this->back('Ошибка БД при удалении карточки.', 'error');
        } finally {
            Metrics::observeDbQuery('delete', microtime(true) - $start);
        }
    }

    /** Доска из ?board_id=, если она принадлежит пользователю; иначе его первая доска. */
    private function currentBoard(User $user): Board
    {
        $boardId = (int) $this->query('board_id', 0);
        if ($boardId > 0) {
            $board = Board::where('owner_id', $user->id)->find($boardId);
            if ($board !== null) {
                return $board;
            }
        }

        return $this->boards->firstOrCreateBoard($user);
    }

    private function ownedColumn(User $user, int $columnId): ?BoardColumn
    {
        return BoardColumn::whereHas('board', static fn ($q) => $q->where('owner_id', $user->id))
            ->find($columnId);
    }

    private function ownedCard(User $user, int $cardId): ?Card
    {
        return Card::with('column')
            ->whereHas('column.board', static fn ($q) => $q->where('owner_id', $user->id))
            ->find($cardId);
    }

    /** Flash-сообщение + редирект на доску (PRG: повторный F5 не дублирует POST). */
    private function back(string $message, string $type = 'info', ?int $boardId = null): AbstractResponse
    {
        $_SESSION['flash'] = $message;
        $_SESSION['flash_type'] = $type;

        return $this->redirect($boardId !== null ? "/?board_id={$boardId}" : '/');
    }
}
