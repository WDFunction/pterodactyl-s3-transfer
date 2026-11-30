import { CloudDownload } from 'lucide-react';
import {
    DropdownMenuItem,
    bytesToString,
    httpErrorToHuman,
    toast,
    useServerPermission,
    type FileRowSlotData,
} from '@pterodactyl/sdk';
import { requestDownload, waitForTransfer } from './api';
import { iconUrl, isEnabled } from './config';

function join(directory: string, name: string): string {
    return `${directory.replace(/\/+$/, '')}/${name}`;
}

// Runs outside React: the row's menu unmounts as soon as the item is clicked.
async function download(uuid: string, path: string, name: string) {
    const id = toast.loading(`正在准备 ${name}…`);
    try {
        const transfer = await waitForTransfer(uuid, await requestDownload(uuid, path), ({ size, transferred }) => {
            if (size && transferred !== null) {
                toast.loading(`正在准备 ${name}… ${bytesToString(transferred)} / ${bytesToString(size)}`, { id });
            }
        });
        toast.dismiss(id);
        if (transfer.download_url) {
            window.location.href = transfer.download_url;
        }
    } catch (error) {
        toast.error(error instanceof Error && !('isAxiosError' in error) ? error.message : httpErrorToHuman(error), {
            id,
        });
    }
}

export default function S3DownloadAction({ data }: { data: FileRowSlotData }) {
    const canRead = useServerPermission('file.read-content');
    const { file } = data;

    if (!isEnabled() || !canRead || !file.attributes.is_file) {
        return null;
    }

    const icon = iconUrl();
    const uuid = data.server.attributes.uuid;
    const onClick = () => void download(uuid, join(data.directory, file.attributes.name), file.attributes.name);

    return icon ? (
        <DropdownMenuItem onClick={onClick} description={'通过 S3 下载'}>
            <span className={'st:inline-flex st:items-center st:gap-2'}>
                <img src={icon} alt={'S3'} className={'st:h-4 st:w-4'} />
                360 高速下载
            </span>
        </DropdownMenuItem>
    ) : (
        <DropdownMenuItem onClick={onClick} icon={CloudDownload} description={'通过 S3 下载'}>
            360 高速下载
        </DropdownMenuItem>
    );
}
