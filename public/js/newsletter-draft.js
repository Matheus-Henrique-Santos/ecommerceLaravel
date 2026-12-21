/**
 * Keeps what is being written in the newsletter screen in this browser, so the text survives a
 * reload, an expired session or a closed tab. It goes away once the newsletter is sent.
 */
document.addEventListener('alpine:init', () => {
    const KEY = 'newsletter-draft';

    window.Alpine.data('newsletterDraft', () => ({
        init() {
            if (this.$wire.subject || this.$wire.body) return;
            try {
                const draft = JSON.parse(localStorage.getItem(KEY) ?? 'null');
                if (!draft) return;
                this.$wire.subject = String(draft.subject ?? '');
                this.$wire.body = String(draft.body ?? '');
            } catch {
                // Storage blocked or not ours: the screen works without the draft.
            }
        },
        keep() {
            try {
                localStorage.setItem(KEY, JSON.stringify({ subject: this.$wire.subject, body: this.$wire.body }));
            } catch {
                // Same as above.
            }
        },
        forget() {
            try {
                localStorage.removeItem(KEY);
            } catch {
                // Same as above.
            }
        },
    }));
});
