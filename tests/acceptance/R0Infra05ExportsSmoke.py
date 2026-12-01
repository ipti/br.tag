"""R0-INFRA-05: smoke HTTP dos exports que deixaram de gravar dados de pessoas no disco do app.

Confere, logado como administrador:
  - administrator/export, administrator/exportStudentIdentify, censo/export e censo/exportIdentification respondem
    200 com o arquivo na propria resposta (Content-Disposition: attachment, corpo com o mesmo tamanho do Content-Length);
  - as actions de download de dois passos (administrator/downloadExportFile, censo/downloadExportFile,
    censo/downloadExportFileIdentification) respondem 410, porque o arquivo nao e mais guardado;
  - systemadmin/default/exportMaster e importMaster respondem 404 (removidas);
  - opcional (TAG_APP_CONTAINER): depois dos exports nao sobrou arquivo novo em app/export nem em /tmp do contêiner.

Rode contra um ambiente de desenvolvimento semeado (scripts/e2e-seed.sh, docs/seed_usuarios_teste.md); a escola do
usuario precisa ter dados para o export do Censo passar na validacao.

Uso:
    TAG_BASE_URL=http://127.0.0.1:8095 TAG_TEST_PASSWORD='<senha dos usuarios teste_*>' \
        [TAG_APP_CONTAINER=tag-app] python tests/acceptance/R0Infra05ExportsSmoke.py
Variaveis opcionais: TAG_HOST_HEADER (padrao localhost; o tenant sai do host), TAG_TEST_USER (padrao teste_superuser).
"""
import http.cookiejar
import os
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from datetime import date

BASE = os.environ.get("TAG_BASE_URL", "").rstrip("/")
PASSWORD = os.environ.get("TAG_TEST_PASSWORD", "")
HOST = os.environ.get("TAG_HOST_HEADER", "localhost")
USER = os.environ.get("TAG_TEST_USER", "teste_superuser")
CONTAINER = os.environ.get("TAG_APP_CONTAINER", "")
if not BASE or not PASSWORD:
    sys.exit("Defina TAG_BASE_URL e TAG_TEST_PASSWORD.")


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())


def fetch(path, data=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = opener.open(urllib.request.Request(BASE + path, data=body, headers={"Host": HOST}), timeout=300)
        return response.status, dict(response.headers), response.read()
    except urllib.error.HTTPError as error:
        return error.code, dict(error.headers), error.read()


failures = 0


def check(label, ok, detail):
    global failures
    failures += 0 if ok else 1
    print("%-5s %-66s %s" % ("OK" if ok else "FALHA", label, detail))


def listing():
    """Arquivos de export que ficariam no contêiner (vazio sem TAG_APP_CONTAINER)."""
    if not CONTAINER:
        return None
    cmd = "ls -A /app/app/export 2>/dev/null; ls -A /tmp 2>/dev/null | grep -E 'tag_|\\.TXT|Educacao|inepid' || true"
    return sorted(subprocess.run(["docker", "exec", CONTAINER, "sh", "-c", cmd], capture_output=True, text=True).stdout.split())


fetch("/?r=site/login")
status, _, _ = fetch("/?r=site/login", {"LoginForm[username]": USER, "LoginForm[password]": PASSWORD, "LoginForm[year]": str(date.today().year)})
if status != 302:
    sys.exit("Login de %s falhou (HTTP %s)." % (USER, status))

before = listing()

# Exports com o arquivo na resposta. A escola precisa estar selecionada na sessao (o seed vincula a do usuario).
for path in [
    "/?r=administrator/export",
    "/?r=administrator/exportStudentIdentify",
    "/?r=censo/export&withoutCertificates=0",
    "/?r=censo/exportIdentification&withoutCertificates=0",
]:
    status, headers, body = fetch(path)
    disposition = headers.get("Content-Disposition", "")
    ok = status == 200 and disposition.startswith("attachment") and len(body) == int(headers.get("Content-Length", -1))
    check(path, ok, "HTTP %s, %s, %d bytes" % (status, disposition or "sem Content-Disposition", len(body)))

# Segundo passo antigo: o arquivo nao e mais guardado.
for path in [
    "/?r=administrator/downloadExportFile",
    "/?r=censo/downloadExportFile",
    "/?r=censo/downloadExportFileIdentification",
]:
    status, _, _ = fetch(path)
    check(path, status == 410, "HTTP %s (esperado 410)" % status)

# Removidas a pedido do responsavel (decisao do R0-INFRA-05).
for path in ["/?r=systemadmin/default/exportMaster", "/?r=systemadmin/default/importMaster"]:
    status, _, _ = fetch(path)
    check(path, status == 404, "HTTP %s (esperado 404)" % status)

if before is not None:
    after = listing()
    check("sem arquivo novo em app/export nem em /tmp", after == before, "antes=%s depois=%s" % (before, after))

print("\n%d falha(s)." % failures)
sys.exit(1 if failures else 0)
