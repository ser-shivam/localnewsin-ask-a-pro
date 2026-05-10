<?php
/**
 * All Reports admin view.
 *
 * Server-side paginated list of keyword reports joined to subscribers, with
 * search-by-keyword/owner and a date filter. Report data is rendered as pretty
 * JSON inside a <details> rather than print_r() so it's actually readable.
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;
$reports_tbl     = $wpdb->prefix . 'ask_a_pro_reports';
$subscribers_tbl = $wpdb->prefix . 'ask_a_pro_subscribers';

// ---------------------------------------------------------------------------
// Filters
// ---------------------------------------------------------------------------
$search    = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
$date_from = isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : '';
$date_to   = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : '';
$paged     = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
$per_page  = 25;
$offset    = ($paged - 1) * $per_page;

// Validate dates loosely — strtotime+date() rounds anything weird to a sane Y-m-d.
$normalize_date = static function ($val) {
    if ($val === '') {
        return '';
    }
    $ts = strtotime($val);
    return $ts ? gmdate('Y-m-d', $ts) : '';
};
$date_from = $normalize_date($date_from);
$date_to   = $normalize_date($date_to);

$where  = array('1=1');
$params = array();

if ($search !== '') {
    $like   = '%' . $wpdb->esc_like($search) . '%';
    $where[] = '(r.keyword LIKE %s OR s.first_name LIKE %s OR s.last_name LIKE %s OR s.email LIKE %s)';
    array_push($params, $like, $like, $like, $like);
}
if ($date_from !== '') {
    $where[]  = 'r.report_date >= %s';
    $params[] = $date_from;
}
if ($date_to !== '') {
    $where[]  = 'r.report_date <= %s';
    $params[] = $date_to;
}

$where_sql = implode(' AND ', $where);

$count_sql   = "SELECT COUNT(*)
                FROM {$reports_tbl} r
                INNER JOIN {$subscribers_tbl} s ON r.subscriber_id = s.id
                WHERE {$where_sql}";
$total_items = empty($params)
    ? (int) $wpdb->get_var($count_sql)
    : (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));
$total_pages = max(1, (int) ceil($total_items / $per_page));

$list_sql = "
    SELECT r.*,
           s.email, s.first_name, s.last_name, s.user_id, s.id AS subscriber_id
    FROM {$reports_tbl} r
    INNER JOIN {$subscribers_tbl} s ON r.subscriber_id = s.id
    WHERE {$where_sql}
    ORDER BY r.report_date DESC, r.keyword ASC
    LIMIT %d OFFSET %d
";
$page_params = array_merge($params, array($per_page, $offset));
$reports     = $wpdb->get_results($wpdb->prepare($list_sql, $page_params));

$nonce = wp_create_nonce('aap_admin_nonce');

$base_query_args = array_filter(array(
    'page' => 'ask-a-pro-all-reports',
    's'    => $search,
    'from' => $date_from,
    'to'   => $date_to,
), static function ($v) { return $v !== '' && $v !== null; });

// Pretty-print JSON-or-string report data into a readable code block.
$pretty_print_report = static function ($raw) {
    if ($raw === null || $raw === '') {
        return '';
    }
    if (!is_string($raw)) {
        $raw = (string) $raw;
    }
    $decoded = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        return wp_json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    // Not JSON — show as-is. (Trim very long blobs so the page doesn't blow up.)
    return strlen($raw) > 20000 ? substr($raw, 0, 20000) . "\n…(truncated)" : $raw;
};
?>
<div class="wrap aap-admin-reports">
    <h1 class="wp-heading-inline"><?php esc_html_e('All Reports', 'localnewsin-ask-a-pro'); ?></h1>
    <span class="aap-subtitle">
        <?php
        printf(
            esc_html(_n('%s report', '%s reports', $total_items, 'localnewsin-ask-a-pro')),
            number_format_i18n($total_items)
        );
        ?>
    </span>
    <hr class="wp-header-end">
    
    <div id="aap-admin-notices-container" style="margin: 12px 0 0 0;"></div>
    
    <form method="get" class="aap-admin-filters">
        <input type="hidden" name="page" value="ask-a-pro-all-reports">
        <p class="search-box">
            <label class="screen-reader-text" for="aap-report-search"><?php esc_html_e('Search reports', 'localnewsin-ask-a-pro'); ?></label>
            <input type="search" id="aap-report-search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Keyword or owner…', 'localnewsin-ask-a-pro'); ?>">
            
            <label for="aap-report-from" class="aap-inline-label"><?php esc_html_e('From', 'localnewsin-ask-a-pro'); ?></label>
            <input type="date" id="aap-report-from" name="from" value="<?php echo esc_attr($date_from); ?>">
            
            <label for="aap-report-to" class="aap-inline-label"><?php esc_html_e('To', 'localnewsin-ask-a-pro'); ?></label>
            <input type="date" id="aap-report-to" name="to" value="<?php echo esc_attr($date_to); ?>">
            
            <button type="submit" class="button"><?php esc_html_e('Filter', 'localnewsin-ask-a-pro'); ?></button>
            <?php if ($search !== '' || $date_from !== '' || $date_to !== '') : ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=ask-a-pro-all-reports')); ?>" class="button-link"><?php esc_html_e('Clear filters', 'localnewsin-ask-a-pro'); ?></a>
            <?php endif; ?>
        </p>
    </form>
    
    <?php if (empty($reports)) : ?>
        <div class="aap-empty-state">
            <?php if ($search !== '' || $date_from !== '' || $date_to !== '') : ?>
                <p><?php esc_html_e('No reports match those filters.', 'localnewsin-ask-a-pro'); ?></p>
                <p><a href="<?php echo esc_url(admin_url('admin.php?page=ask-a-pro-all-reports')); ?>" class="button"><?php esc_html_e('Clear filters', 'localnewsin-ask-a-pro'); ?></a></p>
            <?php else : ?>
                <p><?php esc_html_e('No reports yet.', 'localnewsin-ask-a-pro'); ?></p>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <table class="wp-list-table widefat fixed striped aap-reports-table">
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Subscriber', 'localnewsin-ask-a-pro'); ?></th>
                    <th scope="col"><?php esc_html_e('Keyword', 'localnewsin-ask-a-pro'); ?></th>
                    <th scope="col"><?php esc_html_e('Report date', 'localnewsin-ask-a-pro'); ?></th>
                    <th scope="col"><?php esc_html_e('Data', 'localnewsin-ask-a-pro'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reports as $report) :
                    $owner_name = trim((string) ($report->first_name ?? '') . ' ' . (string) ($report->last_name ?? ''));
                    if ($owner_name === '') {
                        $owner_name = (string) $report->email;
                    }
                    $user_deleted = !empty($report->user_id) && !AAP_User_Cleanup::user_exists((int) $report->user_id);
                    $owner_link   = (!$user_deleted && !empty($report->user_id))
                        ? sprintf('<a href="%s">%s</a>', esc_url(get_edit_user_link((int) $report->user_id)), esc_html($owner_name))
                        : esc_html($owner_name);
                    $pretty       = $pretty_print_report($report->report_data ?? '');
                ?>
                    <tr>
                        <td>
                            <strong><?php echo $owner_link; // already escaped above ?></strong>
                            <?php if ($user_deleted) : ?>
                                <br>
                                <span class="aap-pill aap-pill--failed" title="<?php esc_attr_e('WordPress user has been deleted', 'localnewsin-ask-a-pro'); ?>">
                                    <?php esc_html_e('User deleted', 'localnewsin-ask-a-pro'); ?>
                                </span>
                            <?php endif; ?>
                            <br>
                            <small><?php echo esc_html((string) $report->email); ?></small>
                        </td>
                        <td><strong><?php echo esc_html((string) $report->keyword); ?></strong></td>
                        <td>
                            <?php
                            echo esc_html(date_i18n(get_option('date_format'), strtotime((string) $report->report_date)));
                            ?>
                        </td>
                        <td>
                            <?php if ($pretty !== '') : ?>
                                <details class="aap-report-data">
                                    <summary><?php esc_html_e('Show report data', 'localnewsin-ask-a-pro'); ?></summary>
                                    <pre class="aap-json-block"><?php echo esc_html($pretty); ?></pre>
                                </details>
                            <?php else : ?>
                                <span class="aap-muted"><?php esc_html_e('No data', 'localnewsin-ask-a-pro'); ?></span>
                            <?php endif; ?>
                            <?php if ($user_deleted) : ?>
                                <br>
                                <button type="button"
                                        class="button button-small aap-delete-subscriber-btn"
                                        data-subscriber-id="<?php echo (int) $report->subscriber_id; ?>"
                                        data-nonce="<?php echo esc_attr($nonce); ?>"
                                        style="margin-top: 4px;">
                                    <?php esc_html_e('Delete data', 'localnewsin-ask-a-pro'); ?>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <?php if ($total_pages > 1) :
            $pagination_links = paginate_links(array(
                'base'      => add_query_arg('paged', '%#%', add_query_arg($base_query_args, admin_url('admin.php'))),
                'format'    => '',
                'current'   => $paged,
                'total'     => $total_pages,
                'prev_text' => '&laquo;',
                'next_text' => '&raquo;',
                'type'      => 'plain',
            ));
        ?>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <span class="displaying-num">
                        <?php
                        printf(
                            esc_html(_n('%s report', '%s reports', $total_items, 'localnewsin-ask-a-pro')),
                            number_format_i18n($total_items)
                        );
                        ?>
                    </span>
                    <span class="pagination-links"><?php echo $pagination_links; // already escaped by core ?></span>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
