// Opens and closes the header's mobile menu and its Admin / account dropdowns.
// Each button's aria-expanded attribute holds the state, and _header.scss shows
// or hides the panel based on it.

const header = document.querySelector('.site-header');

if(header)
{
    const toggles = header.querySelectorAll('[aria-controls]');
    const dropdowns = header.querySelectorAll('.site-dropdown-toggle');

    const isOpen = toggle => toggle.getAttribute('aria-expanded') === 'true';
    const setOpen = (toggle, open) => toggle.setAttribute('aria-expanded', String(open));

    toggles.forEach(toggle =>
    {
        toggle.addEventListener('click', () =>
        {
            const open = !isOpen(toggle);

            // Only one dropdown is open at a time
            dropdowns.forEach(other => setOpen(other, false));
            setOpen(toggle, open);
        });
    });

    // Close when clicking or tabbing away
    const closeIfOutside = event =>
    {
        toggles.forEach(toggle =>
        {
            const group = toggle.closest('.site-dropdown') || header;

            if(!group.contains(event.target))
            {
                setOpen(toggle, false);
            }
        });
    };

    document.addEventListener('click', closeIfOutside);
    document.addEventListener('focusin', closeIfOutside);

    // Escape closes whatever is open and puts the focus back on its button
    document.addEventListener('keydown', event =>
    {
        if(event.key !== 'Escape')
        {
            return;
        }

        toggles.forEach(toggle =>
        {
            if(isOpen(toggle))
            {
                setOpen(toggle, false);
                toggle.focus();
            }
        });
    });
}
