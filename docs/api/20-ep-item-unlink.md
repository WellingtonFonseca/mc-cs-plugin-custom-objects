---
id: ep-item-unlink
titulo: Desligar um item de um contato ou de outro item
metodo: DELETE
caminho: /api/customobjects/items/{itemId}/links/{entityType}/{entityId}
grupo: Ligação com contato
menu: Desligar (DELETE link)
---

Desfaz a ligação. **O item não é apagado**: só a ligação some. Se os dois não estavam ligados, responde 404. Quando o objeto do item é filho (relacionamento), o item filho da ligação também é apagado.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** editar o item (sem ela: 403)
:::

### Parâmetros de caminho

| Nome | Tipo | Obrig. | Descrição |
|---|---|---|---|
| itemId | int | sim | Id do item. |
| entityType | string | sim | `contact` ou `customItem`. |
| entityId | int | sim | Id do contato ou do outro item. |

:::meta
**Corpo:** nenhum. · **Respostas:** 200 · 400 `entityType` inválido · 403 · 404 item ou destino não existe, ou não estavam ligados.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X DELETE \
  "https://SEU-MAUTIC/api/customobjects/items/102/links/contact/45"
:::

:::codigo Resposta | 200 OK
{ "itemId": 102, "entityType": "contact", "entityId": 45, "linked": false }
:::
