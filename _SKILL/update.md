# Atualizações automáticas do WordPress Calender

## Estado atual

A versão 1.1.0 inclui o atualizador em `calender-update.php` e consulta o GitHub Releases do [repositório do projeto](https://github.com/ReneFGJr/WordPress-Calender). Instalar a versão 1.1.0 manualmente. A consulta guarda versões válidas no cache da rede por 30 minutos. Se a instalação anterior usar outra pasta, desativá-la antes de ativar a nova cópia para evitar carregar duas versões. A partir dela, o WordPress poderá instalar novas versões conforme a preferência do administrador.

## Integração com o WordPress

1. Usar o mecanismo nativo disponível desde o WordPress 5.8. Manter a instalação manual para sites entre 5.3 e 5.7 enquanto essas versões forem suportadas.
2. Adicionar ao cabeçalho de `calender.php` a linha `Update URI: https://github.com/ReneFGJr/WordPress-Calender`.
3. Registrar o filtro `update_plugins_github.com` com quatro argumentos também durante o WP-Cron. Comparar o arquivo recebido com `plugin_basename(__FILE__)` em `calender.php` e conferir o Update URI. Para outros plugins, devolver o valor recebido sem alterações.
4. Consultar `https://api.github.com/repos/ReneFGJr/WordPress-Calender/releases/latest` com `wp_safe_remote_get()`, tempo limite e cache de rede. Consultar durante a verificação de atualizações. Evitar requisições ao renderizar a agenda.
5. Exigir HTTP 200 e JSON válido. Publicar sempre com o prefixo `v` (por exemplo, `v1.1.4`) para atender às instalações até 1.1.3. A partir de 1.1.4, o cliente também aceita tags como `1.1.4`. Remover o prefixo somente para comparar com o campo `Version` instalado usando `version_compare()`. Preservar a tag original na URL. Ignorar versões iguais ou anteriores, rascunhos e pré-lançamentos.
6. Localizar em `assets` o arquivo `calender.zip`. Validar se `browser_download_url` corresponde ao endereço HTTPS esperado para o repositório e a tag. Em caso de erro ou pacote ausente, manter a instalação atual e permitir nova tentativa na próxima verificação.
7. Devolver ao WordPress os dados abaixo para uma versão mais recente. Os valores são ilustrativos.

| Campo | Exemplo |
| --- | --- |
| slug | `calender` |
| version | `1.0.1` |
| url | `https://github.com/ReneFGJr/WordPress-Calender/releases/tag/v1.0.1` |
| package | `https://github.com/ReneFGJr/WordPress-Calender/releases/download/v1.0.1/calender.zip` |

Deixar a instalação a cargo do WordPress e respeitar a preferência de atualização do administrador. A consulta pública pressupõe acesso anônimo à API e ao ZIP. Se o repositório for privado, configurar um canal de distribuição autorizado antes da publicação. Nunca incluir tokens no plugin ou no ZIP.

## Publicação de uma versão

1. Incrementar `Version` em `calender.php` e registrar as mudanças e os requisitos de WordPress e PHP. Se os requisitos aumentarem, fornecer os novos mínimos ao atualizador e bloquear instalações incompatíveis.
2. Para mudanças no banco, incrementar a versão de `calender_schema` e testar a migração em cada site. A migração deve poder ser repetida sem perda de dados e funcionar sem reativar o plugin.
3. Gerar `calender.zip` com uma única pasta `calender/` contendo `calender.php`, `calender-admin.php` e os demais arquivos necessários em produção. Excluir `.git`, `_SKILL` e pacotes anteriores. Manter o caminho instalado `calender/calender.php` entre versões.
4. Publicar uma release estável com a tag correspondente à versão e anexar o ZIP preparado. Conferir o download antes de anunciar a versão.

### Notas da release

Copiar os mínimos do cabeçalho para duas linhas simples na descrição da release do GitHub, sem marcadores. A versão 1.1.0 usa os valores abaixo como padrão quando as linhas são omitidas. Ao aumentar um mínimo, a linha correspondente é obrigatória para bloquear a oferta em sites incompatíveis.

```text
Requires at least: 5.3
Requires PHP: 7.4
```

Para empacotar no PowerShell, executar `./_SKILL/package.ps1` na raiz do projeto. O script substitui o ZIP local e não publica a release.

## Verificação manual a partir da versão 1.1.1

Em **Eventos**, clique em **Verificar atualização do Calender** com uma conta autorizada a atualizar plugins. A função `calender_validate_update()` consulta o GitHub sem esperar o cache de 30 minutos, compara as versões e confere a resposta do filtro do WordPress. A verificação valida os metadados do ZIP, sem baixar ou instalar o pacote. Até a versão 1.1.4, o botão apenas consultava a oferta sem sincronizar a lista do WordPress.

Desde a versão 1.1.5, a consulta manual sincroniza a entrada do Calender em `update_plugins`, confirma a leitura e oferece um link para as atualizações da rede quando há uma versão nova. Se o GitHub retornar HTTP 404, confira a visibilidade do repositório e a publicação de uma release estável.

## Ver detalhes

Desde a versão 1.1.3, o filtro `plugins_api` atende a ação `plugin_information` para o slug `calender`. A janela usa os dados da publicação no GitHub ou os dados locais se a consulta falhar. No Multisite, o plugin precisa estar carregado no contexto do painel da rede para registrar esse filtro.

Ao testar uma versão, abra **Plugins → Ver detalhes** e confira o nome, a versão, os requisitos e o link para as notas. Verifique também se os detalhes de outros plugins continuam funcionando.

## Ativação e testes

1. Em homologação, fazer backup dos arquivos e do banco. Instalar a versão com o atualizador, cadastrar um evento e conferir a página com `[calender]`.
2. Em **Plugins → Plugins instalados**, selecionar **Ativar atualizações automáticas** para o WordPress Calender. Em Multisite, usar a administração da rede. Verificar se o WP-Cron funciona e se a hospedagem permite atualizar arquivos.
3. Publicar uma versão superior. Em **Painel → Atualizações**, verificar novamente para confirmar a detecção. Aguardar a execução agendada e conferir a nova versão, os eventos, as cores e a separação entre sites.
4. Repetir com atualizações automáticas desativadas. A versão deve ficar disponível para instalação manual. Testar também falha de rede e ZIP ausente.
5. Se houver regressão, desativar as atualizações automáticas e restaurar o pacote anterior. Se a migração for incompatível, restaurar também o backup correspondente do banco.

## Referências oficiais

- [Filtro de atualização por domínio](https://developer.wordpress.org/reference/hooks/update_plugins_hostname/)
- [Configuração de atualizações automáticas no painel](https://wordpress.org/documentation/article/plugins-themes-auto-updates/)
