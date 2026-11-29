---
id: ep-item-link
titulo: Ligar um item a um contato ou a outro item
metodo: POST
caminho: /api/customobjects/items/{itemId}/links/{entityType}/{entityId}
grupo: Ligação com contato
menu: Ligar (POST link)
---

Liga o item a um contato (`contact`) ou a outro item (`customItem`). Se já estava ligado, responde 200 do mesmo jeito. Outro valor em `entityType` responde 400.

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
**Corpo:** nenhum. · **Respostas:** 200 · 400 `entityType` inválido · 403 · 404 item ou destino não existe.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X POST \
  "https://SEU-MAUTIC/api/customobjects/items/102/links/contact/45"
:::

:::codigo Resposta | 200 OK
{ "itemId": 102, "entityType": "contact", "entityId": 45, "linked": true }
:::
