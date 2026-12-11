"""R4-CLASSROOM-01 e R4-CLASSROOM-02: smoke HTTP da guarda de acesso do modulo classroom (DefaultController).

Mapa de papeis decidido (card R4-CLASSROOM-01):
    LEITURA = SUPERUSER, ADMIN, MANAGER, COORDINATOR, READER
    ESCRITA = SUPERUSER, ADMIN, MANAGER, COORDINATOR
As actions `view` e `admin` foram removidas (16 actions) e nao entram na matriz.

Confere: visitante -> 302 para o login; perfil sem papel de leitura -> 403; perfil com papel -> passa da guarda
(status diferente de 302 e 403); id malicioso em `update` -> 400 (e o SLEEP nao roda: < 3 s); turma de outra
escola -> 404; id inexistente -> 404.

SEGURANCA: so GET e POST de corpo minimo. NUNCA chama actions de gravacao (create, update com POST, delete, lotes,
updateDailyOrder, changeEnrollments) com perfil autorizado. As actions de gravacao so recebem visitante e perfil sem
papel (que a guarda barra antes de executar), e `update`/`delete` so por GET com id invalido/inexistente/de outra
escola (a action responde 400/404 antes de gravar). Rode contra ambiente de desenvolvimento semeado com
`seedtestusers` (docs/seed_usuarios_teste.md).

R4-CLASSROOM-02 (grupo create e update, secao 5): perfil sem papel de escrita -> 403 em GET e POST de create e
update; POST de update com Classroom[school_inep_fk]=<outra escola> nao muda a escola da turma (verificado por HTTP:
a turma continua abrindo 200 para o manager da escola e 404 na outra escola nao e alterada); POST de create com
school_inep_fk de outra escola grava na escola da sessao (turma ZZ-SMOKE-<data>, depois localizada pelo manager);
JSON invalido em teachingData/disciplines -> 400 e os vinculos de professores continuam os mesmos; payload XSS em
Classroom[name] sai escapado no update e no index.

ATENCAO (R4-CLASSROOM-02): a secao 5 FAZ POST de escrita. Rode so contra a stack DESCARTAVEL (E2E/dev semeada),
nunca contra dados reais. Os POST sao de payload minimo e so atingem: (a) turma criada pelo proprio script
(ZZ-SMOKE-<data>) e (b) a turma TAG_CLASSROOM_ID com os mesmos valores lidos do formulario (nada muda de proposito;
os vinculos de professores sao reenviados como o formulario os envia). Sem as variaveis da secao 5 os casos saem como
PULADO. NUNCA apaga turma que o script nao criou: a limpeza da turma ZZ-SMOKE so roda com TAG_SMOKE_CLEANUP=1 e so
sobre o id encontrado pelo nome ZZ-SMOKE-<data> (o delete e protegido pelo card R4-CLASSROOM-03; sem ele, apague
a turma no banco de teste e registre).

R4-CLASSROOM-04 (grupo lotes, secao 6): matriz dos lotes de matricula (batchupdate, batchUpdateTotal,
batchUpdateTransport, batchupdatEnrollment) e da ordem diaria (updateDailyOrder, changeEnrollments), sempre com a
turma ZZ-SMOKE criada na secao 5d como turma da URL: YII_CSRF_TOKEN no corpo ignorado (200); matricula de outra turma
ou de outra escola 403; inexistente 404; list invalida 400; nada gravado (formulario de TAG_CLASSROOM_ID igual antes
e depois). Variaveis: TAG_ENROLLMENT_ID e TAG_OTHER_SCHOOL_ENROLLMENT_ID (ver a secao 6). A limpeza da ZZ-SMOKE passou
para a secao 7, depois dos lotes. Sem a turma ZZ-SMOKE ou sem as variaveis, os casos saem como PULADO.

Uso:
    TAG_BASE_URL=http://127.0.0.1:8095 TAG_TEST_PASSWORD='<senha dos usuarios teste_*>' \\
    TAG_CLASSROOM_ID=<turma da escola de teste_manager> \\
    TAG_OTHER_SCHOOL_CLASSROOM_ID=<turma de OUTRA escola> \\
    python tests/acceptance/R4ClassroomAccessSmoke.py
Variaveis opcionais: TAG_HOST_HEADER (padrao localhost; o tenant sai do host).
Secao 5 (create e update, R4-CLASSROOM-02):
    TAG_OTHER_SCHOOL_INEP=<INEP de OUTRA escola, diferente da do teste_manager>
    TAG_CREATE_EXTRA='{"Classroom[edcenso_stage_vs_modality_fk]":"1", ...}' (campos obrigatorios que o formulario
        exige alem de name e school_inep_fk: etapa, turno, dias da semana etc.; JSON objeto plano chave->valor)
    TAG_SMOKE_CLEANUP=1 (opcional) tenta apagar a turma ZZ-SMOKE criada, por POST em delete&id=<id criado>
TAG_CLASSROOM_ID e TAG_OTHER_SCHOOL_CLASSROOM_ID: sem elas os casos que dependem de turma real saem como PULADO
(o seed E2E, tests/e2e/seed/ids.json, so tem a escola 29999901 e a turma 9001; para "outra escola" crie uma segunda
escola com uma turma, ou use `seedtestusers --school=<INEP>` para prender o manager a uma escola que nao seja a da turma).
"""
import html.parser
import http.cookiejar
import json
import os
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from datetime import date

