---
id: ep-obj-definition
titulo: Aplicar definição (acrescentar campos)
metodo: PUT
caminho: /api/customobjects/{objectAlias}/definition
grupo: Objeto (modelo)
menu: Aplicar definição
---

Recebe o JSON da definição (o mesmo da aba **Histórico**/Clonar) e acrescenta ao objeto existente os campos que ainda não existem. Se o apelido (`alias`) é novo, cria o objeto. É o mesmo que a ferramenta MCP `custom_objects_apply_definition`. **Toda chamada é um ensaio** (nada é salvo) até você enviar `dryRun=false`.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** ver Custom Objects; criar, se o apelido for novo; editar, se já existir (sem ela: 403)
:::

### Parâmetros

| Parâmetro | Onde | Descrição |
|---|---|---|
| objectAlias | URL | Apelido do objeto. Se o corpo trouxer `alias`, ele precisa ser igual ao da URL. |
| dryRun | query | `true` (padrão) só simula. `false` grava. |

### Corpo (JSON)

O JSON da definição, como em [Criar objeto](#ep-obj-create). O `alias` pode ser omitido.

### Resposta

| Campo | Descrição |
|---|---|
| dryRun | Se foi só ensaio. |
| alias | Apelido do objeto. |
| created | `true` se o objeto foi (ou seria) criado. |
| addedFields | Apelidos dos campos acrescentados (ou que seriam). |
| typeMismatches | Campos que já existem com tipo diferente do enviado. |
| requiredWithItems | Campos obrigatórios acrescentados em objeto que já tem itens. |
| createdCategory | Categoria criada, se houver. |

:::meta
**Respostas:** 200 ok · 400 corpo ou `dryRun` inválido, alias diferente do da URL, ou erros da definição (lista `errors`) · 403 sem permissão · 409 conflito com objeto existente.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X PUT \
  "https://SEU-MAUTIC/api/customobjects/matricula/definition?dryRun=false" \
  -H "Content-Type: application/json" \
  -d '{
  "format": "custom-object-definition",
  "version": 1,
  "alias": "matricula",
  "nameSingular": "Matrícula",
  "namePlural": "Matrículas",
  "customFields": [
    {"alias": "turno", "label": "Turno", "type": "text", "order": 4}
  ]
}'
:::

:::codigo Resposta | 200 OK
{
  "dryRun": false,
  "alias": "matricula",
  "created": false,
  "addedFields": ["turno"],
  "typeMismatches": [],
  "requiredWithItems": [],
  "createdCategory": null
}
:::
