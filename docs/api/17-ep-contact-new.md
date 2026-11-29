---
id: ep-contact-new
titulo: Criar contato com itens já ligados
metodo: POST
caminho: /api/contacts/new
grupo: Ligação com contato
menu: Novo contato + itens
---

Rota de contato do Mautic. Se o corpo tiver a chave `customObjects`, o plugin cria os itens (os que vêm sem `id`) e já liga todos ao contato novo. Use só quando precisa da ligação; para itens soltos, use as rotas de itens acima.

:::meta
**Login:** Basic ou OAuth2 · permissões normais de contato
:::

### Corpo (JSON), além dos campos do contato

| Campo | Tipo | Obrig. | Descrição |
|---|---|---|---|
| customObjects.data | array | sim | Um bloco por objeto. |
| customObjects.data[].alias | string | sim | Apelido do objeto. |
| customObjects.data[].data | array | sim | Itens: `{id?, name, attributes}`. Sem `id` = cria. |

:::meta
Aqui um item sem `name` dá erro 500 genérico (nas rotas de itens é um 400 claro).
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X POST \
  "https://SEU-MAUTIC/api/contacts/new" \
  -H "Content-Type: application/json" \
  -d '{
  "email": "ana@exemplo.com",
  "firstname": "Ana",
  "customObjects": {
    "data": [
      {
        "alias": "matricula",
        "data": [
          {"name": "Matrícula Ana 2026",
           "attributes": {"curso": "pedagogia", "ra": "123456", "status": "ativa", "inicio": "2026-02-01"}}
        ]
      }
    ]
  }
}'
:::

:::codigo Resposta (trecho) | 201 Created
{
  "contact": {
    "id": 45
    // ... campos do contato; o item já fica ligado.
    // Confira com GET /api/contacts/45?includeCustomObjects=true
  }
}
:::
