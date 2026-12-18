define([], function() {
    function normalize(text) {
        return text.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
    }
    return {init: function() {
        var query = document.getElementById('kb-team-query');
        if (!query) { return; }
        var rows = document.querySelectorAll('[data-student]');
        var form = query.form;
        var scope = form.querySelector('[data-team-filter]').dataset.teamFilter;
        var limit = form.querySelector('#kb-limit');
        var fieldset = form.querySelector('[data-cap]');
        var buttons = form.querySelectorAll('[data-team-filter]');
        var submit = form.querySelector('[type=submit]');
        function sync() {
            var count = 0;
            var found = false;
            var search = normalize(query.value);
            var maximum = Number(limit ? limit.value : fieldset.dataset.cap);
            rows.forEach(function(row) {
                var leader = row.querySelector('input[type=radio]');
                var member = row.querySelector('input[type=checkbox]');
                member.disabled = leader ? leader.checked : !!row.querySelector('.fa-star');
                if (member.disabled) { member.checked = true; }
                if (member.checked) { count++; }
                var match = scope === 'all' || (scope === 'members' ? member.checked : !member.checked);
                row.hidden = !match || !normalize(row.dataset.student).includes(search);
                found = found || !row.hidden;
            });
            buttons.forEach(function(button) {
                button.setAttribute('aria-pressed', String(button.dataset.teamFilter === scope));
            });
            document.getElementById('kb-team-empty').hidden = found;
            document.getElementById('kb-team-count').textContent = count;
            var over = maximum > 0 && count > maximum;
            document.getElementById('kb-over-limit').hidden = !over;
            if (submit) { submit.disabled = over; }
        }
        buttons.forEach(function(button) {
            button.addEventListener('click', function() {
                scope = button.dataset.teamFilter;
                query.value = '';
                sync();
            });
        });
        form.addEventListener('input', sync);
        form.addEventListener('change', sync);
        query.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') { e.preventDefault(); }
        });
        sync();
    }};
});
