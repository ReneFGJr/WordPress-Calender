<?php
defined('ABSPATH') || exit;

const CALENDER_REPOSITORY = 'https://github.com/ReneFGJr/WordPress-Calender';

function calender_latest_release() {
    $key = 'calender_latest_release_v1';
    $cached = get_site_transient($key);
    if (false !== $cached) {
        return $cached;
    }

    $response = wp_safe_remote_get(
        'https://api.github.com/repos/ReneFGJr/WordPress-Calender/releases/latest',
        [
            'timeout' => 8,
            'redirection' => 0,
            'headers' => ['Accept' => 'application/vnd.github+json'],
        ]
    );
    if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) {
        return null;
    }

    $release = json_decode(wp_remote_retrieve_body($response), true);
    $tag = $release['tag_name'] ?? null;
    if (!is_string($tag) || !preg_match('/^v[0-9]+[.][0-9]+[.][0-9]+$/D', $tag)
        || false !== ($release['draft'] ?? null) || false !== ($release['prerelease'] ?? null)
        || !is_array($release['assets'] ?? null)) {
        return null;
    }

    $package = CALENDER_REPOSITORY . "/releases/download/$tag/calender.zip";
    foreach ($release['assets'] as $asset) {
        if (($asset['name'] ?? '') !== 'calender.zip' || ($asset['browser_download_url'] ?? '') !== $package) {
            continue;
        }
        $update = [
            'version' => substr($tag, 1),
            'url' => CALENDER_REPOSITORY . '/releases/tag/' . $tag,
            'package' => $package,
            'requires' => '5.3',
            'requires_php' => '7.4',
        ];
        // Versões que elevarem os requisitos devem informá-los nas notas da release.
        $notes = $release['body'] ?? '';
        if (!is_string($notes)) {
            return null;
        }
        foreach (['Requires at least' => 'requires', 'Requires PHP' => 'requires_php'] as $label => $field) {
            if (stripos($notes, $label . ':') !== false) {
                if (!preg_match('/^' . $label . ':[ \t]*([0-9]+(?:[.][0-9]+){1,2})[ \t]*\r?$/mi', $notes, $match)) {
                    return null;
                }
                $update[$field] = $match[1];
            }
        }
        set_site_transient($key, $update, 30 * MINUTE_IN_SECONDS);
        return $update;
    }
    return null;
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
    if (!$latest || !version_compare($latest['version'], $plugin['Version'], '>')
        || !is_wp_version_compatible($latest['requires'])
        || !is_php_version_compatible($latest['requires_php'])) {
        return $current;
    }
    return $latest + $current;
}

add_filter('update_plugins_github.com', 'calender_check_update', 10, 4);
