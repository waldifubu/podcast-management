import type { MediaCellProps } from "../types/components";

/**
 * Shows whether a media file exists: a link when the storage has a public URL, a check mark when the file exists
 * but has no URL yet, and a red cross when there is no file.
 */
export default function MediaCell({ label, file }: MediaCellProps) {
    if (file === null) {
        return <i className="bi bi-x-circle-fill text-danger" role="img" aria-label={`${label} missing`} title={`${label} missing`} />;
    }

    if (file.url === null) {
        return (
            <i
                className="bi bi-check-circle-fill text-success"
                role="img"
                aria-label={`${label}: ${file.filename}`}
                title={`${file.filename} (no public URL yet)`}
            />
        );
    }

    return (
        <a href={file.url} target="_blank" rel="noreferrer" title={file.filename} aria-label={`${label}: ${file.filename}`}>
            <i className="bi bi-box-arrow-up-right" />
        </a>
    );
}
