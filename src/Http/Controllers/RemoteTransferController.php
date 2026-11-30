<?php

namespace S3Transfer\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Node;
use S3Transfer\Models\Transfer;

class RemoteTransferController
{
    /**
     * Wings calls this after finishing (or failing) an S3 pull/push.
     */
    public function update(Request $request, string $transfer): JsonResponse
    {
        $model = $this->find($request, $transfer);
        abort_if($model->isFinished(), 400, 'Cannot update the status of a transfer that is already completed or failed.');

        $successful = $request->boolean('successful');

        $model->update([
            'status' => $successful ? Transfer::STATUS_COMPLETED : Transfer::STATUS_FAILED,
            'error' => $successful ? null : (string) $request->input('error', 'Unknown error from Wings'),
            'completed_at' => now(),
        ]);

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }

    /**
     * Wings reports how many bytes it has moved every few seconds while a pull/push runs.
     */
    public function progress(Request $request, string $transfer): JsonResponse
    {
        $model = $this->find($request, $transfer);

        $data = $request->validate([
            'transferred' => ['required', 'integer', 'min:0'],
            'total' => ['nullable', 'integer'],
        ]);

        if (! $model->isFinished()) {
            $model->update([
                'transferred' => (int) $data['transferred'],
                'size' => $model->size ?? (($data['total'] ?? -1) >= 0 ? (int) $data['total'] : null),
            ]);
        }

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }

    private function find(Request $request, string $uuid): Transfer
    {
        /** @var Node $node */
        $node = $request->attributes->get('node');

        $model = Transfer::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($model->server->node_id === $node->id, 403, 'Requesting node does not have permission to access this transfer.');

        return $model;
    }
}
