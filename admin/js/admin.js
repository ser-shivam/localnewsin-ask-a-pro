jQuery(document).ready(function($) {
    'use strict';
    
    /**
     * Show admin notice
     */
    function showAdminNotice(type, message) {
        // Remove any existing notices first
        $('#aap-admin-notices-container').empty();
        
        // Create notice
        var noticeClass = type === 'success' ? 'notice-success' : 'notice-error';
        var iconClass = type === 'success' ? 'dashicons-yes-alt' : 'dashicons-warning';
        var notice = $('<div class="notice ' + noticeClass + ' is-dismissible aap-admin-notice"><p><span class="dashicons ' + iconClass + '" style="color: ' + (type === 'success' ? '#00a32a' : '#d63638') + '; margin-right: 8px; vertical-align: middle;"></span><strong>' + message + '</strong></p><button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button></div>');
        
        // Insert at top
        $('#aap-admin-notices-container').html(notice);
        
        // Handle dismiss button
        notice.on('click', '.notice-dismiss', function() {
            notice.fadeOut(300, function() {
                $(this).remove();
            });
        });
        
        // Auto-dismiss after 5 seconds
        setTimeout(function() {
            if (notice.length && notice.is(':visible')) {
                notice.fadeOut(300, function() {
                    $(this).remove();
                });
            }
        }, 5000);
    }
    
    // FAQ form handling
    $('#aap-faq-form').on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var formData = {
            action: 'aap_save_faq',
            nonce: aapAdmin.nonce,
            faq_id: $('#aap-faq-id').val(),
            question: $('#aap-faq-question').val(),
            answer: $('#aap-faq-answer').val(),
            order_index: $('#aap-faq-order').val()
        };
        
        $.ajax({
            url: aapAdmin.ajaxUrl,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    showAdminNotice('success', response.data.message);
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    showAdminNotice('error', response.data.message || 'An error occurred.');
                }
            }
        });
    });
    
    // Delete FAQ
    $('.aap-delete-faq').on('click', function() {
        if (!confirm('Are you sure you want to delete this FAQ?')) {
            return;
        }
        
        var faqId = $(this).data('faq-id');
        
        $.ajax({
            url: aapAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_delete_faq',
                nonce: aapAdmin.nonce,
                faq_id: faqId
            },
            success: function(response) {
                if (response.success) {
                    showAdminNotice('success', response.data.message);
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    showAdminNotice('error', response.data.message || 'An error occurred.');
                }
            }
        });
    });
    
    // Refresh reports
    $('#aap-refresh-reports').on('click', function() {
        var button = $(this);
        button.prop('disabled', true).text('Refreshing...');
        
        $.ajax({
            url: aapAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_refresh_reports',
                nonce: aapAdmin.nonce
            },
            success: function(response) {
                if (response.success) {
                    showAdminNotice('success', response.data.message);
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    showAdminNotice('error', response.data.message || 'An error occurred.');
                    button.prop('disabled', false).text('Refresh Reports');
                }
            },
            error: function() {
                showAdminNotice('error', 'An error occurred.');
                button.prop('disabled', false).text('Refresh Reports');
            }
        });
    });
    
    // Initialize color pickers on settings page
    if ($('.aap-color-picker').length) {
        $('.aap-color-picker').wpColorPicker({
            change: function(event, ui) {
                // Optional: Live preview could be added here
            }
        });
    }
    
    // -------------------------------------------------------------------------
    // Subscribers admin — plan change (Stripe sync / Comp) & cancel-in-Stripe.
    //
    // Flow:
    //   • "Apply" button is enabled only when the plan select differs from the
    //     row's `data-original` baseline. This stops accidental clicks.
    //   • Confirm copy varies by mode so the admin knows what they're triggering
    //     (real Stripe charge vs DB-only override). Native confirm() is fine here:
    //     the admin context is technical and a custom modal would be more code
    //     than benefit.
    //   • On success, the row is reloaded by the page after a beat so any
    //     server-side derived state (status pill, comp badge, "cancels at period
    //     end" pill) is rendered consistently.
    // -------------------------------------------------------------------------
    
    function aapToggleApplyButton($row) {
        var $select = $row.find('.aap-plan-select');
        var $apply  = $row.find('.aap-plan-apply');
        if (!$select.length || !$apply.length) {
            return;
        }
        var changed = String($select.val() || '') !== String($select.data('original') || '');
        $apply.prop('disabled', !changed);
    }
    
    $(document).on('change', '.aap-plan-select', function() {
        aapToggleApplyButton($(this).closest('tr'));
    });
    
    $(document).on('click', '.aap-plan-apply', function(e) {
        e.preventDefault();
        
        var $btn          = $(this);
        var $row          = $btn.closest('tr');
        var $select       = $row.find('.aap-plan-select');
        var $modeSel      = $row.find('.aap-plan-mode');
        var subscriberId  = $btn.data('subscriber-id');
        var nonce         = $btn.data('nonce');
        var planType      = $select.val() || '';
        var mode          = $modeSel.val() || 'comp';
        var planLabel     = $select.find('option:selected').text();
        var originalLabel = $select.find('option[value="' + ($select.data('original') || '') + '"]').text();
        
        var msg;
        if (mode === 'stripe_sync') {
            msg = 'Apply this change in Stripe?\n\n' +
                  'Plan: ' + originalLabel + '  →  ' + planLabel + '\n' +
                  'Mode: Sync to Stripe (the saved card will be charged the prorated difference for upgrades).\n\n' +
                  'Note: only upgrades are supported by sync (silver → gold → platinum). Downgrades return an error.';
        } else {
            msg = 'Apply a comp / DB-only override?\n\n' +
                  'Plan: ' + originalLabel + '  →  ' + planLabel + '\n' +
                  'Mode: Comp / no billing (Stripe will NOT be contacted — any active recurring charge keeps running).';
        }
        if (!window.confirm(msg)) {
            return false;
        }
        
        $btn.prop('disabled', true).text('Applying…');
        $select.prop('disabled', true);
        $modeSel.prop('disabled', true);
        
        $.ajax({
            url: aapAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_update_subscriber_plan',
                nonce: nonce,
                subscriber_id: subscriberId,
                plan_type: planType,
                mode: mode
            },
            success: function(response) {
                if (response.success) {
                    showAdminNotice('success', response.data.message);
                    // Reload the page so derived UI state (Comp pill, Cancels-at-period-end
                    // pill, Stripe ID column, status pill) renders consistently from the DB.
                    setTimeout(function() { location.reload(); }, 900);
                } else {
                    showAdminNotice('error', (response.data && response.data.message) || 'Could not update the plan.');
                    $btn.prop('disabled', false).text('Apply');
                    $select.prop('disabled', false).val($select.data('original') || '');
                    $modeSel.prop('disabled', false);
                    aapToggleApplyButton($row);
                }
            },
            error: function() {
                showAdminNotice('error', 'Network error while updating the plan.');
                $btn.prop('disabled', false).text('Apply');
                $select.prop('disabled', false).val($select.data('original') || '');
                $modeSel.prop('disabled', false);
                aapToggleApplyButton($row);
            }
        });
        return false;
    });
    
    // Cancel-in-Stripe row action — schedules cancellation at period end.
    $(document).on('click', '.aap-cancel-stripe-btn', function(e) {
        e.preventDefault();
        
        if (!window.confirm('Cancel this subscription in Stripe?\n\nIt will remain active until the end of the current billing period, then stop renewing.\n\nThis action calls the real Stripe API.')) {
            return false;
        }
        
        var $btn         = $(this);
        var subscriberId = $btn.data('subscriber-id');
        var nonce        = $btn.data('nonce');
        $btn.prop('disabled', true).text('Cancelling…');
        
        $.ajax({
            url: aapAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_update_subscriber_plan',
                nonce: nonce,
                subscriber_id: subscriberId,
                mode: 'cancel_stripe',
                plan_type: ''
            },
            success: function(response) {
                if (response.success) {
                    showAdminNotice('success', response.data.message);
                    setTimeout(function() { location.reload(); }, 900);
                } else {
                    showAdminNotice('error', (response.data && response.data.message) || 'Could not cancel in Stripe.');
                    $btn.prop('disabled', false).text('Cancel in Stripe');
                }
            },
            error: function() {
                showAdminNotice('error', 'Network error while cancelling in Stripe.');
                $btn.prop('disabled', false).text('Cancel in Stripe');
            }
        });
        return false;
    });
    
    // Delete subscriber data
    $(document).on('click', '.aap-delete-subscriber-btn', function(e) {
        e.preventDefault();
        
        if (!confirm('Are you sure you want to delete all data for this subscriber? This action cannot be undone.')) {
            return false;
        }
        
        var button = $(this);
        var subscriberId = button.data('subscriber-id');
        var nonce = button.data('nonce');
        
        button.prop('disabled', true).text('Deleting...');
        
        $.ajax({
            url: aapAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_delete_subscriber_data',
                nonce: nonce,
                subscriber_id: subscriberId
            },
            success: function(response) {
                if (response.success) {
                    showAdminNotice('success', response.data.message);
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    showAdminNotice('error', response.data.message || 'An error occurred while deleting the data.');
                    button.prop('disabled', false).text('Delete Data');
                }
            },
            error: function() {
                showAdminNotice('error', 'An error occurred while deleting the data.');
                button.prop('disabled', false).text('Delete Data');
            }
        });
        
        return false;
    });
    
    if (typeof aapAdmin !== 'undefined' && aapAdmin.logReadNonce && $('#aap-log-panel').length) {
        var L = aapAdmin.logStrings || {};
        $(document).on('click', '.aap-log-view-btn', function() {
            var file = $(this).data('file');
            if (!file) return;
            var $wrap = $('#aap-log-view-wrap');
            var $pre = $('#aap-log-view-content');
            var $title = $('#aap-log-view-title');
            $title.text((L.loading || 'Loading…') + ' ' + file);
            $pre.text('');
            $wrap.show();
            $.post(aapAdmin.ajaxUrl, {
                action: 'aap_read_log_file',
                nonce: aapAdmin.logReadNonce,
                file: file
            }).done(function(res) {
                if (res.success && res.data) {
                    $title.text(res.data.file_name + ' (' + (res.data.file_size || 0) + ' bytes)');
                    $pre.text(res.data.content || '');
                } else {
                    $title.text('');
                    $pre.text(L.couldNotLoad || 'Could not load.');
                }
            }).fail(function() {
                $title.text('');
                $pre.text(L.couldNotLoad || 'Could not load.');
            });
        });
        $(document).on('click', '.aap-log-delete-btn', function() {
            if (!confirm(L.confirmDeleteFile || 'Delete this file?')) return;
            var $btn = $(this);
            var file = $btn.data('file');
            $.post(aapAdmin.ajaxUrl, {
                action: 'aap_delete_log_file',
                nonce: aapAdmin.logDeleteNonce,
                file: file
            }).done(function(res) {
                if (res.success) {
                    location.reload();
                } else {
                    alert((res.data && res.data.message) ? res.data.message : (L.couldNotDelete || 'Error'));
                }
            });
        });
        $('#aap-log-delete-all-btn').on('click', function() {
            if (!confirm(L.confirmDeleteAll || 'Delete all?')) return;
            $.post(aapAdmin.ajaxUrl, {
                action: 'aap_delete_all_log_files',
                nonce: aapAdmin.logDeleteAllNonce
            }).done(function(res) {
                if (res.success) {
                    location.reload();
                } else {
                    alert((res.data && res.data.message) ? res.data.message : (L.couldNotDeleteAll || 'Error'));
                }
            });
        });
    }
});
