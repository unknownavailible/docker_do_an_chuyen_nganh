define([], function() {
    return {
        init: function() {
            var search = document.getElementById('kanban-term-course-search');
            var options = document.querySelectorAll('.kanban-term-course-option');

            if (search) {
                search.addEventListener('input', function() {
                    var query = this.value.trim().toLocaleLowerCase();
                    options.forEach(function(option) {
                        var name = option.dataset.courseName || '';
                        option.hidden = query !== '' && name.indexOf(query) === -1;
                    });
                });
            }

            var yearFilter = document.getElementById('kanban-academic-year');
            if (yearFilter) {
                yearFilter.addEventListener('change', function() {
                    this.form.submit();
                });
            }

            document.querySelectorAll('form[data-term-delete]').forEach(function(form) {
                form.addEventListener('submit', function(e) {
                    var button = e.submitter || form.querySelector('button[type="submit"]');
                    if (button && !window.confirm(button.dataset.confirm || '')) {
                        e.preventDefault();
                    }
                });
            });
        }
    };
});
