---
id: ep-item-get
titulo: Ler um item
metodo: GET
caminho: /api/customobjects/{objectAlias}/items/{itemId}
grupo: Itens
menu: Ler um item
---

Devolve um item pelo id, com os valores dos campos e quantos contatos estão ligados a ele (`linkedContactCount`). Se o item não é daquele objeto, responde 404.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** ver itens do objeto (sem ela: 403; quem só vê os próprios itens só enxerga os que criou)
:::

### Parâmetros de caminho

| Nome | Tipo | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | string | sim | Apelido do objeto. |
| itemId | int | sim | Id do item. |

:::meta
**Corpo:** nenhum. · **Respostas:** 200 · 403 · 404 objeto ou item não existe.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" \
  "https://SEU-MAUTIC/api/customobjects/matricula/items/102"
:::

:::codigo Resposta | 200 OK
{
  "id": 102,
  "name": "Matrícula Bruno 2026",
  "attributes": {
    "curso": "letras",
    "ra": "654321",
    "status": "ativa",
    "inicio": "2026-03-02"
  },
  "linkedContactCount": 1
}
:::
