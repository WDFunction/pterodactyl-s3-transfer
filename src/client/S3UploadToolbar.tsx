import { useRef, useState } from 'react';
import {
    Button,
    ProgressBar,
    bytesToString,
    httpErrorToHuman,
    toast,
    useServerPermission,
    type FileManagerSlotData,
} from '@pterodactyl/sdk';
import { abortUpload, completeUpload, createUpload, putToS3, waitForTransfer } from './api';
import { iconUrl, isEnabled } from './config';
import S3DownloadHistory from './S3DownloadHistory';
import { uploadMultipart } from './multipart';

interface Upload {
    id: number;
    name: string;
    loaded: number;
    total: number;
    stage: 'uploading' | 'processing';
    controller: AbortController;
}

let nextId = 0;

function errorMessage(error: unknown): string {
    return error instanceof Error && !('isAxiosError' in error) ? error.message : httpErrorToHuman(error);
}

export default function S3UploadToolbar({ data }: { data: FileManagerSlotData }) {
    const input = useRef<HTMLInputElement>(null);
    const [uploads, setUploads] = useState<Upload[]>([]);
    const canCreate = useServerPermission('file.create');
    const canRead = useServerPermission('file.read-content');

    if (!isEnabled() || (!canCreate && !canRead)) {
        return null;
    }

    const uuid = data.server.attributes.uuid;
    const patch = (id: number, values: Partial<Upload>) =>
        setUploads((list) => list.map((upload) => (upload.id === id ? { ...upload, ...values } : upload)));
    const remove = (id: number) => setUploads((list) => list.filter((upload) => upload.id !== id));

    const uploadFile = async (file: File, directory: string) => {
        const upload: Upload = {
            id: nextId++,
            name: file.name,
            loaded: 0,
            total: file.size,
            stage: 'uploading',
            controller: new AbortController(),
        };
        setUploads((list) => [...list, upload]);

        let pending: string | null = null;
        try {
            const target = await createUpload(uuid, file.name, directory, file.size);
            pending = target.transfer_id;
            if ('upload_url' in target) {
                await putToS3(target.upload_url, file, upload.controller.signal);
            } else {
                await uploadMultipart(uuid, target, file, upload.controller.signal, (loaded) =>
                    patch(upload.id, { loaded }),
                );
            }
            pending = null;
            patch(upload.id, { stage: 'processing', loaded: 0 });
            await waitForTransfer(uuid, await completeUpload(uuid, target.transfer_id), (transfer) =>
                patch(upload.id, { loaded: transfer.transferred ?? 0 }),
            );
            await data.refresh();
        } catch (error) {
            if (pending) {
                // Drops any parts already in the bucket.
                abortUpload(uuid, pending).catch(() => undefined);
            }
            if (!(error instanceof DOMException && error.name === 'AbortError')) {
                toast.error(`${file.name}: ${errorMessage(error)}`);
            }
        } finally {
            remove(upload.id);
        }
    };

    const onFiles = (files: FileList) => {
        const list = Array.from(files);
        if (list.some((file) => !file.type && (!file.size || file.size === 4096))) {
            toast.error('Folder uploads are not supported.');
            return;
        }

        const directory = data.directory;
        list.forEach((file) => void uploadFile(file, directory));
    };

    const icon = iconUrl();

    return (
        <div className={'st:mb-4 st:flex st:flex-col st:gap-2'}>
            <input
                ref={input}
                type={'file'}
                multiple
                hidden
                onChange={(event) => {
                    if (event.currentTarget.files) {
                        onFiles(event.currentTarget.files);
                    }
                    event.currentTarget.value = '';
                }}
            />
            <div className={'st:flex st:justify-end st:gap-2'}>
                {canRead && <S3DownloadHistory uuid={uuid} />}
                {canCreate && (
                    <Button onClick={() => input.current?.click()}>
                        {icon && <img src={icon} alt={'S3'} className={'st:mr-2 st:h-5 st:w-5'} />}
                        极速上传
                    </Button>
                )}
            </div>
            {uploads.map((upload) => (
                <div key={upload.id} className={'st:flex st:items-center st:gap-3 st:text-sm'}>
                    <span className={'st:w-1/3 st:truncate'}>[S3] {upload.name}</span>
                    <ProgressBar
                        className={'st:flex-1'}
                        label={upload.name}
                        value={upload.total > 0 ? Math.round((upload.loaded / upload.total) * 100) : null}
                    />
                    <span className={'st:w-56 st:text-right st:text-muted-foreground'}>
                        {upload.stage === 'processing' && '服务器接收中 '}
                        {`${bytesToString(upload.loaded)} / ${bytesToString(upload.total)}`}
                    </span>
                    {upload.stage === 'uploading' && (
                        <Button size={'xsmall'} color={'grey'} isSecondary onClick={() => upload.controller.abort()}>
                            取消
                        </Button>
                    )}
                </div>
            ))}
        </div>
    );
}
