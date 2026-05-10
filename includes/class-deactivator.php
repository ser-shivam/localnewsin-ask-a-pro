<?php
/**
 * Plugin deactivator class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin deactivator
 */
class AAP_Deactivator {
    
    /**
     * Deactivate plugin
     */
    public static function deactivate() {
        // Clear scheduled events
        wp_clear_scheduled_hook('aap_process_subscriptions');
        wp_clear_scheduled_hook('aap_update_reports');
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
}
