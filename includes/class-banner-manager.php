<?php
/**
 * Banner manager class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Banner management
 */
class AAP_Banner_Manager {
    
    /**
     * Get active banner by position (supports both place_id and legacy banner_type/position)
     */
    public function get_active_banner($banner_type, $banner_position = null, $city = null, $place_id = null) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_banners';
        
        $where = array("status = 'active'", "(expires_at IS NULL OR expires_at > NOW())");
        $query_params = array();
        
        // Use place_id if provided, otherwise fall back to banner_type/position
        if ($place_id) {
            $where[] = "place_id = %d";
            $query_params[] = $place_id;
        } else {
            $where[] = "banner_type = %s";
            $query_params[] = $banner_type;
            
            if ($banner_position) {
                $where[] = "banner_position = %s";
                $query_params[] = $banner_position;
            }
        }
        
        if ($city) {
            $where[] = "city = %s";
            $query_params[] = $city;
        }
        
        // Check booking dates
        $where[] = "(booking_start_date IS NULL OR booking_start_date <= CURDATE())";
        $where[] = "(booking_end_date IS NULL OR booking_end_date >= CURDATE())";
        
        $where_clause = implode(' AND ', $where);
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE $where_clause ORDER BY RAND() LIMIT 1",
            ...$query_params
        ));
    }
    
    /**
     * Get available places for a city
     */
    public function get_available_places($city) {
        $banner_admin = new AAP_Banner_Admin();
        return $banner_admin->get_all_places('active');
    }
    
    /**
     * Get place availability
     */
    public function get_place_availability($place_id, $city, $start_date, $end_date) {
        $banner_admin = new AAP_Banner_Admin();
        $place = $banner_admin->get_place($place_id);
        
        if (!$place) {
            return false;
        }
        
        // Convert place to banner_type/position for compatibility
        $banner_type = $place->banner_type === 'side' ? 'right' : $place->banner_type;
        $banner_position = null;
        if ($banner_type === 'right') {
            if (preg_match('/Spot\s+(\d+)/i', $place->name, $matches)) {
                $banner_position = $matches[1];
            }
        }
        
        return $this->check_availability($city, $banner_type, $banner_position, $start_date, $end_date);
    }
    
    /**
     * Get booked dates for a place
     */
    public function get_booked_dates($place_id, $city) {
        global $wpdb;
        $table = $wpdb->prefix . 'ask_a_pro_banners';
        
        $bookings = $wpdb->get_results($wpdb->prepare(
            "SELECT booking_start_date, booking_end_date 
            FROM $table 
            WHERE place_id = %d 
            AND city = %s 
            AND status = 'active'
            AND booking_start_date IS NOT NULL 
            AND booking_end_date IS NOT NULL
            AND booking_end_date >= CURDATE()
            ORDER BY booking_start_date ASC",
            $place_id,
            $city
        ));
        
        $booked_dates = array();
        foreach ($bookings as $booking) {
            $start = new DateTime($booking->booking_start_date);
            $end = new DateTime($booking->booking_end_date);
            $current = clone $start;
            
            while ($current <= $end) {
                $booked_dates[] = $current->format('Y-m-d');
                $current->modify('+1 day');
            }
        }
        
        return array_unique($booked_dates);
    }
    
    /**
     * Get all active banners for rotation
     */
    public function get_active_banners_for_rotation($banner_type, $banner_position = null) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_banners';
        
        if ($banner_position) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE banner_type = %s AND banner_position = %s AND status = 'active' AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY RAND()",
                $banner_type,
                $banner_position
            ));
        } else {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE banner_type = %s AND status = 'active' AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY RAND()",
                $banner_type
            ));
        }
    }
    
    /**
     * Create banner (supports both place_id and legacy banner_type/position)
     * 
     * @param int $subscriber_id Subscriber ID
     * @param string|null $banner_type Banner type (top, right)
     * @param string|null $banner_position Banner position
     * @param array $data Additional banner data
     * @return int|false Banner ID on success, false on failure
     */
    public function create_banner($subscriber_id, $banner_type, $banner_position, $data) {
        global $wpdb;
        
        // Validate subscriber_id
        $subscriber_id = absint($subscriber_id);
        if ($subscriber_id <= 0) {
            error_log('AAP Banner Manager Error: Invalid subscriber_id');
            return false;
        }
        
        // Verify subscriber exists
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        $subscriber_exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $subscribers_table WHERE id = %d",
            $subscriber_id
        ));
        
        if (!$subscriber_exists) {
            error_log('AAP Banner Manager Error: Subscriber not found: ' . $subscriber_id);
            return false;
        }
        
        // Sanitize banner_type
        if (!empty($banner_type)) {
            $allowed_types = array('top', 'right', 'side');
            $banner_type = sanitize_text_field($banner_type);
            if (!in_array($banner_type, $allowed_types, true)) {
                error_log('AAP Banner Manager Error: Invalid banner_type: ' . $banner_type);
                return false;
            }
        }
        
        // Sanitize banner_position
        if (!empty($banner_position)) {
            $banner_position = sanitize_text_field($banner_position);
        }
        
        $table = $wpdb->prefix . 'ask_a_pro_banners';
        
        $banner_data = array(
            'subscriber_id' => $subscriber_id,
            'status' => 'active',
            'started_at' => current_time('mysql'),
            'created_at' => current_time('mysql')
        );
        
        $format = array('%d', '%s', '%s', '%s');
        
        // Always set banner_type and banner_position for compatibility
        if (!empty($banner_type)) {
            $banner_data['banner_type'] = $banner_type;
            $format[] = '%s';
        }
        
        if (!empty($banner_position)) {
            $banner_data['banner_position'] = $banner_position;
            $format[] = '%s';
        }
        
        // Also set place_id if provided
        if (isset($data['place_id']) && $data['place_id'] > 0) {
            $banner_data['place_id'] = intval($data['place_id']);
            $format[] = '%d';
        }
        
        if (isset($data['image_url'])) {
            $banner_data['image_url'] = $data['image_url'];
            $format[] = '%s';
        }
        
        if (isset($data['image_id'])) {
            $banner_data['image_id'] = $data['image_id'];
            $format[] = '%d';
        }
        
        if (isset($data['link_url'])) {
            $banner_data['link_url'] = $data['link_url'];
            $format[] = '%s';
        }
        
        if (isset($data['title'])) {
            $banner_data['title'] = $data['title'];
            $format[] = '%s';
        }
        
        if (isset($data['amount'])) {
            $banner_data['amount'] = $data['amount'];
            $format[] = '%f';
        }
        
        if (isset($data['stripe_subscription_id'])) {
            $banner_data['stripe_subscription_id'] = $data['stripe_subscription_id'];
            $format[] = '%s';
        }
        
        if (isset($data['payment_intent_id'])) {
            $banner_data['payment_intent_id'] = $data['payment_intent_id'];
            $format[] = '%s';
        }
        
        if (isset($data['city'])) {
            $banner_data['city'] = sanitize_text_field($data['city']);
            $format[] = '%s';
        }
        
        if (isset($data['booking_start_date'])) {
            $banner_data['booking_start_date'] = date('Y-m-d', strtotime($data['booking_start_date']));
            $format[] = '%s';
        }
        
        if (isset($data['booking_end_date'])) {
            $banner_data['booking_end_date'] = date('Y-m-d', strtotime($data['booking_end_date']));
            $format[] = '%s';
        }
        
        // Calculate expiration based on booking end date or default to 1 month
        if (isset($data['booking_end_date'])) {
            $banner_data['expires_at'] = date('Y-m-d 23:59:59', strtotime($data['booking_end_date']));
        } else {
            $banner_data['expires_at'] = date('Y-m-d H:i:s', strtotime('+1 month'));
        }
        $format[] = '%s';
        
        $result = $wpdb->insert($table, $banner_data, $format);
        
        if ($result) {
            return $wpdb->insert_id; // Return the banner ID, not just 1
        }
        
        error_log('AAP Banner Manager Error: Failed to insert banner. SQL Error: ' . $wpdb->last_error);
        return false;
    }
    
    /**
     * Get banner price
     */
    public function get_banner_price($banner_type) {
        $prices = array(
            'top' => 200.00,
            'right_1' => 100.00,
            'right_2' => 100.00,
            'right_3' => 100.00
        );
        
        return isset($prices[$banner_type]) ? $prices[$banner_type] : 0;
    }
    
    /**
     * Check if dates are available for a city/banner slot
     *
     * @param string $city City name
     * @param string $banner_type Banner type (top or right)
     * @param string $banner_position Banner position (for right banners: 1, 2, or 3)
     * @param string $start_date Start date (Y-m-d format)
     * @param string $end_date End date (Y-m-d format)
     * @return bool True if available, false if booked
     */
    public function check_availability($city, $banner_type, $banner_position, $start_date, $end_date) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_banners';
        
        // Convert dates to ensure proper format
        $start_date = date('Y-m-d', strtotime($start_date));
        $end_date = date('Y-m-d', strtotime($end_date));
        
        // Check for overlapping bookings
        // A booking conflicts if:
        // - booking_start_date <= end_date AND booking_end_date >= start_date
        $query = $wpdb->prepare(
            "SELECT COUNT(*) FROM $table 
            WHERE city = %s 
            AND banner_type = %s 
            AND banner_position = %s 
            AND status = 'active'
            AND booking_start_date IS NOT NULL 
            AND booking_end_date IS NOT NULL
            AND booking_start_date <= %s 
            AND booking_end_date >= %s",
            $city,
            $banner_type,
            $banner_position,
            $end_date,
            $start_date
        );
        
        $conflicts = $wpdb->get_var($query);
        
        return intval($conflicts) === 0;
    }
    
    /**
     * Get list of booked months for a city/banner slot
     *
     * @param string $city City name
     * @param string $banner_type Banner type (top or right)
     * @param string $banner_position Banner position (for right banners: 1, 2, or 3)
     * @return array Array of booked month strings (Y-m format)
     */
    public function get_booked_months($city, $banner_type, $banner_position) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_banners';
        
        $bookings = $wpdb->get_results($wpdb->prepare(
            "SELECT booking_start_date, booking_end_date 
            FROM $table 
            WHERE city = %s 
            AND banner_type = %s 
            AND banner_position = %s 
            AND status = 'active'
            AND booking_start_date IS NOT NULL 
            AND booking_end_date IS NOT NULL
            AND booking_end_date >= CURDATE()",
            $city,
            $banner_type,
            $banner_position
        ));
        
        $booked_months = array();
        
        foreach ($bookings as $booking) {
            $start = new DateTime($booking->booking_start_date);
            $end = new DateTime($booking->booking_end_date);
            
            // Get all months between start and end
            $current = clone $start;
            $current->modify('first day of this month');
            
            while ($current <= $end) {
                $booked_months[] = $current->format('Y-m');
                $current->modify('+1 month');
            }
        }
        
        // Remove duplicates
        $booked_months = array_unique($booked_months);
        sort($booked_months);
        
        return $booked_months;
    }
    
    /**
     * Get available months for a city/banner slot
     *
     * @param string $city City name
     * @param string $banner_type Banner type (top or right)
     * @param string $banner_position Banner position (for right banners: 1, 2, or 3)
     * @param int $months_ahead How many months ahead to check (default 12)
     * @return array Array of available month strings (Y-m format)
     */
    public function get_available_months($city, $banner_type, $banner_position, $months_ahead = 12) {
        $booked_months = $this->get_booked_months($city, $banner_type, $banner_position);
        
        $available_months = array();
        $start = new DateTime();
        $start->modify('first day of this month');
        
        for ($i = 0; $i < $months_ahead; $i++) {
            $month_key = $start->format('Y-m');
            if (!in_array($month_key, $booked_months)) {
                $available_months[] = $month_key;
            }
            $start->modify('+1 month');
        }
        
        return $available_months;
    }
    
    /**
     * Get user's banners
     *
     * @param int $subscriber_id Subscriber ID
     * @return array Array of banner objects
     */
    public function get_user_banners($subscriber_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_banners';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table 
            WHERE subscriber_id = %d 
            ORDER BY created_at DESC",
            $subscriber_id
        ));
    }
    
    /**
     * Update banner details
     *
     * @param int $banner_id Banner ID
     * @param array $data Banner data (image_url, link_url, title)
     * @return bool|int False on failure, number of rows affected on success
     */
    public function update_banner($banner_id, $data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_banners';
        
        $update_data = array();
        $format = array();
        
        if (isset($data['image_url'])) {
            $update_data['image_url'] = esc_url_raw($data['image_url']);
            $format[] = '%s';
        }
        
        if (isset($data['link_url'])) {
            $update_data['link_url'] = esc_url_raw($data['link_url']);
            $format[] = '%s';
        }
        
        if (isset($data['title'])) {
            $update_data['title'] = sanitize_text_field($data['title']);
            $format[] = '%s';
        }
        
        if (empty($update_data)) {
            return false;
        }
        
        $update_data['updated_at'] = current_time('mysql');
        $format[] = '%s';
        
        return $wpdb->update(
            $table,
            $update_data,
            array('id' => $banner_id),
            $format,
            array('%d')
        );
    }
}
