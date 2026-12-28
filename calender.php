<?php
/**
 * Plugin Name: WordPress Calender
 * Description: Cadastro de eventos por site e agenda pública com [calender].
 * Version: 1.1.8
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
    wp_enqueue_style('calender-agenda', plugins_url('calender.css', __FILE__), [], '1.1.8');
    $events = calender_events();
    if (!$events) {
        return '<div class="calender div"><p class="calender-empty"><span class="calender-text">Nenhum evento em andamento ou previsto.</span></p></div>';
    }
    wp_enqueue_script('calender-filters', plugins_url('calender-filters.js', __FILE__), [], '1.1.8', true);
    $types = [];
    $months = [];
    foreach ($events as $event) {
        $types[$event->type_id] = $event;
        $months[substr($event->start_date, 0, 7)][] = $event;
    }
    // Apenas os valores cadastrados no site s?o din?micos.
    $colors = [];
    foreach ($types as $type) {
        $color = sanitize_hex_color($type->color ?? '') ?: '#555555';
        $colors[] = sprintf('.calender .calender-color-%d { --calender-color: %s; }', $type->type_id, $color);
    }
    wp_add_inline_style('calender-agenda', implode("\n", $colors));
    $utc = new DateTimeZone('UTC');
    ob_start();
    ?>
    <div class="calender div calender-agenda">
        <div class="calender div calender-filters" role="group" aria-label="Filtrar por tipo de evento" hidden>
            <div class="calender div calender-buttons">
                <?php foreach (['' => null] + $types as $id => $type) : ?>
                    <button class="calender-filter calender-color-<?php echo (int) $id; ?>" type="button" data-type="<?php echo esc_attr($id); ?>" aria-pressed="<?php echo $type ? 'false' : 'true'; ?>">
                        <svg class="calender-icon" viewBox="0 0 24 24" aria-hidden="true">
                            <?php if ($type) : ?>
                                <path class="calender-tag" d="M3 3h9l10 10-9 9L3 12Z"/>
                                <circle cx="8" cy="8" r="2"/>
                            <?php else : ?>
                                <path d="M3 3h8v8H3zM13 3h8v8h-8zM3 13h8v8H3zM13 13h8v8h-8z"/>
                            <?php endif; ?>
                        </svg>
                        <?php echo esc_html($type ? ($type->type_name ?? 'Sem tipo') : 'Todos'); ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php foreach ($months as $month => $items) : ?>
        <section class="calender-group">
            <h2 class="calender h2 calender-month"><span class="calender-text"><?php echo esc_html(wp_date('F Y', strtotime($month . '-01 UTC'), $utc)); ?></span></h2>
            <?php foreach ($items as $event) :
            $hours = substr($event->start_time ?? '', 0, 5);
            if ($event->end_time && (!$event->end_date || $event->end_date === $event->start_date)) {
                $hours .= ($hours ? ' até ' : 'Até ') . substr($event->end_time, 0, 5);
            }
            ?>
            <article class="calender-event calender-color-<?php echo (int) $event->type_id; ?>" data-type="<?php echo (int) $event->type_id; ?>">
                <time class="calender-day" datetime="<?php echo esc_attr($event->start_date); ?>"><?php echo esc_html(substr($event->start_date, 8, 2)); ?></time>
                <div class="calender div calender-details">
                    <span class="calender-type"><?php echo esc_html($event->type_name); ?></span>
                    <h3 class="calender h3"><span class="calender-text"><?php echo esc_html($event->name); ?></span></h3>
                    <?php if ($hours !== '') : ?>
                        <p class="calender-hours"><span class="calender-text"><?php echo esc_html($hours); ?></span></p>
                    <?php endif; ?>
                    <?php if ($event->description !== '') : ?>
                        <p class="calender-description"><span class="calender-text"><?php echo nl2br(esc_html($event->description)); ?></span></p>
                    <?php endif; ?>
                    <?php if ($event->url) : ?>
                        <a class="calender a" href="<?php echo esc_url($event->url); ?>"><span class="calender-text">Ver detalhes do evento</span></a>
                    <?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        </section>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
});

if (is_admin()) {
    require_once __DIR__ . '/calender-admin.php';
}
