## [Versão 3.15.17]
- Relatório de Frequência do Diário Eletrônico (TCDA-1280): nas turmas sem componente curricular (Educação Infantil e Fundamental anos iniciais), o total de dias letivos de um período que pega fevereiro e dezembro vinha com um dia a menos (ex.: 199 em vez de 200 no ano todo, enquanto os dois semestres somavam 200). Dias diferentes como 11/02 e 01/12 eram contados como o mesmo dia. O mesmo ajuste foi feito na contagem de dias letivos por unidade dos formulários

## [Versão 3.15.16]
- Relatório de Aulas Ministradas (TCDA-1283): os conteúdos ministrados voltam a aparecer em todos os dias do mês. Quando o componente tem mais de uma aula no dia, o conteúdo fica gravado na primeira aula do dia, mas o relatório pegava uma aula qualquer do dia (na prática a criada primeiro no Quadro de Horário) e, se fosse outra, o dia saía sem conteúdo, mesmo com as aulas lançadas na tela de Aulas Ministradas. Agora o relatório usa, em cada dia, a aula que tem o conteúdo

## [Versão 3.15.15]
- Aulas Ministradas (TCDA-1276): o botão Imprimir passa a abrir o relatório "Aulas Ministradas" (com os espaços de assinatura do professor e do coordenador) como um link comum em nova aba. Antes a aba era aberta por script e o bloqueador de pop-ups do navegador podia impedir a abertura: o usuário clicava e nada acontecia

