"""Isolated HTTP integration tests. Requires local XAMPP MariaDB and PHP.

Creates and drops a randomly named test database; never uses application data.
Run: python3 tests/integration.py
"""
import concurrent.futures
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo
import http.cookiejar
import os
from pathlib import Path
import re
import secrets
import signal
import threading
import socket
import subprocess
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
MYSQL = '/opt/lampp/bin/mysql'
PHP = '/opt/lampp/bin/php'
DB = 'barber_test_' + secrets.token_hex(6)
BASE = None
SERVER = None

def sql(query, database=DB):
    result = subprocess.run([MYSQL, '-u', 'root', '--batch', '--skip-column-names', database], input=query, text=True, capture_output=True, check=True)
    return result.stdout.strip()

def request(opener, path, data=None):
    data = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
    try:
        with opener.open(BASE + path, data=data, timeout=10) as resp:
            return resp.status, resp.read().decode(), resp.url
    except urllib.error.HTTPError as exc:
        return exc.code, exc.read().decode(), exc.url

def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

def token(html):
    return re.search(r'name="csrf" value="([^"]+)"', html).group(1)

def login(email, password='test-password-123'):
    opener = client()
    csrf = token(request(opener, 'login.php')[1])
    status, body, url = request(opener, 'login.php', {'csrf': csrf, 'email': email, 'senha': password})
    return opener, status, body, url

