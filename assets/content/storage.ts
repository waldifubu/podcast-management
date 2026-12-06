import type { StorageOption } from "../types/media";

/**
 * The storage providers of StorageProviderRegistry. "local" is the LocalfileProvider, which stores in uploads/ on the server.
 * "google" needs GOOGLE_BUCKET_NAME and credentials in .env.local; without them the server answers 501.
 */
export const storageOptions: StorageOption[] = [
    { key: "local", label: "local", available: true },
    { key: "google", label: "google", available: true },
    { key: "terabox", label: "terabox (coming soon)", available: false },
];

/** The same rule as MediaUploader::PATH_PATTERN on the server. */
export const UPLOAD_PATH_PATTERN = /^[a-z0-9_-]+(?:\/[a-z0-9_-]+)*$/;
export const UPLOAD_PATH_MAX_LENGTH = 100;
