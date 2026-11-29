---
id: ep-field-delete
titulo: Apagar campo do objeto
metodo: DELETE
caminho: /api/customobjects/{objectAlias}/fields/{fieldAlias}
grupo: Objeto (modelo)
menu: Apagar campo
---

Apaga um campo do objeto e os valores dele em todos os itens. **Toda chamada é um ensaio** até você enviar `dryRun=false`. Se algum item tem valor no campo, recusa com 409 até você enviar também `confirmDataLoss=true`. Campo marcado como identificador único não pode ser apagado (409): tire a marca antes.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** editar Custom Objects (sem ela: 403)
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | caminho | sim | Apelido do objeto. |
| fieldAlias | caminho | sim | Apelido do campo. |
| dryRun | URL | não | Padrão `true`. Envie `false` para apagar. |
| confirmDataLoss | URL | não | Padrão `false`. `true` autoriza apagar os valores dos itens. |

:::meta
**Corpo:** nenhum. · **Respostas:** 200 · 403 · 404 objeto ou campo não existe · 409 identificador único, ou itens com valor sem `confirmDataLoss=true`.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X DELETE \
  "https://SEU-MAUTIC/api/customobjects/matricula/fields/inicio?dryRun=false&confirmDataLoss=true"
:::

:::codigo Resposta | 200 OK
{
  "alias": "matricula",
  "dryRun": false,
  "changed": true,
  "changes": { "deleted": { "from": "inicio", "to": null } },
  "affectedItems": 12,
  "field": "inicio"
}
:::
