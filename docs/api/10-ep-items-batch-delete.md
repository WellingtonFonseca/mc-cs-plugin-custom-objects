---
id: ep-items-batch-delete
titulo: Apagar vários itens
metodo: DELETE
caminho: /api/customobjects/{objectAlias}/items
grupo: Itens
menu: Apagar vários itens
---

Apaga vários itens numa só transação. Id que não existe não é erro: vai para `alreadyGone` e o resto é apagado. Id repetido é apagado uma vez. Se algum id for de **outro** objeto, responde 404 e nada é apagado.

:::meta
**Login:** Basic ou OAuth2
:::

### Corpo (JSON)

| Campo | Tipo | Obrig. | Descrição |
|---|---|---|---|
| data | array | sim | Lista de itens a apagar. |
| data[].id | int | sim | Inteiro positivo. Faltando ou inválido = 400. |

:::meta
**Respostas:** 200 · 400 corpo inválido · 404 objeto não existe ou id de outro objeto.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X DELETE \
  "https://SEU-MAUTIC/api/customobjects/matricula/items" \
  -H "Content-Type: application/json" \
  -d '{"data": [{"id": 102}, {"id": 103}, {"id": 999}]}'
:::

:::codigo Resposta | 200 OK
{ "total": 2, "deleted": [102, 103], "alreadyGone": [999] }
:::
