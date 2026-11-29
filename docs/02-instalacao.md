---
id: instalacao
titulo: Instalação
grupo: Instalação
---

## 1. Antes de começar {#requisitos}

- Mautic 5 já instalado e funcionando.
- PHP 8.0 ou mais novo, com a extensão `mbstring`.
- Acesso ao servidor (terminal) e ao usuário administrador do Mautic.
- Faça um backup do banco de dados antes de instalar.

:::aviso
O nome da pasta do plugin precisa ser exatamente `CustomObjectsBundle`. Com outro nome, o Mautic não encontra o plugin.
:::

## 2. Baixar o plugin {#baixar}

Escolha uma das duas formas. Os comandos abaixo partem da pasta do Mautic.

**Com git:**

```
cd docroot/plugins
git clone https://github.com/WellingtonFonseca/mc-cs-plugin-custom-objects.git CustomObjectsBundle
```

**Com o arquivo zip:**

- Baixe o zip do repositório no GitHub.
- Descompacte dentro de `docroot/plugins/`.
- Renomeie a pasta para `CustomObjectsBundle`.

Se o seu Mautic não usa a pasta `docroot`, use a pasta `plugins` na raiz dele.

## 3. Dependências {#dependencias}

- O plugin pede `theofidry/alice-data-fixtures` ao Composer.
- Esse pacote já vem com o Mautic 5 na maioria das instalações.
- Se o Mautic reclamar que falta uma classe dele, rode `composer install` na pasta do Mautic.

## 4. Limpar o cache {#cache}

```
php bin/console cache:clear
```

Se o servidor roda com outro usuário (por exemplo `www-data`), rode o comando com esse usuário. Assim os arquivos de cache ficam com a permissão certa.

## 5. Instalar no Mautic {#instalar}

```
php bin/console mautic:plugins:reload
```

- O comando procura os plugins novos e instala o Custom Objects.
- Ele também cria as tabelas do banco. Não é preciso rodar migrações à parte.
- A pasta `Migrations/` do plugin guarda essas mudanças de banco, uma por versão.

## 6. Ativar na tela {#ativar}

- Entre no Mautic como administrador.
- Abra o menu de configurações (a engrenagem) e escolha **Plugins**.
- Se o Custom Objects não aparecer, clique em **Instalar/Atualizar plugins**.
- Abra **Custom Objects** e deixe **Publicado** como **Sim**.
- Salve.

Depois disso, o item **Custom Objects** aparece no menu principal.

:::aviso
Para outros usuários verem o menu, dê a permissão do Custom Objects no papel deles. O caminho é Configurações > Funções.
:::

## 7. Configuração opcional {#configuracao}

- **Pasta das exportações:** por padrão, o arquivo exportado vai para `media/files/temp` do Mautic.
- Para mudar, defina a variável de ambiente `MAUTIC_CUSTOM_ITEM_EXPORT_DIR` com o caminho da pasta.
- A pasta precisa existir e o servidor precisa poder gravar nela.

```
MAUTIC_CUSTOM_ITEM_EXPORT_DIR=/var/www/exportacoes
```

## 8. Atualizar {#atualizar}

- Faça backup do banco.
- Troque os arquivos da pasta `CustomObjectsBundle` pela versão nova (`git pull` ou novo zip).
- Rode `php bin/console cache:clear`.
- Rode `php bin/console mautic:plugins:reload`. Ele aplica as mudanças de banco da versão nova.
- Confira a versão na tela do plugin.

## 9. Desinstalar {#desinstalar}

:::aviso
Apagar a pasta do plugin **não** apaga as tabelas nem os dados dos Custom Objects. Faça backup antes.
:::

- Em Configurações > Plugins, abra o Custom Objects e deixe **Publicado** como **Não**.
- Apague a pasta `docroot/plugins/CustomObjectsBundle`.
- Rode `php bin/console cache:clear`.
- Rode `php bin/console mautic:plugins:reload`.
