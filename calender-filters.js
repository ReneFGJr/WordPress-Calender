document.querySelectorAll('.calender').forEach(calendar => {
    const filters = calendar.querySelector('.calender-filters');
    if (!filters) return;

    const buttons = filters.querySelectorAll('button[data-type]');
    function selectType(type) {
        buttons.forEach(button => {
            const selected = button.dataset.type === type;
            button.setAttribute('aria-pressed', String(selected));
            button.style.backgroundColor = selected ? '#1e293b' : '#fff';
            button.style.color = selected ? '#fff' : '#1e293b';
        });
        calendar.querySelectorAll('.calender-group').forEach(group => {
            let visible = false;
            group.querySelectorAll('article[data-type]').forEach(event => {
                const matches = !type || event.dataset.type === type;
                event.style.display = matches ? 'flex' : 'none';
                if (matches) visible = true;
            });
            group.style.display = visible ? '' : 'none';
        });
    }

    buttons.forEach(button => button.addEventListener('click', () => selectType(button.dataset.type)));
    selectType('');
    filters.hidden = false;
});
