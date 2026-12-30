# Changelog

Só as mudanças feitas neste fork, a partir de 2026-08-24 (o que veio do plugin original não está aqui). Um bloco por dia, do mais novo para o mais antigo. Formato fixo: `## AAAA-MM-DD` e uma linha `- ` por mudança (a tela do plugin lê este arquivo).

## 2026-12-29
<!-- v0.15.0 -->
<!-- v0.16.0 -->
- Na API de contatos, o bloco customObjects aceita a chave match (lista de apelidos de campos). Item sem id: se já existir um item do objeto com esses valores, ele é atualizado; senão, é criado. Assim um único pedido faz criar ou atualizar vários itens
- Na chave match da API de contatos, a validação por tipo de campo agora funciona: decimal com vírgula, data fora de AAAA-MM-DD, data e hora sem hora, e operadores como >= em campo numérico ou de data são recusados com erro 400

## 2026-12-09
<!-- v0.12.1 -->
<!-- v0.12.2 -->
<!-- v0.13.0 -->
<!-- v0.14.0 -->
- No modal de campo, os interruptores Sim/Não (Obrigatório, Mostrar nas listas, É identificador único) agora usam o mesmo visual dos outros interruptores do Mautic, sem o fundo branco e vermelho antigo
- No modal de campo, ligar É identificador único marca Obrigatório como ativo e o trava; desligar destrava
- No modal de campo, a aba Validação virou Configuração (com abas Geral, Configuração e Propriedades traduzidas) e agora reúne Obrigatório, Mostrar na lista do objeto, Mostrar na lista do contato e É identificador único
- Na lista de opções do campo, a alça de ordenar fica à esquerda e o X vermelho de remover fica à direita
- Na tela de edição do Custom Object, o painel lateral (tipo, categoria, ativo) aparece só na aba Detalhes
- Aba Campos redesenhada como a tela de filtros do segmento: cabeçalho fixo (Tipo, Label, Alias, Valor padrão, Opções, Ações), selos Obrigatório (asterisco roxo) e Único (1 laranja) na primeira coluna, valores somente leitura (dá para selecionar e copiar) e as opções de cada campo em uma lista
- A barra compacta de adicionar campo flutua na parte de baixo e só aparece na aba Campos

## 2026-12-08
<!-- v0.12.0 -->
- Com o plugin MCP instalado, a ferramenta custom_objects_get_definition passa a devolver a descrição de cada campo (omitida quando vazia)
- Com o plugin MCP instalado, custom_objects_apply_definition copia a descrição dos campos da definição: em campo já existente só copia se o destino não tiver descrição; em campo novo sem descrição a aplicação inteira é recusada (a resposta lista os campos em missingDescription) até informar o mapa descriptions com a descrição de cada um
- Descrição de campo com mais de 1000 caracteres é recusada ao aplicar a definição (o erro cita o alias do campo, inclusive no ensaio dryRun)

## 2026-12-03
<!-- v0.11.0 -->
- Na condição de campanha "valor do campo" de Custom Objects, campos de data agora aceitam datas relativas (hoje, semana, mês...), como no segmento e nos Campos do contato

## 2026-12-02
<!-- v0.9.0 -->
<!-- v0.10.0 -->
- Com o plugin MCP instalado, o ensaio (dryRun) das rotas da API REST de aplicar ou editar definição, apagar objeto e apagar campo agora devolve uma chave de confirmação (bloco "confirmation", válida por 7 dias): confirmar com essa chave aplica a ação. dryRun=false continua gravando direto, sem chave
- A descrição do parâmetro dryRun das ferramentas MCP de Custom Objects que gravam agora explica a chave de confirmação

## 2026-11-30
<!-- v0.7.0 -->
<!-- v0.7.1 -->
<!-- v0.7.2 -->
<!-- v0.8.0 -->
- O site do plugin (GitHub Pages) agora mostra o Changelog no fim da página, com o mesmo conteúdo da aba Changelog do plugin; a aba também passou a aceitar títulos de dia com sufixo, como "## 2026-11-28 · v0.0.33"
- Nova rota da API REST PUT /api/customobjects/{alias}/definition, igual à ferramenta MCP custom_objects_apply_definition: recebe o JSON da definição e acrescenta ao objeto os campos que faltam (se o alias é novo, cria o objeto). Por padrão é só um ensaio (dryRun=true) e nada é salvo; envie dryRun=false para gravar. Responde 400 se o corpo ou o dryRun são inválidos ou o alias do corpo difere do da URL, 403 sem permissão e 409 se a definição conflita com um objeto existente

