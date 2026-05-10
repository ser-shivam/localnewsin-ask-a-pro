<?php
/**
 * FAQs view for frontend dashboard
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="aap-dashboard-tab">
    <h2><?php _e('My FAQs', 'localnewsin-ask-a-pro'); ?></h2>
    
    <div id="aap-faq-list" class="aap-faq-list">
        <?php if (empty($faqs)): ?>
            <div class="aap-empty-state">
                <p><?php _e('You haven\'t created any FAQs yet.', 'localnewsin-ask-a-pro'); ?></p>
            </div>
        <?php else: ?>
            <div class="aap-faq-items">
                <?php foreach ($faqs as $faq): ?>
                    <div class="aap-faq-item" data-faq-id="<?php echo $faq->id; ?>">
                        <div class="aap-faq-header">
                            <h3><?php echo esc_html($faq->question); ?></h3>
                            <div class="aap-faq-actions">
                                <button class="aap-button aap-button-small aap-edit-faq" data-faq-id="<?php echo $faq->id; ?>"><?php _e('Edit', 'localnewsin-ask-a-pro'); ?></button>
                                <button class="aap-button aap-button-small aap-button-danger aap-delete-faq" data-faq-id="<?php echo $faq->id; ?>"><?php _e('Delete', 'localnewsin-ask-a-pro'); ?></button>
                            </div>
                        </div>
                        <div class="aap-faq-content">
                            <?php echo wp_kses_post($faq->answer); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <div class="aap-faq-form-container">
        <h3><?php _e('Add New FAQ', 'localnewsin-ask-a-pro'); ?></h3>
        <form id="aap-faq-form" class="aap-form">
            <input type="hidden" id="aap-faq-id" name="faq_id" value="0">
            <input type="hidden" name="action" value="aap_dashboard_action">
            <input type="hidden" name="dashboard_action" value="save_faq">
            <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_dashboard_nonce'); ?>">
            
            <div class="aap-form-group">
                <label for="aap-faq-question"><?php _e('Question', 'localnewsin-ask-a-pro'); ?> *</label>
                <textarea id="aap-faq-question" name="question" rows="3" class="aap-form-control" required></textarea>
            </div>
            
            <div class="aap-form-group">
                <label for="aap-faq-answer"><?php _e('Answer', 'localnewsin-ask-a-pro'); ?></label>
                <?php 
                wp_editor('', 'aap-faq-answer', array(
                    'textarea_name' => 'answer',
                    'textarea_rows' => 10,
                    'media_buttons' => false,
                    'teeny' => true
                )); 
                ?>
            </div>
            
            <div class="aap-form-group">
                <label for="aap-faq-order"><?php _e('Order', 'localnewsin-ask-a-pro'); ?></label>
                <input type="number" id="aap-faq-order" name="order_index" value="0" min="0" class="aap-form-control">
            </div>
            
            <div class="aap-form-actions">
                <button type="submit" class="aap-button aap-button-primary"><?php _e('Save FAQ', 'localnewsin-ask-a-pro'); ?></button>
                <button type="button" class="aap-button aap-button-secondary" id="aap-faq-cancel"><?php _e('Cancel', 'localnewsin-ask-a-pro'); ?></button>
            </div>
        </form>
    </div>
</div>
