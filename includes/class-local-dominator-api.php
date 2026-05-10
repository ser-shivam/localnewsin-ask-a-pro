<?php
/**
 * Local Dominator API client class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Local Dominator API integration
 */
class AAP_Local_Dominator_API {
    
    /**
     * API key
     */
    private $api_key;
    
    /**
     * API URL
     */
    private $api_url;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->api_key = get_option('aap_local_dominator_api_key', '');
        $this->api_url = get_option('aap_local_dominator_api_url', 'https://app.localdominator.co/api');
    }
    
    /**
     * Pull report for keywords
     */
    public function pull_keyword_report($subscriber_id, $keywords) {
        if (empty($this->api_key) || empty($keywords)) {
            return false;
        }
        
        // Get business info for location
        $business_handler = new AAP_Business_Info_Handler();
        $business_info = $business_handler->get_business_info($subscriber_id);
        
        if (!$business_info || empty($business_info->latitude) || empty($business_info->longitude)) {
            return false;
        }
        
        $reports = array();
        
        foreach ($keywords as $keyword) {
            $report = $this->get_keyword_report($keyword, $business_info);
            
            if ($report) {
                // Save to database
                $this->save_report($subscriber_id, $keyword, $report);
                $reports[$keyword] = $report;
            }
        }
        
        return $reports;
    }
    
    /**
     * Get keyword report from API
     */
    private function get_keyword_report($keyword, $business_info) {
        // Build API request
        $endpoint = rtrim($this->api_url, '/') . '/reports/keyword';
        
        $request_data = array(
            'keyword' => $keyword,
            'latitude' => $business_info->latitude,
            'longitude' => $business_info->longitude,
            'radius' => 20 // 20 mile radius
        );
        
        $response = wp_remote_post($endpoint, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($request_data),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            error_log('AAP Local Dominator API Error: ' . $response->get_error_message());
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if ($data && isset($data['success']) && $data['success']) {
            return $data['data'] ?? $data;
        }
        
        return false;
    }
    
    /**
     * Save report to database
     */
    private function save_report($subscriber_id, $keyword, $report_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_reports';
        
        // Check if report exists for today
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $table WHERE subscriber_id = %d AND keyword = %s AND report_date = %s",
            $subscriber_id,
            $keyword,
            current_time('Y-m-d')
        ));
        
        $report_record = array(
            'subscriber_id' => $subscriber_id,
            'keyword' => $keyword,
            'report_data' => json_encode($report_data),
            'report_date' => current_time('Y-m-d')
        );
        
        if ($existing) {
            // Update existing
            return $wpdb->update(
                $table,
                $report_record,
                array('id' => $existing->id),
                array('%d', '%s', '%s', '%s'),
                array('%d')
            );
        } else {
            // Insert new
            return $wpdb->insert(
                $table,
                $report_record,
                array('%d', '%s', '%s', '%s')
            );
        }
    }
    
    /**
     * Get cached reports
     */
    public function get_cached_reports($subscriber_id, $keyword = null) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_reports';
        
        if ($keyword) {
            $reports = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE subscriber_id = %d AND keyword = %s ORDER BY report_date DESC, keyword ASC",
                $subscriber_id,
                $keyword
            ));
        } else {
            $reports = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE subscriber_id = %d ORDER BY report_date DESC, keyword ASC",
                $subscriber_id
            ));
        }
        
        foreach ($reports as $report) {
            if (!empty($report->report_data)) {
                $report->report_data = json_decode($report->report_data, true);
            }
        }
        
        return $reports;
    }
}
