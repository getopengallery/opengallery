/*
 * Page behaviour of the admin, loaded at the end of the page. A classic script
 * like uploads.js: keep everything inside functions and import nothing.
 */

/*
 * Makes the results of the admin's global search clickable in every browser.
 *
 * Filament closes the results when the search field loses focus. Safari (and
 * Firefox on macOS) do not focus a link on click, so pressing the mouse on a
 * result blurred the field, the list was hidden before the button was
 * released, and the click never reached the link. Keeping the focus in the
 * field while a result is pressed lets the click go through; Filament then
 * closes the list itself and opens the result.
 */
;(() => {
    if (window.ogKeepsSearchFocus) {
        return
    }

    window.ogKeepsSearchFocus = true

    document.addEventListener('mousedown', (event) => {
        if (event.button !== 0 || ! (event.target instanceof Element)) {
            return
        }

        if (event.target.closest('.fi-global-search-results-ctn a[href], .fi-global-search-results-ctn button')) {
            event.preventDefault()
        }
    }, true)
})()

/*
 * Keeps every row of the admin's photo grids complete (media library, an
 * album's Photos section, the picker, chosen photos).
 *
 * CSS can only wrap photos in order, which leaves a short last row and, on
 * phones, single photos. This splits the photos of a page into the rows
 * closest to the grid's row height (--row) for the current width, and gives
 * each tile its share as --og-basis. Photos keep their shape and order.
 * Only when all photos together would have to grow far too large to fill
 * one row do they keep the normal row height.
 *
 * Livewire removes styles the server did not render, so the observer puts
 * them back before the browser paints.
 */
