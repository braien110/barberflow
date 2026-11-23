# BarberFlow | Diagnóstico e plano de evolução

Atualizado em 23/11/2026

A revisão seguinte adiciona a [área do barbeiro, unidades e avisos de vencimento](benchmark_barberflow.md), com migração e instruções de operação próprias.

## Situação inicial

O projeto era uma aplicação PHP com login para três perfis, cadastro manual de empresas, catálogo básico e um portal que listava os serviços de cada barbearia. A base de dados já previa clientes, agendas, financeiro, notificações e auditoria. O principal problema era a distância entre essa estrutura e o que uma barbearia realmente conseguia fazer pelas telas.

| Área | Diagnóstico | Entrega nesta revisão |
| --- | --- | --- |
| Experiência | Página comercial, login e painéis usavam estilos isolados. O gestor tinha formulários e listas em uma única página. | Identidade visual compartilhada, navegação por área, estados vazios, formulários com rótulos e painéis responsivos. |
| Agenda | Havia tabelas e regras documentadas, mas faltava o fluxo de disponibilidade e reserva. | Agenda diária, reserva pela barbearia e pelo portal, múltiplos serviços, expediente geral e individual, bloqueios, conclusão, cancelamento e remarcação pelo link privado. |
| Equipe e catálogo | A aplicação criava e listava cadastros ativos. | Edição, ativação e desativação, serviços por profissional, conta individual vinculada e agenda pessoal. |
| Clientes | O banco previa contatos por empresa. | Cadastro a partir da primeira reserva e consulta por nome ou telefone, com visitas concluídas. |
| Assinaturas | A criação de empresa dependia de operação direta no banco para ativar uma assinatura. A página de planos tinha valores fixos no código. | Catálogo versionado, ativação manual, vigência, consumo de vagas, suspensão e reativação da empresa, bloqueio de downgrade incompatível e auditoria. |
| Financeiro | As tabelas distinguiam pagamentos e caixa, mas faltava um fluxo operacional. | Caixa por mês, entradas e saídas manuais e registro do recebimento de atendimento concluído. |
| Testes | Os testes cobriam principalmente login, cadastro, isolamento e limite de profissionais. | Cenários HTTP para catálogo, assinatura, agenda, concorrência, link privado, acesso do profissional e caixa. |

## Fluxos entregues

1. **Preparar a barbearia.** O superadmin cadastra a empresa, cria ou seleciona as condições do plano e ativa a vigência. O gestor cadastra profissionais, serviços e expediente. A visão geral indica as configurações pendentes.
2. **Atender.** O cliente reserva pelo portal público ou o gestor reserva no painel. A reserva grava os valores e as durações dos serviços naquele momento. O profissional vinculado consulta somente a própria agenda e pode concluir seus atendimentos.
3. **Gerenciar a reserva.** O cliente salva o link individual após confirmar. Antes do início, pode cancelar ou escolher outro horário com o mesmo profissional. A remarcação preserva os dados e valores da reserva, valida conflitos e atualiza a vigência do link.
4. **Registrar o caixa.** O gestor registra movimentações avulsas e recebimentos já realizados. A conclusão de um serviço cria um atendimento a receber quando há saldo. A entrada é registrada somente quando o recebimento é confirmado no caixa.
5. **Evoluir a assinatura.** O superadmin pode criar outra versão comercial e ativá-la para uma empresa. Os contratos existentes continuam referenciando sua própria versão. O sistema bloqueia mudanças para um limite inferior ao número de profissionais ativos.

## Decisões desta implementação

- O sistema reutiliza o esquema de [database.sql](database.sql). Uma instalação com o esquema atual pode usar os fluxos sem uma migração de estrutura nem recadastro dos registros.
- Os planos padrão mantêm 1, 3 e 5 vagas. Um contrato personalizado recebe uma versão de plano com o limite negociado, a partir de 6. O catálogo público exibe os valores das versões padrão cadastradas. Quando um valor estiver indisponível, exibe preço sob consulta.
- A contratação segue por conversa com o comercial. O contato anterior serve de padrão e pode ser substituído com `BARBERFLOW_WHATSAPP`. Um valor vazio desabilita o botão de conversa no formulário. Os planos e os períodos de teste ficam sob decisão do superadmin.
- O expediente geral precisa ser configurado para abrir a agenda. Profissionais sem expediente próprio seguem o expediente geral. Com expediente próprio, a disponibilidade usa a interseção entre ambos. Uma seleção vazia de serviços por profissional habilita todos os serviços ativos.
- As reservas abrem em intervalos de 15 minutos, para hoje e até 60 dias adiante. A barra de horários considera a duração total. O fuso configurado na empresa é usado nas telas e os instantes são persistidos em UTC.
- Reservas, bloqueios e mudanças operacionais de agenda usam a mesma trava transacional por empresa. A solução cobre a corrida pela última vaga e a corrida pelo mesmo horário. A granularidade da trava pode ser revisada após medição de carga.
- Empresas suspensas ou sem vigência válida têm acesso de consulta aos dados do painel. O sistema bloqueia novas reservas e alterações operacionais. Links existentes mantêm a consulta e o cancelamento até o prazo aplicável.
- Os tokens públicos são aleatórios, têm validade até sete dias após o fim da reserva e são armazenados como SHA-256. O cliente copia o link no portal. O envio automático por WhatsApp ou e-mail faz parte da próxima etapa.
- O caixa é operacional. O registro vinculado a atendimento quita o saldo em aberto no momento do lançamento. Pagamento dividido pela interface, estornos e conciliação seguem no roteiro.

