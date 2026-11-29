---
id: ep-contact-read
titulo: Itens ligados a um contato
metodo: GET
caminho: /api/contacts/{id}?includeCustomObjects=true
grupo: Ligação com contato
menu: Itens de um contato
---

Rota de contato do próprio Mautic. Com `includeCustomObjects=true`, o plugin acrescenta a chave `customObjects` na resposta, com os itens ligados a esse contato, agrupados por objeto.

:::meta
**Login:** Basic ou OAuth2 · permissões normais de contato do Mautic
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| id | caminho | sim | Id do contato. |
| includeCustomObjects | query | sim | `true` para trazer os itens. |

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" \
  "https://SEU-MAUTIC/api/contacts/45?includeCustomObjects=true"
:::

:::codigo Resposta (trecho) | 200 OK
{
  "contact": {
    "id": 45,
    // ... campos normais do contato
    "customObjects": {
      "data": [
        {
          "id": 7,
          "alias": "matricula",
          "data": [
            { "id": 101, "name": "Matrícula Ana 2026",
              "attributes": { "curso": "pedagogia", "ra": "123456", "status": "ativa", "inicio": "2026-02-01" } }
          ]
        }
      ]
    }
  }
}
:::
