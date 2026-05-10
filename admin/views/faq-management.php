<?php
/**
 * FAQ management view
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap">
    <h1><?php _e('My FAQs', 'localnewsin-ask-a-pro'); ?></h1>
    
    <div id="aap-faq-list">
        <?php if (empty($faqs)): ?>
            <p><?php _e('No FAQs yet. Add your first FAQ below.', 'localnewsin-ask-a-pro'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Question', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Answer', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Order', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Actions', 'localnewsin-ask-a-pro'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($faqs as $faq): ?>
                        <tr>
                            <td><?php echo esc_html($faq->question); ?></td>
                            <td><?php echo wp_trim_words(wp_strip_all_tags($faq->answer), 20); ?></td>
                            <td><?php echo $faq->order_index; ?></td>
                            <td>
                                <button class="button aap-edit-faq" data-faq-id="<?php echo $faq->id; ?>"><?php _e('Edit', 'localnewsin-ask-a-pro'); ?></button>
                                <button class="button aap-delete-faq" data-faq-id="<?php echo $faq->id; ?>"><?php _e('Delete', 'localnewsin-ask-a-pro'); ?></button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    
    <h2><?php _e('Add New FAQ', 'localnewsin-ask-a-pro'); ?></h2>
    <form id="aap-faq-form">
        <input type="hidden" id="aap-faq-id" value="0">
        <input type="hidden" name="action" value="aap_save_faq">
        <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_admin_nonce'); ?>">
        
        <table class="form-table">
            <tr>
                <th><label for="aap-faq-question"><?php _e('Question', 'localnewsin-ask-a-pro'); ?> *</label></th>
                <td><textarea id="aap-faq-question" name="question" rows="3" class="large-text" required></textarea></td>
            </tr>
            <tr>
                <th><label for="aap-faq-answer"><?php _e('Answer', 'localnewsin-ask-a-pro'); ?></label></th>
                <td><?php wp_editor('', 'aap-faq-answer', array('textarea_name' => 'answer', 'textarea_rows' => 10)); ?></td>
            </tr>
            <tr>
                <th><label for="aap-faq-order"><?php _e('Order', 'localnewsin-ask-a-pro'); ?></label></th>
                <td><input type="number" id="aap-faq-order" name="order_index" value="0" min="0"></td>
            </tr>
        </table>
        
        <p class="submit">
            <button type="submit" class="button button-primary"><?php _e('Save FAQ', 'localnewsin-ask-a-pro'); ?></button>
        </p>
    </form>
</div>
