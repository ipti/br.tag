"""R4-STUDENT-02: smoke HTTP da guarda de acesso do StudentController (student/student/*).

Matriz de papeis aprovada no card R4-STUDENT-02:
    LEITURA = SUPERUSER, ADMIN, MANAGER, READER
    ESCRITA = SUPERUSER, ADMIN, MANAGER
A action `view` foi removida (15 actions restantes).
Acoes destrutivas (`delete`, `getGradesAndFrequency`) exigem POST (`postOnly`).

Confere:
1. Visitante (sem cookie): 302 para login em todas as 15 actions; 401 em AJAX (`X-Requested-With`).
2. Perfis sem permissao (`teste_instructor`, `teste_guardian`, `teste_coordinator`, `teste_nutritionist`, `teste_foodserviceworker`):
   403 em leitura e escrita.
3. Perfil somente leitura (`teste_reader`): passa da guarda em leitura (!= 302/403) e recebe 403 em escrita.
4. Perfis de escrita (`teste_superuser`, `teste_admin`, `teste_manager`):
   passam da guarda em leitura e escrita usando `id=0` / `enrollmentId=0` para nao alterar nenhum registro real.
5. `delete` e `getGradesAndFrequency` via GET -> 400 (`postOnly`).
6. SQLi em `getStudentAjax` (`order[0][dir]=asc,(select sleep(1))` e `order[0][column]=999`) -> 200 rapido sem erro SQL.
7. Entradas invalidas (`update&id=abc`, `transfer&id=0`, `delete&id=0`, `getGradesAndFrequency` com `enrollmentId=0`) -> 400.
8. Action removida (`view&id=1`) -> 404.
9. Escopo por escola (opcional via `TAG_OTHER_SCHOOL_STUDENT_ID`): 404 para `teste_manager` em `update`, `transfer` e `delete`.

Uso:
    TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha>' python tests/acceptance/R4Student02AccessSmoke.py
Variaveis opcionais:
    TAG_HOST_HEADER (padrao localhost)
    TAG_OTHER_SCHOOL_STUDENT_ID (id de aluno de outra escola para validar escopo 404)
"""
import http.cookiejar
import os
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get("TAG_BASE_URL", "").rstrip("/")
PASSWORD = os.environ.get("TAG_TEST_PASSWORD", "")
HOST = os.environ.get("TAG_HOST_HEADER", "localhost")
OTHER_SCHOOL_STUDENT_ID = os.environ.get("TAG_OTHER_SCHOOL_STUDENT_ID", "")

if not BASE or not PASSWORD:
    sys.exit("Defina TAG_BASE_URL e TAG_TEST_PASSWORD.")

READ_ACTIONS: list[tuple[str, str, dict[str, str] | None]] = [
    ("index", "GET", None),
    ("getStudentAjax", "POST", {"draw": "1", "start": "0", "length": "1"}),
    ("compareStudentName", "GET", None),
    ("compareStudentCpf&studentCpf=00000000000", "GET", None),
    ("compareStudentCivilRegisterEnrollmentNumber&civilRegisterEnrollmentNumber=000000", "GET", None),
    ("compareStudentCertificate&civilCertificationTermNumber=000000", "GET", None),
    ("getCities&rt=0", "POST", {"StudentIdentification[edcenso_uf_fk]": "28"}),
    ("getNotaryOffice", "POST", {"StudentDocumentsAndAddress[notary_office_city_fk]": "0"}),
    ("getNations", "POST", {"StudentIdentification[nationality]": "1"}),
    ("getTransferClassrooms", "POST", {"inep_id": "0"}),
]

