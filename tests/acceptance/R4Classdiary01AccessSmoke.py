"""R4-CLASSDIARY-01: smoke HTTP da guarda de acesso do ClassFaultsController.

Confere, por perfil, que todas as actions do ClassFaultsController exigem superuser ou admin:
visitante -> 302 para o login; instrutor e gerente -> 403; admin e superuser -> passa da guarda.

NAO executa actions com efeito (create POST, update POST, delete): so confere que as negacoes acontecem
e que as actions de leitura/formulario passam da guarda quando o perfil tem permissao.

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

# Todas as actions exigem superuser ou admin (mesmo nivel)
LEVEL = {"admin": 1, "superuser": 2}
ACTIONS = {
    "index": "admin",
    "view&id=1": "admin",
    "create": "admin",
    "update&id=1": "admin",
    "admin": "admin",
    "delete&id=1": "admin",
}
# Actions seguras para executar GET quando o perfil tem permissao
SAFE_WHEN_ALLOWED = {"index", "create", "admin"}
ROLES = [
    ("teste_instructor", 0),
    ("teste_manager", 0),
    ("teste_admin", 1),
    ("teste_superuser", 2),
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
    """Extrai o token CSRF do HTML da pagina de login."""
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
for action in ACTIONS:
    status, location, _ = request(session(), "/?r=classdiary/classFaults/" + action)
    check("visitante %s -> login" % action, status == 302 and "login" in location.lower(), "%s %s" % (status, location[:50]))

# Perfis autenticados
for username, rank in ROLES:
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for action, level in ACTIONS.items():
        if rank >= LEVEL[level]:
            # Perfil tem permissao
            if action not in SAFE_WHEN_ALLOWED:
                continue  # Nao executa actions com efeito
            status, _, _ = request(opener, "/?r=classdiary/classFaults/" + action)
            # view e update com id=1 podem dar 404 se o registro nao existir, mas nao devem dar 302 nem 403
            check("%s %s passa da guarda" % (username, action), status not in (302, 403), "status %s" % status)
        else:
            # Perfil nao tem permissao
            status, _, _ = request(opener, "/?r=classdiary/classFaults/" + action)
            check("%s %s nega (admin/superuser)" % (username, action), status == 403, "status %s" % status)

print("\n%s: %d falha(s)" % ("REPROVADO" if failures else "APROVADO", failures))
sys.exit(1 if failures else 0)
