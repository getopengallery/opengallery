/*
 * Alpine components of the admin, registered before Alpine starts.
 *
 * Loaded as a classic script (filament.partials.script), because a module only
 * runs once the page is parsed and, after a page change without a reload, at
 * any time. Keep everything inside functions and import nothing: the built
 * file must stay a plain script without global variables.
 */

/*
 * Alpine component "ogPhotoUploader" for the media picker's drop zone
 * (resources/views/livewire/media-picker.blade.php).
 *
 * Uploads any number of photos in chunks to App\Http\Controllers\PhotoUploadController:
 * a few files at a time, each in pieces small enough for PHP's upload limits.
 * Failed chunks are retried with growing pauses; after a network error the
 * server reports what it already has and the upload resumes from there.
 * Finished photos are handed to the picker ($wire.addUploaded) every few
 * seconds. If that fails they are kept and sent again. The grid stays
 * still meanwhile: at the end it is redrawn once ($wire.showUploaded) and
 * the new photos join whatever the person already selected (select()).
 * Selecting earlier would move the grid, because Filament's "selected" bar
 * appears above it.
 *
 * Texts come translated from PhotoUploads::uploaderConfig() (config.messages);
 * t() fills in their :placeholders.
 */
;(() => {
    /** Files uploaded at the same time; each turns into a photo on the server, which takes memory. */
    const PARALLEL_FILES = 2
    const MAX_ATTEMPTS = 6
    const FLUSH_INTERVAL = 4000
    const FLUSH_ATTEMPTS = 3

    /** UUID v4 that also works outside secure contexts (crypto.randomUUID needs HTTPS). */
    const uuid = () =>
        '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) =>
            (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16),
        )

    const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

    const formatBytes = (bytes) => {
        const units = ['B', 'KB', 'MB', 'GB', 'TB']
        let unit = 0
        while (bytes >= 1024 && unit < units.length - 1) {
            bytes /= 1024
            unit++
        }

        return `${bytes.toFixed(unit < 2 ? 0 : 1)} ${units[unit]}`
    }

    const photoUploader = (config) => {
        const t = (key, replace = {}) =>
            Object.entries(replace).reduce((text, [name, value]) => text.replaceAll(`:${name}`, value), config.messages[key] ?? key)
        const plural = (count, one, many) => t(count === 1 ? one : many, { count })

        return {
        dragging: false,
        running: false,
        queue: [],
        active: [],
        total: 0,
        finished: 0,
        totalBytes: 0,
        doneBytes: 0,
        problems: [],
        problemCount: 0,
        notice: null,
        stopMessage: null,
        batch: null,
        controller: null,
        pendingIds: [],
        selectableIds: [],
        flushing: false,
        flushTimer: null,
        flushFailures: 0,
        lastFlush: 0,

        init() {
            // A failed grid update is tried again here; no error dialog over the running upload.
            this.stopErrorDialogs = ['addUploaded', 'showUploaded'].map((name) =>
                this.$wire.$intercept?.(name, ({ onError }) => onError(({ preventDefault }) => preventDefault())),
            )

            this.onUnload = (event) => {
                if (this.running) {
                    event.preventDefault()
                    event.returnValue = ''
                }
            }
            window.addEventListener('beforeunload', this.onUnload)

            // Admin pages change without a reload (SPA mode), which would end the upload without asking.
            this.onNavigate = (event) => {
                if (this.running && ! window.confirm(t('leave'))) {
                    event.preventDefault()
                }
            }
            document.addEventListener('livewire:navigate', this.onNavigate)
        },

        destroy() {
            window.removeEventListener('beforeunload', this.onUnload)
            document.removeEventListener('livewire:navigate', this.onNavigate)
            this.stopErrorDialogs.forEach((stop) => stop?.())
            this.destroyed = true
            clearTimeout(this.flushTimer)
            this.queue = []
            this.controller?.abort()
        },

        async drop(event) {
            this.dragging = false
            const entries = [...(event.dataTransfer?.items ?? [])]
                .map((item) => item.webkitGetAsEntry?.())
                .filter(Boolean)

            if (!entries.length) {
                this.add(event.dataTransfer?.files ?? [])

                return
            }

            // Folders: collect every file inside, at any depth.
            const files = []
            for (const entry of entries) {
                await this.walk(entry, files)
            }
            this.add(files)
        },

        async walk(entry, files) {
            if (entry.isFile) {
                const file = await new Promise((resolve) => entry.file(resolve, () => resolve(null)))
                if (file) {
                    files.push(file)
                }

                return
            }

            if (!entry.isDirectory) {
                return
            }

            const reader = entry.createReader()
            let children
            do {
                // readEntries returns at most ~100 entries per call.
                children = await new Promise((resolve) => reader.readEntries(resolve, () => resolve([])))
                for (const child of children) {
                    await this.walk(child, files)
                }
            } while (children.length)
        },

        add(fileList) {
            let files = [...fileList].filter((file) => file && !file.name.startsWith('.'))

            if (!config.multiple) {
                if (this.running) {
                    return
                }
                files = files.slice(0, 1)
            }

            if (!this.running) {
                this.total = this.finished = this.totalBytes = this.doneBytes = 0
                this.problems = []
                this.problemCount = 0
                this.notice = null
                this.stopMessage = null
            }

            for (const file of files) {
                const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : ''

                if (!config.extensions.includes(extension)) {
                    this.problem(file.name, t('unsupported'))
                } else if (file.size > config.maxSize) {
                    this.problem(file.name, t('tooLarge', { size: formatBytes(config.maxSize) }))
                } else if (file.size === 0) {
                    this.problem(file.name, t('empty'))
                } else {
                    this.queue.push(file)
                    this.total++
                    this.totalBytes += file.size
                }
            }

            this.start()
        },

        async start() {
            if (this.running || !this.queue.length) {
                return
            }

            this.running = true
            this.batch = uuid()
            this.controller = new AbortController()

            const workers = config.multiple ? PARALLEL_FILES : 1
            await Promise.all(Array.from({ length: workers }, () => this.work()))

            this.running = false
            this.active = []
            await this.showFinished()

            this.notice = [
                plural(this.finished, 'uploadedOne', 'uploadedMany'),
                this.stopMessage,
            ]
                .filter(Boolean)
                .join(' ')
        },

        async work() {
            while (this.queue.length && !this.controller.signal.aborted) {
                const file = this.queue.shift()
                this.active.push({ name: file.name, size: file.size, sent: 0, retrying: false })
                const slot = this.active[this.active.length - 1]

                try {
                    this.pendingIds.push(await this.send(file, slot))
                    this.finished++
                    this.flush()
                } catch (error) {
                    // After Cancel (or a stop) the notice says how many were left out.
                    if (!this.controller.signal.aborted) {
                        this.problem(file.name, error.message)
                    }
                } finally {
                    this.doneBytes += file.size
                    this.active = this.active.filter((other) => other !== slot)
                }
            }
        },

        /** Uploads one file chunk by chunk; resolves with the new photo's id. */
        async send(file, slot) {
            const upload = uuid()
            let offset = 0
            let attempt = 0

            while (true) {
                const body = new FormData()
                body.append('upload', upload)
                body.append('batch', this.batch)
                body.append('target', config.target)
                body.append('name', file.name)
                body.append('size', file.size)
                body.append('offset', offset)
                body.append('chunk', file.slice(offset, offset + config.chunkSize), 'chunk')

                let response = null
                try {
                    response = await fetch(config.url, {
                        method: 'POST',
                        body,
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': config.csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        signal: this.controller.signal,
                    })
                } catch (error) {
                    if (this.controller.signal.aborted) {
                        throw error
                    }
                }

                const data = response ? await response.json().catch(() => ({})) : {}

                if (response?.ok && data.done) {
                    slot.sent = file.size

                    return data.photo
                }

                if ((response?.ok || response?.status === 409) && Number.isInteger(data.received)) {
                    slot.retrying = false
                    // Next chunk, or resume from what the server already has.
                    if (response.status === 409 && ++attempt > MAX_ATTEMPTS) {
                        throw new Error(t('notResumed'))
                    }
                    if (response.ok) {
                        attempt = 0
                    }
                    offset = data.received
                    slot.sent = offset
                    continue
                }

                if (response && [401, 403, 419].includes(response.status)) {
                    this.stop(
                        response.status === 419
                            ? t('sessionExpired')
                            : t('notAllowed'),
                    )
                    throw new Error(t('notUploaded'))
                }

                if (response?.status === 422) {
                    throw new Error(Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? t('notAnImage'))
                }

                if (response?.status === 413) {
                    throw new Error(t('chunkTooLarge'))
                }

                if (++attempt > MAX_ATTEMPTS) {
                    throw new Error(t('failed'))
                }

                slot.retrying = true
                await sleep(Math.min(30000, 1000 * 2 ** attempt))
            }
        },

        cancel() {
            this.stop(null)
        },

        /** Stops everything; files not uploaded yet are listed. */
        stop(message) {
            const left = this.queue.length + this.active.length
            this.queue = []
            this.controller?.abort()
            this.stopMessage = [message, left ? plural(left, 'leftOne', 'leftMany') : null]
                .filter(Boolean)
                .join(' ')
        },

        problem(name, message) {
            this.problemCount++
            // Keep the list short; the count says how many there are.
            if (this.problems.length < 50) {
                this.problems.push({ name, message })
            }
        },

        /** Hands finished photos to the picker, at most every few seconds. */
        async flush(now = false) {
            if (this.flushing || !this.pendingIds.length) {
                return
            }

            const wait = FLUSH_INTERVAL - (Date.now() - this.lastFlush)
            if (!now && wait > 0) {
                this.flushTimer ??= setTimeout(() => {
                    this.flushTimer = null
                    this.flush()
                }, wait)

                return
            }

            this.flushing = true
            const ids = this.pendingIds.splice(0)
            let failed = false
            try {
                const selectable = await this.$wire.addUploaded(ids)
                if (!Array.isArray(selectable)) {
                    throw new Error('No answer')
                }
                this.selectableIds.push(...selectable)
                this.flushFailures = 0
            } catch (error) {
                // Keep them: the next try selects them too.
                failed = true
                this.flushFailures++
                this.pendingIds.unshift(...ids)
            } finally {
                this.flushing = false
                this.lastFlush = Date.now()
            }

            if (failed) {
                // After a few tries they wait for the next finished photo.
                if (this.flushFailures >= FLUSH_ATTEMPTS || this.destroyed) {
                    return
                }
                await sleep(FLUSH_INTERVAL)
            }

            if (this.pendingIds.length && !this.destroyed) {
                await this.flush(now)
            }
        },

        /** After a run: hands over the last photos, then redraws the picker's grid once. */
        async showFinished() {
            while (this.flushing) {
                await sleep(50)
            }
            await this.flush(true)

            if (!this.finished) {
                return
            }

            while (this.flushing) {
                await sleep(50)
            }

            for (let attempt = 0; attempt < FLUSH_ATTEMPTS && !this.running && !this.destroyed; attempt++) {
                try {
                    await this.$wire.showUploaded()

                    break
                } catch (error) {
                    await sleep(FLUSH_INTERVAL)
                }
            }

            this.select(this.selectableIds.splice(0))
        },

        /** Adds photos to the selection of the picker's grid (Filament's table component). */
        select(ids) {
            const table = this.$root.closest('.og-picker')?.querySelector('.fi-ta')
            const grid = table ? window.Alpine.$data(table) : null
            if (!ids?.length || typeof grid?.selectRecords !== 'function') {
                return
            }

            grid.selectRecords(ids.map(String))
        },

        percent() {
            const sent = this.doneBytes + this.active.reduce((sum, slot) => sum + slot.sent, 0)

            return this.totalBytes ? Math.min(100, Math.round((sent / this.totalBytes) * 100)) : 0
        },

        /** "2 files could not be added", or an empty text without problems. */
        problemTitle() {
            return this.problemCount ? plural(this.problemCount, 'problemOne', 'problemMany') : ''
        },

        statusText() {
            const sent = this.doneBytes + this.active.reduce((sum, slot) => sum + slot.sent, 0)

            const status = t(this.active.some((slot) => slot.retrying) ? 'retrying' : 'status', {
                current: Math.min(this.finished + 1, this.total),
                total: this.total,
                sent: formatBytes(sent),
                size: formatBytes(this.totalBytes),
            })

            return this.problemCount ? `${status} · ${this.problemTitle()}` : status
        },
        }
    }

    const register = () => window.Alpine.data('ogPhotoUploader', photoUploader)
    window.Alpine ? register() : document.addEventListener('alpine:init', register)
})()

