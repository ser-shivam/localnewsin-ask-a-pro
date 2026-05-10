(function(window, $) {
    'use strict';

    function escapeHtml(text) {
        if (text === undefined || text === null) {
            return '';
        }
        var map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text).replace(/[&<>"']/g, function(m) {
            return map[m];
        });
    }

    function icons() {
        return {
            info: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            success: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            error: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            question: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
        };
    }

    function ensureShell() {
        if ($('#aap-ui-root').length) {
            return;
        }
        var html =
            '<div id="aap-ui-root" class="aap-ui-root">' +
            '<div id="aap-ui-overlay" class="aap-ui-overlay" aria-hidden="true">' +
            '<div class="aap-ui-modal" role="dialog" aria-modal="true" data-aap-variant="info">' +
            '<div class="aap-ui-modal-inner">' +
            '<div class="aap-ui-modal-icon" aria-hidden="true"></div>' +
            '<h2 class="aap-ui-modal-title"></h2>' +
            '<div class="aap-ui-modal-message"></div>' +
            '<div class="aap-ui-modal-actions">' +
            '<button type="button" class="aap-ui-btn aap-ui-btn-secondary aap-ui-modal-cancel">Cancel</button>' +
            '<button type="button" class="aap-ui-btn aap-ui-btn-primary aap-ui-modal-ok">OK</button>' +
            '</div></div></div></div>' +
            '<div id="aap-ui-toast-stack" class="aap-ui-toast-stack" aria-live="polite"></div>' +
            '</div>';
        $('body').append(html);
    }

    function closeOverlay($overlay) {
        // Move focus out of the overlay BEFORE marking it aria-hidden — browsers refuse to hide
        // an element from assistive tech while focus is still inside it, and Chrome logs an a11y
        // warning when we try.
        var active = document.activeElement;
        if (active && $overlay[0].contains(active) && typeof active.blur === 'function') {
            active.blur();
        }
        $overlay.removeClass('aap-ui-visible').attr('aria-hidden', 'true');
        $(document).off('keydown.aapUiModal');
    }

    window.AAP_UI = {
        alert: function(opts) {
            ensureShell();
            var ic = icons();
            opts = $.extend({
                title: 'Notice',
                message: '',
                messageHtml: '',
                type: 'info',
                okText: 'OK'
            }, opts || {});
            var variant = opts.type === 'success' || opts.type === 'error' ? opts.type : 'info';
            var $overlay = $('#aap-ui-overlay');
            var $modal = $overlay.find('.aap-ui-modal');
            var $actions = $overlay.find('.aap-ui-modal-actions');
            $modal.attr('data-aap-variant', variant);
            $overlay.find('.aap-ui-modal-icon').html(ic[variant] || ic.info);
            $overlay.find('.aap-ui-modal-title').text(opts.title);
            // messageHtml is trusted (only used by callers who own the markup, e.g. for safe links).
            // Plain `message` is escaped to defend against accidental XSS from server text.
            if (opts.messageHtml) {
                $overlay.find('.aap-ui-modal-message').html(opts.messageHtml);
            } else {
                $overlay.find('.aap-ui-modal-message').html(escapeHtml(opts.message).replace(/\n/g, '<br>'));
            }
            $overlay.find('.aap-ui-modal-cancel').hide();
            $overlay.find('.aap-ui-modal-ok')
                .removeClass('aap-ui-btn-danger aap-ui-btn-secondary')
                .addClass('aap-ui-btn-primary')
                .text(opts.okText);
            $actions.addClass('aap-ui-single');
            return new Promise(function(resolve) {
                function finish() {
                    closeOverlay($overlay);
                    resolve();
                }
                $overlay.find('.aap-ui-modal-ok').off('click').on('click', finish);
                $overlay.off('click').on('click', function(e) {
                    if (e.target === $overlay[0]) {
                        finish();
                    }
                });
                $(document).on('keydown.aapUiModal', function(e) {
                    if (e.key === 'Escape') {
                        finish();
                    }
                });
                $overlay.attr('aria-hidden', 'false').addClass('aap-ui-visible');
                setTimeout(function() {
                    $overlay.find('.aap-ui-modal-ok').trigger('focus');
                }, 80);
            });
        },

        confirm: function(opts) {
            ensureShell();
            var ic = icons();
            opts = $.extend({
                title: 'Please confirm',
                message: '',
                messageHtml: '',
                confirmText: 'Continue',
                cancelText: 'Cancel',
                variant: 'question',
                danger: false
            }, opts || {});
            var $overlay = $('#aap-ui-overlay');
            var $modal = $overlay.find('.aap-ui-modal');
            var $actions = $overlay.find('.aap-ui-modal-actions');
            var variant = opts.danger ? 'danger' : (opts.variant || 'question');
            $modal.attr('data-aap-variant', variant === 'danger' ? 'danger' : 'question');
            $overlay.find('.aap-ui-modal-icon').html(opts.danger ? ic.error : ic.question);
            $overlay.find('.aap-ui-modal-title').text(opts.title);
            if (opts.messageHtml) {
                $overlay.find('.aap-ui-modal-message').html(opts.messageHtml);
            } else {
                $overlay.find('.aap-ui-modal-message').html(escapeHtml(opts.message).replace(/\n/g, '<br>'));
            }
            $overlay.find('.aap-ui-modal-cancel').show().text(opts.cancelText);
            var $ok = $overlay.find('.aap-ui-modal-ok');
            $ok.text(opts.confirmText);
            $ok.removeClass('aap-ui-btn-primary aap-ui-btn-secondary aap-ui-btn-danger');
            if (opts.danger) {
                $ok.addClass('aap-ui-btn-danger');
            } else {
                $ok.addClass('aap-ui-btn-primary');
            }
            $actions.removeClass('aap-ui-single');
            return new Promise(function(resolve) {
                function cleanup() {
                    closeOverlay($overlay);
                    $ok.removeClass('aap-ui-btn-danger').addClass('aap-ui-btn-primary');
                }
                $overlay.find('.aap-ui-modal-cancel').off('click').on('click', function() {
                    cleanup();
                    resolve(false);
                });
                $ok.off('click').on('click', function() {
                    cleanup();
                    resolve(true);
                });
                $overlay.off('click').on('click', function(e) {
                    if (e.target === $overlay[0]) {
                        cleanup();
                        resolve(false);
                    }
                });
                $(document).on('keydown.aapUiModal', function(e) {
                    if (e.key === 'Escape') {
                        cleanup();
                        resolve(false);
                    }
                });
                $overlay.attr('aria-hidden', 'false').addClass('aap-ui-visible');
                setTimeout(function() {
                    $ok.trigger('focus');
                }, 80);
            });
        },

        toast: function(message, type, durationMs) {
            ensureShell();
            type = type || 'info';
            durationMs = typeof durationMs === 'number' ? durationMs : 4200;
            var ic = icons();
            var toastClass = 'aap-ui-toast aap-ui-toast-' + (type === 'success' || type === 'error' ? type : 'info');
            var $t = $('<div class="' + toastClass + '" role="status">' +
                '<span class="aap-ui-toast-icon">' + (type === 'success' ? ic.success : type === 'error' ? ic.error : ic.info) + '</span>' +
                '<span>' + escapeHtml(message).replace(/\n/g, '<br>') + '</span></div>');
            $('#aap-ui-toast-stack').append($t);
            var timer = setTimeout(function() {
                $t.css({ opacity: 0, transform: 'translateY(12px)', transition: 'opacity .28s, transform .28s' });
                setTimeout(function() {
                    $t.remove();
                }, 300);
            }, durationMs);
            $t.on('click', function() {
                clearTimeout(timer);
                $t.remove();
            });
        },

        // Mount Stripe Embedded Checkout in a dedicated modal. The default
        // `redirect_on_completion: 'always'` on the session means Stripe will navigate the
        // parent window to our `return_url` once payment succeeds — that route runs the
        // existing handle_subscription_success_return() finalizer, so no extra plumbing
        // is needed here on success.
        checkout: function(opts) {
            opts = $.extend({ clientSecret: '', publishableKey: '' }, opts || {});

            // `aapStripe` is the canonical source for the publishable key on the dashboard
            // (see AAP_User_Dashboard::enqueue_scripts). `aapData.stripePublishableKey` is a
            // backwards-compatible fallback in case another plugin shortcode clobbered the
            // dashboard's `aapData` localization.
            var publishableKey =
                opts.publishableKey ||
                (window.aapStripe && window.aapStripe.publishableKey) ||
                (window.aapData && window.aapData.stripePublishableKey) ||
                '';

            if (!opts.clientSecret) {
                window.AAP_UI.alert({
                    title: 'Checkout unavailable',
                    message: 'Could not load the secure checkout. Please try again.',
                    type: 'error'
                });
                return;
            }
            if (!publishableKey) {
                window.AAP_UI.alert({
                    title: 'Stripe not configured',
                    message: 'The site administrator has not configured Stripe yet. Please contact support.',
                    type: 'error'
                });
                return;
            }
            if (typeof window.Stripe !== 'function') {
                window.AAP_UI.alert({
                    title: 'Stripe failed to load',
                    message: 'Could not reach Stripe. Check your internet connection and try again.',
                    type: 'error'
                });
                return;
            }

            // Tear down any previous embedded instance.
            if (window.__aapEmbeddedCheckout && typeof window.__aapEmbeddedCheckout.destroy === 'function') {
                try { window.__aapEmbeddedCheckout.destroy(); } catch (e) {}
                window.__aapEmbeddedCheckout = null;
            }

            // Build the checkout overlay (separate from the standard alert/confirm overlay so
            // both can coexist if needed).
            $('#aap-ui-checkout-overlay').remove();
            var $overlay = $(
                '<div id="aap-ui-checkout-overlay" class="aap-ui-checkout-overlay" aria-hidden="false">' +
                    '<div class="aap-ui-checkout-panel" role="dialog" aria-modal="true" aria-label="Complete your purchase">' +
                        '<div class="aap-ui-checkout-header">' +
                            '<h3 class="aap-ui-checkout-title">Complete your purchase</h3>' +
                            '<button type="button" class="aap-ui-checkout-close" aria-label="Close">&times;</button>' +
                        '</div>' +
                        '<div class="aap-ui-checkout-loading">Loading secure checkout&hellip;</div>' +
                        '<div id="aap-embedded-checkout-mount" class="aap-ui-checkout-mount"></div>' +
                    '</div>' +
                '</div>'
            );
            $('body').append($overlay).addClass('aap-ui-checkout-open');

            function teardown() {
                if (window.__aapEmbeddedCheckout && typeof window.__aapEmbeddedCheckout.destroy === 'function') {
                    try { window.__aapEmbeddedCheckout.destroy(); } catch (e) {}
                }
                window.__aapEmbeddedCheckout = null;
                $overlay.remove();
                $('body').removeClass('aap-ui-checkout-open');
                $(document).off('keydown.aapUiCheckout');
            }

            $overlay.find('.aap-ui-checkout-close').on('click', teardown);
            $(document).on('keydown.aapUiCheckout', function(e) {
                if (e.key === 'Escape') {
                    teardown();
                }
            });

            try {
                var stripe = window.Stripe(publishableKey);
                stripe.initEmbeddedCheckout({ clientSecret: opts.clientSecret })
                    .then(function(checkout) {
                        window.__aapEmbeddedCheckout = checkout;
                        $overlay.find('.aap-ui-checkout-loading').hide();
                        checkout.mount('#aap-embedded-checkout-mount');
                    })
                    .catch(function(err) {
                        teardown();
                        window.AAP_UI.alert({
                            title: 'Checkout failed to load',
                            message: (err && err.message) ? err.message : 'Stripe could not initialize the checkout. Please try again.',
                            type: 'error'
                        });
                    });
            } catch (err) {
                teardown();
                window.AAP_UI.alert({
                    title: 'Checkout failed to load',
                    message: (err && err.message) ? err.message : 'Stripe could not initialize the checkout. Please try again.',
                    type: 'error'
                });
            }
        }
    };
})(window, jQuery);

