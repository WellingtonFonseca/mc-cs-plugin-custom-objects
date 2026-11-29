---
id: ep-contact-link
titulo: Ligar um item existente a um contato
metodo: PATCH + PUT
caminho: /api/contacts/{id}/edit
grupo: Ligação com contato
menu: Ligar item ao contato
---

É a única forma de ligar pela API um item que já existe. Envie só o `id` do item: nada no item muda, apenas a ligação é criada. Um item pode ficar ligado a vários contatos (a ligação é somada, não movida). Também dá para enviar `name`/`attributes` junto para alterar o item, ou itens sem `id` para criar e ligar.

PUT na mesma URL faz o mesmo, mas exige os campos obrigatórios do contato no corpo; PATCH não.

:::meta
**Login:** Basic ou OAuth2 · permissões normais de contato
:::

### Corpo (JSON)

| Campo | Tipo | Obrig. | Descrição |
|---|---|---|---|
| id | caminho | sim | Id do contato. |
| customObjects.data[].alias | string | sim | Apelido do objeto. |
| customObjects.data[].data[].id | int | não | Id do item a ligar (ou alterar). Sem id = cria e liga. |
| customObjects.data[].data[].name | string | não | Novo nome do item. |
| customObjects.data[].data[].attributes | object | não | Campos que mudam. |

:::aviso
Para **desligar** um item de um contato (sem apagar o item), use [[DELETE]] `/api/customobjects/items/{itemId}/links/contact/{contactId}`. Responde 404 se não estavam ligados.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X PATCH \
  "https://SEU-MAUTIC/api/contacts/45/edit" \
  -H "Content-Type: application/json" \
  -d '{
  "customObjects": {
    "data": [
      {"alias": "matricula", "data": [{"id": 102}]}
    ]
  }
}'
:::

:::codigo Resposta (trecho) | 200 OK
{
  "contact": {
    "id": 45
    // ... o item 102 agora aparece em
    // GET /api/contacts/45?includeCustomObjects=true
  }
}
:::
