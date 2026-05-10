<?php
/**
 * Automation plugin integration class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Integration with AI Blog Posting plugin
 */
class AAP_Automation_Integration {
    
    /**
     * Configure automation for subscriber
     */
    public function configure_for_subscriber($subscriber_id) {
        // Check if Automation plugin is active
        if (!class_exists('AI_Blog_Posting_Database')) {
            return false;
        }
        
        // Enable automation for this subscriber
        update_user_meta($subscriber_id, 'aap_automation_enabled', true);
        
        // Get default AI settings
        $settings = get_option('ai_blog_posting_settings', array());
        $api_keys = get_option('ai_blog_posting_api_keys', array());
        
        // Store subscriber-specific settings (optional - can use global for now)
        update_user_meta($subscriber_id, 'aap_ai_settings', $settings);
        update_user_meta($subscriber_id, 'aap_ai_api_keys', $api_keys);
        
        return true;
    }
    
    /**
     * Add blog post to queue for subscriber
     */
    public function add_to_queue($subscriber_id, $title, $settings = array()) {
        // Check if Automation plugin is active
        if (!class_exists('AI_Blog_Posting_Database')) {
            return false;
        }
        
        $database = new AI_Blog_Posting_Database();
        
        $default_settings = array(
            'ai_provider' => 'openai',
            'ai_model' => 'gpt-4',
            'status' => 'pending'
        );
        
        $queue_data = wp_parse_args($settings, $default_settings);
        $queue_data['title'] = $title;
        
        // Add metadata to track subscriber
        if (!isset($queue_data['generation_settings'])) {
            $queue_data['generation_settings'] = array();
        }
        
        if (!is_array($queue_data['generation_settings'])) {
            $queue_data['generation_settings'] = json_decode($queue_data['generation_settings'], true) ?: array();
        }
        
        $queue_data['generation_settings']['subscriber_id'] = $subscriber_id;
        $queue_data['generation_settings'] = json_encode($queue_data['generation_settings']);
        
        return $database->add_to_queue($queue_data);
    }
    
    /**
     * Get queue items for subscriber
     */
    public function get_subscriber_queue($subscriber_id) {
        // Check if Automation plugin is active
        if (!class_exists('AI_Blog_Posting_Database')) {
            return array();
        }
        
        global $wpdb;
        $queue_table = $wpdb->prefix . 'ai_blog_queue';
        
        // Get all queue items and filter by subscriber_id in generation_settings
        $items = $wpdb->get_results("SELECT * FROM $queue_table ORDER BY created_at DESC");
        
        $subscriber_items = array();
        foreach ($items as $item) {
            $settings = json_decode($item->generation_settings, true);
            if (isset($settings['subscriber_id']) && $settings['subscriber_id'] == $subscriber_id) {
                $subscriber_items[] = $item;
            }
        }
        
        return $subscriber_items;
    }
}