BASE = os.environ.get("TAG_BASE_URL", "").rstrip("/")
PASSWORD = os.environ.get("TAG_TEST_PASSWORD", "")
HOST = os.environ.get("TAG_HOST_HEADER", "localhost")
CLASSROOM = os.environ.get("TAG_CLASSROOM_ID", "")
OTHER_CLASSROOM = os.environ.get("TAG_OTHER_SCHOOL_CLASSROOM_ID", "")
OTHER_SCHOOL = os.environ.get("TAG_OTHER_SCHOOL_INEP", "")
CREATE_EXTRA = os.environ.get("TAG_CREATE_EXTRA", "")
CLEANUP = os.environ.get("TAG_SMOKE_CLEANUP", "") == "1"
if not BASE or not PASSWORD:
    sys.exit("Defina TAG_BASE_URL e TAG_TEST_PASSWORD.")

READ, WRITE = "read", "write"
# nome na URL -> grupo (as 7 actions de leitura; POST so para as que leem do corpo)
READ_ACTIONS = {
    "index": None,
    "getGradesRulesClassroom": {"classroom_id": ""},  # turma nova: vazio e valido
    "getAssistanceType": {},
    "updateAssistanceTypeDependencies": {},
    "updateComplementaryActivity": {},
    "updateTime": {},
    "updateDisciplinesAndCalendars": {"id": "0"},  # id inexistente: nao grava
}
# Gravacao: so visitante e perfil sem papel (a guarda barra antes de executar). Nada com perfil autorizado.
WRITE_ACTIONS = [
    "create",
    "update&id=1",
    "delete&id=1",
    "batchupdate&id=1",
    "batchUpdateTotal&id=1",
    "batchUpdateTransport&id=1",
    "batchupdatEnrollment&id=1",
    "updateDailyOrder",
    "changeEnrollments",
]
REMOVED = ["view&id=1", "admin"]  # view/admin removidas: nenhum perfil as alcanca (404)

# (usuario, le, escreve)
ROLES = [
    ("teste_superuser", True, True),
    ("teste_admin", True, True),
    ("teste_manager", True, True),
    ("teste_coordinator", True, True),
    ("teste_reader", True, False),
    ("teste_instructor", False, False),
    ("teste_guardian", False, False),
    ("teste_nutritionist", False, False),
    ("teste_foodserviceworker", False, False),
]


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def session():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())


def request(opener, path, data=None):
    body = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
    try:
        response = opener.open(urllib.request.Request(BASE + path, data=body, headers={"Host": HOST}), timeout=120)
        return response.status, response.headers.get("Location", "")
    except urllib.error.HTTPError as error:
        return error.code, error.headers.get("Location", "")


def request_full(opener, path, data=None):
    """Como request(), mas devolve tambem o corpo (texto)."""
    body = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
    try:
        response = opener.open(urllib.request.Request(BASE + path, data=body, headers={"Host": HOST}), timeout=120)
        return response.status, response.headers.get("Location", ""), response.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as error:
        return error.code, error.headers.get("Location", ""), error.read().decode("utf-8", "replace")


