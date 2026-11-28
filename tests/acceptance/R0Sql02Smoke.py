"""R0-SQL-02: smoke HTTP de administrator/multiStageClassroomVerify (id da escola na URL).

Compara, na mesma base de DESENVOLVIMENTO e com o mesmo login, a instância A (código antigo) com a B
(código corrigido). Só faz GET (mais o POST do login). Como não há view versionada para esta action,
o `render` pode falhar depois da consulta: o que se mede é o status e a demora.

Variáveis de ambiente (nada de credencial no repositório):
  TAG_PW       senha do usuário (obrigatória)
  TAG_SCHOOL   INEP de uma escola existente (obrigatório)
  TAG_USER     usuário (padrão: teste_superuser, criado por `yiic seedtestusers`)
  TAG_BASE_A   instância antiga     (padrão: http://127.0.0.1:80)
  TAG_BASE_B   instância corrigida  (padrão: http://127.0.0.1:8081)
  TAG_HOST     cabeçalho Host que seleciona o tenant (padrão: localhost, que cai no demo)

Código de saída 1 se a instância B falhar em algum critério do card.
"""
import http.cookiejar
import os
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from datetime import date

PW = os.environ["TAG_PW"]
SCHOOL = os.environ["TAG_SCHOOL"]
USER = os.environ.get("TAG_USER", "teste_superuser")
HOST = os.environ.get("TAG_HOST", "localhost")
TARGETS = {"A": os.environ.get("TAG_BASE_A", "http://127.0.0.1:80"), "B": os.environ.get("TAG_BASE_B", "http://127.0.0.1:8081")}
ROUTE = "administrator/multiStageClassroomVerify"
FAST = 3.0  # "sem demora": mais rápido que o SLEEP(3) do payload


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def call(op, base, query, data=None):
    url = f"{base}/?{urllib.parse.urlencode(query)}"
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    started = time.monotonic()
    try:
        resp = op.open(urllib.request.Request(url, data=body, headers={"Host": HOST}), timeout=90)
        status, text, headers = resp.status, resp.read().decode("utf-8", "replace"), resp.headers
    except urllib.error.HTTPError as err:
        status, text, headers = err.code, err.read().decode("utf-8", "replace"), err.headers
    except (TimeoutError, OSError):
        status, text, headers = 0, "", {}
    return status, text, headers, time.monotonic() - started


def login(base):
    op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())
    call(op, base, {"r": "site/login"})
    for year in (str(date.today().year), "0"):
        status, _, headers, _ = call(op, base, {"r": "site/login"}, {"LoginForm[username]": USER, "LoginForm[password]": PW, "LoginForm[year]": year})
        if status == 302 and "login" not in (headers.get("Location") or ""):
            return op
    raise SystemExit(f"login falhou em {base}")


CASES = [
    ("id valido", SCHOOL),
    ("id OR 1=1", f"{SCHOOL} OR 1=1"),
    ("id) OR (1=1", f"{SCHOOL}) OR (1=1"),
    ("id AND SLEEP(3)", f"{SCHOOL} AND SLEEP(3)"),
    ("abc", "abc"),
]

results = {}
for name, base in TARGETS.items():
    results[name] = {}
    for label, value in CASES:
        # sessão nova por caso, para uma resposta lenta não travar a seguinte (lock de sessão do PHP)
        r = call(login(base), base, {"r": ROUTE, "id": value})
        results[name][label] = {
            "http": r[0],
            "seg": round(r[3], 1),
            "corpo": " ".join(r[1].split())[:70],
            "sql": "SQLSTATE" in r[1] or "CDbCommand" in r[1],  # confere o corpo inteiro, não só o trecho exibido
        }

print(f"{'caso':<18}{'A (antigo)':<24}{'B (corrigido)':<24}")
for label, _ in CASES:
    a, b = results["A"][label], results["B"][label]
    print(f"{label:<18}{'http=%s %ss' % (a['http'], a['seg']):<24}{'http=%s %ss' % (b['http'], b['seg']):<24}")
print("\nCorpo de B para o id valido (esperado: falha so no render, sem erro de SQL):")
print("  ", results["B"]["id valido"]["corpo"])

ok = not results["B"]["id valido"]["sql"]
for label in ("id OR 1=1", "id) OR (1=1", "id AND SLEEP(3)", "abc"):
    r = results["B"][label]
    ok = ok and r["http"] == 400 and r["seg"] < FAST
print("\nRESULTADO:", "aprovado" if ok else "REPROVADO")
sys.exit(0 if ok else 1)