class Integration(unittest.TestCase):
    def test_01_http_auth_csrf_and_roles(self):
        anon = client()
        self.assertEqual(request(anon, 'login.php', {'email':'a', 'senha':'b'})[0], 419)
        self.assertTrue(request(anon, 'pages/empresa/dashboard.php')[2].endswith('index.php'))
        op, status, body, url = login('gestor-a@example.test', 'wrong')
        self.assertIn('E-mail ou senha inválidos', body)
        op, status, body, url = login('gestor-a@example.test')
        self.assertTrue(url.endswith('pages/empresa/dashboard.php'))
        self.assertIn('Empresa A', body)
        self.assertTrue(request(op, 'pages/superAdmin/dashboard.php')[2].endswith('index.php'))
        self.assertEqual(request(op, 'pages/empresa/dashboard.php', {'acao':'servico'})[0], 419)
        request(op, 'logout.php')
        self.assertTrue(request(op, 'pages/empresa/dashboard.php')[2].endswith('index.php'))

    def test_02_services_validation_escape_and_tenant_isolation(self):
        op, _, body, _ = login('gestor-a@example.test')
        csrf = token(body)
        status, body, _ = request(op, 'pages/empresa/dashboard.php', {'csrf':csrf,'acao':'servico','nome':'<script>alert(1)</script>','preco':'39,90','duracao':'30'})
        self.assertIn('Serviço cadastrado.', body)
        public = request(client(), 'empresa-a/')[1]
        self.assertIn('&lt;script&gt;', public)
        self.assertNotIn('<script>alert(1)</script>', public)
        self.assertNotIn('&lt;script&gt;alert(1)&lt;/script&gt;', request(client(), 'empresa-b/')[1])
        status, body, _ = request(op, 'pages/empresa/dashboard.php', {'csrf':csrf,'acao':'servico','nome':'Inválido','preco':'-10','duracao':'30'})
        self.assertIn('Informe nome, preço e duração válidos', body)
        self.assertEqual(sql("SELECT COUNT(*) FROM servicos WHERE nome='Inválido';"), '0')
        self.assertEqual(request(client(), 'inexistente/')[0], 404)

    def test_03_limit(self):
        op, _, body, _ = login('gestor-a@example.test')
        csrf=token(body)
        _, body, _ = request(op, 'pages/empresa/dashboard.php', {'csrf':csrf,'acao':'profissional','nome':'Teste Um'})
        self.assertIn('Profissional cadastrado.', body)
        _, body, _ = request(op, 'pages/empresa/dashboard.php', {'csrf':csrf,'acao':'profissional','nome':'Teste Dois'})
        self.assertIn('Limite de profissionais ativos', body)
        self.assertEqual(sql("SELECT COUNT(*) FROM profissionais WHERE empresa_id=1 AND ativo=1;"), '1')

    def test_04_session_revoked_if_user_deactivated(self):
        op, _, _, _ = login('gestor-b@example.test')
        sql('UPDATE usuarios SET ativo=0 WHERE id=2;')
        try:
            _, body, url = request(op, 'pages/empresa/dashboard.php')
            self.assertNotIn('Empresa B', body)
        finally:
            sql('UPDATE usuarios SET ativo=1 WHERE id=2;')

    def test_05_expired_subscription_not_active(self):
        sql("UPDATE assinaturas SET inicio_vigencia=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 DAY), fim_vigencia=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) WHERE empresa_id=2;")
        try:
            op, _, body, _ = login('gestor-b@example.test')
            _, body, _ = request(op, 'pages/empresa/dashboard.php', {'csrf':token(body),'acao':'profissional','nome':'Expirado'})
            self.assertIn('assinatura ativa', body)
            self.assertEqual(sql("SELECT COUNT(*) FROM profissionais WHERE nome='Expirado';"), '0')
        finally:
            sql("UPDATE assinaturas SET inicio_vigencia=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY), fim_vigencia=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY) WHERE empresa_id=2;")

    def test_06_future_subscription_not_active(self):
        sql("UPDATE assinaturas SET inicio_vigencia=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY), fim_vigencia=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 DAY) WHERE empresa_id=2;")
        try:
            op, _, body, _ = login('gestor-b@example.test')
            _, body, _ = request(op, 'pages/empresa/dashboard.php', {'csrf':token(body),'acao':'servico','nome':'Futuro','preco':'10','duracao':'20'})
            self.assertIn('assinatura ativa', body)
            self.assertEqual(sql("SELECT COUNT(*) FROM servicos WHERE nome='Futuro';"), '0')
        finally:
            sql("UPDATE assinaturas SET inicio_vigencia=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY), fim_vigencia=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY) WHERE empresa_id=2;")


    def test_07_admin_company_creation_and_duplicate_rollback(self):
        op, _, body, _ = login('admin@example.test')
        csrf=token(body)
        data={'csrf':csrf,'nome':'Empresa C','slug':'empresa-c','gestor':'Gestor C','email':'gestor-c@example.test','senha':'uma-senha-forte-123'}
        _, body, _ = request(op, 'pages/superAdmin/dashboard.php', data)
        self.assertIn('Empresa cadastrada', body)
        _, body, _ = request(op, 'pages/superAdmin/dashboard.php', dict(data,slug='outra-empresa'))
        self.assertIn('Slug ou e-mail já cadastrado', body)
        self.assertEqual(sql("SELECT COUNT(*) FROM empresas WHERE slug='outra-empresa';"), '0')
        _, _, body, _ = login('gestor-c@example.test', 'uma-senha-forte-123')
        self.assertIn('Sem assinatura ativa', body)

    def test_08_concurrent_last_slot(self):
        clients=[]
        for _ in range(2):
            op, _, body, _=login('gestor-b@example.test')
            clients.append((op, token(body)))
        barrier=threading.Barrier(2)
        def submit(index):
            op, csrf=clients[index]
            barrier.wait(timeout=5)
            return request(op, 'pages/empresa/dashboard.php', {'csrf':csrf,'acao':'profissional','nome':f'Concorrente {index}'})[1]
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            results=list(pool.map(submit,range(2)))
        self.assertEqual(sum('Profissional cadastrado.' in body for body in results),1)
        self.assertEqual(sum('Limite de profissionais ativos' in body for body in results),1)
        self.assertEqual(sql('SELECT COUNT(*) FROM profissionais WHERE empresa_id=2 AND ativo=1;'), '1')

    def test_09_catalog_prices_and_personalized_contact(self):
        body = request(client(), '')[1]
        for plan in ('inicial', 'equipe', 'equipe_plus', 'personalizado'):
            self.assertIn(f'compra.php?plano={plan}', body)
        self.assertIn('Preço sob consulta', body)
        self.assertNotIn('49,90', body)
        self.assertEqual(request(client(), 'compra.php?plano=desconhecido')[0], 404)
        admin, _, body, _ = login('admin@example.test')
        route = 'pages/superAdmin/dashboard.php?tela=planos'
        _, body, _ = request(admin, route, {'csrf': token(body), 'acao': 'plano', 'oferta': 'inicial', 'preco': '77,80', 'ciclo': 'MENSAL'})
        self.assertIn('Versão de plano criada', body)
        self.assertIn('77,80', request(client(), '')[1])
        self.assertIn('77,80', request(client(), 'compra.php?plano=inicial')[1])

        class NoRedirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(self, *args, **kwargs):
                return None

        op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect)
        route = 'compra.php?plano=personalizado'
        csrf = token(request(op, route)[1])
        payload = {'csrf': csrf, 'nome': 'Pessoa Teste', 'empresa': 'Barbearia Teste', 'telefone': '11900001234'}
        self.assertIn('Confira', request(op, route, payload)[1])
        try:
            op.open(BASE + route, data=urllib.parse.urlencode(dict(payload, quantidade='8')).encode(), timeout=5)
            self.fail('O fluxo deveria redirecionar para o canal comercial.')
        except urllib.error.HTTPError as exc:
            self.assertEqual(exc.code, 303)
            target = urllib.parse.urlsplit(exc.headers['Location'])
            self.assertEqual(target.hostname, 'wa.me')
            self.assertIn('8 profissional', urllib.parse.parse_qs(target.query)['text'][0])
        self.assertEqual(sql('SELECT COUNT(*) FROM assinaturas;'), '2')

    def test_10_manual_subscription_and_downgrade(self):
        op, _, body, _ = login('admin@example.test')
        admin = 'pages/superAdmin/dashboard.php'
        csrf = token(body)
        plano = sql("SELECT id FROM planos WHERE nome='Inicial' ORDER BY id DESC LIMIT 1;")
        empresa = sql("SELECT id FROM empresas WHERE slug='empresa-c';")
        payload = {'csrf': csrf, 'acao': 'assinatura', 'empresa': empresa, 'plano': plano, 'dias': '30', 'status': 'ATIVA'}
        self.assertIn('Assinatura ativada', request(op, admin, payload)[1])
        self.assertEqual(sql(f"SELECT COUNT(*) FROM assinaturas WHERE empresa_id={empresa} AND status='ATIVA';"), '1')
        self.assertEqual(sql(f"SELECT COUNT(*) FROM logs_auditoria WHERE empresa_id={empresa} AND acao='ATIVAR_ASSINATURA';"), '1')
        gestor, _, body, _ = login('gestor-c@example.test', 'uma-senha-forte-123')
        self.assertIn('Profissional cadastrado.', request(gestor, 'pages/empresa/dashboard.php', {'csrf': token(body), 'acao': 'profissional', 'nome': 'Equipe C'})[1])
        sql(f"INSERT INTO profissionais (empresa_id,nome) VALUES ({empresa},'Segundo C');")
        self.assertIn('Desative 1', request(op, admin, payload)[1])
        self.assertEqual(sql(f"SELECT COUNT(*) FROM profissionais WHERE empresa_id={empresa};"), '2')

    def test_11_reservation_lifecycle_and_conflict(self):
        gestor, _, body, _ = login('gestor-a@example.test')
        csrf = token(body)
        portal = 'empresa-a/'
        agenda = 'pages/empresa/dashboard.php?tela=agenda'
        gestao = 'pages/empresa/dashboard.php?tela=horarios'
        dia = (datetime.now(ZoneInfo('America/Sao_Paulo')).date() + timedelta(days=2))
        semana = str((dia.weekday() + 1) % 7)
        self.assertIn('Expediente salvo.', request(gestor, gestao, {
            'csrf': csrf, 'acao': 'turno', 'dias[]': [semana], 'inicio': '09:00', 'fim': '17:00'
        })[1])
        prof = sql('SELECT id FROM profissionais WHERE empresa_id=1 AND ativo=1;')
        servico = sql('SELECT id FROM servicos WHERE empresa_id=1 LIMIT 1;')
        sql("INSERT INTO servicos (empresa_id,nome,preco_atual,duracao_minutos) VALUES (1,'Barba teste',20.50,15);")
        segundo = sql("SELECT id FROM servicos WHERE nome='Barba teste';")
        self.assertIn('Bloqueio adicionado.', request(gestor, gestao, {
            'csrf': csrf, 'acao': 'bloqueio', 'inicio': f'{dia}T09:00', 'fim': f'{dia}T10:00', 'motivo': 'Pausa de teste'
        })[1])
        visitante = client()
        dados = {
            'csrf': token(request(visitante, portal)[1]), 'acao': 'consultar',
            'profissional': prof, 'servicos[]': [servico, segundo], 'dia': str(dia)
        }
        _, body, _ = request(visitante, portal, dados)
        slots = re.findall(r'name="horario" value="([^"]+)"', body)
        self.assertTrue(slots, body[-2000:])
        self.assertEqual(slots[0], f'{dia} 13:00:00')
        self.assertEqual(slots[-1], f'{dia} 19:15:00')
        payload = dict(dados, acao='reservar', horario=slots[0], nome='Cliente HTTP', telefone='11900000000')
        status, body, url = request(visitante, portal, payload)
        self.assertEqual(status, 200)
        self.assertIn('Reserva confirmada', body)
        self.assertIn('R$ 60,40', body)
        caminho = url.removeprefix(BASE)
        chave = urllib.parse.parse_qs(urllib.parse.urlsplit(url).query)['chave'][0]
        self.assertEqual(sql(f"SELECT COUNT(*) FROM tokens_agendamento WHERE token_hash=SHA2('{chave}',256);"), '1')
        self.assertEqual(sql('SELECT SUM(duracao_aplicada_minutos) FROM agendamento_servicos;'), '45')
        self.assertIn('horário ficou indisponível', request(visitante, portal, dict(payload, horario=slots[1]))[1])
        self.assertIn('Cliente HTTP', request(gestor, f'{agenda}&dia={dia}')[1])
        self.assertNotIn('Cliente HTTP', request(login('gestor-b@example.test')[0], f'{agenda}&dia={dia}')[1])
        self.assertIn('período tem atendimentos', request(gestor, gestao, {
            'csrf': csrf, 'acao': 'bloqueio', 'inicio': f'{dia}T10:10', 'fim': f'{dia}T10:20'
        })[1])
        self.assertIn('Cancele ou conclua', request(gestor, 'pages/empresa/dashboard.php?tela=equipe', {
            'csrf': csrf, 'acao': 'profissional_estado', 'id': prof, 'estado': '0'
        })[1])

        outra_sessao = client()
        _, body, _ = request(outra_sessao, caminho)
        self.assertIn('Minha reserva', body)
        self.assertEqual(request(outra_sessao, caminho, {})[0], 419)
        csrf_reserva = token(body)
        consulta = {'csrf': csrf_reserva, 'acao': 'consultar', 'dia': str(dia)}
        body = request(outra_sessao, caminho, consulta)[1]
        self.assertIn('Confirmar novo horário', body)
        self.assertNotIn(f'name="horario" value="{slots[0]}"', body)
        self.assertIn(f'name="horario" value="{slots[1]}"', body)
        alteracao = dict(consulta, acao='remarcar', horario=slots[1], inicio_anterior=slots[0])
        self.assertIn('Agendamento remarcado', request(outra_sessao, caminho, alteracao)[1])
        self.assertIn('já foi remarcada', request(outra_sessao, caminho, alteracao)[1])
        self.assertEqual(sql('SELECT valor_total FROM agendamentos WHERE empresa_id=1 AND status="CONFIRMADO";'), '60.40')
        self.assertIn('Agendamento cancelado', request(outra_sessao, caminho, {'csrf': csrf_reserva, 'acao': 'cancelar'})[1])
        self.assertIn(slots[0], request(visitante, portal, dados)[1])

    def test_12_concurrent_booking(self):
        prof = sql('SELECT id FROM profissionais WHERE empresa_id=1 AND ativo=1;')
        servico = sql('SELECT id FROM servicos WHERE empresa_id=1 ORDER BY id LIMIT 1;')
        dia = (datetime.now(ZoneInfo('America/Sao_Paulo')).date() + timedelta(days=2))
        barrier = threading.Barrier(2)

        def submit(indice):
            op = client()
            csrf = token(request(op, 'empresa-a/')[1])
            barrier.wait(timeout=5)
            return request(op, 'empresa-a/', {
                'csrf': csrf, 'acao': 'reservar', 'profissional': prof, 'servicos[]': [servico],
                'dia': str(dia), 'horario': f'{dia} 14:00:00', 'nome': f'Concorrência {indice}', 'telefone': f'1190000000{indice + 1}'
            })[1]

        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            resultados = list(pool.map(submit, range(2)))
        self.assertEqual(sum('Reserva confirmada' in body for body in resultados), 1)
        self.assertEqual(sum('horário ficou indisponível' in body for body in resultados), 1)

    def test_13_professional_scope_and_cash(self):
        gestor, _, body, _ = login('gestor-a@example.test')
        csrf = token(body)
        prof = sql('SELECT id FROM profissionais WHERE empresa_id=1 AND ativo=1;')
        equipe = 'pages/empresa/dashboard.php?tela=equipe'
        self.assertIn('Profissional atualizado', request(gestor, equipe, {
            'csrf': csrf, 'acao': 'profissional', 'id': prof, 'nome': 'Barbeiro HTTP',
            'email': 'prof@example.test', 'senha': 'senha-forte-teste'
        })[1])
        reserva = sql("SELECT id FROM agendamentos WHERE empresa_id=1 AND status='CONFIRMADO' LIMIT 1;")
        sql(f"UPDATE agendamentos SET inicio_utc=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 HOUR),fim_utc=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 MINUTE) WHERE id={reserva};")
        dia = datetime.now(ZoneInfo('America/Sao_Paulo')).date()
        profissional, _, _, _ = login('prof@example.test', 'senha-forte-teste')
        route = f'pages/barbeiros/dashboard.php?dia={dia}'
        body = request(profissional, route)[1]
        self.assertIn('Barbeiro HTTP', body)
        dados = {'csrf': token(body), 'acao': 'atendimento', 'id': reserva}
        self.assertIn('Esse atendimento já mudou', request(profissional, route, dict(dados, status='CANCELADO'))[1])
        self.assertIn('Atendimento concluído.', request(profissional, route, dict(dados, status='CONCLUIDO'))[1])
        self.assertEqual(sql('SELECT COUNT(*) FROM financeiro_movimentacoes;'), '0')
        caixa = 'pages/empresa/dashboard.php?tela=caixa'
        body = request(gestor, caixa)[1]
        nonce = re.search(r'name="lancamento" value="([^"]+)"', body).group(1)
        self.assertIn('R$ 39,90', body)
        dados = {'csrf': csrf, 'acao': 'recebimento', 'id': reserva, 'forma': 'PIX', 'lancamento': nonce}
        self.assertIn('Recebimento registrado', request(gestor, caixa, dados)[1])
        self.assertIn('formulário já foi usado', request(gestor, caixa, dados)[1])
        self.assertEqual(sql('SELECT SUM(valor) FROM pagamentos_atendimentos;'), '39.90')
        self.assertEqual(sql('SELECT SUM(valor) FROM financeiro_movimentacoes;'), '39.90')

    def test_14_private_paths_and_assets(self):
        for rota in ('backend/conexao.php', 'docs/database.sql', 'tests/integration.py'):
            self.assertEqual(request(client(), rota)[0], 404)
        for rota in ('assets/painel.css', 'assets/interface.js', 'pages/login.php', 'pages/contratacao.php'):
            self.assertEqual(request(client(), rota)[0], 200)

    def test_15_branch_team_hours_and_conflict_across_locations(self):
        op, _, body, _ = login('gestor-a@example.test')
        csrf = token(body)
        units = 'pages/empresa/dashboard.php?tela=unidades'
        hours = 'pages/empresa/dashboard.php?tela=horarios'
        self.assertIn('Unidade criada', request(op, units, {
            'csrf': csrf, 'acao': 'unidade', 'nome': 'Unidade Centro', 'slug': 'centro', 'endereco': 'Rua Centro, 10'
        })[1])
        unidade = sql("SELECT id FROM unidades WHERE empresa_id=1 AND slug='centro';")
        prof = sql('SELECT id FROM profissionais WHERE empresa_id=1 AND ativo=1;')
        outra_prof = sql('SELECT id FROM profissionais WHERE empresa_id=2 AND ativo=1;')
        cid = sql('SELECT id FROM servicos WHERE empresa_id=1 ORDER BY id LIMIT 1;')
        self.assertIn('somente profissionais ativos desta barbearia', request(op, units, {
            'csrf': csrf, 'acao': 'unidade_equipe', 'unidade': unidade, 'equipe[]': [outra_prof]
        })[1])
        self.assertIn('Equipe da unidade atualizada', request(op, units, {
            'csrf': csrf, 'acao': 'unidade_equipe', 'unidade': unidade, 'equipe[]': [prof]
        })[1])
        dia = (datetime.now(ZoneInfo('America/Sao_Paulo')).date() + timedelta(days=2))
        semana = str((dia.weekday() + 1) % 7)
        self.assertIn('Expediente salvo', request(op, hours + '&unidade=' + unidade, {
            'csrf': csrf, 'acao': 'turno', 'unidade': unidade, 'dias[]': [semana], 'inicio': '11:00', 'fim': '18:00'
        })[1])
        visitante = client()
        branch = 'empresa-a/centro/'
        _, body, _ = request(visitante, branch)
        self.assertIn('Rua Centro, 10', body)
        self.assertEqual(request(client(), 'empresa-b/centro/')[0], 404)
        dados = {'csrf': token(body), 'acao': 'consultar', 'profissional': prof, 'servicos[]': [cid], 'dia': str(dia)}
        _, body, _ = request(visitante, branch, dados)
        slots = re.findall(r'name="horario" value="([^"]+)"', body)
        self.assertEqual(slots[0], f'{dia} 14:00:00')
        self.assertEqual(slots[-1], f'{dia} 20:30:00')
        payload = dict(dados, acao='reservar', horario=slots[0], nome='Reserva Unidade Centro', telefone='11900000006')
        self.assertIn('Reserva confirmada', request(visitante, branch, payload)[1])
        self.assertEqual(sql(f'SELECT COUNT(*) FROM agendamentos WHERE empresa_id=1 AND unidade_id={unidade};'), '1')
        self.assertIn('horário ficou indisponível', request(visitante, 'empresa-a/', payload)[1])
        self.assertIn('Unidade principal atualizada', request(op, units, {
            'csrf': csrf, 'acao': 'local_principal', 'unidade': '0', 'intervalo': '15'
        })[1])
        consultar = request(visitante, 'empresa-a/', dados)[1]
        self.assertNotIn(f'name="horario" value="{dia} 14:30:00"', consultar)
        self.assertIn(f'name="horario" value="{dia} 14:45:00"', consultar)
        self.assertIn('atendimentos em aberto', request(op, units, {
            'csrf': csrf, 'acao': 'unidade_estado', 'unidade': unidade, 'estado': '0'
        })[1])
        self.assertIn('atendimentos em aberto', request(op, units, {
            'csrf': csrf, 'acao': 'unidade_equipe', 'unidade': unidade
        })[1])
        path = f'pages/empresa/dashboard.php?tela=agenda&dia={dia}'
        self.assertIn('Reserva Unidade Centro', request(op, path + '&unidade=' + unidade)[1])
        self.assertNotIn('Reserva Unidade Centro', request(op, path + '&unidade=0')[1])

    def test_16_professional_own_blocks_bookings_profile_and_commission(self):
        profissional, _, body, _ = login('prof@example.test', 'senha-forte-teste')
        csrf = token(body)
        route = 'pages/barbeiros/dashboard.php'
        op, _, body, _ = login('gestor-a@example.test')
        prof = sql('SELECT id FROM profissionais WHERE empresa_id=1 AND ativo=1;')
        outra_prof = sql('SELECT id FROM profissionais WHERE empresa_id=2 AND ativo=1;')
        self.assertIn('Profissional atualizado', request(op, 'pages/empresa/dashboard.php?tela=equipe', {
            'csrf': token(body), 'acao': 'profissional', 'id': prof, 'nome': 'Barbeiro HTTP', 'comissao': '40'
        })[1])
        dia = (datetime.now(ZoneInfo('America/Sao_Paulo')).date() + timedelta(days=2))
        unidade = sql("SELECT id FROM unidades WHERE slug='centro' AND empresa_id=1;")
        branch = 'empresa-a/centro/'
        pausa = {'csrf': csrf, 'acao': 'bloqueio', 'inicio': f'{dia}T12:00', 'fim': f'{dia}T13:00', 'motivo': 'Minha pausa'}
        self.assertIn('Bloqueio pessoal adicionado', request(profissional, route + '?tela=disponibilidade', pausa)[1])
        cid = sql('SELECT id FROM servicos WHERE empresa_id=1 ORDER BY id LIMIT 1;')
        visitante = client()
        dados = {'csrf': token(request(visitante, branch)[1]), 'acao': 'consultar', 'profissional': prof, 'servicos[]': [cid], 'dia': str(dia)}
        for url in [branch, 'empresa-a/']:
            body = request(visitante, url, dados)[1]
            self.assertNotIn(f'name="horario" value="{dia} 15:00:00"', body)
        gerente_bloqueio = sql("SELECT id FROM bloqueios_agenda WHERE motivo='Pausa de teste';")
        self.assertIn('não está disponível para remoção', request(profissional, route + '?tela=disponibilidade', {
            'csrf': csrf, 'acao': 'remover_bloqueio', 'id': gerente_bloqueio
        })[1])
        dados = {
            'csrf': csrf, 'acao': 'reservar', 'profissional': outra_prof, 'unidade': unidade, 'servicos[]': [cid], 'dia': str(dia),
            'horario': f'{dia} 16:00:00', 'nome': 'Reserva pelo profissional', 'telefone': '11900000007'
        }
        self.assertIn('Agendamento confirmado', request(profissional, route, dados)[1])
        reserva = sql(f"SELECT id FROM agendamentos WHERE empresa_id=1 AND profissional_id={prof} AND inicio_utc='{dia} 16:00:00';")
        self.assertTrue(reserva.isdigit())
        self.assertEqual(sql(f'SELECT comissao_percentual FROM agendamentos WHERE id={reserva};'), '40.00')
        sql(f"UPDATE agendamentos SET status='CONCLUIDO' WHERE id={reserva};"
            f"INSERT INTO pagamentos_atendimentos (empresa_id,agendamento_id,valor,status,pago_em_utc) VALUES (1,{reserva},30,'PAGO',UTC_TIMESTAMP());"
            f"UPDATE profissionais SET comissao_percentual=60 WHERE id={prof};")
        body = request(profissional, route + '?tela=comissoes')[1]
        self.assertIn('R$ 12,00', body)
        self.assertIn('Reserva pelo profissional', body)
        self.assertIn('Perfil atualizado', request(profissional, route + '?tela=perfil', {
            'csrf': csrf, 'acao': 'perfil', 'nome': 'Barbeiro Editado', 'telefone': '11900000001'
        })[1])
        self.assertEqual(sql(f'SELECT nome FROM profissionais WHERE id={prof};'), 'Barbeiro Editado')

    def test_17_alerts_deduplicated_private_and_renewal_aware(self):
        sql("UPDATE assinaturas SET fim_vigencia=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 6 DAY) WHERE empresa_id=1 AND status='ATIVA';")
        env = {**os.environ, 'DB_NAME': DB}
        for _ in range(2):
            subprocess.run([PHP, str(ROOT/'scripts/processar_avisos_assinatura.php'), '--somente-painel'], env=env, check=True, capture_output=True)
        self.assertEqual(sql("SELECT COUNT(*) FROM avisos_assinatura WHERE empresa_id=1 AND faixa='SETE_DIAS';"), '1')
        op, _, body, _ = login('gestor-a@example.test')
        aviso = sql("SELECT id FROM avisos_assinatura WHERE empresa_id=1 AND faixa='SETE_DIAS';")
        pagina = 'pages/empresa/dashboard.php?tela=avisos'
        self.assertIn('Assinatura vence nos próximos 7 dias', request(op, pagina)[1])
        outro, _, corpo, _ = login('gestor-b@example.test')
        self.assertNotIn('Assinatura vence nos próximos 7 dias', request(outro, pagina, {
            'csrf': token(corpo), 'acao': 'ler_aviso', 'id': aviso
        })[1])
        self.assertEqual(sql(f'SELECT lido_em_utc IS NULL FROM avisos_assinatura WHERE id={aviso};'), '1')
        self.assertIn('0 avisos não lidos', request(op, pagina, {'csrf': token(body), 'acao': 'ler_aviso', 'id': aviso})[1])
        self.assertEqual(sql(f'SELECT lido_em_utc IS NULL FROM avisos_assinatura WHERE id={aviso};'), '0')

        sql("""INSERT INTO assinaturas (empresa_id,plano_id,status,inicio_vigencia,fim_vigencia)
            VALUES (1,1,'ATIVA',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 DAY),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 35 DAY));""")
        script = f"""require '{ROOT}/backend/conexao.php'; require '{ROOT}/backend/avisos.php';
            echo json_encode(despachar_avisos_assinatura('remetente@example.test', function () {{
                throw new Exception('Aviso antigo não deveria ser selecionado para envio.');
            }}));"""
        resultado = subprocess.check_output([PHP, '-r', script], text=True, env=env)
        self.assertIn('"encaminhados":0', resultado)
        self.assertIn('"falhas":0', resultado)
        self.assertEqual(sql(f'SELECT email_status FROM avisos_assinatura WHERE id={aviso};'), 'DESCARTADO')

    def test_18_notice_delivery_through_test_transport(self):
        sql("UPDATE assinaturas SET fim_vigencia=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 DAY) WHERE empresa_id=2 AND status='ATIVA';")
        env = {**os.environ, 'DB_NAME': DB}
        script = f"""require '{ROOT}/backend/conexao.php'; require '{ROOT}/backend/avisos.php';
            gerar_avisos_assinatura(2);
            $transporte = function ($destino, $titulo, $mensagem, $cabecalhos) {{
                return $destino === 'gestor-b@example.test' && str_contains($mensagem, 'Empresa B')
                   && $cabecalhos['From'] === 'remetente@example.test';
            }};
            echo json_encode(despachar_avisos_assinatura('remetente@example.test', $transporte));
            echo json_encode(despachar_avisos_assinatura('remetente@example.test', $transporte));"""
        resultado = subprocess.check_output([PHP, '-r', script], text=True, env=env)
        self.assertIn('"encaminhados":1', resultado)
        self.assertIn('"encaminhados":0', resultado)
        self.assertEqual(sql("SELECT COUNT(*) FROM avisos_assinatura WHERE empresa_id=2 AND email_status='ENVIADO';"), '1')

