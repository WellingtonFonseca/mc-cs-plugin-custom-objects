---
id: api-sem-rota
titulo: O que não existe na API
grupo: Outros
menu: O que não existe na API
---

- **Desligar** um item de um contato (mantendo o item): sem rota de API. As rotas `/s/custom/item/...` são da tela e pedem login de sessão (com Basic Auth redirecionam para o login).
- **Paginação** na listagem de itens (`limit`, `page`): não existe.
- **Busca pelo nome** do item: não existe; filtre por um campo.
- **Alterar** o modelo (objeto/campos) pela API: só criar, ler e apagar.
- Apagar um contato **não** apaga os itens dele.