class FormFields(html.parser.HTMLParser):
    """Le os campos do formulario da turma como o navegador os enviaria (inputs, selects, textareas)."""

    def __init__(self):
        super().__init__()
        self.fields = {}
        self._select = None
        self._textarea = None
        self._first_option = None

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        name = a.get("name")
        if tag == "input" and name:
            kind = (a.get("type") or "text").lower()
            if kind in ("checkbox", "radio"):
                if "checked" in a:
                    self.fields[name] = a.get("value", "on")
            elif kind not in ("button", "submit", "file"):
                self.fields[name] = a.get("value", "")
        elif tag == "select" and name:
            self._select, self._first_option = name, None
            self.fields.setdefault(name, "")
        elif tag == "option" and self._select:
            value = a.get("value", "")
            if self._first_option is None:
                self._first_option = value
                self.fields.setdefault("__first__" + self._select, value)
            if "selected" in a:
                self.fields[self._select] = value
        elif tag == "textarea" and name:
            self._textarea = name
            self.fields[name] = ""

    def handle_endtag(self, tag):
        if tag == "select" and self._select:
            if self.fields.get(self._select) == "":
                self.fields[self._select] = self.fields.get("__first__" + self._select, "")
            self.fields.pop("__first__" + self._select, None)
            self._select = None
        elif tag == "textarea":
            self._textarea = None

    def handle_data(self, data):
        if self._textarea:
            self.fields[self._textarea] += data


def page_fields(page):
    parser = FormFields()
    parser.feed(page)
    return parser.fields


def js_var(page, name):
    """Texto JSON da `var <name> = ...;` do <script> do formulario (o que o JS da pagina reenvia)."""
    match = re.search(r"var\s+" + name + r"\s*=\s*(.*?);\s*\n", page)
    return match.group(1) if match else None


def teaching_links(page):
    """Quantidade de vinculos professor/componente listados no formulario (nao depende de SQL)."""
    return page.count("deleteTeachingData")


def login(username):
    opener = session()
    request(opener, "/?r=site/login")
    status, _ = request(opener, "/?r=site/login", {"LoginForm[username]": username, "LoginForm[password]": PASSWORD, "LoginForm[year]": str(date.today().year)})
    return opener if status == 302 else None


def url(action):
    return "/?r=classroom/default/" + action


failures = 0


def check(label, ok, detail):
    global failures
    failures += 0 if ok else 1
    print("%-5s %-70s %s" % ("OK" if ok else "FALHA", label, detail))


def skip(label, reason):
    print("%-5s %-70s %s" % ("PULADO", label, reason))


# 1. visitante: 302 para o login em TODAS as actions
for action in list(READ_ACTIONS) + WRITE_ACTIONS:
    status, location = request(session(), url(action), {} if READ_ACTIONS.get(action) is not None else None)
    check("visitante %s -> login" % action, status == 302 and "login" in location.lower(), "%s %s" % (status, location[:50]))

# 2. matriz perfil x as 7 actions de leitura (+ negacao das de gravacao para quem nao escreve)
for username, can_read, can_write in ROLES:
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for action, body in READ_ACTIONS.items():
        status, _ = request(opener, url(action), body)
        if can_read:
            check("%s %s passa da guarda" % (username, action), status not in (302, 403), "status %s" % status)
        else:
            check("%s %s nega" % (username, action), status == 403, "status %s" % status)
    if not can_write:
        for action in WRITE_ACTIONS:
            status, _ = request(opener, url(action), {} if action in ("updateDailyOrder", "changeEnrollments") else None)
            check("%s %s nega (escrita)" % (username, action), status == 403, "status %s" % status)

# 3. view e admin removidas: 404 para quem tem papel (admin/superuser) e para visitante nao se aplica (302 acima nao as cobre)
for username in ("teste_superuser", "teste_manager"):
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for action in REMOVED:
        status, _ = request(opener, url(action))
        check("%s %s removida -> 404" % (username, action), status in (403, 404), "status %s" % status)

# 4. update: id malicioso, inexistente e turma de outra escola (so GET; nada e gravado)
manager = login("teste_manager")
if manager is None:
    check("login de teste_manager", False, "falhou (rode seedtestusers?)")
