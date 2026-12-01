# KanbanSlowDbQueries

**Что значит.** 95-й перцентиль времени SQL-операций Eloquent (измеренного из PHP)
для одного типа операции (`select`/`insert`/`update`/`delete`) выше 500 мс уже 2 минуты.

**Как проверить.**
- Дашборд «Обзор сервиса» → «SQL-операции Eloquent: p95 по типу» и рядом
  «Среднее время запроса, топ-5 (pg_stat_statements)» — какой именно SQL медленный.
- Пул соединений и блокировки: панель «Соединения по состоянию» (много `active`/`idle in transaction`?).
- Если поднят Graylog: `tag:*postgres* AND duration` — slow-log PostgreSQL.

**Что делать.**
- Медленный `select` при большом числе карточек — не хватает индекса
  (`cards.column_id`), N+1 в шаблоне — проверить `with('cards')`.
- Медленные `update`/`delete` — блокировки: найти долгие транзакции
  `SELECT pid, now()-xact_start, query FROM pg_stat_activity WHERE state <> 'idle';`.
- Общая деградация всех операций — нагрузка на БД/диск, смотреть `PostgresTooManyConnections`.

**Починили, когда** p95 опустился ниже 500 мс и алерт в RESOLVED.
