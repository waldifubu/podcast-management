import { useState } from "react";
import { Card } from "react-bootstrap";
import MediaUploadForm from "./MediaUploadForm";
import type { CoverUploadCardProps, MediaUploadRules } from "../types/components";
import type { CoverInfo } from "../types/media";
import { formatFileSize } from "../utils/format";

/** The same rules as CoverProcessor on the server. The server checks them again. */
const ALLOWED_TYPES = ["image/jpeg", "image/png"];
const MAX_SIZE_IN_BYTES = 10 * 1024 * 1024;

const rules: MediaUploadRules = {
    subject: "Cover",
    fileLabel: "Image",
    hint: "JPEG or PNG, up to 10 MB.",
    accept: ALLOWED_TYPES.join(","),
    pathPlaceholder: "night-stories/covers",
    checkFile: (file) => {
        if (!ALLOWED_TYPES.includes(file.type)) {
            return "The cover must be a JPEG or PNG image.";
        }
        return file.size > MAX_SIZE_IN_BYTES ? "The image must not be larger than 10 MB." : null;
    },
};

/**
 * Shows the current cover and uploads a new one. A new cover replaces the old one.
 */
export default function CoverUploadCard({ uploadUrl, csrfToken, cover: initialCover, subject = "episode" }: CoverUploadCardProps) {
    const [cover, setCover] = useState<CoverInfo | null>(initialCover);

    return (
        <Card className="shadow-sm mt-4">
            <Card.Header>
                <h2 className="h5 mb-0">Upload Cover</h2>
            </Card.Header>
            <Card.Body>
                {cover === null ? (
                    <p className="text-body-secondary">
                        {subject === "episode"
                            ? "This episode has no cover yet. Without one, podcast apps show the cover of the podcast."
                            : "This podcast has no cover yet. Apple Podcasts and Spotify need a square image of 1400 to 3000 pixels."}
                    </p>
                ) : (
                    <div className="d-flex gap-3 align-items-center mb-3">
                        {cover.url !== null ? (
                            <a href={cover.url} target="_blank" rel="noreferrer" title="Open the cover">
                                <img src={cover.url} alt="Current cover" className="rounded border" style={{ width: 96, height: 96, objectFit: "cover" }} />
                            </a>
                        ) : (
                            <div
                                className="rounded border d-flex align-items-center justify-content-center text-body-secondary bg-body-tertiary"
                                style={{ width: 96, height: 96 }}
                                title="The media storage has no public URL yet."
                            >
                                <i className="bi bi-image fs-2" aria-hidden="true" />
                            </div>
                        )}
                        <div className="small">
                            <div className="fw-semibold">{cover.originalFilename}</div>
                            <div className="text-body-secondary">
                                {cover.width !== null && cover.height !== null && `${cover.width} × ${cover.height} px · `}
                                {formatFileSize(cover.sizeInBytes)} · {cover.mimeType}
                            </div>
                            <div className="text-body-secondary font-monospace">
                                {cover.storage}: {cover.storageKey}
                            </div>
                        </div>
                    </div>
                )}

                <MediaUploadForm<CoverInfo> uploadUrl={uploadUrl} csrfToken={csrfToken} rules={rules} hasCurrent={cover !== null} onUploaded={setCover} />
            </Card.Body>
        </Card>
    );
}
