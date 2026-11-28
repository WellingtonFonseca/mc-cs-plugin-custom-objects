---
id: api-intro
extra: api-intro
titulo: API: introdução
grupo: API
menu: Introdução: base, login, erros
---

Todas as rotas abaixo existem no código do plugin (`Config/config.php`, bloco `routes → api`) ou são a API de contatos do próprio Mautic, que o plugin estende. O Mautic coloca o prefixo `/api` em todas.

| Item | Valor |
|---|---|
| Endereço base | `https://SEU-MAUTIC/api` |
| Login | Basic Auth (usuário e senha de API do Mautic) ou OAuth2 (token `Bearer`). Sem login ou com login errado: **401**. |
| Formato | JSON. Nos envios use `Content-Type: application/json`. |
| Erros | Sempre `{"errors":[{"message":"..."}]}`. 400 = dado inválido, 403 = sem permissão, 404 = objeto/campo/item não existe, 409 = conflito. |
| Banco ocupado | Gravação de itens (POST, PATCH, PUT) pode responder **503** com `Retry-After: 1`. Nada foi salvo: repita o pedido inteiro. |
| Lote | Cada pedido com vários itens é **uma** transação: se um falhar, nenhum é salvo. |

:::meta
Nos exemplos o objeto se chama `matricula`, com os campos `curso` (lista), `ra` (texto), `status` (lista) e `inicio` (data). Os dados são fictícios.
:::

:::codigo Login · Basic Auth
# usuário e senha de exemplo, troque pelos seus
curl -u "USUARIO_API:SENHA_API" \
  "https://SEU-MAUTIC/api/customobjects/matricula/items"
:::

:::codigo Login · OAuth2
curl -H "Authorization: Bearer SEU_TOKEN_OAUTH" \
  "https://SEU-MAUTIC/api/customobjects/matricula/items"
:::

:::codigo Formato de erro | 4xx | err
{
  "errors": [
    { "message": "Field 'nome' not found on Custom Object 'matricula'." }
  ]
}
:::
