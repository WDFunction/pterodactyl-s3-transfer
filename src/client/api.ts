import { http } from '@pterodactyl/sdk';

export interface TransferStatus {
    transfer_id: string;
    status: 'pending' | 'processing' | 'completed' | 'failed';
    size: number | null;
    /** Bytes Wings has pulled from / pushed to S3 so far. */
    transferred: number | null;
    error: string | null;
    download_url: string | null;
}

/** Small files get a single presigned PUT URL; bigger ones are uploaded in parts. */
export type UploadTarget =
    | { transfer_id: string; upload_url: string }
    | { transfer_id: string; part_size: number; part_count: number };

export interface DownloadRecord {
    transfer_id: string;
    file: string;
    size: number | null;
    username: string | null;
    completed_at: string | null;
    download_url: string;
}

const base = (uuid: string) => `/api/client/servers/${uuid}/extensions/s3-transfer`;

const POLL_INTERVAL = 2000;
const MAX_POLL_ATTEMPTS = 900;

export async function createUpload(uuid: string, filename: string, directory: string, size: number): Promise<UploadTarget> {
    const { data } = await http.post(`${base(uuid)}/upload`, { filename, directory, size });
    return data;
}

/** Presigned URLs for the given part numbers, keyed by part number. */
export async function signParts(uuid: string, transferId: string, parts: number[]): Promise<Record<string, string>> {
    const { data } = await http.post(`${base(uuid)}/upload/${transferId}/parts`, { parts });
    return data.urls;
}

export async function abortUpload(uuid: string, transferId: string): Promise<void> {
    await http.post(`${base(uuid)}/upload/${transferId}/abort`);
}

export async function completeUpload(uuid: string, transferId: string): Promise<TransferStatus> {
    const { data } = await http.post(`${base(uuid)}/upload/${transferId}/complete`);
    return data;
}

export async function requestDownload(uuid: string, file: string): Promise<TransferStatus> {
    const { data } = await http.post(`${base(uuid)}/download`, { file });
    return data;
}

/** The server's latest finished 360 高速下载 transfers, newest first. */
export async function listDownloads(uuid: string): Promise<DownloadRecord[]> {
    const { data } = await http.get(`${base(uuid)}/downloads`);
    return data.data;
}

export async function getTransfer(uuid: string, transferId: string): Promise<TransferStatus> {
    const { data } = await http.get(`${base(uuid)}/transfers/${transferId}`);
    return data;
}

/** Polls a transfer until Wings reports it finished. Rejects on failure or timeout. */
export async function waitForTransfer(
    uuid: string,
    transfer: TransferStatus,
    onUpdate?: (transfer: TransferStatus) => void,
): Promise<TransferStatus> {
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
        onUpdate?.(current);
    }

    return current;
}

/**
 * PUTs a file (or one part of it) straight to S3. Uses a bare fetch rather than the panel's
 * HTTP client so no panel headers or cookies are sent to the bucket. fetch has no upload
 * progress events, so callers count progress per finished request.
 */
export async function putToS3(url: string, body: Blob, signal: AbortSignal): Promise<void> {
    let response: Response;
    try {
        response = await fetch(url, {
            method: 'PUT',
            body,
            signal,
            credentials: 'omit',
            headers: { 'Content-Type': 'application/octet-stream' },
        });
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            throw error;
        }
        throw new Error('Upload to S3 failed.');
    }

    if (!response.ok) {
        throw new Error(`S3 returned HTTP ${response.status}`);
    }
}
