jQuery(document).ready(function($) {
    'use strict';
    
    var currentStep = 1;
    var selectedCity = '';
    var selectedPlaceId = null;
    var selectedPlace = null;
    var selectedStartDate = null;
    var selectedEndDate = null;
    var datePicker = null;
    var bookedDates = [];
    var bookedRanges = [];
    
    // Step navigation
    $('.aap-next-step').on('click', function() {
        var nextStep = parseInt($(this).data('next'));
        if (validateCurrentStep(currentStep)) {
            goToStep(nextStep);
        }
    });
    
    $('.aap-prev-step').on('click', function() {
        var prevStep = parseInt($(this).data('prev'));
        goToStep(prevStep);
    });
    
    function goToStep(step) {
        $('.aap-rental-step[data-step="' + currentStep + '"]').fadeOut(300, function() {
            $('.aap-rental-step[data-step="' + step + '"]').fadeIn(300);
            currentStep = step;
            
            // Load places when reaching step 2
            if (step === 2) {
                loadPlaces();
            }
            // Load calendar when reaching step 3
            else if (step === 3) {
                loadCalendar();
            }
        });
    }
    
    function validateCurrentStep(step) {
        if (step === 1) {
            selectedCity = $('#rental-city').val();
            if (!selectedCity) {
                alert('Please select a city');
                return false;
            }
            return true;
        } else if (step === 2) {
            // Check both the hidden input and the global variable
            var placeIdFromInput = $('#selected-place-id').val();
            if (!selectedPlaceId && placeIdFromInput) {
                selectedPlaceId = placeIdFromInput;
            }
            if (!selectedPlaceId) {
                alert('Please select an advertisement place');
                return false;
            }
            // Ensure the hidden input is set
            if (!placeIdFromInput && selectedPlaceId) {
                $('#selected-place-id').val(selectedPlaceId);
            }
            return true;
        } else if (step === 3) {
            if (!selectedStartDate || !selectedEndDate) {
                alert('Please select a booking period on the calendar');
                return false;
            }
            return true;
        } else if (step === 4) {
            // Image URL is optional, so no validation needed
            return true;
        } else if (step === 5) {
            // Validate user information
            var email = $('#rental-email').val() || $('input[name="email"]').val() || '';
            var first_name = $('#rental-first-name').val() || $('input[name="first_name"]').val() || '';
            var last_name = $('#rental-last-name').val() || $('input[name="last_name"]').val() || '';
            
            // Check if user is logged in (if hidden email field exists, user is logged in)
            var isLoggedIn = $('input[name="email"][type="hidden"]').length > 0;
            
            if (!isLoggedIn) {
                if (!email || email.trim() === '') {
                    alert('Email is required');
                    return false;
                }
                if (!first_name || first_name.trim() === '') {
                    alert('First name is required');
                    return false;
                }
                if (!last_name || last_name.trim() === '') {
                    alert('Last name is required');
                    return false;
                }
            }
            
            return true;
        }
        return true;
    }
    
    // Load advertisement places for selected city
    function loadPlaces() {
        if (!selectedCity) {
            return;
        }
        
        $('#aap-places-loading').show();
        $('#aap-places-error').hide();
        $('#aap-places-list').hide();
        
        $.ajax({
            url: aapBannerRental.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_get_advertisement_places',
                nonce: aapBannerRental.nonce,
                city: selectedCity
            },
            success: function(response) {
                $('#aap-places-loading').hide();
                
                if (response.success && response.data.places && response.data.places.length > 0) {
                    // Store places data in a variable for easy access
                    var placesData = {};
                    response.data.places.forEach(function(place) {
                        placesData[place.id] = place;
                    });
                    
                    var html = '';
                    response.data.places.forEach(function(place) {
                        html += '<label class="aap-banner-type-option">';
                        html += '<input type="radio" name="place_id" value="' + place.id + '">';
                        html += '<div class="aap-banner-type-card">';
                        html += '<strong>' + place.name + '</strong>';
                        html += '<span class="aap-banner-price">$' + place.price.toFixed(2) + '/month</span>';
                        if (place.description) {
                            html += '<p style="margin-top: 8px; font-size: 13px; color: #666;">' + place.description + '</p>';
                        }
                        html += '</div>';
                        html += '</label>';
                    });
                    $('#aap-places-list').html(html).show();
                    
                    // Handle place selection - use both change and click events
                    function handlePlaceSelection(placeId) {
                        if (!placesData[placeId]) {
                            console.error('Place data not found for ID:', placeId);
                            return;
                        }
                        
                        var placeData = placesData[placeId];
                        selectedPlaceId = placeData.id;
                        selectedPlace = placeData;
                        $('#selected-place-id').val(selectedPlaceId);
                        
                        // Enable the Next button
                        var $nextButton = $('#continue-to-calendar');
                        $nextButton.prop('disabled', false).removeClass('disabled').css({
                            'opacity': '1',
                            'cursor': 'pointer',
                            'pointer-events': 'auto'
                        });
                        
                        // Visual feedback - highlight selected card
                        $('.aap-banner-type-option').removeClass('selected');
                        $('input[name="place_id"][value="' + placeId + '"]').closest('.aap-banner-type-option').addClass('selected');
                        
                        console.log('Place selected:', selectedPlaceId, placeData);
                    }
                    
                    // Handle radio button change
                    $('#aap-places-list').off('change', 'input[name="place_id"]').on('change', 'input[name="place_id"]', function() {
                        var placeId = parseInt($(this).val());
                        handlePlaceSelection(placeId);
                    });
                    
                    // Also handle clicks on the label/card to ensure radio is checked
                    $('#aap-places-list').off('click', '.aap-banner-type-option').on('click', '.aap-banner-type-option', function(e) {
                        var $option = $(this);
                        var $radio = $option.find('input[name="place_id"]');
                        if ($radio.length) {
                            var placeId = parseInt($radio.val());
                            $radio.prop('checked', true).trigger('change');
                        }
                    });
                } else {
                    $('#aap-places-error').text('No advertisement places available for this city.').show();
                }
            },
            error: function() {
                $('#aap-places-loading').hide();
                $('#aap-places-error').text('An error occurred. Please try again.').show();
            }
        });
    }
    
    // Load calendar with availability
    function loadCalendar() {
        if (!selectedCity || !selectedPlaceId) {
            return;
        }
        
        $('#aap-availability-loading').show();
        $('#aap-availability-error').hide();
        $('#aap-date-range-picker').hide();
        
        $.ajax({
            url: aapBannerRental.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aap_get_booked_dates',
                nonce: aapBannerRental.nonce,
                place_id: selectedPlaceId,
                city: selectedCity
            },
            success: function(response) {
                $('#aap-availability-loading').hide();
                
                if (response.success) {
                    bookedDates = response.data.booked_dates || [];
                    bookedRanges = response.data.booked_ranges || [];
                    initCalendar();
                } else {
                    $('#aap-availability-error').text(response.data.message || 'Failed to load availability.').show();
                }
            },
            error: function() {
                $('#aap-availability-loading').hide();
                $('#aap-availability-error').text('An error occurred. Please try again.').show();
            }
        });
    }
    
    // Initialize Flatpickr calendar
    function initCalendar() {
        var dateInput = document.getElementById('aap-date-range-picker');
        if (!dateInput) {
            console.error('Date picker input not found');
            return;
        }
        
        // Destroy existing picker if any
        if (datePicker) {
            datePicker.destroy();
        }
        
        // Prepare disabled dates (booked dates) - Flatpickr accepts date strings or Date objects
        var disabledDates = bookedDates.map(function(dateStr) {
            // Convert YYYY-MM-DD string to Date object for Flatpickr
            var parts = dateStr.split('-');
            return new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
        });
        
        // Initialize Flatpickr with range mode
        datePicker = flatpickr(dateInput, {
            mode: 'range',
            dateFormat: 'Y-m-d',
            minDate: 'today',
            maxDate: new Date(new Date().setFullYear(new Date().getFullYear() + 1)),
            disable: disabledDates.length > 0 ? disabledDates : [],
            enableTime: false,
            allowInput: false,
            clickOpens: true,
            onChange: function(selectedDates, dateStr, instance) {
                if (selectedDates.length === 2) {
                    // Both start and end dates selected
                    var start = selectedDates[0];
                    var end = selectedDates[1];
                    
                    // Check if any dates in range are booked
                    var hasConflict = false;
                    var current = new Date(start);
                    while (current <= end) {
                        var dateStr = current.toISOString().split('T')[0];
                        if (bookedDates.indexOf(dateStr) !== -1) {
                            hasConflict = true;
                            break;
                        }
                        current.setDate(current.getDate() + 1);
                    }
                    
                    if (hasConflict) {
                        alert('Some dates in your selection are already booked. Please select a different period.');
                        instance.clear();
                        selectedStartDate = null;
                        selectedEndDate = null;
                        $('#booking-start-date').val('');
                        $('#booking-end-date').val('');
                        $('#selected-dates-display').hide();
                        $('#continue-to-details').prop('disabled', true);
                        return;
                    }
                    
                    selectedStartDate = start.toISOString().split('T')[0];
                    selectedEndDate = end.toISOString().split('T')[0];
                    $('#booking-start-date').val(selectedStartDate);
                    $('#booking-end-date').val(selectedEndDate);
                    updateSelectedDates();
                } else if (selectedDates.length === 1) {
                    // Only start date selected, waiting for end date
                    selectedStartDate = selectedDates[0].toISOString().split('T')[0];
                    $('#booking-start-date').val(selectedStartDate);
                    $('#selected-dates-display').hide();
                    $('#continue-to-details').prop('disabled', true);
                } else {
                    // No dates selected
                    selectedStartDate = null;
                    selectedEndDate = null;
                    $('#booking-start-date').val('');
                    $('#booking-end-date').val('');
                    $('#selected-dates-display').hide();
                    $('#continue-to-details').prop('disabled', true);
                }
            }
        });
        
        $('#aap-date-range-picker').show();
    }
    
    // Update selected dates display
    function updateSelectedDates() {
        if (selectedStartDate && selectedEndDate && selectedPlace) {
            var start = new Date(selectedStartDate);
            var end = new Date(selectedEndDate);
            var days = Math.ceil((end - start) / (1000 * 60 * 60 * 24)) + 1;
            var months = Math.ceil(days / 30);
            
            var startFormatted = start.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
            var endFormatted = end.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
            
            $('#selected-dates-text').text(startFormatted + ' to ' + endFormatted + ' (' + days + ' days)');
            
            // Calculate total price
            var monthlyPrice = selectedPlace.price;
            var totalPrice = (monthlyPrice * months).toFixed(2);
            $('#total-price-amount').text(totalPrice);
            $('#selected-dates-display').show();
            $('#continue-to-details').prop('disabled', false);
        }
    }
    
    // Reload places when city changes
    $('#rental-city').on('change', function() {
        selectedCity = $(this).val();
        if (currentStep >= 2) {
            selectedPlaceId = null;
            selectedPlace = null;
            $('#selected-place-id').val('');
            $('#continue-to-calendar').prop('disabled', true);
        }
    });
    
    // Render month calendar
    function renderMonthCalendar() {
        var calendar = $('#aap-month-calendar');
        calendar.empty();
        
        if (availableMonths.length === 0) {
            calendar.html('<p class="aap-alert aap-alert-warning">No available months found for this banner slot.</p>');
            calendar.show();
            return;
        }
        
        var html = '<div class="aap-month-grid">';
        var currentDate = new Date();
        currentDate.setDate(1); // First day of month
        
        for (var i = 0; i < 12; i++) {
            var monthKey = currentDate.getFullYear() + '-' + String(currentDate.getMonth() + 1).padStart(2, '0');
            var monthName = currentDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
            var isAvailable = availableMonths.indexOf(monthKey) !== -1;
            var isBooked = bookedMonths.indexOf(monthKey) !== -1;
            
            var monthClass = 'aap-month-option';
            if (isBooked) {
                monthClass += ' aap-month-booked';
            } else if (isAvailable) {
                monthClass += ' aap-month-available';
            } else {
                monthClass += ' aap-month-unavailable';
            }
            
            html += '<div class="' + monthClass + '" data-month="' + monthKey + '" data-available="' + (isAvailable ? '1' : '0') + '">';
            html += '<strong>' + monthName + '</strong>';
            if (isBooked) {
                html += '<span class="aap-month-status">Booked</span>';
            } else if (isAvailable) {
                html += '<span class="aap-month-status">Available</span>';
            }
            html += '</div>';
            
            currentDate.setMonth(currentDate.getMonth() + 1);
        }
        
        html += '</div>';
        calendar.html(html);
        calendar.show();
        
        // Month selection
        $('.aap-month-available').on('click', function() {
            var month = $(this).data('month');
            
            if (!selectedStartMonth) {
                // First selection - set as start
                selectedStartMonth = month;
                selectedEndMonth = month;
                $(this).addClass('aap-month-selected aap-month-start');
                updateSelectedMonths();
            } else if (!selectedEndMonth || month === selectedStartMonth) {
                // Reset selection
                $('.aap-month-selected').removeClass('aap-month-selected aap-month-start aap-month-end');
                selectedStartMonth = month;
                selectedEndMonth = month;
                $(this).addClass('aap-month-selected aap-month-start');
                updateSelectedMonths();
            } else {
                // Set end month
                var startIndex = availableMonths.indexOf(selectedStartMonth);
                var endIndex = availableMonths.indexOf(month);
                
                if (endIndex < startIndex) {
                    // Swap if end is before start
                    var temp = selectedStartMonth;
                    selectedStartMonth = month;
                    selectedEndMonth = temp;
                    startIndex = availableMonths.indexOf(selectedStartMonth);
                    endIndex = availableMonths.indexOf(selectedEndMonth);
                }
                
                // Validate all months in range are available
                var allAvailable = true;
                for (var i = startIndex; i <= endIndex; i++) {
                    if (bookedMonths.indexOf(availableMonths[i]) !== -1) {
                        allAvailable = false;
                        break;
                    }
                }
                
                if (allAvailable) {
                    $('.aap-month-selected').removeClass('aap-month-selected aap-month-start aap-month-end');
                    selectedEndMonth = month;
                    
                    // Highlight all months in range
                    for (var i = startIndex; i <= endIndex; i++) {
                        var monthKey = availableMonths[i];
                        $('.aap-month-option[data-month="' + monthKey + '"]').addClass('aap-month-selected');
                        if (i === startIndex) {
                            $('.aap-month-option[data-month="' + monthKey + '"]').addClass('aap-month-start');
                        }
                        if (i === endIndex) {
                            $('.aap-month-option[data-month="' + monthKey + '"]').addClass('aap-month-end');
                        }
                    }
                    updateSelectedMonths();
                } else {
                    alert('Some months in your selection are already booked. Please select a different range.');
                }
            }
        });
    }
    
    function updateSelectedMonths() {
        if (selectedStartMonth && selectedEndMonth) {
            var startDate = new Date(selectedStartMonth + '-01');
            var endDate = new Date(selectedEndMonth + '-01');
            
            var startFormatted = startDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
            var endFormatted = endDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
            
            var monthCount = 0;
            var startIndex = availableMonths.indexOf(selectedStartMonth);
            var endIndex = availableMonths.indexOf(selectedEndMonth);
            
            if (startIndex !== -1 && endIndex !== -1) {
                monthCount = endIndex - startIndex + 1;
            }
            
            $('#booking-start-month').val(selectedStartMonth);
            $('#booking-end-month').val(selectedEndMonth);
            $('#selected-months-text').text(startFormatted + ' to ' + endFormatted + ' (' + monthCount + ' month' + (monthCount !== 1 ? 's' : '') + ')');
            
            // Calculate total price
            var monthlyPrice = selectedBannerType === 'top' ? 200 : 100;
            var totalPrice = monthlyPrice * monthCount;
            $('#total-price-amount').text(totalPrice.toFixed(2));
            $('#selected-months-display').show();
            $('#continue-to-details').prop('disabled', false);
        } else {
            $('#selected-months-display').hide();
            $('#continue-to-details').prop('disabled', true);
        }
    }
    
    // Form submission
    $('#aap-banner-rental-form').on('submit', function(e) {
        e.preventDefault();
        
        // Final validation before submission
        if (!selectedCity) {
            alert('Please select a city');
            return false;
        }
        
        if (!selectedPlaceId) {
            alert('Please select an advertisement place');
            return false;
        }
        
        if (!selectedStartDate || !selectedEndDate) {
            alert('Please select booking dates');
            return false;
        }
        
        // Get user information - check both visible fields and hidden fields
        var email = $('#rental-email').val() || $('input[name="email"]').val() || '';
        var first_name = $('#rental-first-name').val() || $('input[name="first_name"]').val() || '';
        var last_name = $('#rental-last-name').val() || $('input[name="last_name"]').val() || '';
        var phone = $('#rental-phone').val() || $('input[name="phone"]').val() || '';
        
        // Validate required fields (only for non-logged-in users)
        if (!email || email.trim() === '') {
            alert('Email is required');
            return false;
        }
        
        if (!first_name || first_name.trim() === '') {
            alert('First name is required');
            return false;
        }
        
        if (!last_name || last_name.trim() === '') {
            alert('Last name is required');
            return false;
        }
        
        var form = $(this);
        var submitButton = form.find('button[type="submit"]');
        var originalText = submitButton.html();
        
        // Prepare form data
        var formData = {
            action: 'aap_process_banner_purchase',
            nonce: aapBannerRental.nonce,
            city: selectedCity,
            place_id: selectedPlaceId,
            booking_start_date: selectedStartDate,
            booking_end_date: selectedEndDate,
            image_url: $('#banner-image-url').val() || '',
            link_url: $('#banner-link-url').val() || '',
            title: $('#banner-title').val() || '',
            email: email,
            first_name: first_name,
            last_name: last_name,
            phone: phone
        };
        
        // Debug logging (remove in production if needed)
        console.log('Banner Rental Form Data:', formData);
        
        // Final check - ensure all critical fields are present
        if (!formData.city || !formData.place_id || !formData.booking_start_date || !formData.booking_end_date) {
            console.error('Missing required fields:', {
                city: formData.city,
                place_id: formData.place_id,
                booking_start_date: formData.booking_start_date,
                booking_end_date: formData.booking_end_date
            });
            alert('Please complete all steps: select city, advertisement place, and booking dates.');
            return false;
        }
        
        if (!formData.email || !formData.first_name || !formData.last_name) {
            console.error('Missing user information:', {
                email: formData.email,
                first_name: formData.first_name,
                last_name: formData.last_name
            });
            alert('Please fill in all required user information.');
            return false;
        }
        
        submitButton.prop('disabled', true).html('<span class="spinner is-active"></span> Processing...');
        
        // Helper — show an error using AAP_UI when present, fall back to native alert otherwise.
        function showError(title, message) {
            if (window.AAP_UI && typeof window.AAP_UI.alert === 'function') {
                window.AAP_UI.alert({ title: title || 'Error', message: message, type: 'error' });
            } else {
                alert(message);
            }
        }

        $.ajax({
            url: aapBannerRental.ajaxUrl,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    // Embedded Checkout — Stripe will navigate the parent window to return_url
                    // (which carries `aap_banner_success=1`) once the payment is complete; the
                    // existing handle_stripe_return() finalizes the booking from there.
                    if (response.data.client_secret && window.AAP_UI && typeof window.AAP_UI.checkout === 'function') {
                        window.AAP_UI.checkout({ clientSecret: response.data.client_secret });
                        submitButton.prop('disabled', false).html(originalText);
                        return;
                    }
                    // Fallback to hosted Checkout redirect when client_secret isn't available
                    // (e.g. publishable key missing or AAP_UI not loaded for any reason).
                    if (response.data.checkout_url) {
                        window.location.href = response.data.checkout_url;
                        return;
                    }
                    showError('Checkout unavailable', 'Could not start the secure checkout. Please try again or contact support.');
                    submitButton.prop('disabled', false).html(originalText);
                } else {
                    var errorMsg = response.data.message || 'An error occurred. Please try again.';
                    if (response.data.error_code === 'stripe_not_configured') {
                        errorMsg = 'Stripe payment gateway is not configured. Please contact the site administrator.';
                    } else if (response.data.error_code === 'checkout_creation_failed') {
                        errorMsg = 'Failed to create checkout session. Please check your Stripe API keys in the admin settings.';
                    } else if (response.data.error_code === 'not_available') {
                        errorMsg = 'The selected months are no longer available. Please select different months.';
                        loadAvailability();
                    }
                    showError('Could not complete purchase', errorMsg);
                    submitButton.prop('disabled', false).html(originalText);
                }
            },
            error: function() {
                showError('Network error', 'An error occurred. Please try again.');
                submitButton.prop('disabled', false).html(originalText);
            }
        });
    });
    
});
