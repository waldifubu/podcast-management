import { useId, useRef, useState, type FormEvent } from "react";
import { Button, Card, Col, Form, ProgressBar, Row } from "react-bootstrap";
import axios from "axios";
import Swal from "sweetalert2";
import FieldErrors from "./FieldErrors";
import InfoTooltip from "./InfoTooltip";
import { storageOptions, UPLOAD_PATH_MAX_LENGTH, UPLOAD_PATH_PATTERN } from "../content/storage";
import { http } from "../spa/http";
import type { FieldErrorMap } from "../types/api";
import type { CoverUploadCardProps } from "../types/components";
import type { CoverInfo } from "../types/media";
import { handleSaveError } from "../utils/api";
import { formatFileSize } from "../utils/format";

type UploadField = "file" | "storage" | "path";

/** The same rules as CoverProcessor on the server. The server checks them again. */
const ALLOWED_TYPES = ["image/jpeg", "image/png"];
const MAX_SIZE_IN_BYTES = 10 * 1024 * 1024;

/** Checks the form before the upload starts, so the user does not wait for a long upload that fails. */
const checkForm = (file: File | null, storage: string, path: string): FieldErrorMap<UploadField> => {
    const errors: FieldErrorMap<UploadField> = {};
    if (storage === "") {
        errors.storage = ["Please select a storage."];
    }
    if (file !== null && !ALLOWED_TYPES.includes(file.type)) {
        errors.file = ["The cover must be a JPEG or PNG image."];
    } else if (file !== null && file.size > MAX_SIZE_IN_BYTES) {
        errors.file = ["The image must not be larger than 10 MB."];
    }
    if (path === "") {
        errors.path = ["Please enter a path."];
    } else if (path.length > UPLOAD_PATH_MAX_LENGTH || !UPLOAD_PATH_PATTERN.test(path)) {
        errors.path = [`Use up to ${UPLOAD_PATH_MAX_LENGTH} characters: lowercase letters, digits, "-" and "_", folders separated by "/".`];
    }
    return errors;
};

/**
 * Shows the current cover and uploads a new one (multipart POST). A new cover replaces the old one.
 */
export default function CoverUploadCard({ uploadUrl, csrfToken, cover: initialCover }: CoverUploadCardProps) {
    const id = useId();
    const inputRef = useRef<HTMLInputElement>(null);
    const [cover, setCover] = useState<CoverInfo | null>(initialCover);
    const [file, setFile] = useState<File | null>(null);
    const [storage, setStorage] = useState("");
    // The checks run when a field changes; untouched empty fields show their error only after a submit.
    const [submitted, setSubmitted] = useState(false);
    const [path, setPath] = useState("");
    const [errors, setErrors] = useState<FieldErrorMap<UploadField>>({});
    const [progress, setProgress] = useState<number | null>(null);

    const check = (nextFile: File | null, nextStorage: string, nextPath: string) => {
        const all = checkForm(nextFile, nextStorage, nextPath.trim());
        if (!submitted) {
            delete all.storage;
            delete all.path;
        }
        setErrors(all);
    };

    const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setSubmitted(true);
        const formErrors = checkForm(file, storage, path.trim());
        setErrors(formErrors);
        if (file === null || Object.keys(formErrors).length > 0) {
            return;
        }

        const data = new FormData();
        data.append("_token", csrfToken);
        data.append("storage", storage);
        data.append("path", path.trim());
        data.append("file", file);
        setProgress(0);

        try {
            const response = await http.post<CoverInfo>(uploadUrl, data, {
                onUploadProgress: (upload) => setProgress(upload.total ? Math.round((upload.loaded / upload.total) * 100) : 0),
            });
            setCover(response.data);
            setFile(null);
            if (inputRef.current) {
                inputRef.current.value = "";
            }
            await Swal.fire({ icon: "success", title: "Cover uploaded", text: response.data.storageKey, showConfirmButton: false, timer: 2000 });
        } catch (error) {
            const fieldErrors = await handleSaveError<UploadField>(error, "cover");
            setErrors(Object.keys(fieldErrors).length > 0 || axios.isAxiosError(error) ? fieldErrors : { file: ["The upload failed."] });
        } finally {
            setProgress(null);
        }
    };

    return (
        <Card className="shadow-sm mt-4">
            <Card.Header>
                <h2 className="h5 mb-0">Upload Cover</h2>
            </Card.Header>
            <Card.Body>
                {cover === null ? (
                    <p className="text-body-secondary">This episode has no cover yet. Without one, podcast apps show the cover of the podcast.</p>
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

                <Form noValidate onSubmit={handleSubmit}>
                    <Row>
                        <Form.Group as={Col} md={4} className="mb-3" controlId={`${id}-storage`}>
                            <Form.Label>Storage</Form.Label>
                            <Form.Select
                                value={storage}
                                onChange={(event) => {
                                    setStorage(event.target.value);
                                    check(file, event.target.value, path);
                                }}
                                isInvalid={!!errors.storage}
                                disabled={progress !== null}
                                required
                            >
                                <option value="">Select a storage</option>
                                {storageOptions.map((option) => (
                                    <option key={option.key} value={option.key} disabled={!option.available}>
                                        {option.label}
                                    </option>
                                ))}
                            </Form.Select>
                            <FieldErrors errors={errors.storage} />
                        </Form.Group>
                        <Form.Group as={Col} md={8} className="mb-3" controlId={`${id}-path`}>
                            <Form.Label>
                                Path{" "}
                                <InfoTooltip
                                    id={`${id}-path-help`}
                                    text="The folder below the storage root where the file is stored, such as night-stories/covers. The server chooses the file name."
                                />
                            </Form.Label>
                            <Form.Control
                                value={path}
                                onChange={(event) => {
                                    setPath(event.target.value);
                                    check(file, storage, event.target.value);
                                }}
                                placeholder="night-stories/covers"
                                required
                                maxLength={UPLOAD_PATH_MAX_LENGTH}
                                isInvalid={!!errors.path}
                                disabled={progress !== null}
                            />
                            {path.trim() !== "" && <Form.Text muted>uploads/{path.trim()}/&lt;random name&gt;</Form.Text>}
                            <FieldErrors errors={errors.path} />
                        </Form.Group>
                    </Row>
                    <Form.Group className="mb-3" controlId={`${id}-file`}>
                        <Form.Label>{cover === null ? "Image" : "Replace with"}</Form.Label>
                        <Form.Control
                            ref={inputRef}
                            type="file"
                            accept={ALLOWED_TYPES.join(",")}
                            onChange={(event) => {
                                const selected = (event.target as HTMLInputElement).files?.[0] ?? null;
                                setFile(selected);
                                check(selected, storage, path);
                            }}
                            isInvalid={!!errors.file}
                            disabled={progress !== null}
                        />
                        <Form.Text muted>JPEG or PNG, up to 10 MB.</Form.Text>
                        <FieldErrors errors={errors.file} />
                    </Form.Group>
                    {progress !== null && <ProgressBar now={progress} label={`${progress} %`} className="mb-3" animated />}
                    <Button type="submit" disabled={file === null || progress !== null}>
                        Upload cover
                    </Button>
                </Form>
            </Card.Body>
        </Card>
    );
}
