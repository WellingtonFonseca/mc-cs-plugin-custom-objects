---
id: api-v2
titulo: API Platform `/api/v2` (inativa nesta instalação)
grupo: Outros
menu: API Platform /api/v2 (inativa)
---

As classes do plugin têm anotações `@ApiResource` que descreveriam uma segunda API em `/api/v2/...`. Mas o pacote **api-platform não está instalado** nesta instalação: `GET /api/v2/custom_items` responde 404. Não use. Lista só para referência:

| Recurso | Operações declaradas |
|---|---|
| /api/v2/custom_objects | [[GET]] [[POST]] lista · [[GET]] [[PATCH]] [[DELETE]] /{id} |
| /api/v2/custom_items | [[GET]] [[POST]] lista · [[GET]] [[PUT]] [[PATCH]] [[DELETE]] /{id} |
| /api/v2/custom_fields | [[GET]] [[POST]] lista · [[GET]] [[PUT]] [[PATCH]] [[DELETE]] /{id} |
| /api/v2/custom_field_options | [[GET]] [[POST]] lista · [[GET]] [[PUT]] [[PATCH]] [[DELETE]] /{id} |

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" \
  "https://SEU-MAUTIC/api/v2/custom_items"
:::

:::codigo Resposta nesta instalação | 404 Not Found | err
// rota não existe: api-platform não instalado.
// Use /api/customobjects/{objectAlias}/items.
:::
