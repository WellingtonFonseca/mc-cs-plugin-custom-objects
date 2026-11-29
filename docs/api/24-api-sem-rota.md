---
id: api-sem-rota
titulo: O que não existe na API
grupo: Outros
menu: O que não existe na API
---

- **Busca pelo nome** do item: não existe; filtre por um campo.
- **Criar campo** em um objeto que já existe: não existe; só alterar e apagar campos pela API.
- Apagar um contato **não** apaga os itens dele.
- As rotas `/s/custom/item/...` são da tela e pedem login de sessão (com Basic Auth redirecionam para o login). Use as rotas `/api/...` desta documentação.
