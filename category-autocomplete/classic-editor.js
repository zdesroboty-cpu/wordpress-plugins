jQuery(document).ready(function($) {
    // Find the new category input field
    var newCategoryInput = $('#newcategory');

    // Add autocomplete
    newCategoryInput.autocomplete({
        source: function(request, response) {
            $.ajax({
                url: cac_vars.ajax_url,
                dataType: 'json',
                data: {
                    action: 'cac_search_categories',
                    term: request.term,
                    nonce: cac_vars.nonce
                },
                success: function(data) {
                    response(data);
                }
            });
        },
        select: function(event, ui) {
            var categoryName = ui.item.value;

            // Check if the category exists
            $.ajax({
                url: cac_vars.ajax_url,
                method: 'POST',
                data: {
                    action: 'cac_check_category',
                    category_name: categoryName,
                    nonce: cac_vars.nonce
                },
                success: function(response) {
                    if (response.exists) {
                        // If the category exists, check the checkbox
                        $('input[name="post_category[]"][value="' + response.category_id + '"]').prop('checked', true);
                    } else {
                        // If the category does not exist, add it
                        newCategoryInput.val(categoryName);
                        $('#category-add-submit').click();
                    }
                }
            });
        }
    });
});