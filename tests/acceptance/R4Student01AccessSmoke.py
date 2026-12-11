"""R4-STUDENT-01: smoke HTTP da guarda de acesso do StudentIMCController (student/studentimc/*).

Matriz de papeis aprovada no card R4-STUDENT-01:
    LEITURA = SUPERUSER, ADMIN, MANAGER, READER, NUTRITIONIST, FOOD_SERVICE_WORKER
    ESCRITA = SUPERUSER, ADMIN, MANAGER, NUTRITIONIST, FOOD_SERVICE_WORKER
As actions `view` e `admin` foram removidas (7 actions restantes).

Confere:
1. Visitante (sem cookie): 302 para login em todas as 7 actions; 401 em AJAX (`X-Requested-With`).
2. Perfis sem permissao (`teste_instructor`, `teste_guardian`, `teste_coordinator`): 403 em leitura e escrita.
3. Perfil somente leitura (`teste_reader`): passa da guarda em leitura (!= 302/403) e recebe 403 em escrita.
4. Perfis de escrita (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_nutritionist`, `teste_foodserviceworker`):
   passam da guarda em leitura e em `create`/`update` GET (sem gravar nada).
5. Entradas maliciosas / SQLi (`1 OR 1=1`, `0`, `abc`): 400.
6. Actions removidas (`view`, `admin`): 404.
7. Escopo por escola (opcional via `TAG_OTHER_SCHOOL_STUDENT_ID`): 404 para `teste_manager` e `teste_foodserviceworker`.

Uso:
    TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha>' python tests/acceptance/R4Student01AccessSmoke.py
Variaveis opcionais:
    TAG_HOST_HEADER (padrao localhost)
    TAG_STUDENT_ID (id de aluno da escola de teste_manager; padrao 9001 se ausente, testa guarda com id existente/404)
    TAG_OTHER_SCHOOL_STUDENT_ID (id de aluno de outra escola para validar escopo 404)
"""
import http.cookiejar
import os
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get("TAG_BASE_URL", "").rstrip("/")
PASSWORD = os.environ.get("TAG_TEST_PASSWORD", "")
HOST = os.environ.get("TAG_HOST_HEADER", "localhost")
STUDENT_ID = os.environ.get("TAG_STUDENT_ID", "1")
OTHER_SCHOOL_STUDENT_ID = os.environ.get("TAG_OTHER_SCHOOL_STUDENT_ID", "")

if not BASE or not PASSWORD:
    sys.exit("Defina TAG_BASE_URL e TAG_TEST_PASSWORD.")

READ_ACTIONS = [
    ("studentIndex", "GET"),
    ("renderStudentTable&classroomId=", "GET"),
    (f"index&studentId={STUDENT_ID}", "GET"),
    (f"studentIMCReport&studentId={STUDENT_ID}", "GET"),
]

WRITE_ACTIONS = [
    (f"create&studentId={STUDENT_ID}", "GET"),
    ("update&id=999999", "GET"),
    ("delete&id=999999", "POST"),
]

DENIED_ROLES = ["teste_instructor", "teste_guardian", "teste_coordinator"]
READ_ONLY_ROLES = ["teste_reader"]
WRITE_ROLES = [
    "teste_superuser",
    "teste_admin",
    "teste_manager",
    "teste_nutritionist",
    "teste_foodserviceworker",
]

failures: list[str] = []
passed = 0


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def make_opener() -> urllib.request.OpenerDirector:
    jar = http.cookiejar.CookieJar()
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect())


def request(
    opener: urllib.request.OpenerDirector,
    path: str,
    method: str = "GET",
    data: dict[str, str] | None = None,
    ajax: bool = False,
) -> tuple[int, str]:
    url = f"{BASE}/{path.lstrip('/')}"
    encoded = urllib.parse.urlencode(data).encode() if data is not None else (b"" if method == "POST" else None)
    req = urllib.request.Request(url, data=encoded, method=method)
    req.add_header("Host", HOST)
    if ajax:
        req.add_header("X-Requested-With", "XMLHttpRequest")
    try:
        with opener.open(req, timeout=15) as resp:
            return resp.status, resp.headers.get("Location", "")
    except urllib.error.HTTPError as err:
        return err.code, err.headers.get("Location", "")


