"""docs-build · build.py (md -> HTML) e integridade do site de docs. Rodar: python3 -m unittest Tests/Docs/test_docs_build.py"""
import re
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
DOCS = REPO / 'docs'
BUILD = DOCS / '_tools' / 'build.py'


def run_build(docs, out):
    return subprocess.run([sys.executable, str(BUILD), str(docs), str(out)], capture_output=True, text=True)


def mini_site(tmp, body, api_body=None):
    d = Path(tmp) / 'docs'
    (d / 'api').mkdir(parents=True)
    (d / 'figuras').mkdir()
    (d / 'site.txt').write_text('titulo: T\nmarca: M\nsubmarca: S\nsubtitulo: Sub\nrodape: R\n', encoding='utf8')
    (d / '01-a.md').write_text('---\ntitulo: Visão\ngrupo: Geral\n---\n\n' + body, encoding='utf8')
    if api_body is not None:
        (d / 'api' / '01-x.md').write_text(
            '---\nid: ep-x\ntitulo: Criar X\nmetodo: POST\ncaminho: /api/x\ngrupo: API\nmenu: Criar\n---\n\n' + api_body, encoding='utf8')
    return d


class RealDocsBuildTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.TemporaryDirectory()
        cls.out = Path(cls.tmp.name) / 'site'
        cls.res = run_build(DOCS, cls.out)
        cls.page = (cls.out / 'index.html').read_text(encoding='utf8') if cls.res.returncode == 0 else ''

    @classmethod
    def tearDownClass(cls):
        cls.tmp.cleanup()

    def test_build_succeeds_and_emits_nojekyll(self):
        self.assertEqual(self.res.returncode, 0, self.res.stderr)
        self.assertTrue((self.out / '.nojekyll').exists())

    def test_every_api_page_has_a_section_and_a_menu_link(self):
        ids = []
        for f in sorted((DOCS / 'api').glob('*.md')):
            m = re.search(r'^id:\s*(\S+)', f.read_text(encoding='utf8'), re.M)
            self.assertIsNotNone(m, f.name + ' sem id')
            ids.append(m.group(1))
        self.assertEqual(len(ids), len(set(ids)), 'ids duplicados')
        for i in ids:
            self.assertIn('<section class="endpoint', self.page)
            self.assertIn('id="%s"' % i, self.page, i)
            self.assertIn('href="#%s"' % i, self.page, i)

    def test_no_dangling_internal_anchor(self):
        anchors = set(re.findall(r'href="#([\w-]+)"', self.page))
        present = set(re.findall(r'\bid="([\w-]+)"', self.page))
        self.assertEqual(sorted(anchors - present), [])

    def test_no_unconverted_markup_leaks_into_html(self):
        body = self.page.split('</style>', 1)[1]
        self.assertNotIn(':::', body)
        self.assertNotIn('{{figura', body)
        self.assertNotRegex(body, r'\[\[\w+\]\]')

    def test_no_real_credentials_in_docs(self):
        text = '\n'.join(p.read_text(encoding='utf8') for p in DOCS.rglob('*.md'))
        self.assertNotRegex(text, r'(?i)bearer\s+[A-Za-z0-9\-_\.]{30,}')


class BuildDialectTest(unittest.TestCase):
    def build(self, body, api_body=None):
        with tempfile.TemporaryDirectory() as t:
            d = mini_site(t, body, api_body)
            r = run_build(d, Path(t) / 'out')
            page = (Path(t) / 'out' / 'index.html').read_text(encoding='utf8') if r.returncode == 0 else ''
            return r, page

    def test_html_in_text_and_code_is_escaped(self):
        r, page = self.build('Texto <script>alert(1)</script> e `<b>x</b>`.\n')
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertNotIn('<script>alert', page)
        self.assertIn('&lt;script&gt;', page)
        self.assertIn('<code>&lt;b&gt;x&lt;/b&gt;</code>', page)

    def test_unsupported_line_fails_build_instead_of_dropping_content(self):
        r, _ = self.build('## Ok {#ok}\n\n:::aviso\nabre sem fechar\n')
        self.assertNotEqual(r.returncode, 0)

    def test_missing_figure_fails_build(self):
        r, _ = self.build('{{figura nao-existe}}\n')
        self.assertNotEqual(r.returncode, 0)

    def test_table_escaped_pipe_and_required_column(self):
        body = '| Campo | Tipo | Obrigatório |\n|---|---|---|\n| `a\\|b` | texto | sim |\n| c | int | não |\n'
        r, page = self.build('x\n', api_body=body)
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn('<td class="req">sim</td>', page)
        self.assertIn('<td class="opt">não</td>', page)
        self.assertIn('<code>a|b</code>', page)

    def test_method_badge_path_and_code_panel(self):
        api = 'Cria.\n\n:::codigo Corpo | 201\n{"id": 1, "n": "x"}\n:::\n'
        r, page = self.build('x\n', api_body=api)
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn('<span class="m post">POST</span> /api/x', page)
        self.assertIn('<div class="panel">', page)
        self.assertIn('<span class="ck">&quot;id&quot;</span>'.replace('&quot;', '"'), page)

    def test_error_panel_is_flagged(self):
        r, page = self.build('x\n', api_body='Cria.\n\n:::codigo Erro | 409 | err\n{}\n:::\n')
        self.assertIn('class="st err"', page)


if __name__ == '__main__':
    unittest.main()


class ChangelogSectionTest(RealDocsBuildTest):
    """docs-build · changelog no fim do site: mesmas regras da aba Changelog do plugin."""

    def test_changelog_is_last_section_with_menu_link(self):
        self.assertIn('<section class="changelog" id="changelog">', self.page)
        self.assertIn('href="#changelog"', self.page)
        self.assertGreater(self.page.index('id="changelog"'), self.page.rindex('<section class="endpoint'))

    def test_one_block_per_dated_day_in_file_order_and_items_escaped(self):
        text = (REPO / 'CHANGELOG.md').read_text(encoding='utf8')
        dates = re.findall(r'^##\s+(\d{4}-\d{2}-\d{2})\b', text, re.M)
        shown = re.findall(r'<div class="changelog__day"><strong>([^<]+)</strong>', self.page)
        self.assertEqual(shown, dates)
        self.assertNotIn('<!--', self.page[self.page.index('id="changelog"'):])

    def test_day_heading_with_version_suffix_is_listed(self):
        self.assertRegex((REPO / 'CHANGELOG.md').read_text(encoding='utf8'), r'(?m)^## \d{4}-\d{2}-\d{2} · v')
        self.assertIn('<strong>2026-11-28</strong>', self.page)
