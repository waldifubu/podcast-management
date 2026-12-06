import { useId, useRef, useState, type FormEvent } from "react";
import { Button, Col, Form, ProgressBar, Row } from "react-bootstrap";
import axios from "axios";
import Swal from "sweetalert2";
import FieldErrors from "./FieldErrors";
import InfoTooltip from "./InfoTooltip";
import { storageOptions, UPLOAD_PATH_MAX_LENGTH, UPLOAD_PATH_PATTERN } from "../content/storage";
import { http } from "../spa/http";
import type { FieldErrorMap } from "../types/api";
import type { MediaUploadFormProps } from "../types/components";
import { handleSaveError } from "../utils/api";

type UploadField = "file" | "storage" | "path";

/** Checks the form before the upload starts, so the user does not wait for a long upload that fails. */
const checkForm = (file: File | null, storage: string, path: string, checkFile: (file: File) => string | null): FieldErrorMap<UploadField> => {
    const errors: FieldErrorMap<UploadField> = {};
    if (storage === "") {
        errors.storage = ["Please select a storage."];
    }
    const fileError = file === null ? null : checkFile(file);
    if (fileError !== null) {
        errors.file = [fileError];
    }
    if (path === "") {
        errors.path = ["Please enter a path."];
    } else if (path.length > UPLOAD_PATH_MAX_LENGTH || !UPLOAD_PATH_PATTERN.test(path)) {
        errors.path = [`Use up to ${UPLOAD_PATH_MAX_LENGTH} characters: lowercase letters, digits, "-" and "_", folders separated by "/".`];
    }
    return errors;
};

/**
 * The upload form of a media file (multipart POST): storage and path are required, the file is checked in the browser
 * (the server checks it again), and a progress bar shows the upload. The cover and the radioplay card use it.
 */
export default function MediaUploadForm<T extends { storageKey: string }>({ uploadUrl, csrfToken, rules, defaultPath, hasCurrent, onUploaded }: MediaUploadFormProps<T>) {
    const id = useId();
    const inputRef = useRef<HTMLInputElement>(null);
    const [file, setFile] = useState<File | null>(null);
    const [storage, setStorage] = useState("");
    const [path, setPath] = useState(defaultPath ?? "");
    // The checks run when a field changes; untouched empty fields show their error only after a submit.
    const [submitted, setSubmitted] = useState(false);
    const [errors, setErrors] = useState<FieldErrorMap<UploadField>>({});
    const [progress, setProgress] = useState<number | null>(null);

    const hasErrors = Object.keys(errors).length > 0;

    const check = (nextFile: File | null, nextStorage: string, nextPath: string) => {
        const all = checkForm(nextFile, nextStorage, nextPath.trim(), rules.checkFile);
        if (!submitted) {
            delete all.storage;
            delete all.path;
        }
        setErrors(all);
    };

    const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setSubmitted(true);
        const formErrors = checkForm(file, storage, path.trim(), rules.checkFile);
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
            const response = await http.post<T>(uploadUrl, data, {
                onUploadProgress: (upload) => setProgress(upload.total ? Math.round((upload.loaded / upload.total) * 100) : 0),
            });
            setFile(null);
            if (inputRef.current) {
                inputRef.current.value = "";
            }
            onUploaded(response.data);
            await Swal.fire({ icon: "success", title: `${rules.subject} uploaded`, text: response.data.storageKey, showConfirmButton: false, timer: 2000 });
        } catch (error) {
            const fieldErrors = await handleSaveError<UploadField>(error, rules.subject.toLowerCase());
            setErrors(Object.keys(fieldErrors).length > 0 || axios.isAxiosError(error) ? fieldErrors : { file: ["The upload failed."] });
        } finally {
            setProgress(null);
        }
    };

    return (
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
                            text={`The folder below the storage root where the file is stored, such as ${rules.pathPlaceholder}. The server chooses the file name.`}
                        />
                    </Form.Label>
                    <Form.Control
                        value={path}
                        onChange={(event) => {
                            setPath(event.target.value);
                            check(file, storage, event.target.value);
                        }}
                        placeholder={rules.pathPlaceholder}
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
                <Form.Label>{hasCurrent ? "Replace with" : rules.fileLabel}</Form.Label>
                <Form.Control
                    ref={inputRef}
                    type="file"
                    accept={rules.accept}
                    onChange={(event) => {
                        const selected = (event.target as HTMLInputElement).files?.[0] ?? null;
                        setFile(selected);
                        check(selected, storage, path);
                    }}
                    isInvalid={!!errors.file}
                    disabled={progress !== null}
                />
                <Form.Text muted>{rules.hint}</Form.Text>
                <FieldErrors errors={errors.file} />
            </Form.Group>
            {progress !== null && <ProgressBar now={progress} label={`${progress} %`} className="mb-3" animated />}
            <Button type="submit" disabled={file === null || hasErrors || progress !== null}>
                Upload {rules.subject.toLowerCase()}
            </Button>
        </Form>
    );
}
