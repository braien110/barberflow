# Requisitos do Sistema — SaaS de Gestão para Barbearias

**Versão:** 1.0  
**Status:** especificação funcional para desenvolvimento  
**Base:** arquitetura revisada v2.0 e esquema `saas_barbearia_phpmyadmin.sql`  
**Tecnologias:** PHP 8.2+, MySQL 8+, HTML5, CSS3, JavaScript e Bootstrap 5.

## 1. Objetivo

Oferecer uma plataforma SaaS multi-tenant para barbeiros autônomos e barbearias com equipes, permitindo gerenciar profissionais, serviços, agenda, clientes, finanças e assinaturas. Cada empresa possui dados isolados e uma assinatura que determina **quantos barbeiros/profissionais ativos** pode manter.

## 2. Perfis de acesso

| Perfil | Responsabilidade |
|---|---|
| Superadministrador | Gerenciar empresas, catálogo de planos, assinaturas, liberações excepcionais e auditoria. |
| Gestor da barbearia | Configurar empresa, profissionais, serviços, horários, agendamentos e finanças, respeitando o plano. |
| Profissional (quando habilitado) | Consultar a própria agenda e executar ações autorizadas pelo gestor. |
| Cliente (sem login obrigatório) | Consultar serviços, escolher profissional e horário, solicitar e gerenciar a própria reserva por link seguro. |

**Distinção:** a quantidade de **profissionais ativos** é limitada pelo plano; contas de gestores e superadministradores não consomem vagas de barbeiro, a menos que o gestor também esteja cadastrado como profissional ativo. Ter acesso ao painel não implica automaticamente ser um profissional da agenda.

## 3. Planos comerciais e limite de barbeiros

| Código sugerido | Nome exibido | Limite de profissionais ativos | Contratação |
|---|---|---:|---|
| `INDIVIDUAL` | Inicial | **1** | Autoatendimento ou ativação pelo administrador. |
| `EQUIPE_3` | Equipe | **3** | Autoatendimento ou ativação pelo administrador. |
| `EQUIPE_5` | Equipe Plus | **5** | Autoatendimento ou ativação pelo administrador. |
| `PERSONALIZADO` | Sob consulta | **Negociado: acima de 5** | **Abre uma conversa com o atendimento/comercial**, sem contratação automática. |

**Preços e periodicidades:** serão definidos posteriormente pelo proprietário da plataforma; não presumir valores. O sistema pode disponibilizar mensal, trimestral e anual, desde que cada opção esteja configurada no catálogo. O plano personalizado não tem um limite fixo global: cada empresa recebe um limite contratado individualmente após negociação.

### RF-PL01 — Exibir os planos

A página de planos deve apresentar os três planos com contratação direta, destacar seus limites (1, 3 e 5 barbeiros) e exibir o quarto cartão **“Precisa de mais de 5 barbeiros? Fale conosco”**. Informar preço apenas quando cadastrado e disponível; não inventar preço. Layout responsivo e comparativo.

### RF-PL02 — Abrir conversa no plano personalizado

Ao clicar em **“Conversar sobre um plano personalizado”**, o sistema deve abrir o canal comercial configurado (preferencialmente WhatsApp oficial do SaaS, com alternativa de formulário de contato). A mensagem sugerida deve conter, quando disponíveis e com consentimento: nome da barbearia, quantidade desejada de profissionais e forma de contato. **Não criar automaticamente uma assinatura personalizada ao clicar.** Se o canal não estiver configurado, oferecer formulário ou mensagem de indisponibilidade, nunca um link quebrado.

### RF-PL03 — Cadastrar e alterar planos

O superadministrador pode cadastrar, ativar/desativar e atualizar planos e preços. Alterações em planos não devem reescrever retroativamente condições contratuais já vigentes; quando necessário, usar versão de plano ou registrar os termos contratados na assinatura.

### RF-PL04 — Aplicar o limite na inclusão/reativação

Antes de **criar um profissional ativo** ou **reativar um profissional inativo**, o backend deve verificar o limite efetivo da empresa e a quantidade atual de profissionais ativos. Se o limite for atingido, bloquear a operação e mostrar mensagem com o uso atual e opção de upgrade. **Nunca confiar apenas em validação JavaScript.**

