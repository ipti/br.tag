"""Verifica a CLI em repositórios descartáveis, sem alterar o checkout do TAG.

Uso: python tests/_data/frontend-metrics/test_gate.py
Requer PHP e Git no PATH. O script frontend-metrics deve existir no checkout.
"""
import json
import os
import shutil
import subprocess
import tempfile
from pathlib import Path


FIXTURES = Path(__file__).resolve().parent
REPOSITORY = FIXTURES.parents[2]
CLI = REPOSITORY / 'scripts' / 'frontend-metrics'
EXPECTED = json.loads((FIXTURES / 'expected.json').read_text(encoding='utf-8'))


def command(args, cwd, expected=0):
    result = subprocess.run(args, cwd=cwd, text=True, capture_output=True, encoding='utf-8', errors='replace')
    if expected == 'failure':
        assert result.returncode != 0, f'Deveria falhar: {args}\n{result.stdout}\n{result.stderr}'
    else:
        assert result.returncode == expected, f'Falhou ({result.returncode}): {args}\n{result.stdout}\n{result.stderr}'
    return result


def git(repo, *args):
    return command(['git', '-c', 'core.hooksPath=/dev/null', *args], repo).stdout.strip()


def metric(repo, *args, expected=0):
    return command(['php', str(CLI), '--root=' + str(repo), *args], repo, expected)


def commit(repo, message):
    git(repo, 'add', '-A')
    git(repo, 'commit', '-q', '-m', message)


def prepare(repo):
    for directory in ('app', 'js', 'themes'):
        shutil.copytree(FIXTURES / directory, repo / directory)
    git(repo, 'init', '-q')
    git(repo, 'config', 'user.email', 'fixture@example.invalid')
    git(repo, 'config', 'user.name', 'Fixture')
    git(repo, 'config', 'core.autocrlf', 'false')
    commit(repo, 'fontes de teste')
    source_base = git(repo, 'rev-parse', 'HEAD')
    actual = json.loads(metric(repo, '--out=-').stdout)
    assert actual == EXPECTED, f'Contagem inesperada:\n{json.dumps(actual, indent=2, ensure_ascii=False)}'
    metric(repo, '--base=' + source_base, '--update')
    commit(repo, 'baseline')
    base = git(repo, 'rev-parse', 'HEAD')
    metric(repo, '--base=' + base)
    return base


def scenario_total_increase(repo, base):
    target = repo / 'app/modules/student/resources/classic.js'
    target.write_text(target.read_text(encoding='utf-8') + "\nalert('novo');\n", encoding='utf-8')
    commit(repo, 'aumenta dialogos')
    metric(repo, '--base=' + base, expected='failure')
    snapshots = {p.name: p.read_bytes() for p in (repo / 'metrics/baseline').glob('*.json')}
    metric(repo, '--base=' + base, '--update', expected='failure')
    assert snapshots == {p.name: p.read_bytes() for p in (repo / 'metrics/baseline').glob('*.json')}, 'update alterou baseline ao falhar'


def scenario_new_file(repo, base):
    # Remover um diálogo existente compensa a dívida nova no total do módulo.
    (repo / 'app/modules/student/resources/module.js').unlink()
    (repo / 'app/modules/student/resources/new.js').write_text("alert('novo');\n", encoding='utf-8')
    commit(repo, 'troca arquivo por outro com divida')
    result = metric(repo, '--base=' + base, expected='failure')
    assert 'new.js' in result.stdout + result.stderr, 'arquivo novo não foi identificado'


def scenario_modified_bootstrap(repo, base):
    source = repo / 'app/modules/student/views/form.php'
    target = repo / 'app/modules/student/views/clean.php'
    source.write_text(source.read_text(encoding='utf-8').replace('span6 ', ''), encoding='utf-8')
    target.write_text('<div class="span7">Conteúdo de teste</div>\n', encoding='utf-8')
    commit(repo, 'move classe antiga entre arquivos')
    result = metric(repo, '--base=' + base, expected='failure')
    assert 'clean.php' in result.stdout + result.stderr, 'aumento em arquivo alterado não foi identificado'


def scenario_reduced_baseline(repo, base):
    target = repo / 'app/modules/student/resources/classic.js'
    original = target.read_text(encoding='utf-8')
    target.write_text(original.replace("    alert('hello');\n", ''), encoding='utf-8')
    metric(repo, '--base=' + base, '--update')
    reduced = {p.name: p.read_bytes() for p in (repo / 'metrics/baseline').glob('*.json')}
    target.write_text(original, encoding='utf-8')
    metric(repo, '--base=' + base, '--update', expected='failure')
    assert reduced == {p.name: p.read_bytes() for p in (repo / 'metrics/baseline').glob('*.json')}, 'update restaurou uma dívida já reduzida'


def scenario_inflated_baseline(repo, base):
    target = repo / 'app/modules/student/resources/classic.js'
    target.write_text(target.read_text(encoding='utf-8') + "\nalert('novo');\n", encoding='utf-8')
    baseline_path = repo / 'metrics/baseline/student.json'
    baseline = json.loads(baseline_path.read_text(encoding='utf-8'))
    baseline['totals']['dialogs'] += 1
    baseline['files']['app/modules/student/resources/classic.js']['dialogs'] += 1
    baseline_path.write_text(json.dumps(baseline, indent=4, sort_keys=True) + '\n', encoding='utf-8')
    commit(repo, 'tenta inflar a baseline')
    metric(repo, '--base=' + base, expected='failure')
    metric(repo, '--base=' + base, '--update', expected='failure')


