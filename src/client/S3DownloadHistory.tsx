import { useEffect, useState } from 'react';
import {
    Button,
    ButtonStyle,
    CopyOnClick,
    Dialog,
    Spinner,
    bytesToString,
    formatDate,
    fromNow,
    httpErrorToHuman,
} from '@pterodactyl/sdk';
import { listDownloads, type DownloadRecord } from './api';

function DownloadList({ uuid }: { uuid: string }) {
    const [records, setRecords] = useState<DownloadRecord[] | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        listDownloads(uuid)
            .then(setRecords)
            .catch((error) => setError(httpErrorToHuman(error)));
    }, [uuid]);

    if (error) {
        return <p className={'st:text-sm st:text-red-400'}>{error}</p>;
    }
    if (!records) {
        return <Spinner centered />;
    }
    if (records.length === 0) {
        return <p className={'st:text-sm st:text-muted-foreground'}>暂无下载记录。</p>;
    }

    return (
        <ul className={'st:flex st:max-h-[60vh] st:flex-col st:gap-3 st:overflow-y-auto'}>
            {records.map((record) => (
                <li key={record.transfer_id} className={'st:flex st:items-center st:gap-3 st:text-sm'}>
                    <div className={'st:min-w-0 st:flex-1'}>
                        <p className={'st:truncate st:font-medium'} title={record.file}>
                            {record.file.split('/').pop()}
                        </p>
                        <p
                            className={'st:truncate st:text-xs st:text-muted-foreground'}
                            title={record.completed_at ? formatDate(record.completed_at, 'YYYY-MM-DD HH:mm:ss') : undefined}
                        >
                            {[
                                record.size !== null ? bytesToString(record.size) : null,
                                record.username,
                                record.completed_at ? fromNow(record.completed_at) : null,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    </div>
                    <CopyOnClick text={record.download_url} showInNotification={false}>
                        <Button size={'xsmall'} color={'grey'} isSecondary>
                            复制链接
                        </Button>
                    </CopyOnClick>
                    <ButtonStyle as={'a'} href={record.download_url} size={'xsmall'} rel={'noreferrer'}>
                        下载
                    </ButtonStyle>
                </li>
            ))}
        </ul>
    );
}

/** Toolbar button that opens the server's 360 高速下载 history. */
export default function S3DownloadHistory({ uuid }: { uuid: string }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button color={'grey'} isSecondary onClick={() => setOpen(true)}>
                下载记录
            </Button>
            <Dialog open={open} onClose={() => setOpen(false)} title={'360 高速下载记录'} description={'最近 50 条'}>
                {open && <DownloadList uuid={uuid} />}
            </Dialog>
        </>
    );
}
