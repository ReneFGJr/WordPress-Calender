<?php
defined('ABSPATH') || exit;

const CALENDER_REPOSITORY = 'https://github.com/ReneFGJr/WordPress-Calender';

function calender_latest_release($refresh = false) {
    $key = 'calender_latest_release_v1';
    $cached = get_site_transient($key);
    if (!$refresh && false !== $cached) {
        return $cached;
    }

    $endpoint = 'https://api.github.com/repos/ReneFGJr/WordPress-Calender/releases/latest';
    if ($refresh) {
        $endpoint = add_query_arg('refresh', time(), $endpoint);
    }
    $response = wp_safe_remote_get(
        $endpoint,
        [
            'timeout' => 8,
            'redirection' => 0,
            'headers' => ['Accept' => 'application/vnd.github+json'],
        ]
    );
    if (is_wp_error($response)) {
        return $response;
    }
    $status = wp_remote_retrieve_response_code($response);
    if (200 !== $status) {
        return new WP_Error('calender_http', $status === 404
            ? 'GitHub HTTP 404. Verifique se existe uma versão estável publicada e acessível.'
            : 'Falha ao consultar o GitHub. HTTP ' . (int) $status);
    }

    $release = json_decode(wp_remote_retrieve_body($response), true);
    $tag = $release['tag_name'] ?? null;
    if (!is_string($tag) || !preg_match('/^v?([0-9]+[.][0-9]+[.][0-9]+)$/D', $tag, $parts)
        || false !== ($release['draft'] ?? null) || false !== ($release['prerelease'] ?? null)
        || !is_array($release['assets'] ?? null)) {
        return new WP_Error('calender_invalid', 'Resposta inválida ou versão sem tag estável no formato v1.2.3 ou 1.2.3.');
    }

    $package = CALENDER_REPOSITORY . "/releases/download/$tag/calender.zip";
    foreach ($release['assets'] as $asset) {
        if (($asset['name'] ?? '') !== 'calender.zip' || ($asset['browser_download_url'] ?? '') !== $package) {
            continue;
        }
        $update = [
            'version' => $parts[1],
            'url' => CALENDER_REPOSITORY . '/releases/tag/' . $tag,
            'package' => $package,
            'requires' => '5.3',
            'requires_php' => '7.4',
        ];
        // Versões que elevarem os requisitos devem informá-los nas notas da release.
        $notes = $release['body'] ?? '';
        if (!is_string($notes)) {
            return new WP_Error('calender_notes', 'Notas de versão inválidas.');
        }
        foreach (['Requires at least' => 'requires', 'Requires PHP' => 'requires_php'] as $label => $field) {
            if (stripos($notes, $label . ':') !== false) {
                if (!preg_match('/^' . $label . ':[ \t]*([0-9]+(?:[.][0-9]+){1,2})[ \t]*\r?$/mi', $notes, $match)) {
                    return new WP_Error('calender_minimum', 'Requisito inválido na publicação. Confira ' . $label . '.');
                }
                $update[$field] = $match[1];
            }
        }
        set_site_transient($key, $update, 30 * MINUTE_IN_SECONDS);
        return $update;
    }
    return new WP_Error('calender_asset', 'O arquivo calender.zip está ausente ou possui um endereço inesperado.');
}

function calender_check_update($previous, $plugin, $file, $locales) {
    if ($file !== CALENDER_PLUGIN_FILE || ($plugin['UpdateURI'] ?? '') !== CALENDER_REPOSITORY
        || empty($plugin['Version'])) {
        return $previous;
    }

    // O WordPress usa no_update para oferecer a opção de atualização automática.
    $current = [
        'id' => CALENDER_REPOSITORY,
        'slug' => 'calender',
        'version' => $plugin['Version'],
        'url' => CALENDER_REPOSITORY,
        'package' => '',
    ];
    $latest = calender_latest_release();
    if (is_wp_error($latest) || !version_compare($latest['version'], $plugin['Version'], '>')
        || !is_wp_version_compatible($latest['requires'])
        || !is_php_version_compatible($latest['requires_php'])) {
        return $current;
    }
    return $latest + $current;
}

add_filter('update_plugins_github.com', 'calender_check_update', 10, 4);

// A janela "Ver detalhes" usa uma consulta separada da verificação de versões.
function calender_plugin_information($result, $action, $args) {
    if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'calender') {
        return $result;
    }

    $local = get_file_data(__DIR__ . '/calender.php', [
        'name' => 'Plugin Name',
        'version' => 'Version',
        'requires' => 'Requires at least',
        'requires_php' => 'Requires PHP',
    ]);
    $release = calender_latest_release();
    $published = !is_wp_error($release) && version_compare($release['version'], $local['version'], '>=');
    $data = $published ? $release : $local;
    $description = '<p>Cadastre, edite e exclua eventos no menu Eventos. Use <code>[calender]</code> para exibir a agenda do site por mês, com filtros por tipo.</p>';
    $description .= '<p>Versão instalada: ' . esc_html($local['version']) . '.</p>';
    if (is_wp_error($release)) {
        $description .= '<p>Não foi possível consultar o GitHub. As informações exibidas são da versão instalada.</p>';
    }

    return (object) [
        'slug' => 'calender',
        'name' => esc_html($local['name']),
        'external' => true,
        'version' => $data['version'],
        'requires' => $data['requires'],
        'requires_php' => $data['requires_php'],
        'homepage' => CALENDER_REPOSITORY,
        'download_link' => $published ? $release['package'] : '',
        'sections' => [
            'description' => $description,
            'changelog' => '<p><a href="' . esc_url($published ? $release['url'] : CALENDER_REPOSITORY . '/releases') . '">Consultar notas de versão no GitHub</a></p>',
        ],
    ];
}

add_filter('plugins_api', 'calender_plugin_information', 10, 3);