def main():
    global BASE, SERVER
    created=False
    try:
        subprocess.run([MYSQL,'-u','root','-e', f'CREATE DATABASE `{DB}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'], check=True)
        created=True
        schema=(ROOT/'docs/database.sql').read_text()
        schema=re.sub(r'CREATE DATABASE IF NOT EXISTS `saas_barbearia`\s+CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\s*USE `saas_barbearia`;', '', schema)
        subprocess.run([MYSQL,'-u','root',DB],input=schema,text=True,check=True)
        migration_env = {**os.environ, 'DB_NAME': DB}
        subprocess.run([PHP, str(ROOT/'scripts/migrar.php')], env=migration_env, check=True)
        subprocess.run([PHP, str(ROOT/'scripts/migrar.php')], env=migration_env, check=True)
        hashed=subprocess.check_output([PHP,'-r',"echo password_hash('test-password-123', PASSWORD_DEFAULT);"],text=True)
        sql(f"""INSERT INTO empresas (nome,slug) VALUES ('Empresa A','empresa-a'),('Empresa B','empresa-b');
INSERT INTO usuarios (empresa_id,nome,email,senha_hash,papel) VALUES (1,'Gestor A','gestor-a@example.test','{hashed}','gestor'),(2,'Gestor B','gestor-b@example.test','{hashed}','gestor');
INSERT INTO usuarios (nome,email,senha_hash,papel) VALUES ('Admin','admin@example.test','{hashed}','superadmin');
INSERT INTO planos (nome,preco,periodicidade,limite_profissionais) VALUES ('Teste',10,'MENSAL',1);
INSERT INTO assinaturas (empresa_id,plano_id,status,inicio_vigencia,fim_vigencia) VALUES (1,1,'ATIVA',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY)),(2,1,'ATIVA',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY));""")
        with socket.socket() as sock:
            sock.bind(('127.0.0.1',0)); port=sock.getsockname()[1]
        BASE=f'http://127.0.0.1:{port}/barbearia/'
        env=os.environ.copy(); env['DB_NAME']=DB; env['PHP_CLI_SERVER_WORKERS']='4'; env['BARBERFLOW_WHATSAPP']='5511999990000'
        SERVER=subprocess.Popen([PHP,'-S',f'127.0.0.1:{port}',str(ROOT/'tests/router.php')],cwd=ROOT,env=env,stdout=subprocess.DEVNULL,stderr=open('/tmp/barber-integration-server.log','w'),start_new_session=True)
        for _ in range(50):
            try:
                with urllib.request.urlopen(BASE,timeout=1): break
            except (OSError,urllib.error.URLError): time.sleep(.1)
        else: raise RuntimeError('Servidor de testes não iniciou')
        result=unittest.TextTestRunner(verbosity=2).run(unittest.defaultTestLoader.loadTestsFromTestCase(Integration))
        return 0 if result.wasSuccessful() else 1
    finally:
        if SERVER:
            os.killpg(SERVER.pid, signal.SIGTERM)
            try: SERVER.wait(timeout=5)
            except subprocess.TimeoutExpired: SERVER.kill(); SERVER.wait()
        if created:
            subprocess.run([MYSQL,'-u','root','-e',f'DROP DATABASE `{DB}`'],check=True)

if __name__ == '__main__':
    raise SystemExit(main())