else:
    # R4-CLASSROOM-03: delete so por POST. O GET com id inexistente nao executa nada (nada e gravado): o filtro
    # postOnly responde 400 antes da action, mesmo para um perfil com papel de escrita.
    status, _ = request(manager, url("delete&id=999999999"))
    check("manager GET delete -> 400 (postOnly)", status == 400, "status %s" % status)
    status, _ = request(manager, url("update&id=999999999"))
    check("manager update id inexistente -> 404", status == 404, "status %s" % status)

    if CLASSROOM:
        for label, ident in (("OR 1=1", CLASSROOM + " OR 1=1"), ("AND SLEEP(3)", CLASSROOM + " AND SLEEP(3)")):
            started = time.time()
            status, _ = request(manager, "/?r=classroom/default/update&" + urllib.parse.urlencode({"id": ident}))
            elapsed = time.time() - started
            check("manager update id=<turma> %s -> 400" % label, status == 400 and elapsed < 3, "status %s em %.2fs" % (status, elapsed))
    else:
        skip("manager update id malicioso -> 400", "defina TAG_CLASSROOM_ID")

    if OTHER_CLASSROOM:
        status, _ = request(manager, url("update&id=" + OTHER_CLASSROOM))
        check("manager update turma de outra escola -> 404", status == 404, "status %s" % status)
        status, _ = request(manager, url("getGradesRulesClassroom"), {"classroom_id": OTHER_CLASSROOM})
        check("manager getGradesRulesClassroom turma de outra escola -> 404", status == 404, "status %s" % status)
    else:
        skip("manager update turma de outra escola -> 404", "defina TAG_OTHER_SCHOOL_CLASSROOM_ID")

    status, _ = request(manager, url("updateDisciplinesAndCalendars"), {"id": "1 OR 1=1"})
    check("manager updateDisciplinesAndCalendars id nao inteiro -> 400", status == 400, "status %s" % status)

# 5. R4-CLASSROOM-02: create e update (escrita). Stack DESCARTAVEL. Ver o cabecalho do script.
# 5a. perfil sem papel de escrita: 403 em GET e POST de create e update (a guarda barra antes de executar)
WRITE_PAYLOAD = {
    "Classroom[name]": "ZZ-SMOKE-403",
    "teachingData": "[]",
    "disciplines": "[]",
    "events": "[]",
}
for username, can_read, can_write in ROLES:
    if can_write:
        continue
    opener = login(username)
    if opener is None:
        check("login de %s" % username, False, "falhou (rode seedtestusers?)")
        continue
    for action in ("create", "update&id=1"):
        status, _ = request(opener, url(action))
        check("%s GET %s -> 403" % (username, action), status == 403, "status %s" % status)
        status, _ = request(opener, url(action), WRITE_PAYLOAD)
        check("%s POST %s -> 403" % (username, action), status == 403, "status %s" % status)

stamp = date.today().strftime("%Y%m%d")
smoke_name = "ZZ-SMOKE-" + stamp
created_id = None

if manager is None:
    skip("create/update com manager", "login do manager falhou")
