<?php
/**
 * All Businesses admin view.
 *
 * Server-side paginated list of business profiles joined to subscribers, with
 * search-by-name/keyword and city filter. Keywords parsed defensively (the column
 * is a TEXT field that may hold legacy comma-separated values, JSON, or NULL).
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;
$business_tbl    = $wpdb->prefix . 'ask_a_pro_business_info';
$subscribers_tbl = $wpdb->prefix . 'ask_a_pro_subscribers';

// ---------------------------------------------------------------------------
// Filters
// ---------------------------------------------------------------------------
$search      = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
$city_filter = isset($_GET['city']) ? sanitize_text_field(wp_unslash($_GET['city'])) : '';
$paged       = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
$per_page    = 25;
$offset      = ($paged - 1) * $per_page;

// Distinct cities for the filter dropdown — capped just in case.
$city_options = $wpdb->get_col(
    "SELECT DISTINCT business_city
     FROM {$business_tbl}
     WHERE business_city IS NOT NULL AND business_city <> ''
     ORDER BY business_city ASC
     LIMIT 200"
);

$where  = array('1=1');
$params = array();

if ($search !== '') {
    $like = '%' . $wpdb->esc_like($search) . '%';
    $where[] = '(b.business_name LIKE %s OR b.keywords LIKE %s OR s.first_name LIKE %s OR s.last_name LIKE %s OR s.email LIKE %s)';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($city_filter !== '') {
    $where[]  = 'b.business_city = %s';
    $params[] = $city_filter;
}

$where_sql = implode(' AND ', $where);

$count_sql   = "SELECT COUNT(*)
                FROM {$business_tbl} b
                INNER JOIN {$subscribers_tbl} s ON b.subscriber_id = s.id
                WHERE {$where_sql}";
$total_items = empty($params)
    ? (int) $wpdb->get_var($count_sql)
    : (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));
$total_pages = max(1, (int) ceil($total_items / $per_page));

$list_sql = "
    SELECT b.*,
           s.email,
           s.first_name,
           s.last_name,
           s.phone AS subscriber_phone,
           s.user_id
    FROM {$business_tbl} b
    INNER JOIN {$subscribers_tbl} s ON b.subscriber_id = s.id
    WHERE {$where_sql}
    ORDER BY b.updated_at DESC
    LIMIT %d OFFSET %d
";
$page_params = array_merge($params, array($per_page, $offset));
$businesses  = $wpdb->get_results($wpdb->prepare($list_sql, $page_params));

// Defensive keyword parsing — column may hold JSON, comma-separated string, or NULL.
$parse_keywords = static function ($raw) {
    if (empty($raw)) {
        return array();
    }
    $decoded = json_decode((string) $raw, true);
    if (is_array($decoded)) {
        $kws = $decoded;
    } else {
        // Fallback: treat as comma-separated.
        $kws = array_map('trim', explode(',', (string) $raw));
    }
    $kws = array_values(array_filter(array_map('strval', $kws), static function ($k) {
        return $k !== '';
    }));
    return $kws;
};

$nonce = wp_create_nonce('aap_admin_nonce');

$base_query_args = array_filter(array(
    'page' => 'ask-a-pro-businesses',
    's'    => $search,
    'city' => $city_filter,
), static function ($v) { return $v !== '' && $v !== null; });
?>
<div class="wrap aap-admin-businesses">
    <h1 class="wp-heading-inline"><?php esc_html_e('All Businesses', 'localnewsin-ask-a-pro'); ?></h1>
    <span class="aap-subtitle">
        <?php
        printf(
            esc_html(_n('%s business', '%s businesses', $total_items, 'localnewsin-ask-a-pro')),
            number_format_i18n($total_items)
        );
        ?>
    </span>
    <hr class="wp-header-end">
    
    <div id="aap-admin-notices-container" style="margin: 12px 0 0 0;"></div>
    
    <form method="get" class="aap-admin-filters">
        <input type="hidden" name="page" value="ask-a-pro-businesses">
        <p class="search-box">
            <label class="screen-reader-text" for="aap-business-search"><?php esc_html_e('Search businesses', 'localnewsin-ask-a-pro'); ?></label>
            <input type="search" id="aap-business-search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Business name, keyword, owner…', 'localnewsin-ask-a-pro'); ?>">
            
            <select name="city">
                <option value=""><?php esc_html_e('All cities', 'localnewsin-ask-a-pro'); ?></option>
                <?php foreach ((array) $city_options as $city) : ?>
                    <option value="<?php echo esc_attr((string) $city); ?>" <?php selected($city_filter, (string) $city); ?>>
                        <?php echo esc_html((string) $city); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <button type="submit" class="button"><?php esc_html_e('Filter', 'localnewsin-ask-a-pro'); ?></button>
            <?php if ($search !== '' || $city_filter !== '') : ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=ask-a-pro-businesses')); ?>" class="button-link"><?php esc_html_e('Clear filters', 'localnewsin-ask-a-pro'); ?></a>
            <?php endif; ?>
        </p>
    </form>
    
    <?php if (empty($businesses)) : ?>
        <div class="aap-empty-state">
            <?php if ($search !== '' || $city_filter !== '') : ?>
                <p><?php esc_html_e('No businesses match those filters.', 'localnewsin-ask-a-pro'); ?></p>
                <p><a href="<?php echo esc_url(admin_url('admin.php?page=ask-a-pro-businesses')); ?>" class="button"><?php esc_html_e('Clear filters', 'localnewsin-ask-a-pro'); ?></a></p>
            <?php else : ?>
                <p><?php esc_html_e('No businesses yet — once subscribers add their business info, they will show up here.', 'localnewsin-ask-a-pro'); ?></p>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <table class="wp-list-table widefat fixed striped aap-businesses-table">
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Subscriber', 'localnewsin-ask-a-pro'); ?></th>
                    <th scope="col"><?php esc_html_e('Business name', 'localnewsin-ask-a-pro'); ?></th>
                    <th scope="col"><?php esc_html_e('Address', 'localnewsin-ask-a-pro'); ?></th>
                    <th scope="col"><?php esc_html_e('City / state', 'localnewsin-ask-a-pro'); ?></th>
                    <th scope="col"><?php esc_html_e('Keywords', 'localnewsin-ask-a-pro'); ?></th>
                    <th scope="col"><?php esc_html_e('Last updated', 'localnewsin-ask-a-pro'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($businesses as $business) :
                    $keywords      = $parse_keywords($business->keywords);
                    $keyword_count = count($keywords);
                    $owner_name    = trim((string) ($business->first_name ?? '') . ' ' . (string) ($business->last_name ?? ''));
                    if ($owner_name === '') {
                        $owner_name = (string) $business->email;
                    }
                    $user_deleted  = !empty($business->user_id) && !AAP_User_Cleanup::user_exists((int) $business->user_id);
                    $owner_link    = (!$user_deleted && !empty($business->user_id))
                        ? sprintf('<a href="%s">%s</a>', esc_url(get_edit_user_link((int) $business->user_id)), esc_html($owner_name))
                        : esc_html($owner_name);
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
                            <small><?php echo esc_html((string) $business->email); ?></small>
                            <?php if (!empty($business->subscriber_phone)) : ?>
                                <br><small class="aap-muted"><?php echo esc_html((string) $business->subscriber_phone); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?php echo esc_html((string) $business->business_name); ?></strong>
                            <?php if (!empty($business->website_url)) : ?>
                                <br>
                                <a href="<?php echo esc_url((string) $business->website_url); ?>" target="_blank" rel="noopener nofollow" class="aap-row-link">
                                    <?php esc_html_e('Website', 'localnewsin-ask-a-pro'); ?> ↗
                                </a>
                            <?php endif; ?>
                            <?php if (!empty($business->gmb_url)) : ?>
                                <a href="<?php echo esc_url((string) $business->gmb_url); ?>" target="_blank" rel="noopener nofollow" class="aap-row-link">
                                    <?php esc_html_e('Google Business', 'localnewsin-ask-a-pro'); ?> ↗
                                </a>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html((string) $business->business_address); ?></td>
                        <td>
                            <?php echo esc_html((string) $business->business_city); ?>
                            <?php if (!empty($business->business_state)) : ?>, <?php echo esc_html((string) $business->business_state); ?><?php endif; ?>
                            <?php if (!empty($business->business_zip)) : ?> <?php echo esc_html((string) $business->business_zip); ?><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($keyword_count > 0) : ?>
                                <span class="aap-keyword-badge">
                                    <?php
                                    printf(
                                        esc_html(_n('%s keyword', '%s keywords', $keyword_count, 'localnewsin-ask-a-pro')),
                                        number_format_i18n($keyword_count)
                                    );
                                    ?>
                                </span>
                                <details class="aap-keyword-details">
                                    <summary class="aap-row-link"><?php esc_html_e('Show', 'localnewsin-ask-a-pro'); ?></summary>
                                    <div class="aap-keyword-list">
                                        <?php foreach ($keywords as $kw) : ?>
                                            <span class="aap-tag"><?php echo esc_html($kw); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </details>
                            <?php else : ?>
                                <span class="aap-muted"><?php esc_html_e('No keywords', 'localnewsin-ask-a-pro'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $updated_at = (string) ($business->updated_at ?? '');
                            echo $updated_at !== ''
                                ? esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($updated_at)))
                                : '—';
                            ?>
                            <?php if ($user_deleted) : ?>
                                <br>
                                <button type="button"
                                        class="button button-small aap-delete-subscriber-btn"
                                        data-subscriber-id="<?php echo (int) $business->subscriber_id; ?>"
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
                            esc_html(_n('%s business', '%s businesses', $total_items, 'localnewsin-ask-a-pro')),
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
