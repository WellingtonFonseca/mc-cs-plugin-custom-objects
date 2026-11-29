---
id: ep-contact-items
titulo: Itens ligados a um contato
metodo: GET
caminho: /api/contacts/{contactId}/customitems
grupo: Ligação com contato
menu: Itens de um contato (lista)
---

Lista os itens ligados a um contato, agrupados por objeto, do mais novo para o mais antigo. Objetos que o usuário não pode ver ficam de fora.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** ver o contato (sem ela: 403)
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| contactId | caminho | sim | Id do contato. |
| alias | query | não | Só os itens deste objeto. |
| limit | query | não | Itens por objeto. Padrão 10, máximo 100. |
| offset | query | não | Arredondado para baixo a um múltiplo de `limit` (paginação por página). A resposta mostra o valor usado. |

:::meta
**Respostas:** 200 · 403 · 404 contato não existe.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" \
  "https://SEU-MAUTIC/api/contacts/45/customitems?alias=matricula"
:::

:::codigo Resposta | 200 OK
{
  "contactId": 45,
  "limit": 10,
  "offset": 0,
  "objects": [
    {
      "id": 7,
      "alias": "matricula",
      "items": [
        { "id": 102, "name": "Matrícula Bruno 2026", "isPublished": true }
      ]
    }
  ]
}
:::
