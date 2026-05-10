<?php
/**
 * Reports view for frontend dashboard
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="aap-dashboard-tab">
    <h2><?php _e('My Reports', 'localnewsin-ask-a-pro'); ?></h2>
    
    <div class="aap-reports-actions">
        <button id="aap-refresh-reports" class="aap-button aap-button-primary">
            <?php _e('Refresh Reports', 'localnewsin-ask-a-pro'); ?>
        </button>
    </div>
    
    <div id="aap-reports-list" class="aap-reports-list">
        <?php if (empty($reports)): ?>
            <div class="aap-empty-state">
                <p><?php _e('No reports available. Click "Refresh Reports" to pull the latest data from Local Dominator API.', 'localnewsin-ask-a-pro'); ?></p>
            </div>
        <?php else: ?>
            <div class="aap-reports-grid">
                <?php 
                $current_keyword = '';
                foreach ($reports as $report): 
                    if ($current_keyword !== $report->keyword):
                        if ($current_keyword !== ''):
                            echo '</div></div>'; // Close previous keyword section
                        endif;
                        $current_keyword = $report->keyword;
                ?>
                    <div class="aap-report-card" data-keyword="<?php echo esc_attr($report->keyword); ?>">
                        <div class="aap-report-header">
                            <h3><?php echo esc_html($report->keyword); ?></h3>
                            <span class="aap-report-date"><?php echo date_i18n(get_option('date_format'), strtotime($report->report_date)); ?></span>
                        </div>
                        <div class="aap-report-content">
                <?php endif; ?>
                            <?php if (!empty($report->report_data)): ?>
                                <div class="aap-report-data">
                                    <pre><?php echo esc_html(print_r($report->report_data, true)); ?></pre>
                                </div>
                            <?php else: ?>
                                <p class="aap-no-data"><?php _e('No data available', 'localnewsin-ask-a-pro'); ?></p>
                            <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($current_keyword !== ''): ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