def scenario_commit_and_working_tree(repo, base):
    target = repo / 'app/modules/student/resources/new.js'
    target.write_text("console.log('sem divida');\n", encoding='utf-8')
    commit(repo, 'novo arquivo sem divida')
    metric(repo, '--base=' + base)
    # A inclusão de uma dívida após o commit não deve esconder que o arquivo é novo.
    target.write_text("alert('nao permitido');\n", encoding='utf-8')
    result = metric(repo, '--base=' + base, expected='failure')
    assert 'new.js' in result.stdout + result.stderr, 'arquivo novo alterado localmente não foi identificado'


def scenario_inline_module():
    with tempfile.TemporaryDirectory(prefix='tag-front-modules-') as directory:
        repo = Path(directory)
        target = repo / 'app/modules/student/views/scripts.php'
        target.parent.mkdir(parents=True)
        target.write_text(
            '<script type="module">\nconst scoped = 1;\nfunction local() {}\n</script>\n'
            '<script>\n// import algo from "ignorado";\nvar globalClassico = 1;\n</script>\n',
            encoding='utf-8',
        )
        resources = repo / 'app/modules/student/resources'
        resources.mkdir(parents=True)
        (resources / 'export-compact.js').write_text('const coisa = 1;\nexport{coisa};\n', encoding='utf-8')
        (resources / 'import-compact.js').write_text('import{coisa}from "fixture";\nconst local = coisa;\n', encoding='utf-8')
        result = json.loads(metric(repo, '--out=-').stdout)
        counts = result['student']['files']['app/modules/student/views/scripts.php']
        assert counts.get('inline_script') == 2, 'os dois scripts executáveis devem ser contados'
        assert counts.get('js_toplevel') == 1, 'script module não é global e import comentado não transforma clássico em módulo'
        assert result['student']['totals']['js_toplevel'] == 1, 'import/export compactos não devem gerar globais'
    print('scripts inline clássico e module: aprovado')


def scenario_symlink_file(repo, base):
    external = repo / 'fora-do-frontend.js'
    external.write_text("alert('nao seguir');\n", encoding='utf-8')
    link = repo / 'app/modules/student/resources/linked.js'
    os.symlink(external, link)
    result = metric(repo, '--base=' + base, expected='failure')
    assert 'linked.js' in result.stdout + result.stderr, 'link simbólico de arquivo não foi identificado'


def scenario_symlink_directory(repo, base):
    external = repo / 'fora-do-frontend'
    external.mkdir()
    (external / 'script.js').write_text("alert('nao seguir');\n", encoding='utf-8')
    link = repo / 'app/modules/student/resources/linked-directory'
    os.symlink(external, link, target_is_directory=True)
    result = metric(repo, '--base=' + base, expected='failure')
    assert 'linked-directory' in result.stdout + result.stderr, 'link simbólico de diretório não foi identificado'


def scenario_symlink_replace(repo, base):
    target = repo / 'app/modules/student/resources/classic.js'
    external = repo / 'fora-do-frontend.js'
    external.write_text("console.log('externo');\n", encoding='utf-8')
    target.unlink()
    os.symlink(external, target)
    result = metric(repo, '--base=' + base, expected='failure')
    assert 'classic.js' in result.stdout + result.stderr, 'substituição de arquivo por link simbólico não foi identificada'


def scenario_symlink_whole_directory(repo, base):
    # Trocar a pasta inteira (sem barra final no caminho) por um link: o conteúdo sairia da medição e o total cairia.
    external = repo / 'fora-do-frontend-views'
    external.mkdir()
    (external / 'view.php').write_text("<?php echo '<div class=\"span6\"></div>'; ?>\n", encoding='utf-8')
    views = repo / 'app/modules/student/views'
    shutil.rmtree(views)
    os.symlink(external, views, target_is_directory=True)
    result = metric(repo, '--base=' + base, expected='failure')
    assert 'app/modules/student/views' in result.stdout + result.stderr, 'troca da pasta inteira por link simbólico não foi identificada'


def scenario_symlink_whole_js_directory(repo, base):
    external = repo / 'fora-do-frontend-js'
    external.mkdir()
    (external / 'script.js').write_text("alert('nao seguir');\n", encoding='utf-8')
    js = repo / 'js'
    shutil.rmtree(js)
    os.symlink(external, js, target_is_directory=True)
    result = metric(repo, '--base=' + base, expected='failure')
    assert 'js' in result.stdout + result.stderr, 'troca de js/ por link simbólico não foi identificada'


if not CLI.is_file():
    raise SystemExit('Implemente scripts/frontend-metrics antes de executar os testes.')
scenario_inline_module()
for name, scenario in [
    ('total', scenario_total_increase),
    ('arquivo novo', scenario_new_file),
    ('Bootstrap alterado', scenario_modified_bootstrap),
    ('baseline reduzida', scenario_reduced_baseline),
    ('baseline inflada', scenario_inflated_baseline),
    ('commit e working tree', scenario_commit_and_working_tree),
    ('link simbólico de arquivo', scenario_symlink_file),
    ('link simbólico de diretório', scenario_symlink_directory),
    ('substituição por link simbólico', scenario_symlink_replace),
    ('pasta de módulo inteira como link', scenario_symlink_whole_directory),
    ('js/ inteira como link', scenario_symlink_whole_js_directory),
]:
    with tempfile.TemporaryDirectory(prefix='tag-front-metrics-') as directory:
        repo = Path(directory)
        scenario(repo, prepare(repo))
        print(name + ': aprovado')
