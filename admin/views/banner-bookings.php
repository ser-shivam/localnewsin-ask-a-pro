<?php
/**
 * Banner Bookings admin view
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;
$banners_table = $wpdb->prefix . 'ask_a_pro_banners';
$subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
$places_table = $wpdb->prefix . 'ask_a_pro_advertisement_places';

// Get all banner bookings with subscriber and place information
$bookings = $wpdb->get_results(
    "SELECT b.*, 
    s.email, s.first_name, s.last_name, s.phone, s.user_id,
    p.name as place_name, p.banner_type, p.position
    FROM $banners_table b
    LEFT JOIN $subscribers_table s ON b.subscriber_id = s.id
    LEFT JOIN $places_table p ON b.place_id = p.id
    ORDER BY b.created_at DESC"
);

// Filter options
$filter_status = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
$filter_city = isset($_GET['city']) ? sanitize_text_field($_GET['city']) : '';
$cities = $wpdb->get_col("SELECT DISTINCT city FROM $banners_table WHERE city IS NOT NULL AND city != '' ORDER BY city");
?>

<div class="wrap">
    <h1><?php _e('Banner Bookings', 'localnewsin-ask-a-pro'); ?></h1>
    
    <!-- Filters -->
    <div class="aap-admin-filters" style="background: #fff; padding: 15px; margin: 20px 0; border: 1px solid #ccd0d4; border-radius: 4px;">
        <form method="get" style="display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap;">
            <input type="hidden" name="page" value="ask-a-pro-banner-bookings">
            
            <div>
                <label for="filter-status" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php _e('Status:', 'localnewsin-ask-a-pro'); ?></label>
                <select id="filter-status" name="status" style="padding: 5px 10px;">
                    <option value=""><?php _e('All Statuses', 'localnewsin-ask-a-pro'); ?></option>
                    <option value="active" <?php selected($filter_status, 'active'); ?>><?php _e('Active', 'localnewsin-ask-a-pro'); ?></option>
                    <option value="expired" <?php selected($filter_status, 'expired'); ?>><?php _e('Expired', 'localnewsin-ask-a-pro'); ?></option>
                    <option value="pending" <?php selected($filter_status, 'pending'); ?>><?php _e('Pending', 'localnewsin-ask-a-pro'); ?></option>
                </select>
            </div>
            
            <?php if (!empty($cities)): ?>
            <div>
                <label for="filter-city" style="display: block; margin-bottom: 5px; font-weight: 600;"><?php _e('City:', 'localnewsin-ask-a-pro'); ?></label>
                <select id="filter-city" name="city" style="padding: 5px 10px;">
                    <option value=""><?php _e('All Cities', 'localnewsin-ask-a-pro'); ?></option>
                    <?php foreach ($cities as $city): ?>
                        <option value="<?php echo esc_attr($city); ?>" <?php selected($filter_city, $city); ?>>
                            <?php echo esc_html($city); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <div>
                <button type="submit" class="button button-primary"><?php _e('Filter', 'localnewsin-ask-a-pro'); ?></button>
                <a href="?page=ask-a-pro-banner-bookings" class="button"><?php _e('Reset', 'localnewsin-ask-a-pro'); ?></a>
            </div>
        </form>
    </div>
    
    <!-- Bookings Table -->
    <div style="background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px;">
        <h2 style="margin-top: 0;"><?php _e('All Banner Bookings', 'localnewsin-ask-a-pro'); ?></h2>
        
        <?php if (empty($bookings)): ?>
            <p><?php _e('No banner bookings found.', 'localnewsin-ask-a-pro'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 60px;"><?php _e('ID', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Subscriber', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Place', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('City', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Booking Period', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Amount', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Status', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Created', 'localnewsin-ask-a-pro'); ?></th>
                        <th style="width: 150px;"><?php _e('Actions', 'localnewsin-ask-a-pro'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $booking): ?>
                        <?php
                        // Apply filters
                        if ($filter_status) {
                            $is_active = ($booking->status === 'active' && (!$booking->expires_at || strtotime($booking->expires_at) > time()));
                            if ($filter_status === 'active' && !$is_active) continue;
                            if ($filter_status === 'expired' && $is_active) continue;
                            if ($filter_status === 'pending' && $booking->status !== 'pending') continue;
                        }
                        if ($filter_city && $booking->city !== $filter_city) continue;
                        
                        $is_active = ($booking->status === 'active' && (!$booking->expires_at || strtotime($booking->expires_at) > time()));
                        $status_class = $is_active ? 'active' : ($booking->status === 'pending' ? 'pending' : 'expired');
                        $status_text = $is_active ? __('Active', 'localnewsin-ask-a-pro') : ($booking->status === 'pending' ? __('Pending', 'localnewsin-ask-a-pro') : __('Expired', 'localnewsin-ask-a-pro'));
                        
                        $start_date = $booking->booking_start_date ? date_i18n(get_option('date_format'), strtotime($booking->booking_start_date)) : 'N/A';
                        $end_date = $booking->booking_end_date ? date_i18n(get_option('date_format'), strtotime($booking->booking_end_date)) : 'N/A';
                        
                        $subscriber_name = trim(($booking->first_name ?? '') . ' ' . ($booking->last_name ?? ''));
                        if (empty($subscriber_name)) {
                            $subscriber_name = $booking->email ?? __('Unknown', 'localnewsin-ask-a-pro');
                        }
                        ?>
                        <tr>
                            <td><?php echo $booking->id; ?></td>
                            <td>
                                <strong><?php echo esc_html($subscriber_name); ?></strong><br>
                                <small style="color: #666;"><?php echo esc_html($booking->email ?? ''); ?></small>
                                <?php if ($booking->user_id): ?>
                                    <br><a href="<?php echo admin_url('user-edit.php?user_id=' . $booking->user_id); ?>" target="_blank">
                                        <?php _e('View User', 'localnewsin-ask-a-pro'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html($booking->place_name ?? __('Unknown Place', 'localnewsin-ask-a-pro')); ?>
                                <?php if ($booking->banner_type): ?>
                                    <br><small style="color: #666;"><?php echo esc_html(ucfirst($booking->banner_type)); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($booking->city ?? 'N/A'); ?></td>
                            <td>
                                <strong><?php echo esc_html($start_date); ?></strong><br>
                                <small style="color: #666;"><?php _e('to', 'localnewsin-ask-a-pro'); ?> <?php echo esc_html($end_date); ?></small>
                            </td>
                            <td>
                                <strong>$<?php echo number_format(floatval($booking->amount ?? 0), 2); ?></strong>
                            </td>
                            <td>
                                <span class="aap-status-badge <?php echo esc_attr($status_class); ?>">
                                    <?php echo esc_html($status_text); ?>
                                </span>
                            </td>
                            <td>
                                <?php echo $booking->created_at ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($booking->created_at)) : 'N/A'; ?>
                            </td>
                            <td>
                                <?php if ($booking->image_url): ?>
                                    <a href="<?php echo esc_url($booking->image_url); ?>" target="_blank" class="button button-small">
                                        <?php _e('View Banner', 'localnewsin-ask-a-pro'); ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<style>
.aap-status-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    display: inline-block;
}

.aap-status-badge.active {
    background: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.aap-status-badge.pending {
    background: #fff3cd;
    color: #856404;
    border: 1px solid #ffeaa7;
}

.aap-status-badge.expired {
    background: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}
</style>
