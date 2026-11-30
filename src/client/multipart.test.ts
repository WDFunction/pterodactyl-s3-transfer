import { afterEach, describe, expect, it, vi } from 'vitest';
import { putToS3, signParts } from './api';
import { uploadMultipart } from './multipart';

vi.mock('./api', () => ({
    signParts: vi.fn(async (_uuid: string, _id: string, parts: number[]) =>
        Object.fromEntries(parts.map((part) => [String(part), `https://cdn.test/part-${part}`])),
    ),
    putToS3: vi.fn(),
}));

const file = new File(['0123456789'], 'world.zip');
const target = { transfer_id: 't1', part_size: 4, part_count: 3 };

afterEach(() => {
    vi.clearAllMocks();
    vi.useRealTimers();
});

describe('uploadMultipart', () => {
    it('uploads every part to its presigned URL and reports total progress', async () => {
        vi.mocked(putToS3).mockResolvedValue(undefined);
        const progress: number[] = [];

        await uploadMultipart('srv', target, file, new AbortController().signal, (loaded) => progress.push(loaded));

        const calls = vi.mocked(putToS3).mock.calls.map(([url, body]) => [url, body.size]);
        expect(calls).toEqual([
            ['https://cdn.test/part-1', 4],
            ['https://cdn.test/part-2', 4],
            ['https://cdn.test/part-3', 2],
        ]);
        expect(signParts).toHaveBeenCalledTimes(1);
        expect(signParts).toHaveBeenCalledWith('srv', 't1', [1, 2, 3]);
        expect(progress.at(-1)).toBe(10);
    });

    it('retries a failed part', async () => {
        vi.useFakeTimers();
        let failures = 0;
        vi.mocked(putToS3).mockImplementation(async (url) => {
            if (url.endsWith('part-2') && failures++ === 0) {
                throw new Error('S3 returned HTTP 502');
            }
        });

        const upload = uploadMultipart('srv', target, file, new AbortController().signal, () => undefined);
        await vi.runAllTimersAsync();
        await upload;

        expect(vi.mocked(putToS3).mock.calls.filter(([url]) => url.endsWith('part-2'))).toHaveLength(2);
    });

    it('gives up after repeated failures and cancels the other parts', async () => {
        vi.useFakeTimers();
        const signals: AbortSignal[] = [];
        vi.mocked(putToS3).mockImplementation(async (url, _body, signal) => {
            signals.push(signal);
            if (url.endsWith('part-1')) {
                throw new Error('S3 returned HTTP 403');
            }
        });

        const upload = uploadMultipart('srv', target, file, new AbortController().signal, () => undefined);
        const assertion = expect(upload).rejects.toThrow('HTTP 403');
        await vi.runAllTimersAsync();
        await assertion;

        expect(vi.mocked(putToS3).mock.calls.filter(([url]) => url.endsWith('part-1'))).toHaveLength(3);
        expect(signals.every((signal) => signal.aborted)).toBe(true);
    });
});
