"""R4-CLASSDIARY-03: smoke HTTP da guarda de acesso do ClassesController.

Confere, por perfil, que as actions do ClassesController exigem os papéis corretos.
Visitante -> 302 para o login; perfis fora da matriz -> 403; perfis autorizados -> passam da guarda.

NAO executa actions com efeito (saveFrequency, saveClassContents, etc).

Rode contra um ambiente de desenvolvimento semeado com `seedtestusers` (docs/seed_usuarios_teste.md).

Uso:
    TAG_BASE_URL=http://127.0.0.1:8095 TAG_TEST_PASSWORD='<senha dos usuarios teste_*>' python tests/acceptance/R4Classdiary03AccessSmoke.py
"""
import http.cookiejar
import os
import re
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

# Matriz de acesso (action -> nivel minimo: 0=nobody, 1=instructor/reader, 2=coordinator/manager, 3=admin, 4=superuser)
# frequency, classContents, getFrequency: SUPERUSER, ADMIN, MANAGER, INSTRUCTOR, READER
# validateClassContents: SUPERUSER, COORDINATOR
# getClassContents, getMonthsAndDisciplines, getDisciplines: todos
# saveFrequency, saveFrequencies, saveJustification, saveJustifications, saveClassContents: SUPERUSER, ADMIN, MANAGER, INSTRUCTOR
LEVEL = {"instructor": 1, "reader": 1, "coordinator": 2, "manager": 2, "admin": 3, "superuser": 4}

# Actions de leitura (GET) - todas as paginas e GETs de dados
READ_ACTIONS = {
    "classContents": 1,       # instructor+
    "frequency": 1,           # instructor+
    "validateClassContents": 2,  # coordinator+
}

# Actions GET de dados (leitura via POST mas sem efeito)
DATA_ACTIONS = {
    "getClassContents": 1,
    "getMonthsAndDisciplines": 1,
    "getDisciplines": 1,
    "getFrequency": 1,
}

ROLES = [
    ("teste_instructor", 1),
    ("teste_reader", 1),
    ("teste_coordinator", 2),
    ("teste_manager", 2),
    ("teste_admin", 3),
    ("teste_superuser", 4),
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
        content = response.read().decode("utf-8", errors="replace")
        return response.status, response.headers.get("Location", ""), content
    except urllib.error.HTTPError as error:
        content = error.read().decode("utf-8", errors="replace")
        return error.code, error.headers.get("Location", ""), content


def extract_csrf_token(html):
    match = re.search(r'name="YII_CSRF_TOKEN"\s+value="([^"]*)"', html)
    if match:
        return match.group(1)
    match = re.search(r'value="([^"]*)"\s+name="YII_CSRF_TOKEN"', html)
    if match:
        return match.group(1)
    return None


def login(username):
    opener = session()
    status, _, content = request(opener, "/?r=site/login")
    csrf_token = extract_csrf_token(content)
    post_data = {
        "LoginForm[username]": username,
        "LoginForm[password]": PASSWORD,
        "LoginForm[year]": str(date.today().year),
    }
    if csrf_token:
        post_data["YII_CSRF_TOKEN"] = csrf_token
    status, _, _ = request(opener, "/?r=site/login", post_data)
    return opener if status == 302 else None


failures = 0


def check(label, ok, detail):
    global failures
    failures += 0 if ok else 1
    print("%-5s %-62s %s" % ("OK" if ok else "FALHA", label, detail))


# Visitante: todas as actions devem redirecionar para login
for action in list(READ_ACTIONS.keys()) + list(DATA_ACTIONS.keys()):
    status, location, _ = request(session(), "/?r=classdiary/classes/" + action)
    check("visitante %s -> login" % action, status == 302 and "login" in location.lower(), "%s %s" % (status, location[:50]))

# Perfis autenticados - actions de pagina (GET)
for username, rank in ROLES:
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for action, min_level in READ_ACTIONS.items():
        if rank >= min_level:
            status, _, _ = request(opener, "/?r=classdiary/classes/" + action)
            check("%s %s passa da guarda" % (username, action), status not in (302, 403), "status %s" % status)
        else:
            status, _, _ = request(opener, "/?r=classdiary/classes/" + action)
            check("%s %s nega" % (username, action), status == 403, "status %s" % status)

print("\n%s: %d falha(s)" % ("REPROVADO" if failures else "APROVADO", failures))
sys.exit(1 if failures else 0)
