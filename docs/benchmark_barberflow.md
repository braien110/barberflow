# BarberFlow | Análise de concorrentes e implementação

Consulta às páginas oficiais em 23/11/2026. A comparação usa os recursos descritos pelos fornecedores.

| Produto | Recursos documentados | Aplicação no BarberFlow |
| --- | --- | --- |
| Trinks | Aplicativo profissional com agenda e carteira de comissões. A mesma conta acessa as unidades cadastradas. [Trinks Profissional](https://ajuda.trinks.com/aplicativo-trinks-profissional-central-de-ajuda) · [Cadastro de unidades](https://ajuda.trinks.com/como-cadastrar-uma-nova-unidade) | Painel do barbeiro com agenda e extrato mensal. Um gestor cadastra e acompanha as filiais dentro da própria empresa. |
| AppBarber | Agenda e comissões para o barbeiro. Jornada por profissional, lembretes automáticos, lista de espera e comissões por serviço ou produto. [Funcionalidades oficiais](https://www.appbarber.com.br/funcionalidades/index.html) · [Acesso profissional](https://appbarber-appbeleza.zendesk.com/hc/pt-br/articles/360001570471-Como-meus-profissionais-podem-usar-o-Aplicativo) | Bloqueios pessoais, agenda de trabalho e comissão calculada sobre os recebimentos vinculados aos atendimentos do barbeiro. |
| Booksy | Permissões graduadas. O nível básico limita a operação à própria agenda. Há permissões adicionais para equipe, clientes e caixa. [Permissões do Booksy Biz](https://support.booksy.com/hc/en-us/articles/16535688940946-How-do-I-manage-staff-permissions) | O profissional pode trabalhar na própria agenda e alterar seus dados. Empresa, equipe, assinatura e caixa ficam sob gestão dos perfis administrativos. |
| Fresha | Profissionais podem ser vinculados a vários locais da empresa. O produto também oferece agenda com lista de espera e atualizações automáticas. [Equipe em múltiplas unidades](https://www.fresha.com/help-center/knowledge-base/team/276-add-team-members-to-your-workspace) · [Agenda e notificações](https://www.fresha.com/help-center/knowledge-base/calendar) | Vínculos por unidade, portal específico, expediente próprio e prevenção de conflitos na agenda compartilhada. |

## Entrega

- **Barbeiro** tem agenda própria, reserva de balcão, cancelamento dos próprios horários futuros, conclusão de atendimento, bloqueios que valem nos locais em que atua, perfil, troca de senha e extrato de comissão. O gestor define a taxa em **Equipe**. A taxa é congelada em novas reservas. Para reservas anteriores à atualização, a estimativa usa a taxa atual e aparece identificada no extrato.
- **Unidades** têm link de reserva, endereço, contato, equipe e expediente. A agenda do gestor filtra por local. As filiais compartilham clientes, serviços, assinatura e fuso da empresa. Um profissional em várias filiais ocupa uma única vaga no plano. Desativar uma unidade ou remover uma pessoa da equipe exige resolver os atendimentos em aberto.
- **Deslocamento** pode ser configurado pelo gestor em **Unidades → Unidade principal → Editar dados da unidade**. O intervalo entre reservas consecutivas em locais diferentes pode ir de 0 a 120 minutos. O valor inicial é zero. Reservas já gravadas continuam no histórico.
- **Notificações** avisam os gestores ativos em janelas de sete dias, três dias, véspera, dia do vencimento e após vencer. Quando a rotina é executada pela primeira vez perto do prazo, emite apenas o aviso da janela corrente. Cada faixa é gravada uma vez por assinatura, vencimento e gestor. Uma renovação já cadastrada que cobre a virada impede novos alertas, e os pendentes desatualizados saem da fila de envio. O superadmin acompanha a operação em **Vencimentos**.

## Operação

1. Em uma instalação nova, importe [database.sql](database.sql). Em bases existentes, a [migração](migrations/20261123_unidades_profissionais_avisos.sql) adiciona tabelas e colunas. As agendas antigas pertencem à unidade principal por padrão.
2. Execute [migrar.php](../scripts/migrar.php) com as mesmas variáveis de banco da aplicação. O comando é reexecutável.

   ~~~sh
   /opt/lampp/bin/php /opt/lampp/htdocs/barbearia/scripts/migrar.php
   ~~~

3. A caixa de entrada é preenchida quando o gestor acessa o painel e também pode ser preenchida em segundo plano. Para gerar avisos sem e-mail, execute o comando abaixo.

   ~~~sh
   /opt/lampp/bin/php /opt/lampp/htdocs/barbearia/scripts/processar_avisos_assinatura.php --somente-painel
   ~~~

4. Para entrega por e-mail, configure um transporte de saída para o PHP CLI, um remetente autorizado em **BARBERFLOW_EMAIL_REMETENTE** e o endereço do aplicativo em **BARBERFLOW_URL_PUBLICA**, incluindo o caminho **/barbearia** quando aplicável. Agende o comando abaixo no servidor, com as mesmas configurações de banco e e-mail. A rotina retenta falhas explícitas de transporte até três vezes e evita repetir avisos aceitos pelo transporte.

   ~~~cron
   */15 * * * * /opt/lampp/bin/php /opt/lampp/htdocs/barbearia/scripts/processar_avisos_assinatura.php
   ~~~

## Próximas oportunidades observadas

1. **Lista de espera por serviço e unidade.** Aproveita cancelamentos oferecendo o horário liberado, com prazo de aceite e confirmação transacional.
2. **Lembretes de atendimento por canal.** Combina a caixa de notificações com histórico de entrega, consentimento e preferências do cliente.
3. **Comissão por serviço e fechamento de repasses.** Permite regras diferentes para corte e barba, e registra o pagamento da comissão separadamente do recebimento da reserva.
4. **Comparativo entre filiais.** Consolida ocupação, cancelamentos e recebimentos por local para o gestor.
