<?php

namespace S3Transfer;

use Illuminate\Support\Facades\Route;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Http\Middleware\EnsureExtensionIsAvailable;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;
use S3Transfer\Http\Controllers\RemoteTransferController;

class S3TransferProvider extends ExtensionProvider
{
    public function boot(): void
    {
        // routes/server.php -> /api/client/servers/{server}/extensions/s3-transfer
        $this->registerApiRoutes();
        $this->loadExtensionMigrations();

        // Wings (WDFunction fork) reports finished transfers to POST /api/remote/file-transfers/{transfer}.
        // The extension API has no helper for the daemon surface, so mount the route on the core
        // `daemon` middleware group, which authenticates the node token.
        Route::middleware(['daemon', EnsureExtensionIsAvailable::class.':'.$this->id()])
            ->prefix('/api/remote')
            ->group(function () {
                Route::post('/file-transfers/{transfer}', [RemoteTransferController::class, 'update']);
                Route::post('/file-transfers/{transfer}/progress', [RemoteTransferController::class, 'progress']);
            });

        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            ExtensionSettingDefinition::make('enabled', 'enabled', false, ['boolean'])
                ->label('Enabled')
                ->help('Show the S3 upload and download actions in the file manager.')
                ->field('toggle')
                ->frontend()
                ->frontendType('boolean'),
            ExtensionSettingDefinition::make('icon_url', 'icon_url', '', ['nullable', 'string', 'max:2000'])
                ->label('Icon URL')
                ->help('Optional image shown next to the S3 actions.')
                ->frontend()
                ->frontendType('string'),
            ExtensionSettingDefinition::make('endpoint', 'endpoint', '', ['nullable', 'url', 'max:255'])
                ->label('Endpoint')
                ->help('S3 API endpoint, e.g. https://oss-cn-hangzhou.aliyuncs.com.'),
            ExtensionSettingDefinition::make('region', 'region', 'oss-cn-hangzhou', ['required', 'string', 'max:64'])
                ->label('Region'),
            ExtensionSettingDefinition::make('bucket', 'bucket', '', ['nullable', 'string', 'max:255'])
                ->label('Bucket'),
            ExtensionSettingDefinition::make('key', 'key', '', ['nullable', 'string', 'max:255'])
                ->label('Access key ID')
                ->secret(),
            ExtensionSettingDefinition::make('secret', 'secret', '', ['nullable', 'string', 'max:255'])
                ->label('Secret access key')
                ->secret(),
            ExtensionSettingDefinition::make('path_style', 'path_style', false, ['boolean'])
                ->label('Path-style endpoint')
                ->field('toggle'),
            ExtensionSettingDefinition::make('public_url', 'public_url', '', ['nullable', 'url', 'max:255'])
                ->label('Public base URL')
                ->help('Download links are built on this URL. Leave blank to hand out presigned GET URLs.'),
            ExtensionSettingDefinition::make('url_lifespan', 'url_lifespan', 60, ['required', 'integer', 'min:1', 'max:10080'])
                ->label('Presigned URL lifespan (minutes)')
                ->field('number'),
        ]));
    }
}
