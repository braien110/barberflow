"""Regression checks for the implemented PHP storefront and request flows.

Run with: python3 -m unittest discover -s tests -v
These checks are static because the local PHP CLI has no mysqli extension/database.
"""

from pathlib import Path
import re
import unittest


ROOT = Path(__file__).resolve().parents[1]


def read(path: str) -> str:
    return (ROOT / path).read_text(encoding="utf-8")


class LandingPageTests(unittest.TestCase):
    def test_homepage_explains_product_and_has_four_tiers(self):
        home = read("index.php")
        for phrase in ("O que a plataforma resolve", "Como funciona", "AGENDA", "CLIENTES"):
            self.assertIn(phrase, home)
        for plan in ("Inicial", "Equipe", "Equipe Plus", "Personalizado"):
            self.assertIn(plan, home)

    def test_prices_and_purchase_destinations(self):
        home = read("index.php")
        for price in ("49,90", "89,90", "129,90"):
            self.assertIn(price, home)
        for slug in ("inicial", "equipe", "equipe_plus"):
            self.assertIn(f"compra.php?plano={slug}", home)

    def test_personalized_plan_contacts_whatsapp(self):
        home = read("index.php")
        self.assertRegex(home, r"wa\.me/5518996689939")
        self.assertIn("Falar com consultor", home)


class PurchaseFlowTests(unittest.TestCase):
    def test_purchase_catalog_matches_advertised_prices_and_limits(self):
        purchase = read("compra.php")
        for plan in ("inicial", "equipe", "equipe_plus"):
            self.assertIn(f"'{plan}' =>", purchase)
        for price in ("49,90", "89,90", "129,90"):
            self.assertIn(price, purchase)
        self.assertIn("'limite' => 1", purchase)
        self.assertIn("'limite' => 3", purchase)
        self.assertIn("'limite' => 5", purchase)

    def test_purchase_validates_csrf_and_customer_fields(self):
        purchase = read("compra.php")
        self.assertIn("validar_csrf()", purchase)
        self.assertIn("strlen($telefone) < 10", purchase)
        self.assertIn("strlen($telefone) > 15", purchase)
        self.assertIn("campo_csrf()", purchase)

    def test_purchase_continues_to_configured_whatsapp(self):
        purchase = read("compra.php")
        self.assertIn("https://wa.me/5518996689939?text=", purchase)
        self.assertIn("rawurlencode($mensagem)", purchase)

    def test_invalid_plan_returns_404(self):
        purchase = read("compra.php")
        self.assertIn("if (!$plano)", purchase)
        self.assertIn("http_response_code(404)", purchase)


class SecurityAndTenantTests(unittest.TestCase):
    def test_queries_in_request_flows_use_prepared_statements(self):
        for path in ("login.php", "compra.php", "pages/clienteBase/dashboard.php", "pages/empresa/dashboard.php", "pages/superAdmin/dashboard.php"):
            source = read(path)
            self.assertNotRegex(source, r"\$conn->query\s*\(\s*['\"]\s*(SELECT|INSERT|UPDATE|DELETE)")
        self.assertIn("bind_param", read("login.php"))
        self.assertIn("bind_param", read("pages/clienteBase/dashboard.php"))

    def test_login_verifies_hash_regenerates_session_and_routes_roles(self):
        login = read("login.php")
        self.assertIn("password_verify", login)
        self.assertIn("session_regenerate_id(true)", login)
        for role in ("superadmin", "gestor", "profissional"):
            self.assertIn(f"'{role}'", login)

    def test_tenant_portal_uses_bound_slug_and_active_company(self):
        portal = read("pages/clienteBase/dashboard.php")
        self.assertIn("WHERE slug=? AND status='ATIVA'", portal)
        self.assertIn("bind_param('s', $slug)", portal)
        self.assertIn("empresa_id=? AND ativo=1", portal)

    def test_company_creation_validates_slug_and_hashes_password(self):
        admin = read("pages/superAdmin/dashboard.php")
        self.assertIn("preg_match('/^[a-z0-9-]{3,60}$/', $slug)", admin)
        self.assertIn("password_hash($senha, PASSWORD_ARGON2ID)", admin)
        self.assertIn("$conn->begin_transaction()", admin)
        self.assertIn("$conn->commit()", admin)
        self.assertIn("$conn->rollback()", admin)

    def test_sessions_use_httponly_samesite_and_csrf(self):
        bootstrap = read("backend/bootstrap.php")
        self.assertIn("'httponly' => true", bootstrap)
        self.assertIn("'samesite' => 'Lax'", bootstrap)
        self.assertIn("hash_equals", bootstrap)

    def test_path_rewrite_disables_directory_listing(self):
        rules = read(".htaccess")
        self.assertIn("Options -Indexes", rules)
        self.assertIn("pages/clienteBase/dashboard.php?empresa=$1", rules)


if __name__ == "__main__":
    unittest.main()
