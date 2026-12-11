"""R4-CLASSROOM-01: smoke HTTP da guarda de acesso do modulo classroom (DefaultController).

Mapa de papeis decidido (card R4-CLASSROOM-01):
    LEITURA = SUPERUSER, ADMIN, MANAGER, COORDINATOR, READER
    ESCRITA = SUPERUSER, ADMIN, MANAGER, COORDINATOR
As actions `view` e `admin` foram removidas (16 actions) e nao entram na matriz.

Confere: visitante -> 302 para o login; perfil sem papel de leitura -> 403; perfil com papel -> passa da guarda
(status diferente de 302 e 403); id malicioso em `update` -> 400 (e o SLEEP nao roda: < 3 s); turma de outra
escola -> 404; id inexistente -> 404.

SEGURANCA: so GET e POST de corpo minimo. NUNCA chama actions de gravacao (create, update com POST, delete, lotes,
updateDailyOrder, changeEnrollments) com perfil autorizado. As actions de gravacao so recebem visitante e perfil sem
papel (que a guarda barra antes de executar), e `update`/`delete` so por GET com id invalido/inexistente/de outra
escola (a action responde 400/404 antes de gravar). Rode contra ambiente de desenvolvimento semeado com
`seedtestusers` (docs/seed_usuarios_teste.md).

Uso:
    TAG_BASE_URL=http://127.0.0.1:8095 TAG_TEST_PASSWORD='<senha dos usuarios teste_*>' \\
    TAG_CLASSROOM_ID=<turma da escola de teste_manager> \\
    TAG_OTHER_SCHOOL_CLASSROOM_ID=<turma de OUTRA escola> \\
    python tests/acceptance/R4ClassroomAccessSmoke.py
Variaveis opcionais: TAG_HOST_HEADER (padrao localhost; o tenant sai do host).
TAG_CLASSROOM_ID e TAG_OTHER_SCHOOL_CLASSROOM_ID: sem elas os casos que dependem de turma real saem como PULADO
(o seed E2E, tests/e2e/seed/ids.json, so tem a escola 29999901 e a turma 9001; para "outra escola" crie uma segunda
escola com uma turma, ou use `seedtestusers --school=<INEP>` para prender o manager a uma escola que nao seja a da turma).
"""
import http.cookiejar
import os
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from datetime import date

BASE = os.environ.get("TAG_BASE_URL", "").rstrip("/")
PASSWORD = os.environ.get("TAG_TEST_PASSWORD", "")
HOST = os.environ.get("TAG_HOST_HEADER", "localhost")
CLASSROOM = os.environ.get("TAG_CLASSROOM_ID", "")
OTHER_CLASSROOM = os.environ.get("TAG_OTHER_SCHOOL_CLASSROOM_ID", "")
if not BASE or not PASSWORD:
    sys.exit("Defina TAG_BASE_URL e TAG_TEST_PASSWORD.")

READ, WRITE = "read", "write"
# nome na URL -> grupo (as 7 actions de leitura; POST so para as que leem do corpo)
READ_ACTIONS = {
    "index": None,
    "getGradesRulesClassroom": {"classroom_id": ""},  # turma nova: vazio e valido
    "getAssistanceType": {},
    "updateAssistanceTypeDependencies": {},
    "updateComplementaryActivity": {},
    "updateTime": {},
    "updateDisciplinesAndCalendars": {"id": "0"},  # id inexistente: nao grava
}
# Gravacao: so visitante e perfil sem papel (a guarda barra antes de executar). Nada com perfil autorizado.
WRITE_ACTIONS = [
    "create",
    "update&id=1",
    "delete&id=1",
    "batchupdate&id=1",
    "batchUpdateTotal&id=1",
    "batchUpdateTransport&id=1",
    "batchupdatEnrollment&id=1",
    "updateDailyOrder",
    "changeEnrollments",
]
REMOVED = ["view&id=1", "admin"]  # view/admin removidas: nenhum perfil as alcanca (404)

# (usuario, le, escreve)
ROLES = [
    ("teste_superuser", True, True),
    ("teste_admin", True, True),
    ("teste_manager", True, True),
    ("teste_coordinator", True, True),
    ("teste_reader", True, False),
    ("teste_instructor", False, False),
    ("teste_guardian", False, False),
    ("teste_nutritionist", False, False),
    ("teste_foodserviceworker", False, False),
]


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def session():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())


