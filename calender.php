<?php
/**
 * Plugin Name: WordPress Calender
 * Description: Cadastro de eventos por site e agenda pública com [calender].
 * Version: 1.1.6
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
    // O percentual no elemento interno preserva os tamanhos relativos do tema.
    $text_style = 'display:block; font-size:70%; line-height:calc(1em + 1px); margin:0; padding:0';
    $events = calender_events();
    if (!$events) {
        return '<p style="margin:0"><span style="' . $text_style . '">Nenhum evento em andamento ou previsto.</span></p>';
    }
    wp_enqueue_script('calender-filters', plugins_url('calender-filters.js', __FILE__), [], '1.1.2', true);
    $types = [];
    $months = [];
    foreach ($events as $event) {
        $types[$event->type_id] = $event;
        $months[substr($event->start_date, 0, 7)][] = $event;
    }
    $utc = new DateTimeZone('UTC');
    ob_start();
    ?>
    <div class="calender">
        <div class="calender-filters" role="group" aria-label="Filtrar por tipo de evento" hidden>
            <div style="display:flex; flex-wrap:wrap; gap:1px .5rem; margin-bottom:1px">
                <?php foreach (['' => null] + $types as $id => $type) : ?>
                    <button type="button" data-type="<?php echo esc_attr($id); ?>" aria-pressed="<?php echo $type ? 'false' : 'true'; ?>"
                        style="display:inline-flex; align-items:center; gap:.4rem; padding:.45rem .85rem; border:1px solid #94a3b8; border-radius:2rem; background:#fff; color:#1e293b; font-size:.6125rem; line-height:calc(1em + 1px); cursor:pointer">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" style="flex:none">
                            <?php if ($type) : ?>
                                <path fill="<?php echo esc_attr(sanitize_hex_color($type->color ?? '') ?: '#555555'); ?>" stroke="currentColor" d="M3 3h9l10 10-9 9L3 12Z"/>
                                <circle cx="8" cy="8" r="2" fill="white" stroke="currentColor"/>
                            <?php else : ?>
                                <path fill="currentColor" d="M3 3h8v8H3zM13 3h8v8h-8zM3 13h8v8H3zM13 13h8v8h-8z"/>
                            <?php endif; ?>
                        </svg>
                        <?php echo esc_html($type ? ($type->type_name ?? 'Sem tipo') : 'Todos'); ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php foreach ($months as $month => $items) : ?>
        <section class="calender-group" style="margin:0; padding:0">
            <h2 class="calender-month" style="text-transform:uppercase; margin:0 0 1px; padding:0"><span style="<?php echo esc_attr($text_style); ?>"><?php echo esc_html(wp_date('F Y', strtotime($month . '-01 UTC'), $utc)); ?></span></h2>
            <?php foreach ($items as $event) :
            $color = sanitize_hex_color($event->color ?? '') ?: '#555555';
            $hours = substr($event->start_time ?? '', 0, 5);
            if ($event->end_time && (!$event->end_date || $event->end_date === $event->start_date)) {
                $hours .= ($hours ? ' até ' : 'Até ') . substr($event->end_time, 0, 5);
            }
            ?>
            <article data-type="<?php echo (int) $event->type_id; ?>" style="display:flex; align-items:flex-start; gap:1rem; border-left:8px solid <?php echo esc_attr($color); ?>; padding:0 0 0 1rem; margin:0 0 1px">
                <time datetime="<?php echo esc_attr($event->start_date); ?>" style="flex:none; box-sizing:border-box; display:grid; place-items:center; width:2.3rem; height:2.3rem; font-size:1.05rem; font-weight:700; line-height:calc(1em + 1px); border:1px solid currentColor; border-top:6px solid <?php echo esc_attr($color); ?>; border-radius:6px"><?php echo esc_html(substr($event->start_date, 8, 2)); ?></time>
                <div style="min-width:0; overflow-wrap:anywhere">
                    <span class="calender-type" style="display:block; font-size:.525rem; font-weight:300; text-transform:uppercase; letter-spacing:.06em; line-height:calc(1em + 1px); margin:0"><?php echo esc_html($event->type_name); ?></span>
                    <h3 style="margin:0; padding:0"><span style="<?php echo esc_attr($text_style); ?>"><?php echo esc_html($event->name); ?></span></h3>
                    <?php if ($hours !== '') : ?>
                        <p style="margin:0; padding:0"><span style="<?php echo esc_attr($text_style); ?>"><?php echo esc_html($hours); ?></span></p>
                    <?php endif; ?>
                    <?php if ($event->description !== '') : ?>
                        <p style="margin:0; padding:0"><span style="<?php echo esc_attr($text_style); ?>"><?php echo nl2br(esc_html($event->description)); ?></span></p>
                    <?php endif; ?>
                    <?php if ($event->url) : ?>
                        <a style="display:block; width:fit-content; margin:0; padding:0" href="<?php echo esc_url($event->url); ?>"><span style="<?php echo esc_attr($text_style); ?>">Ver detalhes do evento</span></a>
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