else:
    # 5b. update: o school_inep_fk do POST e descartado (a turma fica na escola da sessao)
    if CLASSROOM and OTHER_SCHOOL:
        status, _, page = request_full(manager, url("update&id=" + CLASSROOM))
        if status != 200:
            check("manager GET update turma de teste", False, "status %s" % status)
        else:
            fields = page_fields(page)
            before_links = teaching_links(page)
            fields["Classroom[school_inep_fk]"] = OTHER_SCHOOL
            fields["teachingData"] = js_var(page, "teachingData") or "[]"
            fields["disciplines"] = js_var(page, "disciplines") or "[]"
            fields.setdefault("calendar_fk", "")
            status, _ = request(manager, url("update&id=" + CLASSROOM), fields)
            check("manager POST update com school_inep_fk de outra escola nao e 403/500", status in (200, 302), "status %s" % status)
            status, _, after = request_full(manager, url("update&id=" + CLASSROOM))
            check("turma continua na escola da sessao (manager abre 200)", status == 200, "status %s" % status)
            posted = page_fields(after).get("Classroom[school_inep_fk]")
            check("school_inep_fk gravado nao virou a escola postada", posted != OTHER_SCHOOL, "gravado %s" % posted)
            if OTHER_CLASSROOM:
                status, _ = request(manager, url("update&id=" + OTHER_CLASSROOM))
                check("turma de outra escola segue 404 para o manager", status == 404, "status %s" % status)
    else:
        skip("manager POST update com school_inep_fk de outra escola", "defina TAG_CLASSROOM_ID e TAG_OTHER_SCHOOL_INEP")

    # 5c. update: JSON invalido -> 400 e os vinculos NAO sao apagados
    if CLASSROOM:
        status, _, page = request_full(manager, url("update&id=" + CLASSROOM))
        if status == 200:
            before_links = teaching_links(page)
            fields = page_fields(page)
            fields.setdefault("calendar_fk", "")
            fields["events"] = fields.get("events", "[]") or "[]"
            for label, bad in (("teachingData", {"teachingData": "{nao-json", "disciplines": "[]"}),
                               ("disciplines", {"teachingData": "[]", "disciplines": "{nao-json"}),
                               ("teachingData escalar", {"teachingData": "123", "disciplines": "[]"})):
                payload = dict(fields)
                payload.update(bad)
                status, _ = request(manager, url("update&id=" + CLASSROOM), payload)
                check("manager POST update com %s invalido -> 400" % label, status == 400, "status %s" % status)
            status, _, after = request_full(manager, url("update&id=" + CLASSROOM))
            check("vinculos de professores intactos depois do JSON invalido", status == 200 and teaching_links(after) == before_links,
                  "antes %s depois %s" % (before_links, teaching_links(after)))
        else:
            check("manager GET update turma de teste", False, "status %s" % status)
    else:
        skip("manager POST update com JSON invalido -> 400", "defina TAG_CLASSROOM_ID")

    # 5d. create: school_inep_fk de outra escola grava na escola da sessao
    if OTHER_SCHOOL and CREATE_EXTRA:
        status, _, page = request_full(manager, url("create"))
        if status != 200:
            check("manager GET create", False, "status %s" % status)
        else:
            fields = page_fields(page)
            fields.update(json.loads(CREATE_EXTRA))
            fields.update({"Classroom[name]": smoke_name, "Classroom[school_inep_fk]": OTHER_SCHOOL,
                           "teachingData": "[]", "disciplines": "[]", "events": "[]"})
            fields.setdefault("calendar_fk", "")
            status, location = request(manager, url("create"), fields)
            check("manager POST create com school_inep_fk de outra escola salva (302)", status == 302, "status %s %s" % (status, location[:50]))
            # localiza a turma criada pelo nome, nas listagens da propria escola da sessao
            _, _, index = request_full(manager, url("index"))
            found = re.search(r"update(?:&amp;|&)id=(\d+)[^<]*[^>]*>\s*" + re.escape(smoke_name), index) \
                or re.search(re.escape(smoke_name) + r".{0,400}?update(?:&amp;|&)id=(\d+)", index, re.S)
            if found:
                created_id = found.group(1)
                status, _, page = request_full(manager, url("update&id=" + created_id))
                check("turma criada aparece na escola da sessao (manager abre 200)", status == 200, "id %s status %s" % (created_id, status))
                posted = page_fields(page).get("Classroom[school_inep_fk]")
                check("turma criada nao ficou na escola postada", posted != OTHER_SCHOOL, "gravado %s" % posted)
            else:
                check("turma %s aparece na listagem da escola da sessao" % smoke_name, False, "nao achada no index (ou a listagem e carregada por AJAX)")
    else:
        skip("manager POST create com school_inep_fk de outra escola", "defina TAG_OTHER_SCHOOL_INEP e TAG_CREATE_EXTRA")

    # 5e. XSS: so na turma que o script criou (nunca renomeia turma existente)
    if created_id:
        xss = "<script>alert('zzxss')</script>"
        status, _, page = request_full(manager, url("update&id=" + created_id))
        fields = page_fields(page)
        fields["Classroom[name]"] = (smoke_name + xss)[:80]
        fields["teachingData"] = js_var(page, "teachingData") or "[]"
        fields["disciplines"] = js_var(page, "disciplines") or "[]"
        fields.setdefault("calendar_fk", "")
        request(manager, url("update&id=" + created_id), fields)
        for label, path in (("update", url("update&id=" + created_id)), ("index", url("index"))):
            status, _, page = request_full(manager, path)
            check("XSS em Classroom[name] escapado no %s" % label, status == 200 and xss not in page, "status %s" % status)
    else:
        skip("XSS em Classroom[name]", "depende da turma criada em 5d")

