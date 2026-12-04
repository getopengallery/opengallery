// Looks for faces in a web worker of the Faces page, so the page stays usable.
// The photos stay in this browser; only boxes and descriptors go to the server.
// The library also guesses age and gender along with the descriptor; those are dropped here.
import { Human } from './human.esm.js';

const settings = (config) => ({
    modelBasePath: config.modelBasePath,
    debug: false,
    // Every photo is looked at on its own; never reuse results of the one before.
    cacheSensitivity: 0,
    filter: { enabled: false },
    face: {
        enabled: true,
        detector: { rotation: true, maxDetected: config.maxFaces, minConfidence: config.minConfidence },
        mesh: { enabled: true },
        iris: { enabled: false },
        description: { enabled: true, minConfidence: config.minConfidence },
        emotion: { enabled: false },
        antispoof: { enabled: false },
        liveness: { enabled: false },
    },
    body: { enabled: false },
    hand: { enabled: false },
    object: { enabled: false },
    gesture: { enabled: false },
    segmentation: { enabled: false },
});

// The graphics card when there is one; the processor otherwise, which is much slower.
// Not "wasm": it would fetch its files from another server.
async function start(config) {
    let failure;

    for (const backend of ['webgl', 'cpu']) {
        try {
            const human = new Human({ ...settings(config), backend });
            await human.init();

            if (human.tf.getBackend() !== backend) {
                throw new Error(`No ${backend} backend`);
            }

            await human.load();

            return human;
        } catch (error) {
            failure = error;
        }
    }

    throw failure;
}

async function request(url, config, body) {
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.token },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    return response.json();
}

const encode = (descriptor) => btoa(String.fromCharCode(...new Uint8Array(new Float32Array(descriptor).buffer)));

async function look(human, url) {
    const response = await fetch(url, { credentials: 'same-origin' });

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    const bitmap = await createImageBitmap(await response.blob());
    const { width, height } = bitmap;
    const context = new OffscreenCanvas(width, height).getContext('2d');
    context.drawImage(bitmap, 0, 0);
    bitmap.close();

    const result = await human.detect(context.getImageData(0, 0, width, height));

    if (result.error) {
        throw new Error(result.error);
    }

    return {
        width,
        height,
        faces: result.face
            .filter((face) => face.embedding?.length)
            .map((face) => ({ box: face.box, score: Math.min(1, face.boxScore || face.score), embedding: encode(face.embedding) })),
    };
}

self.onmessage = async ({ data: config }) => {
    try {
        const human = await start(config);
        self.postMessage({ type: 'ready', backend: human.tf.getBackend() });

        for (;;) {
            const queue = await request(config.queueUrl, config);
            let remaining = queue.remaining;
            self.postMessage({ type: 'progress', remaining });

            if (queue.photos.length === 0) {
                break;
            }

            for (const photo of queue.photos) {
                let found;

                try {
                    found = await look(human, photo.url);
                } catch (error) {
                    found = { error: String(error.message ?? error).slice(0, 190) };
                }

                await request(config.storeUrl.replace('PHOTO', photo.id), config, found);
                self.postMessage({ type: 'progress', remaining: --remaining, faces: found.faces?.length ?? 0 });
            }
        }

        self.postMessage({ type: 'done' });
    } catch (error) {
        self.postMessage({ type: 'failed', message: String(error.message ?? error) });
    }
};
