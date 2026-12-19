define([], function() {
    const normalize = value => value.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');

    function init() {
        const search = document.getElementById('kb-team-search');
        if (!search) {
            return;
        }
        const cards = Array.from(document.querySelectorAll('[data-roster]'));
        const filters = document.querySelectorAll('[data-roster-filter]');
        let scope = 'all';
        const update = () => {
            const term = normalize(search.value);
            cards.forEach(card => {
                card.hidden = !normalize(card.dataset.roster).includes(term) ||
                    (scope !== 'all' && card.dataset[scope] !== '1');
            });
            filters.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.rosterFilter === scope)));
            document.getElementById('kb-team-no-match').hidden = cards.some(card => !card.hidden);
        };
        search.addEventListener('input', update);
        filters.forEach(button => button.addEventListener('click', () => {
            scope = button.dataset.rosterFilter;
            update();
        }));
        const dialog = document.querySelector('.kb-team-dialog');
        if (!dialog) {
            return;
        }
        const tabs = Array.from(dialog.querySelectorAll('[role=tab]'));
        const activate = selected => {
            tabs.forEach(tab => {
                const active = tab === selected;
                tab.classList.toggle('active', active);
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
                document.getElementById(tab.getAttribute('aria-controls')).hidden = !active;
            });
            selected.focus();
            dialog.querySelector('.kb-team-content').scrollTop = 0;
        };
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activate(tab));
            tab.addEventListener('keydown', event => {
                const keys = {ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: tabs.length - 1};
                if (Object.prototype.hasOwnProperty.call(keys, event.key)) {
                    event.preventDefault();
                    activate(tabs[(keys[event.key] + tabs.length) % tabs.length]);
                }
            });
        });
        dialog.querySelector('[data-close-team]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            const url = new URL(window.location.href);
            url.searchParams.delete('details');
            window.history.replaceState(null, '', url.href);
        });
        dialog.showModal();
    }
    return {init: init};
});