# 6. R4-CLASSROOM-04 (grupo lotes): lotes de matricula e ordem diaria. Stack DESCARTAVEL. Ver o cabecalho do script.
# Regra do card: id de matricula de fora da turma da URL ou da escola -> 403 e NADA gravado; id inexistente -> 404;
# valor fora das opcoes -> 400; a chave YII_CSRF_TOKEN no corpo e ignorada (a tela de lote responde 200).
# So grava em turma ZZ-SMOKE-* criada por este script (secao 5d); contra as matriculas das turmas existentes (variaveis
# abaixo) so envia POST que a regra manda REJEITAR (403/404/400): num codigo sem a correcao esses POST gravariam, por
# isso so rode na stack descartavel. Sem as variaveis, PULADO.
#     TAG_ENROLLMENT_ID=<matricula da turma TAG_CLASSROOM_ID (mesma escola do manager, turma diferente da ZZ-SMOKE)>
#     TAG_OTHER_SCHOOL_ENROLLMENT_ID=<matricula de uma turma de OUTRA escola>
# "Nada gravado" e conferido por HTTP: os campos do formulario de lote de TAG_CLASSROOM_ID antes e depois (a matricula
# da outra escola nao e visivel ao manager: so o 403). A conferencia por SELECT do card continua valendo no teste manual.
ENROLLMENT = os.environ.get("TAG_ENROLLMENT_ID", "")
OTHER_ENROLLMENT = os.environ.get("TAG_OTHER_SCHOOL_ENROLLMENT_ID", "")
BATCH_ACTIONS = {  # action -> (campos validos por matricula, campos com valor fora das opcoes)
    "batchupdate": ({"admission_type": "0", "current_stage_situation": "0"}, {"admission_type": "99", "current_stage_situation": "99"}),
    "batchUpdateTotal": ({"edcenso_stage_vs_modality_fk": "1", "status": "1"}, {"edcenso_stage_vs_modality_fk": "99999", "status": "99999"}),
    "batchUpdateTransport": ({"public_transport": "1"}, None),
    "batchupdatEnrollment": ({"reenrollment": "1"}, None),
}


def batch_body(token, enrollment_id=None, fields=None):
    body = {"YII_CSRF_TOKEN": token}
    for name, value in (fields or {}).items():
        body["%s[%s]" % (enrollment_id, name)] = value
    return body


if manager is None:
    skip("lotes (grupo R4-CLASSROOM-04)", "login do manager falhou")
elif not created_id:
    skip("lotes (grupo R4-CLASSROOM-04)", "depende da turma ZZ-SMOKE criada em 5d (TAG_OTHER_SCHOOL_INEP e TAG_CREATE_EXTRA)")
