<?php
// Guía de uso: contenido y páginas (centro, sección y tema con índice lateral).

// sección => [nombre, ícono, descripción, [tema => [título, ruta del sistema, resumen, [[subtítulo, html], …]]]]
function guia_secciones() {
    $app = e(cfg('app_name'));
    return [
    'logia' => ['Loja', 'logia', 'Dados da Loja, calendário, fatos relevantes, galeria, balanço e resoluções.', [
        'informacion' => ['Informações da Loja', 'logia/informacion', 'Onde se informam o nome, o número, o rito, o endereço e os dias de sessão.', [
            ['O que mostra', '<p>A ficha com os dados institucionais da Loja: nome, número, Oriente, rito, data de fundação, endereço do templo e dias de reunião. Esses dados aparecem no cabeçalho do sistema e nos documentos impressos.</p>'],
            ['Como editá-la', '<p>Se você tem permissão de edição, toque em <b>Editar informações</b>: abre-se uma página à parte (<code>/logia/informacion/editar</code>) com o formulário. Altere o que precisar e salve. A alteração fica registrada na Auditoria. O logo é trocado a partir da visualização, sem entrar na edição.</p>'],
        ]],
        'calendario' => ['Calendário', 'logia/calendario', 'Sessões, eventos e aniversários do mês em uma só visualização.', [
            ['Visualizações do calendário', '<p>O calendário mostra o mês completo. Cada dia lista as sessões convocadas, os eventos da Loja e os aniversários dos Irmãos. Com as setas você muda de mês e com <b>Hoje</b> volta ao mês atual.</p>'],
            ['Adicionar um evento', '<p>Toque em <b>+ Adicionar evento</b>, escolha a categoria (as categorias são administradas em Secretaria → Administração), a data, o horário e o local. Se marcar que é para todos, ele aparece no Início de cada Irmão.</p>'],
            ['Ver e editar um evento', '<p>Toque em um evento no calendário para abrir sua página, com data e hora, local, categoria, grau e descrição. Dali, quem tem permissão pode <b>Editar</b> ou <b>Excluir</b> o evento. Os eventos lançados à mão se somam ao que o calendário calcula sozinho (sessões, aniversários, aniversários de iniciação).</p>'],
            ['Filtros', '<p>No menu <b>⋮</b> você pode ocultar categorias para ver, por exemplo, só as sessões ou só os aniversários.</p>'],
        ]],
        'hechos-relevantes' => ['Fatos relevantes', 'logia/hechos-relevantes', 'A crônica da Loja: o que de importante aconteceu, com data e fotos.', [
            ['Para que serve', '<p>É o registro histórico da Loja: aniversários, visitas, iniciações, obras. Os fatos são mostrados em uma linha do tempo ordenada por data.</p>'],
            ['Registrar um fato', '<p>Toque em <b>+ Adicionar</b>, escreva um título, a data e o relato. Você pode anexar uma imagem; ela aparece no cartão do fato.</p>'],
            ['Buscar e filtrar', '<p>Use a busca para encontrar por título ou texto, e o menu <b>⋮</b> para filtrar por ano.</p>'],
        ]],
        'galeria' => ['Galeria', 'logia/galeria', 'Fotos da Loja organizadas por álbum.', [
            ['Criar um álbum', '<p>Toque em <b>Novo álbum</b>, informe o título, a data e, se quiser, uma descrição e uma imagem de capa. Ao salvar, o álbum se abre para você enviar as fotos.</p>'],
            ['Enviar fotos', '<p>Abra o álbum e toque em <b>Escolher fotos</b>: você pode selecionar várias de uma vez (até 40 por vez; JPG, PNG, GIF ou WebP de até 10 MB cada). As fotos se ampliam ao tocá-las e são percorridas com as setas.</p>'],
            ['Capa e legendas', '<p>No menu <b>⋮</b> de cada foto você pode usá-la como capa, escrever uma legenda ou excluí-la. Se o álbum não tem capa, é mostrada sua primeira foto.</p>'],
            ['Imagens anteriores', '<p>As imagens que estavam carregadas antes dos álbuns ficaram cada uma como um álbum com essa foto. Com <b>⋮</b> → <b>Agrupar as fotos anteriores</b> são reunidas as do mesmo dia em um álbum com o nome do evento ou da sessão dessa data (você pode alterá-lo antes de confirmar); cada foto conserva seu título como legenda. Na mesma página é possível <b>desfazer</b>: cada foto volta ao seu álbum original e as fotos enviadas depois ficam onde estão.</p>'],
        ]],
        'balance-anual' => ['Balanço anual', 'logia/balance-anual', 'Receitas e despesas do ano maçônico, por mês e por categoria.', [
            ['Como é calculado', '<p>O balanço considera os lançamentos do Tesouro do ano maçônico escolhido (o mês de início é definido em Configuração). Mostra totais por mês e por categoria, e o saldo final.</p>'],
            ['Baixar em PDF', '<p>Escolha o ano e toque em <b>Baixar PDF</b>. O arquivo tem o logo e os dados da Loja no cabeçalho, e todas as seções do balanço com seus indicadores e tabelas. Essa cópia leva as linhas de assinatura do Venerável Mestre e do Secretário, sem as assinaturas.</p>'],
            ['Versão oficial com assinaturas', '<p>Quem tem a permissão <b>Balanço oficial com assinaturas</b> (por padrão, o Venerável Mestre e o Secretário; muda-se em Permissões por cargo) vê também <b>PDF oficial com assinaturas</b>, que acrescenta as assinaturas digitalizadas. O PDF comum continua saindo sem assinaturas para todos. Cada download oficial fica na Auditoria.</p>'],
        ]],
    ]],
    'hermanos' => ['Irmãos', 'users', 'Quadro de Obreiros, cadastro, eleições, cargos, delegados e histórico maçônico.', [
        'cuadro-logico' => ['Quadro de Obreiros', 'hermanos/cuadro-logico', 'A relação da Loja com grau, situação e dados de contato.', [
            ['O que mostra', '<p>Uma linha por Irmão com matrícula, grau, cargo, situação e antiguidade. As cores de situação são configuradas em Secretaria → Administração.</p>'],
            ['Buscar, ordenar e filtrar', '<p>Escreva na busca para filtrar por nome ou matrícula. Toque no título de uma coluna para ordenar. Com o menu <b>⋮</b> você filtra por grau ou situação; os filtros ativos aparecem como etiquetas que você pode remover com <b>×</b>.</p>'],
            ['Importar e exportar', '<p>No menu <b>⋮</b> você pode exportar o quadro para CSV ou importá-lo de uma planilha. A importação mostra uma pré-visualização antes de salvar.</p>'],
        ]],
        'padron' => ['Cadastro', 'hermanos/padron', 'A ficha completa de cada Irmão.', [
            ['Adicionar ou editar um Irmão', '<p>A ficha se divide em seções: dados pessoais, dados maçônicos, contato e endereço. Os campos com <b>*</b> são obrigatórios. O índice <b>Neste formulário</b> leva você a cada seção.</p>'],
            ['Dar acesso ao sistema', '<p>Um Irmão do cadastro não tem usuário até que ele seja criado em Sistema → Usuários.</p>'],
            ['Escolher Irmãos desligados', '<p>Os seletores de Irmão mostram os vigentes. Para um registro histórico (por exemplo, um cargo de anos atrás) abra a busca e marque <b>Incluir baixas e O∴E∴</b>: somam-se os Irmãos com renúncia, quite placet, irradiados e os que passaram ao Oriente Eterno.</p>'],
        ]],
        'ficha' => ['Ficha do Irmão', 'hermanos/padron', 'Todos os dados de um Irmão em uma página somente leitura.', [
            ['Como chegar', '<p>No Cadastro, abra o menu <b>⋮</b> da linha e escolha <b>Ficha</b>. Cada Irmão pode ver a sua. No alto estão as abas Ficha, Dados complementares, Documentação, Assinatura, Histórico maçônico e, para a Tesouraria, Conta corrente.</p>'],
            ['O que mostra', '<p>Dados pessoais, maçônicos, de contato e endereço; o <b>trâmite de origem</b> (iniciação, filiação ou regularização, com link para o processo de Admissões ou Filiações quando existe), o contato de emergência e se há assinatura e documentação carregadas. Para alterar algo, <b>Editar dados</b>.</p>'],
        ]],
        'complementarios' => ['Dados complementares', 'hermanos/padron', 'Família, estudos e trabalho, saúde e contato de emergência.', [
            ['O que se informa', '<p>Estado civil, cônjuge, pais e filhos; escolaridade, título e local de trabalho; tipo sanguíneo, plano de saúde e observações de saúde; contato de emergência e idiomas.</p>'],
            ['Quem os edita', '<p>Quem edita o cadastro, e cada Irmão os seus. Vê-os quem vê o cadastro. Cada alteração fica na Auditoria com os campos modificados.</p>'],
        ]],
        'documentacion' => ['Documentação do Irmão', 'hermanos/padron', 'RG, certidões e diplomas anexados à ficha.', [
            ['Enviar um documento', '<p>Na aba <b>Documentação</b> escolha o tipo (documento de identidade, certidão de antecedentes, diploma de grau etc.), um título opcional e o arquivo: PDF, JPG, PNG, DOC ou DOCX de até 10 MB.</p>'],
            ['Quem os vê', '<p>Os documentos são guardados fora da pasta pública do site: só podem ser vistos ou baixados a partir desta tela, com a permissão <b>Documentação de Irmãos</b> (por padrão, a Secretaria e quem edita o cadastro) ou sendo o próprio Irmão. Cada vez que alguém vê ou baixa um documento, isso fica na Auditoria.</p>'],
        ]],
        'firma' => ['Assinatura digitalizada', 'hermanos/padron', 'A assinatura do Irmão para os documentos PDF.', [
            ['Carregar a assinatura', '<p>Na aba <b>Assinatura</b> envie uma imagem (PNG com fundo transparente ou JPG sobre fundo branco) ou desenhe-a com o mouse ou o dedo. Só a veem e a alteram o próprio Irmão e quem tem a permissão <b>Assinaturas de Irmãos</b> (por padrão, o Secretário e o Venerável Mestre).</p>'],
            ['Onde é usada', '<p>A versão oficial do Balanço anual em PDF termina com as assinaturas do Venerável Mestre e do Secretário em exercício; se carregaram sua assinatura, ela aparece sobre a linha. A cópia comum não a leva.</p>'],
        ]],
        'importar-gran-logia' => ['Importar o cadastro da Grande Loja', 'hermanos/importar/gran-logia', 'Carregar ou atualizar o cadastro a partir do arquivo oficial.', [
            ['Passo 1: o arquivo', '<p>No Cadastro, menu <b>⋮</b> → <b>Importar cadastro da Grande Loja</b>. Envie o arquivo em Excel (.xlsx) ou CSV.</p>'],
            ['Passo 2: as colunas', '<p>Para cada coluna do arquivo você escolhe a que dado do sistema ela corresponde. As habituais (Sobrenome e nome, Matrícula, Documento, Grau, datas de iniciação, elevação e exaltação, Situação) são reconhecidas sozinhas. Os graus podem vir como «M∴M∴», «Mestre Maçom» ou «3», e a situação como «Regular», «Baixa» ou «Oriente Eterno».</p>'],
            ['Irmãos que já estão', '<p>São reconhecidos pela matrícula ou, se não a têm, pelo documento. Você escolhe se são completados só os dados que faltam, se são substituídos pelos do arquivo ou se não são tocados. Um dado vazio no arquivo nunca apaga o que existe no sistema.</p>'],
            ['Passo 3: pré-visualização', '<p>Antes de salvar você vê quais linhas são inclusões, quais atualizam dados, quais ficam iguais e quais têm erros. Em cada atualização se vê, campo por campo, o valor que o cadastro tem hoje (riscado) e o que vem no arquivo. Ao confirmar, tudo é salvo junto e fica na Auditoria.</p>'],
        ]],
        'detalle-registros' => ['Detalhe de cargos, atividade e membros especiais', 'hermanos/cargos', 'Ver um registro completo sem entrar para editá-lo.', [
            ['Como chegar', '<p>Em Cargos, Atividade ou Membros Especiais, na visualização de registros, abra o menu <b>⋮</b> da linha e escolha <b>Ver detalhe</b>. O nome do Irmão leva à sua ficha. Em Cargos se indica se o cargo está vigente ou encerrado.</p>'],
        ]],
        'hoja-de-vida' => ['Histórico maçônico', 'hermanos/hoja-de-vida', 'A trajetória maçônica de um Irmão em uma página.', [
            ['O que inclui', '<p>Datas de iniciação, elevação e exaltação, cargos ocupados, presença, pranchas apresentadas e situação das mensalidades. Pode ser impresso.</p>'],
        ]],
        'elecciones' => ['Eleições', 'hermanos/elecciones', 'Registro das eleições de autoridades e seus resultados.', [
            ['Registrar uma eleição', '<p>Indique a data, o período e os cargos eleitos. Ao confirmar, os cargos ficam atribuídos a cada Irmão para esse período.</p>'],
        ]],
    ]],
    'tenidas' => ['Sessões', 'calendar-check', 'Convocações, sessões realizadas e presença.', [
        'convocatorias' => ['Convocações', 'tenidas/convocatorias', 'Convocar para uma sessão e avisar os Irmãos.', [
            ['Criar uma convocação', '<p>Escolha o tipo de sessão (são administrados em Secretaria → Administração), o grau, a data, a hora e a ordem do dia. A convocação aparece no Calendário e no Início.</p>'],
            ['Avisos', '<p>Se a seção tem avisos ativados em Configuração → Notificações, os Irmãos recebem a convocação no sino e, se o vincularam, pelo Telegram.</p>'],
        ]],
        'confirmar-asistencia' => ['Confirmar presença', 'tenidas/convocatorias', 'Responder se você vai a uma sessão e ver quem confirmou.', [
            ['Responder uma convocação', '<p>Em <b>Convocações</b>, abra a sessão (toque na data ou escolha <b>Ver convocação e respostas</b> no menu da linha). Em <b>Minha resposta</b> escolha <b>Vou</b>, <b>Não vou</b> ou <b>Talvez</b>, acrescente um comentário se quiser (por exemplo, que vai chegar tarde) e toque em <b>Enviar resposta</b>. Você também pode responder rapidamente pelo menu da linha.</p>'],
            ['Alterar a resposta', '<p>Você pode alterá-la quantas vezes quiser até o dia da sessão, inclusive. Depois, a resposta fica fixa.</p>'],
            ['Quem vê as respostas', '<p>A página da convocação mostra os contadores (Vou, Não vou, Talvez, Sem resposta) e a lista de convocados com sua resposta. Os comentários são vistos por quem administra as convocações e por cada autor do seu. Cada resposta ou alteração gera um aviso para o Secretário.</p>'],
            ['Atualizar convocados', '<p>Se depois de criar a convocação houve inclusões ou baixas no cadastro, toque em <b>Atualizar convocados</b> na página da convocação: a lista é recalculada com os Irmãos ativos do grau da sessão ou superior. As respostas já dadas são conservadas e os Irmãos recém-incluídos recebem o aviso da convocação.</p>'],
            ['Resumo em PDF', '<p>Com <b>Resumo em PDF</b> (na convocação, em Sessões realizadas ou em Resumo de Sessões) você baixa um arquivo com os convocados, suas respostas e, se a sessão já foi realizada, quem esteve presente, justificado ou ausente.</p>'],
        ]],
        'asistencia' => ['Presença', 'tenidas/realizadas', 'Registrar a presença e ver a porcentagem de cada Irmão.', [
            ['Registrar a presença', '<p>A partir de uma sessão realizada, marque presente, ausente ou justificado para cada Irmão e salve.</p>'],
            ['Resumo', '<p>Em <b>Resumo de presença</b> você vê a porcentagem do ano. Quem está abaixo do mínimo definido em Configuração aparece destacado.</p>'],
        ]],
    ]],
    'biblioteca' => ['Biblioteca', 'book', 'Documentos, pranchas e vídeos da Loja.', [
        'documentos' => ['Documentos', 'biblioteca/documentos', 'Regulamentos, atas e arquivos compartilhados.', [
            ['Enviar um documento', '<p>Toque em <b>+ Adicionar</b>, escolha a categoria, a classificação (que grau pode vê-lo) e o arquivo. Cada Irmão só vê os documentos do seu grau ou inferiores.</p>'],
        ]],
        'planchas' => ['Pranchas', 'biblioteca/planchas', 'Trabalhos apresentados pelos Irmãos.', [
            ['Registrar uma prancha', '<p>Indique o autor, o título, a data de leitura e o grau. Você pode anexar o texto em PDF ou Word.</p>'],
        ]],
    ]],
    'tesoreria' => ['Tesouraria', 'wallet', 'Tesouro, mensalidades e pagamentos, e inventário.', [
        'cuotas' => ['Mensalidades e pagamentos', 'tesoreria/administracion', 'Gerar mensalidades, registrar pagamentos e ver devedores.', [
            ['Gerar as mensalidades do mês', '<p>Com o valor e o vencimento da Configuração, o sistema gera uma mensalidade para cada Irmão ativo. Você pode gerá-las mês a mês.</p>'],
            ['Registrar um pagamento', '<p>Busque o Irmão, marque as mensalidades que ele paga e escolha a forma de pagamento. O pagamento entra automaticamente no Tesouro.</p>'],
        ]],
        'tesoro' => ['Tesouro', 'tesoreria/tesoro', 'Lançamentos de caixa da Loja.', [
            ['Lançamentos', '<p>Cada receita ou despesa tem data, categoria, descrição e valor. O saldo é calculado sozinho e alimenta o Balanço anual.</p>'],
            ['Visualizações', '<p>Acima do livro você escolhe como vê-lo: <b>Lista</b> (todos os lançamentos com filtros), <b>Por conta</b> (saldo inicial, receitas, despesas e saldo final de cada conta no período que escolher), <b>Por mês</b> (resultado e saldo acumulado de cada mês do ano, e totais por categoria) e <b>Por Irmão</b> (só para a Tesouraria: mostra o total de cada Irmão).</p>'],
            ['Comprovantes', '<p>No menu <b>⋮</b> de cada lançamento, <b>Comprovante</b> abre uma página com os dados do lançamento e seu comprovante (foto ou PDF): ele é visto ali mesmo e pode ser anexado, substituído ou removido. Pelo celular você pode tirar uma foto do recibo. Todos os comprovantes são guardados fora da pasta pública do site: quem os abre são os que têm <b>Detalhe de tudo</b>, e cada Irmão os seus com <b>Detalhe próprio</b>. Cada consulta fica na Auditoria.</p>'],
            ['Quem vê e quem lança', '<p>O Tesouro tem sete permissões próprias, por grau e por cargo: <b>Ver tudo</b> (o livro completo e as visualizações por conta e por mês), <b>Ver próprio</b> (só os lançamentos do próprio Irmão: a listagem se chama «Meus lançamentos do Tesouro»), <b>Detalhe de tudo</b> (abrir qualquer lançamento, seu comprovante e a conta corrente de qualquer Irmão), <b>Detalhe próprio</b> (o mesmo, só o seu), <b>Adicionar</b>, <b>Editar</b> e <b>Excluir</b>. Por padrão: Aprendizes, Companheiros e Mestres, só o próprio; o Venerável Mestre, Tesoureiro e Tesoureiro Adjunto, tudo; Subtesoureiro, ver, detalhe e adicionar; Arquiteto Revisor, ver e detalhe de tudo, sem alterar nada.</p>'],
        ]],
        'cuenta-corriente' => ['Conta corrente de um Irmão', 'tesoreria/tesoro?vista=hermano', 'Débitos, pagamentos e saldo de cada Irmão, vistos pela Tesouraria.', [
            ['Quem a vê', '<p>Cada Irmão vê a sua na própria ficha (aba <b>Conta corrente</b>), com o comprovante de cada pagamento, se tiver a permissão do Tesouro <b>Detalhe próprio</b>. A dos demais só é vista por quem tem <b>Detalhe de tudo</b> (por padrão, o Venerável Mestre, o Tesoureiro, o Tesoureiro Adjunto, o Subtesoureiro e o Arquiteto Revisor). Se alguém abre o endereço da conta de outro Irmão sem essa permissão, vê «Sem permissão».</p>'],
            ['Como chegar', '<p>Em Tesouro → <b>Por Irmão</b>, menu <b>⋮</b> → <b>Conta corrente</b>; também pela ficha do Irmão ou pelo Cadastro.</p>'],
            ['O que mostra', '<p>Todos os débitos (mensalidades e cobranças extraordinárias) e pagamentos ordenados por data, com o saldo depois de cada um, e um link para o lançamento do Tesouro de cada pagamento. À parte são listados outros lançamentos do Tesouro associados ao Irmão que não são mensalidades. Com <b>Registrar pagamento</b> você vai para Mensalidades e pagamentos.</p>'],
        ]],
    ]],
    'hospitalia' => ['Hospitalaria', 'heart', 'Tronco de Beneficência e ações filantrópicas.', [
        'beneficencia' => ['Tronco de Beneficência', 'hospitalia/beneficencia', 'O que foi arrecadado em cada sessão e seu destino.', [
            ['Registrar o tronco', '<p>Informe a data da sessão e o valor arrecadado. Os destinos são registrados como ações filantrópicas.</p>'],
        ]],
    ]],
    'secretaria' => ['Secretaria', 'folder', 'Admissões, filiações, catálogos e correspondência.', [
        'admisiones' => ['Admissões', 'secretaria/admisiones', 'O processo completo de um candidato: proposta, sindicâncias, votações e iniciação.', [
            ['Adicionar um candidato', '<p>Toque em <b>+ Adicionar candidato</b> e preencha dados pessoais, contato, endereço e o processo de admissão (quem o apresenta e a data da proposta). Você pode anexar a proposta assinada.</p>'],
            ['Sindicâncias e votações', '<p>No menu da linha, escolha <b>Sindicâncias e votações</b>. Ali você designa os Irmãos que fazem as sindicâncias, registra a opinião deles e informa o resultado de cada votação. A tabela mostra o andamento (por exemplo, 2/3 sindicâncias).</p>'],
            ['Situações', '<p>Cada candidato tem uma situação: Em andamento, Próximo a iniciar, Iniciado, Rejeitado etc. As situações e suas cores são configuradas em Secretaria → Administração → Situação de Admissão.</p>'],
            ['Iniciar', '<p>Quando o candidato é iniciado, use <b>Iniciar</b> na linha: cria-se sua ficha no cadastro com os dados já informados.</p>'],
        ]],
        'afiliaciones' => ['Filiações', 'secretaria/afiliaciones', 'Irmãos que chegam de outra Loja.', [
            ['Adicionar uma filiação', '<p>Informe os dados maçônicos (matrícula, Loja de origem, datas de iniciação, elevação e exaltação), os pessoais e de contato, e a situação da candidatura.</p>'],
            ['Incorporar ao cadastro', '<p>Quando a filiação é aprovada, escolha <b>Incorporar ao cadastro</b> no menu da linha para criar sua ficha.</p>'],
        ]],
        'administracion' => ['Administração', 'secretaria/administracion', 'Os catálogos que o resto do sistema usa.', [
            ['O que são os catálogos', '<p>São as listas que aparecem nos formulários: tipos de sessão, categorias de documentos e de eventos, tipos de delegado, cargos e as situações de admissão e filiação. Cada cartão mostra quantos registros tem.</p>'],
            ['Cores de situação', '<p>As situações de admissão e filiação têm uma cor de linha e uma cor de texto. Essa cor é a que você vê na etiqueta de situação de cada lista.</p>'],
            ['Catálogos somente leitura', '<p>Tipos de situação e Membros especiais são fixos: o sistema depende deles e não podem ser modificados.</p>'],
        ]],
    ]],
    'sistema' => ['Sistema', 'settings', 'Usuários, permissões, auditoria, notificações e configuração.', [
        'usuarios' => ['Usuários', 'sistema/usuarios', 'Quem pode entrar e com que senha.', [
            ['Criar um usuário', '<p>Toque em <b>+ Adicionar usuário</b>, escolha o Irmão do cadastro e seu e-mail de acesso. O sistema gera uma <b>senha temporária</b> que é mostrada uma única vez: passe-a ao Irmão. Ao entrar, ele deverá escolher uma senha própria.</p>'],
            ['Redefinir a senha', '<p>Se alguém esqueceu a senha, escolha <b>Redefinir senha</b> no menu da linha. Gera-se uma senha temporária que é mostrada <b>uma única vez</b>: copie-a e entregue-a ao Irmão pessoalmente ou por um meio seguro. Ao entrar com ela, o sistema exige que ele escolha uma senha própria antes de fazer qualquer outra coisa. O Irmão recebe também um e-mail avisando que sua senha foi redefinida (sem a senha), e a redefinição fica na Auditoria.</p>'],
            ['Perdeu o celular da autenticação em dois fatores', '<p>Primeiro, que use um dos seus <b>códigos de recuperação</b> no lugar do código do aplicativo. Se também não os tiver, edite o usuário e marque <b>Desativar a autenticação em dois fatores</b>; depois ele a ativa de novo em Meu perfil.</p>'],
            ['Ativar e desativar', '<p>Um usuário desativado não pode entrar, mas seu histórico é conservado.</p>'],
        ]],
        'permisos' => ['Permissões', 'sistema/permisos-grado', 'O que cada grau e cada cargo pode ver e editar.', [
            ['Como funcionam', '<p>As permissões se somam: um Irmão pode fazer o que seu grau permite <b>mais</b> o que seus cargos permitem. Por exemplo, um Mestre que é Tesoureiro vê o que os Mestres veem e além disso edita a Tesouraria.</p>'],
            ['Alterar uma permissão', '<p>Entre em Permissões por grau ou por cargo e escolha a seção: cada uma tem sua própria página (por exemplo <code>/sistema/permisos-cargo/tesoreria/tesoro</code>), que você pode salvar como favorito. Ative <b>Ver</b> ou <b>Editar</b> para cada linha. Ativar Editar ativa também Ver. Cada alteração fica na Auditoria com as permissões anteriores e as novas.</p>'],
            ['O que não se vê', '<p>Quem não tem permissão para uma seção não a vê no menu, e se abrir o endereço direto recebe «Sem permissão». Além disso, cada sessão, documento, prancha, vídeo, evento e resolução tem um <b>grau</b>: só o veem os Irmãos desse grau ou superior (um Aprendiz não vê as pranchas nem as sessões de Companheiro ou de Mestre, nem consegue baixar seus arquivos).</p>'],
            ['Permissões por cargo, por padrão', '<p><b>Venerável Mestre</b>: tudo. <b>Tesoureiro</b> (e Tesoureiro Adjunto, Subtesoureiro, Arquiteto Revisor): o Tesouro completo, Mensalidades e pagamentos, Inventário e Administração; o Tesoureiro maneja também o Tronco de Beneficência. <b>Hospitaleiro</b>: Tronco de Beneficência e Ações Filantrópicas. <b>Secretário</b>: Secretaria, Cadastro, Sessões e Irmãos. <b>Orador</b>: Pranchas e Resoluções. <b>Bibliotecário</b>: a Biblioteca. <b>Mestre de Cerimônias</b>: Convocações, Sessões realizadas e Calendário. <b>Primeiro e Segundo Vigilante</b>: recebem as Pranchas e consultam o Resumo de Sessões e a Atividade. <b>Primeiro e Segundo Experto</b>: consultam Convocações e Sessões realizadas. <b>Guarda do Templo</b>: consulta Sessões realizadas. Todo o resto do Tesouro e do Tronco fica fora do alcance de quem não tem o cargo. Cada Loja pode mudar isto em Permissões por cargo.</p>'],
            ['Tesouro', '<p>O Tesouro não tem Ver e Editar, e sim sete permissões (ver tudo ou próprio, detalhe de tudo ou próprio, adicionar, editar e excluir), em uma tabela por grau ou por cargo. Ativar <b>Ver próprio</b> ativa também <b>Detalhe próprio</b>. Ver <a class="ul" href="' . e(url('guia-de-uso/tesoreria/tesoro')) . '">Tesouro</a>.</p>'],
            ['Se outra pessoa alterou o mesmo', '<p>As permissões, a Configuração e os avisos de cada seção lembram como estavam quando você abriu a página. Se nesse meio-tempo outra pessoa salvou alterações, ao salvar nada é sobrescrito: aparece «Outra pessoa alterou estes dados enquanto você os tinha abertos». Recarregue a página, revise os valores atuais e refaça sua alteração.</p>'],
            ['Restaurar', '<p>Com <b>Restaurar todas as permissões</b> você volta à configuração inicial. Não é possível desfazer.</p>'],
        ]],
        'auditoria' => ['Auditoria', 'sistema/auditoria', 'O registro de tudo o que foi feito no sistema.', [
            ['O que se registra', '<p>Cada inclusão, alteração, exclusão, acesso e exportação, com a data, o usuário, a seção e uma descrição.</p>'],
            ['Antes e depois', '<p>Toque na data ou em <b>Ver detalhe</b> para abrir a página do evento. Nas alterações se vê uma tabela com cada campo que mudou: o valor anterior (riscado) e o novo. Nas exclusões se vê o registro tal como estava ao excluí-lo. Os eventos com essa informação levam a etiqueta <b>antes/depois</b>. Os eventos anteriores à versão 1.7.0 só têm os dados salvos.</p>'],
            ['Navegador e Irmão afetado', '<p>Cada evento guarda o endereço IP e o navegador de onde foi feito, e o <b>Irmão afetado</b>: aquele a quem a alteração se refere (o titular de um lançamento do Tesouro, o Irmão de um cargo, o dono de uma conta), mesmo que outra pessoa a tenha feito. Também ficam os acessos, os acessos com falha (com o e-mail tentado, nunca a senha), as saídas da sessão, as redefinições de senha, as alterações da autenticação em dois fatores, a vinculação e os testes do Telegram e as trocas de Loja.</p>'],
            ['O que nunca é guardado', '<p>As senhas e seus hashes, o segredo da autenticação em dois fatores, os códigos de recuperação, os links de verificação de e-mail, o token do Telegram e a senha do e-mail de saída nunca são guardados na Auditoria: em seu lugar aparece «(alterado)».</p>'],
            ['Filtrar', '<p>Por padrão são mostrados os últimos 30 dias. Em <b>⋮</b> você muda o intervalo de datas ou filtra por seção, ação ou <b>Irmão afetado</b>. Com <b>Limpar</b> você remove todos os filtros. No detalhe, <b>ver sua atividade</b> filtra pelo usuário.</p>'],
            ['Exportar', '<p><b>⋮ → Exportar CSV</b> baixa os eventos com os filtros aplicados, incluídos os valores anteriores. Para integrações, <code>/sistema/auditoria/datos</code> devolve o mesmo em JSON, em páginas (<code>?p=</code>, <code>?per=</code> até 200).</p>'],
        ]],
        'notificaciones' => ['Notificações', 'sistema/notificaciones', 'Avisos do sistema e como configurá-los.', [
            ['O sino', '<p>O número do sino conta os avisos que chegaram desde a última vez que você o abriu: ao abri-lo ele se apaga, e os que você ainda não tocou continuam destacados. Com o <b>×</b> você remove um aviso do painel (fica no histórico como lido). Enquanto a aba está visível, o número se atualiza sozinho a cada 30 segundos (o mesmo vale para o ícone de Mensageria); com a aba em segundo plano nada é consultado. Em Notificações você vê o histórico completo; os administradores veem também todos os envios, com destinatário, canal e status.</p>'],
            ['Configurar avisos por seção', '<p>Em Configuração → Notificações você escolhe uma seção. Cada uma tem sua página com: <b>inclusões, alterações e exclusões</b> (nas listagens) e a partir de que grau se avisa; os <b>eventos próprios</b> da seção (por exemplo, em Convocações: nova convocação e resposta de presença; em Mensalidades e pagamentos: pagamento registrado; na Central de ajuda: novo chamado e resposta), que podem ser desligados um por um; e os <b>canais</b>: o sino sempre, o Telegram (para quem o vinculou) e o e-mail.</p>'],
            ['A quem se avisa', '<p>Na mesma página você escolhe os destinatários, que se somam: <b>por grau</b> (a partir de que grau; «Nenhum por grau» para não usar o grau), <b>por cargo</b> (marque um ou vários: por exemplo, só o Tesoureiro e o Venerável Mestre), <b>o Irmão afetado</b> (o titular do registro, como o Irmão de um lançamento do Tesouro: recebe o link para o que é seu) e <b>e-mails extras</b> (até 10 endereços que não são usuários, por exemplo o escritório de contabilidade; recebem só o e-mail). Quem fez a alteração não avisa a si mesmo.</p>'],
            ['Avisos por e-mail', '<p>Se você liga o canal E-mail em uma seção, cada aviso sai também por e-mail com seu modelo (a convocação usa «Convocação para sessão», o pagamento usa «Pagamento registrado» e o resto «Aviso do sistema»). Os textos são editados em Sistema → Modelos de e-mail.</p>'],
            ['Aviso geral', '<p>No menu <b>⋮</b>, um administrador pode enviar um aviso a todos os Irmãos ou só a certos graus.</p>'],
        ]],
        'avisos-correo' => ['Modelos de e-mail', 'sistema/avisos-correo', 'Os textos dos e-mails automáticos.', [
            ['Quais e-mails existem', '<p>Convocação para sessão, lembrete de mensalidade, pagamento registrado, mensagem de aniversário, aviso do sistema e os de segurança da conta (senha redefinida e troca de e-mail). Cada um diz quando é enviado.</p>'],
            ['Editar um texto', '<p>Escolha o e-mail, altere o assunto ou o texto e toque em <b>Salvar</b>. As palavras entre chaves, como <code>{nombre}</code> ou <code>{fecha}</code>, são substituídas ao enviar; toque em uma variável para inseri-la onde está o cursor. À direita você vê uma pré-visualização com dados de exemplo. Se usar uma variável que esse e-mail não conhece, ou faltar uma obrigatória (por exemplo o <code>{enlace}</code> da verificação), nada é salvo e você é avisado.</p>'],
            ['Testar e voltar atrás', '<p><b>Enviar um teste para mim</b> manda a você o e-mail com dados de exemplo. <b>Texto original</b> descarta suas alterações. Os e-mails que não são de segurança podem ser desligados com <b>Enviar este e-mail</b>.</p>'],
        ]],
        'correos' => ['Envios', 'sistema/correos', 'O registro de cada e-mail e mensagem de Telegram que o sistema enviou.', [
            ['O que mostra', '<p>Cada envio por <b>e-mail</b> ou por <b>Telegram</b> (coluna Canal), com destinatário, assunto, a seção e a ação que o originaram, o status, as tentativas e a data, com totais do período. No Telegram é mostrado o nome do Irmão, nunca o número do chat. O texto é guardado só enquanto é necessário para enviá-lo e para revisar falhas, e é apagado após 30 dias.</p>'],
            ['A fila', '<p>Os envios em massa (lembrete de mensalidades, avisos de cada seção, mensagens de aniversário) não saem na hora: ficam <b>Pendentes</b> e a página responde na hora com «N envios na fila». Saem de 20 em 20, em segundo plano, assim que termina qualquer requisição ou com a tarefa agendada. Se o servidor não os aceita, são tentados de novo após 1, 5 e 15 minutos. Os avisos de segurança (senha redefinida, troca de e-mail) e os testes saem na hora.</p>'],
            ['Status', '<p><b>Pendente</b>: ainda na fila (se já falhou alguma vez, vê-se quando é a próxima tentativa). <b>Aceito pelo servidor</b>: o servidor de e-mail ou o Telegram o recebeu; não garante que tenha chegado à caixa de entrada. <b>Falhou</b>: não pôde ser enviado depois de quatro tentativas; vê-se o motivo e fica no Registro técnico. <b>Marcado como devolvido</b>: o e-mail voltou (endereço inexistente, caixa cheia). O sistema não detecta devoluções sozinho: elas chegam à caixa do remetente e são marcadas à mão no menu da linha, com um motivo.</p>'],
            ['Filtrar e exportar', '<p>Em <b>⋮</b> você filtra por data, canal, status ou tipo, busca por seção ou ação, e exporta para CSV.</p>'],
        ]],
        'registros' => ['Registro técnico', 'sistema/registros', 'Erros e eventos do sistema, para o administrador.', [
            ['O que registra', '<p>Erros de PHP e exceções, e-mails e mensagens de Telegram que não puderam ser enviados e a execução das tarefas diárias. Cada entrada tem nível (erro, aviso ou informação), origem, mensagem, o endereço que estava sendo usado e o usuário. Toque na mensagem para ver o detalhe.</p>'],
            ['Para que serve', '<p>Se alguém relata um erro na Central de ajuda, procure-o aqui pela data. É informação técnica: o que os usuários fazem está na Auditoria.</p>'],
            ['Fila de envios e tarefas', '<p>No alto, o cartão <b>Fila de envios</b> mostra os pendentes, os que falharam na última semana e o último processamento da fila (se foi feito pelo cron ou por uma requisição web, e com que resultado), e se a tarefa agendada está rodando. Cada tarefa diária deixa uma entrada com seu resultado.</p>'],
            ['Manutenção', '<p>Em <b>⋮</b> você pode apagar as entradas com mais de 90 dias.</p>'],
        ]],
        'configuracion' => ['Configuração', 'sistema/configuracion', 'Mensalidade, ano maçônico, documentos, Telegram e e-mail.', [
            ['Valores gerais', '<p>Valor e vencimento da mensalidade, mês de início do ano maçônico, presença mínima e rodapé dos documentos impressos.</p>'],
            ['Telegram', '<p>Para enviar avisos pelo Telegram, crie um bot com o @BotFather, informe seu usuário e seu token, e toque em <b>Conectar com o Telegram</b>. O sistema precisa estar publicado na internet com HTTPS. Ao conectar, gera-se uma chave secreta própria desta Loja que o Telegram manda em cada mensagem: o que chegar sem essa chave é rejeitado.</p>'],
            ['E-mail de saída', '<p>Em <b>E-mail</b> se vê por onde saem os e-mails: <b>SMTP</b> (com o servidor, a porta e o usuário) ou <b>mail()</b> do PHP. É configurado no arquivo de configuração do servidor ou com variáveis de ambiente, não por esta tela, para que a senha nunca passe pelo banco nem pelo navegador. Com <b>Enviar teste</b> chega um e-mail à sua caixa; o resultado fica em Envios.</p>'],
            ['Águia Bicéfala', '<p>O <b>complemento da apresentação</b> termina a saudação do assistente. <b>Ativar a conversa com IA</b> a liga para esta Loja, com uma <b>cota mensal</b> e <b>limites por minuto</b> (por Irmão e para toda a Loja). É preciso também um provedor de IA aprovado no arquivo de configuração do servidor: enquanto não houver, a Águia avisa e responde só com o guia e as consultas. Nenhuma consulta nem o guia dependem da IA.</p>'],
            ['Mensagem de aniversário', '<p>Em <b>E-mail</b>, marque <b>Cumprimentar por e-mail cada Irmão no seu aniversário</b>. A mensagem sai uma vez por dia: com a tarefa agendada (<code>php bin/tareas.php</code> a cada 5 minutos) ou, se não houver, depois da primeira requisição do dia. Nunca é enviada duas vezes no mesmo dia.</p>'],
        ]],
        'aguila-reportes' => ['Águia Bicéfala: consumo e reportes', 'sistema/aguila-reportes', 'Quanto o assistente é usado e que respostas foram reportadas.', [
            ['Consumo', '<p>Por mês: consultas feitas, ajudas e buscas no guia, perguntas à IA contra a cota, as rejeitadas pelos limites e as avaliações 👍/👎. Também quais consultas são mais usadas.</p>'],
            ['Reportes', '<p>Cada resposta reportada aparece com o Irmão, a pergunta, a resposta e o motivo. Marque-a como <b>revisada</b> quando a tiver atendido. Os administradores são avisados a cada novo reporte (pode ser desligado em Configuração → Notificações).</p>'],
            ['Quem a vê', '<p>Com a permissão «Águia Bicéfala» das matrizes de permissões (por padrão, só os administradores). A permissão «Águia Bicéfala (usar o assistente)» decide quem vê o ícone: por padrão, todos os graus.</p>'],
        ]],
        'mesa-de-ayuda' => ['Central de ajuda', 'mesa-de-ayuda', 'Dúvidas e problemas com o sistema.', [
            ['Abrir um chamado', '<p>Toque em <b>+ Novo chamado</b>, escolha a categoria e conte o que você precisa. Cada chamado tem uma referência para acompanhá-lo.</p>'],
            ['Ajuda com esta tela', '<p>Se o problema é em uma tela, abra o ícone de ajuda da barra superior a partir dessa mesma tela e toque em <b>Ajuda com esta tela</b>: o chamado leva o nome e o endereço da tela, e quem responde pode abri-la com um clique.</p>'],
            ['Acompanhamento', '<p>O chamado passa a <b>Respondido</b> quando um administrador responde. Você pode responder no mesmo fio e fechá-lo quando estiver resolvido. O ícone de ajuda da barra superior mostra quantos chamados têm respostas que você ainda não leu.</p>'],
        ]],
    ]],
    'general' => ['Uso geral', 'list', 'Início, a Águia Bicéfala, exportar listagens para PDF e importar dados de planilhas.', [
        'inicio' => ['Início', 'dashboard', 'A primeira coisa que você vê ao entrar: sua situação e a da Loja.', [
            ['Seus cartões', '<p>No alto estão seu <b>saldo com a Tesouraria</b>, sua <b>presença</b> (total e do ano maçônico em curso) e a <b>próxima sessão</b>. Toque em qualquer cartão para ir à tela com o detalhe.</p>'],
            ['Situação da Loja', '<p>Irmãos ativos por grau e, conforme suas permissões, o saldo do Tesouro, a dívida dos Irmãos ativos e o Tronco de Beneficência. Abaixo, os aniversariantes do mês e os próximos eventos do calendário.</p>'],
        ]],
        'aguila-bicefala' => ['Águia Bicéfala', 'guia-de-uso/general/aguila-bicefala', 'A assistente da barra superior: ajuda de cada tela, busca no guia e consultas.', [
            ['Como se abre', '<p>Toque no ícone da águia de duas cabeças na barra superior, junto à Central de ajuda. Aparece a coroa imperial sobre as duas cabeças, a águia desce voando até o painel e o painel se abre a partir dela. Com <b>—</b> você o minimiza: a águia voa para um botão redondo no canto inferior (e olha para onde está o ponteiro); toque nele para voltar. Com <b>×</b> você o fecha: a águia volta à barra e a coroa se apaga. Se no seu dispositivo estiver ativada a opção de reduzir o movimento, o painel aparece direto, sem animações. Enquanto você não fechar a aba, o painel e a conversa continuam ali mesmo que você mude de tela. No celular ocupa a tela inteira.</p><p class="muted">A imagem da águia é o brasão do Império da Áustria (1815), estampa de Hugo Gerard Ströhl, de domínio público.</p>'],
            ['Ajuda desta tela', '<p>Mostra as instruções do Guia de uso da tela em que você está, sem sair dela.</p>'],
            ['Buscar no guia', '<p>Escreva o que você precisa («como registro um pagamento», «trocar meu e-mail») e a Águia mostra os temas do Guia de uso que falam disso. Toque em um para lê-lo no painel.</p>'],
            ['Consultas disponíveis', '<p>Uma lista fixa de perguntas que a Águia responde lendo o banco na hora: saldo com a Tesouraria, mensalidades em aberto, último pagamento, presença, próximas sessões e eventos, aniversariantes do mês, Irmãos ativos, Irmãos com dívida, saldos do Tesouro e do Tronco de Beneficência, e o status dos seus chamados. Só aparecem as que suas permissões deixam ver, com as mesmas regras das telas: se você pode ver a conta de qualquer Irmão, escolhe de quem; se só vê o que é seu, a consulta usa sua conta.</p>'],
            ['Escrever para ela', '<p>Você também pode escrever para ela. Se a Loja não tem a conversa com IA ativada, a Águia busca sua pergunta no guia e sugere as consultas que podem servir. Se está ativada, responde com suas palavras, usando só os dados que você pode ver; se a cota do mês se esgotar ou o serviço falhar, ela avisa e segue com as opções sem IA.</p>'],
            ['Histórico, 👍/👎 e reportes', '<p>Suas conversas ficam no histórico (ícone de lista): só você as vê, e pode apagá-las. Abaixo de cada resposta você pode marcar se ela serviu e <b>Reportar resposta</b> se estava errada: um administrador a revisa, vendo unicamente essa resposta e a pergunta anterior. As conversas são apagadas sozinhas após 180 dias.</p>'],
        ]],
        'exportar-pdf' => ['Exportar para PDF', 'tesoreria/tesoro', 'Baixar qualquer listagem como PDF com o cabeçalho da Loja.', [
            ['Como exportar', '<p>Em qualquer listagem, abra o menu <b>⋮</b> e escolha <b>Exportar PDF</b>. É baixado um arquivo com o logo e o nome da Loja, o título da listagem e a data.</p>'],
            ['Com os filtros atuais', '<p>O PDF inclui só o que você está vendo: a busca, os filtros e a ordem aplicados. Abaixo do título são indicados os filtros usados e a quantidade de registros.</p>'],
            ['Intervalo de datas', '<p>Nas listagens com data (por exemplo Tesouro, Tronco de Beneficência ou Sessões) você pode acrescentar <code>?desde=aaaa-mm-dd&amp;hasta=aaaa-mm-dd</code> ao endereço de exportação para escolher um período.</p>'],
        ]],
        'importar' => ['Importar de uma planilha', 'hermanos/padron', 'Carregar muitos registros de uma vez com o modelo CSV ou Excel.', [
            ['Baixar o modelo', '<p>Na listagem, abra o menu <b>⋮</b> → <b>Importar</b> e baixe o modelo em Excel (.xlsx) ou CSV. Ele já traz as colunas que o sistema espera (as obrigatórias com <b>*</b>) e uma linha de exemplo.</p>'],
            ['Preencher os dados', '<p>As datas vão no formato dd/mm/aaaa. Para indicar um Irmão, use sua matrícula ou «SOBRENOME, Nomes». As opções das listas (grau, situação, categoria) são escritas como aparecem na tela. Você pode apagar a linha de exemplo.</p>'],
            ['Pré-visualização', '<p>Ao enviar o arquivo, o sistema revisa linha por linha e mostra quais estão prontas e quais têm erros, com o motivo (por exemplo «Falta Sobrenome» ou «data inválida»). As linhas com erros são mostradas primeiro.</p>'],
            ['Confirmar', '<p>Toque em <b>Importar</b> para salvar as linhas válidas; as que têm erros são omitidas. Corrija-as na planilha e envie-a novamente. A importação fica registrada na Auditoria.</p>'],
        ]],
        'archivos' => ['Arquivos anexos', 'biblioteca/documentos', 'Onde os arquivos são guardados e quem pode abri-los.', [
            ['Protegidos', '<p>Todos os arquivos (fotos de perfil, comprovantes, fotos da galeria, atas, documentos e o logo) são guardados fora da pasta pública do site. Só são abertos com sessão iniciada e com permissão para ver a seção, com o grau mínimo do registro: por exemplo, um documento de grau Mestre não é aberto por um Aprendiz mesmo que ele tenha o endereço. Os downloads ficam na Auditoria; a documentação privada dos Irmãos fica também cada vez que é aberta na tela.</p>'],
            ['A exceção: o logo', '<p>O logo da Loja é o único arquivo público, para que apareça na tela de acesso. Nos e-mails ele vai anexado dentro da mensagem e nos PDF é obtido direto do servidor. Só é publicado se for JPG, PNG, GIF ou WEBP.</p>'],
            ['Nome do arquivo', '<p>Ao baixar, o arquivo conserva o nome com que foi enviado. No servidor ele é guardado com um nome interno (seção, data e um código único), para que dois arquivos com o mesmo nome não colidam.</p>'],
            ['Se o formulário volta com um erro', '<p>O arquivo é enviado assim que você o escolhe. Se ao salvar faltar preencher algo, o formulário volta com o arquivo pronto («Pronto para salvar: …») e não é preciso escolhê-lo de novo. Os arquivos escolhidos e nunca salvos são apagados após 24 horas.</p>'],
            ['Links anteriores', '<p>Os links antigos para arquivos (<code>/uploads/…</code>) continuam funcionando para quem tem sessão: levam ao endereço novo, que controla a permissão. Sem sessão não abrem.</p>'],
        ]],
        'edicion-simultanea' => ['Duas pessoas editando o mesmo', 'biblioteca/documentos', 'O que acontece se outra pessoa tem aberto o registro que você quer editar.', [
            ['O aviso', '<p>Se você abre um registro para editá-lo e outra pessoa o tem aberto, acima do formulário aparece «<b>X está editando isto</b>» e os botões de salvar ficam em pausa. O melhor é esperar ou combinar com essa pessoa.</p>'],
            ['Editar mesmo assim', '<p>Com <b>Editar mesmo assim</b> você continua: ao salvar, grava-se o que você tem na tela, o que pode sobrescrever o que a outra pessoa salvar. Essa decisão fica na Auditoria.</p>'],
            ['Nas listagens', '<p>As linhas que alguém está editando mostram um aviso com o nome (atualiza-se a cada 30 segundos). O aviso desaparece quando essa pessoa salva, sai do formulário ou passam 2 minutos sem atividade do navegador dela.</p>'],
        ]],
    ]],
    'cuenta' => ['Conta', 'user', 'Seu perfil, sua senha e a segurança da sua conta.', [
        'mi-perfil' => ['Meu perfil', 'perfil', 'Seus dados de contato, endereço e foto.', [
            ['Meus dados', '<p>No menu do seu usuário você entra em <b>Meu perfil</b>. Você pode alterar sua foto, seus telefones, e-mails e endereço. Nome, documento e datas maçônicas são alterados pela Secretaria.</p>'],
            ['Endereço', '<p>Se você mora na Argentina, ao escolher a província o campo <b>Departamento / partido / comuna</b> sugere os dessa província, e <b>Localidade</b> as desse partido. Você pode escrever outro valor se não estiver na lista.</p>'],
            ['Foto', '<p>Sua foto só é vista pelos Irmãos com sessão iniciada; ela não tem um endereço público.</p>'],
            ['Minhas Lojas', '<p>Mostra a Loja em que sua conta está habilitada.</p>'],
        ]],
        'seguridad' => ['Segurança da conta', 'perfil?tab=clave', 'Senha, autenticação em dois fatores, Telegram e e-mail de segurança.', [
            ['Alterar a senha', '<p>A nova senha deve ter pelo menos 12 caracteres e no máximo 72 bytes (uns 72 caracteres sem acentos: cada letra acentuada ocupa 2), com maiúscula, minúscula, número e símbolo. Enquanto você escreve, a lista mostra que requisitos já são cumpridos. As senhas que você já tinha continuam valendo mesmo que sejam mais curtas.</p>'],
            ['Autenticação em dois fatores', '<p>Com um aplicativo como Google Authenticator ou Authy, além da senha é pedido um código de 6 dígitos ao entrar. É ativada em Meu perfil → Autenticação em dois fatores. Se você começou a ativá-la e desistiu, toque em <b>Cancelar</b>: nada fica pela metade.</p>'],
            ['Códigos de recuperação', '<p>Ao ativar a autenticação em dois fatores são mostrados 8 códigos de recuperação, <b>uma única vez</b>. Guarde-os impressos ou em um gerenciador de senhas. Se perder o celular, ao entrar escreva um deles no lugar do código do aplicativo; cada um serve uma vez. Em Meu perfil você vê «Restam N códigos»; com 2 ou menos aparece uma advertência. Você pode <b>Gerar novos códigos</b> (com sua senha): os anteriores deixam de valer. Os códigos são guardados cifrados (só o hash), por isso não podem ser mostrados de novo.</p>'],
            ['Telegram', '<p>Se a Loja configurou um bot, você pode vincular seu Telegram para receber os avisos no celular.</p>'],
            ['E-mail de segurança', '<p>É o e-mail com que você entra. Para alterá-lo pedimos a senha atual e você o confirma com um link que enviamos ao novo e-mail. Ver <a class="ul" href="' . e(url('guia-de-uso/cuenta/correo-de-seguridad')) . '">E-mail de segurança</a>.</p>'],
        ]],
        'varias-logias' => ['Várias Lojas', 'dashboard', 'Passar de uma Loja para outra na mesma instalação.', [
            ['Quando aparece', '<p>Se a instalação tem várias Lojas e você tem uma conta ativa com o mesmo e-mail em mais de uma, aparece na barra superior o seletor de Loja. No acesso você também pode escolher a Loja.</p>'],
            ['O que muda', '<p>Cada Loja tem seus próprios dados, arquivos, permissões e usuários: ao trocar, você vê só o da Loja escolhida, com as permissões da sua conta nessa Loja. Nada de uma Loja é visto a partir de outra, nem escrevendo o endereço de um registro. A troca fica na Auditoria das duas Lojas.</p>'],
            ['Com dois fatores', '<p>Se sua conta na outra Loja usa autenticação em dois fatores e nesta sessão você não entrou com o código, não é possível trocar diretamente: saia e entre escolhendo essa Loja.</p>'],
            ['E-mail verificado', '<p>Para passar de uma Loja para outra, seu e-mail de acesso precisa estar <b>verificado nas duas contas</b>. Se um administrador cadastrou ou alterou seu e-mail, ele fica «Não verificado»: em Meu perfil → E-mail de segurança toque em <b>Enviar link de verificação para mim</b> e abra-o pelo seu e-mail. Se faltar na outra Loja, entre lá com a senha dela e faça o mesmo. É o que impede que alguém com uma conta em uma Loja entre em outra usando seu e-mail.</p>'],
        ]],
        'correo-de-seguridad' => ['E-mail de segurança', 'perfil?tab=correo', 'Alterar o e-mail com que você entra, confirmando-o por e-mail.', [
            ['Pedir a alteração', '<p>Em Meu perfil → <b>E-mail de segurança</b>, escreva o novo e-mail e sua senha atual, e toque em <b>Enviar link de verificação</b>. Chega um e-mail com um link; ao seu e-mail atual avisamos do pedido.</p>'],
            ['Que e-mail muda', '<p>É o e-mail com que você entra e para o qual chegam os avisos de segurança da sua conta. O e-mail de contato da sua ficha no cadastro é outro dado: é alterado em <b>Meus dados</b> e não precisa de confirmação.</p>'],
            ['Confirmar', '<p>Abra o link com sua sessão iniciada. O link serve uma única vez e expira em 24 horas. Até confirmá-lo, você continua entrando com o e-mail de sempre. Quando é confirmado, o e-mail anterior recebe um aviso.</p>'],
            ['Reenviar ou cancelar', '<p>Enquanto a alteração está pendente você pode <b>Reenviar link</b> (cada novo anula o anterior) ou <b>Cancelar alteração</b>. Se você não pediu a alteração, cancele-a e troque sua senha.</p>'],
        ]],
        'mensajeria' => ['Mensageria', 'mensajeria', 'Conversas privadas, grupos e difusões.', [
            ['Conversa privada', '<p>Toque em <b>Nova</b> → <b>Conversa privada</b> (ou <b>Nova mensagem</b> no painel da barra superior) e escolha o Irmão. Só vocês dois a veem.</p>'],
            ['Grupos', '<p>Com <b>Nova</b> → <b>Grupo</b> você dá um nome e escolhe os membros com o seletor de Irmãos. Todos leem e escrevem. Quem cria o grupo o administra: em <b>Membros</b> pode alterar o nome, adicionar ou remover membros. Qualquer um pode sair do grupo; se sair quem o administra, ele escolhe quem continua (por padrão, o Secretário se for membro, ou o membro mais antigo).</p>'],
            ['Difusões', '<p>Quem tem permissão (por padrão, a Secretaria) pode enviar uma <b>Difusão</b> a todos os Irmãos, a um grau ou a quem tem um cargo. É de mão única: os destinatários a leem nas suas mensagens e no sino, mas não podem responder no fio. Se quiserem responder, escrevem em privado. Se a difusão é por grau ou por cargo, quem passa depois a esse grau ou cargo a recebe com a próxima mensagem, junto com as anteriores.</p>'],
            ['Mensagens não lidas', '<p>O ícone de Mensageria da barra superior mostra quantas mensagens não lidas você tem e, ao abri-lo, suas últimas conversas.</p>'],
        ]],
    ]],
    ];
}

