/**
 * Takes the error message away as soon as the field is corrected, without waiting for the form
 * to be sent again.
 *
 * "Corrected" is decided when the field is left (change event), so the message can still be read
 * while typing, and only for a value the browser accepts (required, pattern, min…): the server
 * has the last word when the form is sent. The message keeps its space on the page; collapsing
 * it would move the submit button away from a click that is already under way.
 */
(() => {
    document.addEventListener('change', ({ target: field }) => {
        if (!(field instanceof HTMLElement) || field.getAttribute('aria-invalid') !== 'true') return;
        if (!field.checkValidity()) return;

        field.removeAttribute('aria-invalid');

        const others = (field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((id) => {
            const message = document.getElementById(id);
            if (!message?.classList.contains('form-error')) return id !== '';
            message.toggleAttribute('data-corrected', true);
            return false;
        });

        if (others.length > 0) field.setAttribute('aria-describedby', others.join(' '));
        else field.removeAttribute('aria-describedby');
    });
})();
