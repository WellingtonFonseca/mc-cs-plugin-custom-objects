---
id: ep-obj-edit
titulo: Alterar objeto (modelo)
metodo: PATCH
caminho: /api/customobjects/{objectAlias}
grupo: Objeto (modelo)
menu: Alterar objeto
---

Altera os nomes e a descrição de um objeto existente. O apelido (`alias`) nunca muda. **Toda chamada é um ensaio** (nada é salvo) até você enviar `dryRun=false`: o ensaio mostra o que mudaria em `changes`.

:::meta
**Login:** Basic ou OAuth2 · **Permissão:** editar Custom Objects (sem ela: 403)
:::

### Parâmetros

| Nome | Onde | Obrig. | Descrição |
|---|---|---|---|
| objectAlias | caminho | sim | Apelido do objeto. |
| nameSingular | corpo | não | Nome no singular (1 a 255 caracteres). |
| namePlural | corpo | não | Nome no plural (1 a 255 caracteres). |
| description | corpo | não | Descrição (até 255 caracteres) ou `null` para limpar. |
| dryRun | corpo ou URL | não | Padrão `true` (só mostra). Envie `false` para salvar. |

Envie pelo menos uma das chaves editáveis. Qualquer outra chave (inclusive `alias`) responde 400.

:::meta
**Respostas:** 200 (`dryRun`, `changed`, `changes`, `affectedItems`) · 400 corpo inválido, chave não editável ou nada para alterar · 403 · 404 objeto não existe.
:::

:::codigo Pedido | curl
curl -u "USUARIO_API:SENHA_API" -X PATCH \
  "https://SEU-MAUTIC/api/customobjects/matricula" \
  -H "Content-Type: application/json" \
  -d '{"namePlural": "Matrículas 2026", "dryRun": false}'
:::

:::codigo Resposta | 200 OK
{
  "alias": "matricula",
  "dryRun": false,
  "changed": true,
  "changes": {
    "namePlural": { "from": "Matrículas", "to": "Matrículas 2026" }
  },
  "affectedItems": 0
}
:::
