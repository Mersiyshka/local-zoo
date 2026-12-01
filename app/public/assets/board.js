// Фронт для JSON API досок и колонок.
// Все запросы идут с cookie сессии (тот же домен), поэтому авторизация работает
// автоматически. После успешного изменения страница перезагружается, чтобы
// показать новое состояние доски с карточками (их рисует сервер).
(() => {
  'use strict';

  const toolbar = document.getElementById('toolbar');
  if (!toolbar) return;

  const boardId = Number(toolbar.dataset.boardId);
  const toast = document.getElementById('toast');

  function showError(message) {
    toast.textContent = message;
    toast.classList.add('show');
    clearTimeout(showError.timer);
    showError.timer = setTimeout(() => toast.classList.remove('show'), 5000);
  }

  /** Вызов API. Возвращает JSON при успехе, бросает Error с текстом из ответа при ошибке. */
  async function api(method, url, body) {
    const options = { method, headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (body !== undefined) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(body);
    }

    const response = await fetch(url, options);
    if (response.status === 401) {
      window.location.href = '/login';
      throw new Error('Требуется авторизация.');
    }

    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.status !== 'ok') {
      const details = data.errors ? ' ' + Object.values(data.errors).join(' ') : '';
      throw new Error((data.message || `Ошибка ${response.status}`) + details);
    }
    return data;
  }

  const goToBoard = (id) => { window.location.href = `/?board_id=${id}`; };
  const reload = () => goToBoard(boardId);

  /** prompt, который возвращает null при отмене или пустом вводе. */
  function ask(question, defaultValue = '') {
    const value = window.prompt(question, defaultValue);
    if (value === null) return null;
    const trimmed = value.trim();
    return trimmed === '' ? null : trimmed;
  }

  const actions = {
    async 'board-create'() {
      const title = ask('Название новой доски:');
      if (title === null) return;
      const description = window.prompt('Описание (можно оставить пустым):', '') ?? '';
      const { board } = await api('POST', '/api/boards/create', { title, description });
      goToBoard(board.id);
    },

    async 'board-edit'() {
      const title = ask('Название доски:', toolbar.dataset.boardTitle);
      if (title === null) return;
      const description = window.prompt('Описание:', toolbar.dataset.boardDescription);
      if (description === null) return;
      await api('POST', '/api/boards/edit', { board_id: boardId, title, description });
      reload();
    },

    async 'board-delete'() {
      if (!window.confirm(`Удалить доску «${toolbar.dataset.boardTitle}» вместе со всеми колонками и карточками?`)) return;
      await api('POST', '/api/boards/delete', { board_id: boardId });
      window.location.href = '/';
    },

    async 'column-create'() {
      const title = ask('Название новой колонки:');
      if (title === null) return;
      await api('POST', '/api/columns/create', { board_id: boardId, title });
      reload();
    },

    async 'column-edit'(column) {
      const title = ask('Название колонки:', column.dataset.columnTitle);
      if (title === null) return;
      await api('POST', '/api/columns/edit', { board_id: boardId, column_id: Number(column.dataset.columnId), title });
      reload();
    },

    async 'column-delete'(column) {
      if (!window.confirm(`Удалить колонку «${column.dataset.columnTitle}» вместе с её карточками?`)) return;
      await api('POST', '/api/columns/delete', { board_id: boardId, column_id: Number(column.dataset.columnId) });
      reload();
    },

    async 'column-left'(column) {
      await api('POST', '/api/columns/move', { board_id: boardId, column_id: Number(column.dataset.columnId), direction: 'left' });
      reload();
    },

    async 'column-right'(column) {
      await api('POST', '/api/columns/move', { board_id: boardId, column_id: Number(column.dataset.columnId), direction: 'right' });
      reload();
    },
  };

  document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-action]');
    if (!button || !(button.dataset.action in actions)) return;

    button.disabled = true;
    try {
      await actions[button.dataset.action](button.closest('[data-column-id]'));
    } catch (error) {
      showError(error.message);
    } finally {
      button.disabled = false;
    }
  });

  document.getElementById('board-select').addEventListener('change', (event) => goToBoard(event.target.value));
})();
