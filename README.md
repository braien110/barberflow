# BarberFlow — Gestão de Barbearias

Sistema SaaS multiempresa em desenvolvimento, com foco em regras de negócio, controle de acesso e isolamento de dados.

## Tecnologias
PHP 8.2+, MySQL/MariaDB, HTML, CSS, JavaScript e Bootstrap.

## Funcionalidades
- Autenticação e autorização por perfil.
- Gestão de empresas, profissionais e serviços.
- Limites de profissionais conforme assinatura.
- Módulos de agenda, caixa e reservas presentes no código, sujeitos a validação.

## Estrutura
- `backend/`: regras de negócio e conexão.
- `pages/` e `views/`: interface.
- `docs/`: requisitos e esquema SQL.
- `tests/`: testes estáticos e de integração.

## Instalação local
1. Clone o repositório.
2. Configure PHP com mysqli e MySQL/MariaDB.
3. Crie um banco local e importe [docs/database.sql](docs/database.sql).
4. Configure DB_HOST, DB_USER, DB_PASSWORD e DB_NAME no ambiente.
5. Sirva a raiz do projeto e acesse index.php.

## Documentação e testes
- [Requisitos](docs/requisitos_sistema_saas_barbearia.md)
- [Relatório de testes](docs/relatorio_testes_2026-11-23.md)
- [Plano de evolução](docs/plano_evolucao_barberflow.md)

O relatório de 23/11/2026 registra 8 testes HTTP e 13 testes estáticos aprovados naquela revisão. Não certifica a versão atual.

**Status:** em desenvolvimento; não validado para produção. Não utilize credenciais de desenvolvimento em produção.