def request(opener, path, data=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = opener.open(urllib.request.Request(BASE + path, data=body, headers={"Host": HOST}), timeout=120)
        return response.status, response.headers.get("Location", "")
    except urllib.error.HTTPError as error:
        return error.code, error.headers.get("Location", "")


def login(username):
    opener = session()
    request(opener, "/?r=site/login")
    status, _ = request(opener, "/?r=site/login", {"LoginForm[username]": username, "LoginForm[password]": PASSWORD, "LoginForm[year]": str(date.today().year)})
    return opener if status == 302 else None


def url(action):
    return "/?r=classroom/default/" + action


failures = 0


def check(label, ok, detail):
    global failures
    failures += 0 if ok else 1
    print("%-5s %-70s %s" % ("OK" if ok else "FALHA", label, detail))


def skip(label, reason):
    print("%-5s %-70s %s" % ("PULADO", label, reason))


# 1. visitante: 302 para o login em TODAS as actions
for action in list(READ_ACTIONS) + WRITE_ACTIONS:
    status, location = request(session(), url(action), {} if READ_ACTIONS.get(action) is not None else None)
    check("visitante %s -> login" % action, status == 302 and "login" in location.lower(), "%s %s" % (status, location[:50]))

# 2. matriz perfil x as 7 actions de leitura (+ negacao das de gravacao para quem nao escreve)
for username, can_read, can_write in ROLES:
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for action, body in READ_ACTIONS.items():
        status, _ = request(opener, url(action), body)
        if can_read:
            check("%s %s passa da guarda" % (username, action), status not in (302, 403), "status %s" % status)
        else:
            check("%s %s nega" % (username, action), status == 403, "status %s" % status)
    if not can_write:
        for action in WRITE_ACTIONS:
            status, _ = request(opener, url(action), {} if action in ("updateDailyOrder", "changeEnrollments") else None)
            check("%s %s nega (escrita)" % (username, action), status == 403, "status %s" % status)

# 3. view e admin removidas: 404 para quem tem papel (admin/superuser) e para visitante nao se aplica (302 acima nao as cobre)
for username in ("teste_superuser", "teste_manager"):
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for action in REMOVED:
        status, _ = request(opener, url(action))
        check("%s %s removida -> 404" % (username, action), status in (403, 404), "status %s" % status)

# 4. update: id malicioso, inexistente e turma de outra escola (so GET; nada e gravado)
manager = login("teste_manager")
if manager is None:
    check("login de teste_manager", False, "falhou (rode seedtestusers?)")
else:
    status, _ = request(manager, url("update&id=999999999"))
    check("manager update id inexistente -> 404", status == 404, "status %s" % status)

    if CLASSROOM:
        for label, ident in (("OR 1=1", CLASSROOM + " OR 1=1"), ("AND SLEEP(3)", CLASSROOM + " AND SLEEP(3)")):
            started = time.time()
            status, _ = request(manager, "/?r=classroom/default/update&" + urllib.parse.urlencode({"id": ident}))
            elapsed = time.time() - started
            check("manager update id=<turma> %s -> 400" % label, status == 400 and elapsed < 3, "status %s em %.2fs" % (status, elapsed))
    else:
        skip("manager update id malicioso -> 400", "defina TAG_CLASSROOM_ID")

    if OTHER_CLASSROOM:
        status, _ = request(manager, url("update&id=" + OTHER_CLASSROOM))
        check("manager update turma de outra escola -> 404", status == 404, "status %s" % status)
        status, _ = request(manager, url("getGradesRulesClassroom"), {"classroom_id": OTHER_CLASSROOM})
        check("manager getGradesRulesClassroom turma de outra escola -> 404", status == 404, "status %s" % status)
    else:
        skip("manager update turma de outra escola -> 404", "defina TAG_OTHER_SCHOOL_CLASSROOM_ID")

    status, _ = request(manager, url("updateDisciplinesAndCalendars"), {"id": "1 OR 1=1"})
    check("manager updateDisciplinesAndCalendars id nao inteiro -> 400", status == 400, "status %s" % status)

print("\n%s: %d falha(s)" % ("REPROVADO" if failures else "APROVADO", failures))
sys.exit(1 if failures else 0)
