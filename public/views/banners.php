<?php
/**
 * Banners view
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="aap-dashboard-tab">
    <h2><?php _e('My Banner Advertisements', 'localnewsin-ask-a-pro'); ?></h2>
    
    <?php if (empty($banners)): ?>
        <div class="aap-alert aap-alert-info">
            <p><?php _e('You don\'t have any banner advertisements yet.', 'localnewsin-ask-a-pro'); ?></p>
            <p><a href="?tab=rent-banner" class="aap-button aap-button-primary"><?php _e('Rent a Banner', 'localnewsin-ask-a-pro'); ?></a></p>
        </div>
    <?php else: ?>
        <div class="aap-banners-list">
            <?php foreach ($banners as $banner): ?>
                <?php
                $is_active = ($banner->status === 'active' && (!$banner->expires_at || strtotime($banner->expires_at) > time()));
                $status_class = $is_active ? 'active' : 'expired';
                $status_text = $is_active ? __('Active', 'localnewsin-ask-a-pro') : __('Expired', 'localnewsin-ask-a-pro');
                
                // Format dates
                $start_date = $banner->booking_start_date ? date_i18n(get_option('date_format'), strtotime($banner->booking_start_date)) : 'N/A';
                $end_date = $banner->booking_end_date ? date_i18n(get_option('date_format'), strtotime($banner->booking_end_date)) : 'N/A';
                
                // Banner type display
                $banner_type_display = ucfirst($banner->banner_type);
                if ($banner->banner_type === 'right' && $banner->banner_position) {
                    $banner_type_display = __('Right Side', 'localnewsin-ask-a-pro') . ' - ' . __('Spot', 'localnewsin-ask-a-pro') . ' ' . $banner->banner_position;
                }
                ?>
                <div class="aap-banner-item" data-banner-id="<?php echo $banner->id; ?>">
                    <div class="aap-banner-header">
                        <div class="aap-banner-info">
                            <h3>
                                <?php echo esc_html($banner->title ?: __('Banner Advertisement', 'localnewsin-ask-a-pro')); ?>
                                <span class="aap-status-badge <?php echo esc_attr($status_class); ?>"><?php echo esc_html($status_text); ?></span>
                            </h3>
                            <div class="aap-banner-meta">
                                <span><strong><?php _e('City:', 'localnewsin-ask-a-pro'); ?></strong> <?php echo esc_html($banner->city ?: 'N/A'); ?></span>
                                <span><strong><?php _e('Type:', 'localnewsin-ask-a-pro'); ?></strong> <?php echo esc_html($banner_type_display); ?></span>
                                <span><strong><?php _e('Period:', 'localnewsin-ask-a-pro'); ?></strong> <?php echo esc_html($start_date . ' - ' . $end_date); ?></span>
                            </div>
                        </div>
                        <div class="aap-banner-preview">
                            <?php if ($banner->image_url): ?>
                                <img src="<?php echo esc_url($banner->image_url); ?>" alt="<?php echo esc_attr($banner->title ?: 'Banner'); ?>" style="max-width: 200px; max-height: 100px; border: 1px solid #ddd; border-radius: 4px;">
                            <?php elseif ($banner->image_id): ?>
                                <?php echo wp_get_attachment_image($banner->image_id, 'medium', false, array('style' => 'max-width: 200px; max-height: 100px;')); ?>
                            <?php else: ?>
                                <div style="width: 200px; height: 100px; background: #f0f0f0; border: 1px solid #ddd; border-radius: 4px; display: flex; align-items: center; justify-content: center; color: #666;">
                                    <?php _e('No Image', 'localnewsin-ask-a-pro'); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="aap-banner-edit-form" style="display: none; margin-top: 20px; padding: 20px; background: #f9f9f9; border-radius: 6px;">
                        <h4><?php _e('Edit Banner', 'localnewsin-ask-a-pro'); ?></h4>
                        <form class="aap-banner-edit-form-inner" data-banner-id="<?php echo $banner->id; ?>">
                            <input type="hidden" name="action" value="aap_dashboard_action">
                            <input type="hidden" name="dashboard_action" value="update_banner">
                            <input type="hidden" name="banner_id" value="<?php echo $banner->id; ?>">
                            <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_dashboard_nonce'); ?>">
                            
                            <div class="aap-form-group">
                                <label><?php _e('Banner Title', 'localnewsin-ask-a-pro'); ?></label>
                                <input type="text" name="title" value="<?php echo esc_attr($banner->title ?? ''); ?>" class="aap-form-control">
                            </div>
                            
                            <div class="aap-form-group">
                                <label><?php _e('Banner Image URL', 'localnewsin-ask-a-pro'); ?></label>
                                <input type="url" name="image_url" value="<?php echo esc_url($banner->image_url ?? ''); ?>" class="aap-form-control" placeholder="https://example.com/banner.jpg">
                                <p class="description"><?php _e('Enter the full URL of your banner image. This field is optional and can be added later.', 'localnewsin-ask-a-pro'); ?></p>
                            </div>
                            
                            <div class="aap-form-group">
                                <label><?php _e('Link URL', 'localnewsin-ask-a-pro'); ?></label>
                                <input type="url" name="link_url" value="<?php echo esc_url($banner->link_url ?? ''); ?>" class="aap-form-control">
                            </div>
                            
                            <div class="aap-form-actions">
                                <button type="submit" class="aap-button aap-button-primary">
                                    <?php _e('Save Changes', 'localnewsin-ask-a-pro'); ?>
                                </button>
                                <button type="button" class="aap-button aap-button-secondary aap-cancel-edit">
                                    <?php _e('Cancel', 'localnewsin-ask-a-pro'); ?>
                                </button>
                            </div>
                        </form>
                    </div>
                    
                    <div class="aap-banner-actions">
                        <button type="button" class="aap-button aap-button-secondary aap-edit-banner" data-banner-id="<?php echo $banner->id; ?>">
                            <span class="dashicons dashicons-edit"></span>
                            <?php _e('Edit', 'localnewsin-ask-a-pro'); ?>
                        </button>
                        <?php if (!$is_active): ?>
                            <a href="?tab=rent-banner" class="aap-button aap-button-primary">
                                <?php _e('Renew Banner', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<style>
.aap-banner-item {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
}

.aap-banner-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    margin-bottom: 15px;
}

.aap-banner-info h3 {
    margin: 0 0 10px 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.aap-banner-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    color: #666;
    font-size: 14px;
}

.aap-banner-meta span {
    display: flex;
    gap: 5px;
}

.aap-banner-actions {
    margin-top: 15px;
    padding-top: 15px;
    border-top: 1px solid #eee;
    display: flex;
    gap: 10px;
}

@media (max-width: 768px) {
    .aap-banner-header {
        flex-direction: column;
    }
    
    .aap-banner-meta {
        flex-direction: column;
        gap: 8px;
    }
}
</style>