Exemplos:
- Plano Inicial: 1 ativo; tentativa de ativar o segundo → bloqueada.
- Plano Equipe: até 3 ativos; tentativa de ativar o quarto → bloqueada.
- Plano Equipe Plus: até 5 ativos; tentativa de ativar o sexto → bloqueada.
- Plano Personalizado contratado para 12: até 12 ativos; tentativa de ativar o décimo terceiro → bloqueada.

**Regra de contagem:** profissionais com `ativo = 1` na tabela `profissionais` e pertencentes ao mesmo `empresa_id`. Profissionais inativos não consomem vagas; seu histórico deve ser preservado.

### RF-PL05 — Limite efetivo e assinatura

O limite deve ser obtido da assinatura vigente e válida da empresa. Para os planos padrão, usar `planos.limite_profissionais` (1, 3 ou 5). Para o personalizado, usar um **limite contratado por assinatura** (`assinaturas.limite_profissionais_contratado`, campo a adicionar) ou mecanismo equivalente auditável. Não interpretar `NULL` como “ilimitado” sem regra explícita: para plano personalizado, o limite contratado deve ser preenchido antes da ativação.

### RF-PL06 — Upgrade

Após confirmação da mudança de plano (e do pagamento, se aplicável), atualizar o limite efetivo e liberar novas ativações imediatamente. Registrar data, plano anterior, novo plano, operador e evento financeiro. Não criar barbeiros automaticamente: apenas liberar vagas.

### RF-PL07 — Downgrade

Se a empresa possui mais profissionais ativos do que o limite do plano de destino, **não excluir profissionais, agendamentos nem histórico**. A interface deve informar quantos precisam ser desativados e impedir a efetivação do downgrade até a adequação, ou agendar a mudança para o fim do ciclo conforme política comercial definida. Desativar profissional com agendamentos futuros exige remarcação ou cancelamento controlado, nunca exclusão silenciosa.

### RF-PL08 — Assinatura vencida ou suspensa

Aplicar a política de tolerância configurada. Restringir novas operações administrativas conforme o status da assinatura, mas preservar acesso necessário à renovação e exportação de dados, e não apagar agendamentos. A política da página pública deve ser explícita e comunicada à empresa.

### RF-PL09 — Concorrência na ativação

Duas requisições simultâneas não podem ultrapassar o limite. Validar e atualizar sob **transação**, serializando operações por empresa (por exemplo, bloqueio `SELECT ... FOR UPDATE` na linha de `empresas`), recalculando a contagem dentro da transação antes de ativar.

### RF-PL10 — Visibilidade do consumo

Exibir no painel: **“Barbeiros ativos: X de Y”**, nome do plano, situação da assinatura, renovação/vencimento e botão de upgrade. Para plano personalizado, mostrar o limite efetivamente contratado, não “ilimitado”.

## 4. Requisitos funcionais gerais

| ID | Requisito | Prioridade |
|---|---|---|
| RF-001 | Superadmin cadastra, suspende e consulta empresas, com auditoria. | MVP |
| RF-002 | Gestor autentica-se com senha protegida e sessão segura. | MVP |
| RF-003 | Dados e ações são isolados por `empresa_id` e autorização. | MVP |
| RF-004 | Gestor cadastra, edita e desativa profissionais, respeitando o plano. | MVP |
| RF-005 | Gestor cadastra serviços com preço, duração e disponibilidade por profissional. | MVP |
| RF-006 | Gestor configura horários gerais, horários individuais e bloqueios de agenda. | MVP |
| RF-007 | Cliente escolhe barbearia, serviços, profissional, data e horário disponível. | MVP |
| RF-008 | Um agendamento aceita vários serviços e preserva valores/durações contratados. | MVP |
| RF-009 | Sistema impede sobreposição de reservas confirmadas para o mesmo profissional, inclusive sob concorrência. | MVP |
| RF-010 | Cliente recebe link seguro para consultar/cancelar a própria reserva. | MVP |
| RF-011 | Gestor visualiza calendário e histórico de agendamentos. | MVP |
| RF-012 | Superadmin configura planos e associa assinaturas às empresas. | MVP |
| RF-013 | Sistema aplica limite de profissionais na criação e reativação. | MVP |
| RF-014 | Portal apresenta os planos 1/3/5 e botão de conversa para acima de 5. | MVP |
| RF-015 | Sistema registra pagamentos de clientes separadamente de serviços concluídos. | Posterior |
| RF-016 | Sistema registra receitas, despesas e relatórios financeiros. | Posterior |
| RF-017 | Sistema registra pagamentos de assinaturas e processa renovação. | Posterior |
| RF-018 | Sistema envia confirmações via WhatsApp e processa respostas autenticadas. | Posterior |
| RF-019 | Sistema oferece recorrência e solicitações de encaixe sob aprovação. | Posterior |
| RF-020 | Sistema oferece indicadores de clientes, cancelamentos, ticket médio e ocupação. | Posterior |

