jQuery(document).ready(function($) {
    'use strict';
    
    // Open registration modal when signup button is clicked
    $('#aap-signup-button').on('click', function() {
        $('#aap-signup-form-modal').fadeIn(300);
    });
    
    // Close modal when X is clicked
    $('.aap-modal-close').on('click', function() {
        $(this).closest('.aap-modal').fadeOut(300);
    });
    
    // Close modal when clicking outside
    $('.aap-modal').on('click', function(e) {
        if ($(e.target).hasClass('aap-modal')) {
            $(this).fadeOut(300);
        }
    });
    
    // Handle signup form submission
    $('#aap-signup-form').on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var submitButton = form.find('button[type="submit"]');
        var originalText = submitButton.text();
        
        // Get password values
        var password = $('#aap-password').val();
        var passwordConfirm = $('#aap-password-confirm').val();
        
        // Client-side validation
        if (!password || password.length < 8) {
            alert('Password must be at least 8 characters long.');
            return false;
        }
        
        if (password !== passwordConfirm) {
            alert('Passwords do not match. Please try again.');
            return false;
        }
        
        // Disable form and show loading
        form.addClass('aap-loading');
        submitButton.prop('disabled', true).text('Creating Account...');
        
        // Get form data
        var formData = {
            action: 'aap_process_signup',
            nonce: aapData.nonce,
            email: $('#aap-email').val(),
            first_name: $('#aap-first-name').val(),
            last_name: $('#aap-last-name').val(),
            phone: $('#aap-phone').val(),
            password: password,
            password_confirm: passwordConfirm
        };
        
        // Submit via AJAX
        $.ajax({
            url: aapData.ajaxUrl,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    // Redirect to dashboard
                    if (response.data.dashboard_url) {
                        window.location.href = response.data.dashboard_url;
                    } else {
                        // Fallback: reload page
                        window.location.reload();
                    }
                } else {
                    var errorMsg = response.data.message || 'An error occurred. Please try again.';
                    alert(errorMsg);
                    form.removeClass('aap-loading');
                    submitButton.prop('disabled', false).text(originalText);
                }
            },
            error: function() {
                alert('An error occurred. Please try again.');
                form.removeClass('aap-loading');
                submitButton.prop('disabled', false).text(originalText);
            }
        });
    });
});
