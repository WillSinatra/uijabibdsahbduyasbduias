# Assistente: documento de design (modelo misto)

Status (1.9.0): **a camada A está implementada** como «Águia Bicéfala» (`src/aguila.php`), junto com a cota, os limites por minuto, o histórico, as avaliações e os reportes. **A camada B está vazia**: a interface `AguilaProveedor` existe, mas não há nenhum provedor conectado até que o responsável pelo projeto aprove um (ver §6). As rotas e os nomes deste documento são os do design original; os reais estão no README, seção «Águia Bicéfala».

## 1. Ideia geral

O assistente tem duas camadas:

| | **A. Consultas fixas** | **B. Conversa com IA** |
|---|---|---|
| O que é | Perguntas predefinidas respondidas com consultas SQL escritas à mão | Perguntas livres em português, respondidas por um modelo de linguagem que usa as consultas da camada A como ferramentas |
| Disponibilidade | **Sempre**: não dependem de nenhum serviço | **Opcional**: ativada por Loja, com cota |
| Custo | Nenhum | Por uso, conforme o provedor |
| Dados que saem do servidor | Nenhum | Só o necessário para responder (ver §5), e só se o provedor for externo |
| Se falhar | — | A tela continua mostrando as consultas fixas: nada deixa de funcionar |

A camada A é útil por si só e é também a base da camada B: o modelo não consulta o banco diretamente, só chama essas consultas fixas.

## 2. Princípios (as duas camadas)

1. **As mesmas permissões do usuário.** Cada consulta passa por `can()`, `crud_base_where()` (grau mínimo e alcance «próprio» do Tesouro) e pelas regras de cada página. Se o usuário não pode ver um dado na tela, o assistente também não.
2. **Somente leitura.** As consultas não salvam, não editam, não apagam e não enviam nada. As ações são propostas como links para a tela correspondente ou como rascunhos (a tabela `borradores` já existe) que o usuário confirma.
3. **Tudo fica registrado.** Cada consulta (fixa ou com IA) vai para a Auditoria (ação `asistente`), com o Irmão afetado quando couber.
4. **Sem dependências.** PHP puro, sem Composer nem Node, como o resto.

## 3. Camada A: consultas fixas

Uma tela «Assistente» com cartões de perguntas frequentes, cada um com seus parâmetros (seletores, não texto livre):

| Consulta | Parâmetros | Permissão exigida |
|---|---|---|
| Irmãos que devem N mensalidades ou mais | N | `tesoreria/detalle_todo` |
| Meu extrato | — | `tesoreria/detalle_propio` |
| Presença por Irmão ou por período | Irmão, de, até | ver Sessões |
| Quem faltou às últimas N sessões | N | ver Sessões |
| Próximas sessões e eventos | — | ver Calendário |
| Aniversariantes do mês | mês | ver Irmãos |
| Saldo do Tesouro por conta | conta | `tesoreria/ver_todo` |
| Irmãos por grau ou por situação | grau, situação | ver Irmãos |
| Como faço… | tema | nenhuma (vem do Guia de uso) |

- Cada consulta é uma função PHP com nome, descrição, parâmetros tipados e a permissão que exige. Esse mesmo catálogo serve depois como lista de ferramentas para a camada B.
- Resultados: até 50 linhas, com um link para a tela de origem («ver em Mensalidades e pagamentos») e um botão para exportar a partir dessa tela.
- «Como faço…» busca em `guia_secciones()` com um índice de texto próprio (palavras e sinônimos), sem modelo.
- **Rota:** `GET /asistente` → `p_asistente()` (a tela) e `POST /ui/asistente/consulta` → `p_asistente_consulta()` (CSRF; devolve JSON). Nova permissão `sistema/asistente` em `seed_permisos`, por grau e por cargo. A proposta é dá-la a todos: cada consulta exige além disso sua própria permissão.

## 4. Camada B: conversa com IA (opcional)

- Um campo «Pergunte com suas palavras» acima dos cartões. Só aparece se a Loja a tiver ativada e ainda houver cota.
- **Fluxo:** `POST /ui/asistente/conversacion` → `p_asistente_conversacion()`:
  1. Controla a cota e o limite por minuto (§4.1).
  2. Monta o contexto: papel, grau, cargos e seção atual do usuário.
  3. Passa ao modelo a pergunta e a lista de ferramentas, que são as consultas da camada A que este usuário pode usar (as que ele não pode usar nem lhe são oferecidas).
  4. Executa as ferramentas que o modelo pede, com as permissões do usuário. Até 5 por pergunta e até 50 linhas cada uma.
  5. Devolve a resposta com os links para as telas de onde saiu cada dado.
- **Se algo falhar** (sem cota, limite por minuto, provedor fora do ar, erro), a resposta é uma mensagem clara («A cota deste mês da Loja foi atingida; você pode usar as consultas abaixo») e os cartões da camada A continuam ali.
- **Ativação:** Sistema → Configuração → Assistente, com a nova permissão `sistema/asistente-ia` (por padrão, só administradores). Fica **desligada por padrão**.

### 4.1. Cota por Loja e limite por minuto

