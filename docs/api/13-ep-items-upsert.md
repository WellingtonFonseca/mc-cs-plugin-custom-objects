---
id: ep-items-upsert
titulo: Criar ou alterar itens (upsert)
metodo: PUT
caminho: /api/customobjects/{objectAlias}/items
grupo: Itens
menu: Criar ou alterar itens
---

Igual ao padrão do Mautic: com `id` que existe, altera; sem `id` ou com `id` que não existe, cria um item novo (com outro id). Cuidado: um `id` errado vira item novo sem erro. Quando você já sabe se o item existe, prefira POST ou PATCH.

:::meta
**Login:** Basic ou OAuth2
:::

### Corpo (JSON)

| Campo | Tipo | Obrig. | Descrição |
|---|---|---|---|
| data | array | sim | Lista de itens. |
| data[].id | int | não | Encontrado = altera. Ausente ou não encontrado = cria. |
| data[].name | string | ao criar | Obrigatório quando o item será criado. |
| data[].attributes | object | não | Valores dos campos. |

:::meta
**Respostas:** 200 · 400 dado inválido · 404 objeto não existe · 503 banco ocupado.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X PUT \
  "https://SEU-MAUTIC/api/customobjects/matricula/items" \
  -H "Content-Type: application/json" \
  -d '{
  "data": [
    {"id": 101, "attributes": {"status": "concluida"}},
    {"name": "Matrícula Carla 2026",
     "attributes": {"curso": "letras", "ra": "777888", "status": "ativa", "inicio": "2026-08-03"}}
  ]
}'
:::

:::codigo Resposta | 200 OK
{
  "total": 2,
  "items": [
    { "id": 101, "name": "Matrícula Ana 2026",
      "attributes": { "curso": "pedagogia", "ra": "123456", "status": "concluida", "inicio": "2026-02-01" } },
    { "id": 103, "name": "Matrícula Carla 2026",
      "attributes": { "curso": "letras", "ra": "777888", "status": "ativa", "inicio": "2026-08-03" } }
  ]
}
:::
