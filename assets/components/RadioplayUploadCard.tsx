import { useState } from "react";
import { Card } from "react-bootstrap";
import MediaUploadForm from "./MediaUploadForm";
import type { MediaUploadRules, RadioplayUploadCardProps } from "../types/components";
import type { RadioplayInfo } from "../types/media";
import { formatDuration, formatFileSize } from "../utils/format";

/** The same rules as RadioplayProcessor on the server. The server checks them again, by the content of the file. */
const EXTENSIONS = [".mp3", ".m4a", ".mp4", ".ogg", ".wav", ".flac"];
const MAX_SIZE_IN_BYTES = 300 * 1024 * 1024;

const rules: MediaUploadRules = {
    subject: "Radioplay",
    fileLabel: "Audio file",
    hint: "MP3, M4A, OGG, WAV or FLAC, up to 300 MB. The server reads the playing time from the file.",
    accept: ["audio/*", ...EXTENSIONS].join(","),
    pathPlaceholder: "night-stories/radioplays",
    checkFile: (file) => {
        const name = file.name.toLowerCase();
        if (!file.type.startsWith("audio/") && !EXTENSIONS.some((extension) => name.endsWith(extension))) {
            return "The radioplay must be an MP3, M4A, OGG, WAV or FLAC audio file.";
        }
        return file.size > MAX_SIZE_IN_BYTES ? "The audio file must not be larger than 300 MB." : null;
    },
};

/**
 * Shows the current radioplay of the episode and uploads a new one. A new radioplay replaces the old one.
 */
export default function RadioplayUploadCard({ uploadUrl, csrfToken, radioplay: initialRadioplay, defaultPath }: RadioplayUploadCardProps) {
    const [radioplay, setRadioplay] = useState<RadioplayInfo | null>(initialRadioplay);

    return (
        <Card className="shadow-sm mt-4">
            <Card.Header>
                <h2 className="h5 mb-0">Upload Radioplay</h2>
            </Card.Header>
            <Card.Body>
                {radioplay === null ? (
                    <p className="text-body-secondary">This episode has no audio file yet. An episode can be published only with one.</p>
                ) : (
                    <div className="mb-3">
                        <div className="small mb-2">
                            <div className="fw-semibold">{radioplay.originalFilename}</div>
                            <div className="text-body-secondary">
                                {radioplay.durationInSeconds !== null && `${formatDuration(radioplay.durationInSeconds)} · `}
                                {formatFileSize(radioplay.sizeInBytes)} · {radioplay.mimeType}
                            </div>
                            <div className="text-body-secondary font-monospace">
                                {radioplay.storage}: {radioplay.storageKey}
                            </div>
                        </div>
                        {radioplay.url !== null ? (
                            // The server answers range requests, so the player can seek.
                            <audio controls preload="none" src={radioplay.url} className="w-100" />
                        ) : (
                            <div className="small text-body-secondary">The media storage has no public URL yet, so there is no player.</div>
                        )}
                    </div>
                )}

                <MediaUploadForm<RadioplayInfo>
                    uploadUrl={uploadUrl}
                    csrfToken={csrfToken}
                    rules={rules}
                    defaultPath={defaultPath}
                    hasCurrent={radioplay !== null}
                    onUploaded={setRadioplay}
                />
            </Card.Body>
        </Card>
    );
}