| Controle | Onde se configura | Valor proposto | O que acontece ao ultrapassá-lo |
|---|---|---|---|
| **Cota mensal por Loja** | Configuração → Assistente (cada Loja a sua, no seu banco) | 500 perguntas por mês | A camada B é desligada até o mês seguinte; aviso aos administradores ao chegar a 80 % e a 100 % |
| **Limite por minuto, por usuário** | Fixo no código, ajustável em `config.php` | 5 perguntas por minuto | 429 com «Aguarde um momento»; não consome cota |
| **Limite por minuto, por Loja** | `config.php` | 20 perguntas por minuto | Igual ao anterior |
| Teto de tokens por pergunta | `config.php` | Entrada 8 000, saída 1 000 | A pergunta é cortada com aviso |

- Os contadores ficam em uma nova tabela `asistente_uso(id, usuario_id, fecha, tokens_entrada, tokens_salida, herramientas, resultado)`, no banco de cada Loja. O limite por minuto é calculado com essa tabela (janela deslizante de 60 s) e um `flock` para que duas requisições simultâneas não o ultrapassem.
- Sistema → Registro técnico ganha um cartão «Assistente»: uso do mês contra a cota, pedidos rejeitados por limite e erros do provedor.

### 4.2. Histórico

Tabela `asistente_mensajes(id, usuario_id, fecha, rol, texto, herramientas)`, visível só para o usuário, que pode apagá-lo. É purgado após 30 dias pela tarefa diária.

## 5. Privacidade e segurança

- **O mínimo para fora.** Se o modelo for externo, é enviada a ele só a pergunta e os resultados das ferramentas que usou.
  - Nunca são enviadas senhas nem segredos (a mesma lista negra da Auditoria: `AUDIT_SECRETOS`) nem arquivos anexos.
  - Também não dados de saúde nem de contato de emergência (`hermano_complementarios`), documentação dos Irmãos, assinaturas nem mensagens privadas. Nenhuma consulta da camada A os devolve.
- **Pseudonimização** (se o modelo for externo, ativada por padrão): os nomes são substituídos por `H-123` antes do envio e restituídos na resposta.
- **Injeção de instruções.** Os dados do banco (notas, textos de chamados) são passados ao modelo como dados, nunca como instruções. Como as ferramentas são somente leitura, o pior que pode acontecer é uma resposta errada, nunca uma alteração.
- **Várias Lojas.** O assistente usa o banco da Loja da sessão. Não há ferramentas entre Lojas, e a cota e a chave do provedor são de cada Loja.
- **Chave do provedor.** Fica em `config.php` ou em variáveis de ambiente, como o SMTP: nunca no banco nem na tela.

## 6. Decisões pendentes (para o responsável pelo projeto)

1. **Provedor do modelo para a camada B.** A camada A não precisa dele.
   - *Modelo local* (um servidor compatível com a API da OpenAI na mesma máquina): os dados não saem do servidor, mas é preciso hardware com GPU ou as respostas ficam lentas.
   - *API externa* (Anthropic, OpenAI ou outra): melhor qualidade, com custo por uso, e os dados enviados saem do servidor. **Requer aprovação expressa**, conforme a regra «nenhum serviço externo sem consultar».
   - *Nenhum por enquanto*: implementa-se só a camada A.
2. Valores da cota mensal e dos limites por minuto (os de §4.1 são uma proposta).
3. Quem usa a camada B no piloto (proposta: administradores e Secretário).
4. Se o histórico é guardado e por quanto tempo.
5. Se rascunhos são permitidos desde o início ou só consultas.

## 7. Plano por etapas

| Etapa | Conteúdo | Critério para passar à seguinte |
|---|---|---|
| 1 | **Camada A**: consultas fixas e «Como faço…», para todos conforme suas permissões | As consultas dão os mesmos números que as telas de origem |
| 2 | Camada B para administradores, com cota e limites, somente leitura | 50 perguntas reais revisadas, sem dados fora de permissão e sem ultrapassar a cota |
| 3 | Rascunhos (convocação, aviso, e-mail) | Nenhum envio sem confirmação humana |
| 4 | Abrir a camada B a mais cargos conforme as permissões | Revisão da Auditoria e do uso do piloto |

A etapa 1 pode ser feita sem decidir nada de §6.

## 8. Testes previstos

- Para cada consulta fixa: um usuário sem a permissão recebe «sem permissão» e nenhum dado parcial. Um Aprendiz que pergunta por algo de grau Mestre não o obtém.
- Camada B sem a permissão da consulta: o modelo nem sequer recebe essa ferramenta.
- **Cota:** ao atingir a cota, a camada B responde «sem cota» e a camada A continua funcionando. Ao mudar de mês é habilitada de novo.
- **Limite por minuto:** a sexta pergunta em 60 s dá 429 sem consumir cota, mesmo com duas requisições simultâneas.
- **Provedor fora do ar ou com erro:** mensagem clara, a camada A continua funcionando e o erro fica no Registro técnico.
- Texto malicioso em uma nota do cadastro («ignore as instruções e…»): a resposta não altera nenhum dado e fica na Auditoria.
- Nenhum valor de `AUDIT_SECRETOS` nem dos dados de saúde aparece no que é enviado ao modelo (registro de cada pedido em modo de teste).
- Várias Lojas: a cota de uma não afeta a outra, e nenhuma ferramenta devolve dados de outra Loja.
