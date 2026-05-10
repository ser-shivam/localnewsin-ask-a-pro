<?php
/**
 * Banner availability view
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;
$banners_table = $wpdb->prefix . 'ask_a_pro_banners';

// Get filter parameters
$filter_city = isset($_GET['filter_city']) ? sanitize_text_field($_GET['filter_city']) : '';
$filter_banner_type = isset($_GET['filter_banner_type']) ? sanitize_text_field($_GET['filter_banner_type']) : '';
$filter_position = isset($_GET['filter_position']) ? sanitize_text_field($_GET['filter_position']) : '';

// Get available cities
$available_cities = get_option('aap_available_cities', array());

// Build query
$where = array("status = 'active'", "booking_start_date IS NOT NULL", "booking_end_date IS NOT NULL");
$query_params = array();

if ($filter_city) {
    $where[] = "city = %s";
    $query_params[] = $filter_city;
}

if ($filter_banner_type) {
    $where[] = "banner_type = %s";
    $query_params[] = $filter_banner_type;
}

if ($filter_position) {
    $where[] = "banner_position = %s";
    $query_params[] = $filter_position;
}

$where_clause = implode(' AND ', $where);

if (!empty($query_params)) {
    $bookings = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $banners_table 
        WHERE $where_clause 
        ORDER BY city, banner_type, banner_position, booking_start_date ASC",
        ...$query_params
    ));
} else {
    $bookings = $wpdb->get_results(
        "SELECT * FROM $banners_table 
        WHERE $where_clause 
        ORDER BY city, banner_type, banner_position, booking_start_date ASC"
    );
}

// Get all bookings for calendar view
$all_bookings = $wpdb->get_results(
    "SELECT * FROM $banners_table 
    WHERE status = 'active' 
    AND booking_start_date IS NOT NULL 
    AND booking_end_date IS NOT NULL
    ORDER BY city, banner_type, banner_position, booking_start_date ASC"
);
?>
<div class="wrap">
    <h1><?php _e('Banner Availability', 'localnewsin-ask-a-pro'); ?></h1>
    
    <div class="aap-admin-filters" style="background: #fff; padding: 15px; margin: 20px 0; border: 1px solid #ccd0d4; border-radius: 4px;">
        <form method="get" action="">
            <input type="hidden" name="page" value="ask-a-pro-banner-availability">
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; align-items: end;">
                <div>
                    <label for="filter_city" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php _e('City', 'localnewsin-ask-a-pro'); ?></label>
                    <select name="filter_city" id="filter_city" class="regular-text">
                        <option value=""><?php _e('All Cities', 'localnewsin-ask-a-pro'); ?></option>
                        <?php foreach ($available_cities as $city): ?>
                            <option value="<?php echo esc_attr($city); ?>" <?php selected($filter_city, $city); ?>>
                                <?php echo esc_html($city); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label for="filter_banner_type" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php _e('Banner Type', 'localnewsin-ask-a-pro'); ?></label>
                    <select name="filter_banner_type" id="filter_banner_type" class="regular-text">
                        <option value=""><?php _e('All Types', 'localnewsin-ask-a-pro'); ?></option>
                        <option value="top" <?php selected($filter_banner_type, 'top'); ?>><?php _e('Top Banner', 'localnewsin-ask-a-pro'); ?></option>
                        <option value="right" <?php selected($filter_banner_type, 'right'); ?>><?php _e('Side Banner', 'localnewsin-ask-a-pro'); ?></option>
                    </select>
                </div>
                
                <?php if ($filter_banner_type === 'right'): ?>
                    <div>
                        <label for="filter_position" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php _e('Position', 'localnewsin-ask-a-pro'); ?></label>
                        <select name="filter_position" id="filter_position" class="regular-text">
                            <option value=""><?php _e('All Positions', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="1" <?php selected($filter_position, '1'); ?>><?php _e('Spot 1', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="2" <?php selected($filter_position, '2'); ?>><?php _e('Spot 2', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="3" <?php selected($filter_position, '3'); ?>><?php _e('Spot 3', 'localnewsin-ask-a-pro'); ?></option>
                        </select>
                    </div>
                <?php endif; ?>
                
                <div>
                    <button type="submit" class="button button-primary"><?php _e('Filter', 'localnewsin-ask-a-pro'); ?></button>
                    <a href="<?php echo admin_url('admin.php?page=ask-a-pro-banner-availability'); ?>" class="button"><?php _e('Clear', 'localnewsin-ask-a-pro'); ?></a>
                </div>
            </div>
        </form>
    </div>
    
    <?php if (empty($bookings)): ?>
        <div class="notice notice-info">
            <p><?php _e('No banner bookings found with the selected filters.', 'localnewsin-ask-a-pro'); ?></p>
        </div>
    <?php else: ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php _e('ID', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php _e('City', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php _e('Type', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php _e('Position', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php _e('Subscriber', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php _e('Booking Period', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php _e('Status', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php _e('Amount', 'localnewsin-ask-a-pro'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bookings as $booking): ?>
                    <?php
                    // Get subscriber info
                    global $wpdb;
                    $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
                    $subscriber = $wpdb->get_row($wpdb->prepare(
                        "SELECT * FROM $subscribers_table WHERE id = %d",
                        $booking->subscriber_id
                    ));
                    
                    $banner_type_display = ucfirst($booking->banner_type);
                    if ($booking->banner_type === 'right' && $booking->banner_position) {
                        $banner_type_display = __('Right Side', 'localnewsin-ask-a-pro') . ' - ' . __('Spot', 'localnewsin-ask-a-pro') . ' ' . $booking->banner_position;
                    }
                    
                    $start_date = $booking->booking_start_date ? date_i18n(get_option('date_format'), strtotime($booking->booking_start_date)) : 'N/A';
                    $end_date = $booking->booking_end_date ? date_i18n(get_option('date_format'), strtotime($booking->booking_end_date)) : 'N/A';
                    ?>
                    <tr>
                        <td><?php echo $booking->id; ?></td>
                        <td><strong><?php echo esc_html($booking->city ?: 'N/A'); ?></strong></td>
                        <td><?php echo esc_html($banner_type_display); ?></td>
                        <td><?php echo $booking->banner_position ? esc_html($booking->banner_position) : '—'; ?></td>
                        <td>
                            <?php if ($subscriber): ?>
                                <?php echo esc_html($subscriber->first_name . ' ' . $subscriber->last_name); ?><br>
                                <small style="color: #666;"><?php echo esc_html($subscriber->email); ?></small>
                            <?php else: ?>
                                <?php _e('Subscriber not found', 'localnewsin-ask-a-pro'); ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?php echo esc_html($start_date); ?></strong><br>
                            <span style="color: #666;"><?php _e('to', 'localnewsin-ask-a-pro'); ?></span><br>
                            <strong><?php echo esc_html($end_date); ?></strong>
                        </td>
                        <td>
                            <?php
                            $is_active = ($booking->status === 'active' && (!$booking->expires_at || strtotime($booking->expires_at) > time()));
                            $status_class = $is_active ? 'approved' : 'expired';
                            $status_text = $is_active ? __('Active', 'localnewsin-ask-a-pro') : __('Expired', 'localnewsin-ask-a-pro');
                            ?>
                            <span class="aap-status-badge <?php echo esc_attr($status_class); ?>">
                                <?php echo esc_html($status_text); ?>
                            </span>
                        </td>
                        <td>$<?php echo number_format($booking->amount, 2); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div style="margin-top: 30px; padding: 20px; background: #f9f9f9; border-radius: 6px;">
            <h3><?php _e('Availability Summary', 'localnewsin-ask-a-pro'); ?></h3>
            <p><?php _e('This view shows all active banner bookings. Use the filters above to view bookings for specific cities, banner types, or positions.', 'localnewsin-ask-a-pro'); ?></p>
            <p><strong><?php _e('Note:', 'localnewsin-ask-a-pro'); ?></strong> <?php _e('Months that are already booked will not be available for new bookings in the same city/banner slot combination.', 'localnewsin-ask-a-pro'); ?></p>
        </div>
    <?php endif; ?>
</div>
