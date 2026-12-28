# WordPress Calender

O plugin permite cadastrar, editar e excluir eventos no painel do WordPress e publicar a agenda do site atual com o shortcode `[calender]`. Manter a grafia `calender` nos nomes técnicos.

## Organização

- `calender.php` registra o plugin, cria as tabelas com `dbDelta`, consulta os eventos e renderiza a agenda.
- `calender-admin.php` implementa o menu **Eventos** e processa os formulários.
- Usar o prefixo de tabelas do site atual (`$wpdb->prefix`). Em uma rede Multisite, cada site tem seus próprios eventos e tipos. Obter o ID com `get_current_blog_id()` e nunca aceitá-lo do formulário.
- Ao alterar o esquema, atualizar a versão em `calender_schema` e preservar os registros existentes.

## Atualizações automáticas

O plugin deve permitir que o administrador habilite ou desabilite atualizações automáticas pelo painel do WordPress. Preservar os eventos, os tipos e as configurações de cada site durante a atualização. Seguir o [guia de atualização](update.md) para implementar a integração, publicar versões e testar a instalação.

## Tabela principal `calender_events`

| Campo | Tipo | Regra |
| --- | --- | --- |
| id | BIGINT UNSIGNED | Chave primária automática |
| site_id | BIGINT UNSIGNED | ID do site WordPress |
| start_date | DATE | Data inicial obrigatória |
| end_date | DATE | Data final opcional, aceita NULL |
| start_time | TIME | Hora inicial opcional, aceita NULL |
| end_time | TIME | Hora final opcional, aceita NULL |
| name | VARCHAR(190) | Nome obrigatório |
| description | TEXT | Descrição opcional em texto simples |
| url | TEXT | Link opcional HTTP ou HTTPS |
| type_id | BIGINT UNSIGNED | Referência obrigatória a um tipo existente no site |

## Tabela `calender_event_type`

| Campo | Tipo | Regra |
| --- | --- | --- |
| id | BIGINT UNSIGNED | Chave primária automática |
| name | VARCHAR(190) | Nome obrigatório do tipo |
| color | CHAR(7) | Cor RGB em hexadecimal, como `#2271b1` |

## Administração

1. Em **Eventos**, cadastrar um tipo com nome e cor antes do primeiro evento.
2. Exigir a capacidade `manage_options`, requisição POST e nonce válido para alterações. Validar entradas, parametrizar consultas e escapar a saída conforme o contexto.
3. Gravar datas e horas opcionais ausentes como NULL. Rejeitar data final anterior à inicial. Se o evento começa e termina no mesmo dia e ambos os horários existem, rejeitar hora final anterior à inicial.
4. Manter os eventos passados disponíveis para edição e exigir confirmação para exclusão. Restringir edição e exclusão pelo ID do evento e pelo ID do site.

## Agenda pública

Mostrar mês e tipo em caixa alta. Usar fonte pequena e leve para o tipo, junto ao título. No topo, oferecer o filtro Todos e uma etiqueta colorida por tipo presente na agenda. O arquivo calender-filters.js controla cada agenda separadamente e oculta meses vazios. Sem JavaScript, manter os eventos visíveis.

Inserir `[calender]` em um bloco de shortcode de uma página ou publicação. Agrupar pelo mês e ano de início, com um subtítulo por grupo. Mostrar apenas o dia de início em um quadro à esquerda do texto e usar borda lateral de 8 px na cor do tipo. Exibir nome, tipo, horários do dia inicial, descrição e link quando preenchidos. Ordenar por data inicial, hora inicial e ID.

Usar a data de hoje no fuso horário configurado no WordPress, obtida com `current_time('Y-m-d')`. Aplicar o filtro abaixo com parâmetros do site e da data atual.

```sql
WHERE e.site_id = %d
  AND COALESCE(e.end_date, e.start_date) >= %s
```

A data final é inclusiva. A hora final não retira o evento da agenda durante esse dia. Sem data final, usar a data inicial apenas para o cálculo.

## Critérios de aceitação

- Um evento iniciado ontem e encerrado hoje aparece até a virada do dia local.
- Sem data final, um evento de ontem fica oculto e eventos de hoje ou amanhã aparecem.
- Um evento encerrado ontem permanece apenas no painel.
- A agenda e o painel de um site não exibem eventos de outro site.
- Editar um evento atualiza a agenda. Excluí-lo remove o registro. Sem resultados, exibir uma mensagem de agenda vazia.
