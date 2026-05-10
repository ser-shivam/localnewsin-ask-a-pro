<?php
/**
 * Business information view
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

$keywords = !empty($business_info->keywords) ? (is_array($business_info->keywords) ? $business_info->keywords : json_decode($business_info->keywords, true)) : array();
?>
<div class="wrap">
    <h1><?php _e('Business Information', 'localnewsin-ask-a-pro'); ?></h1>
    
    <form id="aap-business-info-form">
        <input type="hidden" name="action" value="aap_save_business_info">
        <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_admin_nonce'); ?>">
        
        <table class="form-table">
            <tr>
                <th><label for="business_name"><?php _e('Business Name', 'localnewsin-ask-a-pro'); ?> *</label></th>
                <td><input type="text" id="business_name" name="business_name" value="<?php echo esc_attr($business_info->business_name ?? ''); ?>" class="regular-text" required></td>
            </tr>
            <tr>
                <th><label for="business_address"><?php _e('Business Address', 'localnewsin-ask-a-pro'); ?></label></th>
                <td><textarea id="business_address" name="business_address" rows="3" class="large-text"><?php echo esc_textarea($business_info->business_address ?? ''); ?></textarea></td>
            </tr>
            <tr>
                <th><label for="business_city"><?php _e('City', 'localnewsin-ask-a-pro'); ?></label></th>
                <td><input type="text" id="business_city" name="business_city" value="<?php echo esc_attr($business_info->business_city ?? ''); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th><label for="business_state"><?php _e('State', 'localnewsin-ask-a-pro'); ?></label></th>
                <td><input type="text" id="business_state" name="business_state" value="<?php echo esc_attr($business_info->business_state ?? ''); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th><label for="business_zip"><?php _e('ZIP Code', 'localnewsin-ask-a-pro'); ?></label></th>
                <td><input type="text" id="business_zip" name="business_zip" value="<?php echo esc_attr($business_info->business_zip ?? ''); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th><label for="business_phone"><?php _e('Phone', 'localnewsin-ask-a-pro'); ?></label></th>
                <td><input type="tel" id="business_phone" name="business_phone" value="<?php echo esc_attr($business_info->business_phone ?? ''); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th><label for="website_url"><?php _e('Website URL', 'localnewsin-ask-a-pro'); ?></label></th>
                <td><input type="url" id="website_url" name="website_url" value="<?php echo esc_url($business_info->website_url ?? ''); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th><label for="gmb_url"><?php _e('Google My Business URL', 'localnewsin-ask-a-pro'); ?></label></th>
                <td><input type="url" id="gmb_url" name="gmb_url" value="<?php echo esc_url($business_info->gmb_url ?? ''); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th><label><?php _e('Keywords (up to 20)', 'localnewsin-ask-a-pro'); ?></label></th>
                <td>
                    <div id="aap-keywords-list">
                        <?php for ($i = 0; $i < 20; $i++): ?>
                            <div style="margin-bottom: 5px;">
                                <input type="text" name="keywords[]" value="<?php echo esc_attr($keywords[$i] ?? ''); ?>" class="regular-text" placeholder="<?php printf(__('Keyword %d', 'localnewsin-ask-a-pro'), $i + 1); ?>">
                            </div>
                        <?php endfor; ?>
                    </div>
                </td>
            </tr>
        </table>
        
        <p class="submit">
            <button type="submit" class="button button-primary"><?php _e('Save Business Information', 'localnewsin-ask-a-pro'); ?></button>
        </p>
    </form>
</div>

<script>
jQuery(document).ready(function($) {
    $('#aap-business-info-form').on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var formData = form.serialize();
        
        $.ajax({
            url: aapAdmin.ajaxUrl,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    alert(response.data.message);
                } else {
                    alert(response.data.message || 'An error occurred.');
                }
            }
        });
    });
});
</script>
