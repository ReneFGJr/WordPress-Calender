<?php
defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    add_menu_page('Eventos', 'Eventos', 'manage_options', 'calender', 'calender_admin', 'dashicons-calendar-alt');
});

function calender_input($key) {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim(wp_unslash($_POST[$key])) : '';
}

function calender_date($key, $optional = false) {
    $value = calender_input($key);
    if ($optional && $value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value || $value < '1000-01-01') {
        wp_die('Informe uma data válida.');
    }
    return $value;
}

function calender_time($key) {
    $value = calender_input($key);
    if ($value === '') {
        return null;
    }
    if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $value)) {
        wp_die('Informe um horário válido.');
    }
    return $value;
}

add_action('admin_post_calender_save', function () {
    global $wpdb;
    if (!current_user_can('manage_options')) {
        wp_die('Acesso negado.');
    }
    check_admin_referer('calender_save');
    $table = $wpdb->prefix . 'calender_events';
    $types = $wpdb->prefix . 'calender_event_type';
    $id = absint(calender_input('id'));
    $where = ['site_id' => get_current_blog_id(), 'id' => $id];
    $operation = calender_input('operation');
    $name = sanitize_text_field(calender_input('name'));
    if ($operation === 'delete' && $id) {
        $result = $wpdb->delete($table, $where);
    } elseif (!$name && $name !== '0') {
        wp_die('Informe o nome.');
    } elseif ($operation === 'type') {
        $color = calender_input('color');
        if (!preg_match('/^#[a-fA-F0-9]{6}$/', $color)) {
            wp_die('Cor inválida.');
        }
        $result = $wpdb->insert($types, compact('name', 'color'));
    } elseif ($operation === 'event') {
        $start = calender_date('start_date');
        $end = calender_date('end_date', true);
        $from = calender_time('start_time');
        $to = calender_time('end_time');
        if (($end && $end < $start) || (($end ?? $start) === $start && $from && $to && $to < $from)) {
            wp_die('O término deve ser igual ou posterior ao início.');
        }
        $type = absint(calender_input('type_id'));
        if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM $types WHERE id = %d", $type))) {
            wp_die('Escolha um tipo de evento cadastrado.');
        }
        $url = calender_input('url');
        if ($url !== '' && (!preg_match('~^https?://~i', $url) || !wp_parse_url($url, PHP_URL_HOST))) {
            wp_die('Informe um endereço HTTP ou HTTPS válido.');
        }
        $data = [
            'site_id' => get_current_blog_id(),
            'name' => $name,
            'type_id' => $type,
            'start_date' => $start,
            'end_date' => $end,
            'start_time' => $from,
            'end_time' => $to,
            'description' => sanitize_textarea_field(calender_input('description')),
            'url' => esc_url_raw($url, ['http', 'https']),
        ];
        $result = $id ? $wpdb->update($table, $data, $where) : $wpdb->insert($table, $data);
    } else {
        wp_die('Operação inválida.');
    }
    if ($result === false) {
        wp_die('Não foi possível gravar a alteração.');
    }
    wp_safe_redirect(admin_url('admin.php?page=calender'));
    exit;
});

function calender_form($operation, $id = 0) {
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('calender_save');
    echo '<input type="hidden" name="action" value="calender_save">';
    echo '<input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
    echo '<input type="hidden" name="id" value="' . absint($id) . '">';
}

function calender_validate_update() {
    if (!current_user_can('update_plugins')) {
        return new WP_Error('forbidden', 'Sem permissão para verificar atualizações.');
    }
    if (!is_wp_version_compatible('5.8')) {
        return new WP_Error('wordpress', 'A atualização automática requer WordPress 5.8 ou superior.');
    }
    $plugin = get_plugin_data(__DIR__ . '/calender.php', false, false);
    $release = calender_latest_release(true);
    if (is_wp_error($release)) {
        return $release;
    }
    $summary = sprintf('Versão instalada %s. Versão no GitHub %s. ', $plugin['Version'], $release['version']);
    if (!is_wp_version_compatible($release['requires']) || !is_php_version_compatible($release['requires_php'])) {
        return new WP_Error('requirements', $summary . sprintf('A versão publicada requer WordPress %s e PHP %s ou superiores.', $release['requires'], $release['requires_php']));
    }
    $offer = apply_filters('update_plugins_github.com', false, $plugin, CALENDER_PLUGIN_FILE, []);
    $newer = version_compare($release['version'], $plugin['Version'], '>');
    if (($offer['version'] ?? '') !== ($newer ? $release['version'] : $plugin['Version'])
        || ($offer['package'] ?? null) !== ($newer ? $release['package'] : '')) {
        return new WP_Error('integration', $summary . 'O filtro de atualização do WordPress não retornou o resultado esperado.');
    }
    // A consulta manual também deve atualizar a lista compartilhada pela rede.
    // Preserve os dados e o horário da última consulta dos demais plugins.
    $state = get_site_transient('update_plugins');
    if (!is_object($state)) {
        $state = new stdClass();
    }
    $file = CALENDER_PLUGIN_FILE;
    $entry = (object) $offer;
    $entry->plugin = $file;
    $entry->new_version = $entry->version;
    unset($entry->version);
    $bucket = $newer ? 'response' : 'no_update';
    unset($state->response[$file], $state->no_update[$file]);
    $state->checked[$file] = $plugin['Version'];
    $state->{$bucket}[$file] = $entry;
    set_site_transient('update_plugins', $state);

    $saved = get_site_transient('update_plugins');
    $registered = $saved->{$bucket}[$file] ?? null;
    if (($registered->new_version ?? '') !== $entry->new_version
        || ($registered->package ?? null) !== $entry->package) {
        return new WP_Error('registration', $summary . 'O WordPress não confirmou o registro na lista de atualizações.');
    }
    return $summary . ($newer ? 'Atualização registrada na lista de plugins.' : 'Nenhuma versão mais recente disponível.');
}

