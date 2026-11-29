---
id: ep-item-contacts
titulo: Contatos ligados a um item
metodo: GET
caminho: /api/customitems/{itemId}/contacts
grupo: Ligação com contato
menu: Contatos de um item
---

Lista os contatos ligados a um item, em ordem de id, com paginação.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** ver contatos e ver o item (sem ela: 403)
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| itemId | caminho | sim | Id do item. |
| limit | query | não | Contatos por resposta. Padrão 10, máximo 100. |
| offset | query | não | A partir de qual contato. Padrão 0. |

:::meta
**Respostas:** 200 · 403 · 404 item não existe.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" \
  "https://SEU-MAUTIC/api/customitems/102/contacts?limit=10"
:::

:::codigo Resposta | 200 OK
{
  "itemId": 102,
  "total": 1,
  "limit": 10,
  "offset": 0,
  "contacts": [
    { "id": 45, "firstname": "Ana", "lastname": "Silva", "email": "ana@exemplo.com" }
  ]
}
:::
