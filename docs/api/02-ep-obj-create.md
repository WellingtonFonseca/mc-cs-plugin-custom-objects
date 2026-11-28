---
id: ep-obj-create
titulo: Criar objeto (modelo)
metodo: POST
caminho: /api/customobjects
grupo: Objeto (modelo)
menu: Criar objeto
---

Cria um Custom Object novo com seus campos. O corpo é o mesmo JSON da aba **Clonar** da tela do objeto. Só cria: se o apelido (`alias`) já existe, responde 409 e nada é salvo. Se houver erros no arquivo, responde 400 com **todos** eles e nada é salvo.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** criar Custom Objects (sem ela: 403)
:::

### Corpo (JSON)

| Campo | Tipo | Obrig. | Descrição |
|---|---|---|---|
| format | string | sim | Sempre `custom-object-definition`. |
| version | int | sim | Sempre `1`. |
| alias | string | sim | Apelido único, limpo (minúsculas, letras, números, hífen). |
| nameSingular | string | sim | Nome no singular. Ex.: Matrícula. |
| namePlural | string | sim | Nome no plural. Ex.: Matrículas. |
| customFields | array | sim | Lista de campos (tabela abaixo). Pode ser vazia. |
| description | string | não | Descrição livre. |
| language | string | não | Idioma do objeto. |
| type | int | não | `0` = principal (padrão), `1` = filho (relacionamento). |
| masterObjectAlias | string | se type=1 | Apelido do objeto principal, obrigatório para objeto filho. |
| category | object\|null | não | `{alias, title, color}` da categoria. |
| isPublished | bool | não | Publicado? Padrão `true`. |

### Cada item de `customFields`

| Campo | Tipo | Obrig. | Descrição |
|---|---|---|---|
| alias | string | sim | Apelido do campo. Único em **toda** a instalação. |
| label | string | sim | Nome que aparece na tela. |
| type | string | sim | `text`, `textarea`, `int`, `decimal`, `date`, `datetime`, `email`, `phone`, `url`, `country`, `hidden`, `select`, `multiselect`… |
| order | int | não | Posição do campo. |
| required | bool | não | Campo obrigatório nos itens. Padrão `false`. |
| defaultValue | mixed | não | Valor padrão. |
| isPublished | bool | não | Campo publicado. |
| isUniqueIdentifier | bool | não | Marca o campo como identificador único (também o torna obrigatório). |
| showInCustomObjectDetailList | bool | não | Mostrar na lista de itens. |
| showInContactDetailList | bool | não | Mostrar na aba do contato. |
| params | object | não | Ex.: `{"placeholder":"..."}`. |
| options | array | listas | `[{label, value, order}]` para `select`/`multiselect`. |

:::meta
**Respostas:** 201 criado · 400 erros do arquivo · 403 sem permissão · 409 apelido já existe.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X POST \
  "https://SEU-MAUTIC/api/customobjects" \
  -H "Content-Type: application/json" \
  -d '{
  "format": "custom-object-definition",
  "version": 1,
  "alias": "matricula",
  "nameSingular": "Matrícula",
  "namePlural": "Matrículas",
  "description": "Matrículas dos alunos",
  "type": 0,
  "customFields": [
    {"alias": "curso", "label": "Curso", "type": "select", "order": 0,
     "options": [
       {"label": "Pedagogia", "value": "pedagogia", "order": 0},
       {"label": "Letras", "value": "letras", "order": 1}
     ]},
    {"alias": "ra", "label": "RA", "type": "text", "order": 1, "required": true},
    {"alias": "status", "label": "Status", "type": "select", "order": 2,
     "options": [
       {"label": "Ativa", "value": "ativa", "order": 0},
       {"label": "Trancada", "value": "trancada", "order": 1},
       {"label": "Concluída", "value": "concluida", "order": 2}
     ]},
    {"alias": "inicio", "label": "Data de início", "type": "date", "order": 3}
  ]
}'
:::

:::codigo Resposta | 201 Created
{
  "id": 7,
  "alias": "matricula",
  "customFields": [
    { "id": 31, "alias": "curso",  "type": "select" },
    { "id": 32, "alias": "ra",     "type": "text" },
    { "id": 33, "alias": "status", "type": "select" },
    { "id": 34, "alias": "inicio", "type": "date" }
  ]
}
:::