else:
    # a limpeza (secao 7) so roda depois dos lotes, entao a turma ZZ-SMOKE ainda existe aqui
    status, _, page = request_full(manager, url("batchUpdateTotal&id=" + created_id))
    if status != 200:
        skip("lotes (grupo R4-CLASSROOM-04)", "turma ZZ-SMOKE %s indisponivel (status %s)" % (created_id, status))
    else:
        token = page_fields(page).get("YII_CSRF_TOKEN", "")

        def class_state():
            if not CLASSROOM:
                return None
            _, _, content = request_full(manager, url("batchUpdateTotal&id=" + CLASSROOM))
            return {k: v for k, v in page_fields(content).items() if k != "YII_CSRF_TOKEN"}

        before = class_state()

        # 6a. YII_CSRF_TOKEN no corpo e ignorado: a tela de lote da turma ZZ-SMOKE responde 200 (antes: 500)
        for action in BATCH_ACTIONS:
            status, _ = request(manager, url("%s&id=%s" % (action, created_id)), batch_body(token))
            check("lote %s so com YII_CSRF_TOKEN no corpo -> 200" % action, status == 200, "status %s" % status)
            status, _ = request(manager, url("%s&id=%s" % (action, created_id)), {"YII_CSRF_TOKEN": token, "abc": "x", "-5": "x"})
            check("lote %s com chaves nao inteiras ignoradas -> 200" % action, status == 200, "status %s" % status)

        # 6b. matriz de rejeicao (nada e gravado)
        for action, (valid, invalid) in BATCH_ACTIONS.items():
            target = url("%s&id=%s" % (action, created_id))
            if ENROLLMENT:
                status, _ = request(manager, target, batch_body(token, ENROLLMENT, valid))
                check("lote %s matricula de OUTRA TURMA -> 403" % action, status == 403, "status %s" % status)
                if invalid is not None:
                    status, _ = request(manager, target, batch_body(token, ENROLLMENT, invalid))
                    # sem matricula propria na ZZ-SMOKE o id de fora e rejeitado por 403 ou o valor por 400: nunca 200
                    check("lote %s valor invalido (id de fora) -> 400/403" % action, status in (400, 403), "status %s" % status)
            else:
                skip("lote %s matricula de outra turma -> 403" % action, "defina TAG_ENROLLMENT_ID")
            if OTHER_ENROLLMENT:
                status, _ = request(manager, target, batch_body(token, OTHER_ENROLLMENT, valid))
                check("lote %s matricula de OUTRA ESCOLA -> 403" % action, status == 403, "status %s" % status)
            else:
                skip("lote %s matricula de outra escola -> 403" % action, "defina TAG_OTHER_SCHOOL_ENROLLMENT_ID")
            status, _ = request(manager, target, batch_body(token, "999999999", valid))
            check("lote %s matricula inexistente -> 404" % action, status == 404, "status %s" % status)
            # todo-ou-nada: um id inexistente junto de outro de fora tambem nao grava nada (403 ou 404)
            if ENROLLMENT:
                mixed = batch_body(token, ENROLLMENT, valid)
                mixed.update(batch_body(token, "999999999", valid))
                status, _ = request(manager, target, mixed)
                check("lote %s id de fora + inexistente -> 403/404" % action, status in (403, 404), "status %s" % status)

        # 6c. ordem diaria: list invalida -> 400; matriculas de duas turmas/escolas -> 403; inexistente -> 404
        for action in ("updateDailyOrder", "changeEnrollments"):
            target = url(action)
            for label, body in (("ausente", {"YII_CSRF_TOKEN": token}),
                                ("escalar", {"YII_CSRF_TOKEN": token, "list": "abc"}),
                                ("item nao inteiro", {"YII_CSRF_TOKEN": token, "list[]": "1 OR 1=1"}),
                                ("item negativo", {"YII_CSRF_TOKEN": token, "list[]": "-1"})):
                status, _ = request(manager, target, body)
                check("%s list %s -> 400" % (action, label), status == 400, "status %s" % status)
            status, _ = request(manager, target, {"YII_CSRF_TOKEN": token, "list[]": "999999999"})
            check("%s list de matricula inexistente -> 404" % action, status == 404, "status %s" % status)
            if ENROLLMENT and OTHER_ENROLLMENT:
                status, _ = request(manager, target, {"YII_CSRF_TOKEN": token, "list[]": [ENROLLMENT, OTHER_ENROLLMENT]})
                check("%s list com matriculas de duas turmas/escolas -> 403" % action, status == 403, "status %s" % status)
            else:
                skip("%s list de duas turmas -> 403" % action, "defina TAG_ENROLLMENT_ID e TAG_OTHER_SCHOOL_ENROLLMENT_ID")

        # 6d. nada foi gravado nas matriculas da turma de teste existente
        if before is not None:
            after = class_state()
            check("lotes rejeitados nao alteraram a turma %s (formulario antes == depois)" % CLASSROOM, after == before, "iguais" if after == before else "DIFERENTE")
        else:
            skip("lotes rejeitados nao alteram a turma de teste", "defina TAG_CLASSROOM_ID")

# 7. limpeza (antes 5f, agora depois dos lotes): so a turma criada aqui, so com TAG_SMOKE_CLEANUP=1
if created_id:
    if CLEANUP:
        # O POST precisa do token CSRF (falha com CSRF_MODE=enforce); ele vem do formulario da propria turma.
        _, _, page = request_full(manager, url("update&id=" + created_id))
        token = page_fields(page).get("YII_CSRF_TOKEN", "")
        status, _ = request(manager, url("delete&id=" + created_id), {"YII_CSRF_TOKEN": token})
        print("LIMPEZA delete&id=%s -> %s" % (created_id, status))
        # Limpeza que falha deixa a turma de teste (com o nome de XSS) para tras: conta como falha.
        check("limpeza: turma %s apagada" % created_id, status in (200, 302), "status %s" % status)
    else:
        print("LIMPEZA PENDENTE: apague a turma %s (%s) no banco de teste ou rode com TAG_SMOKE_CLEANUP=1" % (created_id, smoke_name))

print("\n%s: %d falha(s)" % ("REPROVADO" if failures else "APROVADO", failures))
sys.exit(1 if failures else 0)