def login(username: str) -> urllib.request.OpenerDirector:
    opener = make_opener()
    status, location = request(
        opener,
        "?r=site/login",
        method="POST",
        data={
            "LoginForm[username]": username,
            "LoginForm[password]": PASSWORD,
            "LoginForm[year]": os.environ.get("TAG_TEST_YEAR", "2026"),
        },
    )
    if status != 302 or "site/login" in location.lower():
        raise RuntimeError(f"Falha no login de {username}: status={status}, location={location}")
    return opener


def check(label: str, ok: bool, detail: str = "") -> None:
    global passed
    if ok:
        passed += 1
    else:
        failures.append(f"FALHA: {label}" + (f" ({detail})" if detail else ""))


def main() -> int:
    # 1. Visitante (sem cookie): 302 para login em todas as 7 actions; 401 em AJAX
    anon = make_opener()
    for action, method in READ_ACTIONS + WRITE_ACTIONS:
        st, loc = request(anon, f"?r=student/studentimc/{action}", method=method)
        check(f"visitante {method} {action} -> 302 login", st == 302 and "login" in loc.lower(), f"status={st} loc={loc}")
        st_ajax, _ = request(anon, f"?r=student/studentimc/{action}", method=method, ajax=True)
        check(f"visitante AJAX {method} {action} -> 401", st_ajax == 401, f"status={st_ajax}")

    # 2. Perfis negados -> 403 em todas as actions
    for user in DENIED_ROLES:
        op = login(user)
        for action, method in READ_ACTIONS + WRITE_ACTIONS:
            st, _ = request(op, f"?r=student/studentimc/{action}", method=method)
            check(f"{user} {method} {action} -> 403", st == 403, f"status={st}")

    # 3. Somente leitura (reader): passa da guarda em leitura, 403 em escrita
    for user in READ_ONLY_ROLES:
        op = login(user)
        for action, method in READ_ACTIONS:
            st, _ = request(op, f"?r=student/studentimc/{action}", method=method)
            check(f"{user} {method} {action} -> passa guarda (!=302/403)", st not in (302, 403), f"status={st}")
        for action, method in WRITE_ACTIONS:
            st, _ = request(op, f"?r=student/studentimc/{action}", method=method)
            check(f"{user} {method} {action} -> 403", st == 403, f"status={st}")

    # 4. Perfis com escrita: passam da guarda em leitura e escrita (id inexistente -> 404, nunca 403/302)
    for user in WRITE_ROLES:
        op = login(user)
        for action, method in READ_ACTIONS + WRITE_ACTIONS:
            st, _ = request(op, f"?r=student/studentimc/{action}", method=method)
            check(f"{user} {method} {action} -> passa guarda (!=302/403)", st not in (302, 403), f"status={st}")

    # 5. Entradas maliciosas / SQLi e actions removidas (view/admin -> 404)
    admin_op = login("teste_admin")
    for bad in [
        "index&studentId=1%20OR%201=1",
        "create&studentId=abc",
        "update&id=0",
        "renderStudentTable&classroomId=1%20OR%201=1",
    ]:
        st, _ = request(admin_op, f"?r=student/studentimc/{bad}")
        check(f"admin entrada maliciosa {bad} -> 400", st == 400, f"status={st}")

    for removed in ["view&id=1", "admin"]:
        st, _ = request(admin_op, f"?r=student/studentimc/{removed}")
        check(f"admin action removida {removed} -> 404", st == 404, f"status={st}")

    # 6. Escopo por escola (opcional)
    if OTHER_SCHOOL_STUDENT_ID:
        for user in ["teste_manager", "teste_foodserviceworker"]:
            op = login(user)
            for action in [
                f"index&studentId={OTHER_SCHOOL_STUDENT_ID}",
                f"create&studentId={OTHER_SCHOOL_STUDENT_ID}",
                f"studentIMCReport&studentId={OTHER_SCHOOL_STUDENT_ID}",
            ]:
                st, _ = request(op, f"?r=student/studentimc/{action}")
                check(f"{user} outra escola {action} -> 404", st == 404, f"status={st}")

    print(f"R4Student01AccessSmoke: {passed} checks OK, {len(failures)} falhas.")
    for f in failures:
        print(" -", f)
    if failures:
        print("REPROVADO")
        return 1
    print("APROVADO")
    return 0


if __name__ == "__main__":
    sys.exit(main())
