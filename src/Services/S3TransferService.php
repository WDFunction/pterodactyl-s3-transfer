<?php

namespace S3Transfer\Services;

use Aws\S3\S3Client;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;
use Pterodactyl\Services\Extensions\ExtensionSettingsRegistry;
use S3Transfer\Models\Transfer;

class S3TransferService
{
    private ExtensionSettingsDefinition $settings;

    private ?S3Client $client = null;

    public function __construct(ExtensionSettingsRegistry $registry)
    {
        $this->settings = $registry->get('s3-transfer');
    }

    public function isEnabled(): bool
    {
        return (bool) $this->settings->get('enabled') && $this->setting('bucket') !== '';
    }

    public function createTransfer(Server $server, int $userId, string $filePath, string $direction): Transfer
    {
        $s3Key = sprintf('file-transfers/%s/%s/%s', $server->uuid, Str::uuid(), basename($filePath));

        return Transfer::query()->create([
            'uuid' => Str::uuid()->toString(),
            'server_id' => $server->id,
            'user_id' => $userId,
            's3_key' => $s3Key,
            'file_path' => $filePath,
            'direction' => $direction,
            'status' => Transfer::STATUS_PENDING,
        ]);
    }

    /** Presigned PUT URL used by the browser (uploads) or by Wings (downloads). */
    public function uploadUrl(string $s3Key): string
    {
        return $this->presign('PutObject', $s3Key);
    }

    /** Presigned GET URL used by Wings to fetch an uploaded file. */
    public function downloadUrl(string $s3Key): string
    {
        return $this->presign('GetObject', $s3Key);
    }

    /** URL handed to the browser once Wings has pushed a file to S3. */
    public function publicUrl(string $s3Key): string
    {
        $base = $this->setting('public_url');
        if ($base !== '') {
            return mb_rtrim($base, '/').'/'.implode('/', array_map(rawurlencode(...), explode('/', $s3Key)));
        }

        return $this->downloadUrl($s3Key);
    }

    /** Tells Wings to download an uploaded file from S3 into the server. */
    public function pullFromS3(Server $server, Transfer $transfer): void
    {
        $directory = dirname($transfer->file_path);

        DaemonConnection::forNode($server->node)->request('POST', "/api/servers/{$server->uuid}/files/pull-from-s3", [
            'json' => [
                'download_url' => $this->downloadUrl($transfer->s3_key),
                'directory' => $directory === '.' ? '/' : $directory,
                'filename' => basename($transfer->file_path),
                'transfer_id' => $transfer->uuid,
            ],
            'timeout' => 300,
        ]);
    }

    /** Tells Wings to upload a server file to S3. */
    public function pushToS3(Server $server, Transfer $transfer): void
    {
        DaemonConnection::forNode($server->node)->request('POST', "/api/servers/{$server->uuid}/files/push-to-s3", [
            'json' => [
                'file_path' => $transfer->file_path,
                'upload_url' => $this->uploadUrl($transfer->s3_key),
                'transfer_id' => $transfer->uuid,
            ],
            'timeout' => 300,
        ]);
    }

    private function presign(string $command, string $s3Key): string
    {
        $cmd = $this->client()->getCommand($command, [
            'Bucket' => $this->setting('bucket'),
            'Key' => $s3Key,
        ]);

        $expires = CarbonImmutable::now()->addMinutes((int) $this->settings->get('url_lifespan'));

        return (string) $this->client()->createPresignedRequest($cmd, $expires)->getUri();
    }

    private function client(): S3Client
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $config = [
            'version' => 'latest',
            'region' => $this->setting('region'),
        ];

        if ($this->setting('endpoint') !== '') {
            $config['endpoint'] = $this->setting('endpoint');
        }

        if ($this->settings->get('path_style')) {
            $config['use_path_style_endpoint'] = true;
        }

        if ($this->setting('key') !== '' && $this->setting('secret') !== '') {
            $config['credentials'] = [
                'key' => $this->setting('key'),
                'secret' => $this->setting('secret'),
            ];
        }

        return $this->client = new S3Client($config);
    }

    private function setting(string $key): string
    {
        return (string) $this->settings->get($key);
    }
}