## 5. Regras de negócio de agenda

**RN-AG01:** o horário disponível é a interseção do funcionamento da empresa, expediente do profissional e ausência de bloqueios ou agendamentos conflitantes.  
**RN-AG02:** a duração total corresponde à soma das durações dos serviços selecionados, respeitando regras de intervalo configuradas.  
**RN-AG03:** a confirmação de um agendamento deve validar disponibilidade novamente dentro de uma transação que serialize reservas para o mesmo profissional.  
**RN-AG04:** solicitações de encaixe não ocupam automaticamente um horário confirmado; a aprovação deve revalidar conflitos.  
**RN-AG05:** desativar um profissional não apaga seu histórico e exige tratamento explícito dos agendamentos futuros.  
**RN-AG06:** horários são apresentados no fuso da empresa; instantes persistidos em UTC.  
**RN-AG07:** cancelar ou reagendar pelo portal público exige token seguro e com escopo restrito.

## 6. Requisitos não funcionais

| ID | Requisito | Critério |
|---|---|---|
| RNF-01 | Segurança de credenciais | `password_hash()` com Argon2id (quando disponível), HTTPS e cookies seguros. |
| RNF-02 | Banco de dados | InnoDB, chaves estrangeiras, índices, `DECIMAL` para valores e transações. |
| RNF-03 | Multi-tenant | Todas as consultas e relações de negócio validam empresa e permissões. |
| RNF-04 | Segurança web | PDO preparado, escape de saída HTML, CSRF e limitação de requisições. |
| RNF-05 | Privacidade | Coletar apenas dados necessários, estabelecer retenção e controles LGPD. |
| RNF-06 | Auditoria | Registrar alterações de plano, limite, assinatura, status e operações críticas. |
| RNF-07 | Responsividade | Interface utilizável em celular, tablet e desktop com Bootstrap 5. |
| RNF-08 | Recuperação | Backup automatizado, restauração testada e logs de erros sem segredos. |
| RNF-09 | Integrações | Webhooks autenticados, idempotência e segredos fora da pasta pública. |
| RNF-10 | Testabilidade | Testes automatizados para limites, concorrência, isolamento e agendamento. |

## 7. Impacto no banco de dados existente

O SQL existente **já possui** `planos`, `assinaturas` e `profissionais`, e `planos.limite_profissionais` aceita número positivo ou `NULL`. Não é necessário reconstruir o banco; é necessário ajustar o contrato de limites e popular o catálogo.

### 7.1 Alterações recomendadas

1. Inserir três planos padrão com `limite_profissionais` **1**, **3** e **5**; definir preços e periodicidades antes da publicação.
2. Inserir um plano **Personalizado / Sob consulta**; não disponibilizar checkout automático.
3. Adicionar à tabela `assinaturas` o campo nullable `limite_profissionais_contratado INT UNSIGNED`, preenchido obrigatoriamente para assinaturas personalizadas **na regra da aplicação** (ou com restrições adicionais adequadas).
4. Adicionar uma forma de configurar o contato comercial do SaaS (configuração protegida ou tabela `configuracoes_plataforma`) e, opcionalmente, uma tabela `solicitacoes_plano_personalizado` para registrar interessados, quantidade desejada, status e histórico de atendimento.
5. Registrar alterações de limites e planos nos logs de auditoria existentes, com operador, data e valores anterior/novo.
6. Considerar salvar na assinatura um retrato das condições comerciais contratadas (preço, periodicidade e limite) para preservar o histórico.

**Importante:** o arquivo SQL entregue anteriormente **não foi alterado por este documento**. Essas mudanças precisam ser aplicadas por uma migration/script SQL separado antes de desenvolver o fluxo personalizado.

### 7.2 Restrições de integridade

- Índices e FKs devem preservar o isolamento por `empresa_id`.
- O limite **não** deve ser implementado como `CHECK` contando linhas de outra tabela; a validação ocorre no backend sob transação.
- Uma empresa não deve ter duas assinaturas efetivas conflitantes para o mesmo instante; aplicar regra transacional de ativação.
- Uma assinatura personalizada só pode ser ativada após a negociação definir limite positivo superior a 5, conforme política aqui estabelecida.

