import { http } from '@pterodactyl/sdk';

export interface TransferStatus {
    transfer_id: string;
    status: 'pending' | 'processing' | 'completed' | 'failed';
    error: string | null;
    download_url: string | null;
}

const base = (uuid: string) => `/api/client/servers/${uuid}/extensions/s3-transfer`;

const POLL_INTERVAL = 2000;
const MAX_POLL_ATTEMPTS = 900;

export async function createUpload(
    uuid: string,
    filename: string,
    directory: string,
): Promise<{ transfer_id: string; upload_url: string }> {
    const { data } = await http.post(`${base(uuid)}/upload`, { filename, directory });
    return data;
}

export async function completeUpload(uuid: string, transferId: string): Promise<TransferStatus> {
    const { data } = await http.post(`${base(uuid)}/upload/${transferId}/complete`);
    return data;
}

export async function requestDownload(uuid: string, file: string): Promise<TransferStatus> {
    const { data } = await http.post(`${base(uuid)}/download`, { file });
    return data;
}

export async function getTransfer(uuid: string, transferId: string): Promise<TransferStatus> {
    const { data } = await http.get(`${base(uuid)}/transfers/${transferId}`);
    return data;
}

/** Polls a transfer until Wings reports it finished. Rejects on failure or timeout. */
export async function waitForTransfer(uuid: string, transfer: TransferStatus): Promise<TransferStatus> {
    let current = transfer;
    for (let attempt = 0; current.status !== 'completed'; attempt++) {
        if (current.status === 'failed') {
            throw new Error(current.error || 'S3 transfer failed.');
        }
        if (attempt >= MAX_POLL_ATTEMPTS) {
            throw new Error('S3 transfer timed out. Please try again.');
        }
        await new Promise((resolve) => setTimeout(resolve, POLL_INTERVAL));
        current = await getTransfer(uuid, current.transfer_id);
    }

    return current;
}

/**
 * PUTs a file straight to S3. Uses a bare XHR rather than the panel's HTTP client so no
 * panel headers or cookies are sent to the bucket.
 */
export function putToS3(url: string, file: File, signal: AbortSignal, onProgress: (loaded: number) => void): Promise<void> {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('PUT', url);
        xhr.setRequestHeader('Content-Type', 'application/octet-stream');
        xhr.upload.onprogress = (event) => onProgress(event.loaded);
        xhr.onload = () =>
            xhr.status >= 200 && xhr.status < 300 ? resolve() : reject(new Error(`S3 returned HTTP ${xhr.status}`));
        xhr.onerror = () => reject(new Error('Upload to S3 failed.'));
        xhr.onabort = () => reject(new DOMException('Upload cancelled.', 'AbortError'));
        signal.addEventListener('abort', () => xhr.abort());
        xhr.send(file);
    });
}
