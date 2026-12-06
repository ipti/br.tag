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

# Matriz de acesso: action -> set de roles permitidos
# frequency, classContents, getFrequency: SUPERUSER, ADMIN, MANAGER, INSTRUCTOR, READER
# validateClassContents: SUPERUSER, COORDINATOR
# getClassContents, getMonthsAndDisciplines, getDisciplines: todos os perfis autenticados
# saveFrequency, saveFrequencies, saveJustification, saveJustifications, saveClassContents: SUPERUSER, ADMIN, MANAGER, INSTRUCTOR
PAGE_ACTIONS = {
    "classContents": {"superuser", "admin", "manager", "instructor", "reader"},
    "frequency": {"superuser", "admin", "manager", "instructor", "reader"},
    "validateClassContents": {"superuser", "coordinator"},
}

DATA_ACTIONS = {
    "getClassContents": {"superuser", "admin", "manager", "coordinator", "instructor", "reader"},
    "getMonthsAndDisciplines": {"superuser", "admin", "manager", "coordinator", "instructor", "reader"},
    "getDisciplines": {"superuser", "admin", "manager", "coordinator", "instructor", "reader"},
    "getFrequency": {"superuser", "admin", "manager", "instructor", "reader"},
}

ROLES = [
    ("teste_instructor", "instructor"),
    ("teste_reader", "reader"),
    ("teste_coordinator", "coordinator"),
    ("teste_manager", "manager"),
    ("teste_admin", "admin"),
    ("teste_superuser", "superuser"),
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
for action in list(PAGE_ACTIONS.keys()) + list(DATA_ACTIONS.keys()):
    status, location, _ = request(session(), "/?r=classdiary/classes/" + action)
    check("visitante %s -> login" % action, status == 302 and "login" in location.lower(), "%s %s" % (status, location[:50]))

# Perfis autenticados - actions de pagina (GET)
for username, role in ROLES:
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for action, allowed_roles in PAGE_ACTIONS.items():
        if role in allowed_roles:
            status, _, _ = request(opener, "/?r=classdiary/classes/" + action)
            check("%s %s passa da guarda" % (username, action), status not in (302, 403), "status %s" % status)
        else:
            status, _, _ = request(opener, "/?r=classdiary/classes/" + action)
            check("%s %s nega" % (username, action), status == 403, "status %s" % status)

# Perfis autenticados - actions de dados (POST com CSRF)
for username, role in ROLES:
    opener = login(username)
    if opener is None:
        continue
    for action, allowed_roles in DATA_ACTIONS.items():
        # POST com dados minimos (classroom=1, month=1, year=2026)
        post_data = {"classroom": "1", "month": "1", "year": "2026"}
        # Obter CSRF token da pagina de login (reutiliza sessao)
        status, _, content = request(opener, "/?r=classdiary/classes/classContents")
        csrf_token = extract_csrf_token(content)
        if csrf_token:
            post_data["YII_CSRF_TOKEN"] = csrf_token
        if role in allowed_roles:
            status, _, _ = request(opener, "/?r=classdiary/classes/" + action, post_data)
            # Pode ser 200, 404 (turma nao existe), mas nao 302 ou 403
            check("%s %s passa da guarda" % (username, action), status not in (302, 403), "status %s" % status)
        else:
            status, _, _ = request(opener, "/?r=classdiary/classes/" + action, post_data)
            check("%s %s nega" % (username, action), status == 403, "status %s" % status)

print("\n%s: %d falha(s)" % ("REPROVADO" if failures else "APROVADO", failures))
sys.exit(1 if failures else 0)
