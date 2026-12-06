/** A stored cover, as GET /api/episodes/{id} and the cover upload return it. */
export interface CoverInfo {
    id: string;
    /** "local", "google", "terabox" or "filen". */
    storage: string;
    storageKey: string;
    /** Null while the media storage has no public URL (MEDIA_BASE_URL). */
    url: string | null;
    originalFilename: string;
    mimeType: string;
    sizeInBytes: number;
    width: number | null;
    height: number | null;
}

/** A stored radioplay (audio file), as GET /api/episodes/{id} and the radioplay upload return it. */
export interface RadioplayInfo {
    id: string;
    storage: string;
    storageKey: string;
    /** Null while the media storage has no public URL. */
    url: string | null;
    originalFilename: string;
    mimeType: string;
    sizeInBytes: number;
    /** Read from the file by getID3. */
    durationInSeconds: number | null;
}

/** A storage provider that the upload form offers. The key is the key of StorageProviderRegistry. */
export interface StorageOption {
    key: string;
    label: string;
    /** False for providers that are not implemented yet. They are shown, but cannot be selected. */
    available: boolean;
}