jQuery(document).ready(function($) {
    'use strict';

    // Business Info Form
    $('#aap-business-info-form').on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var submitButton = form.find('button[type="submit"]');
        var originalText = submitButton.text();
        
        submitButton.prop('disabled', true).text('Saving...');
        
        $.ajax({
            url: aapDashboard.ajaxUrl,
            type: 'POST',
            data: form.serialize(),
            success: function(response) {
                if (response.success) {
                    AAP_UI.alert({ title: 'Saved', message: response.data.message, type: 'success' });
                } else {
                    AAP_UI.alert({ title: 'Could not save', message: response.data.message || 'An error occurred.', type: 'error' });
                }
            },
            error: function() {
                AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
            },
            complete: function() {
                submitButton.prop('disabled', false).text(originalText);
            }
        });
    });
    
    // FAQ Form
    $('#aap-faq-form').on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var submitButton = form.find('button[type="submit"]');
        var originalText = submitButton.text();
        
        // Get editor content
        var answer = '';
        if (typeof tinyMCE !== 'undefined' && tinyMCE.get('aap-faq-answer')) {
            answer = tinyMCE.get('aap-faq-answer').getContent();
        } else {
            answer = $('#aap-faq-answer').val();
        }
        
        var formData = form.serialize();
        formData += '&answer=' + encodeURIComponent(answer);
        
        submitButton.prop('disabled', true).text('Saving...');
        
        $.ajax({
            url: aapDashboard.ajaxUrl,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    AAP_UI.toast(response.data.message, 'success');
                    form[0].reset();
                    $('#aap-faq-id').val('0');
                    if (typeof tinyMCE !== 'undefined' && tinyMCE.get('aap-faq-answer')) {
                        tinyMCE.get('aap-faq-answer').setContent('');
                    }
                    setTimeout(function() {
                        location.reload();
                    }, 700);
                } else {
                    AAP_UI.alert({ title: 'Could not save FAQ', message: response.data.message || 'An error occurred.', type: 'error' });
                }
            },
            error: function() {
                AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
            },
            complete: function() {
                submitButton.prop('disabled', false).text(originalText);
            }
        });
    });
    
    // Edit FAQ
    $(document).on('click', '.aap-edit-faq', function() {
        var faqId = $(this).data('faq-id');
        var faqItem = $('.aap-faq-item[data-faq-id="' + faqId + '"]');
        
        // Get FAQ data (you might want to fetch from server)
        var question = faqItem.find('h3').text();
        var answer = faqItem.find('.aap-faq-content').html();
        
        $('#aap-faq-id').val(faqId);
        $('#aap-faq-question').val(question);
        if (typeof tinyMCE !== 'undefined' && tinyMCE.get('aap-faq-answer')) {
            tinyMCE.get('aap-faq-answer').setContent(answer);
        } else {
            $('#aap-faq-answer').val(answer);
        }
        
        $('html, body').animate({
            scrollTop: $('#aap-faq-form').offset().top - 100
        }, 500);
    });
    
    // Cancel FAQ Edit
    $('#aap-faq-cancel').on('click', function() {
        $('#aap-faq-form')[0].reset();
        $('#aap-faq-id').val('0');
        if (typeof tinyMCE !== 'undefined' && tinyMCE.get('aap-faq-answer')) {
            tinyMCE.get('aap-faq-answer').setContent('');
        }
    });
    
    // Delete FAQ
    $(document).on('click', '.aap-delete-faq', function() {
        var faqId = $(this).data('faq-id');
        var button = $(this);
        AAP_UI.confirm({
            title: 'Delete this FAQ?',
            message: 'This question and answer will be removed permanently.',
            confirmText: 'Delete',
            cancelText: 'Keep',
            danger: true
        }).then(function(ok) {
            if (!ok) {
                return;
            }
            $.ajax({
                url: aapDashboard.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aap_dashboard_action',
                    dashboard_action: 'delete_faq',
                    faq_id: faqId,
                    nonce: aapDashboard.nonce
                },
                success: function(response) {
                    if (response.success) {
                        AAP_UI.toast(response.data.message, 'success');
                        location.reload();
                    } else {
                        AAP_UI.alert({ title: 'Could not delete', message: response.data.message || 'An error occurred.', type: 'error' });
                    }
                },
                error: function() {
                    AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
                }
            });
        });
    });
    
    // Refresh Reports
    $('#aap-refresh-reports').on('click', function() {
        var button = $(this);
        var originalText = button.text();
        
        button.prop('disabled', true).text('Refreshing...');
        
        $.ajax({
            url: aapDashboard.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_dashboard_action',
                dashboard_action: 'refresh_reports',
                nonce: aapDashboard.nonce
            },
            success: function(response) {
                if (response.success) {
                    AAP_UI.toast(response.data.message, 'success');
                    location.reload();
                } else {
                    AAP_UI.alert({ title: 'Could not refresh', message: response.data.message || 'An error occurred.', type: 'error' });
                }
            },
            error: function() {
                AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
            },
            complete: function() {
                button.prop('disabled', false).text(originalText);
            }
        });
    });
    
    // Custom Profile Picture Upload
    $('#aap-profile-picture-file').on('change', function(e) {
        var file = this.files[0];
        if (!file) {
            return;
        }
        
        // Validate file type
        var allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        if (allowedTypes.indexOf(file.type) === -1) {
            AAP_UI.alert({ title: 'Invalid file', message: 'Only JPG, PNG, and GIF images are allowed.', type: 'error' });
            $(this).val('');
            return;
        }
        
        // Validate file size (2MB)
        if (file.size > 2 * 1024 * 1024) {
            AAP_UI.alert({ title: 'File too large', message: 'Maximum size is 2MB.', type: 'error' });
            $(this).val('');
            return;
        }
        
        // Show preview
        var reader = new FileReader();
        reader.onload = function(e) {
            $('#aap-profile-picture-preview').attr('src', e.target.result);
        };
        reader.readAsDataURL(file);
        
        // Show upload progress
        $('#aap-upload-progress').show();
        
        // Upload file via AJAX
        var formData = new FormData();
        formData.append('action', 'aap_dashboard_action');
        formData.append('dashboard_action', 'upload_profile_picture');
        formData.append('nonce', aapDashboard.nonce);
        formData.append('profile_picture_file', file);
        
        $.ajax({
            url: aapDashboard.ajaxUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            xhr: function() {
                var xhr = new window.XMLHttpRequest();
                xhr.upload.addEventListener('progress', function(evt) {
                    if (evt.lengthComputable) {
                        var percentComplete = (evt.loaded / evt.total) * 100;
                        $('.aap-upload-progress-bar').css('width', percentComplete + '%');
                    }
                }, false);
                return xhr;
            },
            success: function(response) {
                $('#aap-upload-progress').hide();
                if (response.success) {
                    $('#aap-profile-picture-id').val(response.data.attachment_id);
                    $('#aap-profile-picture-preview').attr('src', response.data.image_url);
                    $('#aap-remove-profile-picture').show();
                    AAP_UI.toast(response.data.message, 'success');
                } else {
                    AAP_UI.alert({ title: 'Upload failed', message: response.data.message || 'Please try again.', type: 'error' });
                    $('#aap-profile-picture-file').val('');
                }
            },
            error: function() {
                $('#aap-upload-progress').hide();
                AAP_UI.alert({ title: 'Upload error', message: 'Something went wrong during upload. Please try again.', type: 'error' });
                $('#aap-profile-picture-file').val('');
            }
        });
    });
    
    // Remove Profile Picture
    $('#aap-remove-profile-picture').on('click', function(e) {
        e.preventDefault();
        
        AAP_UI.confirm({
            title: 'Remove profile photo?',
            message: 'Your profile picture will be cleared. Save your profile to apply.',
            confirmText: 'Remove',
            cancelText: 'Keep photo',
            danger: true
        }).then(function(ok) {
            if (!ok) {
                return;
            }

            $('#aap-profile-picture-id').val('');
            $('#aap-profile-picture-file').val('');
            var defaultAvatar = $('#aap-profile-picture-preview').data('default-avatar') || '';
            if (defaultAvatar) {
                $('#aap-profile-picture-preview').attr('src', defaultAvatar);
            }
            $('#aap-remove-profile-picture').hide();

            // The picture will be removed when profile is saved
        });
    });
    
    // Banner Edit
    $(document).on('click', '.aap-edit-banner', function() {
        var bannerId = $(this).data('banner-id');
        var bannerItem = $('.aap-banner-item[data-banner-id="' + bannerId + '"]');
        bannerItem.find('.aap-banner-edit-form').slideToggle();
    });
    
    $(document).on('click', '.aap-cancel-edit', function() {
        $(this).closest('.aap-banner-edit-form').slideUp();
    });
    
    // Banner Update Form
    $(document).on('submit', '.aap-banner-edit-form-inner', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var submitButton = form.find('button[type="submit"]');
        var originalText = submitButton.html();
        
        submitButton.prop('disabled', true).html('<span class="dashicons dashicons-update"></span> Saving...');
        
        $.ajax({
            url: aapDashboard.ajaxUrl,
            type: 'POST',
            data: form.serialize(),
            success: function(response) {
                if (response.success) {
                    AAP_UI.toast(response.data.message, 'success');
                    location.reload();
                } else {
                    AAP_UI.alert({ title: 'Could not save banner', message: response.data.message || 'An error occurred.', type: 'error' });
                }
            },
            error: function() {
                AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
            },
            complete: function() {
                submitButton.prop('disabled', false).html(originalText);
            }
        });
    });
    
    // Profile Form
    $('#aap-profile-form').on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var submitButton = form.find('button[type="submit"]');
        var originalText = submitButton.html();
        
        submitButton.prop('disabled', true).html('<span class="dashicons dashicons-update"></span> Saving...');
        
        $.ajax({
            url: aapDashboard.ajaxUrl,
            type: 'POST',
            data: form.serialize(),
            success: function(response) {
                if (response.success) {
                    AAP_UI.toast(response.data.message, 'success');
                    // Update avatar if provided
                    if (response.data.avatar_url) {
                        $('#aap-profile-picture-preview').attr('src', response.data.avatar_url);
                        // Also update sidebar avatar
                        $('.aap-dashboard-profile .aap-profile-picture img').attr('src', response.data.avatar_url);
                    }
                    // Optionally reload to show updated name
                    setTimeout(function() {
                        location.reload();
                    }, 1000);
                } else {
                    AAP_UI.alert({ title: 'Could not save profile', message: response.data.message || 'An error occurred.', type: 'error' });
                }
            },
            error: function() {
                AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
            },
            complete: function() {
                submitButton.prop('disabled', false).html(originalText);
            }
        });
    });
    
    // Cancel Subscription Button
    $('#aap-cancel-subscription-btn').on('click', function(e) {
        e.preventDefault();

        AAP_UI.confirm({
            title: 'Turn off auto-renew?',
            message: 'You keep full access until the date shown on your plan — same as Netflix-style memberships.',
            confirmText: 'Turn off auto-renew',
            cancelText: 'Keep billing'
        }).then(function(ok) {
            if (!ok) {
                return;
            }

            var button = $('#aap-cancel-subscription-btn');
            var originalText = button.text();

            button.prop('disabled', true).text('Cancelling...');

            $.ajax({
                url: aapDashboard.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aap_dashboard_action',
                    dashboard_action: 'cancel_subscription',
                    nonce: aapDashboard.nonce
                },
                success: function(response) {
                    if (response.success) {
                        AAP_UI.toast(response.data.message, 'success');
                        location.reload();
                    } else {
                        AAP_UI.alert({
                            title: 'Could not cancel',
                            message: response.data.message || 'Failed to cancel subscription. Please try again or contact support.',
                            type: 'error'
                        });
                        button.prop('disabled', false).text(originalText);
                    }
                },
                error: function() {
                    AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
                    button.prop('disabled', false).text(originalText);
                }
            });
        });
    });
    
    $(document).on('click', '#aap-open-billing-portal-btn', function(e) {
        e.preventDefault();
        var btn = $(this);
        var label = btn.text();
        btn.prop('disabled', true).text('Opening…');
        $.ajax({
            url: aapDashboard.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_stripe_billing_portal',
                nonce: aapDashboard.nonce
            },
            success: function(response) {
                if (response.success && response.data.portal_url) {
                    window.location.href = response.data.portal_url;
                    return;
                }
                AAP_UI.alert({
                    title: 'Billing portal',
                    message: (response.data && response.data.message) ? response.data.message : 'Could not open billing portal.',
                    type: 'error'
                });
                btn.prop('disabled', false).text(label);
            },
            error: function() {
                AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
                btn.prop('disabled', false).text(label);
            }
        });
    });
    
    // Plan Purchase Button
    //
    // Two flows:
    //   * Upgrade — first call `aap_preview_upgrade` so we can show the EXACT prorated amount
    //     in the confirm dialog. Then on confirm, hit `aap_purchase_plan` (which itself runs the
    //     `always_invoice` upgrade and charges the saved card immediately). On success, show a
    //     dedicated "Payment confirmed" modal (not a fleeting toast) so the user sees the charge.
    //   * New purchase / restart — go straight to the confirm + Embedded Checkout flow as before.
    function escapeHtmlForJs(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function runPurchase(button, planType, originalText) {
        button.prop('disabled', true).text('Processing...');

        $.ajax({
            url: aapDashboard.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_purchase_plan',
                plan_type: planType,
                nonce: aapData.nonce
            },
            success: function(response) {
                if (response.success) {
                    if (response.data.upgraded) {
                        // Show a clear, persistent payment-confirmed modal — not a toast.
                        var amount = response.data.amount_charged;
                        var amountText = (typeof amount === 'number' && amount > 0)
                            ? '$' + amount.toFixed(2)
                            : '';
                        var lines = [];
                        if (amountText) {
                            lines.push('<p style="margin:0 0 10px;font-size:1.1rem;"><strong>' + escapeHtmlForJs(amountText) + '</strong> was just charged to your card on file.</p>');
                        }
                        lines.push('<p style="margin:0 0 10px;color:#475569;">Your plan has been upgraded — you can use the new tier right away.</p>');
                        if (response.data.invoice_url) {
                            lines.push('<p style="margin:0;"><a href="' + escapeHtmlForJs(response.data.invoice_url) + '" target="_blank" rel="noopener" style="color:#2563eb;text-decoration:underline;">View Stripe receipt</a></p>');
                        }
                        AAP_UI.alert({
                            title: 'Payment confirmed',
                            messageHtml: lines.join(''),
                            type: 'success',
                            okText: 'Continue to dashboard'
                        }).then(function() {
                            location.reload();
                        });
                        return;
                    }
                    if (response.data.resumed || response.data.already_active) {
                        AAP_UI.toast(response.data.message, 'success');
                        setTimeout(function() {
                            location.reload();
                        }, 1400);
                        return;
                    }
                    if (response.data.client_secret) {
                        // Embedded Checkout — Stripe will navigate the parent window to
                        // return_url on completion, which runs our finalize handler.
                        AAP_UI.checkout({ clientSecret: response.data.client_secret });
                        button.prop('disabled', false).text(originalText);
                        return;
                    }
                    if (response.data.checkout_url) {
                        window.location.href = response.data.checkout_url;
                        return;
                    }
                    AAP_UI.alert({
                        title: 'Checkout unavailable',
                        message: 'Could not start the secure checkout. Please try again or contact support.',
                        type: 'error'
                    });
                    button.prop('disabled', false).text(originalText);
                } else {
                    var errorMsg = response.data.message || 'An error occurred. Please try again.';
                    if (response.data.error_code === 'stripe_not_configured') {
                        errorMsg = 'Payment system is not configured. Please contact the site administrator.';
                    } else if (response.data.error_code === 'checkout_creation_failed') {
                        errorMsg = 'Failed to create checkout session. Please check your Stripe configuration or try again later.';
                    }
                    if (response.data.show_billing_portal_cta) {
                        errorMsg += '\n\nTip: open Billing & Invoices → "Open billing portal" to update your card, then try again.';
                    }
                    AAP_UI.alert({ title: 'Purchase could not complete', message: errorMsg, type: 'error' });
                    button.prop('disabled', false).text(originalText);
                }
            },
            error: function() {
                AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
                button.prop('disabled', false).text(originalText);
            }
        });
    }

    $(document).on('click', '.aap-purchase-plan-button', function(e) {
        e.preventDefault();

        var button = $(this);
        var planType = button.data('plan');
        var originalText = button.text();

        if (!planType) {
            AAP_UI.alert({ title: 'Invalid plan', message: 'Invalid plan selected.', type: 'error' });
            return;
        }

        var isUpgrade = !!button.data('upgrade');

        if (!isUpgrade) {
            // New purchase / restart — straight to confirm → Embedded Checkout.
            AAP_UI.confirm({
                title: 'Continue to checkout?',
                message: 'We will open a secure Stripe checkout in this window so you can finish your purchase.',
                confirmText: 'Continue',
                cancelText: 'Not now',
                variant: 'question'
            }).then(function(ok) {
                if (!ok) {
                    return;
                }
                runPurchase(button, planType, originalText);
            });
            return;
        }

        // Upgrade flow — preview the prorated amount first so the confirm dialog can show
        // the exact dollar amount. We disable the button while we wait so the user can't
        // double-click and trigger two charges.
        button.prop('disabled', true).text('Calculating...');

        $.ajax({
            url: aapDashboard.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_preview_upgrade',
                plan_type: planType,
                nonce: aapData.nonce
            },
            success: function(previewRes) {
                button.prop('disabled', false).text(originalText);

                if (!previewRes.success) {
                    AAP_UI.alert({
                        title: 'Could not calculate upgrade cost',
                        message: (previewRes.data && previewRes.data.message) ? previewRes.data.message : 'Stripe did not return a quote. Please try again or contact support.',
                        type: 'error'
                    });
                    return;
                }

                var data = previewRes.data || {};
                var amountDisplay = data.amount_due_display || '$0.00';
                var planName = data.plan_name || 'the new plan';
                var planPriceDisplay = data.plan_price_display || '';
                var amountCents = parseInt(data.amount_due_cents || 0, 10);

                var html = '';
                html += '<div style="text-align:left;font-size:0.97rem;line-height:1.5;color:#1e293b;">';
                html += '<div style="background:#f1f5f9;border-radius:12px;padding:14px 16px;margin-bottom:14px;">';
                html += '<div style="font-size:0.78rem;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;margin-bottom:4px;">Charged today</div>';
                html += '<div style="font-size:1.6rem;font-weight:700;color:#0f172a;">' + escapeHtmlForJs(amountDisplay) + '</div>';
                html += '<div style="font-size:0.85rem;color:#475569;margin-top:4px;">Prorated difference for the rest of this billing period.</div>';
                html += '</div>';
                html += '<p style="margin:0 0 8px;">You\u2019re upgrading to <strong>' + escapeHtmlForJs(planName) + '</strong>' + (planPriceDisplay ? ' (' + escapeHtmlForJs(planPriceDisplay) + '/month from your next renewal)' : '') + '.</p>';
                if (amountCents > 0) {
                    html += '<p style="margin:0;color:#475569;">Your saved card on file will be charged immediately. We credit unused time on your previous plan.</p>';
                } else {
                    html += '<p style="margin:0;color:#475569;">Stripe applied your remaining credit, so nothing will be charged today.</p>';
                }
                html += '</div>';

                AAP_UI.confirm({
                    title: 'Confirm upgrade',
                    messageHtml: html,
                    confirmText: amountCents > 0 ? ('Pay ' + amountDisplay + ' & upgrade') : 'Confirm upgrade',
                    cancelText: 'Cancel',
                    variant: 'question'
                }).then(function(ok) {
                    if (!ok) {
                        return;
                    }
                    runPurchase(button, planType, originalText);
                });
            },
            error: function() {
                button.prop('disabled', false).text(originalText);
                AAP_UI.alert({
                    title: 'Network error',
                    message: 'Could not reach the server to calculate the upgrade cost. Please try again.',
                    type: 'error'
                });
            }
        });
    });
    
    // Reactivate Subscription Button — turn auto-renew back on via Stripe when possible; otherwise Checkout
    $(document).on('click', '.aap-reactivate-subscription-btn', function(e) {
        e.preventDefault();

        var button = $(this);
        var planType = button.data('plan');
        var originalText = button.text();

        if (!planType) {
            AAP_UI.alert({ title: 'Invalid plan', message: 'Invalid plan selected.', type: 'error' });
            return;
        }

        AAP_UI.confirm({
            title: 'Turn auto-renew back on?',
            message: 'We will try to resume billing in Stripe for your current plan. If your billing period already ended, we can send you to Checkout instead.',
            confirmText: 'Continue',
            cancelText: 'Not now'
        }).then(function(ok) {
            if (!ok) {
                return;
            }

            button.prop('disabled', true).text('Processing...');

            $.ajax({
                url: aapDashboard.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aap_resume_subscription',
                    nonce: aapDashboard.nonce
                },
                success: function(response) {
                    if (!response.success) {
                        var err = response.data && response.data.message ? response.data.message : 'Something went wrong.';
                        AAP_UI.alert({ title: 'Could not resume', message: err, type: 'error' });
                        button.prop('disabled', false).text(originalText);
                        return;
                    }

                    if (response.data.resumed || response.data.already_active) {
                        AAP_UI.toast(response.data.message || 'Done.', 'success');
                        setTimeout(function() {
                            location.reload();
                        }, 900);
                        return;
                    }

                    if (response.data.needs_checkout) {
                        var chkMsg = response.data.message || 'Your membership may need a new subscription in Stripe.';
                        var portalNote = 'Tip: You can try Billing & Invoices → Open billing portal first.';
                        var proceedMsg = chkMsg + '\n\n' + portalNote + '\n\nProceed to Stripe Checkout now? You may be charged for a new billing period.';

                        AAP_UI.confirm({
                            title: 'Continue to Checkout?',
                            message: proceedMsg,
                            confirmText: 'Go to Checkout',
                            cancelText: 'Cancel'
                        }).then(function(proceed) {
                            if (!proceed) {
                                button.prop('disabled', false).text(originalText);
                                return;
                            }
                            $.ajax({
                                url: aapDashboard.ajaxUrl,
                                type: 'POST',
                                data: {
                                    action: 'aap_purchase_plan',
                                    plan_type: planType,
                                    nonce: aapData.nonce
                                },
                                success: function(r2) {
                                    if (r2.success) {
                                        if (r2.data.upgraded || r2.data.resumed || r2.data.already_active) {
                                            AAP_UI.toast(r2.data.message, 'success');
                                            setTimeout(function() {
                                                location.reload();
                                            }, 1400);
                                            return;
                                        }
                                        if (r2.data.client_secret) {
                                            AAP_UI.checkout({ clientSecret: r2.data.client_secret });
                                            button.prop('disabled', false).text(originalText);
                                            return;
                                        }
                                        if (r2.data.checkout_url) {
                                            window.location.href = r2.data.checkout_url;
                                            return;
                                        }
                                    }
                                    var msg = (r2.data && r2.data.message) ? r2.data.message : 'Checkout could not be started.';
                                    AAP_UI.alert({ title: 'Checkout', message: msg, type: 'error' });
                                    button.prop('disabled', false).text(originalText);
                                },
                                error: function() {
                                    AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
                                    button.prop('disabled', false).text(originalText);
                                }
                            });
                        });
                        return;
                    }

                    AAP_UI.toast(response.data.message || 'Done.', 'success');
                    setTimeout(function() {
                        location.reload();
                    }, 900);
                },
                error: function() {
                    AAP_UI.alert({ title: 'Network error', message: 'An error occurred. Please try again.', type: 'error' });
                    button.prop('disabled', false).text(originalText);
                }
            });
        });
    });
});
