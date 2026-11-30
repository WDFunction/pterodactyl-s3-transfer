<?php

namespace S3Transfer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * @property int $id
 * @property string $uuid
 * @property int $server_id
 * @property int $user_id
 * @property string $s3_key
 * @property string $file_path
 * @property int|null $size
 * @property string|null $upload_id
 * @property int|null $transferred
 * @property string $direction
 * @property string $status
 * @property string|null $error
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property Server $server
 * @property User $user
 */
class Transfer extends Model
{
    public const DIRECTION_UPLOAD = 'upload';
    public const DIRECTION_DOWNLOAD = 'download';

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    protected $table = 'ext_s3_transfer_transfers';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'server_id' => 'int',
        'user_id' => 'int',
        'size' => 'int',
        'transferred' => 'int',
        'completed_at' => 'datetime',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }
}
