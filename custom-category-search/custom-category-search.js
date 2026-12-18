jQuery(function ($) {
	var $input = $('#custom-category-search');
	var $results = $('#custom-category-results');
	var $empty = $('#custom-no-results');
	var timer;

	$input.on('input', function () {
		var query = $(this).val();
		clearTimeout(timer);

		if (query.length <= 2) {
			$results.empty().hide();
			$empty.hide();
			return;
		}

		// Debounce: wait until the user stops typing.
		timer = setTimeout(function () {
			$.post(custom_category_search_ajax.ajax_url, {
				action: 'custom_category_search',
				search_query: query
			}, function (html) {
				if (html) {
					$results.html(html).show();
					$empty.hide();
				} else {
					$results.empty().hide();
					$empty.show();
				}
			});
		}, 250);
	});

	// Close the dropdown on an outside click.
	$(document).on('click', function (e) {
		if (!$(e.target).closest('.custom-category-search-container').length) {
			$results.hide();
		}
	});
});
