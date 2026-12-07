/**
 * "Show 24 more albums": x-data="ogLoadMore" on a wrapper with data-og-more="{name}"
 * holding [data-og-more-list] (the grid block, whose first element lists the items)
 * and [data-og-more-pager] (the load-more block with an a[rel="next"], and the usual pager for
 * visitors without JavaScript).
 * A click fetches the next page, appends its items and takes over its pager.
 * Without JavaScript, or when loading fails, the link simply opens the next page.
 */
export default () => ({
    loading: false,

    async more(event) {
        const link = event.target.closest('a[rel="next"]');
        if (!link || this.loading) return;
        event.preventDefault();
        this.loading = true;

        try {
            const response = await fetch(link.href, { headers: { Accept: 'text/html' } });
            if (!response.ok) throw new Error(String(response.status));

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = page.querySelector(`[data-og-more="${this.$root.dataset.ogMore}"]`);
            const items = [...(next?.querySelector('[data-og-more-list]')?.firstElementChild?.children ?? [])];
            if (items.length === 0) throw new Error('No items');

            const list = this.$root.querySelector('[data-og-more-list]').firstElementChild;
            const added = items.map((item) => document.importNode(item, true));
            list.append(...added);

            this.$root.querySelector('[data-og-more-pager]').replaceWith(document.importNode(next.querySelector('[data-og-more-pager]'), true));

            // Keyboard and screen reader users carry on at the first new album.
            (added[0].querySelector('a, button') ?? added[0]).focus();
        } catch {
            window.location.href = link.href;
        } finally {
            this.loading = false;
        }
    },
});