WRITE_ACTIONS: list[tuple[str, str, dict[str, str] | None]] = [
    ("create", "GET", None),
    ("update&id=0", "GET", None),
    ("transfer&id=0", "GET", None),
    ("delete&id=0", "POST", None),
    ("getGradesAndFrequency", "POST", {"enrollmentId": "0"}),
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
    # 1. Visitante (sem cookie): 302 para login em todas as 15 actions; 401 em AJAX
    anon = make_opener()
    for action, method, data in READ_ACTIONS + WRITE_ACTIONS:
        st, loc = request(anon, f"?r=student/student/{action}", method=method, data=data)
        check(f"visitante {method} {action} -> 302 login", st == 302 and "login" in loc.lower(), f"status={st} loc={loc}")
        st_ajax, _ = request(anon, f"?r=student/student/{action}", method=method, data=data, ajax=True)
        check(f"visitante AJAX {method} {action} -> 401", st_ajax == 401, f"status={st_ajax}")

    # 2. Perfis negados -> 403 em todas as actions
    for user in DENIED_ROLES:
        op = login(user)
        for action, method, data in READ_ACTIONS + WRITE_ACTIONS:
            st, _ = request(op, f"?r=student/student/{action}", method=method, data=data)
            check(f"{user} {method} {action} -> 403", st == 403, f"status={st}")

    # 3. Somente leitura (reader): passa da guarda em leitura, 403 em escrita
    for user in READ_ONLY_ROLES:
        op = login(user)
        for action, method, data in READ_ACTIONS:
            st, _ = request(op, f"?r=student/student/{action}", method=method, data=data)
            check(f"{user} {method} {action} -> passa guarda (!=302/403)", st not in (302, 403), f"status={st}")
        for action, method, data in WRITE_ACTIONS:
            st, _ = request(op, f"?r=student/student/{action}", method=method, data=data)
            check(f"{user} {method} {action} -> 403", st == 403, f"status={st}")

    # 4. Perfis com escrita: passam da guarda em leitura e escrita (id=0 / enrollmentId=0 -> 400, sem alterar dados)
    for user in WRITE_ROLES:
        op = login(user)
        for action, method, data in READ_ACTIONS + WRITE_ACTIONS:
            st, _ = request(op, f"?r=student/student/{action}", method=method, data=data)
            check(f"{user} {method} {action} -> passa guarda (!=302/403)", st not in (302, 403), f"status={st}")

    # 5. postOnly em delete e getGradesAndFrequency via GET -> 400
    admin_op = login("teste_admin")
    for get_only_bad in ["delete&id=0", "getGradesAndFrequency"]:
        st, _ = request(admin_op, f"?r=student/student/{get_only_bad}", method="GET")
        check(f"admin GET {get_only_bad} -> 400 (postOnly)", st == 400, f"status={st}")

    # 6. SQLi em getStudentAjax (ORDER BY whitelist) -> 200 rapido
    t0 = time.monotonic()
    st, _ = request(
        admin_op,
        "?r=student/student/getStudentAjax",
        method="POST",
        data={
            "draw": "1",
            "start": "0",
            "length": "1",
            "order[0][column]": "999",
            "order[0][dir]": "asc,(select sleep(2))",
        },
    )
    elapsed = time.monotonic() - t0
    check("admin getStudentAjax SQLi ORDER BY -> 200 rapido (<1.5s)", st == 200 and elapsed < 1.5, f"status={st} t={elapsed:.2f}s")

    # 7. Entradas invalidas -> 400 e action view removida -> 404
    for bad_action, bad_method, bad_data in [
        ("update&id=abc", "GET", None),
        ("transfer&id=0", "GET", None),
        ("delete&id=0", "POST", None),
        ("getGradesAndFrequency", "POST", {"enrollmentId": "0"}),
    ]:
        st, _ = request(admin_op, f"?r=student/student/{bad_action}", method=bad_method, data=bad_data)
        check(f"admin entrada invalida {bad_method} {bad_action} -> 400", st == 400, f"status={st}")

    st, _ = request(admin_op, "?r=student/student/view&id=1", method="GET")
    check("admin action removida view&id=1 -> 404", st == 404, f"status={st}")

    # 8. Escopo por escola (opcional)
    if OTHER_SCHOOL_STUDENT_ID:
        manager_op = login("teste_manager")
        for scoped_action, scoped_method in [
            (f"update&id={OTHER_SCHOOL_STUDENT_ID}", "GET"),
            (f"transfer&id={OTHER_SCHOOL_STUDENT_ID}", "GET"),
            (f"delete&id={OTHER_SCHOOL_STUDENT_ID}", "POST"),
        ]:
            st, _ = request(manager_op, f"?r=student/student/{scoped_action}", method=scoped_method)
            check(f"teste_manager outra escola {scoped_method} {scoped_action} -> 404", st == 404, f"status={st}")

    print(f"R4Student02AccessSmoke: {passed} checks OK, {len(failures)} falhas.")
    for f in failures:
        print(" -", f)
    if failures:
        print("REPROVADO")
        return 1
    print("APROVADO")
    return 0


if __name__ == "__main__":
    sys.exit(main())