;(() => {
    if (window.ogJustifiedRows) {
        return
    }

    window.ogJustifiedRows = true

    const GRIDS = '.fi-ta-content-grid, .og-mfield-grid'
    const TILES = ':scope > .fi-ta-record, :scope > .og-mfield-thumb'
    const MAX_STRETCH = 1.75
    const MIN_SHRINK = 0.5
    const LONE_PHOTO_PENALTY = 1

    const watchedGrids = new WeakSet()
    let isQueued = false

    const splitIntoRows = (ratios, width, gap, rowHeight) => {
        const best = [{ cost: 0, start: 0 }]

        for (let end = 1; end <= ratios.length; end++) {
            best[end] = { cost: Infinity, start: end - 1 }
            let ratioSum = 0

            for (let start = end - 1; start >= 0; start--) {
                ratioSum += ratios[start]
                const count = end - start
                const height = (width - gap * (count - 1)) / ratioSum

                if (count > 1 && height < rowHeight * MIN_SHRINK) {
                    break
                }

                const isLone = count === 1 && ratios[start] * rowHeight < width * 0.75
                const cost = best[start].cost + ((height - rowHeight) / rowHeight) ** 2 + (isLone ? LONE_PHOTO_PENALTY : 0)

                if (cost < best[end].cost) {
                    best[end] = { cost, start }
                }
            }
        }

        const rows = []

        for (let end = ratios.length; end > 0; end = best[end].start) {
            rows.unshift({ start: best[end].start, end })
        }

        return rows
    }

    const setProperty = (element, name, value) => {
        if (element.style.getPropertyValue(name) !== value) {
            element.style.setProperty(name, value)
        }
    }

    const layoutGrid = (grid) => {
        if (! grid.querySelector('.og-pick.is-compact, .og-mfield-thumb')) {
            return
        }

        if (! watchedGrids.has(grid)) {
            watchedGrids.add(grid)
            resizeObserver.observe(grid)
        }

        if (grid.querySelector('.sortable-chosen, .fi-sortable-ghost')) {
            return
        }

        const styles = getComputedStyle(grid)
        const width = grid.clientWidth - parseFloat(styles.paddingLeft) - parseFloat(styles.paddingRight)
        const tiles = [...grid.querySelectorAll(TILES)]

        if (width <= 0 || ! tiles.length) {
            return
        }

        const gap = parseFloat(styles.columnGap) || 0
        const rowHeight = parseFloat(styles.getPropertyValue('--row')) || 140
        const ratios = tiles.map((tile) => parseFloat(getComputedStyle(tile).getPropertyValue('--r')) || 1.5)
        const rows = splitIntoRows(ratios, width, gap, rowHeight)
        let keepsRowHeight = false

        rows.forEach(({ start, end }) => {
            const ratioSum = ratios.slice(start, end).reduce((sum, ratio) => sum + ratio, 0)
            let height = (width - gap * (end - start - 1)) / ratioSum

            if (rows.length === 1 && height > rowHeight * MAX_STRETCH) {
                height = rowHeight
                keepsRowHeight = true
            }

            for (let index = start; index < end; index++) {
                // A pixel under the exact share, so rounding can never push a photo to the next row.
                setProperty(tiles[index], '--og-basis', `${Math.max(1, ratios[index] * height - 1).toFixed(2)}px`)
            }
        })

        setProperty(grid, '--og-row-spacer', keepsRowHeight ? 'block' : 'none')
    }

    const layoutAll = () => document.querySelectorAll(GRIDS).forEach(layoutGrid)

    const queueLayout = () => {
        if (isQueued) {
            return
        }

        isQueued = true
        queueMicrotask(() => {
            isQueued = false
            layoutAll()
        })
    }

    const resizeObserver = new ResizeObserver(queueLayout)

    const touchesGrid = (mutation) => {
        if (mutation.type === 'attributes') {
            return mutation.target.matches(`${GRIDS}, .fi-ta-record, .og-mfield-thumb`)
        }

        return mutation.target.closest?.(GRIDS)
            || [...mutation.addedNodes].some((node) => node.nodeType === 1 && (node.matches(GRIDS) || node.querySelector(GRIDS)))
    }

    new MutationObserver((mutations) => {
        if (mutations.some(touchesGrid)) {
            queueLayout()
        }
    }).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['style', 'class'] })

    // Dragging pauses the layout; pick it up again once the photo is dropped.
    ;['pointerup', 'touchend', 'dragend'].forEach((type) => document.addEventListener(type, () => requestAnimationFrame(layoutAll), { passive: true }))

    // After an admin page change without a reload (SPA mode) the new page's grids are laid out too.
    document.addEventListener('livewire:navigated', queueLayout)

    layoutAll()
})()

/*
 * Opens the sidebar group of the current page. Settings and System start
 * folded, so without this a page reached by a link, a search result or a
 * reload shows no active menu item. The group stays open until it is folded.
 */
;(() => {
    if (window.ogOpensActiveGroup) {
        return
    }

    window.ogOpensActiveGroup = true

    const openActiveGroup = () => {
        const store = window.Alpine?.store('sidebar')

        document.querySelectorAll('.fi-sidebar-group.fi-active').forEach((group) => {
            if (store?.groupIsCollapsed(group.dataset.groupLabel)) {
                store.toggleCollapsedGroup(group.dataset.groupLabel)
            }
        })
    }

    document.addEventListener('alpine:initialized', openActiveGroup)
    document.addEventListener('livewire:navigated', openActiveGroup)
    openActiveGroup()
})()

/*
 * Reloads a page that was left open during an update. Its scripts are then
 * older than the markup the next page change brings, and its stylesheet stays
 * in the head next to the new one. Livewire only notices a changed ?query of
 * the same address (data-navigate-track), not the new name of a built file.
 * The reload happens on the page just opened, so no form is lost, and cannot
 * repeat: the reloaded page compares with its own files.
 */
;(() => {
    const builtFiles = () => [...document.querySelectorAll('[data-og-built]')].map((file) => file.src ?? file.href).join(' ')
    const loadedFiles = builtFiles()

    document.addEventListener('livewire:navigated', () => {
        if (builtFiles() !== loadedFiles) {
            window.location.reload()
        }
    })
})()
