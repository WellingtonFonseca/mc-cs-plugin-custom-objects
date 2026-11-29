---
id: ep-items-list
titulo: Listar / buscar itens
metodo: GET
caminho: /api/customobjects/{objectAlias}/items
grupo: Itens
menu: Listar / buscar itens
---

Lista os itens de um objeto, sem precisar de contato. Sem filtros, devolve os itens em ordem de id, em páginas (`limit` e `offset`). Cada parâmetro da URL é `apelidoDoCampo=valor`; vários parâmetros = todos precisam bater (E).

- Texto, e-mail, telefone, URL, lista: valor **exato**.
- Número, decimal, data: exato ou com `>`, `>=`, `<`, `<=` no começo (codificados na URL).
- Data: pega o dia inteiro; aceita `dd/mm/aaaa` ou `aaaa-mm-dd`.
- Lista múltipla: bate se o item tem aquela opção.
- Não dá para filtrar por `name`: responde 404 (só campos do objeto). `limit` e `offset` não são filtros, são a paginação.

:::meta
**Login:** Basic ou OAuth2
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | caminho | sim | Apelido do objeto. |
| limit | query | não | Itens por resposta. Padrão 25, máximo 100. |
| offset | query | não | A partir de qual item. Padrão 0. |
| {fieldAlias} | query | não | Filtro por campo. Ex.: `?status=ativa&curso=pedagogia`. |

:::meta
**Respostas:** 200 · 400 valor inválido para o tipo (ex.: `?inicio=31/02/2026`) · 404 objeto ou campo não existe.
:::

:::codigo Pedido | curl
# matrículas ativas iniciadas a partir de 01/01/2026
curl -u "USUARIO_API:SENHA_API" \
  "https://SEU-MAUTIC/api/customobjects/matricula/items?status=ativa&inicio=%3E%3D2026-01-01"
:::

:::codigo Resposta | 200 OK
{
  "total": 2,
  "limit": 25,
  "offset": 0,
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
    },
    {
      "id": 102,
      "name": "Matrícula Bruno 2026",
      "attributes": {
        "curso": "letras",
        "ra": "654321",
        "status": "ativa",
        "inicio": "2026-03-02"
      }
    }
  ]
}
:::
