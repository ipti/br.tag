"""R0-ADMIN-02: smoke HTTP da guarda de acesso do AdministratorController.

Confere, por perfil, que cada action exige o nivel definido em AdministratorController::ACTION_ACCESS:
visitante -> 302 para o login; perfil sem o nivel -> 403; perfil com o nivel -> passa da guarda (qualquer status que
nao seja 302 nem 403; hoje 500, porque nao ha views de administrator versionadas).

NAO executa actions com efeito (import, export, exportStudentIdentify...) quando o perfil tem permissao:
so confere que as negacoes acontecem. Rode contra um ambiente de desenvolvimento semeado com `seedtestusers`
(docs/seed_usuarios_teste.md).

Uso:
    TAG_BASE_URL=http://127.0.0.1:8095 TAG_TEST_PASSWORD='<senha dos usuarios teste_*>' python tests/acceptance/R0Admin02AccessSmoke.py
Variavel opcional: TAG_HOST_HEADER (padrao localhost; o tenant sai do host).
"""
import http.cookiejar
import os
import sys
import urllib.error
import urllib.parse
import urllib.request
from datetime import date

BASE = os.environ.get("TAG_BASE_URL", "").rstrip("/")
PASSWORD = os.environ.get("TAG_TEST_PASSWORD", "")
HOST = os.environ.get("TAG_HOST_HEADER", "localhost")
if not BASE or not PASSWORD:
    sys.exit("Defina TAG_BASE_URL e TAG_TEST_PASSWORD.")

LEVEL = {"login": 0, "admin": 1, "superuser": 2}
ACTIONS = {  # nome na URL -> nivel esperado
    "index": "login",
    "multiStageClassroomVerify&id=1": "login",
    "saveMultiStage": "login",
    "createUser": "admin",
    "export": "admin",
    "exportStudentIdentify": "admin",
    "downloadExportFile": "admin",
    "import": "superuser",
}
REMOVED = ["syncExport", "syncImport", "updateDB", "ACL", "data", "backup"]  # R0-ADMIN-03: actions legadas removidas (404 para todos)
SAFE_WHEN_ALLOWED = {"index", "multiStageClassroomVerify&id=1", "downloadExportFile"}  # leitura; as demais nao sao executadas
ROLES = [("teste_instructor", 0), ("teste_manager", 0), ("teste_admin", 1), ("teste_superuser", 2)]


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


failures = 0


def check(label, ok, detail):
    global failures
    failures += 0 if ok else 1
    print("%-5s %-62s %s" % ("OK" if ok else "FALHA", label, detail))


for action in ACTIONS:
    status, location = request(session(), "/?r=administrator/" + action)
    check("visitante %s -> login" % action, status == 302 and "login" in location.lower(), "%s %s" % (status, location[:50]))

for action in REMOVED:
    status, _ = request(session(), "/?r=administrator/" + action)
    check("visitante %s removida -> 404" % action, status == 404, "status %s" % status)

for username, rank in ROLES:
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for action, level in ACTIONS.items():
        if rank >= LEVEL[level]:
            if action not in SAFE_WHEN_ALLOWED:
                continue
            status, _ = request(opener, "/?r=administrator/" + action)
            check("%s %s passa da guarda" % (username, action), status not in (302, 403), "status %s" % status)
        else:
            status, _ = request(opener, "/?r=administrator/" + action)
            check("%s %s nega (%s)" % (username, action, level), status == 403, "status %s" % status)

superuser = login("teste_superuser")
if superuser is not None:
    for action in REMOVED:
        status, _ = request(superuser, "/?r=administrator/" + action)
        check("teste_superuser %s removida -> 404" % action, status == 404, "status %s" % status)

print("\n%s: %d falha(s)" % ("REPROVADO" if failures else "APROVADO", failures))
sys.exit(1 if failures else 0)
