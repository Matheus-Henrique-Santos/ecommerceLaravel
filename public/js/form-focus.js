/**
 * Takes keyboard and screen reader users to the first field with an error.
 *
 * Plain forms come back as a new page, so the field is focused on load. Livewire forms stay
 * on the page: Livewire disables the button while the request runs (and the browser then
 * drops its focus to <body>), so the button being enabled again marks the end of the request.
 * With no field to fix, the focus goes back to the button instead of the top of the page.
 */
(() => {
    const INVALID = '[aria-invalid="true"]';

    const pageField = document.querySelector(`form[method="POST"] ${INVALID}`);
    if (pageField) {
        pageField.focus();
        // Going to the #section of the URL (as the newsletter form does) clears the focus once loaded.
        window.addEventListener('load', () => {
            requestAnimationFrame(() => {
                if (document.activeElement === document.body) pageField.focus();
            });
        });
    }

    const followRequest = (form, button) => {
        const observer = new MutationObserver(() => {
            if (button.disabled) return;
            observer.disconnect();

            // Next frame: the new HTML, with or without errors, is already in place.
            requestAnimationFrame(() => {
                const field = form.querySelector(INVALID);
                if (field) field.focus();
                else if (button.isConnected && document.activeElement === document.body) {
                    button.focus({ preventScroll: true });
                }
            });
        });

        observer.observe(button, { attributeFilter: ['disabled'] });
    };

    document.addEventListener(
        'submit',
        ({ target: form, submitter }) => {
            if (submitter && form.hasAttribute('wire:submit')) followRequest(form, submitter);
        },
        { capture: true },
    );

    // A second action that also checks the fields, like sending a test of the newsletter.
    document.addEventListener(
        'click',
        ({ target }) => {
            const button = target.closest('button[data-validates]');
            if (button?.form) followRequest(button.form, button);
        },
        { capture: true },
    );
})();
