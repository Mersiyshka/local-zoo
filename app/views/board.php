<?php
$h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$currentUser = \App\Auth\AuthService::user();
$totalCards = 0;
foreach ($columns as $c) {
    $totalCards += $c->cards->count();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($board?->title ?? 'TaskFlow') ?></title>
    <style>
        :root { --bg: #f6f7fb; --col: #e9ecf3; --card: #fff; --ink: #1f2430; --muted: #6b7280; --accent: #0f766e; --accent-d: #115e59; --danger: #b42318; }
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; max-width: 1100px; margin: 0 auto; padding: 1.5rem 1rem 3rem; color: var(--ink); background: var(--bg); }
        header { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: .5rem; margin-bottom: 1rem; }
        h1 { font-size: 1.45rem; margin: 0; }
        h1 small { font-weight: 400; color: var(--muted); font-size: .9rem; margin-left: .4rem; }
        .auth-bar { font-size: .9rem; }
        .auth-bar button { padding: .2rem .6rem; cursor: pointer; }
        .status-bar { font-size: .8rem; color: var(--muted); margin-bottom: 1rem; }
        .flash { padding: .6rem .9rem; border-radius: 8px; margin-bottom: 1rem; border: 1px solid; }
        .flash.info { background: #ecfdf5; border-color: #a7f3d0; color: #065f46; }
        .flash.error { background: #fef3f2; border-color: #fecdca; color: var(--danger); }
        .ok { color: #047857; font-weight: 600; }
        .fail { color: var(--danger); font-weight: 600; }
        .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; background: #fff; border: 1px solid #e3e6ec; border-radius: 10px; padding: .6rem .8rem; margin-bottom: 1rem; }
        .toolbar label { font-weight: 600; font-size: .9rem; }
        .toolbar select { padding: .35rem .5rem; border-radius: 6px; border: 1px solid #cfd4dc; min-width: 12rem; font: inherit; }
        .toolbar .spacer { flex: 1; }
        .btn { padding: .35rem .7rem; border-radius: 6px; border: 1px solid #cfd4dc; background: #fff; cursor: pointer; font: inherit; font-size: .85rem; }
        .btn:hover { background: #f2f4f7; }
        .btn.primary { background: var(--accent); border-color: var(--accent); color: #fff; font-weight: 600; }
        .btn.primary:hover { background: var(--accent-d); }
        .btn.danger { color: var(--danger); border-color: #fecdca; }
        .btn:disabled { opacity: .35; cursor: default; }
        .board-desc { color: var(--muted); font-size: .9rem; margin: -.4rem 0 1rem; }
        .board { display: flex; gap: 1rem; align-items: flex-start; overflow-x: auto; padding-bottom: .5rem; }
        .column { flex: 0 0 280px; background: var(--col); border-radius: 10px; padding: .8rem; border-top: 4px solid var(--accent); }
        .column:nth-child(3n+2) { border-top-color: #d97706; }
        .column:nth-child(3n+3) { border-top-color: #4f46e5; }
        .column h2 { font-size: .95rem; margin: 0 0 .3rem; display: flex; justify-content: space-between; gap: .4rem; text-transform: uppercase; letter-spacing: .03em; word-break: break-word; }
        .col-controls { display: flex; gap: .25rem; margin-bottom: .7rem; }
        .col-controls .btn { padding: .1rem .45rem; font-size: .8rem; }
        .toast { position: fixed; right: 1rem; bottom: 1rem; max-width: 24rem; padding: .7rem 1rem; border-radius: 8px; background: #b42318; color: #fff; box-shadow: 0 6px 20px rgba(0,0,0,.2); display: none; }
        .toast.show { display: block; }
        .count { background: #fff; border-radius: 999px; padding: 0 .55rem; font-size: .8rem; }
        .card { background: var(--card); border-radius: 8px; padding: .7rem; margin-bottom: .6rem; box-shadow: 0 1px 3px rgba(16,24,40,.08); }
        .card-title { font-weight: 600; margin-bottom: .25rem; word-break: break-word; }
        .card-desc { font-size: .85rem; color: var(--muted); margin-bottom: .4rem; white-space: pre-line; }
        .card-actions { display: flex; gap: .3rem; margin-top: .4rem; }
        .card-actions form { display: flex; gap: .3rem; }
        .card-actions select, .card-actions button { font-size: .78rem; padding: .25rem .4rem; }
        .btn-del { background: none; border: 1px solid #fecdca; color: var(--danger); border-radius: 4px; cursor: pointer; }
        .empty { font-size: .85rem; color: var(--muted); text-align: center; padding: .6rem 0; }
        .add-form { display: flex; flex-direction: column; gap: .4rem; margin-top: .8rem; border-top: 1px dashed #c7ccd6; padding-top: .7rem; }
        .add-form input, .add-form textarea { padding: .45rem; border: 1px solid #cfd4dc; border-radius: 6px; font-family: inherit; }
        .add-form button { padding: .45rem; border: 0; border-radius: 6px; background: var(--accent); color: #fff; cursor: pointer; font-weight: 600; }
        .add-form button:hover { background: var(--accent-d); }
    </style>
</head>
<body>
    <header>
        <h1><?= $h($board?->title ?? 'TaskFlow') ?><small>карточек: <?= (int) $totalCards ?></small></h1>
        <div class="auth-bar">
            <?php if ($currentUser !== null): ?>
                <b><?= $h($currentUser->name) ?></b> (<?= $h($currentUser->email) ?>)
                <form method="post" action="/logout" style="display:inline; margin-left:.5rem;">
                    <button type="submit">Выйти</button>
                </form>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($board !== null): ?>
        <!-- Управление досками и колонками — через JSON API (assets/board.js) -->
        <div class="toolbar" id="toolbar"
             data-board-id="<?= (int) $board->id ?>"
             data-board-title="<?= $h((string) $board->title) ?>"
             data-board-description="<?= $h((string) ($board->description ?? '')) ?>">
            <label for="board-select">Доска:</label>
            <select id="board-select">
                <?php foreach ($boards as $b): ?>
                    <option value="<?= (int) $b->id ?>" <?= (int) $b->id === (int) $board->id ? 'selected' : '' ?>>
                        <?= $h((string) $b->title) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="btn" data-action="board-edit">✎ Изменить</button>
            <button type="button" class="btn danger" data-action="board-delete">Удалить доску</button>
            <span class="spacer"></span>
            <button type="button" class="btn" data-action="column-create">+ Колонка</button>
            <button type="button" class="btn primary" data-action="board-create">+ Новая доска</button>
        </div>
        <?php if (!empty($board->description)): ?>
            <p class="board-desc"><?= $h((string) $board->description) ?></p>
        <?php endif; ?>
    <?php endif; ?>

    <div class="status-bar">
        PHP <?= $h(PHP_VERSION) ?> · БД:
        <span class="<?= $dbError === null ? 'ok' : 'fail' ?>">
            <?= $dbError === null ? 'PostgreSQL подключена' : 'Ошибка: ' . $h($dbError) ?>
        </span>
        · сессия <code><?= $h(substr((string) $sessionId, 0, 12)) ?>…</code>, просмотров: <b><?= (int) $pageViews ?></b>
    </div>

    <?php if (!empty($flashMessage)): ?>
        <div class="flash <?= $flashType === 'error' ? 'error' : 'info' ?>"><?= $h((string) $flashMessage) ?></div>
    <?php endif; ?>

    <?php if ($dbError === null): ?>
        <div class="board">
            <?php if (count($columns) === 0): ?>
                <div class="empty">На доске нет колонок — добавьте первую кнопкой «+ Колонка».</div>
            <?php endif; ?>
            <?php $lastIdx = count($columns) - 1; ?>
            <?php foreach ($columns as $idx => $column): ?>
                <section class="column" data-column-id="<?= (int) $column->id ?>" data-column-title="<?= $h((string) $column->title) ?>">
                    <h2>
                        <span><?= $h($column->title) ?></span>
                        <span class="count"><?= $column->cards->count() ?></span>
                    </h2>
                    <div class="col-controls">
                        <button type="button" class="btn" data-action="column-left" title="Сдвинуть влево" <?= $idx === 0 ? 'disabled' : '' ?>>←</button>
                        <button type="button" class="btn" data-action="column-right" title="Сдвинуть вправо" <?= $idx === $lastIdx ? 'disabled' : '' ?>>→</button>
                        <button type="button" class="btn" data-action="column-edit" title="Переименовать">✎</button>
                        <button type="button" class="btn danger" data-action="column-delete" title="Удалить колонку">✕</button>
                    </div>

                    <?php if ($column->cards->isEmpty()): ?>
                        <div class="empty">Пока пусто</div>
                    <?php endif; ?>

                    <?php foreach ($column->cards as $card): ?>
                        <article class="card">
                            <div class="card-title"><?= $h($card->title) ?></div>
                            <?php if ($card->description): ?>
                                <div class="card-desc"><?= $h($card->description) ?></div>
                            <?php endif; ?>

                            <div class="card-actions">
                                <form method="post" action="/cards/move">
                                    <input type="hidden" name="card_id" value="<?= (int) $card->id ?>">
                                    <select name="target_column_id">
                                        <?php foreach ($columns as $targetCol): ?>
                                            <option value="<?= (int) $targetCol->id ?>" <?= $targetCol->id === $column->id ? 'selected' : '' ?>>
                                                <?= $h($targetCol->title) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit">Перенести</button>
                                </form>
                                <form method="post" action="/cards/delete" onsubmit="return confirm('Удалить карточку?')">
                                    <input type="hidden" name="card_id" value="<?= (int) $card->id ?>">
                                    <button type="submit" class="btn-del" title="Удалить">✕</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>

                    <form class="add-form" method="post" action="/cards/create">
                        <input type="hidden" name="column_id" value="<?= (int) $column->id ?>">
                        <input type="text" name="title" placeholder="Название задачи" maxlength="200">
                        <textarea name="description" rows="2" placeholder="Описание (необязательно)"></textarea>
                        <button type="submit">+ Добавить</button>
                    </form>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="toast" id="toast" role="alert"></div>
    <script src="/assets/board.js" defer></script>
</body>
</html>
