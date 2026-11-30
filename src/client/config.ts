import type { ExtensionConfig } from '@pterodactyl/sdk';

let config: ExtensionConfig = {};

export function setConfig(value: ExtensionConfig): void {
    config = value;
}

export function isEnabled(): boolean {
    return config.enabled === true;
}

export function iconUrl(): string {
    return typeof config.icon_url === 'string' ? config.icon_url : '';
}
