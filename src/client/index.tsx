import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { setConfig } from './config';
import S3DownloadAction from './S3DownloadAction';
import S3UploadToolbar from './S3UploadToolbar';

export default definePterodactylExtension({
    setup({ config, slots }) {
        setConfig(config);

        slots.register('server.files.toolbar', S3UploadToolbar);
        slots.register('server.files.rowActions', S3DownloadAction);
    },
});
