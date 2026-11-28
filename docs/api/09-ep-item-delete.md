---
id: ep-item-delete
titulo: Apagar um item
metodo: DELETE
caminho: /api/customobjects/{objectAlias}/items/{itemId}
grupo: Itens
menu: Apagar um item
---

Apaga um item para sempre (sem lixeira). As ligações dele com **todos** os contatos e empresas somem junto. Se o item já não existe, responde 200 com o id em `alreadyGone`.

:::meta
**Login:** Basic ou OAuth2
:::

### Parâmetros de caminho

| Nome | Tipo | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | string | sim | Apelido do objeto. |
| itemId | int | sim | Id do item (só números). |

:::meta
**Corpo:** nenhum. · **Respostas:** 200 · 404 objeto não existe ou item é de outro objeto.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X DELETE \
  "https://SEU-MAUTIC/api/customobjects/matricula/items/101"
:::

:::codigo Resposta | 200 OK
{ "total": 1, "deleted": [101], "alreadyGone": [] }
:::