## 2026-11-28 · v0.0.33
<!-- v0.1.0 -->
<!-- v0.2.0 -->
<!-- v0.3.0 -->
<!-- v0.3.1 -->
<!-- v0.4.0 -->
<!-- v0.4.1 -->
<!-- v0.5.0 -->
<!-- v0.5.1 -->
<!-- v0.5.2 -->
<!-- v0.6.0 -->
<!-- v0.6.1 -->
<!-- v0.6.2 -->
<!-- v0.6.3 -->
<!-- v0.6.4 -->
- Site de documentação da API: agora lista as 15 rotas reais (editar objeto e campo, histórico, ligar e desligar item de contato, listas de contatos de um item e de itens de um contato, paginação em listar itens) e não diz mais que falta rota para desligar item de contato
- Página de documentação: o ícone do plugin aparece à esquerda do título e a versão do plugin aparece acima do subtítulo
- Selos do plugin (Status da lista de Custom Objects e versão do Histórico) agora usam o mesmo sistema de selos dos outros plugins: mesmo formato e cores por nome. As cores de hoje não mudam
- Custom Objects agora têm versão (número inteiro, começa em 1 nos objetos que já existem) e histórico. A versão sobe 1 a cada movimentação: salvar o objeto ou os campos com alguma diferença, criar, editar, apagar, ligar ou desligar um item. O histórico guarda a definição (JSON) de cada versão
- A aba Clonar do Custom Object virou a aba Histórico: para cada versão, um selo com o número da versão e o botão de copiar, e abaixo o JSON de clonagem daquela versão. O JSON agora leva a versão do objeto (objectVersion)
- Ao importar uma definição, o objeto novo fica na versão do original (clone da versão 7 fica na 7). Se a definição é mais antiga que o objeto da instância, a importação é recusada com aviso; dá para forçar (botão vermelho Forçar), útil para voltar atrás. Forçar não volta o número: vira a próxima versão
- Nova rota da API REST GET /api/customobjects/{alias}/history e nova ferramenta MCP custom_objects_get_history: versão atual e até as 50 versões mais recentes, da mais nova para a mais antiga, cada uma com definição, data e usuário. Mesma permissão de ver o objeto. Na primeira consulta de um objeto sem histórico, grava a definição atual como primeira versão
- Novo livro de receitas no MCP (só aparece quando o plugin MCP é recente o bastante): três guias que a IA lista e segue passo a passo, sem explicação extra: custom-objects-clone-structure (clonar a estrutura de um Custom Object para outra instância), custom-objects-clone-items (clonar os itens, estrutura primeiro, até 100 por vez, com orientação sobre os vínculos de contato) e custom-objects-edit-safely (editar objeto ou campo com dryRun primeiro, conferir, depois aplicar)
- Novas rotas da API REST para editar Custom Objects que já existem: PATCH /api/customobjects/{alias} muda nameSingular, namePlural e description (o alias e o ícone não mudam), PATCH /api/customobjects/{alias}/fields/{campo} muda label, required, defaultValue, options e type de um campo, e DELETE /api/customobjects/{alias}/fields/{campo} remove um campo. Exigem permissão de editar o objeto. dryRun ligado por padrão: só mostra o que mudaria, com affectedItems (itens que perderiam valor); nada é gravado até passar dryRun false. Mudança que apaga valores (remover campo, remover opção em uso, trocar o tipo) é recusada com 409 até passar confirmDataLoss true; troca de tipo que perderia dados é recusada com o motivo. O apply_definition continua só adicionando
- Novas ferramentas MCP para editar a definição (só aparecem quando o plugin MCP está instalado): custom_objects_edit_definition edita o objeto (sem field) ou um campo (com field) e custom_objects_delete_field remove um campo, com as mesmas regras e permissão da API REST. dryRun ligado por padrão e confirmDataLoss para aceitar perda de valores
- O README do plugin agora abre com o ícone e a linha "nome • versão", centralizados, como na aba Sobre
- Na aba Sobre do plugin, o nome agora aparece como "nome • versão", com a versão instalada do plugin
- Novas ferramentas MCP (só aparecem quando o plugin MCP está instalado): custom_objects_delete_object apaga um Custom Object inteiro pelo alias, com as mesmas regras da API REST (recusa se tem objeto filho ou se segmentos usam o objeto, listando os segmentos; alias que não existe responde alreadyGone). dryRun ligado por padrão: só informa itemCount (itens que seriam perdidos) e wouldDelete, nada é apagado até passar dryRun false. custom_objects_item_contacts lista só leitura os contatos ligados a um item (itemId, limit de 1 a 100, padrão 10, e offset; resposta com total e contatos com id, firstname, lastname e email), exigindo ver o item e ver contatos
- Novas funções na API REST: DELETE /api/customobjects/{alias} aceita dryRun=1 e então não apaga nada (confere permissões, filhos e segmentos como no apagar real e responde alias, dryRun, deleted false, itemCount e wouldDelete); e GET /api/customitems/{itemId}/contacts lista os contatos ligados a um item (limit de 1 a 100, padrão 10, e offset; resposta com itemId, total, limit, offset e contacts com id, firstname, lastname e email), exigindo ver o item e ver contatos (403 sem permissão, 404 se o item não existe)
- Novas ferramentas MCP para ligar itens (só aparecem quando o plugin MCP está instalado): custom_objects_link_item e custom_objects_unlink_item ligam e desligam um item de um contato (contact) ou de outro item (customItem), com permissão de editar o item; dryRun ligado por padrão, nada é gravado até passar dryRun false. Ligar um item já ligado não muda nada; desligar algo não ligado dá erro. custom_objects_contact_items lista só leitura os itens de um contato agrupados por objeto (filtros alias, limit de 1 a 100, padrão 10, e offset)
- Novas rotas da API REST para ligar itens a contatos: POST e DELETE /api/customobjects/items/{itemId}/links/{entityType}/{entityId} ligam e desligam um item de um contato (contact) ou de outro item (customItem), com permissão de editar o item (ligar um item já ligado dá 200; desligar algo não ligado dá 404, sem apagar nada), e GET /api/contacts/{contactId}/customitems lista os itens do contato agrupados por objeto (filtros alias, limit de 1 a 100, padrão 10, e offset)
- Novas ferramentas MCP para itens (só aparecem quando o plugin MCP está instalado): custom_objects_search_items busca itens de um objeto (filtros por alias do campo, limit 1 a 100, offset, total), custom_objects_get_item lê um item com o número de contatos ligados, custom_objects_save_items cria e/ou atualiza até 100 itens por chamada (modo create, update ou upsert, tudo em uma transação) e custom_objects_delete_items apaga até 100 itens por id. Salvar e apagar usam dryRun ligado por padrão: nada é gravado até passar dryRun false. As permissões do usuário valem como na API REST. Atenção: o dryRun de salvar não confere os valores dos campos (tipo, formato, opções); isso só é checado no salvamento real
- A busca de itens da API REST agora é paginada: parâmetros limit (1 a 100, padrão 25) e offset, em ordem de id. A resposta traz total (todos os itens que batem), limit e offset. Atenção: chamadas sem limit (ex.: fluxos do n8n) passam a receber no máximo 25 itens.
- Nova rota da API REST para ler um item: GET /api/customobjects/{alias}/items/{id}, com o item e linkedContactCount (quantos contatos estão ligados a ele).
- A API REST de itens agora confere as permissões do usuário: a busca exige ver os itens (quem só vê os próprios itens recebe só os que criou), criar e atualizar exigem criar ou editar, e apagar exige apagar. Sem permissão a resposta é 403, antes de qualquer consulta, então não revela quais itens existem. Em lote, se um item não é permitido nada é salvo

