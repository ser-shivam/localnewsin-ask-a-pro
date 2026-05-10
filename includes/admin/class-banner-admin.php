<?php
/**
 * Banner admin class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Banner admin management
 */
class AAP_Banner_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        // AJAX handlers for place management
        add_action('wp_ajax_aap_create_advertisement_place', array($this, 'ajax_create_place'));
        add_action('wp_ajax_aap_update_advertisement_place', array($this, 'ajax_update_place'));
        add_action('wp_ajax_aap_delete_advertisement_place', array($this, 'ajax_delete_place'));
        add_action('wp_ajax_aap_set_city_pricing', array($this, 'ajax_set_city_pricing'));
    }
    
    /**
     * Create advertisement place
     */
    public function create_advertisement_place($data) {
        global $wpdb;
        $database = AAP_Database::get_instance();
        $table = $database->get_table('advertisement_places');
        
        if (!$table) {
            return false;
        }
        
        $place_data = array(
            'name' => sanitize_text_field($data['name'] ?? ''),
            'position' => sanitize_text_field($data['position'] ?? ''),
            'banner_type' => sanitize_text_field($data['banner_type'] ?? ''),
            'default_price' => floatval($data['default_price'] ?? 0),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'status' => sanitize_text_field($data['status'] ?? 'active'),
            'display_order' => intval($data['display_order'] ?? 0)
        );
        
        $result = $wpdb->insert(
            $table,
            $place_data,
            array('%s', '%s', '%s', '%f', '%s', '%s', '%d')
        );
        
        if ($result) {
            $place_id = $wpdb->insert_id;
            
            // Set city-specific pricing if provided
            if (isset($data['city_pricing']) && is_array($data['city_pricing'])) {
                foreach ($data['city_pricing'] as $city => $price) {
                    if (!empty($city) && $price > 0) {
                        $this->set_city_pricing($place_id, sanitize_text_field($city), floatval($price));
                    }
                }
            }
            
            return $place_id;
        }
        
        return false;
    }
    
    /**
     * Update advertisement place
     */
    public function update_advertisement_place($place_id, $data) {
        global $wpdb;
        $database = AAP_Database::get_instance();
        $table = $database->get_table('advertisement_places');
        
        if (!$table) {
            return false;
        }
        
        $update_data = array();
        $format = array();
        
        if (isset($data['name'])) {
            $update_data['name'] = sanitize_text_field($data['name']);
            $format[] = '%s';
        }
        
        if (isset($data['position'])) {
            $update_data['position'] = sanitize_text_field($data['position']);
            $format[] = '%s';
        }
        
        if (isset($data['banner_type'])) {
            $update_data['banner_type'] = sanitize_text_field($data['banner_type']);
            $format[] = '%s';
        }
        
        if (isset($data['default_price'])) {
            $update_data['default_price'] = floatval($data['default_price']);
            $format[] = '%f';
        }
        
        if (isset($data['description'])) {
            $update_data['description'] = sanitize_textarea_field($data['description']);
            $format[] = '%s';
        }
        
        if (isset($data['status'])) {
            $update_data['status'] = sanitize_text_field($data['status']);
            $format[] = '%s';
        }
        
        if (isset($data['display_order'])) {
            $update_data['display_order'] = intval($data['display_order']);
            $format[] = '%d';
        }
        
        if (empty($update_data)) {
            return false;
        }
        
        $result = $wpdb->update(
            $table,
            $update_data,
            array('id' => $place_id),
            $format,
            array('%d')
        );
        
        // Update city pricing if provided
        if (isset($data['city_pricing']) && is_array($data['city_pricing'])) {
            foreach ($data['city_pricing'] as $city => $price) {
                if (!empty($city)) {
                    if ($price > 0) {
                        $this->set_city_pricing($place_id, sanitize_text_field($city), floatval($price));
                    } else {
                        $this->delete_city_pricing($place_id, sanitize_text_field($city));
                    }
                }
            }
        }
        
        return $result !== false;
    }
    
    /**
     * Delete advertisement place
     */
    public function delete_advertisement_place($place_id) {
        global $wpdb;
        $database = AAP_Database::get_instance();
        $table = $database->get_table('advertisement_places');
        $pricing_table = $database->get_table('ad_place_pricing');
        
        if (!$table) {
            return false;
        }
        
        // Delete city pricing first
        if ($pricing_table) {
            $wpdb->delete(
                $pricing_table,
                array('place_id' => $place_id),
                array('%d')
            );
        }
        
        // Delete the place
        return $wpdb->delete(
            $table,
            array('id' => $place_id),
            array('%d')
        );
    }
    
    /**
     * Get all places
     */
    public function get_all_places($status = 'active') {
        global $wpdb;
        $database = AAP_Database::get_instance();
        $table = $database->get_table('advertisement_places');
        
        if (!$table) {
            return array();
        }
        
        if ($status) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE status = %s ORDER BY display_order ASC, name ASC",
                $status
            ));
        }
        
        return $wpdb->get_results("SELECT * FROM $table ORDER BY display_order ASC, name ASC");
    }
    
    /**
     * Get place by ID
     */
    public function get_place($place_id) {
        global $wpdb;
        $database = AAP_Database::get_instance();
        $table = $database->get_table('advertisement_places');
        
        if (!$table) {
            return null;
        }
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE id = %d",
            $place_id
        ));
    }
    
    /**
     * Set city pricing for a place
     */
    public function set_city_pricing($place_id, $city, $price) {
        global $wpdb;
        $database = AAP_Database::get_instance();
        $table = $database->get_table('ad_place_pricing');
        
        if (!$table) {
            return false;
        }
        
        // Check if pricing exists
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $table WHERE place_id = %d AND city = %s",
            $place_id,
            $city
        ));
        
        if ($existing) {
            // Update
            return $wpdb->update(
                $table,
                array('price' => $price),
                array('place_id' => $place_id, 'city' => $city),
                array('%f'),
                array('%d', '%s')
            );
        } else {
            // Insert
            return $wpdb->insert(
                $table,
                array(
                    'place_id' => $place_id,
                    'city' => $city,
                    'price' => $price
                ),
                array('%d', '%s', '%f')
            );
        }
    }
    
    /**
     * Delete city pricing
     */
    public function delete_city_pricing($place_id, $city) {
        global $wpdb;
        $database = AAP_Database::get_instance();
        $table = $database->get_table('ad_place_pricing');
        
        if (!$table) {
            return false;
        }
        
        return $wpdb->delete(
            $table,
            array('place_id' => $place_id, 'city' => $city),
            array('%d', '%s')
        );
    }
    
    /**
     * Get place price (city-specific or default)
     */
    public function get_place_price($place_id, $city = null) {
        global $wpdb;
        $database = AAP_Database::get_instance();
        $places_table = $database->get_table('advertisement_places');
        $pricing_table = $database->get_table('ad_place_pricing');
        
        if (!$places_table) {
            return 0;
        }
        
        // If city is provided, check for city-specific pricing
        if ($city && $pricing_table) {
            $city_price = $wpdb->get_var($wpdb->prepare(
                "SELECT price FROM $pricing_table WHERE place_id = %d AND city = %s",
                $place_id,
                $city
            ));
            
            if ($city_price !== null) {
                return floatval($city_price);
            }
        }
        
        // Return default price
        $default_price = $wpdb->get_var($wpdb->prepare(
            "SELECT default_price FROM $places_table WHERE id = %d",
            $place_id
        ));
        
        return $default_price ? floatval($default_price) : 0;
    }
    
    /**
     * Get city pricing for a place
     */
    public function get_city_pricing($place_id) {
        global $wpdb;
        $database = AAP_Database::get_instance();
        $table = $database->get_table('ad_place_pricing');
        
        if (!$table) {
            return array();
        }
        
        $pricing = $wpdb->get_results($wpdb->prepare(
            "SELECT city, price FROM $table WHERE place_id = %d ORDER BY city ASC",
            $place_id
        ));
        
        $result = array();
        foreach ($pricing as $row) {
            $result[$row->city] = floatval($row->price);
        }
        
        return $result;
    }
    
    /**
     * AJAX: Create place
     */
    public function ajax_create_place() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'localnewsin-ask-a-pro')));
        }
        
        check_ajax_referer('aap_admin_nonce', 'nonce');
        
        $data = array(
            'name' => sanitize_text_field($_POST['name'] ?? ''),
            'position' => sanitize_text_field($_POST['position'] ?? ''),
            'banner_type' => sanitize_text_field($_POST['banner_type'] ?? ''),
            'default_price' => floatval($_POST['default_price'] ?? 0),
            'description' => sanitize_textarea_field($_POST['description'] ?? ''),
            'status' => sanitize_text_field($_POST['status'] ?? 'active'),
            'display_order' => intval($_POST['display_order'] ?? 0),
            'city_pricing' => isset($_POST['city_pricing']) && is_array($_POST['city_pricing']) ? $_POST['city_pricing'] : array()
        );
        
        if (empty($data['name']) || empty($data['banner_type']) || $data['default_price'] <= 0) {
            wp_send_json_error(array('message' => __('Name, banner type, and default price are required.', 'localnewsin-ask-a-pro')));
        }
        
        $place_id = $this->create_advertisement_place($data);
        
        if ($place_id) {
            wp_send_json_success(array(
                'message' => __('Advertisement place created successfully.', 'localnewsin-ask-a-pro'),
                'place_id' => $place_id
            ));
        } else {
            wp_send_json_error(array('message' => __('Failed to create advertisement place.', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX: Update place
     */
    public function ajax_update_place() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'localnewsin-ask-a-pro')));
        }
        
        check_ajax_referer('aap_admin_nonce', 'nonce');
        
        $place_id = intval($_POST['place_id'] ?? 0);
        
        if (!$place_id) {
            wp_send_json_error(array('message' => __('Invalid place ID.', 'localnewsin-ask-a-pro')));
        }
        
        $data = array();
        
        if (isset($_POST['name'])) {
            $data['name'] = sanitize_text_field($_POST['name']);
        }
        if (isset($_POST['position'])) {
            $data['position'] = sanitize_text_field($_POST['position']);
        }
        if (isset($_POST['banner_type'])) {
            $data['banner_type'] = sanitize_text_field($_POST['banner_type']);
        }
        if (isset($_POST['default_price'])) {
            $data['default_price'] = floatval($_POST['default_price']);
        }
        if (isset($_POST['description'])) {
            $data['description'] = sanitize_textarea_field($_POST['description']);
        }
        if (isset($_POST['status'])) {
            $data['status'] = sanitize_text_field($_POST['status']);
        }
        if (isset($_POST['display_order'])) {
            $data['display_order'] = intval($_POST['display_order']);
        }
        if (isset($_POST['city_pricing']) && is_array($_POST['city_pricing'])) {
            $data['city_pricing'] = $_POST['city_pricing'];
        }
        
        $result = $this->update_advertisement_place($place_id, $data);
        
        if ($result) {
            wp_send_json_success(array('message' => __('Advertisement place updated successfully.', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to update advertisement place.', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX: Delete place
     */
    public function ajax_delete_place() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'localnewsin-ask-a-pro')));
        }
        
        check_ajax_referer('aap_admin_nonce', 'nonce');
        
        $place_id = intval($_POST['place_id'] ?? 0);
        
        if (!$place_id) {
            wp_send_json_error(array('message' => __('Invalid place ID.', 'localnewsin-ask-a-pro')));
        }
        
        $result = $this->delete_advertisement_place($place_id);
        
        if ($result) {
            wp_send_json_success(array('message' => __('Advertisement place deleted successfully.', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to delete advertisement place.', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX: Set city pricing
     */
    public function ajax_set_city_pricing() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'localnewsin-ask-a-pro')));
        }
        
        check_ajax_referer('aap_admin_nonce', 'nonce');
        
        $place_id = intval($_POST['place_id'] ?? 0);
        $city = sanitize_text_field($_POST['city'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        
        if (!$place_id || empty($city) || $price <= 0) {
            wp_send_json_error(array('message' => __('Place ID, city, and price are required.', 'localnewsin-ask-a-pro')));
        }
        
        $result = $this->set_city_pricing($place_id, $city, $price);
        
        if ($result) {
            wp_send_json_success(array('message' => __('City pricing updated successfully.', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to update city pricing.', 'localnewsin-ask-a-pro')));
        }
    }
}
