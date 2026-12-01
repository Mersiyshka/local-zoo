# KanbanDbWriteErrors

**Что значит.** За последние 5 минут хотя бы одна операция с карточками (создание,
перенос, удаление, загрузка доски) упала с исключением БД (`reason="db_error"`).
Это не ошибка пользователя — данные не сохранились. Severity: critical.

**Как проверить.**
- `make ps` — жив ли контейнер postgres; горит ли одновременно `PostgresDown`.
- `docker compose logs php | grep "Failed to"` — текст исключения (constraint, timeout, connection refused).
- В Prometheus: `sum by (operation) (increase(kanban_business_errors_total{reason="db_error"}[5m]))`.

**Что делать.**
- БД недоступна — работать по [PostgresDown](PostgresDown.md).
- Ошибки схемы (`relation ... does not exist`, `column ... does not exist`) — не применены
  миграции: `docker compose exec php php migrate.php`.
- Нарушение ограничений (foreign key) — карточку переносят в удалённую колонку; проверить данные.

**Починили, когда** новых `db_error` нет 5 минут — алерт гаснет сам.

**Воспроизвести.** `docker compose stop postgres`, обновить доску (http://127.0.0.1:8080/),
`docker compose start postgres`.
