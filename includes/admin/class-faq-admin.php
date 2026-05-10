<?php
/**
 * FAQ admin class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * FAQ admin management
 */
class AAP_FAQ_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        // Removed subscriber menu - FAQs are now in frontend dashboard
        // Admin can manage all FAQs through the main admin panel if needed
    }
    
    /**
     * Render FAQ page
     */
    public function render_faq_page() {
        $current_user_id = get_current_user_id();
        
        if (!$current_user_id) {
            echo '<div class="wrap"><p>' . __('You must be logged in to access this page.', 'localnewsin-ask-a-pro') . '</p></div>';
            return;
        }
        
        // Get or create subscriber record
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($current_user_id);
        
        if (!$subscriber) {
            echo '<div class="wrap"><p>' . __('Unable to create subscriber record. Please contact support.', 'localnewsin-ask-a-pro') . '</p></div>';
            return;
        }
        
        // Check if FAQ is enabled
        $subscription_manager = new AAP_Subscription_Manager();
        $subscription = $subscription_manager->get_active_subscription($subscriber->id);
        
        if (!$subscription) {
            echo '<div class="wrap"><p>' . __('You do not have an active subscription.', 'localnewsin-ask-a-pro') . '</p></div>';
            return;
        }
        
        $faq_manager = new AAP_FAQ_Manager();
        $faqs = $faq_manager->get_faqs($subscriber->id);
        
        include AAP_PLUGIN_DIR . 'admin/views/faq-management.php';
    }
    
    /**
     * AJAX: Save FAQ
     */
    public function ajax_save_faq() {
        check_ajax_referer('aap_admin_nonce', 'nonce');
        
        $current_user_id = get_current_user_id();
        
        if (!$current_user_id) {
            wp_send_json_error(array('message' => __('You must be logged in.', 'localnewsin-ask-a-pro')));
        }
        
        // Get or create subscriber record
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($current_user_id);
        
        if (!$subscriber) {
            wp_send_json_error(array('message' => __('Unable to access subscriber record.', 'localnewsin-ask-a-pro')));
        }
        
        $faq_id = intval($_POST['faq_id'] ?? 0);
        $question = sanitize_textarea_field($_POST['question'] ?? '');
        $answer = wp_kses_post($_POST['answer'] ?? '');
        $order_index = intval($_POST['order_index'] ?? 0);
        
        if (empty($question)) {
            wp_send_json_error(array('message' => __('Question is required', 'localnewsin-ask-a-pro')));
        }
        
        $faq_manager = new AAP_FAQ_Manager();
        
        if ($faq_id > 0) {
            // Update
            $result = $faq_manager->update_faq($faq_id, array(
                'question' => $question,
                'answer' => $answer,
                'order_index' => $order_index
            ));
        } else {
            // Create
            $result = $faq_manager->create_faq($subscriber->id, $question, $answer, $order_index);
        }
        
        if ($result) {
            wp_send_json_success(array('message' => __('FAQ saved successfully', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to save FAQ', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX: Delete FAQ
     */
    public function ajax_delete_faq() {
        check_ajax_referer('aap_admin_nonce', 'nonce');
        
        $current_user_id = get_current_user_id();
        
        if (!$current_user_id) {
            wp_send_json_error(array('message' => __('You must be logged in.', 'localnewsin-ask-a-pro')));
        }
        
        // Get or create subscriber record
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($current_user_id);
        
        if (!$subscriber) {
            wp_send_json_error(array('message' => __('Unable to access subscriber record.', 'localnewsin-ask-a-pro')));
        }
        
        $faq_id = intval($_POST['faq_id'] ?? 0);
        
        if (!$faq_id) {
            wp_send_json_error(array('message' => __('Invalid FAQ ID', 'localnewsin-ask-a-pro')));
        }
        
        // Verify FAQ belongs to subscriber
        $faq_manager = new AAP_FAQ_Manager();
        $faq = $faq_manager->get_faq($faq_id);
        
        if (!$faq || $faq->subscriber_id != $subscriber->id) {
            wp_send_json_error(array('message' => __('Unauthorized', 'localnewsin-ask-a-pro')));
        }
        
        $result = $faq_manager->delete_faq($faq_id);
        
        if ($result) {
            wp_send_json_success(array('message' => __('FAQ deleted successfully', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to delete FAQ', 'localnewsin-ask-a-pro')));
        }
    }
}
