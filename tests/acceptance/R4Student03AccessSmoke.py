"""R4-STUDENT-03: smoke HTTP da guarda de acesso do EnrollmentController (student/enrollment/*).

Matriz de papeis aprovada no card R4-STUDENT-03:
    LEITURA = SUPERUSER, ADMIN, MANAGER, READER
    ESCRITA = SUPERUSER, ADMIN, MANAGER
A action `view` foi removida (7 actions restantes).
A action `delete` exige POST (`postOnly`).

Confere:
1. Visitante (sem cookie): 302 para login em todas as 7 actions; 401 em AJAX (`X-Requested-With`).
2. Perfis sem permissao (`teste_instructor`, `teste_guardian`, `teste_coordinator`, `teste_nutritionist`, `teste_foodserviceworker`):
   403 em leitura e escrita.
3. Perfil somente leitura (`teste_reader`): passa da guarda em leitura (!= 302/403) e recebe 403 em escrita.
4. Perfis de escrita (`teste_superuser`, `teste_admin`, `teste_manager`):
   passam da guarda em leitura e escrita usando `id=0` / `enrollmentId=0` para nao alterar nenhum registro real.
5. `delete` via GET -> 400 (`postOnly`).
6. Entradas invalidas (`update&id=abc`, `delete&id=0`, `checkEnrollmentDelete&enrollmentId=0`, `getModalities` com `Stage=abc`) -> 400.
7. Action removida (`view&id=1`) -> 404.
8. Escopo por escola (opcional via `TAG_OTHER_SCHOOL_ENROLLMENT_ID`): 404 para `teste_manager` em `update`, `delete` e `checkEnrollmentDelete`.

Uso:
    TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha>' python tests/acceptance/R4Student03AccessSmoke.py
Variaveis opcionais:
    TAG_HOST_HEADER (padrao localhost)
    TAG_OTHER_SCHOOL_ENROLLMENT_ID (id de matricula de outra escola para validar escopo 404)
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
OTHER_SCHOOL_ENROLLMENT_ID = os.environ.get("TAG_OTHER_SCHOOL_ENROLLMENT_ID", "")

if not BASE or not PASSWORD:
    sys.exit("Defina TAG_BASE_URL e TAG_TEST_PASSWORD.")

READ_ACTIONS: list[tuple[str, str, dict[str, str] | None]] = [
    ("index", "GET", None),
    ("updateDependencies", "GET", None),
    ("getModalities", "POST", {"Stage": "0"}),
    ("checkEnrollmentDelete&enrollmentId=0", "GET", None),
]

WRITE_ACTIONS: list[tuple[str, str, dict[str, str] | None]] = [
    ("create", "GET", None),
    ("update&id=0", "GET", None),
    ("delete&id=0", "POST", None),
]

DENIED_ROLES = [
    "teste_instructor",
    "teste_guardian",
    "teste_coordinator",
    "teste_nutritionist",
    "teste_foodserviceworker",
]
READ_ONLY_ROLES = ["teste_reader"]
WRITE_ROLES = ["teste_superuser", "teste_admin", "teste_manager"]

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
    for action, method, data in READ_ACTIONS + WRITE_ACTIONS:
        st, loc = request(anon, f"?r=student/enrollment/{action}", method=method, data=data)
        check(f"visitante {method} {action} -> 302 login", st == 302 and "login" in loc.lower(), f"status={st} loc={loc}")
        st_ajax, _ = request(anon, f"?r=student/enrollment/{action}", method=method, data=data, ajax=True)
        check(f"visitante AJAX {method} {action} -> 401", st_ajax == 401, f"status={st_ajax}")

    # 2. Perfis negados -> 403 em todas as actions
    for user in DENIED_ROLES:
        op = login(user)
        for action, method, data in READ_ACTIONS + WRITE_ACTIONS:
            st, _ = request(op, f"?r=student/enrollment/{action}", method=method, data=data)
            check(f"{user} {method} {action} -> 403", st == 403, f"status={st}")

    # 3. Somente leitura (reader): passa da guarda em leitura, 403 em escrita
    for user in READ_ONLY_ROLES:
        op = login(user)
        for action, method, data in READ_ACTIONS:
            st, _ = request(op, f"?r=student/enrollment/{action}", method=method, data=data)
            check(f"{user} {method} {action} -> passa guarda (!=302/403)", st not in (302, 403), f"status={st}")
        for action, method, data in WRITE_ACTIONS:
            st, _ = request(op, f"?r=student/enrollment/{action}", method=method, data=data)
            check(f"{user} {method} {action} -> 403", st == 403, f"status={st}")

    # 4. Perfis com escrita: passam da guarda em leitura e escrita (id=0 -> 400, sem alterar dados)
    for user in WRITE_ROLES:
        op = login(user)
        for action, method, data in READ_ACTIONS + WRITE_ACTIONS:
            st, _ = request(op, f"?r=student/enrollment/{action}", method=method, data=data)
            check(f"{user} {method} {action} -> passa guarda (!=302/403)", st not in (302, 403), f"status={st}")

    # 5. postOnly em delete via GET -> 400
    admin_op = login("teste_admin")
    st, _ = request(admin_op, "?r=student/enrollment/delete&id=0", method="GET")
    check("admin GET delete&id=0 -> 400 (postOnly)", st == 400, f"status={st}")

    # 6. Entradas invalidas -> 400 e action view removida -> 404
    for bad_action, bad_method, bad_data in [
        ("update&id=abc", "GET", None),
        ("delete&id=0", "POST", None),
        ("checkEnrollmentDelete&enrollmentId=0", "GET", None),
        ("getModalities", "POST", {"Stage": "abc"}),
    ]:
        st, _ = request(admin_op, f"?r=student/enrollment/{bad_action}", method=bad_method, data=bad_data)
        check(f"admin entrada invalida {bad_method} {bad_action} -> 400", st == 400, f"status={st}")

    st, _ = request(admin_op, "?r=student/enrollment/view&id=1", method="GET")
    check("admin action removida view&id=1 -> 404", st == 404, f"status={st}")

    # 7. Escopo por escola (opcional)
    if OTHER_SCHOOL_ENROLLMENT_ID:
        manager_op = login("teste_manager")
        for scoped_action, scoped_method in [
            (f"update&id={OTHER_SCHOOL_ENROLLMENT_ID}", "GET"),
            (f"delete&id={OTHER_SCHOOL_ENROLLMENT_ID}", "POST"),
            (f"checkEnrollmentDelete&enrollmentId={OTHER_SCHOOL_ENROLLMENT_ID}", "GET"),
        ]:
            st, _ = request(manager_op, f"?r=student/enrollment/{scoped_action}", method=scoped_method)
            check(f"teste_manager outra escola {scoped_method} {scoped_action} -> 404", st == 404, f"status={st}")

    print(f"R4Student03AccessSmoke: {passed} checks OK, {len(failures)} falhas.")
    for f in failures:
        print(" -", f)
    if failures:
        print("REPROVADO")
        return 1
    print("APROVADO")
    return 0


if __name__ == "__main__":
    sys.exit(main())
