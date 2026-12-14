"""R4-CLASSDIARY-01 / R4-CLASSDIARY-26: smoke HTTP do CRUD ClassFaults removido.

O ClassFaultsController e as views/classFaults/** foram removidos no R4-CLASSDIARY-26
(decisao 4 do epico, aprovada por Igor Goncalves em 2026-12-14). Este smoke confirma
que todas as rotas classdiary/classFaults/* respondem 404 para visitante e autenticados.

Rode contra um ambiente de desenvolvimento semeado com `seedtestusers` (docs/seed_usuarios_teste.md).

Uso:
    TAG_BASE_URL=http://127.0.0.1:8095 TAG_TEST_PASSWORD='<senha dos usuarios teste_*>' python tests/acceptance/R4Classdiary01AccessSmoke.py
Variavel opcional: TAG_HOST_HEADER (padrao localhost; o tenant sai do host).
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

# Rotas do CRUD removido: todas devem responder 404.
REMOVED_ROUTES = [
    "index",
    "view&id=1",
    "create",
    "update&id=1",
    "admin",
    "delete&id=1",
]
ROLES = ["teste_instructor", "teste_manager", "teste_admin", "teste_superuser"]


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


# Visitante: rotas removidas -> 404
for route in REMOVED_ROUTES:
    status, _, _ = request(session(), "/?r=classdiary/classFaults/" + route)
    check("visitante classFaults/%s -> 404" % route, status == 404, "status %s" % status)

# Autenticados: rotas removidas -> 404
for username in ROLES:
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for route in REMOVED_ROUTES:
        status, _, _ = request(opener, "/?r=classdiary/classFaults/" + route)
        check("%s classFaults/%s -> 404" % (username, route), status == 404, "status %s" % status)

print("\n%s: %d falha(s)" % ("REPROVADO" if failures else "APROVADO", failures))
sys.exit(1 if failures else 0)
