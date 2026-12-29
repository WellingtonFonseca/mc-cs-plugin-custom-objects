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
| customObjects.data[].data | array | sim | Itens: `{id?, name, attributes}`. Sem `id` = cria (ou atualiza, se houver `match`). |
| customObjects.data[].match | array | não | Apelidos de campos que identificam o item (chave do upsert), ex.: `["ra"]`. Vale para os itens sem `id`: se já existe um item do objeto com os mesmos valores nesses campos, ele é atualizado; senão, é criado. |

:::meta
**match:** cada campo do `match` precisa existir no objeto e ter valor em `attributes` do item (valor exato, sem operador como `>=`). Campos de múltipla escolha não servem. Número inteiro, decimal (ponto, até 6 casas), data (AAAA-MM-DD) e data e hora (AAAA-MM-DD HH:MM) precisam estar nesse formato. Lista vazia, campo inexistente, valor ausente ou mais de um item encontrado = erro 400. Achou item: exige permissão de editar; não achou: exige permissão de criar (403).
:::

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
