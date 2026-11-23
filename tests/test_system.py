"""Lightweight configuration and syntax checks, independent of the database."""

from pathlib import Path
import shutil
import subprocess
import unittest


ROOT = Path(__file__).resolve().parents[1]
PHP = Path('/opt/lampp/bin/php')


class ProjectChecks(unittest.TestCase):
    def test_php_syntax(self):
        executable = str(PHP) if PHP.is_file() else shutil.which('php')
        if not executable:
            self.skipTest('PHP não disponível')
        for source in ROOT.rglob('*.php'):
            with self.subTest(source=source.relative_to(ROOT)):
                result = subprocess.run([executable, '-l', str(source)], capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, result.stderr)

    def test_apache_routes_and_internal_directories(self):
        rules = (ROOT / '.htaccess').read_text()
        self.assertIn('Options -Indexes', rules)
        self.assertIn('pages/clienteBase/dashboard.php?empresa=$1', rules)
        self.assertRegex(rules, r'\(\?:backend\|docs\|scripts\|tests\|views\|')

    def test_asset_files_exist(self):
        for name in ('painel.css', 'interface.js', 'barbearia-editorial.webp'):
            self.assertGreater((ROOT / 'assets' / name).stat().st_size, 0)


if __name__ == '__main__':
    unittest.main()
