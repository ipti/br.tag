"""R4-CLASSDIARY-04: smoke HTTP da guarda de acesso, turma, plano de curso e XSS do DefaultController.

Confere, por perfil, que as actions do DefaultController exigem os papeis corretos
(SUPERUSER, ADMIN, MANAGER, INSTRUCTOR permitidos; COORDINATOR e READER recebem 403;
visitante redireciona para o login ou recebe 401 em AJAX), alem de validar:
- turma de outra escola/ano -> 403 (quando TAG_OTHER_SCHOOL_CLASSROOM_ID for informado)
- plano de curso de outro professor -> 403 (quando TAG_OTHER_USER_COURSE_PLAN_ID for informado)
- plano de curso invalido -> 400 e inexistente -> 404
- XSS refletido em classDays e classDiary -> payload escapado no HTML

NAO executa actions com efeito de gravacao para perfis permitidos.

Rode contra um ambiente de desenvolvimento semeado com `seedtestusers` (docs/seed_usuarios_teste.md).

Uso:
    TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha dos usuarios teste_*>' python tests/acceptance/R4Classdiary04AccessSmoke.py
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
OTHER_CLASSROOM_ID = os.environ.get("TAG_OTHER_SCHOOL_CLASSROOM_ID", "").strip()
OTHER_COURSE_PLAN_ID = os.environ.get("TAG_OTHER_USER_COURSE_PLAN_ID", "").strip()

if not BASE or not PASSWORD:
    sys.exit("Defina TAG_BASE_URL e TAG_TEST_PASSWORD.")

ALLOWED_ROLES = {"superuser", "admin", "manager", "instructor"}

GET_PAGE_ACTIONS = [
    ("index", "/?r=classdiary/default/index"),
    ("classDays", "/?r=classdiary/default/classDays&disciplineName=Portugues&classroomName=TurmaA"),
    ("classDiary", "/?r=classdiary/default/classDiary&disciplineName=Portugues&classroomName=TurmaA&date=01/01/2026&disciplineFk=1&stageFk=1"),
]

GET_CLASSROOM_ACTIONS = [
    ("getClassesContents", "/?r=classdiary/default/getClassesContents&classroomFk=999999999&stageFk=1&date=01/01/2026&disciplineFk=1"),
    ("renderFrequencyElementMobile", "/?r=classdiary/default/renderFrequencyElementMobile&classroomFk=999999999&stageFk=1&disciplineFk=1&date=01/01/2026"),
    ("renderFrequencyElementDesktop", "/?r=classdiary/default/renderFrequencyElementDesktop&classroomFk=999999999&stageFk=1&disciplineFk=1&date=01/01/2026"),
    ("studentClassDiary", "/?r=classdiary/default/studentClassDiary&studentId=1&stageFk=1&classroomId=999999999&schedule=1&date=01/01/2026&disciplineFk=1&justification="),
]

POST_READ_ACTIONS = [
    ("getClassrooms", {"discipline": "1"}),
    ("getMonths", {"classroom": "999999999"}),
    ("getDates", {"classroom": "999999999", "year": "2026", "month": "1", "discipline": "1"}),
    ("renderAccordion", {"id": "999999999", "plan_name": "PlanoTeste"}),
]

POST_WRITE_ACTIONS = [
    ("saveClassContents", {"classroomFk": "999999999"}),
    ("saveFresquency", {"classroom_id": "999999999"}),
]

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


def request(opener, path, data=None, extra_headers=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    headers = {"Host": HOST}
    if extra_headers:
        headers.update(extra_headers)
    try:
        response = opener.open(urllib.request.Request(BASE + path, data=body, headers=headers), timeout=120)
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


def get_csrf_for_session(opener):
    _, _, content = request(opener, "/?r=site/index")
    token = extract_csrf_token(content)
    if token:
        return token
    _, _, content = request(opener, "/?r=site/login")
    return extract_csrf_token(content)


failures = 0


def check(label, ok, detail):
    global failures
    failures += 0 if ok else 1
    print("%-5s %-66s %s" % ("OK" if ok else "FALHA", label, detail))


# 1. Visitante: GET redireciona para login; AJAX recebe 401 (ou 302 para login)
for name, path in GET_PAGE_ACTIONS + GET_CLASSROOM_ACTIONS:
    status, location, _ = request(session(), path)
    check("visitante %s -> login" % name, status == 302 and "login" in location.lower(), "%s %s" % (status, location[:50]))

status, location, _ = request(
    session(),
    "/?r=classdiary/default/getMonths",
    extra_headers={"X-Requested-With": "XMLHttpRequest"},
)
check("visitante AJAX getMonths -> 401", status == 401, "status %s %s" % (status, location[:40]))

# 2. Matriz de perfis nas 13 actions
openers = {}
for username, role in ROLES:
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    openers[role] = opener
    csrf_token = get_csrf_for_session(opener)

    for name, path in GET_PAGE_ACTIONS:
        status, _, _ = request(opener, path)
        if role in ALLOWED_ROLES:
            check("%s %s passa da guarda" % (username, name), status not in (302, 403), "status %s" % status)
        else:
            check("%s %s nega (403)" % (username, name), status == 403, "status %s" % status)

    for name, path in GET_CLASSROOM_ACTIONS:
        status, _, _ = request(opener, path)
        if role in ALLOWED_ROLES:
            # Turma 999999999 nao existe -> 404 (passou da guarda de papel e atingiu AuthorizeClassroomAccessService)
            check("%s %s passa da guarda (404)" % (username, name), status == 404, "status %s" % status)
        else:
            check("%s %s nega (403)" % (username, name), status == 403, "status %s" % status)

    for name, payload in POST_READ_ACTIONS:
        post_data = dict(payload)
        if csrf_token:
            post_data["YII_CSRF_TOKEN"] = csrf_token
        status, _, _ = request(opener, "/?r=classdiary/default/" + name, post_data)
        if role in ALLOWED_ROLES:
            expected_ok = status == 404 if name in ("getMonths", "getDates", "renderAccordion") else status not in (302, 403)
            check("%s %s passa da guarda" % (username, name), expected_ok, "status %s" % status)
        else:
            check("%s %s nega (403)" % (username, name), status == 403, "status %s" % status)

    # Para perfis negados, confirma que as actions de gravacao tambem retornam 403 antes de executar
    if role not in ALLOWED_ROLES:
        for name, payload in POST_WRITE_ACTIONS:
            post_data = dict(payload)
            if csrf_token:
                post_data["YII_CSRF_TOKEN"] = csrf_token
            status, _, _ = request(opener, "/?r=classdiary/default/" + name, post_data)
            check("%s %s nega (403)" % (username, name), status == 403, "status %s" % status)

# 3. Validacao de entrada do renderAccordion (400 para id invalido)
instructor_opener = openers.get("instructor") or openers.get("superuser")
if instructor_opener is not None:
    csrf_token = get_csrf_for_session(instructor_opener)
    post_data = {"id": "abc", "plan_name": "Teste"}
    if csrf_token:
        post_data["YII_CSRF_TOKEN"] = csrf_token
    status, _, _ = request(instructor_opener, "/?r=classdiary/default/renderAccordion", post_data)
    check("renderAccordion id invalido -> 400", status == 400, "status %s" % status)

    # 4. Turma de outra escola/ano -> 403 (quando fornecida)
    if OTHER_CLASSROOM_ID:
        post_data = {"classroom": OTHER_CLASSROOM_ID}
        if csrf_token:
            post_data["YII_CSRF_TOKEN"] = csrf_token
        status, _, _ = request(instructor_opener, "/?r=classdiary/default/getMonths", post_data)
        check("turma de outra escola/ano getMonths -> 403", status == 403, "status %s (classroom=%s)" % (status, OTHER_CLASSROOM_ID))

        status, _, _ = request(
            instructor_opener,
            "/?r=classdiary/default/getClassesContents&classroomFk=%s&stageFk=1&date=01/01/2026&disciplineFk=1" % urllib.parse.quote(OTHER_CLASSROOM_ID),
        )
        check("turma de outra escola/ano getClassesContents -> 403", status == 403, "status %s (classroom=%s)" % (status, OTHER_CLASSROOM_ID))
    else:
        print("SKIP  %-66s defina TAG_OTHER_SCHOOL_CLASSROOM_ID" % "turma de outra escola/ano -> 403")

    # 5. Plano de curso de outro professor -> 403 (quando fornecido)
    if OTHER_COURSE_PLAN_ID:
        post_data = {"id": OTHER_COURSE_PLAN_ID, "plan_name": "Outro"}
        if csrf_token:
            post_data["YII_CSRF_TOKEN"] = csrf_token
        status, _, _ = request(instructor_opener, "/?r=classdiary/default/renderAccordion", post_data)
        check("plano de curso de outro professor renderAccordion -> 403", status == 403, "status %s (plan=%s)" % (status, OTHER_COURSE_PLAN_ID))
    else:
        print("SKIP  %-66s defina TAG_OTHER_USER_COURSE_PLAN_ID" % "plano de curso de outro professor -> 403")

    # 6. XSS refletido em classDays e classDiary
    xss_payload = "<script>alert(1)</script>"
    escaped_payload = "&lt;script&gt;alert(1)&lt;/script&gt;"
    encoded_q = urllib.parse.quote(xss_payload)

    status, _, body = request(
        instructor_opener,
        "/?r=classdiary/default/classDays&classroomName=%s&disciplineName=%s" % (encoded_q, encoded_q),
    )
    check(
        "XSS classDays escapado no HTML",
        status == 200 and xss_payload not in body and escaped_payload in body,
        "status %s, raw=%s, escaped=%s" % (status, xss_payload in body, escaped_payload in body),
    )

    status, _, body = request(
        instructor_opener,
        "/?r=classdiary/default/classDiary&classroomName=%s&disciplineName=%s&date=%s&disciplineFk=1&stageFk=1" % (encoded_q, encoded_q, encoded_q),
    )
    check(
        "XSS classDiary escapado no HTML",
        status == 200 and xss_payload not in body and escaped_payload in body,
        "status %s, raw=%s, escaped=%s" % (status, xss_payload in body, escaped_payload in body),
    )

print("\n%s: %d falha(s)" % ("REPROVADO" if failures else "APROVADO", failures))
sys.exit(1 if failures else 0)
