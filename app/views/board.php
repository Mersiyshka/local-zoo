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
        .board { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem; align-items: start; }
        .column { background: var(--col); border-radius: 10px; padding: .8rem; border-top: 4px solid var(--accent); }
        .column:nth-child(2) { border-top-color: #d97706; }
        .column:nth-child(3) { border-top-color: #4f46e5; }
        .column h2 { font-size: .95rem; margin: 0 0 .8rem; display: flex; justify-content: space-between; text-transform: uppercase; letter-spacing: .03em; }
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
            <?php else: ?>
                <a href="/login">Войти</a> · <a href="/register">Регистрация</a>
            <?php endif; ?>
        </div>
    </header>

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
            <?php foreach ($columns as $column): ?>
                <section class="column">
                    <h2>
                        <span><?= $h($column->title) ?></span>
                        <span class="count"><?= $column->cards->count() ?></span>
                    </h2>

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
</body>
</html>
