---
id: ep-items-create
titulo: Criar itens
metodo: POST
caminho: /api/customobjects/{objectAlias}/items
grupo: Itens
menu: Criar itens
---

Cria um ou vários itens de uma vez, **sem ligar a nenhum contato**. Só cria: se alguma entrada tiver `id`, o pedido inteiro é recusado (400). Para alterar use PATCH.

:::meta
**Login:** Basic ou OAuth2
:::

### Parâmetros de caminho

| Nome | Tipo | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | string | sim | Apelido do objeto. |

### Corpo (JSON)

| Campo | Tipo | Obrig. | Descrição |
|---|---|---|---|
| data | array | sim | Lista de itens a criar. |
| data[].name | string | sim | Nome do item, até 191 caracteres. |
| data[].attributes | object | não* | `{apelidoDoCampo: valor}`. Apelido desconhecido = 400. *Campos marcados como obrigatórios no objeto precisam vir. |
| data[].id | — | proibido | Não envie. Com `id` = 400. |

:::meta
**Respostas:** 200 com os itens criados · 400 · 404 objeto não existe · 503 banco ocupado (repita).
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X POST \
  "https://SEU-MAUTIC/api/customobjects/matricula/items" \
  -H "Content-Type: application/json" \
  -d '{
  "data": [
    {
      "name": "Matrícula Ana 2026",
      "attributes": {
        "curso": "pedagogia",
        "ra": "123456",
        "status": "ativa",
        "inicio": "2026-02-01"
      }
    }
  ]
}'
:::

:::codigo Resposta | 200 OK
{
  "total": 1,
  "items": [
    {
      "id": 101,
      "name": "Matrícula Ana 2026",
      "attributes": {
        "curso": "pedagogia",
        "ra": "123456",
        "status": "ativa",
        "inicio": "2026-02-01"
      }
    }
  ]
}
:::

:::codigo Resposta · com id | 400 | err
{ "errors": [{ "message": "POST never accepts \"id\" — it only creates new items, it never updates one. Use PATCH to update." }] }
:::
