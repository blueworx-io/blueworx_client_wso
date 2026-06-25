(function() {
    document.addEventListener('DOMContentLoaded', function() {
        var form = document.querySelector('.acf-form');
        if (!form) return;

        var submitBtn = form.querySelector('[type="submit"]');
        if (!submitBtn) return;

        function getRequiredFields() {
            return form.querySelectorAll('.acf-field[data-required="1"] input, .acf-field[data-required="1"] select, .acf-field[data-required="1"] textarea');
        }

        function getMissingFields() {
            var missing = [];
            form.querySelectorAll('.acf-field[data-required="1"]').forEach(function(fieldWrap) {
                var input = fieldWrap.querySelector('input, select, textarea');
                var label = fieldWrap.querySelector('.acf-label label');
                var labelText = label ? label.textContent.replace('*', '').trim() : 'Unknown field';
                if (!input || !input.value || input.value.trim() === '') {
                    missing.push(labelText);
                }
            });
            return missing;
        }

        submitBtn.addEventListener('click', function(e) {
            var missing = getMissingFields();
            if (missing.length > 0) {
                e.preventDefault();
                var message = 'Please complete the following required fields:\n\n- ' + missing.join('\n- ');
                alert(message);
            }
        });
    });
})();