function guia_hid($s) { return 'h-' . slugify($s); }

function p_guia($sec = null, $tema = null) {
    $S = guia_secciones();
    $hub = [['guia-de-uso', 'Guia de uso']];
    if ($sec !== null && !isset($S[$sec])) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Essa seção do guia não existe.']); return; }
    if ($sec === null) {
        // Índice de búsqueda: cada subtítulo de cada tema.
        $idx = [];
        foreach ($S as $sk => [$sn, , , $temas]) foreach ($temas as $tk => [$tt, , $res, $heads]) {
            $idx[] = ['u' => url("guia-de-uso/$sk/$tk"), 's' => $sn, 't' => $tt, 'h' => '', 'x' => $res];
            foreach ($heads as [$hh, $html]) $idx[] = ['u' => url("guia-de-uso/$sk/$tk") . '#' . guia_hid($hh), 's' => $sn, 't' => $tt, 'h' => $hh, 'x' => trim(html_entity_decode(strip_tags($html)))];
        }
        $h = '<div class="guia"><section class="card guia-intro"><div class="guia-ico">' . icon('book-open') . '</div><div><h2>Guia de uso do ' . e(cfg('app_name')) . '</h2>'
            . '<p class="muted">Como usar cada seção do sistema, passo a passo. Busque um tema ou explore por seção.</p></div></section>'
            . '<div class="guia-search">' . icon('search') . '<input type="search" id="guia-q" placeholder="Buscar em todo o guia" autocomplete="off"></div>'
            . '<div id="guia-res" class="card guia-res" hidden></div>'
            . '<script type="application/json" id="guia-idx">' . json_encode($idx, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>'
            . '<h3 class="hub-title">Explore por seção</h3><div class="guia-grid">';
        foreach ($S as $sk => [$sn, $ic, $desc, $temas])
            $h .= '<a class="card guia-card" href="' . e(url("guia-de-uso/$sk")) . '"><span class="guia-ci">' . icon($ic) . '</span><strong>' . e($sn) . '</strong><span class="muted">' . e($desc) . '</span><small>' . count($temas) . ' temas ' . icon('arrow-right') . '</small></a>';
        $h .= '</div></div>';
        render('page', ['title' => 'Guia de uso', 'html' => $h, 'actions' => '']);
        return;
    }
    [$sn, $ic, $desc, $temas] = $S[$sec];
    if ($tema === null) {
        $h = '<div class="guia"><section class="card guia-intro"><div class="guia-ico">' . icon($ic) . '</div><div><h2>' . e($sn) . '</h2><p class="muted">' . e($desc) . '</p></div></section><div class="guia-list">';
        foreach ($temas as $tk => [$tt, , $res, $heads])
            $h .= '<a class="card guia-topic" href="' . e(url("guia-de-uso/$sec/$tk")) . '"><div><strong>' . e($tt) . '</strong><span class="muted">' . e($res) . '</span></div>' . icon('chevron', 'go') . '</a>';
        $h .= '</div></div>';
        render('page', ['title' => $sn, 'html' => $h, 'actions' => '', 'crumb_trail' => $hub]);
        return;
    }
    if (!isset($temas[$tema])) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Esse tema do guia não existe.']); return; }
    [$tt, $ruta, $res, $heads] = $temas[$tema];
    $body = ''; $toc = '';
    foreach ($heads as [$hh, $html]) {
        $id = guia_hid($hh);
        $body .= '<section class="guia-h" id="' . $id . '"><h3>' . e($hh) . '</h3>' . $html . '</section>';
        $toc .= '<a href="#' . $id . '">' . e($hh) . '</a>';
    }
    // Tema anterior y siguiente dentro de la sección.
    $keys = array_keys($temas); $i = array_search($tema, $keys, true);
    $nav = '<div class="guia-nav">' . ($i > 0 ? '<a class="card" href="' . e(url("guia-de-uso/$sec/" . $keys[$i - 1])) . '"><small class="muted">Anterior</small><b>' . e($temas[$keys[$i - 1]][0]) . '</b></a>' : '<span></span>')
        . (isset($keys[$i + 1]) ? '<a class="card next" href="' . e(url("guia-de-uso/$sec/" . $keys[$i + 1])) . '"><small class="muted">Próximo</small><b>' . e($temas[$keys[$i + 1]][0]) . '</b></a>' : '') . '</div>';
    $go = can(explode('?', $ruta)[0], 'ver') || in_array(explode('?', $ruta)[0], PUBLIC_MODULES, true)
        ? '<a class="btn ghost" href="' . e(url($ruta)) . '">' . icon('external') . 'Ir a ' . e($tt) . '</a>' : '';
    $h = '<div class="form-wrap with-toc guia-doc"><div class="form-main"><article class="card guia-art"><header><h2>' . e($tt) . '</h2><p class="muted">' . e($res) . '</p>' . $go . '</header>' . $body . '</article>' . $nav . '</div>'
        . '<nav class="toc" data-spy><div class="toc-t">Nesta página</div>' . $toc . '</nav></div>';
    render('page', ['title' => $tt, 'html' => $h, 'actions' => '', 'crumb_trail' => [$hub[0], ["guia-de-uso/$sec", $sn]]]);
}
