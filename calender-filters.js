document.querySelectorAll('.calender-agenda').forEach(calendar => {
    const filters = calendar.querySelector('.calender-filters');
    if (!filters) return;

    const buttons = filters.querySelectorAll('button[data-type]');
    function selectType(type) {
        buttons.forEach(button => {
            const selected = button.dataset.type === type;
            button.setAttribute('aria-pressed', String(selected));
        });
        calendar.querySelectorAll('.calender-group').forEach(group => {
            let visible = false;
            group.querySelectorAll('article[data-type]').forEach(event => {
                const matches = !type || event.dataset.type === type;
                event.hidden = !matches;
                if (matches) visible = true;
            });
            group.hidden = !visible;
        });
    }

    buttons.forEach(button => button.addEventListener('click', () => selectType(button.dataset.type)));
    selectType('');
    filters.hidden = false;
});
