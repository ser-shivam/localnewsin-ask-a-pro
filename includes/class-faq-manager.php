<?php
/**
 * FAQ manager class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * FAQ management
 */
class AAP_FAQ_Manager {
    
    /**
     * Get FAQs for subscriber
     */
    public function get_faqs($subscriber_id, $status = 'published') {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_faqs';
        
        if ($status) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE subscriber_id = %d AND status = %s ORDER BY order_index ASC, created_at DESC",
                $subscriber_id,
                $status
            ));
        } else {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE subscriber_id = %d ORDER BY order_index ASC, created_at DESC",
                $subscriber_id
            ));
        }
    }
    
    /**
     * Get single FAQ
     */
    public function get_faq($faq_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_faqs';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE id = %d",
            $faq_id
        ));
    }
    
    /**
     * Get FAQ count for subscriber
     */
    public function get_faq_count($subscriber_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_faqs';
        
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE subscriber_id = %d",
            $subscriber_id
        ));
    }
    
    /**
     * Check if subscriber can create FAQ
     */
    public function can_create_faq($subscriber_id) {
        // Check if user has valid subscription (active or cancelled but not expired)
        $subscription_manager = new AAP_Subscription_Manager();
        $subscription = $subscription_manager->get_active_subscription($subscriber_id);
        
        // If user has valid subscription, they can create unlimited FAQs
        if ($subscription_manager->is_subscription_valid($subscription)) {
            return true;
        }
        
        // Free users can create max 2 FAQs
        $faq_count = $this->get_faq_count($subscriber_id);
        return $faq_count < 2;
    }
    
    /**
     * Create FAQ
     */
    public function create_faq($subscriber_id, $question, $answer = '', $order_index = 0) {
        // Check if user can create FAQ
        if (!$this->can_create_faq($subscriber_id)) {
            return new WP_Error('faq_limit_reached', __('You have reached the maximum number of FAQs for free accounts. Please upgrade to a subscription plan to create more FAQs.', 'localnewsin-ask-a-pro'));
        }
        
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_faqs';
        
        $result = $wpdb->insert(
            $table,
            array(
                'subscriber_id' => $subscriber_id,
                'question' => $question,
                'answer' => $answer,
                'order_index' => $order_index,
                'status' => 'published'
            ),
            array('%d', '%s', '%s', '%d', '%s')
        );
        
        if ($result === false) {
            return new WP_Error('faq_creation_failed', __('Failed to create FAQ. Please try again.', 'localnewsin-ask-a-pro'));
        }
        
        return $wpdb->insert_id;
    }
    
    /**
     * Update FAQ
     */
    public function update_faq($faq_id, $data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_faqs';
        
        $update_data = array();
        $format = array();
        
        if (isset($data['question'])) {
            $update_data['question'] = $data['question'];
            $format[] = '%s';
        }
        
        if (isset($data['answer'])) {
            $update_data['answer'] = $data['answer'];
            $format[] = '%s';
        }
        
        if (isset($data['order_index'])) {
            $update_data['order_index'] = $data['order_index'];
            $format[] = '%d';
        }
        
        if (isset($data['status'])) {
            $update_data['status'] = $data['status'];
            $format[] = '%s';
        }
        
        if (empty($update_data)) {
            return false;
        }
        
        return $wpdb->update(
            $table,
            $update_data,
            array('id' => $faq_id),
            $format,
            array('%d')
        );
    }
    
    /**
     * Delete FAQ
     */
    public function delete_faq($faq_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_faqs';
        
        return $wpdb->delete(
            $table,
            array('id' => $faq_id),
            array('%d')
        );
    }
}
