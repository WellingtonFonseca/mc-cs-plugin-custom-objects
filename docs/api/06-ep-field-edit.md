---
id: ep-field-edit
titulo: Alterar campo do objeto
metodo: PATCH
caminho: /api/customobjects/{objectAlias}/fields/{fieldAlias}
grupo: Objeto (modelo)
menu: Alterar campo
---

Altera um campo de um objeto existente. O apelido do campo nunca muda. Como no PATCH do objeto, **toda chamada é um ensaio** até você enviar `dryRun=false`. Se a mudança apagar valores de itens (opção removida de uma lista), a chamada recusa com 409 até você enviar também `confirmDataLoss=true`.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** editar Custom Objects (sem ela: 403)
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | caminho | sim | Apelido do objeto. |
| fieldAlias | caminho | sim | Apelido do campo. |
| label | corpo | não | Novo nome na tela (1 a 255 caracteres). |
| required | corpo | não | `true` ou `false`. |
| defaultValue | corpo | não | Valor padrão, lista de valores (multiselect) ou `null`. Precisa ser uma das opções. |
| options | corpo | não | `[{label, value}]`, só em campos de lista. Opção que sai da lista conta em `affectedItems`. |
| type | corpo | não | Novo tipo, só se não perder dados (ex.: `select` para `radio_group`, ou texto para `text`/`textarea`/`hidden`). Troque tipo e opções em chamadas separadas. |
| dryRun | corpo ou URL | não | Padrão `true`. Envie `false` para salvar. |
| confirmDataLoss | corpo ou URL | não | Padrão `false`. `true` autoriza remover valores dos itens. |

Envie pelo menos uma chave editável; outras chaves respondem 400.

:::meta
**Respostas:** 200 · 400 valor inválido ou chave não editável · 403 · 404 objeto ou campo não existe · 409 tipo sem conversão segura, ou itens perderiam dados sem `confirmDataLoss=true`.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X PATCH \
  "https://SEU-MAUTIC/api/customobjects/matricula/fields/status" \
  -H "Content-Type: application/json" \
  -d '{"label": "Situação", "dryRun": false}'
:::

:::codigo Resposta | 200 OK
{
  "alias": "matricula",
  "dryRun": false,
  "changed": true,
  "changes": { "label": { "from": "Status", "to": "Situação" } },
  "affectedItems": 0,
  "field": "status"
}
:::
