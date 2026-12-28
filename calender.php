<?php
/**
 * Plugin Name: WordPress Calender
 * Description: Cadastro de eventos por site e agenda pública com [calender].
 * Version: 1.1.1
 * Update URI: https://github.com/ReneFGJr/WordPress-Calender
 * Requires at least: 5.3
 * Requires PHP: 7.4
 */

defined('ABSPATH') || exit;

define('CALENDER_PLUGIN_FILE', plugin_basename(__FILE__));
require_once __DIR__ . '/calender-update.php';

function calender_install() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}calender_event_type (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        name varchar(190) NOT NULL,
        color char(7) NOT NULL,
        PRIMARY KEY  (id)
    ) $charset;");
    dbDelta("CREATE TABLE {$wpdb->prefix}calender_events (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        site_id bigint unsigned NOT NULL,
        start_date date NOT NULL,
        end_date date DEFAULT NULL,
        start_time time DEFAULT NULL,
        end_time time DEFAULT NULL,
        name varchar(190) NOT NULL,
        description text NOT NULL,
        url text NOT NULL,
        type_id bigint unsigned NOT NULL,
        PRIMARY KEY  (id),
        KEY agenda (site_id,start_date,start_time),
        KEY type_id (type_id)
    ) $charset;");
    foreach (['calender_event_type', 'calender_events'] as $suffix) {
        $table = $wpdb->prefix . $suffix;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            return;
        }
    }
    update_option('calender_schema', '1');
}

register_activation_hook(__FILE__, 'calender_install');
add_action('init', function () {
    // A ativação em rede também deve atender sites criados posteriormente.
    if (get_option('calender_schema') !== '1') {
        calender_install();
    }
});

function calender_events($public = true) {
    global $wpdb;
    $sql = "SELECT e.*, t.name AS type_name, t.color
            FROM {$wpdb->prefix}calender_events e
            LEFT JOIN {$wpdb->prefix}calender_event_type t ON t.id = e.type_id
            WHERE e.site_id = %d";
    $args = [get_current_blog_id()];
    if ($public) {
        $sql .= ' AND COALESCE(e.end_date, e.start_date) >= %s';
        $args[] = current_time('Y-m-d');
    }
    $sql .= ' ORDER BY e.start_date ASC, e.start_time ASC, e.id ASC';
    return $wpdb->get_results($wpdb->prepare($sql, $args));
}

function calender_schedule($event) {
    $format = function ($date, $time) {
        return wp_date(get_option('date_format'), strtotime($date . ' UTC'), new DateTimeZone('UTC'))
            . ($time ? ' às ' . substr($time, 0, 5) : '');
    };
    $label = $format($event->start_date, $event->start_time);
    if ($event->end_date && $event->end_date !== $event->start_date) {
        $label .= ' até ' . $format($event->end_date, $event->end_time);
    } elseif ($event->end_time) {
        $label .= ' até ' . substr($event->end_time, 0, 5);
    }
    return $label;
}

add_shortcode('calender', function () {
    $events = calender_events();
    if (!$events) {
        return '<p>Nenhum evento em andamento ou previsto.</p>';
    }
    $month = '';
    $utc = new DateTimeZone('UTC');
    ob_start();
    ?>
    <div class="calender">
        <?php foreach ($events as $event) :
            $key = substr($event->start_date, 0, 7);
            if ($month !== $key) :
                $month = $key;
                $title = wp_date('F Y', strtotime($month . '-01 UTC'), $utc);
                ?>
                <h2 class="calender-month"><?php echo esc_html(ucfirst($title)); ?></h2>
            <?php endif;
            $color = sanitize_hex_color($event->color ?? '') ?: '#555555';
            $hours = substr($event->start_time ?? '', 0, 5);
            if ($event->end_time && (!$event->end_date || $event->end_date === $event->start_date)) {
                $hours .= ($hours ? ' até ' : 'Até ') . substr($event->end_time, 0, 5);
            }
            ?>
            <article style="display:flex; align-items:flex-start; gap:1rem; border-left:8px solid <?php echo esc_attr($color); ?>; padding-left:1rem; margin-bottom:2rem">
                <time datetime="<?php echo esc_attr($event->start_date); ?>" style="flex:none; box-sizing:border-box; width:3.25rem; text-align:center; font-size:1.5rem; font-weight:700; line-height:2.75rem; border:1px solid currentColor; border-top:6px solid <?php echo esc_attr($color); ?>; border-radius:6px"><?php echo esc_html(substr($event->start_date, 8, 2)); ?></time>
                <div style="min-width:0; overflow-wrap:anywhere">
                    <strong><?php echo esc_html($event->type_name); ?></strong>
                    <h3 style="margin:0 0 .5rem"><?php echo esc_html($event->name); ?></h3>
                    <?php if ($hours !== '') : ?>
                        <p><?php echo esc_html($hours); ?></p>
                    <?php endif; ?>
                    <?php if ($event->description !== '') : ?>
                        <p><?php echo nl2br(esc_html($event->description)); ?></p>
                    <?php endif; ?>
                    <?php if ($event->url) : ?>
                        <a href="<?php echo esc_url($event->url); ?>">Ver detalhes do evento</a>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
});

if (is_admin()) {
    require_once __DIR__ . '/calender-admin.php';
}
