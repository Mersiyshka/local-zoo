<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Responses\AbstractResponse;
use App\Log;
use App\Metrics;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Card;
use App\Models\User;
use Illuminate\Database\Capsule\Manager as Capsule;

final class BoardController extends AbstractController
{
    private const DEFAULT_COLUMNS = ['Бэклог', 'В процессе', 'Сделано'];

    public function index(): void
    {
        // Демонстрация работы кастомной сессии в PostgreSQL
        $_SESSION['page_views'] = ((int) ($_SESSION['page_views'] ?? 0)) + 1;
        $flashMessage = $_SESSION['flash'] ?? null;
        $flashType = $_SESSION['flash_type'] ?? 'info';
        unset($_SESSION['flash'], $_SESSION['flash_type']);

        $dbError = null;
        $board = null;
        $columns = [];

        $start = microtime(true);
        try {
            $board = $this->ensureDefaultBoard();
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
            'columns'      => $columns,
            'dbError'      => $dbError,
            'pageViews'    => $_SESSION['page_views'],
            'sessionId'    => session_id(),
            'flashMessage' => $flashMessage,
            'flashType'    => $flashType,
        ]);
    }

    public function createCard(): AbstractResponse
    {
        $title = trim((string) $this->input('title', ''));
        $description = trim((string) $this->input('description', ''));
        $columnId = (int) $this->input('column_id', 0);

        if ($title === '' || mb_strlen($title) > 200 || $columnId <= 0) {
            Metrics::businessError('create_card', 'validation');
            return $this->back('Укажите название карточки (от 1 до 200 символов).', 'error');
        }

        $start = microtime(true);
        try {
            $column = BoardColumn::find($columnId);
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

            return $this->back("Карточка «{$title}» добавлена в «{$column->title}».");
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
        $cardId = (int) $this->input('card_id', 0);
        $targetColumnId = (int) $this->input('target_column_id', 0);

        $start = microtime(true);
        try {
            $card = Card::find($cardId);
            $targetColumn = BoardColumn::find($targetColumnId);

            if ($card === null || $targetColumn === null) {
                Metrics::businessError('move_card', 'not_found');
                return $this->back('Карточка или колонка не найдена.', 'error');
            }

            if ((int) $card->column_id === (int) $targetColumn->id) {
                return $this->back("Карточка уже в «{$targetColumn->title}».");
            }

            $card->column_id = $targetColumn->id;
            $card->position = (int) $targetColumn->cards()->count();
            $card->save();

            Metrics::cardMoved((string) $targetColumn->title);

            return $this->back("Карточка перенесена в «{$targetColumn->title}».");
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
        $cardId = (int) $this->input('card_id', 0);

        $start = microtime(true);
        try {
            $card = Card::find($cardId);
            if ($card === null) {
                Metrics::businessError('delete_card', 'not_found');
                return $this->back('Карточка не найдена — возможно, её уже удалили.', 'error');
            }

            $title = (string) $card->title;
            $card->delete();
            Metrics::cardDeleted();

            return $this->back("Карточка «{$title}» удалена.");
        } catch (\Throwable $e) {
            Metrics::businessError('delete_card', 'db_error');
            Log::error('Failed to delete card', ['exception' => $e->getMessage()]);

            return $this->back('Ошибка БД при удалении карточки.', 'error');
        } finally {
            Metrics::observeDbQuery('delete', microtime(true) - $start);
        }
    }

    /** Flash-сообщение + редирект на доску (PRG: повторный F5 не дублирует POST). */
    private function back(string $message, string $type = 'info'): AbstractResponse
    {
        $_SESSION['flash'] = $message;
        $_SESSION['flash_type'] = $type;

        return $this->redirect('/');
    }

    private function ensureDefaultBoard(): Board
    {
        $user = User::firstOrCreate(
            ['email' => 'demo@kanban.local'],
            [
                'name'          => 'Демо-пользователь',
                'password_hash' => password_hash('demo12345', PASSWORD_DEFAULT),
            ]
        );

        $board = Board::firstOrCreate(
            ['title' => 'Канбан-доска TaskFlow'],
            [
                'description' => 'Учебная канбан-доска с мониторингом',
                'owner_id'    => $user->id,
            ]
        );

        if ($board->columns()->count() === 0) {
            Capsule::connection()->transaction(static function () use ($board): void {
                foreach (self::DEFAULT_COLUMNS as $idx => $colTitle) {
                    BoardColumn::create([
                        'board_id' => $board->id,
                        'title'    => $colTitle,
                        'position' => $idx,
                    ]);
                }
            });
        }

        return $board;
    }
}
