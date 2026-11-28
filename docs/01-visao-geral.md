---
id: visao-geral
titulo: Custom Objects: visão geral
grupo: Visão geral
---

## 1. O que é um Custom Object {#o-que-e}

- É um "tipo de cadastro" novo, criado por nós, além do contato.
- Ele define um modelo: um nome e uma lista de campos.
- Cada campo guarda uma informação (texto, número, data, lista de opções etc.).
- Depois criamos vários **itens** desse modelo, cada um com seus valores.
- Os itens são ligados aos contatos (e também podem ser ligados a empresas).

:::exemplo
**Custom Object "Matrícula"**, com os campos:

- Curso (lista de opções)
- RA (texto)
- Status (lista: ativa, trancada, concluída)
- Data de início (data)

Item: "Matrícula Ana 2026" — Curso: Pedagogia · RA: 123456 · Status: ativa · Início: 01/02/2026.
:::

## 2. Como as peças se encaixam {#pecas}

{{figura pecas}}

{{figura contato-exemplo}}

## 3. Como fica ligado ao contato {#ligado-contato}

- Na tela do contato existe a aba **Custom Objects**, com a lista dos itens ligados.
- Clicar no nome do item abre uma janela com seus campos e os contatos ligados a ele (até 50).
- A ligação fica numa tabela à parte: cada linha diz "este item ↔ este contato".
- O item não "pertence" ao contato. Apagar o contato **não** apaga os itens.
- Apagar um item desfaz a ligação dele com **todos** os contatos.
- A ligação pode ser feita na tela, por ação de campanha, pela API do contato ou por importação CSV.

## 4. Para que serve no dia a dia {#dia-a-dia}

- **Segmentos:** filtrar contatos pelos campos dos itens. Ex.: "quem tem matrícula com status ativa".
- Dá para exigir várias condições no **mesmo** item (curso X *e* status ativa na mesma matrícula).
- Campos de texto aceitam vários valores num só filtro ("incluindo" / "excluindo").
- **Campanhas — condição:** seguir um caminho conforme os campos de um item do contato.
- **Campanhas — ação:** ligar ou desligar um item do contato automaticamente.
- **Lista de itens:** busca por campo (ex.: `Curso:Pedagogia`), exportação em CSV.

## 5. Como os dados chegam {#dados}

- **Tela:** cadastro manual de itens no menu do objeto.
- **Importação CSV:** cria itens e já pode ligar aos contatos. Linha com erro é recusada inteira.
- **API:** criar, alterar, buscar e apagar itens. O n8n de produção usa essa API.
- A ligação com o contato pela API é feita ao criar ou editar o **contato**, enviando os itens junto.
- **Campanha:** a ação "ligar item" conecta um item existente ao contato.
- O modelo (objeto e campos) pode ser copiado de uma instalação para outra (aba "Clonar").

## 6. Glossário {#glossario}

:::glossario
**Custom Object**: O modelo de cadastro. Ex.: "Matrícula". Define quais campos existem.
**Campo**: Uma informação do modelo. Ex.: Curso, RA, Status, Data.
**Item**: Um registro preenchido do modelo. Ex.: a matrícula de Ana em Pedagogia.
**Contato**: A pessoa no Mautic. Pode ter vários itens ligados.
:::
