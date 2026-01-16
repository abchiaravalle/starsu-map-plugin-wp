(function($) {
    'use strict';
    
    $(document).ready(function() {
        var linkIndex = $('.ac_map_location_link_item').length;
        
        // Add link button
        $('#ac_map_location_add_link').on('click', function() {
            var html = '<div class="ac_map_location_link_item" style="margin-bottom: 10px; padding: 10px; border: 1px solid #ddd; background: #f9f9f9;">' +
                '<div style="display: flex; gap: 10px; align-items: center;">' +
                '<input type="text" name="ac_map_location_links[' + linkIndex + '][label]" value="" class="regular-text" style="flex: 1;" required />' +
                '<input type="text" name="ac_map_location_links[' + linkIndex + '][url]" value="" class="regular-text" style="flex: 1;" required />' +
                '<button type="button" class="button remove-link" style="background: #dc3232; color: white; border-color: #dc3232;">Remove</button>' +
                '</div>' +
                '</div>';
            $('#ac_map_location_links_container').append(html);
            linkIndex++;
        });
        
        // Remove link button
        $(document).on('click', '.remove-link', function() {
            $(this).closest('.ac_map_location_link_item').remove();
        });
        
        // Find coordinates from address
        $('#ac_map_location_find_coords').on('click', function() {
            var address = $('#ac_map_location_address').val();
            var $button = $(this);
            var $result = $('#ac_map_location_coords_result');
            
            if (!address) {
                alert('Please enter an address first');
                return;
            }
            
            $button.prop('disabled', true).text('Finding...');
            $result.hide();
            
            // Use Nominatim (OpenStreetMap) geocoding service (free, no API key required)
            var geocodeUrl = 'https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(address);
            
            $.ajax({
                url: geocodeUrl,
                type: 'GET',
                dataType: 'json',
                headers: {
                    'User-Agent': 'AC-Immersive-Map-WordPress-Plugin/1.0'
                },
                success: function(data) {
                    if (data && data.length > 0) {
                        var lat = parseFloat(data[0].lat);
                        var lon = parseFloat(data[0].lon);
                        var coords = lat.toFixed(6) + ', ' + lon.toFixed(6);
                        $('#ac_map_location_coordinates').val(coords);
                        $result.html('<strong>Coordinates found:</strong> ' + coords + '<br><small>' + data[0].display_name + '</small>').show();
                    } else {
                        $result.html('<strong>Error:</strong> Could not find coordinates for this address. Please enter them manually.').show();
                    }
                },
                error: function() {
                    $result.html('<strong>Error:</strong> Could not connect to geocoding service. Please enter coordinates manually.').show();
                },
                complete: function() {
                    $button.prop('disabled', false).text('Find Coordinates from Address');
                }
            });
        });
    });
    
})(jQuery);
