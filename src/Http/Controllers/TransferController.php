<?php

namespace S3Transfer\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use S3Transfer\Models\Transfer;
use S3Transfer\Services\S3TransferService;

class TransferController
{
    public function __construct(private S3TransferService $service) {}

    /**
     * Creates an upload transfer. Small files get a presigned PUT URL; bigger ones start a
     * multipart upload and the browser fetches part URLs from the parts endpoint.
     */
    public function upload(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('file.create', $server), 403, 'You do not have permission to upload files.');
        $this->ensureEnabled();

        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255', 'regex:/^[^\/\\\\]+$/', 'not_in:.,..'],
            'directory' => ['required', 'string', 'max:4096'],
            'size' => ['nullable', 'integer', 'min:0'],
        ]);

        $size = isset($data['size']) ? (int) $data['size'] : null;
        $path = mb_rtrim($data['directory'], '/').'/'.$data['filename'];
        $transfer = $this->service->createTransfer($server, $request->user()->id, $path, Transfer::DIRECTION_UPLOAD, $size);

        if ($size === null || $size <= S3TransferService::MULTIPART_THRESHOLD) {
            return new JsonResponse([
                'transfer_id' => $transfer->uuid,
                'upload_url' => $this->service->uploadUrl($transfer->s3_key),
            ]);
        }

        $this->service->createMultipartUpload($transfer);

        return new JsonResponse([
            'transfer_id' => $transfer->uuid,
            'part_size' => $this->service->partSize($size),
            'part_count' => $this->service->partCount($transfer),
        ]);
    }

    /**
     * Presigns UploadPart URLs for a batch of part numbers of a multipart upload.
     */
    public function uploadParts(Request $request, Server $server, string $transfer): JsonResponse
    {
        abort_unless($request->user()->can('file.create', $server), 403, 'You do not have permission to upload files.');
        $this->ensureEnabled();

        $model = $this->find($server, $transfer, Transfer::DIRECTION_UPLOAD);
        abort_unless($model->status === Transfer::STATUS_PENDING && $model->upload_id !== null, 409, 'This upload is not accepting parts.');

        $data = $request->validate([
            'parts' => ['required', 'array', 'min:1', 'max:100'],
            'parts.*' => ['integer', 'distinct', 'min:1', 'max:'.$this->service->partCount($model)],
        ]);

        $urls = [];
        foreach ($data['parts'] as $part) {
            $urls[(int) $part] = $this->service->partUploadUrl($model, (int) $part);
        }

        return new JsonResponse(['urls' => $urls]);
    }

    /**
     * Cancels an upload that hasn't been completed, dropping any uploaded parts.
     */
    public function uploadAbort(Request $request, Server $server, string $transfer): JsonResponse
    {
        abort_unless($request->user()->can('file.create', $server), 403, 'You do not have permission to upload files.');

        $model = $this->find($server, $transfer, Transfer::DIRECTION_UPLOAD);
        abort_unless($model->status === Transfer::STATUS_PENDING, 409, 'This upload has already been processed.');

        $model->update(['status' => Transfer::STATUS_FAILED, 'error' => 'Cancelled', 'completed_at' => now()]);

        if ($model->upload_id !== null) {
            $this->service->abortMultipartUpload($model);
        }

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }

    /**
     * Called once the browser has finished uploading to S3: asks Wings to pull the object
     * into the server's filesystem. Wings reports the result to the remote endpoint.
     */
    public function uploadComplete(Request $request, Server $server, string $transfer): JsonResponse
    {
        abort_unless($request->user()->can('file.create', $server), 403, 'You do not have permission to upload files.');
        $this->ensureEnabled();

        $model = $this->find($server, $transfer, Transfer::DIRECTION_UPLOAD);
        abort_unless($model->status === Transfer::STATUS_PENDING, 409, 'This upload has already been processed.');

        $model->update(['status' => Transfer::STATUS_PROCESSING]);

        try {
            if ($model->upload_id !== null) {
                $this->service->completeMultipartUpload($model);
            }

            $this->service->pullFromS3($server, $model);
        } catch (\Throwable $exception) {
            $model->update(['status' => Transfer::STATUS_FAILED, 'error' => $exception->getMessage(), 'completed_at' => now()]);

            throw $exception;
        }

        Activity::event('server:file.s3-upload')->subject($server)->property('file', $model->file_path)->log();

        return new JsonResponse($this->present($model));
    }

    /**
     * Asks Wings to push a server file to S3. Poll the status endpoint for the download URL.
     */
    public function download(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('file.read-content', $server), 403, 'You do not have permission to download files.');
        $this->ensureEnabled();

        $data = $request->validate([
            'file' => ['required', 'string', 'max:4096'],
        ]);

        $model = $this->service->createTransfer($server, $request->user()->id, $data['file'], Transfer::DIRECTION_DOWNLOAD);
        $model->update(['status' => Transfer::STATUS_PROCESSING]);

        try {
            $this->service->pushToS3($server, $model);
        } catch (\Throwable $exception) {
            $model->update(['status' => Transfer::STATUS_FAILED, 'error' => $exception->getMessage(), 'completed_at' => now()]);

            throw $exception;
        }

        Activity::event('server:file.s3-download')->subject($server)->property('file', $model->file_path)->log();

        return new JsonResponse($this->present($model));
    }

    /**
     * The server's latest finished 360 高速下载 transfers, with their links.
     */
    public function downloads(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('file.read-content', $server), 403, 'You do not have permission to download files.');
        $this->ensureEnabled();

        $transfers = Transfer::query()
            ->with('user:id,username')
            ->where('server_id', $server->id)
            ->where('direction', Transfer::DIRECTION_DOWNLOAD)
            ->where('status', Transfer::STATUS_COMPLETED)
            ->latest('completed_at')
            ->limit(50)
            ->get();

        return new JsonResponse([
            'data' => $transfers->map(fn (Transfer $transfer) => [
                'transfer_id' => $transfer->uuid,
                'file' => $transfer->file_path,
                'size' => $transfer->size,
                'username' => $transfer->user?->username,
                'completed_at' => $transfer->completed_at?->toIso8601String(),
                'download_url' => $this->service->publicUrl($transfer->s3_key),
            ]),
        ]);
    }

    public function status(Request $request, Server $server, string $transfer): JsonResponse
    {
        $model = Transfer::query()
            ->where('server_id', $server->id)
            ->where('uuid', $transfer)
            ->firstOrFail();

        $permission = $model->direction === Transfer::DIRECTION_DOWNLOAD ? 'file.read-content' : 'file.create';
        abort_unless($request->user()->can($permission, $server), 403);

        return new JsonResponse($this->present($model));
    }

    private function find(Server $server, string $uuid, string $direction): Transfer
    {
        return Transfer::query()
            ->where('server_id', $server->id)
            ->where('uuid', $uuid)
            ->where('direction', $direction)
            ->firstOrFail();
    }

    /** @return array<string, string|int|null> */
    private function present(Transfer $transfer): array
    {
        return [
            'transfer_id' => $transfer->uuid,
            'status' => $transfer->status,
            'size' => $transfer->size,
            'transferred' => $transfer->transferred,
            'error' => $transfer->status === Transfer::STATUS_FAILED ? ($transfer->error ?? 'Unknown error') : null,
            'download_url' => $transfer->direction === Transfer::DIRECTION_DOWNLOAD && $transfer->status === Transfer::STATUS_COMPLETED
                ? $this->service->publicUrl($transfer->s3_key)
                : null,
        ];
    }

    private function ensureEnabled(): void
    {
        abort_unless($this->service->isEnabled(), 400, 'S3 file transfer is not enabled.');
    }
}
