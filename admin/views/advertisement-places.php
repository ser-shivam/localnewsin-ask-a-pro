<?php
/**
 * Advertisement Places admin view
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

$banner_admin = new AAP_Banner_Admin();
$places = $banner_admin->get_all_places();
$available_cities = get_option('aap_available_cities', array());
if (empty($available_cities)) {
    $available_cities = array('Minneapolis', 'St. Paul', 'Duluth');
}

// Handle edit
$edit_place = null;
if (isset($_GET['edit']) && !empty($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $edit_place = $banner_admin->get_place($edit_id);
    if ($edit_place) {
        $edit_place->city_pricing = $banner_admin->get_city_pricing($edit_id);
    }
}
?>

<div class="wrap">
    <h1><?php _e('Advertisement Places', 'localnewsin-ask-a-pro'); ?></h1>
    
    <div style="background: #fff; padding: 20px; margin: 20px 0; border: 1px solid #ccd0d4; border-radius: 4px;">
        <h2><?php echo $edit_place ? __('Edit Advertisement Place', 'localnewsin-ask-a-pro') : __('Add New Advertisement Place', 'localnewsin-ask-a-pro'); ?></h2>
        
        <form id="aap-place-form" method="post">
            <?php if ($edit_place): ?>
                <input type="hidden" name="place_id" value="<?php echo esc_attr($edit_place->id); ?>">
            <?php endif; ?>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="place_name"><?php _e('Place Name', 'localnewsin-ask-a-pro'); ?> *</label>
                    </th>
                    <td>
                        <input type="text" id="place_name" name="name" value="<?php echo esc_attr($edit_place->name ?? ''); ?>" class="regular-text" required>
                        <p class="description"><?php _e('Display name for this advertisement place (e.g., "Top Banner", "Right Side Spot 1")', 'localnewsin-ask-a-pro'); ?></p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="place_position"><?php _e('Position', 'localnewsin-ask-a-pro'); ?> *</label>
                    </th>
                    <td>
                        <select id="place_position" name="position" class="regular-text" required>
                            <option value="top" <?php selected($edit_place->position ?? '', 'top'); ?>><?php _e('Top', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="bottom" <?php selected($edit_place->position ?? '', 'bottom'); ?>><?php _e('Bottom', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="left" <?php selected($edit_place->position ?? '', 'left'); ?>><?php _e('Left', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="right" <?php selected($edit_place->position ?? '', 'right'); ?>><?php _e('Right', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="custom" <?php selected($edit_place->position ?? '', 'custom'); ?>><?php _e('Custom', 'localnewsin-ask-a-pro'); ?></option>
                        </select>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="place_banner_type"><?php _e('Banner Type', 'localnewsin-ask-a-pro'); ?> *</label>
                    </th>
                    <td>
                        <select id="place_banner_type" name="banner_type" class="regular-text" required>
                            <option value="top" <?php selected($edit_place->banner_type ?? '', 'top'); ?>><?php _e('Top Banner', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="side" <?php selected($edit_place->banner_type ?? '', 'side'); ?>><?php _e('Side Banner', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="custom" <?php selected($edit_place->banner_type ?? '', 'custom'); ?>><?php _e('Custom', 'localnewsin-ask-a-pro'); ?></option>
                        </select>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="place_default_price"><?php _e('Default Price (per month)', 'localnewsin-ask-a-pro'); ?> *</label>
                    </th>
                    <td>
                        <input type="number" id="place_default_price" name="default_price" value="<?php echo esc_attr($edit_place->default_price ?? ''); ?>" step="0.01" min="0" class="regular-text" required>
                        <p class="description"><?php _e('Default monthly price. Can be overridden per city below.', 'localnewsin-ask-a-pro'); ?></p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="place_description"><?php _e('Description', 'localnewsin-ask-a-pro'); ?></label>
                    </th>
                    <td>
                        <textarea id="place_description" name="description" rows="3" class="large-text"><?php echo esc_textarea($edit_place->description ?? ''); ?></textarea>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="place_status"><?php _e('Status', 'localnewsin-ask-a-pro'); ?></label>
                    </th>
                    <td>
                        <select id="place_status" name="status" class="regular-text">
                            <option value="active" <?php selected($edit_place->status ?? 'active', 'active'); ?>><?php _e('Active', 'localnewsin-ask-a-pro'); ?></option>
                            <option value="inactive" <?php selected($edit_place->status ?? 'active', 'inactive'); ?>><?php _e('Inactive', 'localnewsin-ask-a-pro'); ?></option>
                        </select>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="place_display_order"><?php _e('Display Order', 'localnewsin-ask-a-pro'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="place_display_order" name="display_order" value="<?php echo esc_attr($edit_place->display_order ?? 0); ?>" class="small-text">
                        <p class="description"><?php _e('Lower numbers appear first. Default: 0', 'localnewsin-ask-a-pro'); ?></p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label><?php _e('City-Specific Pricing', 'localnewsin-ask-a-pro'); ?></label>
                    </th>
                    <td>
                        <p class="description"><?php _e('Set custom prices for specific cities. Leave empty to use default price.', 'localnewsin-ask-a-pro'); ?></p>
                        <table class="widefat" style="margin-top: 10px;">
                            <thead>
                                <tr>
                                    <th><?php _e('City', 'localnewsin-ask-a-pro'); ?></th>
                                    <th><?php _e('Price (per month)', 'localnewsin-ask-a-pro'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($available_cities as $city): ?>
                                    <tr>
                                        <td><strong><?php echo esc_html($city); ?></strong></td>
                                        <td>
                                            <input type="number" 
                                                   name="city_pricing[<?php echo esc_attr($city); ?>]" 
                                                   value="<?php echo esc_attr($edit_place->city_pricing[$city] ?? ''); ?>" 
                                                   step="0.01" 
                                                   min="0" 
                                                   class="small-text" 
                                                   placeholder="<?php echo esc_attr($edit_place->default_price ?? ''); ?>">
                                            <span class="description"><?php _e('(default: $', 'localnewsin-ask-a-pro'); ?><?php echo number_format($edit_place->default_price ?? 0, 2); ?>)</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </td>
                </tr>
            </table>
            
            <p class="submit">
                <button type="button" id="aap-save-place" class="button button-primary">
                    <?php echo $edit_place ? __('Update Place', 'localnewsin-ask-a-pro') : __('Create Place', 'localnewsin-ask-a-pro'); ?>
                </button>
                <?php if ($edit_place): ?>
                    <a href="<?php echo admin_url('admin.php?page=ask-a-pro-advertisement-places'); ?>" class="button">
                        <?php _e('Cancel', 'localnewsin-ask-a-pro'); ?>
                    </a>
                <?php endif; ?>
            </p>
        </form>
    </div>
    
    <div style="background: #fff; padding: 20px; margin: 20px 0; border: 1px solid #ccd0d4; border-radius: 4px;">
        <h2><?php _e('All Advertisement Places', 'localnewsin-ask-a-pro'); ?></h2>
        
        <?php if (empty($places)): ?>
            <p><?php _e('No advertisement places found. Create your first one above.', 'localnewsin-ask-a-pro'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('ID', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Name', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Position', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Type', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Default Price', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Status', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Order', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Actions', 'localnewsin-ask-a-pro'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($places as $place): ?>
                        <tr>
                            <td><?php echo $place->id; ?></td>
                            <td><strong><?php echo esc_html($place->name); ?></strong></td>
                            <td><?php echo esc_html(ucfirst($place->position)); ?></td>
                            <td><?php echo esc_html(ucfirst($place->banner_type)); ?></td>
                            <td>$<?php echo number_format($place->default_price, 2); ?></td>
                            <td>
                                <span class="aap-status-badge <?php echo esc_attr($place->status); ?>">
                                    <?php echo esc_html(ucfirst($place->status)); ?>
                                </span>
                            </td>
                            <td><?php echo $place->display_order; ?></td>
                            <td>
                                <a href="<?php echo admin_url('admin.php?page=ask-a-pro-advertisement-places&edit=' . $place->id); ?>" class="button button-small">
                                    <?php _e('Edit', 'localnewsin-ask-a-pro'); ?>
                                </a>
                                <button type="button" class="button button-small aap-delete-place" data-place-id="<?php echo $place->id; ?>" data-place-name="<?php echo esc_attr($place->name); ?>">
                                    <?php _e('Delete', 'localnewsin-ask-a-pro'); ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    // Save place
    $('#aap-save-place').on('click', function() {
        var form = $('#aap-place-form');
        var formData = form.serialize();
        formData += '&action=aap_' + (form.find('input[name="place_id"]').length > 0 ? 'update' : 'create') + '_advertisement_place';
        formData += '&nonce=<?php echo wp_create_nonce('aap_admin_nonce'); ?>';
        
        var button = $(this);
        var originalText = button.text();
        button.prop('disabled', true).text('Saving...');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    alert(response.data.message);
                    window.location.reload();
                } else {
                    alert(response.data.message || 'An error occurred.');
                    button.prop('disabled', false).text(originalText);
                }
            },
            error: function() {
                alert('An error occurred. Please try again.');
                button.prop('disabled', false).text(originalText);
            }
        });
    });
    
    // Delete place
    $('.aap-delete-place').on('click', function() {
        var placeId = $(this).data('place-id');
        var placeName = $(this).data('place-name');
        
        if (!confirm('Are you sure you want to delete "' + placeName + '"? This action cannot be undone.')) {
            return;
        }
        
        var button = $(this);
        button.prop('disabled', true).text('Deleting...');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'aap_delete_advertisement_place',
                place_id: placeId,
                nonce: '<?php echo wp_create_nonce('aap_admin_nonce'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    alert(response.data.message);
                    window.location.reload();
                } else {
                    alert(response.data.message || 'An error occurred.');
                    button.prop('disabled', false).text('Delete');
                }
            },
            error: function() {
                alert('An error occurred. Please try again.');
                button.prop('disabled', false).text('Delete');
            }
        });
    });
});
</script>
