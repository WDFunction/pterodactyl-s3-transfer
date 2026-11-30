import { putToS3, signParts } from './api';

const CONCURRENCY = 4;
const SIGN_BATCH = 20;
const MAX_ATTEMPTS = 3;

interface Multipart {
    transfer_id: string;
    part_size: number;
    part_count: number;
}

/**
 * Uploads a file to S3 in parts, a few at a time. Part URLs are presigned in batches as the
 * upload reaches them so they don't expire on long uploads. A failed part is retried; once
 * it runs out of attempts the remaining parts are cancelled and the error is rethrown.
 */
export async function uploadMultipart(
    uuid: string,
    target: Multipart,
    file: File,
    signal: AbortSignal,
    onProgress: (loaded: number) => void,
): Promise<void> {
    const { transfer_id, part_size, part_count } = target;
    const controller = new AbortController();
    const cancel = () => controller.abort();
    signal.addEventListener('abort', cancel);

    const urls = new Map<number, string>();
    let signing: Promise<void> | null = null;
    const urlFor = async (part: number): Promise<string> => {
        while (!urls.has(part)) {
            if (!signing) {
                const parts = Array.from({ length: Math.min(SIGN_BATCH, part_count - part + 1) }, (_, i) => part + i);
                signing = signParts(uuid, transfer_id, parts)
                    .then((signed) => Object.entries(signed).forEach(([n, url]) => urls.set(Number(n), url)))
                    .finally(() => {
                        signing = null;
                    });
            }
            await signing;
        }

        return urls.get(part)!;
    };

    let loaded = 0;
    let next = 1;
    const worker = async () => {
        while (next <= part_count) {
            const part = next++;
            const body = file.slice((part - 1) * part_size, Math.min(part * part_size, file.size));
            for (let attempt = 1; ; attempt++) {
                try {
                    await putToS3(await urlFor(part), body, controller.signal);
                    loaded += body.size;
                    onProgress(loaded);
                    break;
                } catch (error) {
                    if (controller.signal.aborted || attempt >= MAX_ATTEMPTS) {
                        throw error;
                    }
                    await new Promise((resolve) => setTimeout(resolve, 1000 * attempt));
                }
            }
        }
    };

    try {
        await Promise.all(Array.from({ length: Math.min(CONCURRENCY, part_count) }, worker));
    } catch (error) {
        controller.abort();
        throw error;
    } finally {
        signal.removeEventListener('abort', cancel);
    }
}