## Próximas etapas

| Prioridade | Entrega | Critério de aceite |
| --- | --- | --- |
| P0 | Preparar um piloto local com o fluxo completo | Configurar uma barbearia com um gestor, dois profissionais, expediente e serviços. Validar no celular uma reserva, remarcação, cancelamento, conclusão e recebimento do início ao fim. |
| P0 | Contas e proteção da operação | Recuperação de senha por link de uso único, troca de senha inicial, limites de tentativas para login e reservas públicas e revisão dos eventos de auditoria. |
| P0 | Publicação e operação | Definir ambiente de produção com HTTPS e usuário próprio de banco. Validar isolamento de arquivos, configurações de logs que preservem tokens, backup com restauração testada, observabilidade e política de retenção de dados. |
| P1 | Assinatura e cobrança | Depois da decisão sobre preços, ciclos e tolerância, integrar um provedor. Aprovação autenticada e idempotente do pagamento ativa a vigência. Renovação, falha, reembolso e mudança de plano têm fluxos explícitos. |
| P1 | Notificações e agenda do gestor | Integrar o canal oficial de mensagens para enviar o link de reserva e lembretes, com consentimento. Adicionar visão semanal, filtro por profissional e remarcação pelo balcão. |
| P1 | Caixa completo e exportação | Pagamentos parciais, estornos rastreáveis, conciliação e exportação de clientes, agenda e caixa. Definir permissões para operações financeiras. |
| P2 | Crescimento | Avaliar recorrência, encaixes, ocupação, ticket médio e indicadores de retorno com base no uso do piloto. |

## Executar e validar

- Use PHP 8.2 ou superior com `mysqli`, `mysqlnd` e `mbstring`, além do MySQL ou MariaDB com o esquema do projeto. O endereço local esperado é `/barbearia/`. No Apache, habilite a leitura de `.htaccess` e o módulo de reescrita. As configurações de banco são lidas de `DB_HOST`, `DB_USER`, `DB_PASSWORD` e `DB_NAME`.
- Em uma base **nova**, importe [database.sql](database.sql). Depois, execute a migração indicada no [guia de unidades e avisos](benchmark_barberflow.md). Use os acessos e cadastros atuais em bases existentes. O script [criar_acessos_teste.php](../scripts/criar_acessos_teste.php) é um provisionador de demonstração para ambientes de teste.
- Configure um plano no superadmin, vincule-o à barbearia, publique serviços e adicione um turno em **Horários**. O link **Portal de reservas** abre o endereço que pode ser compartilhado com os clientes.
- Execute `python3 -B tests/integration.py` em ambiente de desenvolvimento com o MariaDB do XAMPP. A suíte importa o esquema em uma base temporária, testa com HTTP e remove a base que criou. Para verificar sintaxe e arquivos essenciais, execute `python3 -B -m unittest discover -s tests -v`.
- As verificações cobrem integração local e inspeção visual da página inicial, do acesso e do portal público. Antes da publicação, falta validar a configuração do servidor definitivo e realizar os ensaios do piloto e de operação listados acima.

## Imagem da página pública

A imagem [barbearia-editorial.webp](../assets/barbearia-editorial.webp) foi gerada pelo ImageGen integrado e otimizada para a web. O texto usado para gerar a imagem foi o seguinte.

> Editorial photorealistic hero for a contemporary Brazilian barbershop management software website, vertical 4:5 composition. A skilled young Brazilian barber with short dark hair and a black work shirt focused on giving a seated male customer in a dark cape a clean fade, both around center-right. Stylish real neighborhood barbershop, warm amber practical lighting and deep espresso shadows, subtle side light reveals hands and facial features, cinematic but natural documentary photography, restrained warm palette, fine film grain. Frame waist up with space around the subjects. No text, logos or watermark.
