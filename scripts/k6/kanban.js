// Сценарий 5: «тихие» бизнес-ошибки канбан-доски.
//
// Пользователи работают с доской: создают, переносят и удаляют карточки.
// Все ответы — 302 (редирект на доску), поэтому доля 5xx равна нулю и
// HighErrorRate молчит. Через 1 минуту начинается фаза «сломанной формы»:
// ~10 отправок в минуту с пустым названием (ошибка валидации). Это видно только
// по kanban_business_errors_total — через ~2 минуты срабатывает
// KanbanBusinessErrorsSpike и приходит письмо в Mailpit.
//
// Запуск: make demo-kanban
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE = __ENV.BASE_URL || 'http://nginx';

export const options = {
  scenarios: {
    users: {
      executor: 'constant-vus',
      exec: 'users',
      vus: 3,
      duration: '5m',
    },
    broken_form: {
      executor: 'constant-arrival-rate',
      exec: 'brokenForm',
      rate: 10, timeUnit: '1m', duration: '3m',
      startTime: '1m',
      preAllocatedVUs: 2,
    },
  },
};

function columnIds(body) {
  return [...body.matchAll(/name="column_id" value="(\d+)"/g)].map((m) => m[1]);
}

function cardIds(body) {
  return [...body.matchAll(/name="card_id" value="(\d+)"/g)].map((m) => m[1]);
}

const pick = (arr) => arr[Math.floor(Math.random() * arr.length)];

export function users() {
  const page = http.get(`${BASE}/`);
  check(page, { 'доска открылась': (r) => r.status === 200 });

  const cols = columnIds(page.body);
  if (cols.length === 0) {
    sleep(2);
    return;
  }

  const action = Math.random();
  if (action < 0.5) {
    http.post(`${BASE}/cards/create`, {
      column_id: pick(cols),
      title: `Задача k6 #${__VU}-${__ITER}`,
      description: 'создано нагрузочным сценарием',
    });
  } else {
    const cards = cardIds(page.body);
    if (cards.length > 0) {
      if (action < 0.85) {
        http.post(`${BASE}/cards/move`, { card_id: pick(cards), target_column_id: pick(cols) });
      } else {
        http.post(`${BASE}/cards/delete`, { card_id: pick(cards) });
      }
    }
  }
  sleep(2 + Math.random() * 2);
}

export function brokenForm() {
  // Пустое название — сервер вернёт 302 с flash-ошибкой, а не 4xx/5xx
  http.post(`${BASE}/cards/create`, { column_id: '1', title: '' });
}
