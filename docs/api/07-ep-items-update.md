---
id: ep-items-update
titulo: Alterar itens
metodo: PATCH
caminho: /api/customobjects/{objectAlias}/items
grupo: Itens
menu: Alterar itens
---

Altera itens que já existem. Envie só o que muda: o resto do item fica igual. Todo item precisa de `id`, e o `id` precisa existir; senão o pedido inteiro é recusado (400) e nada muda. Nunca cria item. Não liga a contato.

:::meta
**Login:** Basic ou OAuth2
:::

### Corpo (JSON)

| Campo | Tipo | Obrig. | Descrição |
|---|---|---|---|
| data | array | sim | Lista de itens a alterar. |
| data[].id | int | sim | Id de um item existente deste objeto. |
| data[].name | string | não | Novo nome (até 191 caracteres). |
| data[].attributes | object | não | Só os campos que mudam. |

:::meta
**Respostas:** 200 · 400 sem `id` ou `id` não existe · 404 objeto não existe · 503 banco ocupado.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X PATCH \
  "https://SEU-MAUTIC/api/customobjects/matricula/items" \
  -H "Content-Type: application/json" \
  -d '{
  "data": [
    {"id": 101, "attributes": {"status": "trancada"}},
    {"id": 102, "name": "Matrícula Bruno 2026 (Letras)"}
  ]
}'
:::

:::codigo Resposta | 200 OK
{
  "total": 2,
  "items": [
    { "id": 101, "name": "Matrícula Ana 2026",
      "attributes": { "curso": "pedagogia", "ra": "123456", "status": "trancada", "inicio": "2026-02-01" } },
    { "id": 102, "name": "Matrícula Bruno 2026 (Letras)",
      "attributes": { "curso": "letras", "ra": "654321", "status": "ativa", "inicio": "2026-03-02" } }
  ]
}
:::

:::codigo Resposta · id não existe | 400 | err
{ "errors": [{ "message": "Custom Item with ID = 99999 was not found" }] }
:::
