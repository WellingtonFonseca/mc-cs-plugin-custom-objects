---
id: ep-obj-history
titulo: Histórico do objeto (modelo)
metodo: GET
caminho: /api/customobjects/{objectAlias}/history
grupo: Objeto (modelo)
menu: Histórico do objeto
---

Lista todas as versões do objeto, da mais nova para a mais antiga. Cada versão traz a definição completa daquele momento, a data e o usuário.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** ver Custom Objects (sem ela: 403, antes de procurar o apelido)
:::

### Parâmetros de caminho

| Nome | Tipo | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | string | sim | Apelido do objeto. |

:::meta
**Corpo:** nenhum. · **Respostas:** 200 · 403 · 404 objeto não existe.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" \
  "https://SEU-MAUTIC/api/customobjects/matricula/history"
:::

:::codigo Resposta (trecho) | 200 OK
{
  "alias": "matricula",
  "version": 2,
  "history": [
    {
      "version": 2,
      "definition": { "alias": "matricula", "namePlural": "Matrículas 2026" },
      "date": "2026-11-20T10:15:00+00:00",
      "user": "Admin"
    }
  ]
}
:::