/*
 * Alpine component "ogImageUpload" of the ImageUpload field
 * (resources/views/filament/forms/image-upload.blade.php).
 *
 * Uses the same contract as Filament's own upload widget: $wire.upload into
 * "{statePath}.{key}", removeUploadedFile / getUploadedFiles on the field,
 * and the form-processing events that keep Save disabled during an upload.
 * A replaced image only leaves the form once the new one has arrived, so a
 * failed upload keeps it. Stored files change on Save, as before.
 */
;(() => {
    const typesByExtension = {
        gif: 'image/gif',
        ico: 'image/x-icon',
        jpeg: 'image/jpeg',
        jpg: 'image/jpeg',
        png: 'image/png',
        svg: 'image/svg+xml',
        webp: 'image/webp',
    }

    const newKey = () => ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, (c) =>
        (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16))

    const imageUpload = ({ state, statePath, files, accepted, maxKb, locale, isDisabled, title, formatNames, chip, uploadingMessage, messages }) => ({
        state,
        form: null,
        current: null,
        savedFile: null,
        savedState: '[]',
        hasChanges: false,
        upload: null,
        error: '',
        isDragging: false,
        previewFailed: false,
        discardWhenDone: false,
        dimensions: '',

        init() {
            this.form = this.$el.closest('form')
            this.adopt(files)
            this.$watch('state', () => this.followOutsideChange())
        },

        destroy() {
            if (this.upload) {
                this.cancel()
            }

            if (this.current?.isLocal) {
                URL.revokeObjectURL(this.current.url)
            }
        },

        get hasImage() {
            return Boolean(this.upload || this.current)
        },

        get previewUrl() {
            return (this.upload ?? this.current)?.url ?? null
        },

        get isRemoved() {
            return ! this.hasImage && Boolean(this.savedFile)
        },

        get isUnsaved() {
            return ! this.upload && Boolean(this.current) && this.hasChanges
        },

        get displayName() {
            const file = this.upload ?? this.current

            if (! file) {
                return ''
            }

            // Stored files have a random name, so they are described by their format.
            const format = formatNames[file.type]

            return file.clientName ?? (format ? messages.imageOfType.replace(':type', format) : messages.image)
        },

        get detail() {
            if (this.upload) {
                return messages.uploading.replace(':percent', this.upload.progress)
            }

            if (! this.current) {
                return ''
            }

            const size = this.formatSize(this.current.size)

            return this.dimensions && ! this.isUnsaved
                ? [size, this.dimensions].filter(Boolean).join(' · ')
                : size
        },

        get chipText() {
            if (! chip) {
                return ''
            }

            const name = chip.path ? this.$wire.$get(chip.path) : null

            return chip.text.replace(':name', name || chip.fallback)
        },

        formatSize(bytes) {
            if (! bytes) {
                return ''
            }

            const isMegabytes = bytes >= 1024 * 1024
            const value = bytes / (isMegabytes ? 1024 * 1024 : 1024)
            const number = new Intl.NumberFormat(locale, { maximumFractionDigits: value < 10 ? 1 : 0 }).format(value)

            return `${number} ${isMegabytes ? 'MB' : 'KB'}`
        },

        measure(image) {
            const type = (this.upload ?? this.current)?.type ?? ''

            this.dimensions = image.naturalWidth && ! type.includes('svg')
                ? `${image.naturalWidth} × ${image.naturalHeight} px`
                : ''
        },

        show(file) {
            const previous = this.current

            if (previous?.url !== file?.url) {
                this.previewFailed = false
                this.dimensions = ''

                if (previous?.isLocal) {
                    URL.revokeObjectURL(previous.url)
                }
            }

            this.current = file
        },

        adopt(fileMap, clientName = null) {
            const entry = Object.entries(fileMap ?? {}).find(([, file]) => file)
            const file = entry ? { key: entry[0], ...entry[1], clientName } : null

            this.show(file)
            this.savedFile = file
            this.savedState = JSON.stringify(this.state ?? [])
            this.hasChanges = false
        },

        async reload(clientName = null) {
            this.adopt(await this.$callSchemaComponentMethod('getUploadedFiles', {}, { async: true }), clientName)
        },

        followOutsideChange() {
            if (this.upload) {
                return
            }

            const keys = Object.keys(this.state ?? {})

            if (keys.some((key) => String(this.state[key]).startsWith('livewire-file:'))) {
                return
            }

            const known = this.current ? [this.current.key] : []

            if (keys.length !== known.length || keys.some((key) => ! known.includes(key))) {
                this.reload()
            }
        },

        async saved(detail) {
            if (detail?.statePath !== statePath || this.upload) {
                return
            }

            await this.$nextTick()
            await this.reload(this.current?.clientName ?? null)
        },

        isAccepted(file) {
            if (! accepted.length) {
                return true
            }

            // Some systems report no type for .ico files.
            const type = file.type || typesByExtension[file.name.split('.').pop().toLowerCase()] || ''
            const isIcon = ['image/x-icon', 'image/vnd.microsoft.icon'].includes(type)

            return accepted.some((allowed) => allowed === type
                || (allowed.endsWith('/*') && type.startsWith(allowed.slice(0, -1)))
                || (isIcon && ['image/x-icon', 'image/vnd.microsoft.icon'].includes(allowed)))
        },

        pick(fileList) {
            const file = fileList?.[0]

            this.$refs.input.value = ''

            if (! file || isDisabled || this.upload) {
                return
            }

            if (! this.isAccepted(file)) {
                this.error = messages.wrongType

                return
            }

            if (maxKb && file.size > maxKb * 1024) {
                this.error = messages.tooLarge

                return
            }

            this.error = ''
            this.start(file)
        },

        start(file) {
            const key = newKey()

            this.discardWhenDone = false
            this.previewFailed = false
            this.dimensions = ''
            this.upload = { key, clientName: file.name, size: file.size, type: file.type, url: URL.createObjectURL(file), progress: 0, isFinishing: false }
            this.formEvent('form-processing-started', { message: uploadingMessage })

            this.$wire.upload(
                `${statePath}.${key}`,
                file,
                () => this.finish(key),
                () => this.fail(key),
                (event) => {
                    if (this.upload?.key === key) {
                        this.upload.progress = event.detail.progress
                    }
                },
            )
        },

        async finish(key) {
            if (this.upload?.key !== key) {
                return
            }

            this.upload.isFinishing = true

            try {
                if (this.current) {
                    await this.$removeUploadedFile({ fileKey: this.current.key })
                }
            } finally {
                const { key: fileKey, clientName, size, type, url } = this.upload

                this.upload = null
                this.show({ key: fileKey, clientName, size, type, url, isLocal: true })
                this.hasChanges = true
                this.formEvent('form-processing-finished')
            }

            if (this.discardWhenDone) {
                this.discardWhenDone = false
                await this.discard()
            }
        },

        fail(key) {
            if (this.upload?.key !== key) {
                return
            }

            URL.revokeObjectURL(this.upload.url)
            this.upload = null
            this.previewFailed = false
            this.dimensions = ''
            this.error = messages.failed
            this.formEvent('form-processing-finished')
        },

        cancel() {
            if (! this.upload || this.upload.isFinishing) {
                return
            }

            const { key, url } = this.upload

            this.upload = null
            this.previewFailed = false
            this.dimensions = ''
            URL.revokeObjectURL(url)
            this.$wire.cancelUpload(`${statePath}.${key}`)
            this.formEvent('form-processing-finished')
        },

        async remove() {
            const file = this.current

            if (! file || this.upload) {
                return
            }

            this.error = ''
            this.show(null)
            this.hasChanges = Boolean(this.savedFile)
            await this.$removeUploadedFile({ fileKey: file.key })
        },

        undo() {
            this.state = JSON.parse(this.savedState)
            this.show(this.savedFile)
            this.hasChanges = false
            this.error = ''
        },

        /** Drops a newly chosen file (still uploading or not saved yet) and shows the saved one again. */
        async discard() {
            if (this.upload) {
                if (! this.upload.isFinishing) {
                    return this.cancel()
                }

                // Too late to cancel: drop it once it has arrived.
                this.discardWhenDone = true

                return
            }

            if (! this.current?.isLocal) {
                return
            }

            await this.remove()
            this.undo()
        },

        dragOver() {
            if (! isDisabled && ! this.upload) {
                this.isDragging = true
            }
        },

        dragLeave(event) {
            if (! event.currentTarget.contains(event.relatedTarget)) {
                this.isDragging = false
            }
        },

        dropped(event) {
            this.isDragging = false
            this.pick(event.dataTransfer?.files)
        },

        pasted(event) {
            if (event.clipboardData?.files?.length) {
                event.preventDefault()
                this.pick(event.clipboardData.files)
            }
        },

        formEvent(name, detail = {}) {
            this.form?.dispatchEvent(new CustomEvent(name, { composed: true, cancelable: true, detail }))
        },
    })

    const register = () => window.Alpine.data('ogImageUpload', imageUpload)
    window.Alpine ? register() : document.addEventListener('alpine:init', register)
})()