## [Versão 3.15.13]
- Impressão do histórico de vínculos do professor (TCDA-1278): a impressão completa e a impressão por ano voltaram a funcionar. Desde a reorganização dos relatórios (PR #1190), os cabeçalhos e rodapés dos relatórios foram movidos para o módulo de relatórios, mas essas duas telas continuavam buscando o caminho antigo e davam erro 500 para qualquer professor

## [Versão 3.15.12]
- Ficha de Matrícula (TCDA-1259): o campo "03 - Naturalidade" passa a mostrar o local de nascimento do aluno (município/UF, ex.: "UBERABA/MG"; para quem não tem município, como estrangeiros, o país de nascimento), seguido de "Nacionalidade" (Brasileira, Brasileira: Nascido no exterior ou Naturalizado, Estrangeira) e "País". Antes a naturalidade saía em branco e a UF/município de nascimento ficavam sempre escondidos, porque a ficha buscava a nacionalidade numa coluna que não existe mais na consulta da ficha. Vale para a ficha individual e para a impressão das fichas da turma

## [Versão 3.15.10]
- Ata de Rendimento Escolar (Ata de Notas): o texto de abertura passa a mostrar a série da turma (ex.: "dos alunos da série de 1º Ano"), que antes saía em branco ("da série de , turma ..."). No encerramento, a frase passa a ser "lavrei a presente ata que vai por mim assinada e pelo(a) Diretor(a) do estabelecimento" (faltava a palavra Diretor(a))

## [Versão 3.15.9]
- Textos do plano de aula e do plano MACETE com limite bem maior: conteúdo e metodologia das aulas, observação da coordenação, seções, avaliação, adaptações, referências, descrições de recursos e materiais e as anotações do registro de aula MACETE passam a aceitar até 16 MB cada (antes 64 KB, e a observação 500 caracteres). Unidade, título da seção, nome e quantidade do recurso e título do material do MACETE passam a aceitar 255 caracteres
- Nome do plano de aula, nome do recurso do plano de aula e nome do plano MACETE (e do plano modelo) passam a aceitar até 255 caracteres. Antes o nome do plano de aula e o do recurso aceitavam só 100 no banco, mas a tela deixava digitar 500: com um nome maior que 100, o plano inteiro não era salvo (aparecia "Erro ao salvar plano de aula!") e o recurso não era cadastrado. O nome do plano MACETE aceitava 150, e nomes de planos modelo maiores que isso estavam sendo cortados

## [Versão 3.15.8]
- Novo Diário de Classe MACETE, no menu do professor (só quando o MACETE está habilitado para o município). Funciona como o Diário de Classe do TAG: o professor escolhe a turma/componente, o mês e o dia (os dias letivos vêm do Calendário Escolar da turma) e, no diário do dia, registra as aulas ministradas e a frequência. A diferença é que as aulas são escolhidas entre os planos MACETE do professor para a etapa e o componente da turma, e ficam gravadas como Registros MACETE, com as anotações de aula e as habilidades. A frequência, a justificativa de falta e a observação do aluno são as mesmas do Diário de Classe do TAG e dependem do Quadro de Horário do dia
- Registros MACETE: ao editar ou excluir um registro aberto pelo Diário de Classe MACETE, a tela volta para o diário do dia

## [Versão 3.15.6]
- Impressão do Diário Eletrônico (Notas por Aluno e Frequência) (TCDA-1270): o nome da Prefeitura, o nome da Escola e o endereço passam a ficar centralizados na página, logo acima do título "Diário Eletrônico". Antes ficavam alinhados à direita. O logo da escola continua à esquerda

## [Versão 3.15.5]
- "Usar plano modelo" dos Planos MACETE (TCDA-1271): o modelo clicado na lista fica destacado em azul, mostrando qual plano o botão "Usar este modelo" vai abrir, e as linhas mudam de cor ao passar o mouse. Antes a seleção funcionava, mas a linha não mudava de aparência

## [Versão 3.15.3]
- "Usar plano modelo" dos Planos MACETE (TCDA-1271): o modal foi dividido em três áreas. Os filtros, no topo, e os botões Cancelar e Usar este modelo, no rodapé, ficam sempre visíveis; só a lista de modelos rola, com o cabeçalho da tabela fixo. Antes o modal inteiro rolava e os filtros e os botões saíam da tela

## [Versão 3.15.2]
- Auditoria: novo filtro por Módulo (Escolas, Turmas, Alunos e matrículas, Planos de aula, Aulas ministradas, Frequência, Notas, Calendário escolar, Quadro de horário, Matriz curricular, Merenda escolar, Educacenso etc.), que pode ser combinado com os filtros de escola, ação, usuário e período
- Auditoria: passam a ser registrados os lançamentos de Aulas Ministradas (registradas, atualizadas ou excluídas, por turma, componente e mês ou dia), de Frequência (falta registrada ou removida e justificativa alterada, por aluno e dia) e de Notas (notas registradas, atualizadas ou excluídas, por turma e componente, também no Boletim e na Liberação de Notas), tanto pelas telas da secretaria quanto pelo diário do professor
- Auditoria: a criação de plano de aula passa a ser registrada (antes só a edição e a exclusão apareciam) e a exportação do Educacenso aparece como "Executar" em vez de "Remover", com a opção "Executar" no filtro de ação

## [Versão 3.15.1]
- Corrigido o menu lateral: ao recolher um grupo aberto (ex.: Almoxarifado, Diário Eletrônico, Integrações), os itens do submenu continuavam desenhados por cima dos menus seguintes. Agora o submenu recolhido fica oculto, e a barra que marca o item ativo continua aparecendo

## [Versão 3.15.0]
- Planos modelo do MACETE separados por ano letivo: a tela de Planos Modelo e o "Usar modelo" mostram só os modelos do ano letivo em que o usuário está logado, e a tela de Planos Modelo ganhou filtro por etapa. Abrir pelo link um modelo de outro ano leva a "não encontrado"
- Busca no "Usar modelo" dos Planos MACETE (TCDA-1269): o modal passou a ter um campo para buscar pelo código do plano, uma pesquisa livre por palavras do título ou do tema (sem diferenciar maiúsculas nem acentos) e filtros por etapa e por componente. Os modelos aparecem numa lista com código, tema, etapa e componente, filtrada enquanto se digita; basta clicar no modelo e em "Usar este modelo", ou dar dois cliques nele. Com etapa e componente escolhidos, aparecem só os modelos daquele componente naquela etapa

## [Versão 3.14.29]
- Corrigidos os conceitos que não apareciam no relatório do Diário Eletrônico (Notas por Aluno) e nos demais relatórios em turmas multietapa da Educação Infantil (ex.: Creche III, Pré I e Pré II numa turma Unificada): quando os conceitos eram lançados pela etapa da própria turma, o cálculo do resultado só considerava os alunos matriculados nessa mesma etapa, e os demais ficavam sem os conceitos. Também passam a contar os conceitos do 2º e do 4º bimestre das estruturas da Educação Infantil Unificada, que estavam cadastrados como recuperação e eram ignorados pelo cálculo. Para corrigir uma turma já afetada, basta salvar novamente os conceitos de cada componente na tela de Notas, escolhendo a etapa da turma

## [Versão 3.14.28]
- Turmas avaliadas por conceito: o resultado do ano passa a ser apenas o Conceito Final lançado na tela de Notas. A Ata de Notas mostra esse conceito e deixa de convertê-lo a partir da média dos valores dos conceitos, que escolhia um conceito sem critério quando os valores eram iguais e mostrava números (ex.: 7.5, 0) quando não havia conceito correspondente. O campo "Valor" saiu da tela de conceitos. A migration cria a unidade Conceito Final nas estruturas por conceito antigas que não a tinham e, nas turmas anteriores a 2026, grava como Conceito Final o conceito que a Ata já exibia
- Corrigidos conceitos aparecendo em bimestres ainda não lançados na Ficha de Notas e no relatório do Diário Eletrônico: quando a turma trocava de estrutura de avaliação, as notas da estrutura antiga continuavam entrando no cálculo e deslocavam os conceitos para outras colunas. Para corrigir uma turma já afetada, basta salvar novamente as notas de cada componente
- Corrigidos problemas que surgiram ao mover telas para módulos: erro 403 nas telas de administração (ex.: Atualizações do TAG), relatórios sem formatação (ficha de matrícula, ata de notas, declarações), fichas de matrícula da turma sobrepostas na impressão e campos que não carregavam nos formulários (cidades na matrícula do aluno, dados de endereço da escola, telas de professor e lançamento de notas)
- Corrigida a geração da imagem Docker, que passou a falhar na instalação das dependências

## [Versão 3.14.27]
- Release: une as entregas da dev (módulo MACETE v1 e Cotação de Preços no Almoxarifado) com os hotfixes da main (3.13.18 a 3.13.37)
- O módulo MACETE agora tem uma flag própria de módulo (TASK_MACETE), que nasce desativada: antes ele dependia só das flags de Plano de Aula/Aulas Ministradas, já ativas em vários municípios, e apareceria automaticamente para eles. Para usar o MACETE, a rede precisa habilitá-lo em Administração > Gerenciar Módulos

## [Versão 3.14.26]
- Adicionada a Cotação de Preços no Almoxarifado (TCDA-1239): novo cadastro de Fornecedores (Admin > Almoxarifado > Fornecedores) e nova tela de Cotação de Preços (Admin > Almoxarifado > Cotação de Preços), onde é possível registrar, para cada cotação, quais itens do catálogo foram cotados, com quais fornecedores e por qual valor, e comparar os valores cotados por item (o menor valor de cada item fica destacado)

## [Versão 3.14.25]
- Ajustes na etapa Complementar do Plano MACETE (TCDA-1263): o campo "Recursos" passou a se chamar "Recursos Didáticos"; os campos Avaliação, Adaptações e Referências agora ficam nessa ordem e usam o mesmo padrão de caixa de texto único (Adaptações deixou de ser dividido em "Crianças neurodivergentes", "Recomposição de aprendizagem", "Turma multisseriada" e "Caso falte material" — o conteúdo já cadastrado nesses subcampos foi migrado automaticamente para o novo campo único); os campos "Ficha de atividade", "Material pedagógico" e "Material de apoio" foram removidos dessa etapa (passarão a compor o Banco de Questões, a ser desenvolvido futuramente)

## [Versão 3.14.23]
- Ajustes no MACETE (TCDA-1248): a Contextualização do território deixou de ser um campo do Plano de Aula e passou a ser um campo opcional fixo da própria escola, exibido no formulário de escola apenas quando o MACETE está habilitado para o município e mostrado como referência no resumo do plano, logo abaixo do nome da escola; a Contextualização por etapa foi mantida como estava. O quadrante "Jogo Pedagógico" do item Complementar passou a se chamar "Material pedagógico". Na tela de Registrar Aula MACETE, os campos de registro foram unificados em uma única caixa de texto, renomeada de "Conteúdo executado" para "Anotações de Aula"

## [Versão 3.14.21]
- Adicionado o módulo MACETE ao Diário Eletrônico para criação de planos e registros de aula vinculados a etapas, componentes curriculares e habilidades BNCC
- Os textos pedagógicos dos planos e registros agora possuem editor rico Quill com formatação segura
- Adicionadas validações de acesso, escola, ano letivo, professor, turma, etapa e componente curricular para os fluxos do MACETE

## [Versão 3.13.37]
- Exportação de notas (TCDA-1262): os CSVs voltam a ficar dentro de uma pasta com o nome do .zip, para não ficarem soltos ao usar "Extrair aqui" (WinRAR/7zip)

## [Versão 3.13.36]
- Ajustes na exportação de notas (TCDA-1262) em ?r=admin/exports: as notas de recuperação semestral não eram exportadas (a coluna saía sempre vazia) e cada recuperação aparecia repetida após cada unidade que ela cobre; agora cada recuperação aparece uma única vez, preenchida, logo após a última unidade que ela substitui. Os CSVs passam a ficar direto na raiz do .zip, sem a pasta interna duplicada ao extrair

## [Versão 3.13.35]
- Corrigido erro 500 na exportação de notas (TCDA-1262) em ?r=admin/exports para redes com muitos dados (ex: Nossa Senhora da Glória): a exportação carregava todas as notas da rede na memória de uma vez e ultrapassava o limite do servidor. Agora as notas são gravadas no arquivo conforme são lidas, sem mudança no conteúdo do .zip gerado

## [Versão 3.13.34]
- Corrigida a pendência "está sem estrutura de notas" na tela inicial (TCDA-1265): a verificação ainda procurava unidades de avaliação vinculadas diretamente à etapa (modelo antigo), mas hoje a estrutura é vinculada à turma pelo campo "Estrutura de Avaliação" (em Configurações Pedagógicas). Com isso, turmas com estrutura devidamente vinculada apareciam como pendentes. A pendência agora só é exibida quando a turma não possui uma estrutura de avaliação vinculada ou quando a estrutura vinculada não tem nenhuma unidade cadastrada

## [Versão 3.13.33]
- Corrigida a exportação de notas (TCDA-1262) em ?r=admin/exports: o cruzamento com a matriz curricular não filtrava pelo ano letivo, fazendo a consulta multiplicar o resultado por todos os anos letivos já cadastrados para cada etapa e travar a exportação conforme a base crescia. Corrigido também um erro que impedia a geração do arquivo quando a exportação não encontrava nenhum resultado. A exportação agora baixa um .zip (nomeado "Rede_Notas_Ano") com uma pasta de mesmo nome contendo um CSV por estrutura de notas cadastrada em "Estrutura de Unidades e Avaliações" (ex: "Estrutura_de_unidades_da_etapa_Ensino_Fundamental_de_9_anos_7º_Ano_Ano.csv"), já que redes e etapas diferentes podem usar estruturas bem diferentes entre si. As colunas de cada CSV usam o nome real cadastrado pela rede pra cada unidade/recuperação (ex: "1º BIMESTRE", "RECUPERAÇÃO FINAL") em vez de rótulos genéricos como "nota_01", e incluem o nome da escola (já que a exportação sempre trouxe a rede inteira de uma vez, nunca uma escola só)

## [Versão 3.13.32]
- Adicionada seleção de matrícula de origem na Transferência de Aluno (TCDA-1250): quando o aluno possui mais de uma matrícula ativa (em turmas diferentes), o sistema agora exige que o usuário escolha explicitamente qual matrícula está sendo transferida, em vez de assumir automaticamente a mais recente. Isso evita que uma transferência afete a matrícula errada

## [Versão 3.13.31]
- Removido o botão "Mover/Excluir" (seleção de matrículas em lote para mover de turma ou excluir) na aba Alunos da Turma (TCDA-1198): o recurso estava causando confusão e podia gerar exclusões/movimentações indevidas de matrícula. A rota correspondente no backend também foi removida por não ser mais utilizada em nenhuma outra tela

## [Versão 3.13.30]
- Corrigidas médias redondas exibidas sem casa decimal (TCDA-1127): na Ata de Notas, na Ficha de Notas (média final e notas por bimestre/unidade, incluindo recuperações) e na tela de Notas, uma nota redonda (ex.: 7) passou a ser exibida como "7.0"; valores que já têm casas decimais (ex.: 8.67) continuam exibidos exatamente como calculados, sem arredondamento

## [Versão 3.13.28]
- Corrigidas duas inconsistências do validador do Sagres Edu que o Validador SAGRES do TCE detectava e o TAG deixava passar (TCDA-1246): turma marcada como multiseriada com apenas uma etapa de ensino agora gera inconsistência; CPF de aluno com matrícula ativa duplicada em turmas de Educação Infantil ou EJA (modalidades que não eram verificadas pela checagem de duplicidade) também passou a ser sinalizado

## [Versão 3.13.27]
- Adicionado alerta de vencimento no Estoque da Merenda Escolar (TCDA-1244): itens cujo lote esteja a poucos dias de vencer (ou já vencido) ganham um destaque "Vence em breve" na coluna Validade, com tooltip informando quantos dias faltam (ou há quantos dias venceu); o alerta não aparece para itens marcados como "Em falta"
- Adicionado banner no topo da tela de Estoque avisando quando há algum lote próximo do vencimento ou vencido, considerando apenas itens ainda com status "Disponível" ou "Acabando"
- Adicionada tela de configuração (Estoque → Configurar Alerta de Vencimento) para definir o prazo padrão de alerta do município e cadastrar grupos de alimentos com prazo próprio (ex.: Hortaliças = 15 dias); cada alimento pode pertencer a, no máximo, um grupo — os demais usam o prazo padrão. O sistema não vem com nenhum prazo pré-definido: o alerta só passa a valer depois que o próprio município o configura

## [Versão 3.13.26]
- Corrigido o Lançamento de Estoque da Merenda Escolar (TCDA-1244): lançar um produto que já tinha estoque não soma mais a quantidade nem sobrescreve fornecedor/validade do lançamento anterior. Cada lançamento agora é tratado como uma entrada independente, mantendo seu próprio fornecedor, validade e quantidade, mesmo sendo o mesmo produto — permitindo múltiplos lotes do mesmo item coexistindo (necessário para controle de validade por lote)
- Na tela de "Movimentações" do estoque, adicionada a coluna Fornecedor, já que agora cada entrada pode vir de um fornecedor diferente. Corrigido também um bug onde essa tela não filtrava por escola, podendo misturar lançamentos de escolas diferentes que compartilham o mesmo alimento

## [Versão 3.13.25]
- Adicionado detalhamento de Alergias Alimentares em Acompanhamento de Saúde → Doenças e Distúrbios: ao marcar "Alergias alimentares", é possível selecionar quais alimentos (Leite, Ovo, Peixe, Crustáceos e molusco, Amendoim, Abacaxi, Castanhas e outras oleaginosas, Soja, Trigo, Gergelim ou Outras, com campo de texto livre)
- Os alimentos selecionados agora aparecem na Ficha do Aluno e no Relatório de Histórico de Saúde (entre parênteses, ao lado de "Alergias alimentares")
- Na tela de Merenda Escolar, um card de resumo (mesmo componente visual usado no Plano de Aula do MACETE, com destaque em laranja) mostra quantos alunos matriculados possuem alergia alimentar e a quantidade por alimento, com um botão para uma nova tela de listagem individual (aluno, turma, turno e alergias)
- Corrigido bug no `js-tag-table`/DataTables onde qualquer rota contendo a palavra "student" (mesmo sem relação com a listagem principal de alunos) era inicializada com paginação via AJAX incorreta, causando exibição bugada da busca

## [Versão 3.13.24]
- Corrigido falso positivo na inconsistência "Turmas multiseriadas apenas aceitam 3 etapas de ensino diferentes" do Sagres: turmas AEE contavam a Etapa Individual de matrículas CANCELADO/TRANSFERIDO (e outros status não ativos) ao verificar a quantidade de etapas da turma, gerando erro mesmo quando os alunos com matrícula ativa respeitavam o limite de 3 etapas

## [Versão 3.13.23]
- Corrigida a "Média da Unidade" exibida na tela de Notas, que em algumas turmas/disciplinas aparecia na linha do período errado (ex.: a média do 1º Período mostrava, na verdade, a média do 2º Período). O valor calculado e salvo sempre esteve correto; o problema era de leitura, causado pela unidade de Recuperação Final sendo contada na numeração dos períodos quando criada antes deles na estrutura de notas

## [Versão 3.13.22]
- Corrigida duplicidade de itens no Lançamento de Estoque da Merenda Escolar: o botão "Adicionar ao estoque" agora trava durante o processamento (com indicador de carregamento sobre o modal), evitando que múltiplos cliques disparem o mesmo lançamento mais de uma vez. O salvamento no backend passou a rodar em transação e interrompe imediatamente se algum item falhar, em vez de continuar processando os demais

## [Versão 3.13.21]
- Adicionado campo "Fornecedor" no Lançamento de Estoque da Merenda Escolar (Acompanhamento de Saúde/Estoque), preenchido no momento do lançamento e exibido como nova coluna na listagem de estoque
- Campo "Selecione o Alimento" do Lançamento de Estoque agora permite buscar por texto corretamente (o Select2 não estava reconhecendo as opções carregadas via AJAX); corrigida também duplicação de opções ao reabrir o modal mais de uma vez

## [Versão 3.13.20]
- Campo "Altura" do módulo Acompanhamento de Saúde (IMC do aluno) alterado de metros para centímetros, com valores inteiros — atualizado no formulário de coleta, na listagem/histórico, no relatório de turma e no relatório individual de histórico. O cálculo de IMC continua correto (converte cm para m internamente) e os dados já cadastrados foram convertidos automaticamente por migration

## [Versão 3.13.19]
- Adicionada coluna "Etapa (Matrícula)" no relatório "Alunos Por Turma" para turmas multisseriadas ("Multi"), detalhando a etapa individual de cada aluno segundo sua matrícula — não aparece em turmas normais, onde a etapa do aluno já é a mesma da turma

## [Versão 3.13.18]
- Município agora tem controle total sobre a unificação de frequência por etapa: a decisão de turma com "frequência unificada/polivalente" (registro único por dia, sem separação por disciplina) passou a depender exclusivamente do campo "Unificar Frequência" configurável na tela de Etapas, em vez de também usar uma lista fixa de etapas no código

## [Versão 3.13.17]
- Corrigido bug no Registro 00 (identificação da escola) do Censo Escolar onde a ausência das datas de "Início do Período Letivo" ou "Final do Período Letivo" no cadastro da escola fazia o sistema preencher automaticamente uma data padrão na exportação, gerando período letivo incorreto no arquivo do Censo. Agora a exportação é bloqueada e é exibida uma mensagem pedindo o preenchimento dessas datas no cadastro da escola

## [Versão 3.13.16]
- Corrigida lentidão no cadastro de Plano de Curso: os detalhes de metodologia, habilidades e recursos de cada aula agora são carregados sob demanda (ao abrir a aula) em vez de junto com a listagem completa de aulas do plano, e as consultas de aulas passaram a usar eager loading para evitar consultas N+1

## [Versão 3.13.15]
- Corrigido campo "Educação em tempo integral" (`other_courses_full_time_education`) ausente no formulário de vínculo do professor, que causava erro de validação obrigatória ao atualizar o vínculo
- Corrigido falso positivo no painel de inconsistências do Educacenso: campo "Nº de Salas de Aula em Uso" acusava pendência mesmo estando vazio, pois o valor antigo persistia no banco enquanto o campo ficava desabilitado pelo JavaScript
- Campo "Nº de Salas de Aula em Uso" agora exibe o valor salvo no banco quando "Prédio Escolar" está marcado, permitindo que o usuário apague o valor manualmente antes de salvar
- Adicionada validação no formulário de escola que bloqueia o save quando "Prédio Escolar" está marcado e "Nº de Salas de Aula em Uso" ainda tem valor preenchido
- Removida validação duplicada de "Esfera do Órgão Regulador" que gerava falso positivo ao salvar escola, exibindo o erro mesmo com o campo preenchido

## [Versão 3.13.14]
- Corrigidos múltiplos problemas no layout do Educacenso 2026: registros 00, 10, 20, 301 e 302 alinhados ao spec INEP 2026
- Adicionado campo "Turma de Formação por Alternância" (campo 29 do Registro 20) no cadastro de turma, com obrigatoriedade e inconsistência no painel do censo
- Adicionados campos novos de 2026 no Registro 30 (docente): "Alfabetização" (corder 91) e "Educação integral em tempo integral" (corder 103)
- Corrigido bug onde alunos com status de matrícula NULL não eram exportados no Registro 30 (pessoa física) do censo, embora aparecessem no Registro 60

## [Versão 3.13.13]
- Corrigido importação do censo

## [Versão 3.13.12]
- Corrigido bug onde a justificativa de falta do professor não era salva: atributos customizados do checkbox (`instructorId`, `day`, `month`) eram removidos pelo DOMPurify antes de serem lidos pelo JavaScript, enviando valores vazios ao servidor

## [Versão 3.13.11]
- Corrigido erro de constraint FK ao excluir turmas AEE: registros de `student_aee_record` vinculados à turma agora são removidos antes da exclusão da turma

## [Versão 3.13.10]
- Corrigido código morto na exclusão de turmas: o `foreach` que deletava vínculos de professores nunca executava pois estava após um `throw`, sendo removido sem alterar o comportamento
- Corrigida mensagem de erro genérica na exclusão de turmas: o frontend agora recebe a razão real da falha ("existem alunos matriculados", "professores vinculados", etc.)
- Corrigida transação de banco de dados sem rollback quando a exclusão era rejeitada pelo SEDSP

## [Versão 3.13.9]

- Corrigido bug onde a data de ingresso da matrícula podia ser salva no formato errado (dd/mm/aaaa) quando o status era diferente de Matriculado, corrompendo o valor no banco de dados
- Campo "Data de Ingresso" agora é pré-preenchido com a data atual ao abrir o formulário de nova matrícula, evitando que usuários informem acidentalmente a data de nascimento do aluno

## [Versão 3.13.8]
- Corrigido bug no Sagres onde o botão de download do arquivo de exportação não aparecia após clicar em "Exportar Unidade"
- Corrigido download do arquivo ZIP do Sagres que falhava devido a conflito com o output buffer do Yii


## [Versão 3.13.7]
- Frequência de professores agora é registrada por **dia letivo** em vez de por horário: ao marcar falta em um dia, todos os horários do professor naquele dia são marcados automaticamente
- Filtros de turma e disciplina removidos da tela de frequência — agora basta selecionar o professor e o mês
- Relatório de frequência atualizado para exibir **dias de falta** e **dias letivos previstos**, com nota indicando que o cálculo é feito por dia letivo
- Relatório anual consolidado corrigido para não duplicar dias de falta de professores com múltiplos vínculos no mesmo dia

## [Versão 3.13.6]
- Adicionado relatório de frequência anual do professor, acessível pela página de frequência
- Corrigido bug onde as faltas dos professores não refletiam corretamente no relatório anual
- Adicionados logs de auditoria para ações de alto impacto: alteração de calendário, quadro de horário, configurações pedagógicas da turma (calendário e estrutura de avaliação associados/desassociados) e matriz curricular

## [Versão 3.13.5]
- Corrigido erro no relatório do bolsa família que não estava exibindo o mês de fevereiro

## [Versão 3.13.4]
- Corrigido erro na exportação do Sagres onde turmas AEE sem quadro de horários cadastrado geravam XML inválido (`<turma>` sem `<horario>`), causando falha de validação do schema XSD

## [Versão 3.13.3]
- Corrigido problema onde a vaga do aluno não era liberada na turma de origem após a transferência

## [Versão 3.13.2]
- Correção na exibição de notas por conceito na Ficha de Notas para alunos de turmas multisseriadas.

## [Versão 3.13.1]
- Corrigido erro 404 de transferência de matrícula do aluno

## [Versão 3.13.0]

#### Usuários
- Corrigida a exibição incorreta do cargo na tela de listagem de usuários (agora exibe o cargo real em vez de exibir sempre "USER").

#### Refatorações internas

- Refatoração completa do módulo de estudantes para melhor arquitetura e desempenho (app/modules/student)

- Migração completa do módulo de Escolas (School) para a nova arquitetura de módulos (app/modules/school)

#### Ficha de vinculo do professor
- **Novo Resumo do Ano:** Agora é possível imprimir um resumo completo de todos os vínculos e aulas do professor em um único ano.
- **Histórico de Vínculos Mais Simples:** No painel e na impressão do histórico do professor, turmas de Ensino Fundamental Menor (Regência) agora aparecem de forma agrupada, sem quebrar a contagem por disciplina.
- Correção de falha que impedia o brasão de algumas escolas de aparecer corretamente ao imprimir relatórios.

#### Estrutura

- Agora é possível **copiar uma estrutura de avaliação** para outro ano letivo diretamente da listagem, sem precisar recadastrá-la do zero
- A listagem de estruturas de avaliação exibe o **ano de referência** e as **etapas de ensino** vinculadas a cada estrutura
- Estruturas antigas (sem ano definido) continuam aparecendo normalmente para anos anteriores a 2026
- A tela de gestão de estruturas de avaliação foi reorganizada e melhorada visualmente
- Agora é possível **alocar profissionais na Secretaria Municipal de Educação**, além de escolas
- Novo módulo de **Lotação de Profissionais**: gerencie cargos, tipos de contrato, carga horária e histórico de atendimentos individuais

 #### Notificações

- Implementado módulo de Notificações com inbox pessoal do usuário
- Adicionado gerenciamento de notificações para administradores
- Modelos `Notification` e `NotificationRecipient` refatorados para herdar de `TagModel`, padronizando o controle de timestamps via `CTimestampBehavior`
- Adicionadas colunas `updated_at` em `notification` e `created_at`/`updated_at` em `notification_recipient`
- Corrigido uso de `user->loginInfos->id` no `InboxController` para identificação correta do usuário
- Refinada a interface de visualização de notificações: badges de status, hierarquia visual e layout de metadados

## [Versão 3.9.3]
- Corrigido lista vazia no select "Componente no EducaCenso" ao adicionar ou atualizar componente curricular

## [Versão 3.9.2]
- Corrigido erro 404 no acesso aos módulos de Calendário e Merenda Escolar

## [Versão 3.9.1]
- Corrigido select de cargo que sempre exibia "Administrador" ao editar um usuário, independente do cargo real
- Corrigido problema de validação de conteúdo ministrado


## [Versão 3.9.0]
- Implementado módulo de Almoxarifado (Gestão de Estoque)
- Adicionado suporte para Almoxarifado Central (Secretaria de Educação)
- Criado sistema de solicitações de materiais entre escolas
- Implementado histórico completo de movimentações com colorização (verde para entradas, vermelho para saídas)
- Integrado sistema de Feature Flags para controle de acesso ao módulo

## [Versão 3.8.0]
- Implementado Sagres 2026

## [Versão 3.7.4]
- Corrigido conceito final para os relatórios de Ata de Notas, Ficha de Notas e Diário Eletrônico

## [Versão 3.7.3]
- Corrigido erro de duplicidade de matrícula na matrícula online

## [Versão 3.7.2]
- Corrigido erro na exibição da média final no relatório de ata de notas para turmas do Ensino Fundamental I

## [Versão 3.7.1]
- Adicionado campo no formulário de pré-matrícula para o gestor escolher para qual turma o aluno será matriculado

## [Versão 3.7.0]
- Matrícula Online

## [Versão 3.6.5]
- Adicionando modo de manutenção

## [Versão 3.6.4]
- Corrigido stauts do estudante quando ele esta reprovado por falta

## [Versão 3.6.3]
- Corrigido fluxo de criação do diário de classe

## [Versão 3.6.2]
- Corrigida a visualização do relatório de notas por aluno para as disciplinas que não requerem prova

## [Versão 3.6.1]
- Refatoração de código para redução de débito técnico

## [Versão 3.6.0]
- Modulo de acompanhamento de sáude do estudante

## [Versão 3.5.7]
- Corrigido ordem das unidades no relatório de ficha de notas

## [Versão 3.5.6]
- Corrigido erro no relátorio de ficha de notas para turmas por conceito
- COrrigida a substituição da nota da unidade pela nota da recuperação parcial nos casos pertinetes no relatório de ficha de notas

## [Versão 3.5.5]
- Corrigido o comportamento das disciplinas que não possuem nota, garantindo o tratamento adequado nos relatórios e demais funcionalidades.

## [Versão 3.5.4]
- Corrigido Cálculo de média Ponderada em estrutura de notas

## [Versão 3.5.3]
- Corrigido erro ao acessar aulas ministradas para coordenadores pedagógicos

## [Versão 3.5.2]
- Corrigido Exportação do Documento do Sagres

## [Versão 3.5.1]
- Corrigido Cálculo de Frequência

## [Versão 3.5.0]
- Controle de acesso por módulos
- Refatoração de código para redução de débito tecnico
- Pefil de Super Usuário
- Status da turma


## [Versão 3.2.4]
- Permitir exportação do arquivo de identificação do censo com ou sem certidões de nascimento
- Inclusão de faltas justificadas no cálculo da frequência
- Corrigida a ordem dos campos de recuperação e modalidades na tela de notas


## [Versão 3.2.3]
- Permitir exportação do censo com ou sem certidões de nascimento

## [Versão 3.2.2]
- Adicionado tratamento automático para remoção de espaços em branco no início e fim do valor do campo nome nos formulários de professor e aluno

## [Versão 3.2.1]
- Atividades complementares autalizadas para o Educacenso 2025

## [Versão 3.2.0]
- Criado tela de cadastro de pre matrícula dos alunos
- Criado módulo de habilidades para gerênciar habilidades regionais
- Corrigido problema ao imprimir relatório de aulas ministradas
- Corrigido o problema ao salvar observações em aulas ministradas no Ensino Fundamental – Anos Finais.
- Correção na funcionalidade de aulas ministradas, filtro de aulas cadastradas por turma e disciplina foram ajustadas para turmas do fundamental menor.
- Alteração na estrutura da tabela que representa as aulas dentro de um plano, modificando o tipo da coluna metodologia para que aceite textos com mais de 1500 caracteres.
- Ajuste no preenchimento do nome do prato da merenda no XML exportado, capturando dinamicamente o nome do componente correspondente ao dia no cardápio.

## [Versão 3.1.0]
- Alteração no registro de data de matrícula. O campo "Data de Matrícula" do formulário de matrícula agora está diretamente relacionado
com o valor apresentado em diferentes sessões do sistema.
- Relatório de notas por aluno no diário eletrônico foi alterado para considerar a etapa de ensino vinculada à matrícula do aluno em turmas multisseriadas
- Correção na funcionalidade de contagem de matrícula ativas na tela inicial de turmas.
- Correção na funcionalidade de atribuir conteúdo ministrado em sala de aula, em diários de classe. Inconsistência apresentada ao
salvar aulas corrigida.
- Adicionado campo etapas de ensino no formulário de cardápio
- Adicionado etapas de ensino no relatório de cardápio
- Ajuste na estrutura de dados relacionados com as faltas de um professor em uma turma. Impacto na funcionalidade de "Frequência do professor", que agora deve funcionar adequadamente.

## [Versão 3.0.3]
- Correção na renderização da tela de notas.

## [Versão 3.0.1]
- Correção no filtro de professores na tela de "Atribuir Professor Substituto" para exibir somente professores substitutos na lista.

## [Versão 3.0.0]
- A versão foi reiniciada para implatanção de um novo modelo de atualização

## [Versão 3.101.231]
- Corrigido problema de carregamento de habilidades no plano de aula

## [Versão 3.101.230]
- corrigido problema de deletar turmas

## [Versão 3.101.229]
- Correção de carregamento de plano de aula;
- Correção de carregamento de  escola;
- correção de lançamento de notas por conceito;
- Correção de registro de ficha AEE;

## [Versão 3.101.228]
- Regra de negócio aplicada a funcionalidade de "Excluir Professor" ajustada.

## [Versão 3.101.227]
- Corrigido exibição da etapa no relatório de ficha individual de aluno

## [Versão 3.101.226]
- Alteração na estrutura do registro de Turmas para corrigir erro em salvamento de etapa com ID com 3 dígitos.

## [Versão 3.101.225]
- Adicionando a possibilidade de editar os items do edital e adicionando a funcionalidade de pré carregar as informações da lista de compras no edital

## [Versão 3.100.225]
- Correção na funcionalidade de salvar data de matrícula: agora deve ser considerado
o valor do campo "Data de Matrícula" para fins de frequência em turmas

## [Versão 3.100.224]
- Adicionando o filtro de ano na listagem de aulas possíveis para adicionar em aulas ministradas

## [Versão 3.100.223]
- Botão adicionado para deletar matrículas sem notas ou frequência cadastradas no formulário de Aluno.

## [Versão 3.100.222]
- Adicionado filtro por ano às turmas exibidas na view de frequência de professores.

## [Versão 3.99.222]
- Adicionado para usuário professor, através da tela de diário de classe, cadastro de aulas no plano de aula.
- Removendo validação de espaço em branco no começo e no fim do nome do aluno, o espaço é removido automaticamente ao salvar


## [Versão 3.99.222]
- Adicionado cadastro de aulas no plano de aula na tela de diário de classe
- Removendo validação de espaço em branco no começo e no fim do nome do aluno, o espaço é removido automaticamente ao salvar

## [Versão 3.98.222]
- Adicionado para usuário professor, através da tela de diário de classe, cadastro de aulas no plano de aula.

## [Verão 3.98.222]
- Associadas estruturas de unidades e avaliação às turmas
- Adicionado campo de nome às estruturas de unidade e avaliação
- Permitido o reaproveitamento de estruturas de unidade e avaliação

## [Versão 3.97.222]
- Adicionando no formulário de criação de plano de aula um select de habilidades, permitindo que as habilidades sejam buscadas de uma
forma simplificada

## [Versão 3.96.222]
- Adicionado no relatório de ficha de notas as informações de IDENTIDADE, ÓRGÃO EXPEDIDOR, ETAPA, ATENDIMENTO EDUCACIONAL ESPECIALIZADO

## [Versão 3.96.221]
- Alterada a aplicação da regra de negócio na funcionalidade de excluir turma.

## [Versão 3.96.221]
- Alterado o fluxo do Sagres para o modelo de 2025 no XML de Educação.
- Adicionado, ao cadastro de aluno, campo para especificar a justificativa da ausência de CPF do estudante.

## [Versão 3.96.220]
- Corrigido o relatório de professores por escola
- Correção no relatório "Ficha de Notas", disciplinas sem nota não afetam mais a situação final de matrícula.

## [Versão 3.96.219]
- Adicionada reuperação final por peso
- Adicionado usuário de leitura

## [Versão 3.95.219]
- Corrigida a funcionalidade de imprimir aulas ministradas.

## [Versão 3.95.218]
- Correção na funcionalidade de atualizar situação de matrícula após calcular a nota final de aluno.

## [Versão 3.95.217]
- Adicionando o campo de situação de matrícula na tela de atualização em lote dos alunos de uma turma

## [Versão 3.95.216]
- Correção no calculo da média final: Frequência do aluno na disciplina agora é considerada durante
a atualização da situação de matrícula do aluno.

## [Versão 3.95.215]
- Correção de Ficha de notas: Adicionando status para alunos transferidos, evadidos, cancelados ou mortos;
- Novas ferramentas de monitoriamento de saude do sistema;
- Adicionado usuário de leitura

## [Versão 3.94.214]
- Correção de Ficha de notas: Os valores de frequencia e a contagem de aulas foi revisado e foi adaptada a visualização dos dados para diferenciar
o relatório para ensino intanfil e fundamental menor do fundamental maior;

## [Versão 3.94.214]
- Adicionando a filtro de ano ao exibir os planos de aula, serão exibidos somente os planos do ano que o usuário está logado

## [Versão 3.94.213]
- Controle de status a serem considerados na exportação do sagres. Por padrão apenas matriculas com status "matriculado" são envadas. No entanto, usando o diario eletronico, o status de algumas matriculas mudaram para "Aprovado", "Reprovado" e outros. Foi adicionado um controle para optar ou não por considerar esses status na exportação.
- Novo campo na turma para definir o periodo da turma: Anual, 1 Semestre ou 2 Semestre;
- Novo campo na turma para deliberadamente desconsiderar ela na exportação do sagres;
- Corrigindo a exibição da média de nota em turmas por conceito na ata de notas

## [Versão 3.94.212]
- Criando o formulário de notas por conceito na tela na sessão de administrador, permitindo a criação de um novo conceito e também modificar conceitos existentes
- Modificando a forma como notas por conceito são calculadas, para calcular a média final do aluno
## [Versão 3.94.211]
- Permitido que se adicione casa decimal na carga horária na matriz curricular. o Valor da hora-aula é definida nas configurações gerais do município.

## [Versão 3.93.210]
- Ordem das etapas ajustada no relatório de Matrículas Anuais

## [Versão 3.95.215]
- Correção de Ficha de notas: Adicionando status para alunos transferidos, evadidos, cancelados ou mortos;
- Novas ferramentas de monitoriamento de saude do sistema;

## [Versão 3.94.214]
- Correção de Ficha de notas: Os valores de frequencia e a contagem de aulas foi revisado e foi adaptada a visualização dos dados para diferenciar
o relatório para ensino intanfil e fundamental menor do fundamental maior;

## [Versão 3.94.213]
- Controle de status a serem considerados na exportação do sagres. Por padrão apenas matriculas com status "matriculado" são envadas. No entanto, usando o diario eletronico, o status de algumas matriculas mudaram para "Aprovado", "Reprovado" e outros. Foi adicionado um controle para optar ou não por considerar esses status na exportação.
- Novo campo na turma para definir o periodo da turma: Anual, 1 Semestre ou 2 Semestre;
- Novo campo na turma para deliberadamente desconsiderar ela na exportação do sagres;

## [Versão 3.93.212]
- Ordem das etapas ajustada no relatório de Matrículas Anuais

## [Versão 3.93.211]
- Ordenando de acordo com a ordem da turma o relatório de ata de notas

## [Versão 3.93.210]
- Corrigindo a busca por aulas em aulas ministradas quando o usuário é um professor da educação infantil
- Ordem das etapas ajustada no relatório de Matrículas Anuais

## [Versão 3.93.209]
- Trocado "Série" por "Etapa" na Ficha de Matrícula
- O Campo 27 da Ficha de Matrícula (Autorização do Termo de Consentimento de Imagem) agora traz preenchido do cadastro do aluno

## [Versão 3.92.209]
- Corrigido o relatório de alunos por escola (Cpg, Rg e Nis), exibindo somente os alunos do ano em que o relatório foi emitido

## [Versão 3.92.208]
- Permitindo o acesso dos coordenadores pedagógicos as telas de frequência de professor e a tela de notas
- Filtrando por escola os professores que podem ser selecionados na tela de frequência de professor

## [Versão 3.92.207]
- Feito com que o aluno rematricule numa turma que havia sido transferida
- Aumentado fonte da ficha de notas
- Inserido campos no cabeçalho da ficha de notas (gênero, filiação, data de nascimento, naturalidade)
- Inserido opção pra imprimir ficha de notas com local/data ou não
- Trocado signatário de inspetor escolar para secretário escolar na ficha de notas
- Adicionado filtro de etapa para as turmas multiseriadas
- Funcionalidade de Professor substituto adicionada.
- Telas relacionadas com frequência e aulas ministradas adapatadas à nova funcionalidade.

## [Versão 3.91.206]
- Corrigido erro ao carregar campo de tipo de unidade em estrutura de unidades e avaliações

## [Versão 3.91.205]
- Retirado obrigatoriedade de preenchimento de senha ao editar cadastro de algum usuário
- Corrigido informações do relatório de Matrículas do ano e Número de Alunos por turma
- Inserido 9º Ano na modalidade de Ensino Fundamental Maior por padrão

## [Versão 3.91.204]
- Criado o relatório de aulas ministradas

## [Versão 3.90.204]
- Adicionado fórmula de cálculo para a média da recuperação final

## [Versão 3.89.204]
- Corrigindo a duplicidade das aulas em aulas ministradas

## [Versão 3.89.203]
- Corrigindo error no tamanho do nome do aluno ao gerar o sagres

## [Versão 3.89.202]
- Modificando o tempo de sessão
- Corrigindo errors relacionados a comparação de variáveis


## [Versão 3.89.201]
- Adicionando o informativo de total de aulas da carga horária e total de aulas ministradas nas telas de aulas ministradas
- Enriquecido Termo de Suspensão com Dados carregados do banco
- Corrigido tamanho da foto 3x4 na ficha de matrícula
- Permitido que um aluno transferido de uma turma possa voltar para a mesma turma
- Inserido coluna turma/ano no relatório de alunos por turma em multisseriados/EJA
- Retirando a chave estrangeira de schedule em class_contents
- Ajuste na view de frequência para a tela de professor, especificamente para alunos com matrícula transferida
- Ajusta na view de classdiary, atribuindo label sobre o status da matrícula do aluno

## [Versão 3.89.200]
- Correção de consulta de cardápio sagres versão nova
- Label de status de matricula adicionado a tela de notas

## [Versão 3.89.199]
- Adicionado a sessão de conteúdo nas aulas ministradas selecionadas na tela de aulas ministradas

## [Versão 3.89.198]
- consertado o cálculo da média final para as turmas eja

## [Versão 3.89.197]
- Correção de consulta de cardápio sagres versão nova

## [Versão 3.89.196]
- Permitindo que o gestor escolar possa criar cardápios no novo módulo de merenda
- Consertada ordem das unidades no relatório de ficha de notas
- Correção na funcionalidade de frequência, especificamente para alunos com matrícula transferida

## [Versão 3.89.196]
- Nota de recuperação semestral só substitui a média semestral caso a recuperação seja maior

## [Versão 3.89.195]
- Corrigido Cartão do SUS, Etapa e Grau de Escolaridade na ficha de matrícula
- Inserido Cartão do SUS, RG do Aluno e CPF do Aluno em documentos entregues no cadastro do aluno

## [Versão 3.88.195]
- Inserido termo de suspensão

## [Versão 3.87.195]
- Adicionando a sessão de conteúdo de aula na tabela de visualização de aulas ministradas
- Corrigida a duplicidade de aulas ministradas ao clicar em salvar

## [Versão 3.87.194]
- Adicionado campo para unificar a frequencia na tela de etapa de ensino
- Adicionando paginação nas telas de ficha AEE

## [Versão 3.87.193]
- Consertado estrutura de notas para as etapas por conceito

## [Versão 3.87.192]
- Corrigindo a exibição de aulas multidisciplinares em aulas ministradas e corrigindo permissões de plano de aula

## [Versão 3.87.191]
- Adicionando logs de arquivos para monitoramento

## [Versão 3.87.191]
- Inserido as abas de base nacional comum e parte diversificadora no relatório de ata de notas da turma
- Inserido certificado de conclusão do aluno

## [Versão 3.86.191]
- Adicionando restrição para que coordenadores pedagogicos e gestores escolares não consigam modificar planos de aula

## [Versão 3.86.190]
- Corrigindo erros internos na impressão de documentos. Não possui impacto nas funcionalidades, apenas nos registros de erro.
- Corrigindo alerta ao adicionar cardápio (interno)

## [Versão 3.86.189]
- Cosertada frequência no módulo de diário de classe para professores
- Consertado multiselect de plano de aula no módulo de diario de classe para professores

## [Versão 3.86.189]
- Filtros de busca adicionados no carregamento de planos de aula pendentes

## [Versão 3.86.188]
- Criando a tela de validar aulas ministradas, permitindo somente a visualização das aulas
- Corrigindo a duplicidade ao salvar plano de aula
- Inserido cor/raça na planilha de exportação de alunos

## [Versão 3.85.188]
- Retirando a obrigatoriedade das habilidades para plano de aula de educação infantil
- Permitindo a adição de habilidades de disciplinas diferentes em planos de aula somente para a educação infantil

## [Versão 3.85.187]
- Permitindo a adição de habilidades de disciplinas diferentes em planos de aula para etapas de fundamental menor

## [Versão 3.85.186]
- Correção na funcionalidade de frequência de aluno transferido.

## [Versão 3.85.185]
- Adicionada a exibição da data de matricula do aluno em uma turma na aba de matrículas no formulário do aluno

## [Versão 3.85.184]
- Aumentado o limite de caracteres dos campos das fichas aee
- Permitindo a visualização das fichas AEE para os gestores escolares e coordenadores

## [Versão 3.85.183]
- Retirada a obrigatóriedade do campo de validade no lançamento de estoque
- Corrigido o erro que ao adicionar um alimento, modificava o valor de uma outra escola que já tinha esse alimento salvo
- Realizada correção na tabela de plano de aula, onde após renderizar a tabela não era apresentado o campo de busca.

## [Versão 3.85.182]
- Consertado relatório de Notas Por Aluno.
- Correções no módulo sagres

## [Versão 3.85.181]
- [Sagres] Adicionado suporte para o par de modalidades (1, 3) e (3, 1).
- [Sagres] Permitida a validação do par de modalidades (3, 3).

## [Versão 3.85.180]
- Correções para componentes curriculares não adicionados ao quadro de horário.

## [Versão 3.85.179]
- Adicionado funcionalidade que permite manter informações na matrícula do aluno de um período no qual o aluno ficou afastado.

## [Versão 3.84.178]
- Criado o módulo de ficha AEE, permitindo o cadastro, alteração e relatórios de fichas de alunos pertencentes a turmas AEE

## [Versão 3.83.178]
- Nomes dos campos em plano de aula corrigidos e funcionalidade de recursos corrigida.
- Campo metodologia agora suporta uma string maior.

## [Versão 3.83.177]
- Adicionado cálculo de médias semestrais

## [Versão 3.83.176]
- Corrigindo o relatório de professores por escola para que o mesmo exiba somente os professores da escola que estão ligados a turmas

## [Versão 3.83.175]
- Adicionado filtro por escola, etapa e disciplina na listagem de plano de aula.
- Adicionado validação para cadastro de novos usuários no sistema.

## [Versão 3.82.175]
- Realizado correção para inconsistência para alunos nascidos no ano corrente

## [Versão 3.82.174]
- Modificado campo para Tipo de atividade no relatório de Alunos por Turmas.

## [Versão 3.82.173]
- Unificada a frequência para turmas multisseriadas

## [Versão 3.82.172]
- Foram inseridas três exportações em csv na tela do administrador, para alunos, notas e faltas

## [Versão 3.81.172]
- Ao adicionar CPF no registro de professor sem CPF, um novo usuário é criado.
- Ao importar dados do Edcenso, professores com CPF terão seus usuários criados.
- Adicionado Sábado letivo aos cardápios
- Modificando a forma como o professor é excluído, para que seja de acordo com o id do professor e não pelo id do inep
- Implementado validações para detectar inconsistências em casos de alunos matriculados em escolas duplicadas ou em turmas regulares.

## [Versão 3.81.171]
- Retirando a obrigatóriedade do código da escola sede no formulário de escola

## [Versão 3.81.170]
- O relatório do Diário Eletrônico foi atualizado para incluir o nome das turmas correspondentes para cada aluno.

## [Versão 3.81.169]
- Modificando a visualização da etapa relacionada ao educacenso no formulário de etapas

## [Versão 3.81.168]
- View "enrollment_classroom" e relatórios de matrícula atualizadas.

## [Versão 3.81.167]
- Realizada correção na funcionalidade de frequência para o caso de alunos com situação de matrícula como transferido em turma.

## [Versão 3.81.166]
- Realizada correção do turno no quadro de horário.

## [Versão 3.81.165]
- Adicionando redirecionamento para inconsistências de Unidade Gestora para o Sagres

## [Versão 3.81.164]
- Adicionada aba para visualização das turmas dos professores na tela do professor

## [Versão 3.81.164]
- Adicionando o código na exibição da tabela de alunos

## [Versão 3.81.163]
- Adicionando o código na exibição da tabela de turmas

## [Versão 3.81.162]
- Adicionando o código na exibição da tabela de professores

## [Versão 3.81.161]
- Adicionado recuperações parciais

## [Versão 3.80.161]
- Refatoradas variáveis para utilizar o post, através de uma função do Yii.
- Modificada a ordem dos parâmetros da função getSchedulesFromMajorStage.

## [Versão 3.80.160]
- Correção na opção da data máxima da função renderDatePickerFinal.

## [Versão 3.80.159]
- Método actionValidate do CensoController refatorado, implementando váriaveis.
- Processar instrutores, garantindo que cada instrutor seja validado apenas uma vez.

## [Versão 3.80.158]
- Alterado o botão Cancelar Matrícula por Excluir Matricula.

## [Versão 3.80.157]
- Inserido opção de situação de matrícula "AVANÇADO" no campo "Situação de Matrícula"
- Adequado o sistema para o Educacenso 2024

## [Versão 3.79.157]
- Corrigida ficha de matricula do aluno ao imprimir.

## [Versão 3.79.156]
- Realizadas correções no módulo Sagres para evitar a contagem de CPFs de estudantes, evitando duplicações.

## [Versão 3.79.156]
- Permitido com que se adicione ou remova aulas no quadro de horário, mesmo quando houver preenchimento de frequência ou quadro de horário

## [Versão 3.79.155]
- Efetuadas correções para o chaveamento do professor com o seu usuário

## [Versão 3.79.154]
- Adicionada uma regra de validação para mostrar um erro caso tente cadastrar uma certidão inválida.

## [Versão 3.79.152]
- Realizadas correções no módulo Sagres para evitar a contagem de CPFs de estudantes duplicados.

## [Versão 3.79.151]
- Realizadas correções no módulo Sagres para evitar a contagem de CPFs de estudantes, evitando duplicações.

## [Versão 3.79.150]
- Permitido com que se adicione ou remova aulas no quadro de horário, mesmo quando houver preenchimento de frequência ou quadro de horário

## [Versão 3.79.149]
- Efetuadas correções para o chaveamento do professor com o seu usuário

## [Versão 3.79.148]
- Adicionada uma regra de validação para mostrar um erro caso tente cadastrar uma certidão inválida.

## [Versão 3.79.147]
- Retirada a cor de fundo cinza do input da data inicial
- Adicionado input de data final
- Corrigido link de limpar input das datas

## [Versão 3.78.146]
- Resolvido o problema de conflitos de CPF do mesmo usuário ao atualizar as informações de um estudante existente

## [Versão 3.78.145]
- Corrigida tela do educacenso, erro: Professores - Há professores sem componentes curriculares/eixos vinculados à Turma.
-
## [Versão 3.78.144]
- Correção para a modalidade no relatório de Alunos por Turma.

## [Versão 3.78.143]
- Correção no relatório de 'Alunos com Idade Incompatível por Turma'

## [Versão 3.78.142]
- Adicionados estilos de overflow e altura ao contêiner do acordeão para uma melhor experiência de rolagem.
- Ajustada a estrutura da iteração de dados do aluno para acomodar arrays multidimensionais potenciais.
- Adicionados estilos de redimensionamento e altura à área de texto para uma aparência mais consistente.
- Refatorada a maneira como os dados do aluno são armazenados e atualizados.

## [Versão 3.78.141]
- Alterada de lugar a atribuição da option contendo select na GradesController.

## [Versão 3.78.140]
- Correção na barra de rolagem da tela de frequência de alunos.

## [Versão 3.78.139]
- Correção no relatório de ficha individual

## [Versão 3.78.138]
- Efetuadas correções no SQL responsável pela contagem das faltas dos alunos

## [Versão 3.78.137]
- corrigido erro na tela de estoque do novo módulo de merenda
- Realizado validação para quadro de horários sem componentes

## [Versão 3.78.136]
- Datepicker modificado para apresentar as informações em português
- Correção para inconsistências relacionadas a classes

## [Versão 3.78.135]
- Adicionando funcionalidade de validação de planos de aula
- Criando novo tipo de usuário e visibilidade "Coordenador"

## [Versão 3.77.135]
- Adicionado novas inconsistências para a falta de componentes curriculasres
- Consertado lentidão na tela de estoque
- Adicionado novas inconsistências para a falta de componentes curriculasres
- Correção ao pegar data de aniversário do estudante
- Foi corrigido para incluir o intervalo de 1900 até o ano corrente

## [Versão 3.77.134]
- Consertado tela de frequencia para os professores
-
## [Versão 3.77.133]
- Realizado correções nas validações das datas para Professor, Estudante e Escola
- Correção no id da classe para as inconsistências
-
## [Versão 3.78.132]
- Adicionado campo para a assinatura do diretor
- Adicionado unidades de medida para o lançamento no estoque

## [Versão 3.77.132]
- Adicionado correção para a tamanho da descrição da merenda
- Criando as telas relacionadas a agricultor no novo módulo de merenda escolar

## [Versão 3.76.131]
- Adicionado gerência de editais anuais de aquisição de gêneros alimentícios da agricultura familiar e empreendedor familiar rural

## [Versão 3.76.130]
- Correção no conteúdo ministrado em sala de aula

## [Versão 3.76.129]
- Corrigir a funcionalidade de cadastrar porções em refeições de cardápio
- Ajustar banco de dados para adequar ao novo fluxo da tela de atualizar cardápio

## [Versão 3.76.128]
- Corrigido erro que não mostrava o nome da escola e das turmas nas inconsistências sagres
- Corrigido na busca por profissional na mesma escola

## [Versão 3.76.127]
- Corrigido erro que não saía do painel de cadastros pendentes, referente à matriz curricular e estrutura de notas

## [Versão 3.76.126]
- Gestor autorizado para gerar os relatórios da escola.
- Correção no redireccionamento para o aluno nas incoerências sagres

## [Versão 3.76.125]
- Adicionado registro de profissional em mais de uma escola

## [Versão 3.75.125]
- Integrado os bancos utilizados por Boquim/SE.

## [Versão 3.75.123]
- Correção do inep_id para a escola.
- Alteração na seleção do mês no calendário: agora só é possível selecionar até o mês corrente.

## [Versão 3.75.122]
- Adicionada lógica, para que ao reaproveitar turmas, os alunos do ano de 2023 entrarão como matriculados.

## [Versão 3.74.121]
- Correção no relatório de professores por escola
- Adicionado gerência de editais anuais de aquisição de gêneros alimentícios da agricultura familiar e empreendedor familiar rural

## [Versão 3.74.120]
- Modificado a controler de grades, ao salvar as Grades Releases.
- Adicionado um novo parametro ao contrutor de ChageStudentStatusByGradeUsecase.
- Melhorado o initialization da tela.

## [Versão 3.74.119]
- Inserido painel de cadastros pendentes na tela inicial

## [Versão 3.73.119]
- Renomeado o head dos relatórios do municipio de Poço Dantas.
- Adicionado cep formatado da escola.

## [Versão 3.73.118]
- Inserido painel de cadastros pendentes na tela inicial

## [Versão 3.73.118]
- Removido acesso para edição do calendário pelo gestor

## [Versão 3.73.117]
- Foi adicionado o case para selecionar o alias para a modalidade

## [Versão 3.73.116]
- Funcionaldide gerenciar "Aulas Ministradas" corrigida, agora são apresentados somente os dias em que há aula daquela disciplina
- Adicionado ckeckbox: Gerar arquivo excluindo alunos sem CPF
- Correções nas anotações do arquivo sagres.
## [Versão 3.73.115]
- Adicionado novas medidas para os pratos do cardápio

## [Versão 3.72.115]
- Adicionado Modal para adicionar novos recursos na tela de plano de aula.
- Alteração na estrutura do banco de dados referente ao tipo de recurso cadastrado em um plano

## [Versão 3.72.114]
- Adicionada a opção "Não possui" na tela de enrollment.

## [Versão 3.72.113]
- Adicionando o botão de ordem alfabética na aba de ordem de diário no formulário de turmas

## [Versão 3.71.113]
- Calendário ajustado para permitir sua extensão para ano(s) seguinte(s).
- Eventos de início e fim de ano letivo removidos. O intervalo letivo será definido no momento da criação/edição do calendário.
- Adicionado seletor de calendário na turma.

## [Versão 3.71.113]
- Adicionado módulo de dashboard

## [Versão 3.70.113]
- Corrigindo o estilo da tela de estoque, as colunas status e entrada/saida atualizadas para facilitar a usabilidade

## [Versão 3.70.112]
- Consertado listagem de refeições

## [Versão 3.70.111]
- Renomeado o head dos relatórios do municipio de Poço Dantas.

## [Versão 3.70.110]
- Adicionado atualização de documentos e endereço do aluno com base na identificação (id).
- Adicionado bcrypt para autenticação de usuários
- Adicionado bcrypt na criação do instrutor
- Adicionado classe PasswordHasher
- Adicionado bcrypt para criação de usuários admins
- Adicionado bcrypt para criação de usuários

## [Versão 3.69.110]
- Adicionado relatório de lista de compras

## [Versão 3.68.110]
- Obtenção do CPF do estudante corrigida

## [Versão 3.68.109]
- consertado listagem de refeições

## [Versão 3.68.108]
- Corrigido condição para mostrar as habilidades do plano de aula.
- Excluido * a mais da tela de plano de aulas.

## [Versão 3.68.107]
- Corrigindo a disposição de unidades de lançamento de notas de búzios, permitindo que sejam adicionadas not
as maiores de 10 em lançamento de notas e adicionada a verificação de recuperação final

## [Versão 3.68.106]
- Corrigindo relatório de ficha individual de aluno, que estava apresentando informações incorretas ou desnecessárias

## [Versão 3.68.105]
- Excluido * a mais da tela de aulas ministradas.
- Foi adicionado o envio do código do município para atender à recente exigência da SEDSP
- Adicionado sincronização direta dos dados do aluno, com importação automática de turmas, se necessário.
- Adicionado atualização de documentos e endereço do aluno com base na identificação (id).
- Adicionado bcrypt para autenticação de usuários
- Adicionado bcrypt na criação do instrutor
- Adicionado classe PasswordHasher
- Adicionado bcrypt para criação de usuários admins
- Adicionado bcrypt para criação de usuários

## [Versão 3.68.104]
- Adicionado a opção Ensino Fundamental dentro da escolaridade na tela de alunos.
- Corrigido campo ao salvar a escolaridade dos alunos.

## [Versão 3.68.103]
- Adicionando notas por conceito no lançamento de notas de búzios

## [Versão 3.67.103]
- Adicionada funcionalidade de excluir atendimento de professional individualmente e atualização do layout do formulário

## [Versão 3.66.103]
- Corrigindo o cálculo de média final na tela de lançamento de notas de buzios e adicionando notas por conceito em lançamento de nota

## [Versão 3.65.103]
- Corrigindo inconsistências na tela de lançamento de notas de búzios, abilitando as telas relacionadas a notas


## [Versão 3.65.102]
- Adicionada funcionalidade de excluir atendimento de professional individualmente e atualização do layout do formulário
- Corrigindo ano de exportação do sagres
## [Versão 3.65.103]
- Correção da funcionalidade de atualizar turma, que estava transferindo as turmas entre as escolas

## [Versão 3.65.102]
- Adicionando filtros nas unidades de medida a depender da comida selecionada na tela de estoque

## [Versão 3.65.101]
- Criação da tela de lançamento de notas

## [Versão 3.64.101]
- Criada a tela de gestão de estoque e de solicitações no modulo de merenda

## [Versão 3.63.101]
- Corrigido o estilo e padronização das caixas de texto na tela de cadastrar e atualizar usuário

## [Versão 3.63.100]
- Corrigido a questão das notas sumirem quando eram salvas

## [Versão 3.63.99]
- Corrigido a visibilidade de aulas datas em lançamentos de notas

## [Versão 3.62.99]
- Funcionalidade de remover matrícula de aluno em turma atualizada

## [Versão 3.62.98]
- Criada migration que adiciona os campos de aulas dadas na tabela referente a lançamento de notas

## [Versão 3.62.98]
- Criada migration que adiciona os campos de aulas dadas na tabela referente a lançamento de notas

## [Versão 3.61.98]
- Criados os testes de aceitação do formulário de gerenciar etapas

## [Versão 3.60.98]
- Adicionando o campo de aulas dadas na tela de lançamento de notas

## [Versão 3.59.98]
- Adicionada coluna de aulas dadas no relatório de ficha individual do aluno
- Adicionada a coluna de ficha individual em lançamento de notas

## [Versão 3.58.98]
- Corrigido os icones do acordeão na aba de matrícula do formulário de aluno
- Corrigida a animação e a cor de fundo do acordeão de diário de aula

## [Versão 3.58.97]
- Corrigindo a responsividade do formulário de aluno

## [Versão 3.58.96]
- Modificado a estrutura da aba de matrícula no formulário de aluno de tabela para acordeão

## [Versão 3.57.96]
- Adicionado botão de exclusão à tabela de estoque em merenda

## [Versão 3.57.95]
- Possibilitando a criação do relatório de ata de conselho de classe para turmas do 9° ano
- Adicionado o campo de observação no relatório de ata de conselho de classe
## [Versão 3.57.94]

- Corrigido os icones da tela de merenda escolar
- Modificada a mensagem de exclusão de estoque
## [Versão 3.57.93]
- Adicionado o atalho para alterar senha do usuário na barra lateral

## [Versão 3.57.92]
- adicionando quinto e sexto ano como ensino fundamental menor
## [Versão 3.56.92]
- Adicionado a opção de excluir cardápio
- Permitido a alteração da data de criação do cardápio

## [Versão 3.56.90]
- Adicionado a opção de excluir cardápio
- Permitido a alteração da data de criação do cardápio

## [Versão 3.55.91]
- Relatório de Total de Alunos Matriculados por Escola (somente administrador)

## [Versão 3.55.90]
- Adicionar botão de excluir usuário em gerenciar usuários

## [Versão 3.54.90]
- A tela de frequência foi corrigida para que agora carregue a tabela de frequência
- Adicionada rolagem para corrigir visualisação da tabela deA tela de frequência foi corrigida para que agora carregue a tabela de frequência.

## [Versão 3.54.90]
- Corrigido o alinhamento e a responsividade dos campos do formulário de escola

## [Versão 3.54.89]
- Permitindo que alunos com nacionalidade  estrangeira possam adicionar informações no campo de cpf
 e documentos no formulário de adicionar aluno

## [Versão 3.54.88]
- Retirado botão da aba de 'Ordem no Diario' adicionado icones na lista de alunos na mesma aba

## [Versão 3.54.87]
- Corrigido a permissão para o cancelamento da matrícula do aluno

## [Versão 3.54.86]
- Adicionar o campo abreviação em componentes curriculares
- Adicionar rolagem em carga horária em quadro de horário

## [Versão 3.53.86]
- Adicionando Associação de Usuários de professores com Registros de Professor

## [Versão 3.53.85]
- Corrigido o erro que não permitia replicar alterações para todas as semanas subsequentes em quadro de horário

## [Versão 3.53.84]
- Alterado filtros em frequência

## [Versão 3.53.83]
- Quantidade de Alunos Matrículados por Período por Turma
- Quantidade de Alunos Matrículados por Período na Escola
- Quantidade de Alunos Matrículados por Período de todas as Escolas

## [Versão 3.50.83]
- Quantidade de Turmas por Escola

## [Versão 3.49.82]
- Relatório de CPF, RG e NIS do Alunos por Turma
- Relatório de CPF, RG e NIS do Alunos por Escola
- Relatório de CPF, RG e NIS do Alunos de Todas as Escolas

## [Versão 3.46.82]
- Relatório de Alunos Benefeciários do Bolsa Família por Turma
- Relatório de Alunos Benefeciários do Bolsa Família de Todas as Turmas
- Relatório de Alunos Benefeciários do Bolsa Família de Todas as Escolas

## [Versão 3.42.83]
- Consertado tela de cadastro de usuário

## [Versão 3.43.82]
- Relatório de Quantidade de Turmas por Escola (somente administrador)

## [Versão 3.42.82]
- Ficha Individual 1º e 2º Segmento

## [Versão 3.41.82]
- Consertado paginação na tela de plano de aula
## [Versão 3.41.81]
-  tirado filtro de disciplinas na tela de  diário de classe
## [Versão 3.41.80]
- Módulo de Boletim adicionado

## [Versão 3.40.80]
- As colunas de situação na série e tipo de matrícula foram modificadas no relatório de matrícula.

## [Versão 3.40.79]
- Alterada a validação nos inputs de notas na tela de Notas

## [Versão 3.40.78]
- Criado multiselect para os planos de aula no módulo de diário de classe

## [Versão 3.39.78]
- Criado os relatórios de alunos com deficiência por turma e por escola

## [Versão 3.38.78]
- Correções foram efetuadas no relatório de rendimento escolar por atividades

## [Versão 3.37.75]
- Adicionado o campo pcd no relatório de matrícula

## [Versão 3.37.76]
- Relatório Dados Estatísticos

## [Versão 3.36.76]
- O botão inoperante de calcular média na página de notas foi removido

## [Versão 3.36.75]
- Relatório de transferência da turma
- Relatório de transferência da escola
- Relatório de transferência de todas as escolas (somente administrador)

## [Versão 3.35.75]
- criado campo de observação de aula por aluno e adicionada validação no campo de justificativa de falta para desativa-lo quando
o aluno não tiver uma falta cadastrada nesse dia

## [Versão 3.34.75]
- Corrigidos os erros de estilo
- Retirado o botão de pesquisa do formulário de aulas ministradas

## [Versão 3.34.74]
- O botão inoperante de calcular média na página de notas foi removido

## [Versão 3.33.73]
- Correção na altura da caixa de seleção de escolas no formulário de usuário
- Um bug que fazia alguns alunos não aparecerem no relatório de transporte foi corrigido

## [Versão 3.33.72]
- Relatório de Professores por Escola (somente para administrador)
- Relatório de Professores por Etapa

## [Versão 3.31.72]
- Na aba de matrícula a informação de turno da turma foi adicionada

## [Versão 3.30.72]
- adicionado módulo de diário de classe para professores

## [Versão 3.29.72]
- Agora é possível visualizar a senha digitada no login, alteração de senha e edição de usuário

## [Versão 3.28.71]
- Corrigido o estilo do alerta de quadro de horários em aulas ministradas
- Corrigido o tamanho do campo de texto no modal diário de aula

## [Versão 3.28.70]
- Campos de data de nascimento de filiação do aluno adicionados

## [Versão 3.27.70]
- Corrigido o tamanho e a posição do botão de pesquisa em aulas ministradas

## [Versão 3.27.69]
- Corrigido o estilo e responsividade da tela de aulas ministradas
- Criação do estilo da classe accordeon

## [Versão 3.26.69]
- select de turmas em matrícula em grupo consertado
- salvando o nome civil do aluno

## [Versão 3.26.67]
- Alerta de exclusão de estudante
- Profissional de apoio agora aparece no relatório de assistente educacional
- País de origem agora aparece corretamente quando salvo

## [Versão 3.26.64]
- Agora existe uma aba para cadastro de gestor escolar no formulário de cadastro de escola

## [Versão 3.25.64]
- O relatório de rendimento escolar por atividade agora exibe as informações corretamente

## [Versão 3.25.63]
- Agora o formulário de matrícula ao atualizar retorna para o formulário com os dados salvos

## [Versão 3.25.62]
- Na tela de plano de aula os GIFs de loading foram atualizados
- A cor do botão no card de justificativa quando o mouse passa em cima foi atualizado

## [Versão 3.25.60]
- O relatório Alunos por Turma foi atualizado

## [Versão 3.25.59]
- Relatório CNS por Turma
- Relatório CNS da Escola
- Relatório CNS de Todas as Escolas (somente para administrador)

## [Versão 3.24.59]
- Um bug que fazia gerar RA não funcionar corretamente foi corrigido

## [Versão 3.24.58]
- Adicionamento versão para arquivos css, resolvendo problema
com cache do style

## [Versão 3.24.57]
- Alterado o estilo da tela de aulas ministradas
- Criação de variações da classe table

## [Versão 3.23.57]
- O campo duplicado na matrícula de estudante foi removido
- Agora não é possível cadastrar CPF inválidos no formulário de profissionais
- A caixa de seleção de componente curricular/eixo e seu título foram corrigidos
- O bug do ícone de imprimir em Aulas Ministradas foi corrigido

## [Versão 3.22.53]
- Campo de data de transferência do aluno foi definido como obrigatório
- Validação para a data de transferência do aluno adicionada
- Novo módulo de gestão para componentes curriculares

## [Versão 3.22.52]
- adicionando campos de observação e data de transferência no formulário de transferência

## [Versão 3.21.52]
- O cabeçalho de ata de conselho de classe teve seus erros de sintaxe corrigidos

## [Versão 3.21.51]
- Alterado a label e o placeholder de nome nos formulários de professor e aluno

## [Versão 3.21.50]
- Corrigido a animação de carregamento fora de estrutura fixa e colocando a animação com símbolo do tag na tela de Estrutura de Unidades e Avaliações

## [Versão 3.21.49]
- Corrigido a pré seleção no select de cargo no formulário de usuário

## [Versão 3.21.48]
- O seletor de turma final agora é exibido corretamente
-
## [Versão 3.21.47]
- Espaçamento dos botões na tela de relatórios foi corrigido

## [Versão 3.21.46]
- adicionada a opção outros no select de instituição de ensino superior

## [Versão 3.21.45]
- Agora é possível adicionar até 2 professores regentes por turma

## [Versão 3.20.45]
- O erro ao deletar professores sem documentos e endereços cadastrados foi corrigido


## [Versão 3.20.44]
- Novo relatório de acompanhamento avaliativo dos alunos

## [Versão 3.19.44]
- Corrigido a margem dos checkbox no formulário de escola

## [Versão 3.19.43]
 - Corrigido o espaçamento dos checkbox no formulário de escola e o alinhamento dos campos desse formulário foi ajustado

## [Versão 3.18.42]
- Em turmas, ata de notas agora exibe as notas corretamente
- O campo de inserção da instituição de ensino superior no formulário do professor foi corrigido

## [Vesão 3.18.41]
- Ajuste na largura para impressão do relatório de matrícula
- Adição de legendas para o relatório de matrícula
- Modificação do formulário de gerar ata de conselho de classe
- O bug de repetição dos professores no ata de conselho de classe foi corrigido

## [Versão 3.18.38]
- Modelo de ata de conselho de classe de 6º ao 9º ano adicionado
- Modelo de ata de conselho de classe de ensino médio adicionado

## [Versão 3.16.38]
- No relatório trimestral o cabeçalho com as informações do aluno foi adicionado a primeira página
- No relatório trimestral de 1ºANO, 2º ANO e 3º ANO o cabeçalho de buzios foi corrigido para a logo ficar posicionada corretamente
- Agora todos os botões do módulo relatórios abrem o relatório em uma nova aba

## [Versão 3.17.35]
- Adicionando campo de truno no cadastro de cardápio
## [Versão 3.16.35]
- Mudando a ordenação 'default' dos alunos na página Ordem no Diário
- Colocado campo de número do ató no formulário de escola
## [Versão 3.16.33]
- Correções nos formulários de alunos e professores

## [Versão 3.16.32]
- Agora as notas são salvas e calculadas corretamente

## [Versão 3.16.31]
- correção na tela de calendário
## [Versão 3.16.30]
- Consertado modal na tela de aulas ministradada que não estava salvando

##  [Versão 3.16.29]
- Retirado o botão de transferência de aluno para novos registros
## [Versão 3.16.28]
- Adicionada a funcionalidade de transferêcia de alunos entre escolas
## [Versão 3.15.28]
- O estilo das telas de merenda foram modificados

## [Versão 3.15.27]
- O ícones de carregamentos foram modificados

## [Versão 3.14.27]
- O estilo da tela de relatórios, administração, Sagres e SEDSP foi alterado

## [Versão 3.13.27]
- Adicionada funcionalidade para gerenciar a ordem dos alunos no diário
## [Versão 3.12.27]
- Corrigida a paginação no formulário de cadastro e alterção de escolas
## [Versão 3.12.26]
- Novo estilo de caixas de diálogo

## [Versão 3.11.26]
-  Corrigido layout da página de relatório de diário eletônico
## [Versão 3.11.25]
- Cabeçalho de Ações corrigido

## [Versão 3.11.24]
- Correção de desempenho ao carregar muitos registros na tela de alunos corrigida

## [Versão 3.10.24]
- Adicionada uma coluna na listagem de alunos
- Adicionada coluna de matrícula na listagem de alunos em turmas
- Alterada a validação nos campos de nome para permitir acentuação
- Verificação no formulário de criação de turmas nos checkbox em 'tipo de atendimento' consertada
- Corrigido erro no espaçamento dos checkboxs

## [Versão 3.10.23]
- Agora as ações de deletar professores e estudantes funcionam corretamente

## [Versão 3.10.22]
- Agora os relatórios de turmas funcionam corretamente

## [Versão 3.10.21]
- Os campos de matriz curricular foram padronizados

## [Versão 3.10.20]
- Campo de observação adicionado no formulário de matrícula do aluno

## [Versão 3.9.20]
- Agora as turmas sem alunos aparecem no relatório de alunos por turma
- Bug no nome da turma no relatório de alunos por turma corrigido

## [Versão 3.9.19]
- Corrigida responsividade no formulário de alunos

## [Versão 3.9.18]
- Estilo das caixas de filtros corrigidos


## [Versão 3.9.17]
- Agora na tela de login o "Lembra-me" agora é "Mantenha-me conectado"


## [Versão 3.9.16]
- O Bug para algumas etapas de ensino no formulário de turmas foi corrigido

## [Versão 3.9.15]
- Agora o campo nome social agora é Nome de Apresentação que pode ser usado ou não para nome social
- Agora o campo de nome civil fica oculto e é exibido um checkbox com "Esse é um nome social?" relacionando com o campo "Nome de Apresentação"

## [Versão 3.9.13]
- Relatório de Cardápios Especiais
- Aba Saúde adicionada no formulário de aluno

## [Versão 3.8.13]
- Correções nos formulários do módulo Sagres.
- Correção da validação do CPF.
- Agora o CPF do responsável é obrigatório.
- No formulário de professores agora as cidades aparecem corretamente.
- Ícone do Sagres adicionado na sidebar.
- Correção visual no formulário de transferência.
- Correção visual nos botões.
- Nos formulários agora aparecem textos nas caixas vazias indicando o que deve ser inserido.
- Nos formulários o visual das seções foram alteradas.
- Correção de bugs e visual no formulário de plano de aula.

## [Versão 3.4.7]
- Módulo Sagres adicionado

## [Versão 3.3.7]
- Justificativa de falta para o professor

## [Versão 3.2.7]
**Melhorias**
- botões alterados e formulário de criação de plano de aula mudado

## [Versão 3.2.6]
- As linhas da tabela não podem mais ser selecionadas. Os filtros foram removidos dos botões de ação que agora estão agrupados em uma única coluna.

## [Versão 3.2.5]
- Agora os acentos são corrigidos no censo escolar

## [Versão 3.2.4]
- Correções nos formulários de escola e turma
- Os botões do ativar/desativar usuário agora têm texto flutuante para indicar qual ação os botões de ação fazem e a largura da coluna foi modificada

## [Versão 3.2.2]
**Melhorias**
- Implementação de tabelas dinâmicas com novos recursos de paginação, pesquisa, ordenação e responsividade

## [Versão 3.1.2]
**Melhorias**
- Agora os campos de ato de reconhecimento e regulamentação do cadastro de escolas são obrigatórios

## [Versão 3.1.1]
**Melhorias**
- Alterar valores de anos anteriores com o mesmo login sem precisar acessar o ano

## [Versão 3.0.1]
**Melhorias**
- Pesquisa de aluno por inep_id
- Alteração do botão de próximo para salvar na edição de aluno
- Inep_id dos alunos nos relatórios
- Opção de ativar/desativar usuários
- Bloqueio de duplicidade de alunos (CPF - Certidão - Nome)

## [Versão 3.0.0]
**Melhorias**
- Novo design

## [Versão 2.13.1]
**Melhorias**
- Inserido Campo de Justificativa na Frequência

## [Versão 2.13.0]
**Melhorias**
- Responsividade no Diário Eletrônico
- Melhorias no quadro de horário e Calendário Escolar
- Melhoria Visual
- Diário Eletrônico
- Login de Professor
- Adaptação de Campos Para o EducaCenso 2022 (Exportação) - v.5
- Gerenciamento de Etapas para Notas por Conceito
- Aprimoramento da Função Calendário Escolar
- Quadro de Horário Remodelado
- Frequência Remodelada
- Calendário Remodelado

**Bugs Corrigidos**
- Relatório do Bolsa Família


## [Versão 2.11.9]
**Bugs Corrigidos:**
- Redirecionamento automático quando sessão expira.
- Correção na gestão de usuários que estavam removendo os vinculos

## [Versão 2.11.7]
**Melhorias:**
- Adicionado módulo de gestão de usuários.

## [Versão 2.10.7]
**Melhorias:**
- Ampliar o acesso a funcionalidade de frequencia para os demais anos.
- Sabado letivo habilitado por padrão na frequência.
- Exibir a versão do TAG na tela de Login
- Habilitar o conceito de FORMS do TAG
- Habilitado novos formulários

**Bugs Corrigidos:**
- Correção no relatório do Bolsa Familia restrição por escola
- Tradução do termo em inglês na tela de adicionar professor a turma de New Discipline e Data 1 e Data2

## [Versão 2.10.6]

**Bugs Corrigidos:**
- Buscar por documentos dos alunos leva em consideração apenas o ID e não mais o INEP_ID;
- Correção na função Educacenso.

**Funcionalidades:**
+ Inclusão função importer de IDS do CENSO


## [Versão 2.10.5]

**Melhorias:**
- Remoção da função de centralizador/admin mesclada com a versão atual.
- Melhoria no sistema de multiplas instâncias.
- Remoção da função gestão de resultados.
- Reaproveitamento de turmas ordenando em ordem alfabetica.
- Inclusão de todos os relatórios e formulários existentes do TAG.
- Adicionada função de download do arquivo do educacenso..
- Separação do arquivo de configuração do banco de dados

**Bugs Corrigidos:**
- Buscar por documentos dos alunos leva em consideração apenas o ID e não mais o INEP_ID;

**Funcionalidades:**
- Adicionado nova funções para o educacenso

## [Versão 2.10.4]

**Melhorias:**
- Adicionado changelog para exibir as alterações de versões.
- Removido os gráficos da dashboard: alunos matriculados, base de dados e cadastros anuais.
- Diminuição do menu lateral (botões menores).
- Destaque no item ativo e pseudo classe hover no menu lateral.
- Criação de arquivo config.php para armazenar parametros de configurações do TAG.
- Melhoria na tela Inicial de Gestão de Resultados
- Atualização do espaço campo pendente
- Adicionado Novo Relatório de Documentos Pendentes e Participantes do Bolsa Família.
- Adicionado nova função mural de recados.
- Corrigir quebra de linha após cabeçalho: Students In Alphabetical Order Relation
- Relação de Alunos e Telefone(Próxima atualização)
- Código verificador em todos os relatórios gerados pelo sistema.
- Tela de Login agora exibi o nome da instância para facilitar identificação.
- Alteração nos formulários padrões com preenchimento dinâmico.
- Correções em documentos pedentes.

**Bugs Corrigidos:**
- Correção na página inicial de turmas
- Removido função que eliminava duplo espaço na busca por nome, por motivos de compatibilidade.

