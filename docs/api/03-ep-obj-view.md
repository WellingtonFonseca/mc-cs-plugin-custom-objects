---
id: ep-obj-view
titulo: Ler objeto (modelo)
metodo: GET
caminho: /api/customobjects/{objectAlias}
grupo: Objeto (modelo)
menu: Ler objeto
---

Devolve a definição completa do objeto: o mesmo JSON da aba Clonar, mais o `id` do objeto, se está publicado e o `id` de cada campo. Não traz itens.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** ver Custom Objects
:::

### Parâmetros de caminho

| Nome | Tipo | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | string | sim | Apelido do objeto. Ex.: `matricula`. |

:::meta
**Respostas:** 200 · 403 sem permissão · 404 apelido não existe.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" \
  "https://SEU-MAUTIC/api/customobjects/matricula"
:::

:::codigo Resposta | 200 OK
{
  "id": 7,
  "isPublished": true,
  "format": "custom-object-definition",
  "version": 1,
  "alias": "matricula",
  "nameSingular": "Matrícula",
  "namePlural": "Matrículas",
  "description": "Matrículas dos alunos",
  "language": null,
  "type": 0,
  "category": null,
  "masterObjectAlias": null,
  "customFields": [
    {
      "id": 32,
      "alias": "ra",
      "label": "RA",
      "type": "text",
      "order": 1,
      "required": true,
      "defaultValue": null,
      "isPublished": true,
      "isUniqueIdentifier": false,
      "showInCustomObjectDetailList": true,
      "showInContactDetailList": true,
      "params": [],
      "options": []
    }
    // ... curso, status, inicio
  ]
}
:::
