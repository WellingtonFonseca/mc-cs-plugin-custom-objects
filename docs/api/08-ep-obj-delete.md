---
id: ep-obj-delete
titulo: Apagar objeto (modelo)
metodo: DELETE
caminho: /api/customobjects/{objectAlias}
grupo: Objeto (modelo)
menu: Apagar objeto
---

Apaga o objeto junto com todos os seus campos e itens. Se o apelido não existe, responde 200 com `alreadyGone: true` (pode repetir sem medo). Recusa com 409 quando um segmento usa o objeto num filtro, ou quando é um objeto principal que ainda tem um objeto filho (apague o filho antes). Campanhas que usam os campos **não** são verificadas.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** apagar Custom Objects (sem ela: 403, para qualquer apelido)
:::

### Parâmetros de caminho

| Nome | Tipo | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | string | sim | Apelido do objeto. |

:::meta
**Corpo:** nenhum. · **Respostas:** 200 · 403 · 409 (segmento ou objeto filho).
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X DELETE \
  "https://SEU-MAUTIC/api/customobjects/matricula"
:::

:::codigo Resposta | 200 OK
{ "alias": "matricula", "deleted": true, "alreadyGone": false }
:::

:::codigo Resposta · usado em segmento | 409 Conflict | err
{
  "errors": [{ "message": "Custom Object \"matricula\" is used by the filters of these segments: \"Alunos ativos\" (12). Nothing was deleted." }],
  "segments": [{ "id": 12, "name": "Alunos ativos" }]
}
:::