function calender_update_panel() {
    if (!current_user_can('update_plugins')) {
        return;
    }
    echo '<form method="post">';
    wp_nonce_field('calender_validate', 'calender_nonce');
    submit_button('Verificar atualização do Calender', 'secondary', 'calender_validate', false);
    echo '</form>';
    if (isset($_POST['calender_validate'])) {
        check_admin_referer('calender_validate', 'calender_nonce');
        $result = calender_validate_update();
        $error = is_wp_error($result);
        printf('<div class="notice notice-%s inline"><p>%s</p></div>',
            $error ? 'error' : 'success',
            esc_html($error ? $result->get_error_message() : $result));
        if (!$error && isset(get_site_transient('update_plugins')->response[CALENDER_PLUGIN_FILE])) {
            printf('<p><a class="button" href="%s">Abrir atualizações do WordPress</a></p>',
                esc_url(network_admin_url('update-core.php')));
        }
    }
}

function calender_admin() {
    global $wpdb;
    $types = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}calender_event_type ORDER BY name");
    $events = calender_events(false);
    $edit = absint($_GET['edit'] ?? 0);
    $item = null;
    foreach ($events as $event) {
        if ((int) $event->id === $edit) {
            $item = $event;
            break;
        }
    }
    $page = admin_url('admin.php?page=calender');
    ?>
    <div class="wrap">
        <h1>Eventos</h1>
        <?php calender_update_panel(); ?>
        <p>Insira <code>[calender]</code> em uma página ou publicação para exibir a agenda deste site.</p>
        <details <?php echo !$types ? 'open' : ''; ?>>
            <summary>Cadastrar tipo de evento</summary>
            <?php calender_form('type'); ?>
                <p><label>Nome <input name="name" maxlength="190" required></label>
                <label>Cor <input type="color" name="color" value="#2271b1"></label>
                <button class="button">Adicionar tipo</button></p>
            </form>
        </details>
        <?php if ($types) : ?>
            <h2><?php echo $item ? 'Editar evento' : 'Novo evento'; ?></h2>
            <?php calender_form('event', $item->id ?? 0); ?>
                <p><label>Nome <input class="regular-text" name="name" maxlength="190" required value="<?php echo esc_attr($item->name ?? ''); ?>"></label>
                <label>Tipo <select name="type_id" required>
                    <?php foreach ($types as $type) : ?>
                        <option value="<?php echo (int) $type->id; ?>" <?php selected($item->type_id ?? '', $type->id); ?>><?php echo esc_html($type->name); ?></option>
                    <?php endforeach; ?>
                </select></label></p>
                <?php foreach (['start' => 'Início', 'end' => 'Fim'] as $key => $label) : ?>
                    <p><label><?php echo esc_html($label); ?>
                    <input type="date" name="<?php echo $key; ?>_date" value="<?php echo esc_attr($item->{$key . '_date'} ?? ''); ?>" <?php echo $key === 'start' ? 'required' : ''; ?>></label>
                    <label>Hora de <?php echo esc_html(strtolower($label)); ?>
                    <input type="time" name="<?php echo $key; ?>_time" value="<?php echo esc_attr(substr($item->{$key . '_time'} ?? '', 0, 5)); ?>"></label></p>
                <?php endforeach; ?>
                <p>Sem data final, o evento termina no dia de início. Os horários são opcionais.</p>
                <label>Descrição<br><textarea class="large-text" rows="4" name="description"><?php echo esc_textarea($item->description ?? ''); ?></textarea></label>
                <p><label>Link <input class="regular-text" type="url" name="url" value="<?php echo esc_attr($item->url ?? ''); ?>"></label></p>
                <button class="button button-primary">Salvar evento</button>
                <?php if ($item) : ?><a href="<?php echo esc_url($page); ?>">Cancelar</a><?php endif; ?>
            </form>
        <?php endif; ?>
        <h2>Todos os eventos</h2>
        <table class="widefat striped">
            <thead><tr><th>Evento</th><th>Tipo</th><th>Período</th><th>Ações</th></tr></thead>
            <tbody>
            <?php foreach ($events as $event) : ?>
                <tr><td><?php echo esc_html($event->name); ?></td>
                    <td><?php echo esc_html($event->type_name); ?></td>
                    <td><?php echo esc_html(calender_schedule($event)); ?></td>
                    <td><a href="<?php echo esc_url(add_query_arg('edit', $event->id, $page)); ?>">Editar</a>
                        <details><summary>Excluir</summary>
                            <?php calender_form('delete', $event->id); ?>
                            <button class="button">Confirmar exclusão</button></form>
                        </details>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}