## 8. Fluxos de interface

### 8.1 Gestor tenta cadastrar barbeiro além do limite

1. Gestor abre **Profissionais → Novo profissional**.
2. Backend consulta assinatura vigente e quantidade de profissionais ativos.
3. Se houver vaga, permite salvar e ativa o profissional.
4. Caso contrário, responde com erro de regra de negócio (ex.: HTTP 409) e apresenta: **“Seu plano permite até 3 barbeiros ativos. Você já utiliza as 3 vagas. Faça upgrade para adicionar mais profissionais.”**
5. A tela oferece **Ver planos** e, quando pertinente, **Falar com atendimento**.

### 8.2 Contratação do plano sob consulta

1. Interessado visualiza os cartões Inicial (1), Equipe (3), Equipe Plus (5) e Personalizado (mais de 5).
2. Clica em **Conversar com a equipe**.
3. Abre WhatsApp comercial ou formulário configurado, solicitando quantidade desejada de barbeiros.
4. Equipe comercial negocia condições e registra a proposta.
5. Superadmin define o limite contratado, registra condições e ativa a assinatura somente após a confirmação apropriada.
6. Gestor passa a poder ativar profissionais até o limite contratado.

## 9. Critérios de aceitação (testes)

| Caso | Resultado esperado |
|---|---|
| Plano Inicial com 0 ativos: cadastrar 1 | Permitido. |
| Plano Inicial com 1 ativo: cadastrar outro ativo | Bloqueado com mensagem e upgrade. |
| Plano Equipe com 2 ativos: cadastrar terceiro | Permitido. |
| Plano Equipe com 3 ativos: cadastrar quarto | Bloqueado. |
| Plano Equipe Plus com 4 ativos: cadastrar quinto | Permitido. |
| Plano Equipe Plus com 5 ativos: cadastrar sexto | Bloqueado. |
| Plano Personalizado contratado para 8: ativar nono | Bloqueado. |
| Profissional inativo é reativado com limite cheio | Bloqueado. |
| Duas ativações simultâneas para a última vaga | Apenas uma é efetivada. |
| Empresa A tenta cadastrar profissional na empresa B | Acesso negado. |
| Downgrade de 5 para 3 com 5 ativos | Não apaga dados; exige adequação ou mudança agendada. |
| Clicar em plano personalizado | Abre conversa/formulário; não cria assinatura automaticamente. |
| Plano personalizado sem limite contratado | Não pode ser ativado. |
| Aumentar plano de 1 para 3 após confirmação | Permite até 3 ativos sem alterar histórico. |

## 10. Ordem sugerida de implementação

**Etapa 1 — Fundação:** autenticação, empresas, usuários, autorização multi-tenant e estrutura MVC.  
**Etapa 2 — Planos e profissionais:** cadastro dos quatro planos, assinaturas manuais, limites 1/3/5, limite negociado e proteção transacional de ativação.  
**Etapa 3 — Agenda:** serviços, expedientes, bloqueios, disponibilidade, reservas e prevenção de conflitos.  
**Etapa 4 — Portal e comercial:** portal público, gestão de reservas, página comparativa de planos e conversa para o personalizado.  
**Etapa 5 — Financeiro e assinaturas:** pagamentos, caixa, cobrança e upgrades/downgrades automatizados.  
**Etapa 6 — Expansões:** WhatsApp, recorrência, encaixes e indicadores avançados.

## 11. Decisões ainda pendentes

- Definir os preços e ciclos de cobrança dos três planos padrão.
- Definir o número de WhatsApp ou formulário do atendimento comercial.
- Definir se haverá teste gratuito e por quantos dias.
- Definir regras de tolerância, suspensão e reativação de assinaturas.
- Definir se o downgrade ocorrerá imediatamente ou no fim do ciclo.
- Definir se recursos além do número de barbeiros serão diferenciados entre planos; **por enquanto, o único diferencial obrigatório é a quantidade de profissionais ativos**.

---

**Princípio central:** o limite é por **profissionais ativos da barbearia**, não por número de clientes, serviços ou agendamentos. Os planos padrão permitem **1, 3 ou 5**; acima disso, o interessado **conversa com o comercial**, e o limite final é definido na assinatura personalizada.
