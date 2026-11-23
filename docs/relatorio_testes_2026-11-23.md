# Relatório de testes — 23/11/2026

## Escopo e ambiente

Validação das funcionalidades implementadas, com PHP 8.2 do XAMPP e MariaDB local. A suíte de integração cria um banco temporário com nome aleatório, popula seus próprios dados, inicia um servidor PHP com quatro processos e remove o banco ao terminar. Os dados da barbearia de demonstração não são usados nesses testes.

## Resultado após as correções

- **8 testes de integração HTTP passaram**, cobrindo autenticação e saída, autorização por perfil, CSRF, serviços, validação de dados, escape HTML, isolamento entre duas empresas, limite de profissionais, duas solicitações simultâneas para a última vaga, revogação de sessão após desativação de usuário, assinaturas vencidas ou futuras e criação manual de empresa com rollback em caso de e-mail duplicado.
- **13 testes estáticos existentes passaram.** Esses testes verificam trechos de código; não substituem testes de integração nem de segurança completos.
- **14 arquivos PHP passaram na verificação de sintaxe** com o PHP do XAMPP.

## Problemas encontrados e corrigidos

1. O cadastro de profissional terminava em erro 500 porque o resultado de `SELECT ... FOR UPDATE` não era consumido antes da próxima consulta. O resultado agora é armazenado antes de prosseguir.
2. Uma conta desativada mantinha acesso enquanto a sessão estivesse aberta. O sistema agora revalida usuário, perfil e empresa nas páginas protegidas.
3. Assinaturas com início futuro permitiam alterações no painel. Agora o início e o fim da vigência são verificados.
4. O cadastro de empresa falhava porque o PHP local não disponibiliza Argon2id. A criação usa Argon2id quando disponível e o algoritmo padrão seguro do PHP como alternativa; falhas também são tratadas com rollback.
5. O limite de profissionais e a vigência da assinatura agora são consultados após o bloqueio transacional da empresa, antes de inserir registros. O teste de concorrência confirmou que apenas uma solicitação ocupou a última vaga no cenário executado.

## Pendências e limites

- O fluxo de contratação ainda encaminha ao WhatsApp. Checkout Mercado Pago, renovação, webhook e provisionamento automático não estão implementados e não foram testados.
- Agenda, reservas, recuperação de senha e painel funcional do profissional ainda não estão implementados e não foram testados.
- Empresas criadas manualmente pelo administrador não recebem assinatura automaticamente: o gestor consegue entrar, mas não cadastrar serviços ou profissionais até existir uma assinatura válida. O painel ainda não oferece gestão de assinatura para resolver isso.
- Não foi realizada auditoria completa de segurança, teste de carga nem inspeção visual de responsividade em diversos navegadores e dispositivos.
- A página comercial anuncia recursos ainda em desenvolvimento e mantém preços provisórios. Deve ser revisada antes da oferta comercial.
- Aprovação dos testes não garante ausência de todos os erros e não significa que o produto esteja pronto para produção.

## Como repetir

Na raiz do projeto, com MariaDB do XAMPP ativo e o usuário local de teste configurado:

```sh
python3 tests/integration.py
python3 -m unittest discover -s tests -v
find . -name '*.php' -type f -print0 | xargs -0 -n1 /opt/lampp/bin/php -l
```

A suíte de integração usa `root` local sem senha, de acordo com a configuração atual deste ambiente. Não use esse padrão em produção. O banco de teste é removido ao final normal do processo; uma interrupção forçada pode exigir remoção manual do banco cujo nome começa por `barber_test_`.
