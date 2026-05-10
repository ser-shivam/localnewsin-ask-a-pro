<?php
/**
 * Business information handler class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Business information processing
 */
class AAP_Business_Info_Handler {
    
    /**
     * Save business information
     */
    public function save_business_info($subscriber_id, $data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_business_info';
        
        // Check if record exists
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $table WHERE subscriber_id = %d",
            $subscriber_id
        ));
        
        $business_data = array(
            'business_name' => sanitize_text_field($data['business_name'] ?? ''),
            'business_address' => sanitize_textarea_field($data['business_address'] ?? ''),
            'business_city' => sanitize_text_field($data['business_city'] ?? ''),
            'business_state' => sanitize_text_field($data['business_state'] ?? ''),
            'business_zip' => sanitize_text_field($data['business_zip'] ?? ''),
            'business_phone' => sanitize_text_field($data['business_phone'] ?? ''),
            'website_url' => esc_url_raw($data['website_url'] ?? ''),
            'gmb_url' => esc_url_raw($data['gmb_url'] ?? '')
        );
        
        // Process keywords
        if (isset($data['keywords']) && is_array($data['keywords'])) {
            $keywords = array_filter(array_map('sanitize_text_field', $data['keywords']));
            $business_data['keywords'] = json_encode($keywords);
        }
        
        // Geocode address if available
        if (!empty($business_data['business_address'])) {
            $coordinates = $this->geocode_address(
                $business_data['business_address'],
                $business_data['business_city'],
                $business_data['business_state']
            );
            
            if ($coordinates) {
                $business_data['latitude'] = $coordinates['lat'];
                $business_data['longitude'] = $coordinates['lng'];
            }
        }
        
        if ($existing) {
            // Update existing
            return $wpdb->update(
                $table,
                $business_data,
                array('subscriber_id' => $subscriber_id),
                array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f'),
                array('%d')
            );
        } else {
            // Insert new
            $business_data['subscriber_id'] = $subscriber_id;
            return $wpdb->insert(
                $table,
                $business_data,
                array('%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f')
            );
        }
    }
    
    /**
     * Get business information
     */
    public function get_business_info($subscriber_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_business_info';
        
        $info = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE subscriber_id = %d",
            $subscriber_id
        ));
        
        if ($info && !empty($info->keywords)) {
            $info->keywords = json_decode($info->keywords, true);
        }
        
        return $info;
    }
    
    /**
     * Geocode address
     */
    private function geocode_address($address, $city = '', $state = '') {
        $full_address = trim($address);
        if (!empty($city)) {
            $full_address .= ', ' . $city;
        }
        if (!empty($state)) {
            $full_address .= ', ' . $state;
        }
        
        // Use Google Places API if available
        $api_key = get_option('lve_google_places_api_key', '');
        if (empty($api_key)) {
            $api_key = get_option('aap_google_places_api_key', '');
        }
        
        if (empty($api_key)) {
            return false;
        }
        
        $url = 'https://maps.googleapis.com/maps/api/geocode/json?' . http_build_query(array(
            'address' => $full_address,
            'key' => $api_key
        ));
        
        $response = wp_remote_get($url);
        
        if (is_wp_error($response)) {
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if ($data && $data['status'] === 'OK' && !empty($data['results'])) {
            $location = $data['results'][0]['geometry']['location'];
            return array(
                'lat' => $location['lat'],
                'lng' => $location['lng']
            );
        }
        
        return false;
    }
}