## 2026-11-27
- Importar definição (aba Clone) em um Custom Object que já existe agora também acerta as opções dos campos de seleção e seleção múltipla pelo JSON: opções novas são adicionadas, rótulos diferentes são atualizados, opções que não estão no JSON são removidas e a ordem do JSON é aplicada. Valores padrão que apontavam para opções removidas são limpos. A prévia e o resultado listam as opções alteradas por campo
- Novas ferramentas MCP para sincronizar a estrutura dos Custom Objects entre instâncias (só aparecem quando o plugin MCP está instalado): custom_objects_list lista os objetos, custom_objects_get_definition devolve a definição (objeto e campos, sem itens, o mesmo JSON da aba Clone) e custom_objects_apply_definition aplica essa definição em outra instância. Cria o objeto se o alias for novo; se já existe, acrescenta os campos que faltam e acerta as opções dos campos de seleção, sem alterar nem apagar os demais campos. Com dryRun ligado (padrão) nada é salvo e o relatório mostra o que seria feito
- As ferramentas MCP dos Custom Objects agora declaram suas dicas de uso para os clientes MCP: custom_objects_list e custom_objects_get_definition são só leitura, e custom_objects_apply_definition grava, mas não apaga campos nem itens e pode ser repetida sem efeito extra

## 2026-11-24
- A lista de itens de um Custom Object ganhou a coluna Modificado (data e hora da última alteração; se o item nunca foi alterado, mostra a data de criação), entre o Nome e o ID. Dá para ordenar por ela
- O título da janela de detalhes agora é Custom Object Item (#id) para itens e Custom Object (#id) para objetos, em vez do nome. A janela de detalhes do item ficou mais larga e mostra título e status quando o plugin Patches está instalado
- A página do item não repete mais o selo de status no cabeçalho da coluna esquerda (ele já aparece no título da página)

## 2026-11-19
- A API de criar e alterar itens (POST, PATCH, PUT) não dá mais erro 500 quando dois pedidos gravam itens com campo de seleção múltipla ao mesmo tempo. A causa era um deadlock do banco (1213): o plugin apagava as opções antigas mesmo quando o item era novo, e dois pedidos travavam um ao outro. Agora ele só apaga quando existem opções, e apaga pelo id
- Quando o banco ainda assim cancela um pedido por deadlock ou por espera de bloqueio, a API de itens responde 503 com o cabeçalho Retry-After: 1 e não salva nada. Quem chama deve repetir o pedido inteiro. No n8n de produção, ative Retry On Fail para o status 503 (quem configura é o Wellington)
- O alias do Custom Object agora é um índice único: dois objetos nunca ficam com o mesmo alias, nem se dois pedidos de criação chegarem juntos (um cria, o outro recebe 409). Ao atualizar o plugin (mautic:plugins:reload), a migração para sem alterar nada se já existirem aliases repetidos, e diz quais são. Maiúsculas, acentos e espaço no fim contam como o mesmo alias
- Nova API para o tipo de Custom Object: POST /api/customobjects cria o objeto com seus campos (o mesmo JSON da aba Clonar, com isPublished opcional), GET /api/customobjects/{alias} lê, DELETE /api/customobjects/{alias} apaga (com os itens). Alias que já existe dá 409 sem salvar nada; apagar um objeto usado em filtro de segmento, ou um objeto mestre que tem objeto filho, dá 409 (com a lista dos segmentos, ou o nome do filho)

## 2026-11-18
- A janela de configurações do plugin abre em uma aba Sobre, com o ícone, o nome e uma frase sobre o plugin. A janela fica mais larga (780 px)

## 2026-11-13
- Na janela de um Custom Object (clique no nome na lista), a tabela de campos não fica mais colada nas abas

## 2026-11-12
- A lista de Custom Objects e a lista de itens têm a mesma barra de Campos personalizados: busca, menu de engrenagem (importações e exportação) e botão Novo. As ações do topo da página saíram
- A busca da lista de Custom Objects agora funciona: procura nos dois nomes e no alias do objeto

## 2026-11-11
- Novo ícone do plugin (uma matrioska), no tile de Configurações > Plugins e na lista de plugins. Ícone "Matryoshka" da coleção Linear Womens Day Elements, do SVG Repo (svgrepo.com/svg/157655/matryoshka), licença CC0. Obrigado a quem desenhou

## 2026-11-06
- A API de apagar itens (um item ou um lote) agora responde sempre {total, deleted, alreadyGone}. Um id que já não existe não dá mais erro: aparece em alreadyGone e os outros itens são apagados
- Um id repetido no mesmo lote é apagado uma vez, em vez de dar 404 com o id de um item que existe
- Um id que não é um número inteiro positivo dá erro 400; um item de outro Custom Object continua dando 404 e nada é apagado
- O nome de um item aceita no máximo 191 caracteres. Um nome maior dá erro 400 com essa mensagem, tanto na API quanto na tela; antes, de 192 a 255 caracteres dava erro 500
- Os campos de texto de objetos, campos e opções dos campos (alias, nomes, descrição, rótulo, tipo, valor padrão) também aceitam no máximo 191 caracteres, o tamanho das colunas. Um texto maior mostra uma mensagem no formulário em vez de um erro 500

## 2026-10-28
- A lista de objetos tem a coluna Status com o ícone de ativo e inativo, que abre ao passar o mouse; Ativar e Desativar é o primeiro item do menu da linha
- O badge de status abre dentro da coluna, sem empurrar as outras, e os nomes não quebram de linha
- Novo histórico de mudanças por dia (este arquivo), em uma aba própria do modal do plugin em Configurações > Plugins
- O plugin ganhou o tile "Custom Objects" em Configurações > Plugins, já ligado e com o ícone do plugin (versão 0.0.31)

## 2026-10-27
- Importar a definição de um Custom Object a partir do JSON da aba Clonar, com verificação antes de confirmar (o que seria feito, categoria, lista de tipos divergentes), botões Limpar e Confirmar, e o resultado como alertas na página do objeto
- Aviso ao adicionar campos obrigatórios a um objeto que já tem itens
- A aba Clonar continua aberta depois de um Salvar que falha na validação
- Menus das linhas das listas de itens e de objetos: Excluir com o hover vermelho das outras listas

## 2026-10-26
- Definição do Custom Object como JSON somente leitura, em uma aba
- Página do objeto: tabela de campos na aba Campos, acima do gráfico, e a aba Clonar com o JSON da definição; o modal do objeto também tem as abas Campos e Clonar
- Botão de adicionar valor das opções de um campo fica abaixo da lista

## 2026-10-25
- Modal do item mostra as mesmas linhas de detalhe da página do item

## 2026-10-24
- Correção: "em" / "não em" no nome do item quando o filtro combinado está desligado
- Correção: a lista de um usuário que só pode ver os próprios itens
- Muitos testes novos (helpers, resolvedor de itens, modelo de itens, colunas de relatório, tokens de email) e Infection no plugin inteiro

## 2026-10-22
- Novo SegmentItemResolver: os itens que as condições de Custom Object de um segmento selecionam
- Botão Detalhes dos modais do objeto e do item com o ícone "i"

## 2026-10-21
- Editar, Detalhes e Fechar no rodapé dos modais do item e do objeto

## 2026-10-20
- Condição de campanha: "incluindo" / "excluindo" em campos de texto e no nome do item
- Condição de campanha de um objeto chama-se "Campos de <objeto>" (pt_BR) e "<objeto> fields" (en_US)
- Traduções dos nós de campanha de um objeto no builder

## 2026-10-16
- Botão Voltar nas páginas de um Custom Object e de um item
- Menu das linhas das listas de objetos e de itens: opção "Detalhes"
- Lista de objetos: o nome abre um modal com os campos do objeto
- Formulário do objeto: botões de editar e excluir campo no estilo do core, maiores, e excluir um campo pede confirmação
- Modal de detalhes do item: um texto longo sem espaços quebra dentro da célula
- Correção: "excluindo" em um campo de Custom Object ou no nome do item era ignorado no segmento

## 2026-10-15
- Condição de campanha em vários critérios do MESMO item, com botão de adicionar critério no tema, linhas na largura toda e idioma do sistema
- Busca da lista de itens aceita o rótulo do campo, e não só o alias
- O nome do item abre um modal somente leitura na lista de itens e na aba do contato, com o id no título
- Pasta de exportação com alternativa e importação de linha dentro de uma transação

## 2026-10-14
- Segmento: "vazio" em um campo também acha itens sem linha de valor

## 2026-10-13
- Segmento: "em" / "não em" em campos de texto, com a rota de valores para os chips

## 2026-10-07
- Aba do contato: botões de filtro e de link seguem o visual do filtro do Histórico e o tema
- API de itens: lê os valores de todos os itens juntos, sem uma consulta por item

## 2026-10-06
- Detalhe do item: o bloco de detalhes abre por padrão
- Detalhe do item: select mostra o valor completo e multiselect todas as opções

## 2026-10-02
- Filtros combinados de Custom Object: negam "não contém" e "diferente" do nome do item, leem multiselect da tabela de opções, não tratam 0 como vazio em número e data, leem o "entre" do próprio critério, e expõem os itens por uma consulta pública
- Um número não preenchido é gravado como NULL, e não 0
- Busca na lista de itens por campo (alias:valor) e filtro da API de itens por todos os tipos de campo, com avisos curtos e traduzidos para alias desconhecido e valor inválido
- Lista de itens: sem a segunda dica "crie seu primeiro Custom Object" depois de uma busca
- Testes migrados do PHPUnit 9 para o PHPUnit 10

## 2026-10-01
- Filtros combinados de Custom Object usam o operador de cada critério e vêm ligados por padrão
- Índice (campo, valor) nos valores de texto (migração 0.0.30)

## 2026-09-30
- Novo tipo de campo: decimal
- Correção: índices FULLTEXT apagados pela migração 0.0.12, recriados pela 0.0.29

## 2026-09-29
- API: exclusão em lote de itens

## 2026-09-15
- API: exclusão de um item

## 2026-08-26
- API de escrita: POST/PATCH estritos e PUT que cria ou atualiza
- Escritas em lote em uma única transação no banco

## 2026-08-25
- API de escrita direta de itens (POST/PATCH)

## 2026-08-24
- API: GET /api/customobjects/{alias}/items lista e filtra os itens de um objeto
