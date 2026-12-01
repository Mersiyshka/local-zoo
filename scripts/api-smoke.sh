#!/usr/bin/env bash
# Смоук-тест JSON API досок и колонок: прогоняет все методы и основные ошибки.
# Запуск: bash scripts/api-smoke.sh [BASE_URL]   (по умолчанию http://127.0.0.1:8080)
set -u
BASE="${1:-http://127.0.0.1:8080}"
JAR_A=$(mktemp); JAR_B=$(mktemp)
trap 'rm -f "$JAR_A" "$JAR_B"' EXIT
FAIL=0
STAMP=$(date +%s)

# call <jar|-> <METHOD> <path> [json] → печатает "<код> <тело>"
call() {
  local jar=$1 method=$2 path=$3 body=${4:-}
  local args=(-s -o /tmp/api_body.$$ -w '%{http_code}' -X "$method" -H 'Accept: application/json')
  [ "$jar" != "-" ] && args+=(-b "$jar" -c "$jar")
  [ -n "$body" ] && args+=(-H 'Content-Type: application/json' --data "$body")
  local code; code=$(curl "${args[@]}" "$BASE$path")
  echo "$code $(cat /tmp/api_body.$$)"; rm -f /tmp/api_body.$$
}

# expect <ожидаемый код> <описание> <результат call>
expect() {
  local want=$1 what=$2 got=$3
  if [ "${got%% *}" = "$want" ]; then echo "  ok   $want  $what"; else echo "  FAIL $what: ждали $want, получили: $got"; FAIL=1; fi
}

json() { py -I -c "import json,sys; d=json.loads(sys.stdin.read().split(' ',1)[1]); print($1)" 2>/dev/null || python3 -c "import json,sys; d=json.loads(sys.stdin.read().split(' ',1)[1]); print($1)"; }

register() { # jar email
  curl -s -o /dev/null -c "$1" -b "$1" -X POST "$BASE/register" \
    --data-urlencode "name=Тест" --data-urlencode "email=$2" \
    --data-urlencode "password=secret123" --data-urlencode "password_confirmation=secret123"
}

echo "== без авторизации"
expect 401 "GET /api/boards без входа" "$(call - GET /api/boards)"
expect 401 "POST /api/boards/create без входа" "$(call - POST /api/boards/create '{"title":"x"}')"

register "$JAR_A" "api-a-$STAMP@test.local"
register "$JAR_B" "api-b-$STAMP@test.local"

echo "== доски"
r=$(call "$JAR_A" POST /api/boards/create '{"title":"Учёба","description":"ДЗ по бэкенду"}'); expect 201 "создать доску" "$r"
BOARD=$(echo "$r" | json "d['board']['id']")
expect 3 "у новой доски 3 колонки" "$(echo "$r" | json "d['board']['columns_count']") ."
expect 422 "создать доску без названия" "$(call "$JAR_A" POST /api/boards/create '{"title":""}')"
r=$(call "$JAR_A" GET /api/boards); expect 200 "список досок" "$r"
echo "       досок у пользователя: $(echo "$r" | json "len(d['boards'])")"
r=$(call "$JAR_A" POST /api/boards/edit "{\"board_id\":$BOARD,\"title\":\"Учёба (весна)\"}"); expect 200 "переименовать доску" "$r"
echo "       новое название: $(echo "$r" | json "d['board']['title']")"
expect 404 "чужая доска: правка" "$(call "$JAR_B" POST /api/boards/edit "{\"board_id\":$BOARD,\"title\":\"взлом\"}")"
expect 404 "чужая доска: колонки" "$(call "$JAR_B" GET "/api/boards/columns?board_id=$BOARD")"

echo "== колонки"
r=$(call "$JAR_A" GET "/api/boards/columns?board_id=$BOARD"); expect 200 "список колонок" "$r"
FIRST=$(echo "$r" | json "d['columns'][0]['id']"); LAST=$(echo "$r" | json "d['columns'][-1]['id']")
r=$(call "$JAR_A" POST /api/columns/create "{\"board_id\":$BOARD,\"title\":\"Тестирование\"}"); expect 201 "создать колонку" "$r"
NEW=$(echo "$r" | json "d['column']['id']"); echo "       позиция новой колонки: $(echo "$r" | json "d['column']['position']") (ждём 3 — в конец)"
expect 200 "переименовать колонку" "$(call "$JAR_A" POST /api/columns/edit "{\"board_id\":$BOARD,\"column_id\":$NEW,\"title\":\"QA\"}")"
expect 409 "сдвинуть первую колонку влево" "$(call "$JAR_A" POST /api/columns/move "{\"board_id\":$BOARD,\"column_id\":$FIRST,\"direction\":\"left\"}")"
expect 409 "сдвинуть последнюю колонку вправо" "$(call "$JAR_A" POST /api/columns/move "{\"board_id\":$BOARD,\"column_id\":$NEW,\"direction\":\"right\"}")"
expect 422 "неверное направление" "$(call "$JAR_A" POST /api/columns/move "{\"board_id\":$BOARD,\"column_id\":$NEW,\"direction\":\"up\"}")"
r=$(call "$JAR_A" POST /api/columns/move "{\"board_id\":$BOARD,\"column_id\":$NEW,\"direction\":\"left\"}"); expect 200 "сдвинуть QA влево" "$r"
echo "       порядок: $(echo "$r" | json "' | '.join(f\"{c['position']}:{c['title']}\" for c in d['columns'])")"
expect 200 "удалить последнюю колонку («Сделано»)" "$(call "$JAR_A" POST /api/columns/delete "{\"board_id\":$BOARD,\"column_id\":$LAST}")"
r=$(call "$JAR_A" GET "/api/boards/columns?board_id=$BOARD")
echo "       после удаления: $(echo "$r" | json "' | '.join(f\"{c['position']}:{c['title']}\" for c in d['columns'])") (позиции без дыр)"
expect 404 "чужая колонка: удаление" "$(call "$JAR_B" POST /api/columns/delete "{\"board_id\":$BOARD,\"column_id\":$FIRST}")"
expect 404 "удалить колонку повторно" "$(call "$JAR_A" POST /api/columns/delete "{\"board_id\":$BOARD,\"column_id\":$LAST}")"

echo "== удаление доски"
expect 200 "удалить доску" "$(call "$JAR_A" POST /api/boards/delete "{\"board_id\":$BOARD}")"
expect 404 "колонки удалённой доски" "$(call "$JAR_A" GET "/api/boards/columns?board_id=$BOARD")"

[ $FAIL = 0 ] && echo "ВСЁ ОК" || { echo "ЕСТЬ ОШИБКИ"; exit 1; }
