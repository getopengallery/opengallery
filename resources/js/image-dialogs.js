/*
 * Two dialogs for choosing what of a photo people see, built on the native
 * <dialog> (modal, Esc closes it, focus stays inside):
 *
 *  - "ogCropDialog" (<x-crop-dialog>): the photo moves under a fixed frame,
 *    round for profile pictures. Drag, mouse wheel, two fingers, the slider
 *    or the keys. Applies { x, y, w, h } in percent of the image
 *    (App\Support\CropArea).
 *  - "ogFocusDialog" (<x-focus-dialog>): a marker on the whole photo for the
 *    spot to keep in view, with previews in several shapes. Applies { x, y }
 *    in percent (App\Support\FocusPoint).
 *
 * Both open on the window event "og-image-dialog" { name, src, value }.
 * The magic $ogFocusPosition(focus, imageRatio, boxRatio) gives the CSS
 * object-position for a focus point.
 *
 * Used on the site (imported by app.js) and in the admin (its own classic
 * script, filament.partials.script), so it imports nothing and leaves no
 * global variables behind.
 */
;(() => {
    const MAX_ZOOM = 5
    const clamp = (value, min, max) => Math.min(Math.max(value, min), max)
    const percent = (fraction) => Math.round(fraction * 10000) / 100

    /** Combines objects keeping their getters (spreading would freeze them). */
    const merge = (...parts) => Object.defineProperties({}, Object.assign({}, ...parts.map(Object.getOwnPropertyDescriptors)))

    /**
     * The window of a photo cut to a box, as fractions of the photo, centred
     * on (fx, fy) as far as the edges allow. Mirrors FocusPoint::window().
     */
    const focusWindow = (fx, fy, imageRatio, boxRatio) => {
        const [w, h] = imageRatio > boxRatio ? [boxRatio / imageRatio, 1] : [1, imageRatio / boxRatio]

        return { x: clamp(fx - w / 2, 0, 1 - w), y: clamp(fy - h / 2, 0, 1 - h), w, h }
    }

    /** CSS object-position keeping (fx, fy) in view. Mirrors FocusPoint::objectPosition(). */
    const objectPosition = (fx, fy, imageRatio, boxRatio) => {
        if (! imageRatio) {
            return `${fx * 100}% ${fy * 100}%`
        }

        const { x, y, w, h } = focusWindow(fx, fy, imageRatio, boxRatio)
        const left = w < 0.9999 ? x / (1 - w) : fx
        const top = h < 0.9999 ? y / (1 - h) : fy

        return `${percent(left)}% ${percent(top)}%`
    }

    /** What both dialogs share: opening on the event, closing, Esc. */
    const dialog = (name, onCancel) => ({
        name,
        src: null,
        imageRatio: null,

        get ready() {
            return this.imageRatio !== null
        },

        /** Opens for an event meant for this dialog; returns whether it did. */
        show(detail) {
            if (detail?.name !== this.name || ! detail.src) {
                return false
            }

            if (detail.src !== this.src) {
                this.imageRatio = null
                this.src = detail.src
            }

            this.$refs.dialog.showModal()
            // Start on the dialog itself, so the frame or marker shows no focus ring for mouse users; Tab reaches them first.
            this.$refs.dialog.focus()

            return true
        },

        /** Takes the size of the loaded image; returns whether it could. */
        measure(image) {
            if (! image.naturalWidth || ! image.naturalHeight) {
                return false
            }

            this.imageRatio = image.naturalWidth / image.naturalHeight

            return true
        },

        close() {
            this.$refs.dialog.close()
        },

        cancel() {
            this.close()
            onCancel()
        },
    })

    /**
     * @param {{ name: string, ratio: number, onApply?: (crop: object) => void, onCancel?: () => void }} options
     */
    const cropDialog = ({ name, ratio, onApply = () => {}, onCancel = () => {} }) => {
        // Pointers on the stage and the gesture they started; not reactive.
        const pointers = new Map()
        let gesture = null

        return merge(dialog(name, onCancel), {
            ratio,
            value: null,
            centerX: 0.5,
            centerY: 0.5,
            zoom: 1,
            isMoving: false,

            /** Widest the frame can be, as a fraction of the image's width. */
            get fullWidth() {
                return Math.min(1, this.ratio / this.imageRatio)
            },

            /** The frame's size as fractions of the image. */
            get frameWidth() {
                return this.fullWidth / this.zoom
            },

            get frameHeight() {
                return this.frameWidth * this.imageRatio / this.ratio
            },

            /** The image placed so the frame shows the chosen part (percent of the frame). */
            get imageStyle() {
                if (! this.ready) {
                    return {}
                }

                const w = this.frameWidth
                const h = this.frameHeight

                return {
                    width: `${100 / w}%`,
                    height: `${100 / h}%`,
                    left: `${-(this.centerX - w / 2) / w * 100}%`,
                    top: `${-(this.centerY - h / 2) / h * 100}%`,
                }
            },

            /** The slider works on a log scale, so every step zooms by the same factor. */
            get zoomLevel() {
                return Math.round(Math.log(this.zoom) / Math.log(MAX_ZOOM) * 1000) / 10
            },

            open(detail) {
                if (this.show(detail)) {
                    this.value = detail.value ?? null
                    this.isMoving = false

                    if (this.ready) {
                        this.start()
                    }
                }
            },

            loaded(image) {
                if (this.measure(image)) {
                    this.start()
                }
            },

            /** The saved crop, or the whole width in the middle. */
            start() {
                const value = this.value

                if (value && value.w > 0 && value.h > 0) {
                    this.zoom = clamp(this.fullWidth / (value.w / 100), 1, MAX_ZOOM)
                    this.centerX = value.x / 100 + value.w / 200
                    this.centerY = value.y / 100 + value.h / 200
                } else {
                    this.zoom = 1
                    this.centerX = 0.5
                    this.centerY = 0.5
                }

                this.keepInside()
            },

            keepInside() {
                this.centerX = clamp(this.centerX, this.frameWidth / 2, 1 - this.frameWidth / 2)
                this.centerY = clamp(this.centerY, this.frameHeight / 2, 1 - this.frameHeight / 2)
            },

            /** Zooms, keeping the part of the image under (anchorX, anchorY) of the frame in place. */
            zoomTo(zoom, anchorX = 0.5, anchorY = 0.5) {
                if (! this.ready) {
                    return
                }

                const imageX = this.centerX + (anchorX - 0.5) * this.frameWidth
                const imageY = this.centerY + (anchorY - 0.5) * this.frameHeight

                this.zoom = clamp(Number(zoom) || 1, 1, MAX_ZOOM)
                this.centerX = imageX - (anchorX - 0.5) * this.frameWidth
                this.centerY = imageY - (anchorY - 0.5) * this.frameHeight
                this.keepInside()
            },

            zoomBy(factor) {
                this.zoomTo(this.zoom * factor)
            },

            setZoomLevel(level) {
                this.zoomTo(MAX_ZOOM ** (Number(level) / 100))
            },

            /** A point on the screen as a fraction of the frame. */
            inFrame(clientX, clientY, frame) {
                return [(clientX - frame.left) / frame.width, (clientY - frame.top) / frame.height]
            },

            wheel(event) {
                const [x, y] = this.inFrame(event.clientX, event.clientY, this.$refs.frame.getBoundingClientRect())

                this.zoomTo(this.zoom * Math.exp(-event.deltaY * 0.0015), x, y)
            },

            pointerDown(event) {
                if (! this.ready || event.button > 0) {
                    return
                }

                event.currentTarget.setPointerCapture?.(event.pointerId)
                pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
                this.startGesture()
            },

            /** Remembers where the pointers and the image are when a drag or pinch starts. */
            startGesture() {
                const points = [...pointers.values()]

                gesture = {
                    frame: this.$refs.frame.getBoundingClientRect(),
                    middle: middleOf(points),
                    distance: points.length > 1 ? Math.hypot(points[0].x - points[1].x, points[0].y - points[1].y) : 0,
                    centerX: this.centerX,
                    centerY: this.centerY,
                    zoom: this.zoom,
                }
                this.isMoving = true
            },

            pointerMove(event) {
                if (! gesture || ! pointers.has(event.pointerId)) {
                    return
                }

                pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })

                const points = [...pointers.values()]
                const middle = middleOf(points)
                const { frame } = gesture

                this.centerX = gesture.centerX
                this.centerY = gesture.centerY
                this.zoom = gesture.zoom

                if (points.length > 1 && gesture.distance) {
                    const [x, y] = this.inFrame(gesture.middle.x, gesture.middle.y, frame)

                    this.zoomTo(gesture.zoom * Math.hypot(points[0].x - points[1].x, points[0].y - points[1].y) / gesture.distance, x, y)
                }

                // The image follows the pointer, so the frame moves the other way.
                this.centerX -= (middle.x - gesture.middle.x) / frame.width * this.frameWidth
                this.centerY -= (middle.y - gesture.middle.y) / frame.height * this.frameHeight
                this.keepInside()
            },

            pointerUp(event) {
                pointers.delete(event.pointerId)

                if (pointers.size) {
                    this.startGesture()
                } else {
                    gesture = null
                    this.isMoving = false
                }
            },

            key(event) {
                if (! this.ready) {
                    return
                }

                const step = event.shiftKey ? 0.2 : 0.04
                const moves = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }

                if (moves[event.key]) {
                    event.preventDefault()
                    this.centerX += moves[event.key][0] * step * this.frameWidth
                    this.centerY += moves[event.key][1] * step * this.frameHeight
                    this.keepInside()
                } else if (event.key === '+' || event.key === '=') {
                    event.preventDefault()
                    this.zoomBy(1.1)
                } else if (event.key === '-') {
                    event.preventDefault()
                    this.zoomBy(1 / 1.1)
                }
            },

            apply() {
                if (! this.ready) {
                    return
                }

                const w = this.frameWidth
                const h = this.frameHeight

                this.close()
                onApply({ x: percent(this.centerX - w / 2), y: percent(this.centerY - h / 2), w: percent(w), h: percent(h) })
            },
        })
    }

    const middleOf = (points) => ({
        x: points.reduce((sum, point) => sum + point.x, 0) / points.length,
        y: points.reduce((sum, point) => sum + point.y, 0) / points.length,
    })

    /**
     * @param {{ name: string, describe: string, onApply?: (focus: object) => void, onCancel?: () => void }} options
     *   describe: the position in words, with :x and :y
     */
    const focusDialog = ({ name, describe, onApply = () => {}, onCancel = () => {} }) => merge(dialog(name, onCancel), {
        x: 0.5,
        y: 0.5,
        isMoving: false,
        // Shape (width / height) whose cut is outlined on the photo, while its preview is pointed at.
        shape: null,

        get markerStyle() {
            return { left: `${this.x * 100}%`, top: `${this.y * 100}%` }
        },

        get position() {
            return describe.replace(':x', Math.round(this.x * 100)).replace(':y', Math.round(this.y * 100))
        },

        get windowStyle() {
            if (! this.ready || ! this.shape) {
                return {}
            }

            const { x, y, w, h } = focusWindow(this.x, this.y, this.imageRatio, this.shape)

            return { left: `${x * 100}%`, top: `${y * 100}%`, width: `${w * 100}%`, height: `${h * 100}%` }
        },

        previewPosition(boxRatio) {
            return objectPosition(this.x, this.y, this.imageRatio, boxRatio)
        },

        open(detail) {
            if (this.show(detail)) {
                const value = detail.value
                const valid = value && Number.isFinite(Number(value.x)) && Number.isFinite(Number(value.y))

                this.x = valid ? clamp(Number(value.x) / 100, 0, 1) : 0.5
                this.y = valid ? clamp(Number(value.y) / 100, 0, 1) : 0.5
                this.shape = null
            }
        },

        loaded(image) {
            this.measure(image)
        },

        pointerDown(event) {
            if (event.button > 0) {
                return
            }

            event.currentTarget.setPointerCapture?.(event.pointerId)
            this.isMoving = true
            this.follow(event)
            this.$refs.marker.focus()
        },

        follow(event) {
            const photo = this.$refs.photo.getBoundingClientRect()

            this.x = clamp((event.clientX - photo.left) / photo.width, 0, 1)
            this.y = clamp((event.clientY - photo.top) / photo.height, 0, 1)
        },

        pointerMove(event) {
            if (this.isMoving) {
                this.follow(event)
            }
        },

        pointerUp() {
            this.isMoving = false
        },

        key(event) {
            const step = event.shiftKey ? 0.1 : 0.01
            const moves = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }

            if (moves[event.key]) {
                event.preventDefault()
                this.x = clamp(this.x + moves[event.key][0] * step, 0, 1)
                this.y = clamp(this.y + moves[event.key][1] * step, 0, 1)
            }
        },

        reset() {
            this.x = 0.5
            this.y = 0.5
        },

        apply() {
            this.close()
            onApply({ x: percent(this.x), y: percent(this.y) })
        },
    })

    /** Object-position for a saved focus point {x, y} in percent; empty for none (the middle). */
    const focusPosition = (focus, imageRatio, boxRatio) => {
        if (! focus || ! Number.isFinite(Number(focus.x)) || ! Number.isFinite(Number(focus.y))) {
            return ''
        }

        return objectPosition(Number(focus.x) / 100, Number(focus.y) / 100, Number(imageRatio) || null, boxRatio)
    }

    const register = () => {
        window.Alpine.data('ogCropDialog', cropDialog)
        window.Alpine.data('ogFocusDialog', focusDialog)
        window.Alpine.magic('ogFocusPosition', () => focusPosition)
    }

    window.Alpine ? register() : document.addEventListener('alpine:init', register)
})()
